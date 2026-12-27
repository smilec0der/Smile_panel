<?php
/**
 * SmileXray multi-tenant bootstrap.
 * Every request carries its bot id (URL /overal-bot/t/{id}/... rewritten to ?_t={id}).
 * This file exposes the same variables the original single-bot baseInfo.php did.
 */
error_reporting(0);
require_once __DIR__ . '/core/master.php';
require_once __DIR__ . '/core/buttons.php';
overal_error_log_setup();

if (!defined('OVERAL_TENANT_ID')) {
    $GLOBALS['__overalTenant'] = overal_resolve_tenant();
    define('OVERAL_TENANT_ID', (int)$GLOBALS['__overalTenant']['id']);
    define('OVERAL_DATA', tenant_data_dir(OVERAL_TENANT_ID));
    define('OVERAL_PLAN', $GLOBALS['__overalTenant']['plan']);
    define('OVERAL_TG', rtrim(overal_conf('telegram_api') ?: 'https://api.telegram.org', '/'));
}

$botToken   = $GLOBALS['__overalTenant']['bot_token'];
$dbUserName = overal_conf('db_user');
$dbPassword = overal_conf('db_pass');
$dbName     = tenant_db_name(OVERAL_TENANT_ID);
$botUrl     = tenant_bot_url(OVERAL_TENANT_ID);
$admin      = (int)$GLOBALS['__overalTenant']['admin_id'];
