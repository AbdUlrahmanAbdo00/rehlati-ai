import os

import pytest

from app.embedding_model import BgeM3EmbeddingProvider


@pytest.mark.skipif(
    os.environ.get("RUN_REAL_BGE_SMOKE") != "1",
    reason="Set RUN_REAL_BGE_SMOKE=1 to download and test the real BGE-M3 model.",
)
def test_real_bge_m3_returns_normalized_1024_dimension_vector() -> None:
    provider = BgeM3EmbeddingProvider(
        "BAAI/bge-m3",
        "bge-m3-v1",
        os.environ.get("MODEL_PATH", "/app/models/bge-m3"),
    )
    provider.load()

    vector = provider.embed("أريد زيارة موقع أثري قديم في سوريا")

    assert len(vector) == 1024
    assert sum(value * value for value in vector) == pytest.approx(1.0, abs=1e-4)
