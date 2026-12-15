"""Minimal JSON interface for offline Chronos-2 inference on CPU."""

import argparse
import json
import math
import os
import sys


def validate(data, max_context=8192, max_horizon=256):
    if not isinstance(data, dict):
        raise ValueError("Input must be a JSON object")
    values = data.get("values")
    horizon = data.get("prediction_length", 12)
    if not isinstance(values, list) or not 2 <= len(values) <= max_context:
        raise ValueError(f"values must contain between 2 and {max_context} observations")
    if any(type(x) not in (int, float) or abs(x) > 3.4e38 or not math.isfinite(x) for x in values):
        raise ValueError("values must contain finite float32-compatible numbers")
    if type(horizon) is not int or not 1 <= horizon <= max_horizon:
        raise ValueError(f"prediction_length must be an integer between 1 and {max_horizon}")

    return values, horizon


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--smoke-test", action="store_true", help="Run a synthetic forecast")
    args = parser.parse_args()
    if args.smoke_test:
        data = {"values": [10 + math.sin(i / 4) for i in range(64)], "prediction_length": 4}
    else:
        try:
            data = json.load(sys.stdin)
        except (ValueError, UnicodeError) as exc:
            parser.error(f"Invalid JSON: {exc}")
    try:
        values, horizon = validate(data)
    except ValueError as exc:
        parser.error(str(exc))

    import torch
    from chronos import Chronos2Pipeline

    pipeline = Chronos2Pipeline.from_pretrained(
        os.environ.get("CHRONOS_MODEL_PATH", "/opt/chronos-model"),
        device_map="cpu",
        local_files_only=True,
    )
    with torch.inference_mode():
        quantiles, point = pipeline.predict_quantiles(
            inputs=torch.tensor(values, dtype=torch.float32).reshape(1, 1, -1),
            prediction_length=horizon,
            quantile_levels=[0.1, 0.5, 0.9],
        )
    if quantiles[0].shape != (1, horizon, 3) or point[0].shape != (1, horizon):
        raise RuntimeError("Unexpected forecast shape")
    print(json.dumps({
        "predictions": point[0][0].tolist(),
        "quantile_levels": [0.1, 0.5, 0.9],
        "quantiles": quantiles[0][0].tolist(),
    }, allow_nan=False))


if __name__ == "__main__":
    main()
