<?php
require_once dirname(__DIR__) . '/config.php';

// Admin auth check
if (!isset($_SESSION['admin_id'])) {
    header('Location: admin_login.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: students_management.php');
    exit();
}

$studentId = trim($_POST['student_id'] ?? '');

if ($studentId === '') {
    header('Location: students_management.php?error=missing_student');
    exit();
}

try {
    // Get student
    $stmt = $pdo1->prepare('SELECT student_id, full_name, email, email_verified FROM students WHERE student_id = ? LIMIT 1');
    $stmt->execute([$studentId]);
    $student = $stmt->fetch();

    if (!$student) {
        header('Location: students_management.php?error=student_not_found');
        exit();
    }

    // Generate 6-digit code and expiry (1 hour)
    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $expires = date('Y-m-d H:i:s', time() + 3600);

    // Insert token (auto-create table if missing)
    try {
        $ins = $pdo1->prepare('INSERT INTO verification_tokens (student_id, token, expires, created_at) VALUES (?, ?, ?, NOW())');
        $ins->execute([$student['student_id'], $code, $expires]);
    } catch (PDOException $e) {
        if ($e->getCode() === '42S02') { // table not found
            $pdo1->exec(
                "CREATE TABLE IF NOT EXISTS verification_tokens (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    student_id VARCHAR(50) NOT NULL,
                    token VARCHAR(6) NOT NULL,
                    expires DATETIME NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    used_at DATETIME NULL,
                    INDEX idx_student_expires (student_id, expires),
                    INDEX idx_token (token)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
            );
            // retry insert once
            $ins = $pdo1->prepare('INSERT INTO verification_tokens (student_id, token, expires, created_at) VALUES (?, ?, ?, NOW())');
            $ins->execute([$student['student_id'], $code, $expires]);
        } else {
            throw $e;
        }
    }

    // Send email
    $err = null;
    $ok = sendVerificationEmail($student['email'] ?? '', $student['full_name'] ?? 'Student', $code, $err);

    if ($ok) {
        header('Location: students_management.php?sent=1');
        exit();
    } else {
        header('Location: students_management.php?error=email_failed');
        exit();
    }
} catch (Throwable $e) {
    // You can log $e->getMessage() for debugging
    header('Location: students_management.php?error=server');
    exit();
}