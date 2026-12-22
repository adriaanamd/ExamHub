FROM node:22.23.4-alpine AS build

WORKDIR /app

COPY examhub-frontend/package*.json ./
RUN npm ci

COPY examhub-frontend ./

ARG VITE_PHP_BASE_URL=/api
ENV VITE_PHP_BASE_URL=${VITE_PHP_BASE_URL}

RUN npm run build

FROM nginx:1.27-alpine

COPY docker/frontend/default.conf /etc/nginx/conf.d/default.conf
COPY --from=build /app/dist /usr/share/nginx/html

EXPOSE 80
