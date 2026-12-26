<?php
/** Preview image of a custom (premium) emoji, fetched once from Telegram and cached. */
$GLOBALS['OV_NO_TRANSLATE'] = true;
require __DIR__ . '/includ/ui.php';
require_once __DIR__ . '/../core/buttons.php';
session_write_close();
$id = preg_replace('/\D/', '', (string)($_GET['id'] ?? ''));
$file = strlen($id) >= 15 ? btn_emoji_preview(OVERAL_TENANT, $id) : null;
if (!$file) {
    header('Content-Type: image/svg+xml');
    header('Cache-Control: no-store');
    exit('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" fill="none" stroke="#64748b" stroke-width="2" stroke-dasharray="3 3"/></svg>');
}
$types = ['webp' => 'image/webp', 'png' => 'image/png', 'jpg' => 'image/jpeg'];
header('Content-Type: ' . $types[pathinfo($file, PATHINFO_EXTENSION)]);
header('Cache-Control: private, max-age=604800');
header('X-Content-Type-Options: nosniff');
readfile($file);
