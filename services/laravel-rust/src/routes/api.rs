use ccdae_core::{aggregate_density_grid, inspect_glb_file};
use laravel::prelude::*;
use serde_json::json;

pub fn routes(route: &mut Router) {
    route.get("/version", async || Json(json!({ "laravel": laravel::VERSION })));
    route.get("/health", async || {
        Json(json!({
            "ok": true,
            "framework": "laravel-rust",
            "core": "ccdae-core",
            "laravel": laravel::VERSION,
            "allocator": "mimalloc",
            "role": "high-ram-3d-glb-spatial"
        }))
    });
    route.get("/glb/inspect", inspect_glb);
    route.get("/spatial/density-sample", density_sample);
}

async fn inspect_glb(request: Request) -> Json<serde_json::Value> {
    let path = request
        .uri()
        .query()
        .and_then(|q| q.split('&').find_map(|pair| pair.strip_prefix("path=")))
        .unwrap_or("");

    if path.is_empty() {
        return Json(json!({ "valid": false, "error": "Parâmetro ?path= obrigatório" }));
    }

    match inspect_glb_file(path) {
        Ok(res) => Json(json!({
            "valid": res.valid,
            "framework": "laravel-rust",
            "core": "ccdae-core",
            "file_size_bytes": res.file_size_bytes,
            "has_meshes": res.has_meshes,
            "has_materials": res.has_materials,
            "duration_ms": res.duration_ms
        })),
        Err(err) => Json(json!({ "valid": false, "error": err })),
    }
}

async fn density_sample() -> Json<serde_json::Value> {
    let cells = aggregate_density_grid(&[(-57.6789, -16.0714), (-57.6788, -16.0713)], 0.00115);
    Json(json!({
        "ok": true,
        "framework": "laravel-rust",
        "core": "ccdae-core",
        "cells": cells.len()
    }))
}
