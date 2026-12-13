FROM python:3.11-slim

ENV PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1 \
    FACE_ENGINE_MODEL_DIR=/models \
    PYTHONPATH=/opt/silent-face

WORKDIR /srv/face-engine
COPY requirements.txt .
RUN python -m pip install --no-cache-dir -r requirements.txt \
    && apt-get update \
    && apt-get install -y --no-install-recommends git ca-certificates \
    && rm -rf /var/lib/apt/lists/* \
    && git clone https://github.com/minivision-ai/Silent-Face-Anti-Spoofing.git /opt/silent-face \
    && git -C /opt/silent-face checkout b6d5f04ad78778917853b25c778acef6d5626d15

COPY fetch_models.py main.py ./
EXPOSE 8080
CMD ["sh", "-c", "python fetch_models.py && uvicorn main:app --host 0.0.0.0 --port 8080 --no-access-log"]
