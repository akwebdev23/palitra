ARG NGINX_VERSION=1.30

FROM nginx:${NGINX_VERSION}-alpine

RUN set -ex; \
    addgroup -g 82 -S www-data; \
    adduser -u 82 -D -S -G www-data www-data

COPY nginx.conf /etc/nginx/nginx.conf