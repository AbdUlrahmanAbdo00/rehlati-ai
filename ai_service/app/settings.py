import os
from dataclasses import dataclass


@dataclass(frozen=True)
class Settings:
    service_key: str
    embedding_model_name: str
    embedding_model_version: str

    @classmethod
    def from_environment(cls) -> "Settings":
        return cls(
            service_key=os.environ.get("AI_SERVICE_KEY", ""),
            embedding_model_name=os.environ.get("AI_EMBEDDING_MODEL", "BAAI/bge-m3"),
            embedding_model_version=os.environ.get("AI_EMBEDDING_MODEL_VERSION", "bge-m3-v1"),
        )
