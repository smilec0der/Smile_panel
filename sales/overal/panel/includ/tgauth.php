<?php
/** Who may open the owner panel from Telegram: the owner, or an admin with the «پنل وب» permission. */
function panel_tg_allowed($conn, $uid, $ownerId)
{
    $uid = (int)$uid;
    if ($uid <= 0) return false;
    if ($uid === (int)$ownerId) return true;
    $st = $conn->prepare("SELECT `isAdmin` FROM `users` WHERE `userid` = ? LIMIT 1");
    $s = (string)$uid; $st->bind_param('s', $s); $st->execute();
    $row = $st->get_result()->fetch_assoc(); $st->close();
    if (empty($row['isAdmin'])) return false;
    $r = $conn->query("SELECT `value` FROM `setting` WHERE `type` = 'ADMIN_PERMS' LIMIT 1");
    $p = $r ? (json_decode((string)($r->fetch_row()[0] ?? '{}'), true) ?: []) : [];
    return in_array('webpanel', ov_perm_resolve($p, $uid), true);   // no list saved = every permission
}
