# stock-cafe 프론트 nginx — Portainer가 git 리포에서 빌드한다.
FROM nginx:1.27-alpine

COPY nginx/conf.d/default.conf /etc/nginx/conf.d/default.conf
COPY nginx/snippets/security-headers.conf /etc/nginx/snippets/security-headers.conf
