# syntax=docker/dockerfile:1
# ==============================================================================
# TomSkyShop — Render HTTPS Reverse Proxy -> VPS Production (185.205.222.51:30000)
# ==============================================================================
# Meneruskan seluruh request https://tomskyshop.onrender.com secara transparan
# ke server VPS TomSkyShop (Database PostgreSQL terbaru, Whitelist IP Digiflazz,
# ShopeePay QRIS Detector, Sistem Wallet, Fonnte WA, & Google SSO).
# Build di Render sangat ringan (~10 detik).
# ==============================================================================
FROM nginx:1.27-alpine

RUN apk add --no-cache gettext

RUN rm -f /etc/nginx/conf.d/default.conf \
    && mkdir -p /etc/nginx/templates

COPY docker/render-proxy.conf.template /etc/nginx/templates/render-proxy.conf.template
COPY docker/start-render-proxy.sh /usr/local/bin/start-render-proxy.sh

RUN sed -i 's/\r$//' /etc/nginx/templates/render-proxy.conf.template \
    && sed -i 's/\r$//' /usr/local/bin/start-render-proxy.sh \
    && chmod +x /usr/local/bin/start-render-proxy.sh

EXPOSE 10000

CMD ["/usr/local/bin/start-render-proxy.sh"]
