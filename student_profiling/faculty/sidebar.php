<?php
// sidebar.php
require_once '../config.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

// Get pending clearance count for badge by department
$pending_count = 0;
$facultyId = $_SESSION['faculty_id'] ?? ($_SESSION['instructor_id'] ?? null);
if ($facultyId) {
    try {
        // Load faculty profile from faculty_register to get email and office
        $colStmt = $pdo1->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'faculty_register' AND COLUMN_NAME = 'faculty_id'");
        $colStmt->execute();
        $hasFacultyIdCol = (int)$colStmt->fetchColumn() > 0;
        $idColumn = $hasFacultyIdCol ? 'faculty_id' : 'instructor_id';
        $stmt = $pdo1->prepare("SELECT email, office FROM faculty_register WHERE $idColumn = ? LIMIT 1");
        $stmt->execute([$facultyId]);
        $fac = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        // Determine department_id
        $department_id = null;
        if (!empty($fac['email'])) {
            $q = $pdo2->prepare("SELECT department_id FROM faculty WHERE email = ? LIMIT 1");
            $q->execute([$fac['email']]);
            $department_id = $q->fetchColumn() ?: null;
        }
        if (!$department_id && !empty($fac['office'])) {
            $q = $pdo2->prepare("SELECT department_id FROM departments WHERE department_name = ? LIMIT 1");
            $q->execute([$fac['office']]);
            $department_id = $q->fetchColumn() ?: null;
        }

        if ($department_id) {
            // Count pending clearances for this department (stored in faculty_id column)
            $stmt = $pdo2->prepare("SELECT COUNT(*) as count FROM clearances WHERE faculty_id = ? AND status = 'Pending'");
            $stmt->execute([$department_id]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $pending_count = (int)($result['count'] ?? 0);
        }
    } catch (Throwable $e) {
        $pending_count = 0;
    }
}
?>
<nav class="sidebar-nav">
    <ul>
        <li class="nav-item">
            <a href="#dashboard" class="nav-link active" data-target="dashboard">
                <i class="fas fa-home"></i><span>Dashboard</span>
            </a>
        </li>

        <!-- corrected: link should go to profile.php, not sidebar.php -->
        <li class="nav-item">
            <a href="#profile" class="nav-link" data-target="profile">
                <i class="fas fa-user"></i><span>Profile</span>
            </a>
        </li>

        <li class="nav-item">
            <a href="faculty_clearance.php" class="nav-link">
                <i class="fas fa-clipboard-check"></i>
                <span>Students Clearance</span>
                <?php if ($pending_count > 0): ?>
                    <span class="notification-badge"><?= $pending_count ?></span>
                <?php endif; ?>
            </a>
        </li>

        <!-- make this match what your app uses (dashboard.php uses logouts.php) -->
        <li class="nav-item">
            <a href="logout.php" class="nav-link"><i class="fas fa-sign-out-alt"></i><span>Logout</span></a>
        </li>
    </ul>
</nav>