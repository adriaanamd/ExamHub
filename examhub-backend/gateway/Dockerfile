FROM nginx:1.27-alpine

RUN rm -f /etc/nginx/conf.d/default.conf
COPY examhub-backend/gateway/nginx.conf /etc/nginx/conf.d/default.conf

HEALTHCHECK --interval=10s --timeout=3s --start-period=5s --retries=3 \
    CMD wget -qO- http://localhost/health >/dev/null 2>&1 || exit 1

EXPOSE 80
