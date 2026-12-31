#!/bin/bash
set -euo pipefail
sudo apt-get update -qq
sudo apt-get install -y --no-install-recommends qemu-system-x86 qemu-utils cloud-image-utils genisoimage seabios
image=noble-server-cloudimg-amd64.img
base=https://cloud-images.ubuntu.com/noble/current
curl -fLsS --retry 3 "$base/$image" -o "$image"
curl -fLsS --retry 3 "$base/SHA256SUMS" | grep -F " $image" >image.sum || curl -fLsS "$base/SHA256SUMS" | grep -F "*$image" >image.sum
sha256sum -c image.sum --ignore-missing
qemu-img resize "$image" 14G
genisoimage -quiet -J -R -V SMILE -o app.iso SmileFull.pyz
cat >user-data <<'EOF'
#!/bin/bash
exec >/dev/ttyS0 2>&1
trap 'echo VM_EXIT_$?; sync; sleep 5; poweroff -f' EXIT
set -e
echo VM_STARTED
ip link
mount -o ro /dev/disk/by-label/SMILE /mnt
openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj /CN=shop.example.org -addext subjectAltName=DNS:shop.example.org -keyout /root/test.key -out /usr/local/share/ca-certificates/test.crt
update-ca-certificates
printf 'shop.example.org\n88\n/usr/local/share/ca-certificates/test.crt\n/root/test.key\n' | python3 /mnt/SmileFull.pyz --full-offline >/root/log 2>&1 || { tail -50 /root/log; exit 1; }
set -x
sha256sum /usr/bin/smile-panel >/root/cli.sha
python3 /mnt/SmileFull.pyz --upgrade-panel >/root/recheck.log 2>&1 || { tail -20 /root/recheck.log; exit 1; }
sha256sum -c /root/cli.sha
systemctl is-active vpn-ui smile-shop mariadb cron
test -s /opt/vpn-ui/vpn-ui.db
test -f /opt/smile-shop/www/overal-bot/panel/automation.php
test ! -e /opt/smile-shop/.activated
curl -fsS --resolve shop.example.org:88:127.0.0.1 https://shop.example.org:88/overal-bot/panel/login.php | grep -qi password
set +x
echo VM_TEST_SUCCESS
EOF
cloud-localds seed.img user-data
opts=(-accel tcg -cpu max)
if [[ -c /dev/kvm ]]; then opts=(-accel kvm -cpu host); fi
sudo timeout 1200 qemu-system-x86_64 "${opts[@]}" -smp 2 -m 4000 -display none -serial stdio -no-reboot -nic none \
 -drive file="$image",if=virtio,format=qcow2 -drive file=seed.img,if=virtio,format=raw -cdrom app.iso >vm.log 2>&1 || { tail -45 vm.log; exit 1; }
tail -65 vm.log
grep -q '^VM_TEST_SUCCESS' vm.log
