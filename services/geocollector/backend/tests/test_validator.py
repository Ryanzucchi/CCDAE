import io
from PIL import Image, ImageDraw

from app.processing_engine.validator import validate_captured_image


def test_validator_rejects_blank_and_accepts_textured_image():
    blank = Image.new("RGB", (640, 360), color=(15, 23, 42))
    buf_blank = io.BytesIO()
    blank.save(buf_blank, format="JPEG")
    res_blank = validate_captured_image(buf_blank.getvalue(), expected_width=640, expected_height=360, min_bytes=100)
    assert not res_blank.valid

    textured = Image.new("RGB", (640, 360), color=(15, 23, 42))
    draw = ImageDraw.Draw(textured)
    for i in range(0, 640, 20):
        draw.line([(i, 0), (640 - i, 360)], fill=(56, 189, 248), width=3)
    buf_tex = io.BytesIO()
    textured.save(buf_tex, format="JPEG", quality=92)
    res_tex = validate_captured_image(buf_tex.getvalue(), expected_width=640, expected_height=360, min_bytes=100)
    assert res_tex.valid
