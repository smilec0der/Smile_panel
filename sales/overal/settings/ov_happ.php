<?php
/** v84: the «افزودن به Happ» buttons (bot and mini app); the owner can turn them off in «اتصال آیفون (Happ)» */
if (!function_exists('ov_happ_on')) {
function ov_happ_on()
{
    global $connection;
    static $on = null;
    if ($on === null) {
        $on = true;
        if (isset($connection) && $connection instanceof mysqli) {
            $r = @$connection->query("SELECT `value` FROM `setting` WHERE `type` = 'HAPP' LIMIT 1");
            $row = $r ? $r->fetch_assoc() : null;
            $c = $row ? (json_decode((string)$row['value'], true) ?: []) : [];
            $on = !isset($c['btn']) || !empty($c['btn']);
        }
    }
    return $on;
}
}
