FROM python:3.12-slim

RUN pip install --no-cache-dir selenium==4.51.0
WORKDIR /tests
COPY tests/browser_apache_smoke_v460.py /tests/browser_apache_smoke_v460.py
CMD ["python", "/tests/browser_apache_smoke_v460.py"]
