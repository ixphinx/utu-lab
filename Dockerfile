# ---------- Etapa 1: build del frontend Vue ----------
FROM node:20-alpine AS web
WORKDIR /web
COPY web/package.json ./
RUN npm install
COPY web/ .
RUN npm run build

# ---------- Etapa 2: plataforma (Apache + PHP) ----------
FROM php:8.2-apache

# Extensiones y utilidades (libarchive = bsdtar, para extraer .rar de los alumnos)
RUN apt-get update && apt-get install -y --no-install-recommends \
      libpq-dev libzip-dev unzip ca-certificates curl libarchive-tools \
    && docker-php-ext-install pdo_pgsql zip \
    && rm -rf /var/lib/apt/lists/*

# Docker CLI (cliente) para hablar con el Docker Desktop del host
RUN curl -fsSL https://download.docker.com/linux/static/stable/x86_64/docker-24.0.7.tgz \
    | tar xz -C /usr/local/bin --strip-components=1 docker/docker

RUN a2enmod rewrite

# Límites amplios: los ZIP/RAR de los alumnos y los deploys largos
RUN printf "upload_max_filesize=2048M\npost_max_size=2100M\nmax_execution_time=900\nmax_input_time=900\nmemory_limit=512M\n" \
    > /usr/local/etc/php/conf.d/utu.ini

COPY apache/000-default.conf /etc/apache2/sites-available/000-default.conf
COPY api /var/www/api
COPY --from=web /web/dist /var/www/site

RUN mkdir -p /var/www/storage && chown -R www-data:www-data /var/www/storage

COPY entrypoint.sh /usr/local/bin/utu-entrypoint.sh
RUN chmod +x /usr/local/bin/utu-entrypoint.sh
ENTRYPOINT ["utu-entrypoint.sh"]

EXPOSE 80
