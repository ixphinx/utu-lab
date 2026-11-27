#!/bin/sh
# Permite que Apache (www-data) use el socket de Docker del host
chmod 666 /var/run/docker.sock 2>/dev/null || true
exec docker-php-entrypoint apache2-foreground
