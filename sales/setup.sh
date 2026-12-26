#!/bin/bash
set -euo pipefail
cd "$(dirname "$0")"
host=$1
port=$2
url="https://$host"
if [[ $port != 443 ]]; then url="$url:$port"; fi
if [[ ! -f /etc/overal/smile-db-ready ]]; then
  bash db.sh "$url"
fi
install -m600 shop.json /etc/overal/shop.json
sed -e "s/DOMAIN/$host/g" -e "s/PORTNUM/$port/g" apache.template >/etc/overal/apache.conf
python3 -I tls.py
install -d -m755 www
if [[ ! -d www/overal-bot ]]; then
    cp -R overal www/overal-bot
    chown -R root:www-data www/overal-bot
    chmod -R u=rwX,g=rX,o= www/overal-bot
fi
install -m644 smile-shop.service /etc/systemd/system/smile-shop.service
systemctl daemon-reload
systemctl enable --now smile-shop.service
test "$(curl -sS --resolve "$host:$port:127.0.0.1" -o /dev/null -w '%{http_code}' "$url/overal-bot/core/master_schema.sql")" = 403
curl -fsS --resolve "$host:$port:127.0.0.1" "$url/overal-bot/panel/login.php" | grep -i 'name="password"' >/dev/null
cat >/etc/cron.d/smile-sales <<'CRON'
* * * * * www-data /usr/bin/php /opt/smile-shop/www/overal-bot/core/cron.php
* * * * * root /usr/bin/python3 -I /opt/smile-shop/tls.py
CRON
chmod 644 /etc/cron.d/smile-sales
echo "HTTPS OK: $url/overal-bot/panel/"
