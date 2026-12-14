<?php
// Include database connections
require_once dirname(__DIR__) . '/config.php';

// Check if user is logged in as admin
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

// Handle CRUD operations
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['add_instructor'])) {
        // Add instructor
        $name = $_POST['full_name'];
        $email = $_POST['email'];
        $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("INSERT INTO instructor (full_name, email, password) VALUES (?, ?, ?)");
        $stmt->execute([$name, $email, $password]);
    } elseif (isset($_POST['edit_instructor'])) {
        // Edit instructor
        $id = $_POST['id'];
        $name = $_POST['full_name'];
        $email = $_POST['email'];
        if (!empty($_POST['password'])) {
            $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE instructor SET full_name = ?, email = ?, password = ? WHERE id = ?");
            $stmt->execute([$name, $email, $password, $id]);
        } else {
            $stmt = $pdo->prepare("UPDATE instructor SET full_name = ?, email = ? WHERE id = ?");
            $stmt->execute([$name, $email, $id]);
        }
    } elseif (isset($_POST['delete_instructor'])) {
        // Delete instructor
        $id = $_POST['delete_id'];
        $stmt = $pdo->prepare("DELETE FROM instructor WHERE id = ?");
        $stmt->execute([$id]);
    }
}

// Fetch all instructors
$stmt = $pdo1->query("SELECT * FROM instructor");
$instructors = $stmt->fetchAll(PDO::FETCH_ASSOC);

$fragment = isset($_GET['fragment']);

if ($fragment) {
    // Output only the main content for AJAX loading
    echo '<div class="header">
                <h1>Instructors Management</h1>
                <button class="btn-primary" onclick="openModal(\'addModal\')">Add Instructor</button>
            </div>
            <div class="table-container">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>';
    foreach ($instructors as $instructor) {
        echo '<tr>
                            <td>' . $instructor['id'] . '</td>
                            <td>' . htmlspecialchars($instructor['full_name']) . '</td>
                            <td>' . htmlspecialchars($instructor['email']) . '</td>
                            <td>
                                <button class="btn-edit" onclick="openEditModal(' . $instructor['id'] . ', \'' . htmlspecialchars($instructor['full_name']) . '\', \'' . htmlspecialchars($instructor['email']) . '\')">Edit</button>
                                <button class="btn-delete" onclick="deleteInstructor(' . $instructor['id'] . ')">Delete</button>
                            </td>
                        </tr>';
    }
    echo '</tbody>
                </table>
            </div>';
    echo '<style>
        .header { background: #fff; padding: 18px; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; }
        .header h1 { color: #333; font-size: 1.6rem; margin: 0; }
        .btn-primary { background: #4e73df; color: #fff; padding: 8px 16px; border: none; border-radius: 6px; cursor: pointer; }
        .table-container { background: #fff; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); overflow: hidden; }
        .data-table { width: 100%; border-collapse: collapse; }
        .data-table th, .data-table td { padding: 12px; text-align: left; border-bottom: 1px solid #e6e9f2; }
        .data-table th { background: #f8f9fc; color: #555; font-weight: 700; }
        .btn-edit { background: #f6c23e; color: #fff; border: none; padding: 6px 12px; border-radius: 4px; cursor: pointer; margin-right: 5px; }
        .btn-delete { background: #dc3545; color: #fff; border: none; padding: 6px 12px; border-radius: 4px; cursor: pointer; }
        .modal { display: none; position: fixed; z-index: 1200; inset: 0; background-color: rgba(0,0,0,0.45); }
        .modal-content { background: #fff; margin: 3% auto; padding: 18px; border-radius: 10px; width: 92%; max-width: 500px; }
        .close { color: #666; float: right; font-size: 26px; font-weight: 700; cursor: pointer; }
        .modal-content label { display: block; margin-top: 10px; }
        .modal-content input { width: 100%; padding: 8px; margin-top: 5px; border: 1px solid #ccc; border-radius: 4px; }
        .modal-content button { margin-top: 15px; }
        .btn-danger { background: #dc3545; color: #fff; }
        .btn-secondary { background: #6c757d; color: #fff; }
    </style>';
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Instructors Management - Admin</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        .header { background: #fff; padding: 18px; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; }
        .header h1 { color: #333; font-size: 1.6rem; margin: 0; }
        .btn-primary { background: #4e73df; color: #fff; padding: 8px 16px; border: none; border-radius: 6px; cursor: pointer; }
        .table-container { background: #fff; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); overflow: hidden; }
        .data-table { width: 100%; border-collapse: collapse; }
        .data-table th, .data-table td { padding: 12px; text-align: left; border-bottom: 1px solid #e6e9f2; }
        .data-table th { background: #f8f9fc; color: #555; font-weight: 700; }
        .btn-edit { background: #f6c23e; color: #fff; border: none; padding: 6px 12px; border-radius: 4px; cursor: pointer; margin-right: 5px; }
        .btn-delete { background: #dc3545; color: #fff; border: none; padding: 6px 12px; border-radius: 4px; cursor: pointer; }
        .modal { display: none; position: fixed; z-index: 1200; inset: 0; background-color: rgba(0,0,0,0.45); }
        .modal-content { background: #fff; margin: 3% auto; padding: 18px; border-radius: 10px; width: 92%; max-width: 500px; }
        .close { color: #666; float: right; font-size: 26px; font-weight: 700; cursor: pointer; }
        .modal-content label { display: block; margin-top: 10px; }
        .modal-content input { width: 100%; padding: 8px; margin-top: 5px; border: 1px solid #ccc; border-radius: 4px; }
        .modal-content button { margin-top: 15px; }
        .btn-danger { background: #dc3545; color: #fff; }
        .btn-secondary { background: #6c757d; color: #fff; }
    </style>
</head>
<body>
    <div class="admin-container">
        <?php include 'sidebar.php'; ?>
        <div class="main-content">
            <div class="header">
                <h1>Instructors Management</h1>
                <button class="btn-primary" onclick="openModal('addModal')">Add Instructor</button>
            </div>
            <div class="table-container">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($instructors as $instructor): ?>
                        <tr>
                            <td><?php echo $instructor['id']; ?></td>
                            <td><?php echo htmlspecialchars($instructor['full_name']); ?></td>
                            <td><?php echo htmlspecialchars($instructor['email']); ?></td>
                            <td>
                                <button class="btn-edit" onclick="openEditModal(<?php echo $instructor['id']; ?>, '<?php echo htmlspecialchars($instructor['full_name']); ?>', '<?php echo htmlspecialchars($instructor['email']); ?>')">Edit</button>
                                <button class="btn-delete" onclick="deleteInstructor(<?php echo $instructor['id']; ?>)">Delete</button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Add Instructor Modal -->
    <div id="addModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('addModal')">&times;</span>
            <h2>Add Instructor</h2>
            <form method="POST">
                <label for="name">Name:</label>
                <input type="text" id="name" name="name" required>
                <label for="email">Email:</label>
                <input type="email" id="email" name="email" required>
                <label for="password">Password:</label>
                <input type="password" id="password" name="password" required>
                <button type="submit" name="add_instructor" class="btn-primary">Add Instructor</button>
            </form>
        </div>
    </div>

    <!-- Edit Instructor Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('editModal')">&times;</span>
            <h2>Edit Instructor</h2>
            <form method="POST">
                <input type="hidden" id="edit_id" name="id">
                <label for="edit_name">Name:</label>
                <input type="text" id="edit_name" name="edit_name" name="name" required>
                <label for="edit_email">Email:</label>
                <input type="email" id="edit_email" name="edit_email" name="email" required>
                <label for="edit_password">Password (leave blank to keep current):</label>
                <input type="password" id="edit_password" name="password">
                <button type="submit" name="edit_instructor" class="btn-primary">Update Instructor</button>
            </form>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('deleteModal')">&times;</span>
            <h2>Confirm Delete</h2>
            <p>Are you sure you want to delete this instructor?</p>
            <form method="POST">
                <input type="hidden" id="delete_id" name="delete_id">
                <button type="submit" name="delete_instructor" class="btn-danger">Delete</button>
                <button type="button" onclick="closeModal('deleteModal')" class="btn-secondary">Cancel</button>
            </form>
        </div>
    </div>

    <script>
        function openModal(modalId) {
            document.getElementById(modalId).style.display = 'block';
        }
        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }
        function openEditModal(id, name, email) {
            document.getElementById('edit_id').value = id;
            document.getElementById('edit_name').value = name;
            document.getElementById('edit_email').value = email;
            document.getElementById('edit_password').value = '';
            openModal('editModal');
        }
        function deleteInstructor(id) {
            document.getElementById('delete_id').value = id;
            openModal('deleteModal');
        }
    </script>
</body>
</html>