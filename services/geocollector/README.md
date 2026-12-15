# GeoCollector

Plataforma independente de coleta geoespacial automatizada 3D (FastAPI + SQLAlchemy 2 + GeoAlchemy2 + PostGIS + MinIO + Redis/Celery + CesiumJS + Playwright + React/Vite).

## Arquitetura Modular

- `app/api/v1`: REST versionada (`/api/v1/*`) + OpenAPI (`/api/v1/docs`) + WebSocket de progresso (`/api/v1/collections/{id}/ws`).
- `app/route_manager`: Importação GeoJSON/KML/KMZ/CSV, validação, deduplicação e geração de pontos (linha, grade, polígono, manual).
- `app/collection_manager`: Criação de coleções, estimativa de imagens/armazenamento e log de eventos.
- `app/rendering_engine`: Abstração `GeoProvider` (`cesium_osm` e `google_3d_tiles` opcional) + cálculo das 8 perspectivas padrão (`fixed` e `orbit`).
- `app/capture_engine`: Automação Playwright + Chromium headless (SwiftShader/ANGLE) com CesiumJS.
- `app/storage_engine`: Interface `ObjectStorage` + `MinIOStorage` (buckets privados `geodata-routes`, `geodata-raw`, `geodata-derived`, `geodata-exports`, SHA-256, retry, URLs pré-assinadas, detecção de órfãos).
- `app/spatial_repository`: Modelos SQLAlchemy 2 + GeoAlchemy2 (SRID 4326, índices GiST) e migrations Alembic.
- `app/worker_manager`: Filas Celery (`routes`, `collections`, `captures`, `processing`, `exports`) com idempotência, pausa/retomada/cancelamento e heartbeat.
- `app/processing_engine`: Validação de integridade das imagens capturadas.

## Subir ambiente Docker

```bash
cp .env.example .env
docker compose up -d --build
```

- API / OpenAPI: `http://localhost:8300/api/v1/docs`
- Frontend React: `http://localhost:5174`
- MinIO Console: `http://localhost:9001`
