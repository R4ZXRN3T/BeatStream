# syntax=docker/dockerfile:1

# BeatStream analyzer: audio embeddings, style clusters and fingerprints for the recommendations (see README.md).
# Build context is this directory. amd64 only (Essentia has no arm64 wheels).

FROM python:3.13-slim

ARG VERSION=dev
LABEL org.opencontainers.image.title="BeatStream analyzer" \
      org.opencontainers.image.description="Audio analysis for the BeatStream recommendations" \
      org.opencontainers.image.source="https://github.com/R4ZXRN3T/BeatStream" \
      org.opencontainers.image.licenses="MIT" \
      org.opencontainers.image.version="${VERSION}"

# fpcalc (Chromaprint) for the fingerprints of songs uploaded before they existed
RUN apt-get update \
    && apt-get install -y --no-install-recommends libchromaprint-tools \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app
COPY requirements.txt .
RUN --mount=type=cache,target=/root/.cache/pip pip install --root-user-action=ignore -r requirements.txt

# Discogs-EffNet by the Music Technology Group (UPF), CC BY-NC-SA 4.0: https://essentia.upf.edu/models.html#discogs-effnet
# The .json lists the 400 styles the model predicts.
ADD --checksum=sha256:a280825b334797cf677939db8cd5762c0392aedd0ca6415dbc1cd083f045e43c \
    https://essentia.upf.edu/models/feature-extractors/discogs-effnet/discogs-effnet-bsdynamic-1.onnx models/
ADD --checksum=sha256:a2e85b2e7372d5f8e0f35bdd6aeae1139f101087d183d0b2fb60b0ea0f01a0ff \
    https://essentia.upf.edu/models/feature-extractors/discogs-effnet/discogs-effnet-bsdynamic-1.json models/
RUN chmod 644 models/*

COPY *.py ./

# Only reads the audio files, they just need to be readable for everyone (as PHP stores them)
USER nobody

# Defaults, override them in compose (see .env.example).
# ORT_DISABLE_TELEMETRY: ONNX Runtime's Linux builds contain Microsoft telemetry (1DS), this keeps it from starting.
ENV PYTHONUNBUFFERED=1 \
    ORT_DISABLE_TELEMETRY=1 \
    BEATSTREAM_DATA_DIR=/srv/beatstream/data \
    ANALYZER_THREADS=4 \
    ANALYZER_POLL_SECONDS=3600

CMD ["python", "watcher.py"]
