# Rehlati Internal AI Service

This versioned FastAPI service owns model inference only. Laravel builds place
documents, decides when embeddings are generated, and persists embedding
versions. Python has no database credentials and cannot modify official tables.

## Run

```powershell
cd ai_service
py -3.12 -m venv .venv
.venv\Scripts\pip install -r requirements.txt
$env:AI_SERVICE_KEY="replace-with-a-long-random-secret"
.venv\Scripts\uvicorn app.main:app --host 127.0.0.1 --port 8000
```

BGE-M3 is downloaded by Sentence Transformers on the first run, then loaded once
during application startup. Do not expose this service directly to the frontend.

## Test

```powershell
.venv\Scripts\pip install -r requirements-dev.txt
.venv\Scripts\pytest
```

Tests inject a fake provider and do not download or load BGE-M3.

Use Python 3.11 or 3.12 for production. The currently detected Python 3.14 may
not have compatible PyTorch wheels for the pinned runtime dependencies.
