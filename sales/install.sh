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
test "$(mariadb -Nse "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name IN ('smile_master','smile_t_1')")" = 0
test "$(mariadb -Nse "SELECT COUNT(*) FROM mysql.user WHERE user='smile_store'")" = 0
umask 027
install -d -m750 -g www-data /etc/overal
install -d -m750 -o www-data -g www-data /var/lib/overal
pass=$(openssl rand -hex 28)
mariadb <<SQL
CREATE DATABASE smile_master CHARACTER SET utf8mb4;
CREATE DATABASE smile_t_1 CHARACTER SET utf8mb4;
CREATE USER 'smile_store'@'localhost' IDENTIFIED BY '$pass';
GRANT ALL ON \`smile\_master\`.* TO 'smile_store'@'localhost';
GRANT ALL ON \`smile\_t\_1\`.* TO 'smile_store'@'localhost';
SQL
cat >/etc/overal/config.php <<PHP
<?php return ['db_host'=>'localhost','db_user'=>'smile_store','db_pass'=>'$pass',
'master_db'=>'smile_master','tenant_db_prefix'=>'smile_t_','base_url'=>'$1/overal-bot/',
'data_dir'=>'/var/lib/overal','support'=>'@SmileC0der','cron_key'=>'$(openssl rand -hex 32)'];
PHP
chgrp www-data /etc/overal/config.php
mariadb smile_master < overal/core/master_schema.sql
php overal/core/migrate.php
runuser -u www-data -- php -r 'require "overal/core/master.php"; tenant_db_init(1);tenant_db_upgrade(1);tenant_data_dir(1);'
mariadb smile_t_1 < schema.sql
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
