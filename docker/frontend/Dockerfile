# syntax=docker/dockerfile:1

FROM node:24-alpine AS builder

WORKDIR /app

COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund

ARG VITE_API_URL=/api/v1
ARG VITE_DEFAULT_TENANT=clinica-norte
ENV VITE_API_URL=$VITE_API_URL \
    VITE_DEFAULT_TENANT=$VITE_DEFAULT_TENANT

COPY frontend/ ./
RUN npm run build

FROM nginxinc/nginx-unprivileged:1.27-alpine AS runtime

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=builder /app/dist /usr/share/nginx/html

EXPOSE 8080
