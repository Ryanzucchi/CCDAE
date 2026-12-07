use std::env;
use std::fs::{self, File};
use std::io::{self, Read, Write};
use std::time::Instant;

fn read_u32_le(buf: &[u8], off: &mut usize) -> Result<u32, String> {
    if *off + 4 > buf.len() {
        return Err("EOF inesperado ao ler u32".into());
    }
    let val = u32::from_le_bytes([buf[*off], buf[*off + 1], buf[*off + 2], buf[*off + 3]]);
    *off += 4;
    Ok(val)
}

fn read_f32_le(buf: &[u8], off: &mut usize) -> Result<f32, String> {
    if *off + 4 > buf.len() {
        return Err("EOF inesperado ao ler f32".into());
    }
    let val = f32::from_le_bytes([buf[*off], buf[*off + 1], buf[*off + 2], buf[*off + 3]]);
    *off += 4;
    Ok(val)
}

fn json_escape(s: &str) -> String {
    let mut out = String::with_capacity(s.len());
    for ch in s.chars() {
        match ch {
            '"' => out.push_str("\\\""),
            '\\' => out.push_str("\\\\"),
            '\n' => out.push_str("\\n"),
            _ => out.push(ch),
        }
    }
    out
}

fn cmd_build_glb(output_path: &str) -> Result<(), String> {
    let start = Instant::now();
    let mut input = Vec::new();
    io::stdin()
        .read_to_end(&mut input)
        .map_err(|e| format!("Falha ao ler stdin: {e}"))?;

    let mut off = 0usize;
    let magic = read_u32_le(&input, &mut off)?;
    if magic != 0x434D_4553 {
        // 'CMES'
        return Err("Magic inválido no stream binário de malhas".into());
    }
    let mesh_count = read_u32_le(&input, &mut off)? as usize;

    let mut bin: Vec<u8> = Vec::new();
    let mut buffer_views: Vec<String> = Vec::new();
    let mut accessors: Vec<String> = Vec::new();
    let mut gltf_meshes: Vec<String> = Vec::new();
    let mut gltf_nodes: Vec<String> = Vec::new();
    let mut materials: Vec<String> = Vec::new();
    let mut total_triangles: usize = 0;

    for idx in 0..mesh_count {
        let r = read_f32_le(&input, &mut off)?;
        let g = read_f32_le(&input, &mut off)?;
        let b = read_f32_le(&input, &mut off)?;
        let a = read_f32_le(&input, &mut off)?;
        let pos_floats = read_u32_le(&input, &mut off)? as usize;
        let idx_count = read_u32_le(&input, &mut off)? as usize;

        if pos_floats < 9 || pos_floats % 3 != 0 || idx_count < 3 {
            off += pos_floats * 4 + idx_count * 4;
            continue;
        }

        total_triangles += idx_count / 3;

        let mut min_v = [f32::INFINITY; 3];
        let mut max_v = [f32::NEG_INFINITY; 3];

        let pos_offset = bin.len();
        let pos_bytes_len = pos_floats * 4;
        if off + pos_bytes_len > input.len() {
            return Err("Buffer de posições truncado".into());
        }
        for _i in 0..(pos_floats / 3) {
            for c in 0..3 {
                let v = read_f32_le(&input, &mut off)?;
                if v < min_v[c] {
                    min_v[c] = v;
                }
                if v > max_v[c] {
                    max_v[c] = v;
                }
                bin.extend_from_slice(&v.to_le_bytes());
            }
        }
        while bin.len() % 4 != 0 {
            bin.push(0);
        }

        let idx_offset = bin.len();
        let idx_bytes_len = idx_count * 4;
        if off + idx_bytes_len > input.len() {
            return Err("Buffer de índices truncado".into());
        }
        bin.extend_from_slice(&input[off..off + idx_bytes_len]);
        off += idx_bytes_len;
        while bin.len() % 4 != 0 {
            bin.push(0);
        }

        let pos_view_idx = buffer_views.len();
        buffer_views.push(format!(
            "{{\"buffer\":0,\"byteOffset\":{pos_offset},\"byteLength\":{pos_bytes_len},\"target\":34962}}"
        ));
        let idx_view_idx = buffer_views.len();
        buffer_views.push(format!(
            "{{\"buffer\":0,\"byteOffset\":{idx_offset},\"byteLength\":{idx_bytes_len},\"target\":34963}}"
        ));

        let pos_acc_idx = accessors.len();
        accessors.push(format!(
            "{{\"bufferView\":{pos_view_idx},\"componentType\":5126,\"count\":{},\"type\":\"VEC3\",\"min\":[{},{},{}],\"max\":[{},{},{}]}}",
            pos_floats / 3,
            min_v[0], min_v[1], min_v[2],
            max_v[0], max_v[1], max_v[2]
        ));
        let idx_acc_idx = accessors.len();
        accessors.push(format!(
            "{{\"bufferView\":{idx_view_idx},\"componentType\":5125,\"count\":{idx_count},\"type\":\"SCALAR\"}}"
        ));

        let mat_idx = materials.len();
        let alpha_mode = if a < 0.99 { ",\"alphaMode\":\"BLEND\"" } else { "" };
        materials.push(format!(
            "{{\"pbrMetallicRoughness\":{{\"baseColorFactor\":[{r},{g},{b},{a}],\"metallicFactor\":0.05,\"roughnessFactor\":0.85}},\"doubleSided\":true{alpha_mode}}}"
        ));

        let mesh_idx = gltf_meshes.len();
        gltf_meshes.push(format!(
            "{{\"primitives\":[{{\"attributes\":{{\"POSITION\":{pos_acc_idx}}},\"indices\":{idx_acc_idx},\"material\":{mat_idx}}}]}}"
        ));
        gltf_nodes.push(format!("{{\"mesh\":{mesh_idx},\"name\":\"part_{idx}\"}}"));
    }

    let node_indices: Vec<String> = (0..gltf_nodes.len()).map(|i| i.to_string()).collect();
    let json = format!(
        "{{\"asset\":{{\"version\":\"2.0\",\"generator\":\"ccdae-mesh-engine-rust\"}},\"scene\":0,\"scenes\":[{{\"nodes\":[{}]}}],\"nodes\":[{}],\"meshes\":[{}],\"materials\":[{}],\"buffers\":[{{\"byteLength\":{}}}],\"bufferViews\":[{}],\"accessors\":[{}]}}",
        node_indices.join(","),
        gltf_nodes.join(","),
        gltf_meshes.join(","),
        materials.join(","),
        bin.len(),
        buffer_views.join(","),
        accessors.join(",")
    );

    let mut json_bytes = json.into_bytes();
    while json_bytes.len() % 4 != 0 {
        json_bytes.push(0x20);
    }
    while bin.len() % 4 != 0 {
        bin.push(0x00);
    }

    let total_len = 12 + 8 + json_bytes.len() + 8 + bin.len();
    let mut out = File::create(output_path).map_err(|e| format!("Falha ao criar {output_path}: {e}"))?;
    out.write_all(&0x46546C67u32.to_le_bytes()).map_err(|e| e.to_string())?;
    out.write_all(&2u32.to_le_bytes()).map_err(|e| e.to_string())?;
    out.write_all(&(total_len as u32).to_le_bytes()).map_err(|e| e.to_string())?;
    out.write_all(&(json_bytes.len() as u32).to_le_bytes()).map_err(|e| e.to_string())?;
    out.write_all(&0x4E4F534Au32.to_le_bytes()).map_err(|e| e.to_string())?;
    out.write_all(&json_bytes).map_err(|e| e.to_string())?;
    out.write_all(&(bin.len() as u32).to_le_bytes()).map_err(|e| e.to_string())?;
    out.write_all(&0x004E4942u32.to_le_bytes()).map_err(|e| e.to_string())?;
    out.write_all(&bin).map_err(|e| e.to_string())?;

    let elapsed = start.elapsed().as_secs_f64() * 1000.0;
    println!(
        "{{\"ok\":true,\"engine\":\"rust\",\"polygon_count\":{},\"file_size_bytes\":{},\"duration_ms\":{:.2}}}",
        total_triangles, total_len, elapsed
    );
    Ok(())
}

fn cmd_inspect_glb(path: &str) -> Result<(), String> {
    let start = Instant::now();
    let data = fs::read(path).map_err(|e| format!("Erro ao ler {path}: {e}"))?;
    if data.len() < 20 {
        return Err("Arquivo GLB muito pequeno".into());
    }
    let magic = u32::from_le_bytes([data[0], data[1], data[2], data[3]]);
    let version = u32::from_le_bytes([data[4], data[5], data[6], data[7]]);
    if magic != 0x46546C67 || version != 2 {
        return Err("GLB 2.0 inválido".into());
    }
    let json_len = u32::from_le_bytes([data[12], data[13], data[14], data[15]]) as usize;
    let chunk_type = u32::from_le_bytes([data[16], data[17], data[18], data[19]]);
    if chunk_type != 0x4E4F534A || 20 + json_len > data.len() {
        return Err("Chunk JSON inválido".into());
    }
    let json_str = String::from_utf8_lossy(&data[20..20 + json_len]);
    let has_meshes = json_str.contains("\"meshes\"");
    let has_materials = json_str.contains("\"materials\"");
    let elapsed = start.elapsed().as_secs_f64() * 1000.0;

    println!(
        "{{\"valid\":true,\"engine\":\"rust\",\"gltf_version\":\"2.0\",\"file_size_bytes\":{},\"has_meshes\":{},\"has_materials\":{},\"duration_ms\":{:.2},\"path\":\"{}\"}}",
        data.len(),
        has_meshes,
        has_materials,
        elapsed,
        json_escape(path)
    );
    Ok(())
}

fn main() {
    let args: Vec<String> = env::args().collect();
    let res = match args.get(1).map(|s| s.as_str()) {
        Some("build-glb") => match args.get(2) {
            Some(out) => cmd_build_glb(out),
            None => Err("Uso: ccdae-mesh-engine build-glb <output.glb>".into()),
        },
        Some("inspect-glb") => match args.get(2) {
            Some(path) => cmd_inspect_glb(path),
            None => Err("Uso: ccdae-mesh-engine inspect-glb <file.glb>".into()),
        },
        Some("version") => {
            println!("{{\"engine\":\"rust\",\"name\":\"ccdae-mesh-engine\",\"version\":\"0.1.0\"}}");
            Ok(())
        }
        _ => Err("Subcomandos: build-glb | inspect-glb | version".into()),
    };

    if let Err(err) = res {
        eprintln!("{{\"ok\":false,\"error\":\"{}\"}}", json_escape(&err));
        std::process::exit(1);
    }
}
