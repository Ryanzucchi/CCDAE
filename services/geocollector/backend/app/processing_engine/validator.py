import io
from dataclasses import dataclass
from PIL import Image, ImageStat


@dataclass(frozen=True)
class ValidationResult:
    valid: bool
    width: int
    height: int
    size_bytes: int
    reason: str | None = None


def validate_captured_image(
    data: bytes,
    expected_width: int | None = None,
    expected_height: int | None = None,
    min_bytes: int = 2048,
) -> ValidationResult:
    if not data or len(data) < min_bytes:
        return ValidationResult(
            valid=False,
            width=0,
            height=0,
            size_bytes=len(data) if data else 0,
            reason=f"Image payload too small ({len(data) if data else 0} bytes)",
        )

    try:
        with Image.open(io.BytesIO(data)) as img:
            img.verify()
        with Image.open(io.BytesIO(data)) as img:
            rgb = img.convert("RGB")
            width, height = rgb.size
            if expected_width and width != expected_width:
                return ValidationResult(False, width, height, len(data), f"Unexpected width {width} != {expected_width}")
            if expected_height and height != expected_height:
                return ValidationResult(False, width, height, len(data), f"Unexpected height {height} != {expected_height}")

            stat = ImageStat.Stat(rgb)
            if max(stat.mean) < 12.0 or max(stat.stddev) < 8.0:
                return ValidationResult(False, width, height, len(data), "Captured frame appears blank or dark")

            return ValidationResult(True, width, height, len(data), None)
    except Exception as exc:  # noqa: BLE001
        return ValidationResult(False, 0, 0, len(data), f"Invalid image: {exc}")
