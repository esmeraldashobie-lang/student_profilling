<?php
session_start();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Admin Diagnostic</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        .status { padding: 10px; margin: 10px 0; border-radius: 5px; }
        .success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .warning { background: #fff3cd; color: #856404; border: 1px solid #ffeaa7; }
        .info { background: #d1ecf1; color: #0c5460; border: 1px solid #bee5eb; }
    </style>
</head>
<body>
    <h1>Admin System Diagnostic</h1>
    
    <h2>Session Status</h2>
    <?php if (empty($_SESSION['admin_id'])): ?>
        <div class="error">
            <strong>❌ Not logged in as admin</strong><br>
            You need to log in first. <a href="admin_login.php">Go to Admin Login</a>
        </div>
    <?php else: ?>
        <div class="success">
            <strong>✅ Admin logged in</strong><br>
            Admin ID: <?= htmlspecialchars($_SESSION['admin_id']) ?><br>
            Username: <?= htmlspecialchars($_SESSION['admin_username'] ?? 'Unknown') ?>
        </div>
    <?php endif; ?>
    
    <h2>Database Connections</h2>
    <?php
    try {
        include('../config.php');
        echo '<div class="success">✅ Config loaded successfully</div>';
        
        // Test PDO1
        try {
            $pdo1->query("SELECT 1");
            echo '<div class="success">✅ student_profilling database connection OK</div>';
        } catch (Exception $e) {
            echo '<div class="error">❌ student_profilling database error: ' . htmlspecialchars($e->getMessage()) . '</div>';
        }
        
        // Test PDO2
        try {
            $pdo2->query("SELECT 1");
            echo '<div class="success">✅ student_clearance database connection OK</div>';
        } catch (Exception $e) {
            echo '<div class="error">❌ student_clearance database error: ' . htmlspecialchars($e->getMessage()) . '</div>';
        }
        
        // Check clearances table
        try {
            $result = $pdo2->query("SHOW TABLES LIKE 'clearances'");
            if ($result && $result->rowCount() > 0) {
                echo '<div class="success">✅ clearances table exists</div>';
                
                // Count records
                $result = $pdo2->query("SELECT COUNT(*) as count FROM clearances");
                $count = $result->fetch(PDO::FETCH_ASSOC);
                echo '<div class="info">📊 Clearances in database: ' . $count['count'] . '</div>';
            } else {
                echo '<div class="error">❌ clearances table does not exist</div>';
            }
        } catch (Exception $e) {
            echo '<div class="error">❌ Error checking clearances table: ' . htmlspecialchars($e->getMessage()) . '</div>';
        }
        
    } catch (Exception $e) {
        echo '<div class="error">❌ Config error: ' . htmlspecialchars($e->getMessage()) . '</div>';
    }
    ?>
    
    <h2>Navigation Links</h2>
    <div class="info">
        <strong>Available Admin Pages:</strong><br>
        <a href="admin_dashboard.php">Admin Dashboard</a><br>
        <a href="clearance.php">Clearance Management</a><br>
        <a href="admin_register.php">Add Admin</a><br>
        <a href="admin_logout.php">Logout</a>
    </div>
    
    <h2>Quick Actions</h2>
    <div class="info">
        <?php if (empty($_SESSION['admin_id'])): ?>
            <a href="admin_login.php" style="background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;">Login as Admin</a>
        <?php else: ?>
            <a href="clearance.php" style="background: #28a745; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;">Go to Clearance Management</a>
            <a href="admin_dashboard.php" style="background: #17a2b8; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px; margin-left: 10px;">Go to Dashboard</a>
        <?php endif; ?>
    </div>
</body>
</html>