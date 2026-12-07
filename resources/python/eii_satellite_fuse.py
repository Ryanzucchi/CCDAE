#!/usr/bin/env python3
"""
EII-satelite: Pipeline de fusão limpa (sem nuvens, prioridade estrita de resolução)
+ Super-Resolução Local com IA (Real-ESRGAN x4 ONNX em CPU).
"""

import argparse
import json
import math
import os
import urllib.request
from typing import Any, Dict, List, Optional, Tuple

import numpy as np
from osgeo import gdal, osr

gdal.UseExceptions()
gdal.SetConfigOption("GDAL_HTTP_TIMEOUT", "6")
gdal.SetConfigOption("GDAL_HTTP_MAX_RETRY", "1")
gdal.SetConfigOption("GDAL_DISABLE_READDIR_ON_OPEN", "EMPTY_DIR")

ORIGIN_SHIFT = 20037508.342789244
TILE_SIZE = 256
DEFAULT_ONNX_PATH = "/var/www/html/storage/app/private/iptu/models/ai/realesrgan.onnx"


def lonlat_to_mercator(lon: float, lat: float) -> Tuple[float, float]:
    mx = lon * ORIGIN_SHIFT / 180.0
    lat_c = max(-85.05112878, min(85.05112878, lat))
    my = math.log(math.tan((90.0 + lat_c) * math.pi / 360.0)) * ORIGIN_SHIFT / math.pi
    return mx, my


def mercator_to_tile(mx: float, my: float, zoom: int) -> Tuple[int, int]:
    res = (2.0 * ORIGIN_SHIFT) / (TILE_SIZE * (2 ** zoom))
    px = (mx + ORIGIN_SHIFT) / res
    py = (ORIGIN_SHIFT - my) / res
    tx = int(math.floor(px / TILE_SIZE))
    ty = int(math.floor(py / TILE_SIZE))
    max_t = (2 ** zoom) - 1
    return max(0, min(max_t, tx)), max(0, min(max_t, ty))


def tile_bounds_mercator(tx: int, ty: int, zoom: int) -> Tuple[float, float, float, float]:
    res = (2.0 * ORIGIN_SHIFT) / (TILE_SIZE * (2 ** zoom))
    minx = tx * TILE_SIZE * res - ORIGIN_SHIFT
    maxx = (tx + 1) * TILE_SIZE * res - ORIGIN_SHIFT
    maxy = ORIGIN_SHIFT - ty * TILE_SIZE * res
    miny = ORIGIN_SHIFT - (ty + 1) * TILE_SIZE * res
    return minx, miny, maxx, maxy


def fetch_xyz_to_mem(
    url_template: str,
    bbox_3857: Tuple[float, float, float, float],
    zoom: int = 18,
) -> Optional[gdal.Dataset]:
    minx, miny, maxx, maxy = bbox_3857
    tx0, ty1 = mercator_to_tile(minx, miny, zoom)
    tx1, ty0 = mercator_to_tile(maxx, maxy, zoom)

    cols = tx1 - tx0 + 1
    rows = ty1 - ty0 + 1
    if cols <= 0 or rows <= 0 or cols * rows > 144:
        if zoom > 16:
            return fetch_xyz_to_mem(url_template, bbox_3857, zoom=zoom - 1)
        return None

    mosaic = np.zeros((3, rows * TILE_SIZE, cols * TILE_SIZE), dtype=np.uint8)
    valid_tiles = 0

    for row_idx, ty in enumerate(range(ty0, ty1 + 1)):
        for col_idx, tx in enumerate(range(tx0, tx1 + 1)):
            url = url_template.replace("{z}", str(zoom)).replace("{x}", str(tx)).replace("{y}", str(ty))
            req = urllib.request.Request(url, headers={"User-Agent": "CCDAE-EII-Satelite/2.0"})
            try:
                with urllib.request.urlopen(req, timeout=8) as resp:
                    raw = resp.read()
                vpath = f"/vsimem/eii_tile_{zoom}_{tx}_{ty}.bin"
                gdal.FileFromMemBuffer(vpath, raw)
                ds = gdal.Open(vpath)
                if ds is not None and ds.RasterCount >= 3:
                    arr = ds.ReadAsArray()[:3]
                    y0 = row_idx * TILE_SIZE
                    x0 = col_idx * TILE_SIZE
                    mosaic[:, y0 : y0 + TILE_SIZE, x0 : x0 + TILE_SIZE] = arr
                    valid_tiles += 1
                ds = None
                gdal.Unlink(vpath)
            except Exception:
                continue

    if valid_tiles == 0:
        if zoom > 16:
            return fetch_xyz_to_mem(url_template, bbox_3857, zoom=zoom - 1)
        return None

    b0_minx, _, _, b0_maxy = tile_bounds_mercator(tx0, ty0, zoom)
    _, _, b1_maxx, b1_miny = tile_bounds_mercator(tx1, ty1, zoom)
    px_w = (b1_maxx - b0_minx) / (cols * TILE_SIZE)
    px_h = (b0_maxy - b1_miny) / (rows * TILE_SIZE)

    mem_drv = gdal.GetDriverByName("MEM")
    out_ds = mem_drv.Create("", cols * TILE_SIZE, rows * TILE_SIZE, 3, gdal.GDT_Byte)
    srs = osr.SpatialReference()
    srs.ImportFromEPSG(3857)
    out_ds.SetProjection(srs.ExportToWkt())
    out_ds.SetGeoTransform((b0_minx, px_w, 0.0, b0_maxy, 0.0, -px_h))
    for b in range(3):
        out_ds.GetRasterBand(b + 1).WriteArray(mosaic[b])
    return out_ds


def warp_to_grid(
    src_ds: Any,
    bbox_3857: Tuple[float, float, float, float],
    width: int,
    height: int,
    filter_clouds: bool = False,
) -> Optional[Tuple[np.ndarray, np.ndarray]]:
    minx, miny, maxx, maxy = bbox_3857
    warped = gdal.Warp(
        "",
        src_ds,
        format="MEM",
        dstSRS="EPSG:3857",
        outputBounds=(minx, miny, maxx, maxy),
        width=width,
        height=height,
        resampleAlg=gdal.GRA_Lanczos,
        dstAlpha=True,
    )
    if warped is None or warped.RasterCount < 3:
        return None

    arr = warped.ReadAsArray()
    rgb = np.clip(arr[:3].astype(np.float32), 0.0, 255.0)
    if arr.shape[0] >= 4:
        mask = (arr[3] > 10) & (np.sum(rgb, axis=0) > 6.0)
    else:
        mask = np.sum(rgb, axis=0) > 6.0

    if filter_clouds:
        # Remove pixels de nuvem/neblina densa (muito claros e com baixa saturação cromática)
        c_max = np.max(rgb, axis=0)
        c_min = np.min(rgb, axis=0)
        cloud_mask = (c_min > 195.0) & ((c_max - c_min) < 28.0)
        mask = mask & (~cloud_mask)

    warped = None
    return rgb, mask


def run_realesrgan_onnx(rgb_u8: np.ndarray, onnx_path: str) -> Tuple[np.ndarray, bool]:
    """
    Executa super-resolução Real-ESRGAN x4 em blocos 256x256 (saída 1024x1024) usando ONNX Runtime CPU.
    """
    if not onnx_path or not os.path.exists(onnx_path):
        return rgb_u8, False

    try:
        import onnxruntime as ort
    except Exception:
        return rgb_u8, False

    sess = ort.InferenceSession(onnx_path, providers=["CPUExecutionProvider"])
    input_name = sess.get_inputs()[0].name
    tile_in = 256
    scale = 4
    pad = 16
    step = tile_in - 2 * pad  # 224 px úteis por tile

    _, h, w = rgb_u8.shape
    out_h, out_w = h * scale, w * scale
    out_rgb = np.zeros((3, out_h, out_w), dtype=np.uint8)

    img_f = rgb_u8.astype(np.float32) / 255.0

    for y in range(0, h, step):
        for x in range(0, w, step):
            x0 = max(0, x - pad)
            y0 = max(0, y - pad)
            x1 = min(w, x0 + tile_in)
            y1 = min(h, y0 + tile_in)

            patch = np.zeros((3, tile_in, tile_in), dtype=np.float32)
            ph, pw = y1 - y0, x1 - x0
            patch[:, :ph, :pw] = img_f[:, y0:y1, x0:x1]

            pred = sess.run(None, {input_name: patch[None, :, :, :]})[0][0]
            pred_u8 = np.clip(np.rint(pred * 255.0), 0, 255).astype(np.uint8)

            valid_x0 = x - x0
            valid_y0 = y - y0
            valid_w = min(step, w - x)
            valid_h = min(step, h - y)

            oy0 = y * scale
            ox0 = x * scale
            py0 = valid_y0 * scale
            px0 = valid_x0 * scale
            out_rgb[:, oy0 : oy0 + valid_h * scale, ox0 : ox0 + valid_w * scale] = pred_u8[
                :, py0 : py0 + valid_h * scale, px0 : px0 + valid_w * scale
            ]

    return out_rgb, True


def fuse_sources(
    bbox_4326: Tuple[float, float, float, float],
    sources: List[Dict[str, Any]],
    output_path: str,
    target_res_m: float = 0.60,
    use_ai: bool = True,
    onnx_path: str = DEFAULT_ONNX_PATH,
) -> Dict[str, Any]:
    minx, miny = lonlat_to_mercator(bbox_4326[0], bbox_4326[1])
    maxx, maxy = lonlat_to_mercator(bbox_4326[2], bbox_4326[3])
    bbox_3857 = (minx, miny, maxx, maxy)

    # Grade base na resolução nativa da melhor camada (ex: ~0.60 m/px) para depois a IA ampliar 4x (~0.15 m/px)
    base_res = max(0.25, target_res_m)
    width = max(64, min(512, int(round((maxx - minx) / base_res))))
    height = max(64, min(512, int(round((maxy - miny) / base_res))))

    # Prioridade estrita: maior resolução primeiro; camadas inferiores só preenchem pixels faltantes (sem borrar)
    ordered = sorted(sources, key=lambda s: float(s.get("priority", 0)), reverse=True)
    canvas = np.zeros((3, height, width), dtype=np.float32)
    filled = np.zeros((height, width), dtype=bool)
    used_codes: List[str] = []
    best_res = base_res

    for src in ordered:
        if np.all(filled):
            break

        kind = src.get("kind", "gdal")
        url = src.get("url")
        if not url:
            continue

        ds = None
        if kind == "xyz":
            zoom = int(src.get("zoom", 18))
            ds = fetch_xyz_to_mem(url, bbox_3857, zoom=zoom)
        else:
            path = url if os.path.exists(url) else f"/vsicurl/{url}"
            try:
                ds = gdal.Open(path)
            except Exception:
                ds = None

        if ds is None:
            continue

        is_coarse_sat = str(src.get("code", "")) in ("sentinel2", "cbers4a")
        warped = warp_to_grid(ds, bbox_3857, width, height, filter_clouds=is_coarse_sat)
        ds = None
        if warped is None:
            continue

        rgb, mask = warped
        take = mask & (~filled)
        if np.sum(take) < 16:
            continue

        for c in range(3):
            canvas[c, take] = rgb[c, take]
        filled |= take
        used_codes.append(str(src.get("code", "layer")))
        best_res = min(best_res, float(src.get("resolution_m", base_res)))

    if not np.any(filled):
        raise RuntimeError("Nenhuma fonte raster retornou pixels válidos para a quadra.")

    base_u8 = np.clip(np.rint(canvas), 0, 255).astype(np.uint8)
    ai_upscaled = False
    if use_ai:
        out_u8, ai_upscaled = run_realesrgan_onnx(base_u8, onnx_path)
    else:
        out_u8 = base_u8

    out_c, out_h, out_w = out_u8.shape
    os.makedirs(os.path.dirname(os.path.abspath(output_path)), exist_ok=True)
    mem_drv = gdal.GetDriverByName("MEM")
    mem_ds = mem_drv.Create("", out_w, out_h, 3, gdal.GDT_Byte)
    srs = osr.SpatialReference()
    srs.ImportFromEPSG(3857)
    mem_ds.SetProjection(srs.ExportToWkt())
    px_w = (maxx - minx) / out_w
    px_h = (maxy - miny) / out_h
    mem_ds.SetGeoTransform((minx, px_w, 0.0, maxy, 0.0, -px_h))
    for b in range(3):
        mem_ds.GetRasterBand(b + 1).WriteArray(out_u8[b])

    gdal.Translate(
        output_path,
        mem_ds,
        format="COG",
        creationOptions=["COMPRESS=DEFLATE", "PREDICTOR=2", "OVERVIEWS=IGNORE_EXISTING"],
    )
    mem_ds = None

    return {
        "output": output_path,
        "width": out_w,
        "height": out_h,
        "target_resolution_m": round((px_w + px_h) / 2.0, 4),
        "effective_best_resolution_m": round(best_res / (4.0 if ai_upscaled else 1.0), 4),
        "sources_used": used_codes,
        "ai_upscaled": ai_upscaled,
        "ai_model": "realesrgan-x4-onnx" if ai_upscaled else None,
        "file_size_bytes": os.path.getsize(output_path),
    }


def main() -> None:
    parser = argparse.ArgumentParser(description="EII-satelite Cloud-Free + Real-ESRGAN ONNX Fusion")
    parser.add_argument("--bbox", nargs=4, type=float, required=True, metavar=("MINX", "MINY", "MAXX", "MAXY"))
    parser.add_argument("--output", required=True)
    parser.add_argument("--target-res", type=float, default=0.60)
    parser.add_argument("--sources-json", required=True)
    parser.add_argument("--no-ai", action="store_true")
    parser.add_argument("--onnx-path", default=DEFAULT_ONNX_PATH)
    args = parser.parse_args()

    sources = json.loads(args.sources_json)
    result = fuse_sources(
        tuple(args.bbox),
        sources,
        args.output,
        target_res_m=args.target_res,
        use_ai=not args.no_ai,
        onnx_path=args.onnx_path,
    )
    print(json.dumps(result))


if __name__ == "__main__":
    main()
