<?php
/**
 * Schema upgrades for existing installations (run by the installer on every update).
 * Each step checks first, so running it again is harmless.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/master.php';

function col_exists($table, $col)
{
    $r = overal_q("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?", 'ss', $table, $col);
    return !empty($r);
}

$steps = [
    ['tenants', 'suspend_reason', "ALTER TABLE tenants ADD COLUMN suspend_reason VARCHAR(500) NOT NULL DEFAULT '' AFTER `status`"],
    ['tenants', 'panel_user', "ALTER TABLE tenants ADD COLUMN panel_user VARCHAR(64) NULL DEFAULT NULL, ADD UNIQUE KEY uq_panel_user (panel_user)"],
    ['tenants', 'panel_pass_enc', "ALTER TABLE tenants ADD COLUMN panel_pass_enc TEXT NULL"],
    ['tenants', 'backup_on_expire', "ALTER TABLE tenants ADD COLUMN backup_on_expire TINYINT(1) NOT NULL DEFAULT 1"],
    ['tenants', 'bot_name', "ALTER TABLE tenants ADD COLUMN bot_name VARCHAR(128) NOT NULL DEFAULT '' AFTER bot_username"],
    ['tenants', 'panel_lang', "ALTER TABLE tenants ADD COLUMN panel_lang VARCHAR(2) NOT NULL DEFAULT 'fa'"],
    ['panel_users', 'lang', "ALTER TABLE panel_users ADD COLUMN lang VARCHAR(2) NOT NULL DEFAULT 'fa'"],
    ['panel_users', 'theme', "ALTER TABLE panel_users ADD COLUMN theme VARCHAR(20) NOT NULL DEFAULT ''"],
    ['tenants', 'panel_theme', "ALTER TABLE tenants ADD COLUMN panel_theme VARCHAR(20) NOT NULL DEFAULT ''"],
    // v50: several servers, plans with features, reminders
    ['tenants', 'node_id', "ALTER TABLE tenants ADD COLUMN node_id INT UNSIGNED NOT NULL DEFAULT 0"],
    ['tenants', 'moved_at', "ALTER TABLE tenants ADD COLUMN moved_at DATETIME NULL DEFAULT NULL"],
    ['tenants', 'plan_id', "ALTER TABLE tenants ADD COLUMN plan_id INT UNSIGNED NOT NULL DEFAULT 0"],
    ['tenants', 'features', "ALTER TABLE tenants ADD COLUMN features TEXT NULL"],
    ['tenants', 'moved_url', "ALTER TABLE tenants ADD COLUMN moved_url VARCHAR(255) NOT NULL DEFAULT ''"],
    ['tenants', 'warned', "ALTER TABLE tenants ADD COLUMN warned VARCHAR(100) NOT NULL DEFAULT ''"],
    ['plans', 'features', "ALTER TABLE plans ADD COLUMN features TEXT NULL"],
    ['plans', 'tagline', "ALTER TABLE plans ADD COLUMN tagline VARCHAR(100) NOT NULL DEFAULT ''"],
    ['panel_users', 'totp_secret', "ALTER TABLE panel_users ADD COLUMN totp_secret VARCHAR(64) NULL DEFAULT NULL"],
];
foreach ($steps as [$table, $col, $sql]) {
    if (!col_exists($table, $col)) {
        echo master_db()->query($sql) ? "added {$table}.{$col}\n" : "FAILED {$table}.{$col}: " . master_db()->error . "\n";
    }
}
// v3: every bot is premium
overal_q("UPDATE tenants SET `plan`='premium' WHERE `plan`='trial'");
// v3: login details for each bot owner panel
foreach (overal_q("SELECT id FROM tenants WHERE `status`<>'deleted' AND (panel_user IS NULL OR panel_user='' OR panel_pass_enc IS NULL)") ?: [] as $r) {
    tenant_panel_creds($r['id']);
}
// v4: display name of each bot (getMe first_name)
foreach (overal_q("SELECT * FROM tenants WHERE `status`<>'deleted' AND bot_name=''") ?: [] as $t) {
    tenant_refresh_name($t);
}
// v4: tables added to every bot database
foreach (overal_q("SELECT id FROM tenants") ?: [] as $r) {
    tenant_db_upgrade($r['id']);
}
echo "migrations done\n";
