<?php
require_once '../config.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: logins.php'); exit(); }
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

$input = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';

if ($input === '' || $password === '') { header('Location: logins.php?error=invalid'); exit(); }

try {
    if (!isset($pdo1) || !($pdo1 instanceof PDO)) {
        error_log('Faculty/process_login.php: $pdo1 not set or not PDO');
        header('Location: logins.php?error=database_error'); exit();
    }
    $pdo1->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Detect whether faculty_register uses faculty_id or instructor_id
    $colStmt = $pdo1->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'faculty_register' AND COLUMN_NAME = 'faculty_id'");
    $colStmt->execute();
    $hasFacultyIdCol = (int)$colStmt->fetchColumn() > 0;
    $idColumn = $hasFacultyIdCol ? 'faculty_id' : 'instructor_id';

    $stmt = $pdo1->prepare("SELECT * FROM `faculty_register` WHERE $idColumn = ? OR username = ? OR email = ? LIMIT 1");
    $stmt->execute([$input, $input, $input]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || !password_verify($password, $user['password'])) {
        header('Location: logins.php?error=invalid'); exit();
    }

    session_regenerate_id(true);
    // Normalize to set $_SESSION['faculty_id'] even if table uses instructor_id
    $_SESSION['faculty_id'] = $user['faculty_id'] ?? ($user['instructor_id'] ?? '');
    $_SESSION['username']      = $user['username'];
    $_SESSION['full_name']     = $user['full_name'];
    $_SESSION['email']         = $user['email'] ?? '';
    $_SESSION['logged_in']     = true;
    header('Location: dashboard.php'); exit();

} catch (Throwable $e) {
    error_log('Faculty/process_login.php DB error: ' . $e->getMessage());
    header('Location: logins.php?error=database_error'); exit();
}