<?php
// logout.php
require_once __DIR__ . '/config.php';

// เคลียร์ค่าทั้งหมดใน Session Array
$_SESSION = [];

// ลบ Session Cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// ทำลาย Session
session_destroy();

header('Location: ' . SITE_URL . '/login.php');
exit;
