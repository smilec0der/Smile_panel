#!/bin/bash
set -euo pipefail
cd "$(dirname "$0")"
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
touch /etc/overal/smile-db-ready
