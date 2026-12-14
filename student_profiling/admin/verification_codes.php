<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

require_once("../db.php");
require_once("../includes/email.php");

$admin_id = $_SESSION['admin_id'];
$admin_username = $_SESSION['admin_username'];

// Handle resend verification code
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resend_code'])) {
    $student_id = $_POST['student_id'] ?? '';
    
    try {
        // Get student details
        $stmt = $conn->prepare("SELECT student_id, full_name, email, email_verified FROM students WHERE student_id = ?");
        $stmt->bind_param("s", $student_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $student = $result->fetch_assoc();
        
        if ($student && !$student['email_verified']) {
            // Generate new 6-digit verification code
            $verification_code = sprintf('%06d', mt_rand(100000, 999999));
            $expires = date('Y-m-d H:i:s', strtotime('+24 hours'));
            
            // Insert new verification token
            $stmt = $conn->prepare("INSERT INTO student_verification_tokens (student_id, token, expires, sent_by_admin) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("sssi", $student_id, $verification_code, $expires, $admin_id);
            $stmt->execute();
            
            // Send email
            $subject = "New Email Verification Code - Student Registration";
            $body = "Dear " . $student['full_name'] . ",\n\n";
            $body .= "A new verification code has been generated for your account.\n";
            $body .= "Please use the following verification code:\n\n";
            $body .= "Verification Code: " . $verification_code . "\n\n";
            $body .= "This code will expire in 24 hours.\n\n";
            $body .= "Best regards,\nStudent Registration System";
            
            if (sendEmail($student['email'], $subject, $body)) {
                $success_message = "New verification code sent successfully to " . $student['email'];
            } else {
                $error_message = "Failed to send verification email. Please check email configuration.";
            }
        } else {
            $error_message = "Student not found or already verified.";
        }
    } catch (Exception $e) {
        $error_message = "Error sending verification code: " . $e->getMessage();
    }
}

// Get all verification codes with student info
$verification_codes = [];
try {
    $result = $conn->query("
        SELECT svt.*, s.full_name, s.email, s.email_verified, s.created_at as registration_date,
               c.name as course_name, c.code as course_code,
               a.username as sent_by_admin_name
        FROM student_verification_tokens svt
        JOIN students s ON svt.student_id = s.student_id
        LEFT JOIN courses c ON s.course_id = c.id
        LEFT JOIN admins a ON svt.sent_by_admin = a.id
        ORDER BY svt.created_at DESC
        LIMIT 100
    ");
    $verification_codes = $result->fetch_all(MYSQLI_ASSOC);
} catch (Exception $e) {
    $error_message = "Error fetching verification codes: " . $e->getMessage();
}

// Check if this is an AJAX fragment request
$is_fragment = isset($_GET['fragment']) && $_GET['fragment'] == '1';
if ($is_fragment) {
    ?>
    <div class="section-header">
        <h3><i class="fas fa-key"></i> Verification Codes Management</h3>
        <p>View all generated verification codes and their status. Codes are automatically generated when students register.</p>
    </div>
    <div class="section-content">
        <?php if (isset($success_message)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success_message); ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($error_message)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>

        <?php if (empty($verification_codes)): ?>
            <div class="alert alert-info">
                <i class="fas fa-info-circle"></i> No verification codes found.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Student</th>
                            <th>Email</th>
                            <th>Code</th>
                            <th>Generated</th>
                            <th>Expires</th>
                            <th>Status</th>
                            <th>Sent By</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($verification_codes as $code): ?>
                        <?php 
                            $is_expired = strtotime($code['expires']) < time();
                            $is_used = !empty($code['used_at']);
                            $is_verified = (bool)$code['email_verified'];
                        ?>
                        <tr class="<?php echo $is_verified ? 'table-success' : ($is_expired ? 'table-warning' : ''); ?>">
                            <td>
                                <strong><?php echo htmlspecialchars($code['full_name']); ?></strong>
                                <br><small class="text-muted">ID: <?php echo htmlspecialchars($code['student_id']); ?></small>
                                <?php if ($code['course_code']): ?>
                                    <br><span class="badge badge-primary"><?php echo htmlspecialchars($code['course_code']); ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($code['email']); ?></td>
                            <td>
                                <code class="verification-code"><?php echo htmlspecialchars($code['token']); ?></code>
                                <button class="btn btn-sm btn-outline-secondary copy-btn" onclick="copyToClipboard('<?php echo $code['token']; ?>')" title="Copy code">
                                    <i class="fas fa-copy"></i>
                                </button>
                            </td>
                            <td>
                                <small><?php echo date('M d, Y g:i A', strtotime($code['created_at'])); ?></small>
                            </td>
                            <td>
                                <small class="<?php echo $is_expired ? 'text-danger' : 'text-success'; ?>">
                                    <?php echo date('M d, Y g:i A', strtotime($code['expires'])); ?>
                                    <?php if ($is_expired): ?>
                                        <br><span class="badge badge-danger">Expired</span>
                                    <?php endif; ?>
                                </small>
                            </td>
                            <td>
                                <?php if ($is_verified): ?>
                                    <span class="badge badge-success">Verified</span>
                                    <?php if ($code['used_at']): ?>
                                        <br><small class="text-muted">Used: <?php echo date('M d g:i A', strtotime($code['used_at'])); ?></small>
                                    <?php endif; ?>
                                <?php elseif ($is_used): ?>
                                    <span class="badge badge-info">Used</span>
                                    <br><small class="text-muted"><?php echo date('M d g:i A', strtotime($code['used_at'])); ?></small>
                                <?php elseif ($is_expired): ?>
                                    <span class="badge badge-warning">Expired</span>
                                <?php else: ?>
                                    <span class="badge badge-secondary">Pending</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <small><?php echo htmlspecialchars($code['sent_by_admin_name'] ?? 'System'); ?></small>
                            </td>
                            <td>
                                <?php if (!$is_verified): ?>
                                    <form method="POST" style="display: inline-block;" onsubmit="return confirm('Send new verification code to <?php echo htmlspecialchars($code['email']); ?>?')">
                                        <input type="hidden" name="student_id" value="<?php echo htmlspecialchars($code['student_id']); ?>">
                                        <button type="submit" name="resend_code" class="btn btn-warning btn-sm">
                                            <i class="fas fa-redo"></i> Resend
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <button class="btn btn-primary btn-sm" onclick="viewStudentProfile('<?php echo $code['student_id']; ?>')">
                                    <i class="fas fa-eye"></i> View
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <style>
        .alert {
            padding: 12px 16px;
            margin-bottom: 16px;
            border-radius: 6px;
            border-left: 4px solid;
        }
        .alert-success {
            background-color: #d4edda;
            color: #155724;
            border-left-color: #28a745;
        }
        .alert-danger {
            background-color: #f8d7da;
            color: #721c24;
            border-left-color: #dc3545;
        }
        .alert-info {
            background-color: #d1ecf1;
            color: #0c5460;
            border-left-color: #17a2b8;
        }
        .table-responsive {
            overflow-x: auto;
        }
        .badge {
            display: inline-block;
            padding: 4px 8px;
            font-size: 12px;
            font-weight: bold;
            border-radius: 4px;
            color: white;
        }
        .badge-primary { background-color: #007bff; }
        .badge-success { background-color: #28a745; }
        .badge-warning { background-color: #ffc107; color: #212529; }
        .badge-danger { background-color: #dc3545; }
        .badge-info { background-color: #17a2b8; }
        .badge-secondary { background-color: #6c757d; }
        
        .table-success { background-color: rgba(40, 167, 69, 0.1); }
        .table-warning { background-color: rgba(255, 193, 7, 0.1); }
        
        .verification-code {
            font-family: 'Courier New', monospace;
            font-size: 14px;
            font-weight: bold;
            background-color: #f8f9fa;
            padding: 4px 8px;
            border-radius: 4px;
            border: 1px solid #dee2e6;
        }
        
        .copy-btn {
            margin-left: 8px;
            padding: 2px 6px;
        }
        
        .text-muted { color: #6c757d; }
        .text-success { color: #28a745; }
        .text-danger { color: #dc3545; }
        
        .btn {
            padding: 6px 12px;
            border: none;
            border-radius: 4px;
            font-size: 12px;
            cursor: pointer;
            margin-right: 4px;
            text-decoration: none;
            display: inline-block;
        }
        .btn-primary { background-color: #007bff; color: white; }
        .btn-warning { background-color: #ffc107; color: #212529; }
        .btn-outline-secondary { 
            background-color: transparent; 
            color: #6c757d; 
            border: 1px solid #6c757d; 
        }
        .btn-sm { padding: 4px 8px; font-size: 11px; }
        .btn:hover { opacity: 0.9; transform: translateY(-1px); }
    </style>

    <script>
        function copyToClipboard(text) {
            navigator.clipboard.writeText(text).then(function() {
                // Show temporary success message
                const btn = event.target.closest('.copy-btn');
                const originalHtml = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-check"></i>';
                btn.style.color = '#28a745';
                setTimeout(() => {
                    btn.innerHTML = originalHtml;
                    btn.style.color = '';
                }, 1500);
            }).catch(function(err) {
                console.error('Could not copy text: ', err);
                alert('Failed to copy code to clipboard');
            });
        }
        
        function viewStudentProfile(studentId) {
            if (typeof viewStudent === 'function') {
                viewStudent(studentId);
            } else {
                window.open('../get_student_profile.php?student_id=' + studentId, '_blank', 'width=800,height=600');
            }
        }
    </script>
    <?php
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verification Codes - Admin Panel</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="admin_dashboard.css">
</head>
<body>
        <div class="sidebar">
                <div class="sidebar-header">
                <img src="../nemsu.png" alt="NEMSU Logo" class="logo">
                <div class="admin-text">Admin Panel</div>
            </div>
            <?php include 'sidebar.php'; ?>
        </div>
    <div class="dashboard-container">
        
        
        <div class="main-content">
            <div class="header">
                <h1>Verification Codes</h1>
                <div class="admin-info">
                    <div class="admin-avatar">
                        <?php echo strtoupper(substr($admin_username, 0, 1)); ?>
                    </div>
                    <span>Welcome, <?php echo htmlspecialchars($admin_username); ?></span>
                    <a href="admin_logout.php" class="logout-btn">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>

            <div class="content-section">
                <?php
                $_GET['fragment'] = '1';
                // Include this file to render the fragment reliably regardless of URL case or include_path
                include __FILE__;
                ?>
            </div>
        </div>
    </div>
</body>
</html>