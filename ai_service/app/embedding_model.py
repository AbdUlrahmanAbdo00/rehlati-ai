from typing import Protocol


class EmbeddingProvider(Protocol):
    model_name: str
    model_version: str

    def load(self) -> None: ...

    def embed(self, text: str) -> list[float]: ...


class BgeM3EmbeddingProvider:
    """Loads BGE-M3 once and returns normalized dense vectors."""

    def __init__(self, model_name: str, model_version: str, model_path: str) -> None:
        self.model_name = model_name
        self.model_version = model_version
        self.model_path = model_path
        self._model = None

    @property
    def is_loaded(self) -> bool:
        return self._model is not None

    def load(self) -> None:
        if self._model is not None:
            return

        from pathlib import Path

        from sentence_transformers import SentenceTransformer

        model_path = Path(self.model_path)
        if not model_path.exists():
            raise RuntimeError(f"Embedding model path does not exist: {model_path}")

        self._model = SentenceTransformer(str(model_path))

    def embed(self, text: str) -> list[float]:
        if self._model is None:
            raise RuntimeError("Embedding model is not loaded.")

        vector = self._model.encode(text, normalize_embeddings=True)

        return [float(value) for value in vector.tolist()]
