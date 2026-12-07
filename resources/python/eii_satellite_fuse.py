#!/usr/bin/env python3
"""
EII-satelite: Motor de fusão multi-fonte por quadra (GDAL + NumPy).
Combina ortomosaicos (OAM/Municipal), Esri World Imagery, CBERS-4A e Sentinel-2
em um único Cloud Optimized GeoTIFF (COG) alinhado e equalizado.
"""

import argparse
import json
import math
import os
import sys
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
    zoom: int = 17,
) -> Optional[gdal.Dataset]:
    minx, miny, maxx, maxy = bbox_3857
    tx0, ty1 = mercator_to_tile(minx, miny, zoom)
    tx1, ty0 = mercator_to_tile(maxx, maxy, zoom)

    cols = tx1 - tx0 + 1
    rows = ty1 - ty0 + 1
    if cols <= 0 or rows <= 0 or cols * rows > 64:
        return None

    mosaic = np.zeros((3, rows * TILE_SIZE, cols * TILE_SIZE), dtype=np.uint8)
    valid_tiles = 0

    for row_idx, ty in enumerate(range(ty0, ty1 + 1)):
        for col_idx, tx in enumerate(range(tx0, tx1 + 1)):
            url = url_template.replace("{z}", str(zoom)).replace("{x}", str(tx)).replace("{y}", str(ty))
            req = urllib.request.Request(url, headers={"User-Agent": "CCDAE-EII-Satelite/1.0"})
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
        mask = (arr[3] > 10) & (np.sum(rgb, axis=0) > 3.0)
    else:
        mask = np.sum(rgb, axis=0) > 3.0
    warped = None
    return rgb, mask


def phase_align(ref_rgb: np.ndarray, target_rgb: np.ndarray, target_mask: np.ndarray, max_shift: int = 10) -> Tuple[np.ndarray, np.ndarray]:
    """Alinhamento sub-pixel por correlação de fase FFT para reduzir deslocamento entre sensores."""
    ref_gray = np.mean(ref_rgb, axis=0)
    tgt_gray = np.mean(target_rgb, axis=0)
    if np.std(ref_gray) < 1e-3 or np.std(tgt_gray) < 1e-3:
        return target_rgb, target_mask

    f_ref = np.fft.fft2(ref_gray - np.mean(ref_gray))
    f_tgt = np.fft.fft2(tgt_gray - np.mean(tgt_gray))
    cross = f_ref * np.conj(f_tgt)
    denom = np.abs(cross) + 1e-9
    corr = np.real(np.fft.ifft2(cross / denom))

    h, w = corr.shape
    peak = np.unravel_index(np.argmax(corr), corr.shape)
    dy = int(peak[0] if peak[0] <= h // 2 else peak[0] - h)
    dx = int(peak[1] if peak[1] <= w // 2 else peak[1] - w)

    if abs(dy) > max_shift or abs(dx) > max_shift or (dy == 0 and dx == 0):
        return target_rgb, target_mask

    shifted_rgb = np.roll(target_rgb, shift=(dy, dx), axis=(1, 2))
    shifted_mask = np.roll(target_mask, shift=(dy, dx), axis=(0, 1))
    return shifted_rgb, shifted_mask


def match_radiometry(src_rgb: np.ndarray, src_mask: np.ndarray, ref_rgb: np.ndarray, ref_mask: np.ndarray) -> np.ndarray:
    overlap = src_mask & ref_mask
    if np.sum(overlap) < 64:
        return src_rgb
    matched = src_rgb.copy()
    for c in range(3):
        s_vals = src_rgb[c][overlap]
        r_vals = ref_rgb[c][overlap]
        s_std = max(1e-3, float(np.std(s_vals)))
        r_std = max(1e-3, float(np.std(r_vals)))
        s_mean = float(np.mean(s_vals))
        r_mean = float(np.mean(r_vals))
        matched[c] = np.clip((src_rgb[c] - s_mean) * (r_std / s_std) + r_mean, 0.0, 255.0)
    return matched


def sharpen_unsharp(rgb: np.ndarray, amount: float = 0.28) -> np.ndarray:
    """Realce leve de nitidez 3x3 para bordas de edificações."""
    blurred = (
        rgb
        + np.roll(rgb, 1, axis=1)
        + np.roll(rgb, -1, axis=1)
        + np.roll(rgb, 1, axis=2)
        + np.roll(rgb, -1, axis=2)
    ) / 5.0
    return np.clip(rgb + amount * (rgb - blurred), 0.0, 255.0)


def fuse_sources(
    bbox_4326: Tuple[float, float, float, float],
    sources: List[Dict[str, Any]],
    output_path: str,
    target_res_m: float = 0.30,
) -> Dict[str, Any]:
    minx, miny = lonlat_to_mercator(bbox_4326[0], bbox_4326[1])
    maxx, maxy = lonlat_to_mercator(bbox_4326[2], bbox_4326[3])
    bbox_3857 = (minx, miny, maxx, maxy)

    width = max(64, min(2048, int(round((maxx - minx) / target_res_m))))
    height = max(64, min(2048, int(round((maxy - miny) / target_res_m))))

    ordered = sorted(sources, key=lambda s: float(s.get("priority", 0)), reverse=True)
    layers: List[Tuple[Dict[str, Any], np.ndarray, np.ndarray]] = []

    for src in ordered:
        kind = src.get("kind", "gdal")
        url = src.get("url")
        if not url:
            continue

        ds = None
        if kind == "xyz":
            zoom = int(src.get("zoom", 17))
            ds = fetch_xyz_to_mem(url, bbox_3857, zoom=zoom)
        else:
            path = url if os.path.exists(url) else f"/vsicurl/{url}"
            try:
                ds = gdal.Open(path)
            except Exception:
                ds = None

        if ds is None:
            continue

        warped = warp_to_grid(ds, bbox_3857, width, height)
        ds = None
        if warped is None:
            continue

        rgb, mask = warped
        if np.sum(mask) < 16:
            continue
        layers.append((src, rgb, mask))

    if not layers:
        raise RuntimeError("Nenhuma fonte raster retornou pixels válidos para a quadra.")

    ref_src, ref_rgb, ref_mask = layers[0]
    acc_rgb = np.zeros((3, height, width), dtype=np.float32)
    acc_w = np.zeros((height, width), dtype=np.float32)
    used_codes: List[str] = []

    for idx, (src, rgb, mask) in enumerate(layers):
        weight = max(0.05, float(src.get("weight", 1.0)))
        if idx > 0:
            rgb, mask = phase_align(ref_rgb, rgb, mask)
            rgb = match_radiometry(rgb, mask, ref_rgb, ref_mask)

        w_map = np.where(mask, weight, 0.0).astype(np.float32)
        acc_rgb += rgb * w_map[None, :, :]
        acc_w += w_map
        used_codes.append(str(src.get("code", f"layer_{idx}")))

    valid = acc_w > 0.0
    fused = np.zeros((3, height, width), dtype=np.float32)
    for c in range(3):
        fused[c, valid] = acc_rgb[c, valid] / acc_w[valid]

    fused = sharpen_unsharp(fused, amount=0.28)
    out_u8 = np.clip(np.rint(fused), 0, 255).astype(np.uint8)

    os.makedirs(os.path.dirname(os.path.abspath(output_path)), exist_ok=True)
    mem_drv = gdal.GetDriverByName("MEM")
    mem_ds = mem_drv.Create("", width, height, 3, gdal.GDT_Byte)
    srs = osr.SpatialReference()
    srs.ImportFromEPSG(3857)
    mem_ds.SetProjection(srs.ExportToWkt())
    px_w = (maxx - minx) / width
    px_h = (maxy - miny) / height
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

    best_res = min(float(s.get("resolution_m", target_res_m)) for s, _, _ in layers)

    return {
        "output": output_path,
        "width": width,
        "height": height,
        "target_resolution_m": round((px_w + px_h) / 2.0, 4),
        "effective_best_resolution_m": round(best_res, 4),
        "sources_used": used_codes,
        "file_size_bytes": os.path.getsize(output_path),
    }


def main() -> None:
    parser = argparse.ArgumentParser(description="EII-satelite Multi-Source Block Fusion")
    parser.add_argument("--bbox", nargs=4, type=float, required=True, metavar=("MINX", "MINY", "MAXX", "MAXY"))
    parser.add_argument("--output", required=True)
    parser.add_argument("--target-res", type=float, default=0.30)
    parser.add_argument("--sources-json", required=True)
    args = parser.parse_args()

    sources = json.loads(args.sources_json)
    result = fuse_sources(tuple(args.bbox), sources, args.output, target_res_m=args.target_res)
    print(json.dumps(result))


if __name__ == "__main__":
    main()
