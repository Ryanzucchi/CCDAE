import hashlib
import io
import time
from datetime import timedelta

from minio import Minio
from minio.error import S3Error

from app.core.config import Settings, get_settings
from app.storage_engine.base import ObjectStorage, StoredObject


class MinIOStorage(ObjectStorage):
    def __init__(self, settings: Settings | None = None) -> None:
        self.settings = settings or get_settings()
        self.client = Minio(
            self.settings.minio_endpoint,
            access_key=self.settings.minio_root_user,
            secret_key=self.settings.minio_root_password,
            secure=self.settings.minio_secure,
        )
        self.public_client = Minio(
            self.settings.minio_public_endpoint,
            access_key=self.settings.minio_root_user,
            secret_key=self.settings.minio_root_password,
            secure=self.settings.minio_secure,
            region="us-east-1",
        )

    def default_buckets(self) -> list[str]:
        return [
            self.settings.minio_bucket_routes,
            self.settings.minio_bucket_raw,
            self.settings.minio_bucket_derived,
            self.settings.minio_bucket_exports,
        ]

    def ensure_buckets(self, buckets: list[str] | None = None) -> None:
        for bucket in (buckets or self.default_buckets()):
            if not self.client.bucket_exists(bucket):
                self.client.make_bucket(bucket)

    def upload_bytes(
        self,
        bucket: str,
        key: str,
        data: bytes,
        content_type: str = "image/jpeg",
        max_attempts: int = 3,
    ) -> StoredObject:
        sha256_hash = hashlib.sha256(data).hexdigest()
        size_bytes = len(data)
        last_error: Exception | None = None

        for attempt in range(1, max_attempts + 1):
            try:
                if not self.client.bucket_exists(bucket):
                    self.client.make_bucket(bucket)
                self.client.put_object(
                    bucket_name=bucket,
                    object_name=key,
                    data=io.BytesIO(data),
                    length=size_bytes,
                    content_type=content_type,
                    metadata={"sha256": sha256_hash},
                )
                return StoredObject(
                    bucket=bucket,
                    key=key,
                    size_bytes=size_bytes,
                    sha256_hash=sha256_hash,
                )
            except Exception as exc:  # noqa: BLE001
                last_error = exc
                if attempt < max_attempts:
                    time.sleep(attempt)

        raise RuntimeError(f"Failed to upload {bucket}/{key} after {max_attempts} attempts: {last_error}")

    def download_bytes(self, bucket: str, key: str) -> bytes:
        response = self.client.get_object(bucket, key)
        try:
            return response.read()
        finally:
            response.close()
            response.release_conn()

    def exists(self, bucket: str, key: str) -> bool:
        try:
            self.client.stat_object(bucket, key)
            return True
        except S3Error as exc:
            if exc.code == "NoSuchKey":
                return False
            raise

    def presigned_get_url(self, bucket: str, key: str, expires_seconds: int = 900) -> str:
        return self.public_client.presigned_get_object(
            bucket_name=bucket,
            object_name=key,
            expires=timedelta(seconds=expires_seconds),
        )

    def list_keys(self, bucket: str, prefix: str = "") -> list[str]:
        if not self.client.bucket_exists(bucket):
            return []
        return [obj.object_name for obj in self.client.list_objects(bucket, prefix=prefix, recursive=True)]

    def delete(self, bucket: str, key: str) -> None:
        self.client.remove_object(bucket, key)

    def find_orphan_keys(self, bucket: str, known_keys: set[str], prefix: str = "") -> list[str]:
        return [key for key in self.list_keys(bucket, prefix=prefix) if key not in known_keys]
