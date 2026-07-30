from uuid import uuid4

from fastapi.testclient import TestClient

from app.main import create_app
from app.settings import Settings


class FakeEmbeddingProvider:
    model_name = "BAAI/bge-m3"
    model_version = "bge-m3-v1"

    def __init__(self) -> None:
        self.is_loaded = False
        self.load_calls = 0

    def load(self) -> None:
        self.is_loaded = True
        self.load_calls += 1

    def embed(self, text: str) -> list[float]:
        assert text
        return [0.1, 0.2, 0.3]


def make_client() -> tuple[TestClient, FakeEmbeddingProvider]:
    provider = FakeEmbeddingProvider()
    settings = Settings("secret", provider.model_name, provider.model_version, "/app/models/bge-m3", 3, "embedding_v1")
    return TestClient(create_app(provider, settings)), provider


def payload(request_uuid: str) -> dict:
    return {
        "contract_version": "embedding_v1",
        "request_uuid": request_uuid,
        "model_name": "BAAI/bge-m3",
        "model_version": "bge-m3-v1",
        "text": "قلعة حلب | Aleppo Citadel",
    }


def test_embedding_contract_and_model_load_once() -> None:
    client, provider = make_client()
    request_uuid = str(uuid4())

    with client:
        response = client.post(
            "/internal/embeddings/generate",
            json=payload(request_uuid),
            headers={"X-Service-Key": "secret", "X-Request-UUID": request_uuid},
        )
        second = client.get("/health/ready")

    assert response.status_code == 200
    assert response.json() == {
        "contract_version": "embedding_v1",
        "request_uuid": request_uuid,
        "model_name": "BAAI/bge-m3",
        "model_version": "bge-m3-v1",
        "dimension": 3,
        "embedding": [0.1, 0.2, 0.3],
    }
    assert second.status_code == 200
    assert second.json()["dimensions"] == 3
    assert second.json()["contract"] == "embedding_v1"
    assert provider.load_calls == 1


def test_health_endpoints_report_liveness_and_model_readiness() -> None:
    client, provider = make_client()

    assert client.get("/health/ready").status_code == 503

    with client:
        live = client.get("/health/live")
        ready = client.get("/health/ready")

    assert live.json() == {"status": "live"}
    assert ready.json() == {
        "status": "ready",
        "model": provider.model_name,
        "model_version": provider.model_version,
        "dimensions": 3,
        "contract": "embedding_v1",
    }


def test_service_key_is_required() -> None:
    client, _ = make_client()
    request_uuid = str(uuid4())

    with client:
        response = client.post(
            "/internal/embeddings/generate",
            json=payload(request_uuid),
            headers={"X-Request-UUID": request_uuid},
        )

    assert response.status_code == 401


def test_header_and_body_request_uuid_must_match() -> None:
    client, _ = make_client()

    with client:
        response = client.post(
            "/internal/embeddings/generate",
            json=payload(str(uuid4())),
            headers={"X-Service-Key": "secret", "X-Request-UUID": str(uuid4())},
        )

    assert response.status_code == 422


def test_unknown_model_version_is_rejected() -> None:
    client, _ = make_client()
    request_uuid = str(uuid4())
    request_payload = payload(request_uuid)
    request_payload["model_version"] = "unknown"

    with client:
        response = client.post(
            "/internal/embeddings/generate",
            json=request_payload,
            headers={"X-Service-Key": "secret", "X-Request-UUID": request_uuid},
        )

    assert response.status_code == 422


def test_empty_text_is_rejected() -> None:
    client, _ = make_client()
    request_uuid = str(uuid4())
    request_payload = payload(request_uuid)
    request_payload["text"] = ""

    with client:
        response = client.post(
            "/internal/embeddings/generate",
            json=request_payload,
            headers={"X-Service-Key": "secret", "X-Request-UUID": request_uuid},
        )

    assert response.status_code == 422
