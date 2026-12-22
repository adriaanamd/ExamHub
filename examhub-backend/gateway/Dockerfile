FROM nginx:1.27-alpine

RUN rm -f /etc/nginx/conf.d/default.conf
COPY examhub-backend/gateway/nginx.conf /etc/nginx/conf.d/default.conf
COPY examhub-backend/gateway/docker-entrypoint.sh /docker-entrypoint.d/40-examhub-upstreams.sh
RUN sed -i 's/\r$//' /docker-entrypoint.d/40-examhub-upstreams.sh \
    && chmod +x /docker-entrypoint.d/40-examhub-upstreams.sh

HEALTHCHECK --interval=10s --timeout=3s --start-period=5s --retries=3 \
    CMD sh -c 'wget -qO- "http://127.0.0.1:${PORT:-80}/health" >/dev/null 2>&1 || exit 1'

EXPOSE 80
