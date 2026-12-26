<?php
/** Light live numbers of this server for the dashboard (CPU, RAM, disk) — Linux /proc based. */
require_once __DIR__ . '/../../core/sysinfo.php';

function panel_sys_stats($ms = 200)
{
    try {
        $cpu = sys_cpu_usage($ms);
        $mem = sys_meminfo();
        $dt = (float)(@disk_total_space('/') ?: 0);
        $df = (float)(@disk_free_space('/') ?: 0);
        $load = explode(' ', trim((string)@file_get_contents('/proc/loadavg')) ?: '0 0 0');
        $up = (int)explode(' ', trim((string)@file_get_contents('/proc/uptime')) ?: '0')[0];
        $pct = function ($u, $t) { return $t > 0 ? round(100 * $u / $t, 1) : 0; };
        return [
            'ok' => true,
            'cpu' => ['pct' => (float)$cpu['total'], 'cores' => count($cpu['cores'])],
            'ram' => ['pct' => $pct($mem['used'], $mem['total']), 'used' => (int)$mem['used'], 'total' => (int)$mem['total']],
            'disk' => ['pct' => $pct($dt - $df, $dt), 'used' => (int)($dt - $df), 'total' => (int)$dt],
            'load' => (float)($load[0] ?? 0),
            'uptime' => $up,
        ];
    } catch (Throwable $e) {
        return ['ok' => false];
    }
}
