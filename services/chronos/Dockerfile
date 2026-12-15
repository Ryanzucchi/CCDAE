FROM python:3.12-slim

ENV PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1 \
    PIP_NO_CACHE_DIR=1 \
    HF_HOME=/tmp/huggingface \
    CHRONOS_MODEL_PATH=/opt/chronos-model \
    CHRONOS_MAX_CONTEXT=512 \
    CHRONOS_MAX_HORIZON=64 \
    CHRONOS_TIMEOUT=120 \
    MKL_NUM_THREADS=2 \
    OMP_NUM_THREADS=2 \
    OPENBLAS_NUM_THREADS=2

WORKDIR /app

COPY requirements.txt ./
RUN pip install --upgrade pip && pip install -r requirements.txt

COPY api.py forecast.py ./

EXPOSE 8000

ENTRYPOINT ["python"]
CMD ["/app/api.py"]
