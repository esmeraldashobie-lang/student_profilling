<?php
// Faculty Management (Admin)
require_once dirname(__DIR__) . '/config.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: admin_login.php');
    exit();
}

// CRUD handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $employee_no = trim($_POST['employee_no'] ?? '');
        $first_name = trim($_POST['first_name'] ?? '');
        $last_name = trim($_POST['last_name'] ?? '');
        $middle_name = trim($_POST['middle_name'] ?? null);
        $department_id = (int)($_POST['department_id'] ?? 0);
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? null);
        $hire_date = trim($_POST['hire_date'] ?? null);
        $status = trim($_POST['status'] ?? 'Active');
        if ($employee_no !== '' && $first_name !== '' && $last_name !== '' && $department_id > 0 && $email !== '') {
            $stmt = $pdo2->prepare("INSERT INTO faculty (employee_no, first_name, last_name, middle_name, department_id, email, phone, hire_date, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");
            $stmt->execute([$employee_no, $first_name, $last_name, $middle_name, $department_id, $email, $phone, $hire_date, $status]);
        }
    } elseif ($action === 'update') {
        $faculty_id = (int)($_POST['faculty_id'] ?? 0);
        $employee_no = trim($_POST['employee_no'] ?? '');
        $first_name = trim($_POST['first_name'] ?? '');
        $last_name = trim($_POST['last_name'] ?? '');
        $middle_name = trim($_POST['middle_name'] ?? null);
        $department_id = (int)($_POST['department_id'] ?? 0);
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? null);
        $hire_date = trim($_POST['hire_date'] ?? null);
        $status = trim($_POST['status'] ?? 'Active');
        if ($faculty_id > 0) {
            $stmt = $pdo2->prepare("UPDATE faculty SET employee_no=?, first_name=?, last_name=?, middle_name=?, department_id=?, email=?, phone=?, hire_date=?, status=?, updated_at=NOW() WHERE faculty_id=?");
            $stmt->execute([$employee_no, $first_name, $last_name, $middle_name, $department_id, $email, $phone, $hire_date, $status, $faculty_id]);
        }
    } elseif ($action === 'delete') {
        $faculty_id = (int)($_POST['faculty_id'] ?? 0);
        if ($faculty_id > 0) {
            $stmt = $pdo2->prepare("DELETE FROM faculty WHERE faculty_id = ?");
            $stmt->execute([$faculty_id]);
        }
    }

    // Always redirect back to the management page after POST to refresh UI
    header('Location: faculty_management.php');
    exit();
}

// Load data
$search = trim($_GET['q'] ?? '');
$deptMap = [];
try {
    $rows = $pdo2->query("SELECT department_id, department_name FROM departments ORDER BY department_name")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) { $deptMap[$r['department_id']] = $r['department_name']; }
} catch (Throwable $e) {}

if ($search !== '') {
    $stmt = $pdo2->prepare("SELECT * FROM faculty WHERE employee_no LIKE ? OR first_name LIKE ? OR last_name LIKE ? OR email LIKE ? ORDER BY created_at DESC");
    $like = "%$search%";
    $stmt->execute([$like, $like, $like, $like]);
    $faculty = $stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $faculty = $pdo2->query("SELECT * FROM faculty ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
}

$isFragment = isset($_GET['fragment']) && $_GET['fragment'] == '1';
if ($isFragment) {
    ?>
    <div class="header">
        <h1>Faculty Management</h1>
        <div style="display:flex;gap:8px;align-items:center">
            <a href="admin_dashboard.php" class="btn btn-primary" style="text-decoration:none; display:inline-flex; align-items:center; gap:6px;"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
            <form method="get" style="display:flex;gap:8px;align-items:center" onsubmit="event.preventDefault(); loadAdminFragment('faculty_management.php?fragment=1&q='+encodeURIComponent(document.getElementById('fac-q').value), 'management-container')">
                <input id="fac-q" type="text" name="q" class="form-control" placeholder="Search faculty..." value="<?= htmlspecialchars($search) ?>">
            </form>
            <button class="btn btn-primary" onclick="openModal('facAddModal')"><i class="fas fa-user-plus"></i> Add Faculty</button>
        </div>
    </div>
    <div class="content-section" style="padding:0;">
        <div class="section-content">
            <table class="table" id="facultyTable">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Employee No</th>
                        <th>Name</th>
                        <th>Department</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($faculty as $f): ?>
                    <tr>
                        <td><?= (int)$f['faculty_id'] ?></td>
                        <td><?= htmlspecialchars($f['employee_no']) ?></td>
                        <td><?= htmlspecialchars(trim($f['first_name'].' '.($f['middle_name']?($f['middle_name'].' '):'').$f['last_name'])) ?></td>
                        <td><?= htmlspecialchars($deptMap[$f['department_id']] ?? ('#'.$f['department_id'])) ?></td>
                        <td><?= htmlspecialchars($f['email']) ?></td>
                        <td><?= htmlspecialchars($f['phone'] ?? '') ?></td>
                        <td><?= htmlspecialchars($f['status'] ?? '') ?></td>
                        <td>
                            <button class="btn btn-warning btn-sm" onclick="openFacEdit(<?= (int)$f['faculty_id'] ?>)">Edit</button>
                            <button class="btn btn-danger btn-sm" onclick="openFacDelete(<?= (int)$f['faculty_id'] ?>)">Delete</button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Add Modal -->
    <div id="facAddModal" class="modal" style="display:none;">
        <div class="modal-content">
            <span class="close" onclick="closeModal('facAddModal')">&times;</span>
            <h2>Add Faculty</h2>
            <form method="POST" action="faculty_management.php">
                <input type="hidden" name="action" value="create">
                <label>Employee No</label>
                <input type="text" name="employee_no" required>
                <label>First Name</label>
                <input type="text" name="first_name" required>
                <label>Last Name</label>
                <input type="text" name="last_name" required>
                <label>Middle Name</label>
                <input type="text" name="middle_name">
                <label>Department</label>
                <select name="department_id" required>
                    <option value="">Select department</option>
                    <?php foreach ($deptMap as $id=>$name): ?>
                    <option value="<?= (int)$id ?>"><?= htmlspecialchars($name) ?></option>
                    <?php endforeach; ?>
                </select>
                <label>Email</label>
                <input type="email" name="email" required>
                <label>Phone</label>
                <input type="text" name="phone">
                <label>Hire Date</label>
                <input type="date" name="hire_date">
                <label>Status</label>
                <select name="status">
                    <option>Active</option>
                    <option>Inactive</option>
                    <option>Retired</option>
                </select>
                <button type="submit" class="btn btn-primary">Create</button>
            </form>
        </div>
    </div>

    <!-- Edit Modal -->
    <div id="facEditModal" class="modal" style="display:none;">
        <div class="modal-content">
            <span class="close" onclick="closeModal('facEditModal')">&times;</span>
            <h2>Edit Faculty</h2>
            <form method="POST" action="faculty_management.php" id="facEditForm">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="faculty_id" id="fac_id">
                <label>Employee No</label>
                <input type="text" name="employee_no" id="fac_employee_no" required>
                <label>First Name</label>
                <input type="text" name="first_name" id="fac_first_name" required>
                <label>Last Name</label>
                <input type="text" name="last_name" id="fac_last_name" required>
                <label>Middle Name</label>
                <input type="text" name="middle_name" id="fac_middle_name">
                <label>Department</label>
                <select name="department_id" id="fac_department_id" required>
                    <?php foreach ($deptMap as $id=>$name): ?>
                    <option value="<?= (int)$id ?>"><?= htmlspecialchars($name) ?></option>
                    <?php endforeach; ?>
                </select>
                <label>Email</label>
                <input type="email" name="email" id="fac_email" required>
                <label>Phone</label>
                <input type="text" name="phone" id="fac_phone">
                <label>Hire Date</label>
                <input type="date" name="hire_date" id="fac_hire_date">
                <label>Status</label>
                <select name="status" id="fac_status">
                    <option>Active</option>
                    <option>Inactive</option>
                    <option>Retired</option>
                </select>
                <button type="submit" class="btn btn-primary">Update</button>
            </form>
        </div>
    </div>

    <!-- Delete Modal -->
    <div id="facDeleteModal" class="modal" style="display:none;">
        <div class="modal-content">
            <span class="close" onclick="closeModal('facDeleteModal')">&times;</span>
            <h2>Delete Faculty</h2>
            <p>Are you sure you want to delete this faculty record?</p>
            <form method="POST" action="faculty_management.php">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="faculty_id" id="fac_delete_id">
                <button type="submit" class="btn btn-danger">Delete</button>
            </form>
        </div>
    </div>

    <script>
    function openModal(id){ const el = document.getElementById(id); if(el){ el.style.display='block'; } }
    function closeModal(id){ const el = document.getElementById(id); if(el){ el.style.display='none'; } }
    function openFacEdit(id){
        const tr = Array.from(document.querySelectorAll('#facultyTable tbody tr')).find(r=>r.firstElementChild.textContent.trim()==String(id));
        if(!tr) return;
        document.getElementById('fac_id').value = id;
        document.getElementById('fac_employee_no').value = tr.children[1].textContent.trim();
        const name = tr.children[2].textContent.trim();
        const parts = name.split(' ');
        document.getElementById('fac_first_name').value = parts[0] || '';
        document.getElementById('fac_last_name').value = parts.slice(-1)[0] || '';
        document.getElementById('fac_middle_name').value = parts.length>2?parts.slice(1,-1).join(' '):'';
        const deptName = tr.children[3].textContent.trim();
        const select = document.getElementById('fac_department_id');
        Array.from(select.options).forEach(o=>{ if(o.text===deptName){ select.value=o.value; }});
        document.getElementById('fac_email').value = tr.children[4].textContent.trim();
        document.getElementById('fac_phone').value = tr.children[5].textContent.trim();
        document.getElementById('fac_status').value = tr.children[6].textContent.trim();
        openModal('facEditModal');
    }
    function openFacDelete(id){
        document.getElementById('fac_delete_id').value = id;
        openModal('facDeleteModal');
    }
    </script>
    <script>
    // Enhance modals when used inside dashboard fragment
    (function(){
        // Close on outside click
        ['facAddModal','facEditModal','facDeleteModal'].forEach(function(id){
            const modal = document.getElementById(id);
            if (!modal) return;
            modal.addEventListener('click', function(e){ if (e.target === modal) { closeModal(id); } });
        });

        // Close on ESC
        document.addEventListener('keydown', function(e){ if(e.key === 'Escape'){ ['facAddModal','facEditModal','facDeleteModal'].forEach(closeModal); } });

        // Hijack form submits to avoid full page reload when in dashboard context
        if (typeof window.loadAdminFragment === 'function') {
            const reload = function(){
                const q = document.getElementById('fac-q');
                const qs = q ? '&q='+encodeURIComponent(q.value) : '';
                loadAdminFragment('faculty_management.php?fragment=1'+qs, 'management-container');
            };
            document.querySelectorAll('#facAddModal form, #facEditModal form, #facDeleteModal form').forEach(function(form){
                form.addEventListener('submit', function(ev){
                    ev.preventDefault();
                    const modalEl = form.closest('.modal');
                    fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin' })
                        .then(()=>{ if(modalEl){ modalEl.style.display='none'; } reload(); })
                        .catch(()=>{ reload(); });
                });
            });
        }
    })();
    </script>
    
    <?php
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Faculty Management - Admin</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>
    <div class="admin-container">
        <div class="main-content" style="width:100%;">
            <?php $_GET['fragment'] = '1'; include __FILE__; ?>
        </div>
    </div>
</body>
</html>