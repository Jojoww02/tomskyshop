#!/bin/sh
set -eu

export PORT="${PORT:-10000}"
export VPS_UPSTREAM="${VPS_UPSTREAM:-http://185.205.222.51:30000}"

envsubst '${PORT} ${VPS_UPSTREAM}' \
    < /etc/nginx/templates/render-proxy.conf.template \
    > /etc/nginx/conf.d/default.conf

echo "TomSkyShop Render HTTPS Proxy listening on port ${PORT} -> ${VPS_UPSTREAM}"
exec nginx -g 'daemon off;'
