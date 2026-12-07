use std::fs;
use std::time::Instant;

use laravel::prelude::*;
use serde_json::json;

pub fn routes(route: &mut Router) {
    route.get("/version", async || Json(json!({ "laravel": laravel::VERSION })));
    route.get("/health", async || {
        Json(json!({
            "ok": true,
            "framework": "laravel-rust",
            "laravel": laravel::VERSION,
            "allocator": "mimalloc",
            "role": "high-ram-3d-glb"
        }))
    });
    route.get("/glb/inspect", inspect_glb);
}

async fn inspect_glb(request: Request) -> Json<serde_json::Value> {
    let start = Instant::now();
    let path = request
        .uri()
        .query()
        .and_then(|q| {
            q.split('&')
                .find_map(|pair| pair.strip_prefix("path="))
        })
        .unwrap_or("");

    if path.is_empty() {
        return Json(json!({ "valid": false, "error": "Parâmetro ?path= obrigatório" }));
    }

    match fs::read(path) {
        Ok(data) if data.len() >= 20 => {
            let magic = u32::from_le_bytes([data[0], data[1], data[2], data[3]]);
            let version = u32::from_le_bytes([data[4], data[5], data[6], data[7]]);
            Json(json!({
                "valid": magic == 0x46546C67 && version == 2,
                "framework": "laravel-rust",
                "file_size_bytes": data.len(),
                "duration_ms": start.elapsed().as_secs_f64() * 1000.0
            }))
        }
        Ok(_) => Json(json!({ "valid": false, "error": "GLB muito pequeno" })),
        Err(err) => Json(json!({ "valid": false, "error": err.to_string() })),
    }
}
