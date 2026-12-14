<?php
// Faculty dashboard
require_once '../config.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();

// AUTH GUARD: allow only faculty (fallback to legacy instructor_id)
if (empty($_SESSION['faculty_id']) && empty($_SESSION['instructor_id'])) {
    header('Location: logins.php');
    exit();
}
$facultyId = $_SESSION['faculty_id'] ?? $_SESSION['instructor_id'];

// Load faculty profile from faculty_register (adaptive id column)
$faculty = [];
try {
    $colStmt = $pdo1->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'faculty_register' AND COLUMN_NAME = 'faculty_id'");
    $colStmt->execute();
    $hasFacultyIdCol = (int)$colStmt->fetchColumn() > 0;
    $idColumn = $hasFacultyIdCol ? 'faculty_id' : 'instructor_id';
    $stmt = $pdo1->prepare("SELECT * FROM faculty_register WHERE $idColumn = ? LIMIT 1");
    $stmt->execute([$facultyId]);
    $faculty = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    // Fail-safe
    $faculty = [];
}

if (!$faculty) {
    header('Location: logins.php');
    exit();
}

// Derive department name: prefer legacy office, else from student_clearance.faculty via email->departments
$departmentName = $faculty['office'] ?? '';
if ($departmentName === '') {
    try {
        if (!empty($faculty['email'])) {
            $q = $pdo2->prepare("SELECT d.department_name FROM faculty f JOIN departments d ON d.department_id = f.department_id WHERE f.email = ? LIMIT 1");
            $q->execute([$faculty['email']]);
            $dep = $q->fetchColumn();
            if ($dep) { $departmentName = $dep; }
        }
    } catch (Throwable $e) { /* ignore */ }
}
if ($departmentName === '') { $departmentName = '—'; }

// Fetch clearance statistics for this faculty from student_clearance.clearances
$clearance_stats = [
    'total' => 0,
    'pending' => 0,
    'approved' => 0,
    'hold' => 0,
];
try {
    $stmt = $pdo2->prepare("SELECT status FROM clearances WHERE faculty_id = ?");
    $stmt->execute([$facultyId]);
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $clearance_stats['total']++;
        if ($row['status'] === 'Pending') $clearance_stats['pending']++;
        elseif ($row['status'] === 'Approved') $clearance_stats['approved']++;
        elseif ($row['status'] === 'Hold') $clearance_stats['hold']++;
    }
} catch (Throwable $e) {
    // ignore
}

$hasPhoto = !empty($faculty['profile_picture']);
$displayName = $faculty['full_name'] ?? ($faculty['username'] ?? 'Faculty');
$flash = null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Faculty Dashboard</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="dashboard.css">
<style>
.content-section { display: none; }
.content-section.active { display: block; }
.stat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 15px; margin-top: 20px; }
.stat-card { 
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); 
    color: white; 
    padding: 25px; 
    border-radius: 12px; 
    box-shadow: 0 4px 15px rgba(0,0,0,0.1);
    transition: transform 0.2s;
    display: flex;
    flex-direction: column;
    justify-content: flex-start;
}
.stat-card:hover { transform: translateY(-5px); box-shadow: 0 6px 20px rgba(0,0,0,0.15); }
.stat-card .icon { font-size: 2.5rem; margin-bottom: 10px; opacity: 0.9; }
.stat-card h3 { font-size: 1.5rem; margin: 0 0 10px 0; font-weight: 700; }
.stat-card p { margin: 0 0 6px 0; font-size: 1rem; opacity: 0.9; }
.stat-card.pending { background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%); }
.stat-card.approved { background: linear-gradient(135deg, #10b981 0%, #059669 100%); }
.stat-card.rejected { background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%); }
.stat-card.primary { background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%); }
.quick-actions { margin-top: 30px; }
.action-btn {
    display: inline-block;
    padding: 12px 20px;
    background: #2563eb;
    color: white;
    border-radius: 8px;
    text-decoration: none;
    font-weight: 600;
    margin-right: 10px;
    transition: all 0.2s;
}
.action-btn:hover { background: #1d4ed8; transform: translateY(-2px); }
.action-btn i { margin-right: 8px; }
</style>
</head>
<body>

    <!-- Sidebar -->    
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <img src="nemsu.png" alt="Logo" style="width:80px;height:80px;border-radius:50%;object-fit:cover">
        </div>

        <div class="profile-section">
            <div class="profile-image-container">
                <?php if ($hasPhoto): ?>
                    <img src="uploads/<?=htmlspecialchars($faculty['profile_picture'], ENT_QUOTES)?>?t=<?=time()?>" alt="Faculty Photo" class="profile-image">
                <?php else: ?>
                    <div class="profile-image-placeholder"><?=strtoupper(substr(($faculty['full_name'] ?? 'U'),0,1))?></div>
                <?php endif; ?>
            </div>
            <h4><?=htmlspecialchars($displayName, ENT_QUOTES)?></h4>
            <p><?=htmlspecialchars($departmentName, ENT_QUOTES)?></p>
        </div>

        <?php include 'sidebar.php';?>
    </aside>
    
<div class="dashboard-container">

    <!-- Main -->
    <main class="main-content" id="main-content">
        <header class="dashboard-header">
            <h1>Faculty Dashboard</h1>
            <div class="user-info">
                <span>Welcome, <?=htmlspecialchars($displayName, ENT_QUOTES)?></span>
                <a href="logout.php" class="btn-logout">Logout <i class="fas fa-sign-out-alt"></i></a>
            </div>
        </header>

        <?php if ($flash): ?>
          <div class="flash <?=htmlspecialchars($flash['type'] ?? '')?>"><?=htmlspecialchars($flash['text'] ?? '')?></div>
        <?php endif; ?>

        <section id="dashboard" class="content-section active">
            <h2><i class="fas fa-sitemap"></i> Overview — <?= htmlspecialchars($departmentName, ENT_QUOTES) ?></h2>

            <!-- Clearance Overview -->
            <?php if ($clearance_stats['total'] > 0): ?>
            <div class="stat-grid" style="margin-top: 30px;">
                <div class="stat-card">
                    <div class="icon" style="color: #3b82f6;"><i class="fas fa-file-alt"></i></div>
                    <h3><?= $clearance_stats['total'] ?></h3>
                    <p>Total Requests</p>
                </div>
                <div class="stat-card pending">
                    <div class="icon" style="color: #f59e0b;"><i class="fas fa-clock"></i></div>
                    <h3><?= $clearance_stats['pending'] ?></h3>
                    <p>Pending Review</p>
                </div>
                <div class="stat-card approved">
                    <div class="icon" style="color: #10b981;"><i class="fas fa-check-circle"></i></div>
                    <h3><?= $clearance_stats['approved'] ?></h3>
                    <p>Approved</p>
                </div>
                <div class="stat-card rejected">
                    <div class="icon" style="color: #ef4444;"><i class="fas fa-hand-paper"></i></div>
                    <h3><?= $clearance_stats['hold'] ?></h3>
                    <p>On Hold</p>
                </div>
            </div>
            <?php endif; ?>

            <!-- Quick Actions -->
            <div class="quick-actions">
                <h3><i class="fas fa-bolt"></i> Quick Actions</h3>
                <a href="faculty_clearance.php" class="action-btn">
                    <i class="fas fa-clipboard-list"></i> Manage Clearances (Open Page)
                </a>
                <a href="#" class="action-btn nav-link" data-target="profile" style="background: #64748b;">
                    <i class="fas fa-user-edit"></i> Edit Profile
                </a>
            </div>

            <!-- Faculty Info Cards -->
            <h3 style="margin-top: 40px;"><i class="fas fa-info-circle"></i> Your Information</h3>
            <div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:15px;">
                <div class="stat-card" style="flex: 1; min-width: 200px; background: white; color: #333; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                    <div class="icon" style="color: #3b82f6;"><i class="fas fa-user-tie"></i></div>
                    <h3 style="font-size: 1.3rem; color: #1e293b;"><?=htmlspecialchars($displayName, ENT_QUOTES)?></h3>
                    <p style="color: #64748b;">ID: <?=htmlspecialchars($facultyId, ENT_QUOTES)?></p>
                    <p style="color: #64748b;">Department: <?=htmlspecialchars($departmentName, ENT_QUOTES)?></p>
                </div>

                <div class="stat-card" style="flex: 1; min-width: 200px; background: white; color: #333; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                    <div class="icon" style="color: #f59e0b;"><i class="fas fa-envelope"></i></div>
                    <h3 style="font-size: 1.1rem; color: #1e293b;"><?=htmlspecialchars($faculty['email'] ?? '—', ENT_QUOTES)?></h3>
                    <p style="color: #64748b;">Email</p>
                </div>

                <div class="stat-card" style="flex: 1; min-width: 200px; background: white; color: #333; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                    <div class="icon" style="color: #10b981;"><i class="fas fa-phone"></i></div>
                    <h3 style="font-size: 1.1rem; color: #1e293b;"><?=htmlspecialchars($faculty['phone'] ?? '—', ENT_QUOTES)?></h3>
                    <p style="color: #64748b;">Phone</p>
                </div>
            </div>
        </section>

        <section id="profile" class="content-section">
            <h2>Your Profile</h2>
            <div class="profile-info" style="display:flex;gap:20px">
                <div>
                    <?php if ($hasPhoto): ?>
                        <img src="uploads/<?=htmlspecialchars($faculty['profile_picture'], ENT_QUOTES)?>?t=<?=time()?>" alt="Photo" style="width:200px;height:200px;border-radius:50%;object-fit:cover">
                    <?php else: ?>
                        <div style="width:200px;height:200px;border-radius:50%;background:#eee;display:flex;align-items:center;justify-content:center;font-size:60px;color:#999">
                            <?=strtoupper(substr($faculty['full_name'] ?? 'U',0,1))?>
                        </div>
                    <?php endif; ?>
                </div>
                <div>
                    <p><strong>Faculty ID:</strong> <?=htmlspecialchars($facultyId, ENT_QUOTES)?></p>
                    <p><strong>Username:</strong> <?=htmlspecialchars($faculty['username'] ?? '—', ENT_QUOTES)?></p>
                    <p><strong>Name:</strong> <?=htmlspecialchars($faculty['full_name'] ?? '—', ENT_QUOTES)?></p>
                    <p><strong>Email:</strong> <?=htmlspecialchars($faculty['email'] ?? '—', ENT_QUOTES)?></p>
                    <p><strong>Phone:</strong> <?=htmlspecialchars($faculty['phone'] ?? '—', ENT_QUOTES)?></p>
                    <p><strong>Department:</strong> <?=htmlspecialchars($departmentName, ENT_QUOTES)?></p>
                    <p><strong>Joined:</strong> <?=htmlspecialchars($faculty['created_at'] ?? '—', ENT_QUOTES)?></p>
                    <a href="profile.php" class="action-btn" style="margin-top: 15px; display: inline-block;">
                        <i class="fas fa-edit"></i> Edit Profile
                    </a>
                </div>
            </div>
        </section>

        <!-- Direct navigation to faculty_clearance.php; embedded AJAX section removed -->

    </main>
</div>

<script>
(function(){
  // Minimal section toggling for local sections only (no AJAX)
  const navItems = document.querySelectorAll('.sidebar-nav a, .quick-actions a[href^="#"]');
  const sections = document.querySelectorAll('.content-section');
  function showSection(sectionId) {
    sections.forEach(section => section.classList.toggle('active', section.id === sectionId));
    if (sectionId) history.replaceState(null, '', '#' + sectionId);
  }
  navItems.forEach(link => {
    link.addEventListener('click', e => {
      const href = link.getAttribute('href');
      if (href && href.startsWith('#')) {
        e.preventDefault();
        showSection(href.substring(1));
      }
    });
  });

  // Initial page load
  const initial = (location.hash && location.hash.slice(1)) || 'dashboard';
  showSection(initial);
  
  // Auto-load clearance if navigating directly to it
  if (initial === 'clearance') {
    loadClearanceFragment('faculty_clearance.php?fragment=1');
  }
})();
</script>
</body>
</html>