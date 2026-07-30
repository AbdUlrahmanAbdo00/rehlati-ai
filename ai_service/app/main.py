from contextlib import asynccontextmanager
from hmac import compare_digest
from math import isfinite
from uuid import UUID

from fastapi import FastAPI, Header, HTTPException, status

from .embedding_model import BgeM3EmbeddingProvider, EmbeddingProvider
from .schemas import EmbeddingRequest, EmbeddingResponse
from .settings import Settings


def create_app(
    provider: EmbeddingProvider | None = None,
    settings: Settings | None = None,
) -> FastAPI:
    settings = settings or Settings.from_environment()
    provider = provider or BgeM3EmbeddingProvider(
        settings.embedding_model_name,
        settings.embedding_model_version,
        settings.embedding_model_path,
    )

    @asynccontextmanager
    async def lifespan(_: FastAPI):
        if not settings.service_key:
            raise RuntimeError("AI_SERVICE_KEY must be configured.")
        provider.load()
        yield

    app = FastAPI(title="Rehlati Internal AI Service", version="1.0.0", lifespan=lifespan)

    @app.get("/health/live")
    def live() -> dict[str, str]:
        return {"status": "live"}

    @app.get("/health/ready")
    def ready() -> dict[str, object]:
        if not getattr(provider, "is_loaded", True):
            raise HTTPException(status_code=status.HTTP_503_SERVICE_UNAVAILABLE, detail="model_not_ready")

        return {
            "status": "ready",
            "model": provider.model_name,
            "model_version": provider.model_version,
            "dimensions": settings.embedding_dimensions,
            "contract": settings.embedding_contract,
        }

    @app.post("/internal/embeddings/generate", response_model=EmbeddingResponse)
    def generate_embedding(
        payload: EmbeddingRequest,
        x_service_key: str = Header(default=""),
        x_request_uuid: UUID | None = Header(default=None),
    ) -> EmbeddingResponse:
        if not compare_digest(x_service_key, settings.service_key):
            raise HTTPException(status_code=status.HTTP_401_UNAUTHORIZED, detail="invalid_service_key")
        if x_request_uuid is None or x_request_uuid != payload.request_uuid:
            raise HTTPException(status_code=status.HTTP_422_UNPROCESSABLE_ENTITY, detail="request_uuid_mismatch")
        if payload.model_name != provider.model_name or payload.model_version != provider.model_version:
            raise HTTPException(status_code=status.HTTP_422_UNPROCESSABLE_ENTITY, detail="unsupported_model_version")

        vector = provider.embed(payload.text)
        if len(vector) != settings.embedding_dimensions or any(not isfinite(value) for value in vector):
            raise HTTPException(
                status_code=status.HTTP_500_INTERNAL_SERVER_ERROR,
                detail="invalid_embedding_dimensions",
            )

        return EmbeddingResponse(
            request_uuid=payload.request_uuid,
            model_name=provider.model_name,
            model_version=provider.model_version,
            dimension=len(vector),
            embedding=vector,
        )

    return app


app = create_app()
