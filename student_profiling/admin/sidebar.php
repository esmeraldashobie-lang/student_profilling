<?php
    // Include database connections
    require_once dirname(__DIR__) . '/config.php';
?>

<style>
.sidebar-menu {
    list-style: none;
    padding: 0;
    margin: 0;
    width: 100%;
}

.sidebar-menu .menu-item {
    display: flex;
    align-items: center;
    justify-content: flex-start;
    padding: 16px 28px 16px 28px;
    color: #fff;
    text-decoration: none;
    border-bottom: 1.5px solid rgba(255, 255, 255, 0.09);
    transition: background 0.18s, color 0.18s, border-left 0.18s;
    position: relative;
    font-size: 1.12rem;
    font-weight: 500;
    letter-spacing: 0.01em;
    background: none;
}

.sidebar-menu .menu-item:hover, .sidebar-menu .menu-item.active {
    background: rgba(255,255,255,0.18);
    color: #fff;
    border-left: 5px solid #fff;
    padding-left: 23px;
    font-weight: 600;
    box-shadow: 0 2px 8px rgba(0,0,0,0.04);
}

.sidebar-menu .menu-item i {
    margin-right: 16px;
    width: 24px;
    text-align: center;
    font-size: 1.25em;
    opacity: 0.92;
}

.badge {
    position: absolute;
    top: 14px;
    right: 28px;
    background: #ff4757;
    color: white;
    font-size: 12px;
    font-weight: bold;
    padding: 4px 10px;
    border-radius: 14px;
    line-height: 1;
    min-width: 22px;
    text-align: center;
    box-shadow: 0 1px 6px rgba(0,0,0,0.10);
    border: 1.5px solid #fff;
    z-index: 2;
}

@media (max-width: 800px) {
    .sidebar-menu .menu-item {
        padding: 13px 12px 13px 16px;
        font-size: 1rem;
    }
    .badge {
        right: 12px;
        top: 11px;
        padding: 3px 8px;
    }
}

@media (max-width: 500px) {
    .sidebar-menu .menu-item {
        padding: 10px 6px 10px 10px;
        font-size: 0.97rem;
    }
    .badge {
        right: 6px;
        top: 8px;
        padding: 2px 7px;
    }
}
</style>

<nav class="sidebar-menu">
    <a href="admin_dashboard.php" class="menu-item <?= basename($_SERVER['PHP_SELF']) == 'admin_dashboard.php' ? 'active' : '' ?>">
        <i class="fas fa-tachometer-alt"></i> Dashboard
    </a>

    <a href="#" class="menu-item" data-ajax-href="students_management.php?fragment=1">
        <i class="fas fa-users"></i> Students Management dili dare functional 
    </a>

    <a href="#" class="menu-item" data-ajax-href="faculty_management.php?fragment=1">
        <i class="fas fa-user-tie"></i> Faculty Management dili dare functional 
    </a>

    <?php
        // Count unverified students for badge
        try {
            $cntStmt = $pdo1->query("SELECT COUNT(*) AS c FROM students WHERE COALESCE(email_verified,0)=0");
            $unverifiedCount = (int)($cntStmt->fetch()['c'] ?? 0);
        } catch (Throwable $e) {
            $unverifiedCount = 0;
        }
    ?>
    <a href="#unverified" class="menu-item" data-ajax-href="unverified_students.php?fragment=1">
        <i class="fas fa-user-clock"></i> Unverified Students
        <?php if ($unverifiedCount > 0): ?>
            <span class="badge"><?php echo $unverifiedCount; ?></span>
        <?php endif; ?>
    </a>

    <a href="#verification-codes" class="menu-item" data-ajax-href="verification_codes.php?fragment=1">
        <i class="fas fa-key"></i> Verification Codes
    </a>

    <a href="generate_missing_codes.php" class="menu-item">
        <i class="fas fa-tools"></i> Fix Missing Codes
    </a>

    

    <a href="admin_register.php" class="menu-item <?= basename($_SERVER['PHP_SELF']) == 'admin_register.php' ? 'active' : '' ?>">
        <i class="fas fa-user-plus"></i> Add Admin
    </a>

    <a href="admin_logout.php" class="menu-item">
        <i class="fas fa-sign-out-alt"></i> Logout
    </a>
</nav>

<!-- No extra JS needed: navigation is now handled by direct links for clarity and reliability -->