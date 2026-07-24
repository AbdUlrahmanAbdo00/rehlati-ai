from uuid import UUID

from pydantic import BaseModel, ConfigDict, Field


class EmbeddingRequest(BaseModel):
    model_config = ConfigDict(extra="forbid")

    contract_version: str = Field(pattern="^embedding_v1$")
    request_uuid: UUID
    model_name: str = Field(min_length=1, max_length=150)
    model_version: str = Field(min_length=1, max_length=100)
    text: str = Field(min_length=1, max_length=100_000)


class EmbeddingResponse(BaseModel):
    contract_version: str = "embedding_v1"
    request_uuid: UUID
    model_name: str
    model_version: str
    dimension: int = Field(gt=0)
    embedding: list[float]
