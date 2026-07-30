import sys
from types import SimpleNamespace

from app.embedding_model import BgeM3EmbeddingProvider


class FakeVector:
    def tolist(self) -> list[float]:
        return [0.25, 0.5, 0.75]


def test_bge_m3_loads_once_and_generates_normalized_dense_vectors(monkeypatch, tmp_path) -> None:
    created_models = []

    class FakeSentenceTransformer:
        def __init__(self, model_name: str) -> None:
            self.model_name = model_name
            self.encode_calls = []
            created_models.append(self)

        def encode(self, text: str, *, normalize_embeddings: bool):
            self.encode_calls.append((text, normalize_embeddings))
            return FakeVector()

    monkeypatch.setitem(
        sys.modules,
        "sentence_transformers",
        SimpleNamespace(SentenceTransformer=FakeSentenceTransformer),
    )
    model_path = tmp_path / "fake-bge-m3"
    model_path.mkdir(parents=True, exist_ok=True)
    provider = BgeM3EmbeddingProvider("BAAI/bge-m3", "bge-m3-v1", str(model_path))

    provider.load()
    provider.load()
    vector = provider.embed("قلعة حلب | Aleppo Citadel")

    assert len(created_models) == 1
    assert created_models[0].model_name == "BAAI/bge-m3"
    assert created_models[0].encode_calls == [
        ("قلعة حلب | Aleppo Citadel", True),
    ]
    assert provider.is_loaded is True
    assert vector == [0.25, 0.5, 0.75]
