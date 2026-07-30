from __future__ import annotations

import os
import shutil
import sys
import time
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
if str(ROOT) not in sys.path:
    sys.path.insert(0, str(ROOT))

from app.settings import Settings
from huggingface_hub import snapshot_download

IGNORED_PATTERNS = (
    "*.onnx",
    "*.onnx_data",
    "*.onnx_data.*",
    "*.onnx.*",
    "*.tflite",
    "*.mlmodel",
    "*.pb",
)


def main() -> int:
    os.environ.setdefault("HF_HUB_DISABLE_XET", "1")
    os.environ.setdefault("HF_HUB_DISABLE_TELEMETRY", "1")

    settings = Settings.from_environment()
    model_path = Path(os.environ.get("MODEL_PATH", "/app/models/bge-m3"))
    cache_dir = Path(os.environ.get("HF_HOME", "/models/huggingface"))

    model_path.parent.mkdir(parents=True, exist_ok=True)

    downloaded_path = None
    last_error: Exception | None = None

    if (model_path / "config.json").exists():
        downloaded_path = str(model_path)
        print(f"Reusing existing model at {model_path}")
    else:
        try:
            cache_snapshot = snapshot_download(
                repo_id=settings.embedding_model_name,
                cache_dir=str(cache_dir),
                local_files_only=True,
            )
            print(f"Copying cached model snapshot from {cache_snapshot} into {model_path}")
            shutil.copytree(cache_snapshot, model_path, dirs_exist_ok=True)
            downloaded_path = str(model_path)
        except Exception:
            downloaded_path = None

    for attempt in range(1, 4):
        if downloaded_path is not None:
            break

        try:
            print(
                f"Downloading {settings.embedding_model_name} into {model_path} "
                f"(attempt {attempt}/3) ...",
            )
            downloaded_path = snapshot_download(
                repo_id=settings.embedding_model_name,
                local_dir=str(model_path),
                local_dir_use_symlinks=False,
                resume_download=True,
                local_files_only=False,
                max_workers=1,
                ignore_patterns=list(IGNORED_PATTERNS),
            )
        except Exception as exc:  # pragma: no cover - network failures are environment-specific
            last_error = exc
            if attempt == 3:
                raise
            wait_seconds = attempt * 10
            print(f"Download attempt {attempt} failed: {exc}")
            print(f"Retrying in {wait_seconds} seconds ...")
            time.sleep(wait_seconds)

    if downloaded_path is None:
        raise SystemExit(f"Model download failed: {last_error}")

    required_files = [
        "config.json",
        "modules.json",
        "sentence_bert_config.json",
        "sentencepiece.bpe.model",
        "tokenizer.json",
        "tokenizer_config.json",
        "special_tokens_map.json",
        "pytorch_model.bin",
    ]
    missing_files = [
        file_name for file_name in required_files if not (model_path / file_name).exists()
    ]
    if missing_files:
        raise SystemExit(
            "Model download completed but required files are missing: "
            + ", ".join(missing_files)
        )

    print(
        "Model ready:",
        f"name={settings.embedding_model_name}",
        f"version={settings.embedding_model_version}",
        f"dimensions={settings.embedding_dimensions}",
    )
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
