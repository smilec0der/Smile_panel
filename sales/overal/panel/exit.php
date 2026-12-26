<?php
require_once __DIR__ . '/includ/psession.php';
$_SESSION = [];
session_destroy();
header('Location: login.php?e=out');
