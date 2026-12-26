#!/bin/bash
set -euo pipefail
export DEBIAN_FRONTEND=noninteractive NEEDRESTART_MODE=l
apt-get update -qq
if [[ ! -d /var/lib/mysql && ! -e /etc/mysql/mariadb.conf.d/85-smile.cnf ]]; then
    install -d /etc/mysql/mariadb.conf.d
    printf '[mysqld]\ninnodb_buffer_pool_size=64M\nmax_connections=24\nkey_buffer_size=8M\nbind-address=127.0.0.1\n' >/etc/mysql/mariadb.conf.d/85-smile.cnf
fi
apt-get install -y --no-install-recommends apache2-bin media-types mariadb-server mariadb-client php8.3-cli libapache2-mod-php8.3 php8.3-mysql php8.3-gd php8.3-curl php8.3-mbstring php8.3-zip php8.3-xml php8.3-bcmath php8.3-intl cron curl openssl ca-certificates util-linux certbot
systemctl enable --now mariadb cron
