<?php
require_once dirname(__DIR__) . '/config.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['student_id'])) { header('Location: ../logins.php'); exit(); }

// Load departments from student_clearance
$departments = [];
try {
    $stmt = $pdo2->prepare("SELECT department_id, department_name FROM departments ORDER BY department_name");
    $stmt->execute();
    $departments = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { $departments = []; }

// Detect if clearances.department_id exists (prefer), else fallback to faculty_id column
$useDeptColumn = false;
try {
    $chk = $pdo2->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'clearances' AND COLUMN_NAME = 'department_id'");
    $chk->execute();
    $useDeptColumn = ((int)$chk->fetchColumn() > 0);
} catch (Throwable $e) { $useDeptColumn = false; }

// Handle request clearance (route to department)
$error = '';
$isFragment = (isset($_GET['fragment']) && $_GET['fragment'] == '1') || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_clearance'])) {
    $remarks = trim($_POST['remarks'] ?? '');
    $item_type = trim($_POST['item_type'] ?? '');

    // Resolve department by name from departments table
    $department_id = null;
    if ($item_type !== '') {
        try {
            $d = $pdo2->prepare("SELECT department_id FROM departments WHERE department_name = ? LIMIT 1");
            $d->execute([$item_type]);
            $department_id = $d->fetchColumn() ?: null;
        } catch (Throwable $e) { $department_id = null; }
    }

    if (!$department_id) {
        $error = "Please select a department.";
    } else {
        // Insert new clearance record targeting the department (prefer department_id column)
        if ($useDeptColumn) {
            $insertStmt = $pdo2->prepare("INSERT INTO clearances (student_id, item_type, status, remarks, department_id, created_at, updated_at) VALUES (?, ?, 'Pending', ?, ?, NOW(), NOW())");
            $insertStmt->execute([$_SESSION['student_id'], $item_type, $remarks, $department_id]);
        } else {
            // Backward-compat: store department_id in faculty_id
            $insertStmt = $pdo2->prepare("INSERT INTO clearances (student_id, item_type, status, remarks, faculty_id, created_at, updated_at) VALUES (?, ?, 'Pending', ?, ?, NOW(), NOW())");
            $insertStmt->execute([$_SESSION['student_id'], $item_type, $remarks, $department_id]);
        }
        header("Location: " . strtok($_SERVER['REQUEST_URI'], '?'));
        exit();
    }
}

// Fetch student profile
$stmt = $pdo1->prepare("
    SELECT s.*, c.name AS course_name, c.code AS course_code
    FROM students s
    LEFT JOIN courses c ON c.id = s.course_id
    WHERE s.student_id = ?
    LIMIT 1
");
$stmt->execute([$_SESSION['student_id']]);
$student = $stmt->fetch();

if (!$student) {
    header('Location: ../logins.php'); exit();
}

$courseText = trim(
    (isset($student['course_code']) && $student['course_code'] !== '' ? '['.$student['course_code'].'] ' : '')
    . (isset($student['course_name']) ? $student['course_name'] : '')
);
if ($courseText === '') { $courseText = '—'; }

// Fetch this student's clearance requests
$clearances = [];
try {
    $cs = $pdo2->prepare("SELECT * FROM clearances WHERE student_id = ? ORDER BY created_at DESC");
    $cs->execute([$_SESSION['student_id']]);
    $clearances = $cs->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) { $clearances = []; }

?>
<?php if (!$isFragment): ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Student Clearance</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="clearance.css">
</head>
<body>
<?php endif; ?>
<div class="container">

    <h1><i class="fas fa-file-signature"></i> Student Clearance</h1>

    <!-- Clearance Status -->
    <h2 style="margin-top: 40px;"><i class="fas fa-clipboard-check"></i> My Clearance Requests</h2>
    
    <?php if (empty($clearances)): ?>
        <p style="background: white; padding: 20px; border-radius: 10px; text-align: center; color: #64748b;">
            <i class="fas fa-inbox" style="font-size: 2rem; display: block; margin-bottom: 10px;"></i>
            No clearance requests yet. Submit a request below.
        </p>
    <?php else: ?>
        <div style="margin-bottom: 30px;">
            <?php foreach ($clearances as $clearance): ?>
                <div style="background: white; padding: 20px; border-radius: 10px; margin-bottom: 15px; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                    <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 10px;">
                        <div>
                            <h3 style="margin: 0 0 5px 0; color: #1e293b;">
                                <i class="fas fa-sitemap"></i> Department: <?= htmlspecialchars($clearance['item_type'] ?? 'General') ?>
                            </h3>
                            <small style="color: #64748b;">
                                Requested: <?= date('M d, Y g:i A', strtotime($clearance['created_at'])) ?>
                            </small>
                        </div>
                        <span style="padding: 6px 12px; border-radius: 20px; font-size: 0.85rem; font-weight: 600;
                            <?php if ($clearance['status'] === 'Approved'): ?>background: #d1fae5; color: #065f46;
                            <?php elseif ($clearance['status'] === 'Rejected'): ?>background: #fee2e2; color: #991b1b;
                            <?php else: ?>background: #fef3c7; color: #92400e;<?php endif; ?>">
                            <?= htmlspecialchars($clearance['status']) ?>
                        </span>
                    </div>
                    
                    <?php if ($clearance['remarks']): ?>
                        <div style="background: #f8fafc; padding: 12px; border-radius: 6px; margin-top: 10px;">
                            <strong style="color: #475569;">Your Request:</strong>
                            <p style="margin: 8px 0 0 0; white-space: pre-wrap;"><?= nl2br(htmlspecialchars($clearance['remarks'])) ?></p>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($clearance['status'] === 'Pending'): ?>
                        <form method="POST" style="margin-top: 10px;">
                            <input type="hidden" name="clearance_id" value="<?= $clearance['id'] ?>">
                            <button type="submit" name="delete_clearance" style="padding: 6px 12px; background: #ef4444; color: white; border: none; border-radius: 6px; cursor: pointer;">
                                <i class="fas fa-trash"></i> Cancel Request
                            </button>
                        </form>
                    <?php elseif ($clearance['approved_at']): ?>
                        <div style="margin-top: 10px; padding-top: 10px; border-top: 1px solid #e2e8f0;">
                            <small style="color: #64748b;">
                                <?= htmlspecialchars($clearance['status']) ?> on <?= date('M d, Y g:i A', strtotime($clearance['approved_at'])) ?>
                            </small>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- Request Form -->
    <form method="POST" style="margin-bottom: 30px; background: white; padding: 25px; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.08);" action="<?= htmlspecialchars($_SERVER['PHP_SELF'] . ($isFragment ? '?fragment=1' : '')) ?>">
        <h3><i class="fas fa-pen"></i> Request New Clearance</h3>
        
        <p style="margin-bottom:15px; color: #64748b;">Fill out the form below to request clearance from a department:</p>
        
        <label for="item_type" style="display: block; margin-bottom: 8px; font-weight: 600; color: #475569;">Department:</label>
        <select id="item_type" name="item_type" required style="width: 100%; padding: 12px; border: 1px solid #cbd5e0; border-radius: 8px; font-size: 14px; margin-bottom: 15px;">
            <option value="">-- Select Department --</option>
            <?php foreach ($departments as $d): ?>
                <option value="<?= htmlspecialchars($d['department_name']) ?>"><?= htmlspecialchars($d['department_name']) ?></option>
            <?php endforeach; ?>
        </select>

        <label for="remarks" style="display: block; margin-bottom: 8px; font-weight: 600; color: #475569;">Clearance Request Letter:</label>
        <textarea id="remarks" name="remarks" rows="6" placeholder="Dear Department, I am requesting clearance for..." style="width: 100%; padding: 12px; border: 1px solid #cbd5e0; border-radius: 8px; font-size: 14px; margin-bottom: 15px;" required></textarea>
        
        <button type="submit" name="request_clearance" style="padding: 12px 20px; background: #2563eb; color: white; border: none; border-radius: 8px; cursor: pointer; font-weight: 600; transition: all 0.2s;">
            <i class="fas fa-paper-plane"></i> Submit Request
        </button>
    </form>
    
    <?php if (!empty($error)): ?>
    <p style="color: #ef4444; background: #fee2e2; padding: 12px; border-radius: 8px; margin-top: 10px;">
        <i class="fas fa-exclamation-circle"></i> <?= htmlspecialchars($error) ?>
    </p>
    <?php endif; ?>

</div>
<?php if (!$isFragment): ?>
</body>
</html>
<?php endif; ?>