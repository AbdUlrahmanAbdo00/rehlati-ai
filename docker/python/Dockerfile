FROM python:3.12-slim-bookworm

ENV PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1 \
    HF_HOME=/models/huggingface \
    MODEL_PATH=/app/models/bge-m3

RUN apt-get update \
    && apt-get install -y --no-install-recommends libgomp1 \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /service

COPY ai_service/requirements.txt ai_service/requirements-test.txt ./
RUN --mount=type=cache,id=rehlati-ai-python-pip-v2,target=/root/.cache/pip \
    pip install --retries 10 --timeout 120 \
        --index-url https://download.pytorch.org/whl/cpu \
        torch==2.7.1
RUN --mount=type=cache,id=rehlati-ai-python-pip-v2,target=/root/.cache/pip \
    pip install --retries 10 --timeout 120 -r requirements.txt
RUN --mount=type=cache,id=rehlati-ai-python-pip-v2,target=/root/.cache/pip \
    pip install --retries 10 --timeout 120 -r requirements-test.txt

COPY ai_service/app ./app
COPY ai_service/tests ./tests
COPY ai_service/scripts ./scripts

RUN useradd --create-home --uid 10001 ai \
    && mkdir -p /models/huggingface /app/models \
    && chown -R ai:ai /service /models /app/models

USER ai

EXPOSE 8000

CMD ["uvicorn", "app.main:app", "--host", "0.0.0.0", "--port", "8000"]
