<?php
/**
 * faculty_clearance.php
 * Faculty-side clearance management scoped by department
 * Can be loaded as fragment or standalone page
 */

require_once dirname(__DIR__) . '/config.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();

// AUTH: Only faculty (backward compatible with old instructor session key)
if (empty($_SESSION['faculty_id']) && empty($_SESSION['instructor_id'])) {
    header('Location: ../logins.php');
    exit();
}

// Prefer new faculty_id, fallback to instructor_id if still set from older login flow
$faculty_id = $_SESSION['faculty_id'] ?? $_SESSION['instructor_id'];

// Resolve department_id for the logged-in faculty
$department_id = null;
try {
    // Load faculty profile from faculty_register to get email and office
    $colStmt = $pdo1->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'faculty_register' AND COLUMN_NAME = 'faculty_id'");
    $colStmt->execute();
    $hasFacultyIdCol = (int)$colStmt->fetchColumn() > 0;
    $idColumn = $hasFacultyIdCol ? 'faculty_id' : 'instructor_id';
    $stmt = $pdo1->prepare("SELECT email, office FROM faculty_register WHERE $idColumn = ? LIMIT 1");
    $stmt->execute([$faculty_id]);
    $fac = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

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
} catch (Throwable $e) {
    $department_id = null;
}

if (!$department_id) {
    // If we cannot resolve department, deny access gracefully
    http_response_code(403);
    echo '<p style="padding:16px;background:#fee2e2;color:#991b1b;border-radius:8px;">Unable to determine your department. Please contact the administrator.</p>';
    exit();
}

// Detect fragment mode
$isFragment = (isset($_GET['fragment']) && $_GET['fragment'] == '1') || 
              (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

// Use current faculty id as approver identifier, but scope listings by department_id
$admin_id = $faculty_id;

// Determine which column to use for department scoping in clearances
$useDeptColumn = false;
try {
    $chk = $pdo2->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'clearances' AND COLUMN_NAME = 'department_id'");
    $chk->execute();
    $useDeptColumn = ((int)$chk->fetchColumn() > 0);
} catch (Throwable $e) { $useDeptColumn = false; }


// Handle approve/reject/delete actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $clearance_id = (int)$_POST['clearance_id'];
        $action = $_POST['action'];
        $compliance_notes = trim($_POST['compliance_notes'] ?? '');
        
        if ($action === 'approve') {
            $stmt = $pdo2->prepare("\n                UPDATE clearances \n                SET status = 'Approved',
                    approved_by = ?,
                    approved_at = NOW(),
                    remarks = CONCAT(IFNULL(remarks, ''), '\n\nFaculty Notes: ', ?),
                    updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$faculty_id, $compliance_notes, $clearance_id]);
        } elseif ($action === 'reject') {
            $stmt = $pdo2->prepare("\n                UPDATE clearances \n                SET status = 'Rejected',
                    approved_by = ?,
                    approved_at = NOW(),
                    remarks = CONCAT(IFNULL(remarks, ''), '\n\nRejection Reason: ', ?),
                    updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->execute([$faculty_id, $compliance_notes, $clearance_id]);
        } elseif ($action === 'delete') {
            // Delete by ID regardless of department
            $stmt = $pdo2->prepare("DELETE FROM clearances WHERE id = ?");
            $stmt->execute([$clearance_id]);
        } elseif ($action === 'create') {
            // Create a new clearance for a given student_id
            $new_student_id = trim($_POST['new_student_id'] ?? '');
            $new_item_type = trim($_POST['new_item_type'] ?? '');
            $new_remarks = trim($_POST['new_remarks'] ?? '');
            if ($new_student_id !== '' && $new_item_type !== '') {
                if ($useDeptColumn) {
                    // If department_id column exists, prefer it; fallback to 0 when not resolved
                    $deptForInsert = $department_id ?: 0;
                    $ins = $pdo2->prepare("INSERT INTO clearances (student_id, item_type, status, remarks, department_id, created_at, updated_at) VALUES (?, ?, 'Pending', ?, ?, NOW(), NOW())");
                    $ins->execute([$new_student_id, $new_item_type, $new_remarks, $deptForInsert]);
                } else {
                    // Otherwise use faculty_id to store department (or 0 if unknown)
                    $facForInsert = $department_id ?: 0;
                    $ins = $pdo2->prepare("INSERT INTO clearances (student_id, item_type, status, remarks, faculty_id, created_at, updated_at) VALUES (?, ?, 'Pending', ?, ?, NOW(), NOW())");
                    $ins->execute([$new_student_id, $new_item_type, $new_remarks, $facForInsert]);
                }
            }
        }
        
        // Redirect back
        header("Location: " . $_SERVER['PHP_SELF'] . ($isFragment ? '?fragment=1' : ''));
        exit();
    }
// Get view mode (default: sections overview)
$view = $_GET['view'] ?? 'overview';
$section_filter = $_GET['section'] ?? '';
$student_id = $_GET['student_id'] ?? '';

// Show ALL requests regardless of department by default
$viewAll = true;
$stmt = $pdo2->prepare("SELECT * FROM clearances ORDER BY created_at DESC");
$stmt->execute();
$clearances = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get unique student_ids (re-index to avoid HY093)
$student_ids = array_values(array_unique(array_column($clearances, 'student_id')));

// Fetch students from $pdo1 - Try multiple matching strategies
$students = [];
if (!empty($student_ids)) {
    // First, try direct match
    $placeholders = str_repeat('?,', count($student_ids) - 1) . '?';
    $stmt = $pdo1->prepare("SELECT student_id, full_name, yearlevel, section, email, course_id FROM students WHERE student_id IN ($placeholders)");
    $stmt->execute(array_values($student_ids));
    $student_rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($student_rows as $row) {
        $students[$row['student_id']] = $row;
        // Also store with leading zeros stripped for matching
        $students[ltrim($row['student_id'], '0')] = $row;
    }
    
    // If no matches found, try fetching all students and match by numeric value
    if (empty($students)) {
        $stmt = $pdo1->prepare("SELECT student_id, full_name, yearlevel, section, email, course_id FROM students");
        $stmt->execute();
        $all_student_rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($all_student_rows as $row) {
            $students[$row['student_id']] = $row;
            // Store both with and without leading zeros
            $students[ltrim($row['student_id'], '0')] = $row;
            $students[str_pad(ltrim($row['student_id'], '0'), 5, '0', STR_PAD_LEFT)] = $row;
        }
    }
}

// Get unique course_ids (re-index to avoid HY093)
$course_ids = array_values(array_filter(array_unique(array_column($students, 'course_id')))); // remove nulls

// Fetch courses from $pdo1
$courses = [];
if (!empty($course_ids)) {
    $placeholders = str_repeat('?,', count($course_ids) - 1) . '?';
    $stmt = $pdo1->prepare("SELECT id, code FROM courses WHERE id IN ($placeholders)");
    $stmt->execute(array_values($course_ids));
    $course_rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($course_rows as $row) {
        $courses[$row['id']] = $row['code'];
    }
}

// Build $all_clearances with joined data
$all_clearances = [];
foreach ($clearances as $c) {
    // Try multiple matching strategies for student_id
    $student_id_raw = $c['student_id'];
    $student_id_stripped = ltrim($student_id_raw, '0');
    $student_id_padded = str_pad($student_id_stripped, 5, '0', STR_PAD_LEFT);
    
    // Try all possible formats to find the student
    $student = $students[$student_id_raw] ?? 
               $students[$student_id_stripped] ?? 
               $students[$student_id_padded] ?? 
               null;
    
    // Show clearance even if student not found, with placeholder data
    $all_clearances[] = array_merge($c, [
        'full_name' => $student ? $student['full_name'] : 'Unknown Student (ID: ' . $c['student_id'] . ')',
        'yearlevel' => $student ? $student['yearlevel'] : '—',
        'section' => $student ? $student['section'] : 'No Section',
        'student_email' => $student ? $student['email'] : '—',
        'course_code' => $student ? ($courses[$student['course_id']] ?? '') : '—'
    ]);
}

// Group clearances by section
$sections = [];
$stats = [
    'total_requests' => 0,
    'pending' => 0,
    'approved' => 0,
    'rejected' => 0
];

foreach ($all_clearances as $clearance) {
    $section_name = $clearance['section'] ?? 'No Section';
    
    if (!isset($sections[$section_name])) {
        $sections[$section_name] = [
            'students' => [],
            'total' => 0,
            'pending' => 0,
            'approved' => 0,
            'rejected' => 0
        ];
    }
    
    $student_key = $clearance['student_id'];
    if (!isset($sections[$section_name]['students'][$student_key])) {
        $sections[$section_name]['students'][$student_key] = [
            'student_id' => $clearance['student_id'],
            'full_name' => $clearance['full_name'],
            'yearlevel' => $clearance['yearlevel'],
            'course_code' => $clearance['course_code'],
            'clearances' => []
        ];
    }
    
    $sections[$section_name]['students'][$student_key]['clearances'][] = $clearance;
    $sections[$section_name]['total']++;
    
    // Update stats
    $stats['total_requests']++;
    if ($clearance['status'] === 'Pending') {
        $sections[$section_name]['pending']++;
        $stats['pending']++;
    } elseif ($clearance['status'] === 'Approved') {
        $sections[$section_name]['approved']++;
        $stats['approved']++;
    } elseif ($clearance['status'] === 'Rejected') {
        $sections[$section_name]['rejected']++;
        $stats['rejected']++;
    }
}

?>
<!-- Always load CSS for styling -->
<link rel="stylesheet" href="instructor_clearance.css">

<?php if (!$isFragment): ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Clearance Management</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="instructor_clearance.css">
<style>
/* Layout */
.container { max-width: 1100px; margin: 20px auto; padding: 0 16px; }
.header { display:flex; align-items:center; justify-content:space-between; margin-bottom: 15px; }
.text-muted { color: #64748b; }

/* Cards & badges */
.stats-grid { display:grid; grid-template-columns: repeat(auto-fit,minmax(180px,1fr)); gap:12px; margin: 16px 0; }
.stat-card { background:#fff; border-radius: 10px; padding: 16px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); }
.status-badge { padding: 6px 12px; border-radius: 20px; font-size: .85rem; font-weight: 600; }
.status-pending { background:#fef3c7; color:#92400e; }
.status-approved { background:#d1fae5; color:#065f46; }
.status-rejected { background:#fee2e2; color:#991b1b; }

/* Table */
table { width:100%; border-collapse: collapse; background:#fff; box-shadow: 0 2px 8px rgba(0,0,0,0.08); }
thead th { background:#f8fafc; text-align:left; padding:10px; border-bottom:1px solid #e2e8f0; }
tbody td { padding:10px; border-bottom:1px solid #f1f5f9; vertical-align: top; }

/* Buttons */
.btn { display:inline-flex; align-items:center; gap:6px; padding:8px 12px; border-radius:8px; border:none; cursor:pointer; font-weight:600; }
.btn-primary { background:#2563eb; color:#fff; }
.btn-success { background:#10b981; color:#fff; }
.btn-danger { background:#ef4444; color:#fff; }
.btn-secondary { background:#64748b; color:#fff; }
.btn-sm { padding:6px 10px; font-size:.9rem; }

/* Inputs */
.form-control { width:100%; padding:10px; border:1px solid #cbd5e0; border-radius:8px; font-size:14px; }
.toolbar { display:flex; gap:10px; align-items:center; justify-content: space-between; margin: 18px 0; }
.toolbar .right { display:flex; gap:10px; align-items:center; }

/* Empty */
.empty-state { background:#fff; padding: 24px; border-radius:10px; text-align:center; color:#64748b; box-shadow: 0 2px 8px rgba(0,0,0,.08); }

/* Modal minimal fix */
.modal { display:none; position:fixed; inset:0; background:rgba(0,0,0,.4); align-items:center; justify-content:center; }
.modal.active { display:flex; }
.modal .modal-content { background:#fff; border-radius:10px; padding:16px; width: 95%; max-width: 520px; }
.modal .modal-header { display:flex; justify-content:space-between; align-items:center; }
.modal .close { cursor:pointer; }
</style>
</head>
<body>
<?php endif; ?>

<div class="container">
   

<?php if ($view === 'overview'): ?>
    <!-- OVERVIEW: Show all sections -->
    <div class="header">
        <h1><i class="fas fa-clipboard-list"></i> Clearance Management</h1>
        <div style="display:flex;gap:8px;align-items:center;">
            <a href="dashboard.php" class="btn btn-secondary"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
            <?php if ($viewAll): ?>
                <a href="faculty_clearance.php" class="btn btn-primary"><i class="fas fa-filter"></i> Department Only</a>
            <?php else: ?>
                <a href="faculty_clearance.php?all=1" class="btn btn-primary"><i class="fas fa-layer-group"></i> Show All Departments</a>
            <?php endif; ?>
        </div>
    </div>

<!-- DEBUG INFO -->
<div style="background: #fff3cd; padding: 15px; border-radius: 8px; margin-bottom: 20px; font-family: monospace; font-size: 0.9rem;">
    <strong style="font-size: 1.1rem;">🔍 Debug Info:</strong><br><br>

    <strong>Faculty ID:</strong> <?= htmlspecialchars($faculty_id) ?><br>
    <strong>Department ID:</strong> <?= htmlspecialchars($department_id) ?><br>
    <strong>Total Clearances Found:</strong> <?= htmlspecialchars(count($clearances)) ?><br>
    <strong>Total Students Matched:</strong> <?= htmlspecialchars(count($students)) ?><br>
    <strong>Sections:</strong> <?= htmlspecialchars(count($sections)) ?><br><br>

    <details style="margin-top: 10px;">
        <summary style="cursor: pointer; font-weight: bold; color: #d97706;">Show Student IDs in Clearances</summary>
        <div style="background: white; padding: 10px; margin-top: 10px; border-radius: 5px;">
            <?php if (!empty($student_ids)): ?>
                <strong>Student IDs from clearances table:</strong><br>
                <?php foreach ($student_ids as $sid): ?>
                    - <?= htmlspecialchars($sid) ?><br>
                <?php endforeach; ?>
            <?php else: ?>
                <em>No student IDs found</em>
            <?php endif; ?>
        </div>
    </details>

    <details style="margin-top: 10px;">
        <summary style="cursor: pointer; font-weight: bold; color: #d97706;">Show Matched Students</summary>
        <div style="background: white; padding: 10px; margin-top: 10px; border-radius: 5px;">
            <?php if (!empty($students)): ?>
                <?php foreach ($students as $sid => $student): ?>
                    <strong><?= htmlspecialchars($student['full_name']) ?></strong> (ID: <?= htmlspecialchars($sid) ?>)<br>
                <?php endforeach; ?>
            <?php else: ?>
                <em style="color: #dc2626;">No students matched! Check if student_id in clearances matches student_id in students table.</em>
            <?php endif; ?>
        </div>
    </details>
</div>

    
    <!-- Stats Cards -->
    <div class="stats-grid">
        <div class="stat-card">
            <h3><?= $stats['total_requests'] ?></h3>
            <p><i class="fas fa-file-alt"></i> Total Requests</p>
        </div>
        <div class="stat-card pending">
            <h3><?= $stats['pending'] ?></h3>
            <p><i class="fas fa-clock"></i> Pending Review</p>
        </div>
        <div class="stat-card approved">
            <h3><?= $stats['approved'] ?></h3>
            <p><i class="fas fa-check-circle"></i> Approved</p>
        </div>
        <div class="stat-card rejected">
            <h3><?= $stats['rejected'] ?></h3>
            <p><i class="fas fa-times-circle"></i> Rejected</p>
        </div>
    </div>
    
    
    <?php if (empty($sections)): ?>
        <div class="empty-state">
            <i class="fas fa-inbox"></i>
            <p>No clearance requests yet.</p>
        </div>
    <?php else: ?>
        
        <!-- All Clearance Requests Table -->
        <div class="toolbar">
            <h2 style="margin:0"><i class="fas fa-list"></i> All Clearance Requests</h2>
            <div class="right">
                <input type="text" id="searchInput" class="form-control" placeholder="Search by ID, name, course, status..." style="max-width:280px">
                <button type="button" class="btn btn-primary btn-sm btn-search"><i class="fas fa-search"></i> Search</button>
            </div>
        </div>
        
        <table id="clearanceTable">
            <thead>
                <tr>
                    <th>Student ID</th>
                    <th>Student Name</th>
                    <th>Year Level</th>
                    <th>Section</th>
                    <th>Course</th>
                    <th>Item Type</th>
                    <th>Status</th>
                    <th>Requested Date</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($all_clearances as $clearance): ?>
                    <tr>
                        <td><?= htmlspecialchars($clearance['student_id']) ?></td>
                        <td><strong><?= htmlspecialchars($clearance['full_name']) ?></strong></td>
                        <td><?= htmlspecialchars($clearance['yearlevel']) ?></td>
                        <td><?= htmlspecialchars($clearance['section']) ?></td>
                        <td><?= htmlspecialchars($clearance['course_code']) ?></td>
                        <td><?= htmlspecialchars($clearance['item_type']) ?></td>
                        <td>
                            <span class="status-badge status-<?= strtolower($clearance['status']) ?>">
                                <?= htmlspecialchars($clearance['status']) ?>
                            </span>
                        </td>
                        <td><?= date('M d, Y', strtotime($clearance['created_at'])) ?></td>
                        <td>
                            <?php if ($clearance['status'] === 'Pending'): ?>
                                <div style="display: inline-flex; gap: 5px;">
                                    <button type="button" class="btn btn-success btn-sm btn-approve" data-clearance-id="<?= $clearance['id'] ?>" data-student-name="<?= htmlspecialchars($clearance['full_name']) ?>" title="Approve">
                                        <i class="fas fa-check"></i>
                                    </button>
                                    <button type="button" class="btn btn-danger btn-sm btn-reject" data-clearance-id="<?= $clearance['id'] ?>" data-student-name="<?= htmlspecialchars($clearance['full_name']) ?>" title="Decline">
                                        <i class="fas fa-times"></i>
                                    </button>
                                    <button type="button" class="btn btn-secondary btn-sm btn-delete" data-clearance-id="<?= $clearance['id'] ?>" data-student-name="<?= htmlspecialchars($clearance['full_name']) ?>" title="Delete">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            <?php elseif ($clearance['status'] === 'Approved'): ?>
                                <div style="display: inline-flex; align-items: center; gap: 8px;">
                                    <span style="background: #10b981; color: white; padding: 6px 10px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center;">
                                        <i class="fas fa-check"></i>
                                    </span>
                                    <small class="text-muted">
                                        <?= $clearance['approved_at'] ? date('M d, Y', strtotime($clearance['approved_at'])) : '—' ?>
                                    </small>
                                    <button type="button" class="btn btn-secondary btn-sm btn-delete" data-clearance-id="<?= $clearance['id'] ?>" data-student-name="<?= htmlspecialchars($clearance['full_name']) ?>" title="Delete">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            <?php else: ?>
                                <div style="display: inline-flex; align-items: center; gap: 8px;">
                                    <small class="text-muted">
                                        <?= $clearance['approved_at'] ? date('M d, Y', strtotime($clearance['approved_at'])) : '—' ?>
                                    </small>
                                    <button type="button" class="btn btn-secondary btn-sm btn-delete" data-clearance-id="<?= $clearance['id'] ?>" data-student-name="<?= htmlspecialchars($clearance['full_name']) ?>" title="Delete">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <!-- CRUD: Create new clearance (department-scoped) -->
    <div class="toolbar" style="margin-top:24px">
        <h2 style="margin:0"><i class="fas fa-plus-circle"></i> Create Clearance (Dept)</h2>
    </div>
    <form method="POST" style="background:#fff;padding:16px;border-radius:10px;box-shadow:0 2px 8px rgba(0,0,0,.08);display:grid;grid-template-columns:1fr 1fr;gap:12px;align-items:end">
        <input type="hidden" name="action" value="create">
        <div>
            <label class="text-muted" for="new_student_id">Student ID</label>
            <input type="text" id="new_student_id" name="new_student_id" class="form-control" required>
        </div>
        <div>
            <label class="text-muted" for="new_item_type">Department</label>
            <input type="text" id="new_item_type" name="new_item_type" class="form-control" value="<?= htmlspecialchars($departments[$department_id] ?? '') ?>" placeholder="e.g., Library" required>
        </div>
        <div style="grid-column:1 / -1">
            <label class="text-muted" for="new_remarks">Remarks (optional)</label>
            <textarea id="new_remarks" name="new_remarks" class="form-control" rows="3" placeholder="Enter notes or letter..."></textarea>
        </div>
        <div style="grid-column:1 / -1;text-align:right">
            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Create</button>
        </div>
    </form>

<?php elseif ($view === 'section' && $section_filter): ?>
    <!-- SECTION VIEW: Show all students in this section -->
    <a href="?view=overview<?= $isFragment ? '&fragment=1' : '' ?>" class="back-link">
        <i class="fas fa-arrow-left"></i> Back to Sections
    </a>
    
    <div class="header">
        <h1><i class="fas fa-chalkboard"></i> <?= htmlspecialchars($section_filter) ?></h1>
    </div>
    
    <?php
    $section_data = $sections[$section_filter] ?? null;
    if ($section_data):
    ?>
        <table>
            <thead>
                <tr>
                    <th>Student</th>
                    <th>Year Level</th>
                    <th>Requests</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($section_data['students'] as $student): ?>
                    <?php
                    $pending_count = 0;
                    $approved_count = 0;
                    foreach ($student['clearances'] as $c) {
                        if ($c['status'] === 'Pending') $pending_count++;
                        if ($c['status'] === 'Approved') $approved_count++;
                    }
                    $total_count = count($student['clearances']);
                    ?>
                    <tr>
                        <td>
                            <strong><?= htmlspecialchars($student['full_name']) ?></strong><br>
                            <small style="color: #64748b;"><?= htmlspecialchars($student['student_id']) ?></small>
                        </td>
                        <td><?= htmlspecialchars($student['yearlevel'] ?? '—') ?></td>
                        <td><?= $total_count ?> request(s)</td>
                        <td>
                            <?php if ($pending_count > 0): ?>
                                <span class="status-badge status-pending"><?= $pending_count ?> Pending</span>
                            <?php elseif ($approved_count === $total_count): ?>
                                <span class="status-badge status-approved">All Approved</span>
                            <?php else: ?>
                                <span class="status-badge status-approved"><?= $approved_count ?>/<?= $total_count ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a href="?view=student&student_id=<?= urlencode($student['student_id']) ?>&section=<?= urlencode($section_filter) ?><?= $isFragment ? '&fragment=1' : '' ?>" class="btn btn-primary btn-sm">
                                <i class="fas fa-eye"></i> View Details
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else: ?>
        <p>Section not found.</p>
    <?php endif; ?>

<?php elseif ($view === 'student' && $student_id): ?>
    <!-- STUDENT VIEW: Show individual student's clearances -->
    <a href="?view=section&section=<?= urlencode($section_filter) ?><?= $isFragment ? '&fragment=1' : '' ?>" class="back-link">
        <i class="fas fa-arrow-left"></i> Back to Section
    </a>
    
    <?php
    // Find student data
    $student_clearances = array_filter($all_clearances, function($c) use ($student_id) {
        return $c['student_id'] === $student_id;
    });
    
    if (!empty($student_clearances)):
        $first = reset($student_clearances);
    ?>
        <div class="header">
            <div>
                <h1><i class="fas fa-user"></i> <?= htmlspecialchars($first['full_name']) ?></h1>
                <p class="text-muted">
                    ID: <?= htmlspecialchars($first['student_id']) ?> | 
                    Year: <?= htmlspecialchars($first['yearlevel'] ?? '—') ?> |
                    Section: <?= htmlspecialchars($first['section'] ?? '—') ?>
                </p>
            </div>
        </div>
        
        <h2>Clearance Requests</h2>
        
        <?php foreach ($student_clearances as $clearance): ?>
            <div class="clearance-detail">
                <div class="clearance-header">
                    <div>
                        <h3>
                            <i class="fas fa-file-alt"></i> <?= htmlspecialchars($clearance['item_type']) ?>
                        </h3>
                        <small class="text-muted">
                            Requested: <?= date('M d, Y g:i A', strtotime($clearance['created_at'])) ?>
                        </small>
                    </div>
                    <span class="status-badge status-<?= strtolower($clearance['status']) ?>">
                        <?= htmlspecialchars($clearance['status']) ?>
                    </span>
                </div>
                
                <?php if ($clearance['remarks']): ?>
                    <div class="student-letter">
                        <strong>Student's Letter:</strong>
                        <p><?= nl2br(htmlspecialchars($clearance['remarks'])) ?></p>
                    </div>
                <?php endif; ?>
                
                <?php if ($clearance['status'] === 'Pending'): ?>
                    <form method="POST" class="clearance-form">
                        <input type="hidden" name="clearance_id" value="<?= $clearance['id'] ?>">
                        
                        <label class="form-label">
                            Add Notes (Optional):
                        </label>
                        <textarea name="compliance_notes" rows="3" class="form-textarea"></textarea>
                        
                        <div class="form-actions">
                            <button type="submit" name="action" value="approve" class="btn btn-success">
                                <i class="fas fa-check"></i> Approve
                            </button>
                            <button type="submit" name="action" value="reject" class="btn btn-danger">
                                <i class="fas fa-times"></i> Reject
                            </button>
                        </div>
                    </form>
                <?php else: ?>
                    <div class="clearance-footer">
                        <small class="text-muted">
                            <?= htmlspecialchars($clearance['status']) ?> on 
                            <?= $clearance['approved_at'] ? date('M d, Y g:i A', strtotime($clearance['approved_at'])) : '—' ?>
                        </small>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
<?php else: ?>
        <p>Student not found.</p>
    <?php endif; ?>

<?php else: ?>
    <p>Invalid view.</p>
<?php endif; ?>

</div>

<!-- Modals (placed outside container for proper z-index) -->
<!-- Approve Modal -->
<div id="approveModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2><i class="fas fa-check-circle" style="color: #10b981;"></i> Approve Clearance</h2>
            <span class="close">&times;</span>
        </div>
        <form method="POST" id="approveForm">
            <input type="hidden" name="clearance_id" id="approve_clearance_id">
            <input type="hidden" name="action" value="approve">
            
            <p>Are you sure you want to approve the clearance request for <strong id="approve_student_name"></strong>?</p>
            
            <label class="form-label">Add Notes (Optional):</label>
            <textarea name="compliance_notes" rows="3" class="form-textarea" placeholder="Enter any notes or comments..."></textarea>
            
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary btn-cancel" data-modal="approveModal">Cancel</button>
                <button type="submit" class="btn btn-success"><i class="fas fa-check"></i> Approve</button>
            </div>
        </form>
    </div>
</div>

<!-- Reject Modal -->
<div id="rejectModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2><i class="fas fa-times-circle" style="color: #ef4444;"></i> Decline Clearance</h2>
            <span class="close">&times;</span>
        </div>
        <form method="POST" id="rejectForm">
            <input type="hidden" name="clearance_id" id="reject_clearance_id">
            <input type="hidden" name="action" value="reject">
            
            <p>Are you sure you want to decline the clearance request for <strong id="reject_student_name"></strong>?</p>
            
            <label class="form-label">Reason for Rejection (Optional):</label>
            <textarea name="compliance_notes" rows="3" class="form-textarea" placeholder="Enter reason for rejection..."></textarea>
            
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary btn-cancel" data-modal="rejectModal">Cancel</button>
                <button type="submit" class="btn btn-danger"><i class="fas fa-times"></i> Decline</button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Modal -->
<div id="deleteModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2><i class="fas fa-trash" style="color: #64748b;"></i> Delete Clearance</h2>
            <span class="close">&times;</span>
        </div>
        <form method="POST" id="deleteForm">
            <input type="hidden" name="clearance_id" id="delete_clearance_id">
            <input type="hidden" name="action" value="delete">
            
            <p>Are you sure you want to delete the clearance request for <strong id="delete_student_name"></strong>?</p>
            <p style="color: #ef4444; font-weight: 600;">⚠️ This action cannot be undone!</p>
            
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary btn-cancel" data-modal="deleteModal">Cancel</button>
                <button type="submit" class="btn btn-danger"><i class="fas fa-trash"></i> Delete</button>
            </div>
        </form>
    </div>
</div>

<script>
(function() {
    'use strict';
    
    // Search table function (multiple columns)
    function searchTable() {
        const input = document.getElementById('searchInput');
        if (!input) return;
        const filter = (input.value || '').trim().toUpperCase();
        const table = document.getElementById('clearanceTable');
        if (!table) return;
        const tr = table.getElementsByTagName('tr');

        for (let i = 1; i < tr.length; i++) {
            const tds = tr[i].getElementsByTagName('td');
            let hit = false;
            for (let j = 0; j < Math.min(tds.length, 8); j++) {
                const val = (tds[j].textContent || tds[j].innerText || '').toUpperCase();
                if (val.indexOf(filter) > -1) { hit = true; break; }
            }
            tr[i].style.display = hit ? '' : 'none';
        }
    }

    // Modal functions
    function openApproveModal(clearanceId, studentName) {
        const modal = document.getElementById('approveModal');
        const idInput = document.getElementById('approve_clearance_id');
        const nameElem = document.getElementById('approve_student_name');
        
        if (modal && idInput && nameElem) {
            idInput.value = clearanceId;
            nameElem.textContent = studentName;
            modal.classList.add('active');
        }
    }

    function openRejectModal(clearanceId, studentName) {
        const modal = document.getElementById('rejectModal');
        const idInput = document.getElementById('reject_clearance_id');
        const nameElem = document.getElementById('reject_student_name');
        
        if (modal && idInput && nameElem) {
            idInput.value = clearanceId;
            nameElem.textContent = studentName;
            modal.classList.add('active');
        }
    }

    function openDeleteModal(clearanceId, studentName) {
        const modal = document.getElementById('deleteModal');
        const idInput = document.getElementById('delete_clearance_id');
        const nameElem = document.getElementById('delete_student_name');
        
        if (modal && idInput && nameElem) {
            idInput.value = clearanceId;
            nameElem.textContent = studentName;
            modal.classList.add('active');
        }
    }

    function closeModal(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) {
            modal.classList.remove('active');
        }
    }
    
    // Use event delegation for all button clicks
    document.addEventListener('click', function(e) {
        const target = e.target.closest('button');
        if (!target) return;
        
        // Search button
        if (target.classList.contains('btn-search')) {
            e.preventDefault();
            searchTable();
            return;
        }
        
        // Approve button
        if (target.classList.contains('btn-approve')) {
            e.preventDefault();
            const clearanceId = target.dataset.clearanceId;
            const studentName = target.dataset.studentName;
            openApproveModal(clearanceId, studentName);
            return;
        }
        
        // Reject button
        if (target.classList.contains('btn-reject')) {
            e.preventDefault();
            const clearanceId = target.dataset.clearanceId;
            const studentName = target.dataset.studentName;
            openRejectModal(clearanceId, studentName);
            return;
        }
        
        // Delete button
        if (target.classList.contains('btn-delete')) {
            e.preventDefault();
            const clearanceId = target.dataset.clearanceId;
            const studentName = target.dataset.studentName;
            openDeleteModal(clearanceId, studentName);
            return;
        }
        
        // Close modal (X button)
        if (target.classList.contains('close')) {
            const modal = target.closest('.modal');
            if (modal) {
                modal.classList.remove('active');
            }
            return;
        }
        
        // Cancel button
        if (target.classList.contains('btn-cancel')) {
            e.preventDefault();
            const modalId = target.dataset.modal;
            if (modalId) {
                closeModal(modalId);
            } else {
                const modal = target.closest('.modal');
                if (modal) {
                    modal.classList.remove('active');
                }
            }
            return;
        }
    });

    // Search on input keyup
    document.addEventListener('keyup', function(e) {
        if (e.target && e.target.id === 'searchInput') {
            searchTable();
        }
    });

    // Close modal when clicking outside
    document.addEventListener('click', function(e) {
        if (e.target.classList.contains('modal') && e.target.classList.contains('active')) {
            e.target.classList.remove('active');
        }
    });
    
    // Expose functions globally for compatibility
    window.searchTable = searchTable;
    window.openApproveModal = openApproveModal;
    window.openRejectModal = openRejectModal;
    window.openDeleteModal = openDeleteModal;
    window.closeModal = closeModal;
})();

<?php if ($isFragment): ?>
// Navigation functions for fragment mode
function showSection(target) {
    // Hide all content sections in the parent dashboard
    const dashboard = window.parent.document || document;
    dashboard.querySelectorAll('.content-section').forEach(s => {
        s.classList.toggle('active', s.id === target);
    });

    // Update sidebar active state
    dashboard.querySelectorAll('#sidebar .nav-link').forEach(n => {
        n.classList.toggle('active', n.dataset.target === target);
    });

    // Update URL hash
    if (window.parent.history) {
        window.parent.history.replaceState(null, '', '#' + target);
    }
}

// Handle clicks within the fragment
document.addEventListener('click', function(ev) {
    const a = ev.target.closest('a.nav-link[data-target]');
    if (!a) return;

    const target = a.dataset.target;
    if (!target) return;
    ev.preventDefault();

    showSection(target);
});
<?php endif; ?>
</script>

<?php if (!$isFragment): ?>
</body>
</html>
<?php endif; ?>
    