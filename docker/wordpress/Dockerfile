# stock-cafe 배포 이미지 — Portainer가 git 리포에서 빌드한다.
# 로컬 개발은 docker-compose.yml(바인드 마운트)을 사용; 이 파일은 프로덕션 전용.
FROM wordpress:php8.2-fpm

# PHP 업로드/메모리 한도 (nginx client_max_body_size 256m과 정합)
COPY docker/php/uploads.ini /usr/local/etc/php/conf.d/uploads.ini

# 소스를 /opt에 베이크 — 커스텀 entrypoint가 컨테이너 시작 시 wp-content로 동기화.
# (볼륨 위에 직접 COPY하면 볼륨에 남은 구버전이 덮이지 않는 함정이 있다)
COPY wp-content/themes/stock-vod /opt/stock-vod/themes/stock-vod
COPY wp-content/plugins/stock-vod-core /opt/stock-vod/plugins/stock-vod-core
ARG RELEVANSSI_VERSION=4.28.4
RUN curl -fsSL "https://downloads.wordpress.org/plugin/relevanssi.${RELEVANSSI_VERSION}.zip" -o /tmp/relevanssi.zip \
    && php -r '$zip = new ZipArchive(); if ($zip->open("/tmp/relevanssi.zip") !== true || !$zip->extractTo("/opt/stock-vod/plugins")) { exit(1); } $zip->close();' \
    && rm /tmp/relevanssi.zip
COPY scripts /opt/stock-vod/scripts

COPY docker/wordpress/entrypoint.sh /usr/local/bin/stock-vod-entrypoint.sh
RUN chmod +x /usr/local/bin/stock-vod-entrypoint.sh

ENTRYPOINT ["/usr/local/bin/stock-vod-entrypoint.sh"]
CMD ["php-fpm"]
