"""
얼굴 검출 모듈
OpenCV DNN (ResNet SSD) 우선 사용, 실패 시 Haar Cascade fallback
"""

import cv2
import numpy as np
from pathlib import Path

# DNN 모델 경로 (없으면 Haar fallback)
_DNN_PROTO = Path(__file__).parent / "weights" / "deploy.prototxt"
_DNN_MODEL = Path(__file__).parent / "weights" / "res10_300x300_ssd_iter_140000.caffemodel"

_net = None
_haar = None


def _load_dnn():
    global _net
    if _net is not None:
        return _net
    if _DNN_PROTO.exists() and _DNN_MODEL.exists():
        _net = cv2.dnn.readNetFromCaffe(str(_DNN_PROTO), str(_DNN_MODEL))
    return _net


def _load_haar():
    global _haar
    if _haar is not None:
        return _haar
    _haar = cv2.CascadeClassifier(cv2.data.haarcascades + "haarcascade_frontalface_default.xml")
    return _haar


def detect_faces(img_bgr: np.ndarray) -> list[tuple[int, int, int, int]]:
    """
    얼굴 바운딩 박스 목록 반환 [(x, y, w, h), ...]
    얼굴 없으면 빈 리스트
    """
    h, w = img_bgr.shape[:2]
    net = _load_dnn()

    if net is not None:
        blob = cv2.dnn.blobFromImage(cv2.resize(img_bgr, (300, 300)), 1.0,
                                     (300, 300), (104.0, 177.0, 123.0))
        net.setInput(blob)
        detections = net.forward()
        boxes = []
        for i in range(detections.shape[2]):
            confidence = detections[0, 0, i, 2]
            if confidence > 0.5:
                box = detections[0, 0, i, 3:7] * np.array([w, h, w, h])
                x1, y1, x2, y2 = box.astype(int)
                x1, y1 = max(0, x1), max(0, y1)
                x2, y2 = min(w, x2), min(h, y2)
                boxes.append((x1, y1, x2 - x1, y2 - y1))
        return boxes

    # Haar fallback
    haar = _load_haar()
    gray = cv2.cvtColor(img_bgr, cv2.COLOR_BGR2GRAY)
    faces = haar.detectMultiScale(gray, scaleFactor=1.1, minNeighbors=5, minSize=(60, 60))
    if len(faces) == 0:
        return []
    return [(int(x), int(y), int(w_), int(h_)) for x, y, w_, h_ in faces]


def crop_face(img_bgr: np.ndarray, box: tuple[int, int, int, int],
              padding: float = 0.2) -> np.ndarray:
    """바운딩 박스에 패딩을 더해 얼굴 영역 크롭"""
    h, w = img_bgr.shape[:2]
    x, y, bw, bh = box
    pad_x = int(bw * padding)
    pad_y = int(bh * padding)
    x1 = max(0, x - pad_x)
    y1 = max(0, y - pad_y)
    x2 = min(w, x + bw + pad_x)
    y2 = min(h, y + bh + pad_y)
    return img_bgr[y1:y2, x1:x2]
