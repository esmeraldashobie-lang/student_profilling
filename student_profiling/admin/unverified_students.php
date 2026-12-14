<?php
session_start();
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

require_once("../db.php");
require_once("../includes/email.php");

$admin_id = $_SESSION['admin_id'];
$admin_username = $_SESSION['admin_username'];

// Handle verification code sending
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_verification'])) {
    $student_id = $_POST['student_id'] ?? '';
    
    try {
        // Get student details
        $stmt = $conn->prepare("SELECT student_id, full_name, email, email_verified FROM students WHERE student_id = ?");
        $stmt->bind_param("s", $student_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $student = $result->fetch_assoc();
        
        if ($student && (int)($student['email_verified'] ?? 0) === 0) {
            // Generate 6-digit verification code
            $verification_code = sprintf('%06d', mt_rand(0, 999999));
            $expires = date('Y-m-d H:i:s', strtotime('+24 hours'));
            
            // Insert verification token
            $stmt = $conn->prepare("INSERT INTO student_verification_tokens (student_id, token, expires, sent_by_admin) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("sssi", $student_id, $verification_code, $expires, $admin_id);
            $stmt->execute();
            
            // Send email
            $subject = "Email Verification Code - Student Registration";
            $body = "Dear " . $student['full_name'] . ",\n\n";
            $body .= "Your student registration has been reviewed and approved by the admin.\n";
            $body .= "Please use the following verification code to complete your email verification:\n\n";
            $body .= "Verification Code: " . $verification_code . "\n\n";
            $body .= "This code will expire in 24 hours.\n";
            $body .= "Please visit the verification page and enter this code along with your email address.\n\n";
            $body .= "If you did not register for this account, please ignore this email.\n\n";
            $body .= "Best regards,\nStudent Registration System";
            
            if (sendEmail($student['email'], $subject, $body)) {
                $success_message = "Verification code sent successfully to " . $student['email'];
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

// Get unverified students
$unverified_students = [];
try {
    $result = $conn->query("
        SELECT s.*, c.name as course_name, c.code as course_code,
               svt.token as last_token, svt.created_at as token_sent_at, svt.expires as token_expires
        FROM students s 
        LEFT JOIN courses c ON s.course_id = c.id 
        LEFT JOIN student_verification_tokens svt ON s.student_id = svt.student_id 
            AND svt.id = (SELECT MAX(id) FROM student_verification_tokens WHERE student_id = s.student_id)
        WHERE COALESCE(s.email_verified, 0) = 0 
        ORDER BY s.created_at DESC
    ");
    $unverified_students = $result->fetch_all(MYSQLI_ASSOC);
} catch (Exception $e) {
    $error_message = "Error fetching unverified students: " . $e->getMessage();
}

// Check if this is an AJAX fragment request
$is_fragment = isset($_GET['fragment']) && $_GET['fragment'] == '1';
if ($is_fragment) {
    // Only output the content section for AJAX loading
    ?>
    <div class="section-header">
        <h3><i class="fas fa-user-clock"></i> Unverified Students (<?php echo count($unverified_students); ?>)</h3>
        <p>Students waiting for email verification. Click "Send Code" to send verification code to their email.</p>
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

        <?php if (empty($unverified_students)): ?>
            <div class="alert alert-info">
                <i class="fas fa-info-circle"></i> No unverified students found. All students have been verified!
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Student ID</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Course</th>
                            <th>Year Level</th>
                            <th>Registered</th>
                            <th>Last Code Sent</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($unverified_students as $student): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($student['student_id']); ?></td>
                            <td>
                                <strong><?php echo htmlspecialchars($student['full_name']); ?></strong>
                                <br><small class="text-muted">@<?php echo htmlspecialchars($student['username']); ?></small>
                            </td>
                            <td><?php echo htmlspecialchars($student['email']); ?></td>
                            <td>
                                <?php if ($student['course_code']): ?>
                                    <span class="badge badge-primary"><?php echo htmlspecialchars($student['course_code']); ?></span>
                                    <br><small><?php echo htmlspecialchars($student['course_name']); ?></small>
                                <?php else: ?>
                                    <span class="text-muted">No Course</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($student['yearlevel'] ?? 'N/A'); ?></td>
                            <td>
                                <small><?php echo date('M d, Y', strtotime($student['created_at'])); ?></small>
                                <br><small class="text-muted"><?php echo date('g:i A', strtotime($student['created_at'])); ?></small>
                            </td>
                            <td>
                                <?php if ($student['last_token']): ?>
                                    <small class="text-success">
                                        <?php echo date('M d, Y g:i A', strtotime($student['token_sent_at'])); ?>
                                    </small>
                                    <br><small class="text-muted">
                                        Expires: <?php echo date('M d g:i A', strtotime($student['token_expires'])); ?>
                                    </small>
                                <?php else: ?>
                                    <span class="text-muted">Never sent</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <button class="btn btn-primary btn-sm" onclick="viewStudentProfile('<?php echo $student['student_id']; ?>')">
                                    <i class="fas fa-eye"></i> View
                                </button>
                                <form method="POST" style="display: inline-block;" onsubmit="return confirm('Send verification code to <?php echo htmlspecialchars($student['email']); ?>?')">
                                    <input type="hidden" name="student_id" value="<?php echo htmlspecialchars($student['student_id']); ?>">
                                    <button type="submit" name="send_verification" class="btn btn-success btn-sm">
                                        <i class="fas fa-envelope"></i> Send Code
                                    </button>
                                </form>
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
        .badge-primary {
            background-color: #007bff;
        }
        .text-muted {
            color: #6c757d;
        }
        .text-success {
            color: #28a745;
        }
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
        .btn-primary {
            background-color: #007bff;
            color: white;
        }
        .btn-success {
            background-color: #28a745;
            color: white;
        }
        .btn-sm {
            padding: 4px 8px;
            font-size: 11px;
        }
        .btn:hover {
            opacity: 0.9;
            transform: translateY(-1px);
        }
        
        /* Modal styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }
        .modal-content {
            background-color: #fefefe;
            margin: 5% auto;
            padding: 20px;
            border: none;
            border-radius: 8px;
            width: 90%;
            max-width: 600px;
            position: relative;
        }
        .close {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
            position: absolute;
            right: 15px;
            top: 10px;
        }
        .close:hover {
            color: #000;
        }
    </style>

    <script>
        function viewStudentProfile(studentId) {
            // Create and show modal for student profile
            const modal = document.createElement('div');
            modal.className = 'modal';
            modal.style.display = 'block';
            modal.innerHTML = `
                <div class="modal-content" style="max-width: 800px; max-height: 90vh; overflow-y: auto;">
                    <span class="close" onclick="this.closest('.modal').remove()">&times;</span>
                    <div id="studentProfileContent">
                        <p style="text-align: center; padding: 20px;">Loading student profile...</p>
                    </div>
                </div>
            `;
            document.body.appendChild(modal);
            
            // Load student profile content
            fetch('../get_student_profile.php?student_id=' + studentId)
                .then(response => response.text())
                .then(data => {
                    document.getElementById('studentProfileContent').innerHTML = data;
                })
                .catch(error => {
                    document.getElementById('studentProfileContent').innerHTML = 
                        '<p style="color: red; text-align: center; padding: 20px;">Error loading profile: ' + error.message + '</p>';
                });
        }
        
        // Auto-refresh the fragment every 30 seconds to show updated verification status
        setTimeout(function() {
            if (typeof loadAdminFragment === 'function') {
                loadAdminFragment('unverified_students.php?fragment=1', 'management-container');
            }
        }, 30000);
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
    <title>Unverified Students - Admin Panel</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="admin_dashboard.css">
</head>
<body>
    <div class="dashboard-container">
        <div class="sidebar">
            <div class="sidebar-header">
                <img src="../nemsu.png" alt="NEMSU Logo" class="logo">
                <div class="admin-text">Admin Panel</div>
            </div>
            <?php include 'sidebar.php'; ?>
        </div>
        
        <div class="main-content">
            <div class="header">
                <h1>Unverified Students</h1>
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
                <!-- Content will be loaded here via AJAX or displayed directly -->
                <?php
                // Include the fragment content directly when not AJAX
                $_GET['fragment'] = '1';
                include $_SERVER['PHP_SELF'];
                ?>
            </div>
        </div>
    </div>
</body>
</html>