<?php
// admin_students.php
// Single-file cleaned version of your Students Management page.
// Requires: ../config.php which must provide a PDO instance $pdo1
// and (optionally) start the session. If session not started, this file starts it.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once dirname(__DIR__) . '/config.php';

// Basic checks
if (!isset($pdo1) || !($pdo1 instanceof PDO)) {
    http_response_code(500);
    echo "Configuration error: missing PDO instance (\$pdo1).";
    exit;
}

// AUTH GUARD: ensure admin logged in
if (empty($_SESSION['admin_id'])) {
    header('Location: admin_login.php');
    exit;
}

// Utility helper to safely get student identifier used in JS
function student_js_id(array $student) {
    // Prefer student_id if present, otherwise fallback to id
    if (isset($student['student_id']) && $student['student_id'] !== '') {
        return $student['student_id'];
    }
    return isset($student['id']) ? (string)$student['id'] : '';
}

// Handle POST (Add / Edit / Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Basic CSRF protection could be added here (optional)
    try {
        if (isset($_POST['add_student'])) {
            $name  = trim((string)($_POST['name'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            $pass  = $_POST['password'] ?? '';

            if ($name === '' || $email === '' || $pass === '') {
                $_SESSION['flash_error'] = 'All fields are required to add a student.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $_SESSION['flash_error'] = 'Invalid email address.';
            } else {
                $passwordHash = password_hash($pass, PASSWORD_DEFAULT);
                $stmt = $pdo1->prepare("INSERT INTO students (full_name, email, password) VALUES (:name, :email, :password)");
                $stmt->execute([':name' => $name, ':email' => $email, ':password' => $passwordHash]);
                $_SESSION['flash_success'] = 'Student added.';
            }

            // Redirect to avoid form re-submission
            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
        }

        if (isset($_POST['edit_student'])) {
            $id    = (int)($_POST['id'] ?? 0);
            $name  = trim((string)($_POST['edit_name'] ?? ''));
            $email = trim((string)($_POST['edit_email'] ?? ''));
            $pass  = $_POST['password'] ?? '';

            if ($id <= 0 || $name === '' || $email === '') {
                $_SESSION['flash_error'] = 'Missing or invalid data for update.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $_SESSION['flash_error'] = 'Invalid email address.';
            } else {
                if (!empty($pass)) {
                    $passwordHash = password_hash($pass, PASSWORD_DEFAULT);
                    $stmt = $pdo1->prepare("UPDATE students SET full_name = :name, email = :email, password = :password WHERE id = :id");
                    $stmt->execute([':name'=>$name, ':email'=>$email, ':password'=>$passwordHash, ':id'=>$id]);
                } else {
                    $stmt = $pdo1->prepare("UPDATE students SET full_name = :name, email = :email WHERE id = :id");
                    $stmt->execute([':name'=>$name, ':email'=>$email, ':id'=>$id]);
                }
                $_SESSION['flash_success'] = 'Student updated.';
            }

            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
        }

        if (isset($_POST['delete_student'])) {
            $id = (int)($_POST['delete_id'] ?? 0);
            if ($id <= 0) {
                $_SESSION['flash_error'] = 'Invalid student id.';
            } else {
                $stmt = $pdo1->prepare("DELETE FROM students WHERE id = :id");
                $stmt->execute([':id' => $id]);
                $_SESSION['flash_success'] = 'Student deleted.';
            }

            header('Location: ' . $_SERVER['PHP_SELF']);
            exit;
        }
    } catch (PDOException $e) {
        // Log the error in real application. For now, show a safe error message.
        $_SESSION['flash_error'] = 'Database error: ' . $e->getMessage();
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    }
}

// Fetch students
try {
    $stmt = $pdo1->query("SELECT * FROM students ORDER BY id DESC");
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $students = [];
    $fetchError = 'Failed to fetch students: ' . $e->getMessage();
}

// Helper for safe HTML output
function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// If this is an AJAX fragment request, output only the main content (same markup as in full page)
// Useful for partial reloads.
$fragment = isset($_GET['fragment']) && $_GET['fragment'] == '1';
if ($fragment) {
    // Render the table and modals fragment (same as below but only the content)
    ?>
    <div class="header">
        <h1>Students Management</h1>
        <div style="display:flex; gap:8px; align-items:center;">
            <a class="btn-primary" href="admin_dashboard.php" style="text-decoration:none; display:inline-flex; align-items:center; gap:6px;"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
            <button class="btn-primary" onclick="openModal('addModal')"><i class="fas fa-user-plus"></i> Add Student</button>
        </div>
    </div>

    <div class="table-container">
        <table class="data-table">
            <thead>
                <tr>
                    <th>ID</th><th>Name</th><th>Email</th><th>Verified</th><th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($students as $student): 
                    $isVerified = (int)($student['email_verified'] ?? 0) === 1;
                    $jsId = student_js_id($student);
                ?>
                <tr>
                    <td><?= (int)$student['id'] ?></td>
                    <td><?= h($student['full_name']) ?></td>
                    <td><?= h($student['email']) ?></td>
                    <td><?= $isVerified ? '<span class="badge badge-success">Verified</span>' : '<span class="badge badge-warn">Unverified</span>' ?></td>
                    <td style="display:flex;gap:6px;align-items:center;">
                        <button class="btn-view" data-student-id="<?= h($jsId) ?>">View</button>
                        <button class="btn-edit" data-id="<?= (int)$student['id'] ?>" data-name="<?= h($student['full_name']) ?>" data-email="<?= h($student['email']) ?>">Edit</button>
                        <button class="btn-delete" data-id="<?= (int)$student['id'] ?>">Delete</button>
                        <?php if (!$isVerified): ?>
                        <form method="POST" action="send_student_code.php" style="display:inline">
                            <input type="hidden" name="student_id" value="<?= h($jsId) ?>">
                            <button type="submit" class="btn-primary" title="Send verification code to email">Send Code</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- (Add/Edit/Delete Modals + Student view modal scripts and styles are identical to full page) -->
    <!-- Add Student Modal -->
    <div id="addModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('addModal')">&times;</span>
            <h2>Add Student</h2>
            <form method="POST" autocomplete="off">
                <label for="name">Name:</label>
                <input type="text" id="name" name="name" required>
                <label for="email">Email:</label>
                <input type="email" id="email" name="email" required>
                <label for="password">Password:</label>
                <input type="password" id="password" name="password" required>
                <button type="submit" name="add_student" class="btn-primary">Add Student</button>
            </form>
        </div>
    </div>

    <!-- Edit Student Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('editModal')">&times;</span>
            <h2>Edit Student</h2>
            <form method="POST" autocomplete="off">
                <input type="hidden" id="edit_id" name="id">
                <label for="edit_name">Name:</label>
                <input type="text" id="edit_name" name="edit_name" required>
                <label for="edit_email">Email:</label>
                <input type="email" id="edit_email" name="edit_email" required>
                <label for="edit_password">Password (leave blank to keep current):</label>
                <input type="password" id="edit_password" name="password">
                <button type="submit" name="edit_student" class="btn-primary">Update Student</button>
            </form>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('deleteModal')">&times;</span>
            <h2>Confirm Delete</h2>
            <p>Are you sure you want to delete this student?</p>
            <form method="POST">
                <input type="hidden" id="delete_id" name="delete_id">
                <button type="submit" name="delete_student" class="btn-danger">Delete</button>
                <button type="button" onclick="closeModal('deleteModal')" class="btn-secondary">Cancel</button>
            </form>
        </div>
    </div>

    <!-- Student View Modal -->
    <div id="studentViewModal" class="modal" style="display:none;">
        <div class="modal-content">
            <span class="close" onclick="closeStudentView()">&times;</span>
            <h2>Student Profile</h2>
            <div id="studentViewBody"></div>
        </div>
    </div>

    <script>
    function openModal(id){ document.getElementById(id).style.display = 'block'; }
    function closeModal(id){ document.getElementById(id).style.display = 'none'; }
    function openEditModal(id, name, email){
        document.getElementById('edit_id').value = id;
        document.getElementById('edit_name').value = name;
        document.getElementById('edit_email').value = email;
        document.getElementById('edit_password').value = '';
        openModal('editModal');
    }
    function deleteStudent(id){
        document.getElementById('delete_id').value = id;
        openModal('deleteModal');
    }
    function openStudentView(studentId){
        const body = document.getElementById('studentViewBody');
        if(body) body.innerHTML = '<p style="color:#666">Loading...</p>';
        fetch('student_view.php?fragment=1&student_id=' + encodeURIComponent(studentId), { credentials: 'same-origin' })
            .then(r => r.text())
            .then(html => { if(body) body.innerHTML = html; openModal('studentViewModal'); })
            .catch(()=>{ if(body) body.innerHTML = '<p style="color:#c00">Failed to load.</p>'; openModal('studentViewModal'); });
    }
    function closeStudentView(){ closeModal('studentViewModal'); }

    // Delegated listeners for buttons (works in fragment and after dynamic reloads)
    document.addEventListener('click', function(e){
        const t = e.target;
        if (t.classList.contains('btn-view') && t.dataset.studentId){
            e.preventDefault();
            openStudentView(t.dataset.studentId);
        } else if (t.classList.contains('btn-edit') && t.dataset.id){
            e.preventDefault();
            openEditModal(t.dataset.id, t.dataset.name || '', t.dataset.email || '');
        } else if (t.classList.contains('btn-delete') && t.dataset.id){
            e.preventDefault();
            deleteStudent(t.dataset.id);
        }
    });
    </script>

    <style>
    /* Embedded minimal styles for fragment output */
    .header { background: #fff; padding: 18px; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 20px; display:flex; justify-content:space-between; align-items:center; }
    .btn-primary{ background:#4e73df;color:#fff;padding:8px 16px;border:none;border-radius:6px;cursor:pointer; }
    .table-container{ background:#fff;border-radius:10px;box-shadow:0 2px 8px rgba(0,0,0,0.06);overflow:hidden; }
    .data-table{ width:100%; border-collapse:collapse; }
    .data-table th, .data-table td{ padding:12px; text-align:left; border-bottom:1px solid #e6e9f2; }
    .data-table th{ background:#f8f9fc;color:#555;font-weight:700; }
    .btn-edit{ background:#f6c23e;color:#fff;border:none;padding:6px 12px;border-radius:4px; cursor:pointer; }
    .btn-delete{ background:#dc3545;color:#fff;border:none;padding:6px 12px;border-radius:4px; cursor:pointer; }
    .btn-view{ background:#36b9cc;color:#fff;border:none;padding:6px 12px;border-radius:4px; }
    .badge{ display:inline-block;padding:2px 8px;border-radius:12px;font-size:12px; }
    .badge-success{ background:#d4edda;color:#155724; }
    .badge-warn{ background:#fff3cd;color:#856404; }
    .modal{ display:none; position:fixed; z-index:1200; inset:0; background-color:rgba(0,0,0,0.45); }
    .modal-content{ background:#fff; margin:3% auto; padding:18px; border-radius:10px; width:92%; max-width:500px; }
    .close{ color:#666; float:right; font-size:26px; font-weight:700; cursor:pointer; }
    .modal-content label{ display:block; margin-top:10px; }
    .modal-content input{ width:100%; padding:8px; margin-top:5px; border:1px solid #ccc; border-radius:4px; }
    .modal-content button{ margin-top:15px; }
    .btn-danger{ background:#dc3545; color:#fff; }
    .btn-secondary{ background:#6c757d; color:#fff; }
    </style>
    <?php
    // End fragment output
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Students Management - Admin</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
    /* Page-level styles (kept minimal; main CSS should be in ../assets/css/admin.css) */
    body { font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial; background:#f4f6fc; padding:20px; }
    .admin-container{ max-width:1100px; margin:0 auto; }
    .header { background: #fff; padding: 18px; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 20px; display:flex; justify-content:space-between; align-items:center; }
    .btn-primary{ background:#4e73df;color:#fff;padding:8px 16px;border:none;border-radius:6px;cursor:pointer; }
    .table-container{ background:#fff;border-radius:10px;box-shadow:0 2px 8px rgba(0,0,0,0.06);overflow:hidden; }
    .data-table{ width:100%; border-collapse:collapse; }
    .data-table th, .data-table td{ padding:12px; text-align:left; border-bottom:1px solid #e6e9f2; }
    .data-table th{ background:#f8f9fc;color:#555;font-weight:700; }
    .btn-edit{ background:#f6c23e;color:#fff;border:none;padding:6px 12px;border-radius:4px; cursor:pointer; }
    .btn-delete{ background:#dc3545;color:#fff;border:none;padding:6px 12px;border-radius:4px; cursor:pointer; }
    .btn-view{ background:#36b9cc;color:#fff;border:none;padding:6px 12px;border-radius:4px; }
    .badge{ display:inline-block;padding:2px 8px;border-radius:12px;font-size:12px; }
    .badge-success{ background:#d4edda;color:#155724; }
    .badge-warn{ background:#fff3cd;color:#856404; }
    .modal{ display:none; position:fixed; z-index:1200; inset:0; background-color:rgba(0,0,0,0.45); }
    .modal-content{ background:#fff; margin:3% auto; padding:18px; border-radius:10px; width:92%; max-width:500px; }
    .close{ color:#666; float:right; font-size:26px; font-weight:700; cursor:pointer; }
    .modal-content label{ display:block; margin-top:10px; }
    .modal-content input{ width:100%; padding:8px; margin-top:5px; border:1px solid #ccc; border-radius:4px; }
    .modal-content button{ margin-top:15px; }
    .btn-danger{ background:#dc3545; color:#fff; }
    .btn-secondary{ background:#6c757d; color:#fff; }
    .flash { padding:10px 14px; border-radius:6px; margin-bottom:14px; }
    .flash-success { background:#e6ffed; color:#064e2a; border:1px solid #bdeacb; }
    .flash-error { background:#fff1f0; color:#6b0a0a; border:1px solid #f3c2c2; }
    </style>
</head>
<body>
<div class="admin-container">
    <?php if (!empty($_SESSION['flash_success'])): ?>
        <div class="flash flash-success"><?= h($_SESSION['flash_success']) ?></div>
        <?php unset($_SESSION['flash_success']); endif; ?>
    <?php if (!empty($_SESSION['flash_error'])): ?>
        <div class="flash flash-error"><?= h($_SESSION['flash_error']) ?></div>
        <?php unset($_SESSION['flash_error']); endif; ?>
    <?php if (!empty($fetchError)): ?>
        <div class="flash flash-error"><?= h($fetchError) ?></div>
    <?php endif; ?>

    <div class="main-content" style="width:100%;">
        <div class="header">
            <h1>Students Management</h1>
            <div style="display:flex; gap:8px; align-items:center;">
                <a class="btn-primary" href="admin_dashboard.php" style="text-decoration:none; display:inline-flex; align-items:center; gap:6px;"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
                <button class="btn-primary" onclick="openModal('addModal')"><i class="fas fa-user-plus"></i> Add Student</button>
            </div>
        </div>

        <div class="table-container">
            <table class="data-table">
                <thead>
                    <tr><th>ID</th><th>Name</th><th>Email</th><th>Verified</th><th>Actions</th></tr>
                </thead>
                <tbody>
                <?php foreach ($students as $student): 
                    $isVerified = (int)($student['email_verified'] ?? 0) === 1;
                    $jsId = student_js_id($student);
                ?>
                    <tr>
                        <td><?= (int)$student['id'] ?></td>
                        <td><?= h($student['full_name']) ?></td>
                        <td><?= h($student['email']) ?></td>
                        <td><?= $isVerified ? '<span class="badge badge-success">Verified</span>' : '<span class="badge badge-warn">Unverified</span>' ?></td>
                        <td style="display:flex;gap:6px;align-items:center;">
                            <button class="btn-view" onclick="openStudentView(<?= json_encode($jsId) ?>)">View</button>
                            <button class="btn-edit" onclick="openEditModal(<?= (int)$student['id'] ?>, <?= json_encode($student['full_name']) ?>, <?= json_encode($student['email']) ?>)">Edit</button>
                            <button class="btn-delete" onclick="deleteStudent(<?= (int)$student['id'] ?>)">Delete</button>
                            <?php if (!$isVerified): ?>
                            <form method="POST" action="send_student_code.php" style="display:inline">
                                <input type="hidden" name="student_id" value="<?= h($jsId) ?>">
                                <button type="submit" class="btn-primary" title="Send verification code to email">Send Code</button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Add Student Modal -->
    <div id="addModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('addModal')">&times;</span>
            <h2>Add Student</h2>
            <form method="POST" autocomplete="off">
                <label for="name">Name:</label>
                <input type="text" id="name" name="name" required>
                <label for="email">Email:</label>
                <input type="email" id="email" name="email" required>
                <label for="password">Password:</label>
                <input type="password" id="password" name="password" required>
                <button type="submit" name="add_student" class="btn-primary">Add Student</button>
            </form>
        </div>
    </div>

    <!-- Edit Student Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('editModal')">&times;</span>
            <h2>Edit Student</h2>
            <form method="POST" autocomplete="off">
                <input type="hidden" id="edit_id" name="id">
                <label for="edit_name">Name:</label>
                <input type="text" id="edit_name" name="edit_name" required>
                <label for="edit_email">Email:</label>
                <input type="email" id="edit_email" name="edit_email" required>
                <label for="edit_password">Password (leave blank to keep current):</label>
                <input type="password" id="edit_password" name="password">
                <button type="submit" name="edit_student" class="btn-primary">Update Student</button>
            </form>
        </div>
    </div>

    <!-- Student View Modal -->
    <div id="studentViewModal" class="modal" style="display:none;">
        <div class="modal-content">
            <span class="close" onclick="closeStudentView()">&times;</span>
            <h2>Student Profile</h2>
            <div id="studentViewBody"></div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('deleteModal')">&times;</span>
            <h2>Confirm Delete</h2>
            <p>Are you sure you want to delete this student?</p>
            <form method="POST">
                <input type="hidden" id="delete_id" name="delete_id">
                <button type="submit" name="delete_student" class="btn-danger">Delete</button>
                <button type="button" onclick="closeModal('deleteModal')" class="btn-secondary">Cancel</button>
            </form>
        </div>
    </div>

</div> <!-- .admin-container -->

<script>
function openModal(id){ document.getElementById(id).style.display = 'block'; }
function closeModal(id){ document.getElementById(id).style.display = 'none'; }
function openEditModal(id, name, email){
    document.getElementById('edit_id').value = id;
    document.getElementById('edit_name').value = name;
    document.getElementById('edit_email').value = email;
    document.getElementById('edit_password').value = '';
    openModal('editModal');
}
function deleteStudent(id){
    document.getElementById('delete_id').value = id;
    openModal('deleteModal');
}
function openStudentView(studentId){
    const body = document.getElementById('studentViewBody');
    if(body) body.innerHTML = '<p style="color:#666">Loading...</p>';
    fetch('student_view.php?fragment=1&student_id=' + encodeURIComponent(studentId), { credentials: 'same-origin' })
        .then(r => r.text())
        .then(html => { if(body) body.innerHTML = html; openModal('studentViewModal'); })
        .catch(()=>{ if(body) body.innerHTML = '<p style="color:#c00">Failed to load.</p>'; openModal('studentViewModal'); });
}
function closeStudentView(){ closeModal('studentViewModal'); }

// Simple UX: close modals when clicking outside content
window.addEventListener('click', function(e){
    document.querySelectorAll('.modal').forEach(function(modal){
        if (modal.style.display === 'block' && e.target === modal) {
            modal.style.display = 'none';
        }
    });
});
</script>
</body>
</html>