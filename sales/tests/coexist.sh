#!/bin/bash
# GitHub runner only. Model a live x-ui service, including an open database.
set -eu
test "${GITHUB_ACTIONS:-}" = true
case "$1" in
start)
  test ! -e /etc/x-ui
  test ! -e /usr/local/x-ui
  test ! -e /etc/systemd/system/x-ui.service
  mkdir /etc/x-ui /usr/local/x-ui
  echo existing >/etc/x-ui/x-ui.db
  echo separate >/etc/x-ui/vpn-ui.db
  cat >/usr/local/x-ui/x-ui <<'EOF'
#!/bin/bash
exec 3</etc/x-ui/x-ui.db
exec 4</etc/x-ui/vpn-ui.db
exec sleep 1800
EOF
  chmod 755 /usr/local/x-ui/x-ui
  printf '%s\n' '[Service]' 'ExecStart=/usr/local/x-ui/x-ui' >/etc/systemd/system/x-ui.service
  systemctl daemon-reload
  systemctl start x-ui
  systemctl show -p MainPID --value x-ui >/tmp/old-xui-pid
  sha256sum /etc/x-ui/* /usr/local/x-ui/* /etc/systemd/system/x-ui.service >/tmp/old-xui-files
  ;;
check)
  systemctl is-active x-ui vpn-ui
  test "$(systemctl show -p MainPID --value x-ui)" = "$(cat /tmp/old-xui-pid)"
  sha256sum -c /tmp/old-xui-files
  test -s /opt/vpn-ui/vpn-ui.db
  test "$(find /etc/x-ui -mindepth 1 | wc -l)" = 2
  ;;
esac
