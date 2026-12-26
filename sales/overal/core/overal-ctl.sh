#!/bin/bash
# Overal root helper - installed as /usr/local/sbin/overal-ctl (root:root 755)
# The web panel may run ONLY this script via sudo, with these fixed actions:
#   restart <service> | start <service> | stop <service> | reboot | update
# "update" installs the package the admin panel uploaded to $UPD/upload.zip (fixed path, no arguments).
set -u
UPD="/var/lib/overal/updates"        # the panel (www-data) uploads here
ULOG="/var/log/overal-update"        # status + log, written only by root, readable by the panel
ACTION="${1:-}"; SVC="${2:-}"

allowed_service() {
  case "$1" in
    nginx|apache2|mysql|mariadb|x-ui|marzban|cron) return 0 ;;
    php[0-9]*-fpm) [[ "$1" =~ ^php[0-9]+(\.[0-9]+)?-fpm$ ]] && return 0 ;;
  esac
  return 1
}

case "$ACTION" in
  restart)
    allowed_service "$SVC" || { echo "service not allowed"; exit 2; }
    systemctl list-unit-files "${SVC}.service" --no-legend | grep -q . || { echo "service not found"; exit 3; }
    # --no-block: the panel itself may run on the service being restarted
    systemctl restart --no-block "$SVC" && echo "ok"
    ;;
  start|stop)
    case "$SVC" in x-ui|marzban) ;; *) echo "only x-ui/marzban can be started or stopped"; exit 2 ;; esac
    systemctl "$ACTION" --no-block "$SVC" && echo "ok"
    ;;
  reboot)
    systemd-run --on-active=5 --timer-property=AccuracySec=1s /bin/systemctl reboot >/dev/null 2>&1 \
      || (sleep 5; /bin/systemctl reboot) >/dev/null 2>&1 &
    echo "ok"
    ;;
  update)
    Z="$UPD/upload.zip"
    [ -f "$Z" ] && [ ! -L "$Z" ] || { echo "no uploaded package"; exit 2; }
    install -d -o root -g www-data -m 750 "$ULOG"
    if [ -f "$ULOG/status" ] && grep -q '^running' "$ULOG/status"; then
      # a run that started more than 30 minutes ago is considered dead
      started=$(stat -c %Y "$ULOG/status"); now=$(date +%s)
      [ $((now - started)) -lt 1800 ] && { echo "an update is already running"; exit 3; }
    fi
    # must be an Overal package with its installer
    LIST=$(unzip -Z1 "$Z" 2>/dev/null) || { echo "not a valid zip file"; exit 4; }
    echo "$LIST" | grep -qx 'overal/core/master.php' && echo "$LIST" | grep -qx 'overal/install-overal.sh' && echo "$LIST" | grep -qx 'overal/bot.php' \
      || { echo "this zip is not an Overal package"; exit 4; }
    VER=$(unzip -p "$Z" overal/VERSION 2>/dev/null | tr -dc '0-9' | head -c 6); [ -n "$VER" ] || VER="x"
    DEST="/root/overal-v${VER}.zip"
    install -o root -g root -m 600 "$Z" "$DEST" || { echo "could not copy the package"; exit 5; }
    unzip -o -p "$DEST" overal/install-overal.sh > /root/install-overal.sh && chmod 700 /root/install-overal.sh || { echo "could not extract the installer"; exit 5; }
    rm -f "$Z"
    umask 027
    echo "running v${VER} $(date +%s)" > "$ULOG/status"
    : > "$ULOG/update.log"
    chgrp www-data "$ULOG/status" "$ULOG/update.log"
    RUN="cd /root; OVERAL_ZIP='$DEST' bash /root/install-overal.sh >> '$ULOG/update.log' 2>&1; c=\$?; echo \"done \$c v${VER} \$(date +%s)\" > '$ULOG/status'"
    # run outside the php-fpm service: the installer restarts php-fpm, which would kill a child process
    if command -v systemd-run >/dev/null 2>&1; then
      systemd-run --unit="overal-update-$(date +%s)" --collect --quiet /bin/bash -c "$RUN" >/dev/null 2>&1 \
        || setsid nohup /bin/bash -c "$RUN" >/dev/null 2>&1 < /dev/null &
    else
      setsid nohup /bin/bash -c "$RUN" >/dev/null 2>&1 < /dev/null &
    fi
    echo "ok v${VER}"
    ;;
  paydomain)
    # own nginx site + Let's Encrypt certificate for the Overal Pay sub-domain (only the two gateway pages are served there)
    D=$(printf '%s' "$SVC" | tr 'A-Z' 'a-z')
    [[ ${#D} -le 253 && "$D" =~ ^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$ ]] || { echo "invalid domain"; exit 2; }
    command -v nginx >/dev/null 2>&1 && [ -d /etc/nginx/sites-available ] || { echo "only nginx is supported for the gateway domain"; exit 3; }
    MAINC=/etc/nginx/sites-available/overal-bot.conf
    MAIN=$(grep -m1 -oE 'server_name[[:space:]]+[^;[:space:]]+' "$MAINC" 2>/dev/null | awk '{print $2}')
    [ "$D" = "$MAIN" ] && { echo "the gateway domain must differ from the main domain ($MAIN)"; exit 2; }
    SOCK=$(grep -m1 -oE 'unix:[^;]+' "$MAINC" 2>/dev/null | cut -d: -f2)
    [ -S "$SOCK" ] || SOCK=$(ls /run/php/php*-fpm.sock 2>/dev/null | sort -V | tail -1)
    [ -S "$SOCK" ] || { echo "php-fpm socket not found"; exit 3; }
    NGX=/etc/nginx/sites-available/overal-pay.conf
    BAK=""; [ -f "$NGX" ] && { BAK=$(mktemp); cp "$NGX" "$BAK"; }
    cat > "$NGX" <<EOF
# Overal Pay gateway domain - written by overal-ctl paydomain
server {
    listen 80;
    listen [::]:80;
    server_name ${D};
    root /var/www/html;
    client_max_body_size 1m;

    location = /overal-pay-check { default_type text/plain; return 200 "overal-pay"; }
    # /t/{bot}/overal.php -> the gateway page of that bot, /t/{bot}/sms.php -> its bank SMS webhook
    rewrite ^/t/(\d+)/(overal|sms)\.php\$ /overal-bot/pay/\$2.php?_t=\$1 last;
    location ~ ^/overal-bot/pay/(overal|sms)\.php\$ {
        internal;
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:${SOCK};
        fastcgi_read_timeout 120;
    }
    location / { return 404; }
}
EOF
    ln -sf "$NGX" /etc/nginx/sites-enabled/overal-pay.conf
    if ! nginx -t >/tmp/overal-pay-nginx.log 2>&1; then
      if [ -n "$BAK" ]; then cp "$BAK" "$NGX"; else rm -f "$NGX" /etc/nginx/sites-enabled/overal-pay.conf; fi
      tail -5 /tmp/overal-pay-nginx.log; echo "nginx config test failed - reverted"; exit 4
    fi
    systemctl reload nginx
    if ls /etc/letsencrypt/accounts/*/directory/* >/dev/null 2>&1; then EM=""; else EM="--register-unsafely-without-email"; fi
    if ! certbot --nginx --non-interactive --agree-tos $EM --keep-until-expiring -d "$D" --redirect >/tmp/overal-pay-certbot.log 2>&1; then
      tail -8 /tmp/overal-pay-certbot.log
      echo "SSL failed: point ${D} (A record) to this server, turn the Cloudflare proxy off, and keep port 80 open"; exit 5
    fi
    nginx -t >/dev/null 2>&1 && systemctl reload nginx
    systemctl enable --now certbot.timer >/dev/null 2>&1
    echo "ok ${D}"
    ;;
  paydomain-off)
    rm -f /etc/nginx/sites-enabled/overal-pay.conf /etc/nginx/sites-available/overal-pay.conf
    nginx -t >/dev/null 2>&1 && systemctl reload nginx
    echo "ok"
    ;;
  *)
    echo "usage: overal-ctl restart|start|stop <service> | reboot | update | paydomain <domain> | paydomain-off"; exit 1 ;;
esac
