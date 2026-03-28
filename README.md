# Deepfake Detector

EfficientNet-B4 기반 딥페이크 탐지 웹 앱 (GradCAM 시각화 포함)

## 파일 구조

```
backend/
  main.py           # FastAPI 서버 (/detect, /detect/batch, /health)
  model.py          # EfficientNet-B4 탐지 모델 + GradCAM 시각화
  face_detector.py  # OpenCV DNN 얼굴 검출 (Haar fallback 포함)
  requirements.txt
  weights/          # deepfake_detector.pth 여기에 배치
frontend/
  index.html        # 드래그&드롭 UI, 탭 전환(원본/얼굴/GradCAM), 히스토리
```

## 실행 방법

```bash
cd backend
pip install -r requirements.txt
python main.py
# → http://localhost:8000
```

프론트엔드는 `frontend/index.html`을 브라우저에서 직접 열면 됩니다.

## 주요 구현 포인트

- **데모 모드 자동 감지**: `weights/deepfake_detector.pth` 없으면 자동으로 ImageNet 가중치 사용 + UI 경고 배너 표시
- **얼굴 미검출 대응**: 얼굴이 없으면 전체 이미지로 fallback 처리
- **GradCAM**: 마지막 conv 레이어에 훅 등록, 의심 영역 히트맵 자동 오버레이
- **배치 API**: `/detect/batch`로 최대 10개 동시 처리

## 실제 탐지 성능

FaceForensics++ 데이터셋으로 fine-tuning 후 가중치를 `backend/weights/deepfake_detector.pth`에 배치하면 됩니다.
