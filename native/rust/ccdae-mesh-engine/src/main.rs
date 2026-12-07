use std::env;
use std::io::{self, Read};

use ccdae_core::{build_glb_from_cmes, inspect_glb_file, json_escape};

fn cmd_build_glb(output_path: &str) -> Result<(), String> {
    let mut input = Vec::new();
    io::stdin()
        .read_to_end(&mut input)
        .map_err(|e| format!("Falha ao ler stdin: {e}"))?;

    let res = build_glb_from_cmes(&input, output_path)?;
    println!(
        "{{\"ok\":true,\"engine\":\"rust\",\"core\":\"ccdae-core\",\"polygon_count\":{},\"file_size_bytes\":{},\"duration_ms\":{:.2}}}",
        res.polygon_count, res.file_size_bytes, res.duration_ms
    );
    Ok(())
}

fn cmd_inspect_glb(path: &str) -> Result<(), String> {
    let res = inspect_glb_file(path)?;
    println!(
        "{{\"valid\":{},\"engine\":\"rust\",\"core\":\"ccdae-core\",\"gltf_version\":\"2.0\",\"file_size_bytes\":{},\"has_meshes\":{},\"has_materials\":{},\"duration_ms\":{:.2},\"path\":\"{}\"}}",
        res.valid,
        res.file_size_bytes,
        res.has_meshes,
        res.has_materials,
        res.duration_ms,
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
            println!("{{\"engine\":\"rust\",\"name\":\"ccdae-mesh-engine\",\"core\":\"ccdae-core\",\"version\":\"0.2.0\"}}");
            Ok(())
        }
        _ => Err("Subcomandos: build-glb | inspect-glb | version".into()),
    };

    if let Err(err) = res {
        eprintln!("{{\"ok\":false,\"error\":\"{}\"}}", json_escape(&err));
        std::process::exit(1);
    }
}
