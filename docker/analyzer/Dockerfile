# syntax=docker/dockerfile:1

# BeatStream analyzer: audio embeddings, style clusters and fingerprints for the recommendations (see README.md).
# Build context is this directory. amd64 only (Essentia has no arm64 wheels).
#
# Not Alpine: Essentia and ONNX Runtime only publish manylinux (glibc) wheels, there are no musllinux ones.
# Instead the packages are installed in a build stage and copied into distroless Python (Debian 13 with Python 3.13,
# no shell, no package manager), which is about half the size of python:3.13-slim.

# Same Debian release and Python minor version as the runtime image, so the wheels fit it
FROM python:3.13-slim-trixie AS build

RUN --mount=type=bind,source=requirements.txt,target=/tmp/requirements.txt \
    --mount=type=cache,target=/root/.cache/pip \
    pip install --root-user-action=ignore --target /opt/deps -r /tmp/requirements.txt \
    # Test suites and command line tools of the packages, never used at runtime
    && find /opt/deps -depth -type d -name tests -exec rm -rf {} + \
    && rm -rf /opt/deps/bin

# fpcalc (Chromaprint) for the fingerprints of songs uploaded before they existed. The official static build: Debian's
# package would pull in about 160 MB of FFmpeg libraries.
ADD --checksum=sha256:c968ad4a0821592a79b158fb2e1f46cbe0a22a0a1dbc0743c67d68e75d15d2bb \
    https://github.com/acoustid/chromaprint/releases/download/v1.6.2/chromaprint-fpcalc-1.6.2-linux-x86_64.tar.gz /tmp/
RUN tar -xzf /tmp/chromaprint-fpcalc-1.6.2-linux-x86_64.tar.gz -C /tmp \
    && install -m 755 /tmp/chromaprint-fpcalc-1.6.2-linux-x86_64/fpcalc /usr/local/bin/fpcalc

# Discogs-EffNet by the Music Technology Group (UPF), CC BY-NC-SA 4.0: https://essentia.upf.edu/models.html#discogs-effnet
# The .json lists the 400 styles the model predicts. Downloaded here and not with "ADD --chmod" in the runtime stage:
# that would also give the models directory it creates mode 644, and the analyzer (nobody) couldn't open it.
ADD --checksum=sha256:a280825b334797cf677939db8cd5762c0392aedd0ca6415dbc1cd083f045e43c \
    https://essentia.upf.edu/models/feature-extractors/discogs-effnet/discogs-effnet-bsdynamic-1.onnx /opt/models/
ADD --checksum=sha256:a2e85b2e7372d5f8e0f35bdd6aeae1139f101087d183d0b2fb60b0ea0f01a0ff \
    https://essentia.upf.edu/models/feature-extractors/discogs-effnet/discogs-effnet-bsdynamic-1.json /opt/models/
RUN chmod 755 /opt/models && chmod 644 /opt/models/*


FROM gcr.io/distroless/python3-debian13

ARG VERSION=dev
LABEL org.opencontainers.image.title="BeatStream analyzer" \
      org.opencontainers.image.description="Audio analysis for the BeatStream recommendations" \
      org.opencontainers.image.source="https://github.com/R4ZXRN3T/BeatStream" \
      org.opencontainers.image.licenses="MIT" \
      org.opencontainers.image.version="${VERSION}"

COPY --link --from=build /opt/deps /opt/deps
COPY --link --from=build /usr/local/bin/fpcalc /usr/local/bin/fpcalc
COPY --link --from=build /opt/models /app/models

WORKDIR /app
COPY *.py ./

# Only reads the audio files, they just need to be readable for everyone (as PHP stores them)
USER nobody

# Defaults, override them in compose (see .env.example).
# ORT_DISABLE_TELEMETRY: ONNX Runtime's Linux builds contain Microsoft telemetry (1DS), this keeps it from starting.
ENV PYTHONPATH=/opt/deps \
    PYTHONUNBUFFERED=1 \
    ORT_DISABLE_TELEMETRY=1 \
    BEATSTREAM_DATA_DIR=/srv/beatstream/data \
    ANALYZER_THREADS=4 \
    ANALYZER_POLL_SECONDS=3600

# The distroless image's entrypoint is python3 itself, cleared so CMD (and compose "command") is the whole command
ENTRYPOINT []
CMD ["python", "watcher.py"]
