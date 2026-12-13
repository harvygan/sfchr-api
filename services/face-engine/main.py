from __future__ import annotations

import base64
import hmac
import io
import os
import secrets
from pathlib import Path
from typing import Annotated

import cv2
import numpy as np
import torch
import torch.nn.functional as F
from fastapi import FastAPI, File, Form, Header, HTTPException, UploadFile

ROOT = Path(os.environ.get("FACE_ENGINE_MODEL_DIR", "/models"))
TOKEN = os.environ.get("FACE_ENGINE_TOKEN", "")
SIMILARITY_THRESHOLD = float(os.environ.get("FACE_MATCH_THRESHOLD", "0.363"))
LIVE_THRESHOLD = float(os.environ.get("FACE_LIVE_THRESHOLD", "0.75"))
MODEL_VERSION = "opencv-yunet-2023mar+sface-2021dec+minifasnet-v1se-v2"

app = FastAPI(docs_url=None, redoc_url=None, openapi_url=None)


def _authorize(authorization: str | None) -> None:
    supplied = (authorization or "").removeprefix("Bearer ").strip()
    if not TOKEN or not hmac.compare_digest(supplied, TOKEN):
        raise HTTPException(status_code=401, detail="Unauthorized")


def _models():
    yunet = cv2.FaceDetectorYN.create(
        str(ROOT / "face_detection_yunet_2023mar.onnx"), "", (640, 640),
        0.85, 0.3, 5000,
    )
    sface = cv2.FaceRecognizerSF.create(
        str(ROOT / "face_recognition_sface_2021dec.onnx"), "",
    )
    # The upstream MiniFASNet implementation and checkpoint are pinned in the
    # service image. Keep inference on CPU so no employee media leaves this host.
    from src.model_lib.MiniFASNet import MiniFASNetV1SE, MiniFASNetV2

    spoof_models = []
    for filename, factory in (
        ("2.7_80x80_MiniFASNetV2.pth", MiniFASNetV2),
        ("4_0_0_80x80_MiniFASNetV1SE.pth", MiniFASNetV1SE),
    ):
        model = factory(conv6_kernel=(5, 5)).cpu()
        state = torch.load(ROOT / filename, map_location="cpu", weights_only=True)
        if state and next(iter(state)).startswith("module."):
            state = {key[7:]: value for key, value in state.items()}
        model.load_state_dict(state)
        model.eval()
        spoof_models.append((filename, model))
    return yunet, sface, spoof_models


try:
    DETECTOR, RECOGNIZER, SPOOF_MODELS = _models()
except Exception as error:  # Fail closed when a model is absent or invalid.
    raise RuntimeError("Face inference models are unavailable") from error


async def _decode_uploads(files: list[UploadFile]) -> list[np.ndarray]:
    if not 3 <= len(files) <= 8:
        raise HTTPException(status_code=422, detail="Invalid capture sequence")
    frames = []
    for upload in files:
        raw = await upload.read(2_000_001)
        if len(raw) > 2_000_000:
            raise HTTPException(status_code=413, detail="Capture too large")
        image = cv2.imdecode(np.frombuffer(raw, dtype=np.uint8), cv2.IMREAD_COLOR)
        if image is None or image.size == 0 or max(image.shape[:2]) > 4096:
            raise HTTPException(status_code=422, detail="Invalid camera capture")
        frames.append(image)
    return frames


def _face(frame: np.ndarray):
    height, width = frame.shape[:2]
    DETECTOR.setInputSize((width, height))
    _, faces = DETECTOR.detect(frame)
    if faces is None or len(faces) != 1:
        raise HTTPException(status_code=422, detail="Keep one face in view")
    face = faces[0]
    x, y, w, h = map(float, face[:4])
    if min(w, h) < 110 or w * h < width * height * 0.025:
        raise HTTPException(status_code=422, detail="Move closer to the camera")
    crop = frame[max(0, int(y)):min(height, int(y + h)), max(0, int(x)):min(width, int(x + w))]
    if crop.size == 0:
        raise HTTPException(status_code=422, detail="Face is not fully visible")
    gray = cv2.cvtColor(crop, cv2.COLOR_BGR2GRAY)
    brightness = float(gray.mean())
    blur = float(cv2.Laplacian(gray, cv2.CV_64F).var())
    if brightness < 35 or brightness > 225:
        raise HTTPException(status_code=422, detail="Improve the lighting and retry")
    if blur < 35:
        raise HTTPException(status_code=422, detail="Hold the camera steady and retry")
    return face, (x, y, w, h)


def _live_probability(frame: np.ndarray, bbox: tuple[float, float, float, float]) -> float:
    height, width = frame.shape[:2]
    x, y, w, h = bbox
    scores = []
    for filename, model in SPOOF_MODELS:
        scale = 2.7 if filename.startswith("2.7_") else 4.0
        scale = min(scale, (height - 1) / h, (width - 1) / w)
        cx, cy = x + w / 2, y + h / 2
        left, top = max(0, int(cx - w * scale / 2)), max(0, int(cy - h * scale / 2))
        right, bottom = min(width, int(cx + w * scale / 2)), min(height, int(cy + h * scale / 2))
        patch = cv2.resize(frame[top:bottom, left:right], (80, 80), interpolation=cv2.INTER_LINEAR)
        tensor = torch.from_numpy(patch.transpose(2, 0, 1).copy()).float().div_(255.0).unsqueeze(0)
        with torch.inference_mode():
            probability = F.softmax(model(tensor), dim=1).squeeze(0).numpy()
        scores.append(probability)
    ensemble = np.mean(np.stack(scores), axis=0)
    if int(np.argmax(ensemble)) != 1:
        return 0.0
    return float(ensemble[1])


def _challenge_changed(faces: list[np.ndarray], direction: str) -> bool:
    # YuNet landmarks: right eye, left eye, nose, right mouth, left mouth.
    offsets = []
    for face in faces:
        landmarks = face[4:14].reshape(5, 2)
        eye_mid = (landmarks[0] + landmarks[1]) / 2
        eye_span = max(float(np.linalg.norm(landmarks[0] - landmarks[1])), 1.0)
        offsets.append(float((landmarks[2][0] - eye_mid[0]) / eye_span))
    delta = float(np.median(offsets[-2:]) - np.median(offsets[:2]))
    expected = 1 if direction == "turn_right" else -1
    return delta * expected >= 0.12


def _analyse(frames: list[np.ndarray], direction: str) -> tuple[list[np.ndarray], np.ndarray]:
    detected = []
    boxes = []
    live = []
    for frame in frames:
        face, bbox = _face(frame)
        detected.append(face)
        boxes.append(bbox)
        live.append(_live_probability(frame, bbox))
    if not _challenge_changed(detected, direction):
        raise HTTPException(status_code=422, detail="Follow the live scan instruction and retry")
    if sum(score >= LIVE_THRESHOLD for score in live) < 3:
        raise HTTPException(status_code=422, detail="Live face verification failed")
    return detected, np.asarray(live, dtype=np.float32)


def _template(frames: list[np.ndarray], faces: list[np.ndarray]) -> list[float]:
    vectors = []
    for frame, face in zip(frames, faces):
        aligned = RECOGNIZER.alignCrop(frame, face)
        vector = RECOGNIZER.feature(aligned).reshape(-1).astype(np.float32)
        norm = float(np.linalg.norm(vector))
        if norm <= 0:
            raise HTTPException(status_code=422, detail="Face image could not be verified")
        vectors.append(vector / norm)
    mean = np.mean(np.stack(vectors), axis=0)
    mean /= max(float(np.linalg.norm(mean)), 1e-12)
    return [float(value) for value in mean]


@app.get("/health")
def health():
    return {"ok": True, "model_version": MODEL_VERSION}


@app.post("/v1/enrollment-template")
async def enrollment_template(
    files: Annotated[list[UploadFile], File()],
    direction: Annotated[str, Form()],
    authorization: Annotated[str | None, Header()] = None,
):
    _authorize(authorization)
    if direction not in {"turn_left", "turn_right"}:
        raise HTTPException(status_code=422, detail="Invalid live scan instruction")
    frames = await _decode_uploads(files)
    detected, _ = _analyse(frames, direction)
    return {"template": _template(frames, detected), "model_version": MODEL_VERSION}


@app.post("/v1/verify")
async def verify(
    files: Annotated[list[UploadFile], File()],
    direction: Annotated[str, Form()],
    reference_template: Annotated[str, Form()],
    authorization: Annotated[str | None, Header()] = None,
):
    _authorize(authorization)
    if direction not in {"turn_left", "turn_right"}:
        raise HTTPException(status_code=422, detail="Invalid live scan instruction")
    frames = await _decode_uploads(files)
    detected, _ = _analyse(frames, direction)
    candidate = np.asarray(_template(frames, detected), dtype=np.float32)
    try:
        reference = np.asarray([float(value) for value in reference_template.split(",")], dtype=np.float32)
    except ValueError as error:
        raise HTTPException(status_code=422, detail="Invalid biometric reference") from error
    if reference.shape != candidate.shape or not np.all(np.isfinite(reference)):
        raise HTTPException(status_code=422, detail="Invalid biometric reference")
    reference /= max(float(np.linalg.norm(reference)), 1e-12)
    similarity = float(np.dot(candidate, reference))
    return {"matched": similarity >= SIMILARITY_THRESHOLD, "model_version": MODEL_VERSION}
