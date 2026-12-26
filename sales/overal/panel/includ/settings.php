<?php
/** Read / write the bot's JSON settings rows (setting.type = PAYMENT_KEYS, BOT_STATES …). */
function setting_json($type)
{
    $v = qv("SELECT value FROM setting WHERE type=?", 's', $type);
    $d = $v ? json_decode($v, true) : [];
    return is_array($d) ? $d : [];
}
function setting_json_save($type, array $data)
{
    $json = json_encode($data, JSON_UNESCAPED_UNICODE);
    if (q1("SELECT id FROM setting WHERE type=?", 's', $type)) q("UPDATE setting SET value=? WHERE type=?", 'ss', $json, $type);
    else q("INSERT INTO setting (type, value) VALUES (?,?)", 'ss', $type, $json);
}
