"""
딥페이크 탐지 모델 (EfficientNet-B4) + GradCAM 시각화
"""

import io
import base64
import numpy as np
from pathlib import Path
from typing import Optional

import torch
import torch.nn as nn
import torchvision.transforms as T
from torchvision import models
from PIL import Image

WEIGHTS_PATH = Path(__file__).parent / "weights" / "deepfake_detector.pth"
DEVICE = torch.device("cuda" if torch.cuda.is_available() else "cpu")

TRANSFORM = T.Compose([
    T.Resize((380, 380)),
    T.ToTensor(),
    T.Normalize([0.485, 0.456, 0.406], [0.229, 0.224, 0.225]),
])


def _build_model() -> nn.Module:
    model = models.efficientnet_b4(weights=None)
    model.classifier[1] = nn.Linear(model.classifier[1].in_features, 2)
    return model


class GradCAMHook:
    def __init__(self, layer: nn.Module):
        self.gradients: Optional[torch.Tensor] = None
        self.activations: Optional[torch.Tensor] = None
        layer.register_forward_hook(self._save_activation)
        layer.register_full_backward_hook(self._save_gradient)

    def _save_activation(self, _, __, output):
        self.activations = output.detach()

    def _save_gradient(self, _, __, grad_output):
        self.gradients = grad_output[0].detach()

    def get_cam(self, size: tuple[int, int]) -> np.ndarray:
        weights = self.gradients.mean(dim=(2, 3), keepdim=True)
        cam = (weights * self.activations).sum(dim=1, keepdim=True)
        cam = torch.relu(cam).squeeze().cpu().numpy()
        cam = cam - cam.min()
        if cam.max() > 0:
            cam /= cam.max()
        cam_resized = np.array(
            Image.fromarray((cam * 255).astype(np.uint8)).resize(size, Image.BILINEAR)
        ) / 255.0
        return cam_resized.astype(np.float32)


class DeepfakeDetector:
    def __init__(self):
        self.model = _build_model()
        self.demo_mode = False

        if WEIGHTS_PATH.exists():
            state = torch.load(WEIGHTS_PATH, map_location=DEVICE)
            self.model.load_state_dict(state)
            print(f"[model] fine-tuned weights loaded from {WEIGHTS_PATH}")
        else:
            # 데모 모드: ImageNet 가중치 사용
            self.model = models.efficientnet_b4(weights=models.EfficientNet_B4_Weights.DEFAULT)
            self.model.classifier[1] = nn.Linear(
                self.model.classifier[1].in_features, 2
            )
            # classifier 마지막 레이어만 random init (이진 분류 head)
            self.demo_mode = True
            print("[model] demo mode — using ImageNet weights (no fine-tuned weights found)")

        self.model.to(DEVICE).eval()

        # GradCAM 훅: features 마지막 conv block
        target_layer = self.model.features[-1]
        self.cam_hook = GradCAMHook(target_layer)

    def predict(self, pil_image: Image.Image) -> dict:
        """
        Returns:
            fake_prob (float): 딥페이크 확률 0~1
            label (str): 'FAKE' | 'REAL'
            gradcam_b64 (str): base64 PNG 히트맵 오버레이
            demo_mode (bool)
        """
        original_size = pil_image.size  # (W, H)
        tensor = TRANSFORM(pil_image.convert("RGB")).unsqueeze(0).to(DEVICE)
        tensor.requires_grad_(True)

        self.model.zero_grad()
        logits = self.model(tensor)
        fake_prob = torch.softmax(logits, dim=1)[0, 1].item()

        # FAKE 클래스 기준 역전파
        logits[0, 1].backward()

        cam = self.cam_hook.get_cam(original_size)
        overlay_b64 = _make_overlay(pil_image, cam)

        return {
            "fake_prob": round(fake_prob, 4),
            "label": "FAKE" if fake_prob >= 0.5 else "REAL",
            "gradcam_b64": overlay_b64,
            "demo_mode": self.demo_mode,
        }


def _make_overlay(pil_image: Image.Image, cam: np.ndarray) -> str:
    """GradCAM 히트맵을 원본 이미지에 오버레이, base64 PNG 반환"""
    import cv2

    img_np = np.array(pil_image.convert("RGB"))
    heatmap = cv2.applyColorMap((cam * 255).astype(np.uint8), cv2.COLORMAP_JET)
    heatmap_rgb = cv2.cvtColor(heatmap, cv2.COLOR_BGR2RGB)
    overlay = (img_np * 0.55 + heatmap_rgb * 0.45).astype(np.uint8)
    buf = io.BytesIO()
    Image.fromarray(overlay).save(buf, format="PNG")
    return base64.b64encode(buf.getvalue()).decode()


# 싱글톤
_detector: Optional[DeepfakeDetector] = None


def get_detector() -> DeepfakeDetector:
    global _detector
    if _detector is None:
        _detector = DeepfakeDetector()
    return _detector
