#!/bin/sh
# Railway (and anything else) sets $PORT to tell the service where to listen.
# Apache's shipped config hard-codes 80, so rewrite both the global Listen
# directive and the default vhost before handing off to apache2-foreground.
set -e
: "${PORT:=80}"
sed -i "s/^Listen 80\$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \\*:80>/<VirtualHost *:${PORT}>/" \
    /etc/apache2/sites-available/000-default.conf
exec "$@"
