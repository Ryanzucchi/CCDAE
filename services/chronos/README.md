# Chronos Forecast Service

Serviço FastAPI/Python de inferência de séries temporais com `chronos-2-small` (`amazon/chronos-2`), utilizado pelo módulo `ChronosForecastService` do CCDAE.

- Porta interna: `8000` (exposta no host em `8285` pelo container `chronos-chronos-1`).
- Endpoints:
  - `GET /health`
  - `POST /forecast` (`values`, `prediction_length`)
