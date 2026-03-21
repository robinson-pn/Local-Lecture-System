<?php
/* =============================================================
   AUTH_CHECK.PHP
   - Protects pages from unauthenticated access
   - ALSO blocks users that admin has set to status = 'blocked'
   ============================================================= */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

/* ---- DB include (works whether auth_check.php is in /includes or root) ---- */
$dbPathA = __DIR__ . "/config/db.php";
$dbPathB = __DIR__ . "/../config/db.php";
if (file_exists($dbPathA)) {
    require_once $dbPathA;
} else {
    require_once $dbPathB;
}

$uid = (int)$_SESSION['user_id'];

$stmt = $conn->prepare("SELECT status FROM users WHERE id = ? LIMIT 1");
$stmt->bind_param("i", $uid);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

/* If user not found OR blocked → logout */
if (!$row || (isset($row['status']) && $row['status'] === 'blocked')) {

    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    session_destroy();

    header("Location: index.php?blocked=1");
    exit();
}
?>