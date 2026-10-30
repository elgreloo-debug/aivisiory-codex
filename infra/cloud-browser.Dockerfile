# syntax=docker/dockerfile:1
FROM aivisiory-dev:php83
RUN --mount=type=secret,id=proxy_ca,required=true apt-get -o Acquire::https::CaInfo=/run/secrets/proxy_ca update && apt-get -o Acquire::https::CaInfo=/run/secrets/proxy_ca install -y --no-install-recommends chromium chromium-driver python3-selenium python3-lxml && rm -rf /var/lib/apt/lists/*
