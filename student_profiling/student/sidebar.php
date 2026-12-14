<?php
require_once dirname(__DIR__) . '/config.php';
?>
<nav class="sidebar-nav">
    <ul>
        <li class="nav-item">
            <a href="#dashboard" class="nav-link active" data-target="dashboard">
                <i class="fas fa-home"></i>
                <span>Dashboard</span>
            </a>
        </li>
        
        <li class="nav-item">
            <a href="#profile" class="nav-link" data-target="profile">
                <i class="fas fa-user"></i>
                <span>Profile</span>
            </a>
        </li>
        
        <li class="nav-item">
            <a href="<?php echo $site_url; ?>/student/clearance.php" class="nav-link" data-target="clearance" data-ajax-href="<?php echo $site_url; ?>/student/clearance.php?fragment=1">
                <i class="fas fa-clipboard-check"></i>
                <span>Student Clearance</span>
            </a>
        </li>
        
        <li class="nav-item">
            <a href="<?php echo $site_url; ?>/logouts.php" class="nav-link">
                <i class="fas fa-sign-out-alt"></i>
                <span>Logout</span>
            </a>
        </li>
    </ul>
</nav>