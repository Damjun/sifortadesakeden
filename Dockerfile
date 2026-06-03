FROM php:8.3-cli

WORKDIR /app

COPY . /app

RUN mkdir -p /app/_private /app/data \
    && chmod -R 777 /app/_private /app/data

CMD sh -c "php -S 0.0.0.0:${PORT:-10000} -t /app"
