from __future__ import annotations

import hashlib
import os
import tempfile
import urllib.request
from pathlib import Path

DESTINATION = Path(os.environ.get("FACE_ENGINE_MODEL_DIR", "/models"))
MINIVISION_REVISION = "b6d5f04ad78778917853b25c778acef6d5626d15"
OPENCV_REVISION = "48b10fa505aeb51fbd127fc60a5c660040e823b7"
FILES = {
    "2.7_80x80_MiniFASNetV2.pth": (
        f"https://raw.githubusercontent.com/minivision-ai/Silent-Face-Anti-Spoofing/{MINIVISION_REVISION}/resources/anti_spoof_models/2.7_80x80_MiniFASNetV2.pth",
        "a5eb02e1843f19b5386b953cc4c9f011c3f985d0ee2bb9819eea9a142099bec0",
    ),
    "4_0_0_80x80_MiniFASNetV1SE.pth": (
        f"https://raw.githubusercontent.com/minivision-ai/Silent-Face-Anti-Spoofing/{MINIVISION_REVISION}/resources/anti_spoof_models/4_0_0_80x80_MiniFASNetV1SE.pth",
        "84ee1d37d96894d5e82de5a57df044ef80a58be2b218b5ed7cdfd875ec2f5990",
    ),
    "Widerface-RetinaFace.caffemodel": (
        f"https://raw.githubusercontent.com/minivision-ai/Silent-Face-Anti-Spoofing/{MINIVISION_REVISION}/resources/detection_model/Widerface-RetinaFace.caffemodel",
        "d08338a2c207df16a9c566f767fea67fb43ba6fff76ce11e938fe3fabefb9402",
    ),
    "deploy.prototxt": (
        f"https://raw.githubusercontent.com/minivision-ai/Silent-Face-Anti-Spoofing/{MINIVISION_REVISION}/resources/detection_model/deploy.prototxt",
        "9fe2f141b4baee039ed9442da2833e216af40a6ff3e639e7b39258812bcda808",
    ),
    "face_detection_yunet_2023mar.onnx": (
        f"https://media.githubusercontent.com/media/opencv/opencv_zoo/{OPENCV_REVISION}/models/face_detection_yunet/face_detection_yunet_2023mar.onnx",
        "8f2383e4dd3cfbb4553ea8718107fc0423210dc964f9f4280604804ed2552fa4",
    ),
    "face_recognition_sface_2021dec.onnx": (
        f"https://media.githubusercontent.com/media/opencv/opencv_zoo/{OPENCV_REVISION}/models/face_recognition_sface/face_recognition_sface_2021dec.onnx",
        "0ba9fbfa01b5270c96627c4ef784da859931e02f04419c829e83484087c34e79",
    ),
}


def main() -> None:
    DESTINATION.mkdir(parents=True, exist_ok=True)
    for filename, (url, expected_hash) in FILES.items():
        target = DESTINATION / filename
        if target.exists() and hashlib.sha256(target.read_bytes()).hexdigest() == expected_hash:
            continue
        with tempfile.NamedTemporaryFile(dir=DESTINATION, delete=False) as temporary:
            temporary_path = Path(temporary.name)
        try:
            urllib.request.urlretrieve(url, temporary_path)
            digest = hashlib.sha256(temporary_path.read_bytes()).hexdigest()
            if digest != expected_hash:
                raise RuntimeError(f"Model digest mismatch for {filename}")
            temporary_path.replace(target)
        finally:
            temporary_path.unlink(missing_ok=True)


if __name__ == "__main__":
    main()
