<?php
/**
 * Live system information for the SmileXray admin panel (Linux /proc based)
 * and helpers for remote servers (TCP ping, SSH actions).
 */
require_once __DIR__ . '/master.php';

const OVERAL_CTL = '/usr/local/sbin/overal-ctl';

function sys_cpu_times()
{
    $out = [];
    foreach (@file('/proc/stat') ?: [] as $line) {
        if (!preg_match('/^(cpu\d*)\s+(.+)$/', $line, $m)) continue;
        $v = array_map('intval', preg_split('/\s+/', trim($m[2])));
        $idle = ($v[3] ?? 0) + ($v[4] ?? 0);                 // idle + iowait
        $total = array_sum(array_slice($v, 0, 8));            // without guest columns
        $out[$m[1]] = [$idle, $total];
    }
    return $out;
}

/** CPU usage (%) for the whole machine and every core, sampled over $ms milliseconds. */
function sys_cpu_usage($ms = 300)
{
    $a = sys_cpu_times();
    usleep($ms * 1000);
    $b = sys_cpu_times();
    $res = ['total' => 0, 'cores' => []];
    foreach ($b as $k => [$idle, $total]) {
        if (!isset($a[$k])) continue;
        $dt = $total - $a[$k][1];
        $di = $idle - $a[$k][0];
        $pct = $dt > 0 ? round(100 * ($dt - $di) / $dt, 1) : 0;
        if ($k === 'cpu') $res['total'] = $pct; else $res['cores'][] = $pct;
    }
    return $res;
}

function sys_meminfo()
{
    $m = [];
    foreach (@file('/proc/meminfo') ?: [] as $line) {
        if (preg_match('/^(\w+):\s+(\d+)/', $line, $x)) $m[$x[1]] = (int)$x[2] * 1024;
    }
    $total = $m['MemTotal'] ?? 0;
    $avail = $m['MemAvailable'] ?? (($m['MemFree'] ?? 0) + ($m['Cached'] ?? 0));
    return [
        'total' => $total, 'used' => max(0, $total - $avail),
        'swap_total' => $m['SwapTotal'] ?? 0, 'swap_used' => max(0, ($m['SwapTotal'] ?? 0) - ($m['SwapFree'] ?? 0)),
    ];
}

function sys_net_totals()
{
    $rx = $tx = 0;
    foreach (array_slice(@file('/proc/net/dev') ?: [], 2) as $line) {
        [$iface, $data] = array_map('trim', explode(':', $line, 2)) + [1 => ''];
        if ($iface === 'lo' || strpos($iface, 'docker') === 0 || strpos($iface, 'veth') === 0) continue;
        $f = preg_split('/\s+/', trim($data));
        $rx += (int)($f[0] ?? 0);
        $tx += (int)($f[8] ?? 0);
    }
    return ['rx' => $rx, 'tx' => $tx, 't' => microtime(true)];
}

function sys_cpu_model()
{
    $info = @file_get_contents('/proc/cpuinfo') ?: '';
    return preg_match('/model name\s*:\s*(.+)/', $info, $m) ? trim($m[1]) : '';
}

function sys_services()
{
    static $known = ['nginx', 'apache2', 'mysql', 'mariadb', 'x-ui', 'marzban', 'cron'];
    $units = (string)@shell_exec('systemctl list-unit-files --type=service --no-legend --no-pager 2>/dev/null');
    $names = [];
    foreach (explode("\n", $units) as $l) {
        $u = strtok(trim($l), ' ');
        if (!$u) continue;
        $n = preg_replace('/\.service$/', '', $u);
        if (in_array($n, $known, true) || preg_match('/^php[\d.]+-fpm$/', $n)) $names[] = $n;
    }
    $res = [];
    foreach (array_unique($names) as $n) {
        $state = trim((string)@shell_exec('systemctl is-active ' . escapeshellarg($n) . ' 2>/dev/null'));
        $res[] = ['name' => $n, 'state' => $state ?: 'unknown', 'can_stop' => in_array($n, ['x-ui', 'marzban'], true)];
    }
    return $res;
}

function sys_snapshot()
{
    $cpu = sys_cpu_usage(300);
    $load = explode(' ', trim(@file_get_contents('/proc/loadavg') ?: '0 0 0'));
    $up = (float)explode(' ', trim(@file_get_contents('/proc/uptime') ?: '0'))[0];
    $mem = sys_meminfo();
    $dt = @disk_total_space('/') ?: 0;
    $df = @disk_free_space('/') ?: 0;
    $procs = count(glob('/proc/[0-9]*', GLOB_ONLYDIR) ?: []);
    return [
        'cpu' => $cpu, 'cores' => count($cpu['cores']), 'model' => sys_cpu_model(),
        'load' => array_map('floatval', array_slice($load, 0, 3)),
        'uptime' => (int)$up, 'mem' => $mem,
        'disk' => ['total' => $dt, 'used' => $dt - $df],
        'net' => sys_net_totals(), 'procs' => $procs,
        'hostname' => gethostname(), 'php' => PHP_VERSION,
        'services' => sys_services(),
        'ctl' => is_executable(OVERAL_CTL),
        'time' => time(),
    ];
}

/** Run a whitelisted action through the root helper (installed by the installer). */
function sys_ctl($action, $service = '')
{
    if (!is_executable(OVERAL_CTL)) return [false, 'ابزار کنترل سرور نصب نیست. نصب‌کننده را دوباره اجرا کنید.'];
    $cmd = 'sudo -n ' . OVERAL_CTL . ' ' . escapeshellarg($action) . ($service !== '' ? ' ' . escapeshellarg($service) : '') . ' 2>&1';
    exec($cmd, $out, $code);
    return [$code === 0, trim(implode("\n", $out))];
}

/* ---------------- remote servers ---------------- */

function srv_key() { return hash('sha256', overal_conf('cron_key') . '|overal-servers', true); }

function srv_encrypt($plain)
{
    if ($plain === '') return null;
    $iv = random_bytes(12);
    $ct = openssl_encrypt($plain, 'aes-256-gcm', srv_key(), OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $ct);
}

function srv_decrypt($enc)
{
    if (!$enc) return '';
    $raw = base64_decode($enc);
    $iv = substr($raw, 0, 12); $tag = substr($raw, 12, 16); $ct = substr($raw, 28);
    return (string)openssl_decrypt($ct, 'aes-256-gcm', srv_key(), OPENSSL_RAW_DATA, $iv, $tag);
}

/** TCP connect time in ms, or null when unreachable. */
function srv_tcp_ping($host, $port, $timeout = 3.0)
{
    $t = microtime(true);
    $fp = @fsockopen($host, (int)$port, $errno, $errstr, $timeout);
    if (!$fp) return null;
    fclose($fp);
    return (int)round((microtime(true) - $t) * 1000);
}

/** Ping one server row and store the result. Returns [status, ms]. */
function srv_check($s)
{
    $ms = srv_tcp_ping($s['host'], $s['port']);
    $status = $ms === null ? 'offline' : 'online';
    if ($status !== $s['last_status']) {
        overal_q("UPDATE servers SET last_status=?, last_ping_ms=?, last_check=NOW(), last_change=NOW() WHERE id=?", 'sii', $status, $ms, $s['id']);
        if ($s['last_status'] !== 'unknown') tenant_log(0, 'server_' . $status, "{$s['name']} ({$s['host']})");
    } else {
        overal_q("UPDATE servers SET last_ping_ms=?, last_check=NOW() WHERE id=?", 'ii', $ms, $s['id']);
    }
    return [$status, $ms];
}

/** Run a fixed command on a remote server over SSH. */
function srv_ssh($s, $command)
{
    if (!function_exists('ssh2_connect')) return [false, 'افزونه php-ssh2 نصب نیست.'];
    if ($s['ssh_user'] === '' || !$s['ssh_pass_enc']) return [false, 'اطلاعات SSH این سرور ثبت نشده.'];
    $c = @ssh2_connect($s['host'], (int)$s['port']);
    if (!$c) return [false, 'اتصال SSH برقرار نشد.'];
    if (!@ssh2_auth_password($c, $s['ssh_user'], srv_decrypt($s['ssh_pass_enc']))) return [false, 'نام کاربری یا رمز SSH اشتباه است.'];
    $stream = @ssh2_exec($c, $command);
    if (!$stream) return [false, 'اجرای دستور ناموفق بود.'];
    stream_set_blocking($stream, true);
    stream_set_timeout($stream, 15);
    $out = stream_get_contents($stream);
    fclose($stream);
    return [true, trim((string)$out)];
}

const SRV_ACTIONS = [
    'info'      => "echo \"up: $(uptime -p)\"; echo \"load: $(cut -d' ' -f1-3 /proc/loadavg)\"; echo \"cpu: $(nproc) cores\"; free -m | awk '/Mem/{printf \"ram: %d/%d MB\\n\",$3,$2}'; df -h / | awk 'NR==2{print \"disk: \"$3\"/\"$2\" (\"$5\")\"}'; systemctl is-active x-ui >/dev/null 2>&1 && echo 'x-ui: active' || echo 'x-ui: inactive'",
    'xui_restart' => 'systemctl restart x-ui && echo ok',
    'reboot'    => 'nohup sh -c "sleep 2; reboot" >/dev/null 2>&1 & echo ok',
    'shutdown'  => 'nohup sh -c "sleep 2; shutdown -h now" >/dev/null 2>&1 & echo ok',
];
