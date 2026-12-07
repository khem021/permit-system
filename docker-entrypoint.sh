#!/bin/sh
# Railway (and anything else) sets $PORT to tell the service where to listen.
# Apache's shipped config hard-codes 80, so rewrite both the global Listen
# directive and the default vhost before handing off to apache2-foreground.
set -e
: "${PORT:=80}"
sed -i "s/^Listen 80\$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \\*:80>/<VirtualHost *:${PORT}>/" \
    /etc/apache2/sites-available/000-default.conf

# Defensive MPM: whatever the build left behind, keep only mpm_prefork.
# php:8-apache uses mod_php, which needs mpm_prefork (non-threaded).
a2dismod -f mpm_event mpm_worker 2>/dev/null || true
a2enmod mpm_prefork 2>/dev/null || true

echo "--- mods-enabled (MPM) ---"
ls /etc/apache2/mods-enabled/mpm_* 2>/dev/null || echo "none"
echo "--------------------------"

exec "$@"
