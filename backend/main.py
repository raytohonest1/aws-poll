"""
FastAPI 딥페이크 탐지 서버
엔드포인트: /detect, /detect/batch, /health
"""

import io
import base64
import numpy as np
import cv2
from PIL import Image
from fastapi import FastAPI, File, UploadFile, HTTPException
from fastapi.middleware.cors import CORSMiddleware
from fastapi.responses import JSONResponse

from model import get_detector
from face_detector import detect_faces, crop_face

app = FastAPI(title="Deepfake Detector API", version="1.0.0")

app.add_middleware(
    CORSMiddleware,
    allow_origins=["*"],
    allow_methods=["*"],
    allow_headers=["*"],
)


def _read_image(upload: UploadFile) -> tuple[Image.Image, np.ndarray]:
    """업로드 파일 → (PIL RGB, OpenCV BGR)"""
    data = upload.file.read()
    pil = Image.open(io.BytesIO(data)).convert("RGB")
    bgr = cv2.cvtColor(np.array(pil), cv2.COLOR_RGB2BGR)
    return pil, bgr


def _run_detection(pil: Image.Image, bgr: np.ndarray) -> dict:
    detector = get_detector()
    faces = detect_faces(bgr)

    if faces:
        # 가장 큰 얼굴 선택
        face_box = max(faces, key=lambda b: b[2] * b[3])
        face_bgr = crop_face(bgr, face_box)
        face_pil = Image.fromarray(cv2.cvtColor(face_bgr, cv2.COLOR_BGR2RGB))
        result = detector.predict(face_pil)
        result["face_detected"] = True
        result["face_count"] = len(faces)
    else:
        # 얼굴 없으면 전체 이미지 fallback
        result = detector.predict(pil)
        result["face_detected"] = False
        result["face_count"] = 0

    return result


@app.get("/health")
def health():
    detector = get_detector()
    return {
        "status": "ok",
        "demo_mode": detector.demo_mode,
        "device": str(detector.model.parameters().__next__().device),
    }


@app.post("/detect")
async def detect(file: UploadFile = File(...)):
    if not file.content_type.startswith("image/"):
        raise HTTPException(status_code=400, detail="이미지 파일만 업로드 가능합니다.")
    try:
        pil, bgr = _read_image(file)
    except Exception:
        raise HTTPException(status_code=400, detail="이미지를 읽을 수 없습니다.")

    result = _run_detection(pil, bgr)

    # 원본 이미지 base64 포함
    buf = io.BytesIO()
    pil.save(buf, format="JPEG", quality=85)
    result["original_b64"] = base64.b64encode(buf.getvalue()).decode()
    result["filename"] = file.filename
    return JSONResponse(result)


@app.post("/detect/batch")
async def detect_batch(files: list[UploadFile] = File(...)):
    if len(files) > 10:
        raise HTTPException(status_code=400, detail="한 번에 최대 10개까지 처리 가능합니다.")

    results = []
    for f in files:
        if not f.content_type.startswith("image/"):
            results.append({"filename": f.filename, "error": "이미지 파일이 아닙니다."})
            continue
        try:
            pil, bgr = _read_image(f)
            r = _run_detection(pil, bgr)
            r["filename"] = f.filename
            results.append(r)
        except Exception as e:
            results.append({"filename": f.filename, "error": str(e)})

    return JSONResponse({"results": results, "count": len(results)})


if __name__ == "__main__":
    import uvicorn
    uvicorn.run("main:app", host="0.0.0.0", port=8000, reload=True)
