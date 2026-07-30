FROM php:8.2-fpm-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends redis-server redis-tools \
    && rm -rf /var/lib/apt/lists/*

EXPOSE 6379

CMD ["redis-server", "--save", "60", "1", "--appendonly", "yes", "--protected-mode", "no", "--bind", "0.0.0.0"]
