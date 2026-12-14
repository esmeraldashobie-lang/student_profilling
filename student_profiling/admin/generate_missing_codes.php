<?php
session_start();
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

require_once("../db.php");
require_once("../includes/email.php");

$admin_id = $_SESSION['admin_id'];

// Handle bulk code generation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_codes'])) {
    $generated_count = 0;
    $error_count = 0;
    
    try {
        // Get all unverified students without verification codes
        $stmt = $conn->query("
            SELECT s.student_id, s.full_name, s.email 
            FROM students s 
            LEFT JOIN student_verification_tokens svt ON s.student_id = svt.student_id 
            WHERE COALESCE(s.email_verified, 0) = 0 AND svt.student_id IS NULL
        ");
        $students_without_codes = $stmt->fetch_all(MYSQLI_ASSOC);
        
        foreach ($students_without_codes as $student) {
            // Generate 6-digit verification code
            $verification_code = sprintf('%06d', mt_rand(100000, 999999));
            $expires = date('Y-m-d H:i:s', strtotime('+24 hours'));
            
            // Insert verification token
            $stmt = $conn->prepare("INSERT INTO student_verification_tokens (student_id, token, expires, sent_by_admin) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("sssi", $student['student_id'], $verification_code, $expires, $admin_id);
            
            if ($stmt->execute()) {
                // Send email
                $subject = "Email Verification Code - Student Registration";
                $body = "Dear " . $student['full_name'] . ",\n\n";
                $body .= "Your verification code has been generated.\n";
                $body .= "Please use this code to verify your email:\n\n";
                $body .= "Verification Code: " . $verification_code . "\n\n";
                $body .= "This code expires in 24 hours.\n\n";
                $body .= "Best regards,\nStudent Registration System";
                
                if (sendEmail($student['email'], $subject, $body)) {
                    $generated_count++;
                } else {
                    $error_count++;
                }
            } else {
                $error_count++;
            }
        }
        
        if ($generated_count > 0) {
            $success_message = "Generated and sent $generated_count verification codes successfully.";
        }
        if ($error_count > 0) {
            $error_message = "Failed to generate/send $error_count codes. Check email configuration.";
        }
        if ($generated_count == 0 && $error_count == 0) {
            $info_message = "No students found without verification codes.";
        }
        
    } catch (Exception $e) {
        $error_message = "Error: " . $e->getMessage();
    }
}

// Get students without codes
$students_without_codes = [];
try {
    $result = $conn->query("
        SELECT s.student_id, s.full_name, s.email, s.created_at
        FROM students s 
        LEFT JOIN student_verification_tokens svt ON s.student_id = svt.student_id 
        WHERE COALESCE(s.email_verified, 0) = 0 AND svt.student_id IS NULL
        ORDER BY s.created_at DESC
    ");
    $students_without_codes = $result->fetch_all(MYSQLI_ASSOC);
} catch (Exception $e) {
    $error_message = "Error fetching students: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Generate Missing Verification Codes</title>
    <style>
        :root {
            --bg: #f6f8fc;
            --card-bg: #ffffff;
            --primary: #4e73df;
            --primary-dark: #3f64d1;
            --danger: #dc3545;
            --danger-dark: #c82333;
            --text: #1f2937;
            --muted: #6b7280;
            --border: #e5e7eb;
        }
        html, body { height: 100%; }
        body {
            margin: 0 auto;
            padding: 24px;
            max-width: 1100px;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            color: var(--text);
            background: linear-gradient(180deg, #f8fafc 0%, var(--bg) 100%);
        }
        h1 {
            margin: 0 0 16px 0;
            font-size: 1.8rem;
            letter-spacing: .2px;
            color: #111827;
        }
        p { color: var(--muted); }

        /* Panels */
        .panel {
            background: var(--card-bg);
            border: 1px solid var(--border);
            border-radius: 12px;
            box-shadow: 0 4px 18px rgba(0,0,0,.05);
            padding: 18px;
            margin-bottom: 16px;
        }

        /* Alerts */
        .alert {
            padding: 12px 14px;
            margin: 12px 0;
            border-radius: 10px;
            border-left: 5px solid transparent;
        }
        .alert-success { background: #ecfdf5; color: #065f46; border-left-color: #10b981; }
        .alert-error { background: #fef2f2; color: #991b1b; border-left-color: #ef4444; }
        .alert-info { background: #eff6ff; color: #1e40af; border-left-color: #3b82f6; }

        /* Buttons */
        .btn {
            padding: 10px 16px;
            border: none;
            border-radius: 8px;
            color: #fff;
            background: var(--primary);
            cursor: pointer;
            font-weight: 600;
            box-shadow: 0 2px 8px rgba(78,115,223,.25);
            transition: transform .08s ease, background .2s ease, box-shadow .2s ease;
        }
        .btn:hover { background: var(--primary-dark); transform: translateY(-1px); box-shadow: 0 4px 12px rgba(78,115,223,.35); }
        .btn:active { transform: translateY(0); }
        .btn-danger { background: var(--danger); box-shadow: 0 2px 8px rgba(220,53,69,.20); }
        .btn-danger:hover { background: var(--danger-dark); box-shadow: 0 4px 12px rgba(220,53,69,.30); }

        /* Table */
        .table-wrap { overflow: auto; border-radius: 12px; border: 1px solid var(--border); background: var(--card-bg); }
        table { width: 100%; border-collapse: separate; border-spacing: 0; }
        thead th { background: #f8fafc; color: #374151; font-weight: 700; }
        th, td { padding: 12px 14px; border-bottom: 1px solid var(--border); text-align: left; }
        tbody tr:hover { background: #f9fafb; }
        tbody tr:last-child td { border-bottom: none; }

        /* Utility */
        .space { height: 10px; }
        .flex { display: flex; gap: 10px; align-items: center; }
    </style>
</head>
<body>
    <h1>Generate Missing Verification Codes</h1>
    
    <?php if (isset($success_message)): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($success_message); ?></div>
    <?php endif; ?>
    
    <?php if (isset($error_message)): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($error_message); ?></div>
    <?php endif; ?>
    
    <?php if (isset($info_message)): ?>
        <div class="alert alert-info"><?php echo htmlspecialchars($info_message); ?></div>
    <?php endif; ?>
    
    <p>This tool finds students who registered but don't have verification codes and generates them.</p>
    
    <?php if (empty($students_without_codes)): ?>
        <div class="alert alert-info">
            <strong>Good news!</strong> All unverified students have verification codes.
        </div>
    <?php else: ?>
        <div class="alert alert-info">
            Found <strong><?php echo count($students_without_codes); ?></strong> students without verification codes.
        </div>
        
        <form method="POST" onsubmit="return confirm('Generate verification codes for <?php echo count($students_without_codes); ?> students?')">
            <button type="submit" name="generate_codes" class="btn">
                Generate & Send Codes for All Students
            </button>
        </form>
        
        <h2>Students Without Verification Codes</h2>
        <table>
            <thead>
                <tr>
                    <th>Student ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Registered</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($students_without_codes as $student): ?>
                <tr>
                    <td><?php echo htmlspecialchars($student['student_id']); ?></td>
                    <td><?php echo htmlspecialchars($student['full_name']); ?></td>
                    <td><?php echo htmlspecialchars($student['email']); ?></td>
                    <td><?php echo date('M d, Y g:i A', strtotime($student['created_at'])); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    
    <hr>
    <p>
        <a href="admin_dashboard.php">← Back to Dashboard</a> | 
        <a href="verification_codes.php">View All Codes</a> | 
        <a href="../check_tokens.php">Check Database</a>
    </p>
</body>
</html>