FROM python:3.11-slim

WORKDIR /app

COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt

COPY capteur_sds011.py .

CMD ["python3", "-u", "capteur_sds011.py"]
