from abc import ABC, abstractmethod
from dataclasses import dataclass


@dataclass(frozen=True)
class StoredObject:
    bucket: str
    key: str
    size_bytes: int
    sha256_hash: str


class ObjectStorage(ABC):
    @abstractmethod
    def ensure_buckets(self, buckets: list[str]) -> None: ...

    @abstractmethod
    def upload_bytes(self, bucket: str, key: str, data: bytes, content_type: str = "image/jpeg") -> StoredObject: ...

    @abstractmethod
    def download_bytes(self, bucket: str, key: str) -> bytes: ...

    @abstractmethod
    def exists(self, bucket: str, key: str) -> bool: ...

    @abstractmethod
    def presigned_get_url(self, bucket: str, key: str, expires_seconds: int = 900) -> str: ...

    @abstractmethod
    def list_keys(self, bucket: str, prefix: str = "") -> list[str]: ...

    @abstractmethod
    def delete(self, bucket: str, key: str) -> None: ...
