#!/usr/bin/env bash
# New dedicated Apache host only. Does not manage the VPN service.
set -euo pipefail
cd "$(dirname "$0")"
[[ $EUID = 0 && $# = 1 && $1 =~ ^https://[a-zA-Z0-9.-]+$ ]] || { echo "sudo bash install.sh https://shop.example.com"; exit 1; }
root=/var/www/html/overal-bot
for f in "$root" /etc/overal /var/lib/overal /etc/cron.d/smile-sales /etc/apache2/conf-available/smile-sales.conf; do
  [[ ! -e $f && ! -L $f ]] || { echo "Already exists: $f"; exit 1; }
done
systemctl is-active --quiet apache2 || { echo 'Set up Apache HTTPS first'; exit 1; }
apt-get update
DEBIAN_FRONTEND=noninteractive apt-get install -y mariadb-server php-cli libapache2-mod-php php-mysql php-gd php-curl php-mbstring php-zip php-xml php-bcmath php-intl cron curl openssl
php -r 'exit(PHP_VERSION_ID>=80200?0:1);'
systemctl enable --now mariadb cron
bash db.sh "$1"
cat >/etc/apache2/conf-available/smile-sales.conf <<CONF
<Directory "$root">
 Options -Indexes +FollowSymLinks
 AllowOverride All
 Require expr "%{HTTPS} == 'on'"
</Directory>
CONF
a2enmod rewrite
a2enconf smile-sales
apache2ctl configtest
systemctl restart apache2
cp -R overal "$root"
chown -R root:www-data "$root"
chmod -R u=rwX,g=rX,o= "$root"
test "$(curl -sS -o /dev/null -w '%{http_code}' "$1/overal-bot/core/master_schema.sql")" = 403
curl -fsS "$1/overal-bot/panel/login.php" | grep -qi 'name="password"'
echo "* * * * * www-data /usr/bin/php $root/core/cron.php" >/etc/cron.d/smile-sales
chmod 644 /etc/cron.d/smile-sales
php activate.php
