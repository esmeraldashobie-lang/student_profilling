<?php
include '../config.php';

// Retrieve old inputs from session (if any) and clear them
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}
$old = $_SESSION['old'] ?? [];
unset($_SESSION['old']);

// Load departments from student_clearance DB (for registration)
$departments = [];
try {
    if (isset($pdo2) && $pdo2 instanceof PDO) {
        $stmt = $pdo2->prepare("SELECT department_id, department_name FROM departments ORDER BY department_id ASC");
        $stmt->execute();
        $departments = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
} catch (Throwable $e) {
    // Fallback to static list if DB not available
    $departments = [
        ['department_id' => 1, 'department_name' => 'Library'],
        ['department_id' => 2, 'department_name' => 'Registrar'],
        ['department_id' => 3, 'department_name' => 'Financial'],
        ['department_id' => 4, 'department_name' => 'Guidance'],
        ['department_id' => 5, 'department_name' => 'Clinic'],
    ];
}

// If table exists but has no rows, use default seed list so dropdown is not empty
if (empty($departments)) {
    $departments = [
        ['department_id' => 1, 'department_name' => 'Library'],
        ['department_id' => 2, 'department_name' => 'Registrar'],
        ['department_id' => 3, 'department_name' => 'Financial'],
        ['department_id' => 4, 'department_name' => 'Guidance'],
        ['department_id' => 5, 'department_name' => 'Clinic'],
    ];
}

// Map known error codes (from query string) to user-friendly messages
$error_code = $_GET['error'] ?? null;
$messages = [
    'missing_required' => 'Please fill in all required fields.',
    'pw_mismatch' => 'Passwords do not match.',
    'email_invalid' => 'Please enter a valid email address.',
    'id_exists' => 'The Instructor ID you entered is already taken. Please choose another or contact admin.',
    'username_exists' => 'That username is already taken. Please choose another.',
    'email_exists' => 'That email is already registered. Try logging in or use a different email.',
    'database_error' => 'An internal error occurred. Please try again later.'
];
$flash_error = $messages[$error_code] ?? null;
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Faculty Clearance Registration</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="register.css">
</head>
<body>
<div class="registration-overlay">
    <div class="registration-container">
        <!-- Faculty Clearance Registration Form -->
        <div class="form-box student-form">
            <h2>Faculty Clearance Registration</h2>
            <div class="form-note">Please fill in all required instructor information fields.</div>

            <?php if ($flash_error): ?>
                <div class="error-message" style="background:#ffecec;padding:12px;border-radius:8px;margin-bottom:12px;border-left:4px solid #e74a3b;">
                    <?php echo htmlspecialchars($flash_error, ENT_QUOTES, 'UTF-8'); ?>
                </div>
            <?php endif; ?>

            <form action="process_faculty.php" method="POST" enctype="multipart/form-data" id="registrationForm" autocomplete="off">
                <div class="form-row">
                    <div class="form-group">
                        <label for="faculty_id">Faculty ID *</label>
                        <input type="text" id="faculty_id" name="faculty_id" required maxlength="50" 
                            value="<?php echo isset($old['faculty_id']) ? htmlspecialchars($old['faculty_id'], ENT_QUOTES, 'UTF-8') : ''; ?>">
                    </div>
                    <div class="form-group">
                        <label for="username">Username *</label>
                        <input type="text" id="username" name="username" required minlength="3" maxlength="50" autocapitalize="none" value="<?php echo isset($old['username']) ? htmlspecialchars($old['username'], ENT_QUOTES, 'UTF-8') : ''; ?>">
                    </div>
                </div>

                <!-- New fields to store in student_clearance.faculty -->
                <div class="form-row">
                    <div class="form-group">
                        <label for="employee_no">Employee No. *</label>
                        <input type="text" id="employee_no" name="employee_no" required maxlength="50" value="<?php echo isset($old['employee_no']) ? htmlspecialchars($old['employee_no'], ENT_QUOTES, 'UTF-8') : ''; ?>">
                    </div>
                    <div class="form-group">
                        <label for="department_id">Department *</label>
                        <select id="department_id" name="department_id" required>
                            <option value="">Select Department</option>
                            <?php
                            $oldDept = $old['department_id'] ?? '';
                            foreach ($departments as $d) {
                                $sel = ($oldDept !== '' && (string)$oldDept === (string)$d['department_id']) ? 'selected' : '';
                                echo '<option value="'.htmlspecialchars($d['department_id'], ENT_QUOTES, 'UTF-8').'" data-name="'.htmlspecialchars($d['department_name'], ENT_QUOTES, 'UTF-8').'" '.$sel.'>'.htmlspecialchars($d['department_name'], ENT_QUOTES, 'UTF-8').'</option>';
                            }
                            ?>
                        </select>
                        <!-- Keep legacy office field hidden, mapped from department name -->
                        <input type="hidden" id="office" name="office" value="<?php echo isset($old['office']) ? htmlspecialchars($old['office'], ENT_QUOTES, 'UTF-8') : ''; ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="password">Password *</label>
                        <div class="password-container">
                            <input type="password" id="password" name="password" required minlength="6" autocomplete="new-password">
                            <span class="toggle-password" id="togglePassword" aria-label="Show/Hide password"><i class="fas fa-eye"></i></span>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="confirm_password">Confirm Password *</label>
                        <div class="password-container">
                            <input type="password" id="confirm_password" name="confirm_password" required minlength="6" autocomplete="new-password">
                            <span class="toggle-password" id="toggleConfirmPassword" aria-label="Show/Hide password"><i class="fas fa-eye"></i></span>
                        </div>
                        <div id="password-error" class="error-message"></div>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="first_name">First Name *</label>
                        <input type="text" id="first_name" name="first_name" required maxlength="100" value="<?php echo isset($old['first_name']) ? htmlspecialchars($old['first_name'], ENT_QUOTES, 'UTF-8') : ''; ?>">
                    </div>
                    <div class="form-group">
                        <label for="last_name">Last Name *</label>
                        <input type="text" id="last_name" name="last_name" required maxlength="100" value="<?php echo isset($old['last_name']) ? htmlspecialchars($old['last_name'], ENT_QUOTES, 'UTF-8') : ''; ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="middle_name">Middle Name</label>
                        <input type="text" id="middle_name" name="middle_name" maxlength="100" value="<?php echo isset($old['middle_name']) ? htmlspecialchars($old['middle_name'], ENT_QUOTES, 'UTF-8') : ''; ?>">
                    </div>
                    <div class="form-group">
                        <label for="email">Email *</label>
                        <input type="email" id="email" name="email" required maxlength="150" autocapitalize="none" value="<?php echo isset($old['email']) ? htmlspecialchars($old['email'], ENT_QUOTES, 'UTF-8') : ''; ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="phone">Phone Number</label>
                        <input type="text" id="phone" name="phone" placeholder="e.g., 09123456789"
                        pattern="^0\d{10}$" title="Start with 0 then 10 digits (e.g., 09123456789)" value="<?php echo isset($old['phone']) ? htmlspecialchars($old['phone'], ENT_QUOTES, 'UTF-8') : ''; ?>">
                    </div>
                    <div class="form-group">
                        <label for="hire_date">Hire Date</label>
                        <input type="date" id="hire_date" name="hire_date" value="<?php echo isset($old['hire_date']) ? htmlspecialchars($old['hire_date'], ENT_QUOTES, 'UTF-8') : ''; ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="gender">Gender *</label>
                        <select id="gender" name="gender" required>
                            <option value="">Select Gender</option>
                            <option value="Male" <?php echo (isset($old['gender']) && $old['gender'] === 'Male') ? 'selected' : ''; ?>>Male</option>
                            <option value="Female" <?php echo (isset($old['gender']) && $old['gender'] === 'Female') ? 'selected' : ''; ?>>Female</option>
                            <option value="Other" <?php echo (isset($old['gender']) && $old['gender'] === 'Other') ? 'selected' : ''; ?>>Other</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="status">Employment Status</label>
                        <select id="status" name="status">
                            <option value="Active" <?php echo (isset($old['status']) && $old['status'] === 'Active') ? 'selected' : ''; ?>>Active</option>
                            <option value="Inactive" <?php echo (isset($old['status']) && $old['status'] === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                            <option value="Retired" <?php echo (isset($old['status']) && $old['status'] === 'Retired') ? 'selected' : ''; ?>>Retired</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="date_of_birth">Date of Birth *</label>
                        <input type="date" id="date_of_birth" name="date_of_birth" required value="<?php echo isset($old['date_of_birth']) ? htmlspecialchars($old['date_of_birth'], ENT_QUOTES, 'UTF-8') : ''; ?>">
                    </div>
                    <div class="form-group">
                        <label for="age">Age</label>
                        <input type="number" id="age" name="age" readonly value="<?php echo isset($old['age']) ? htmlspecialchars($old['age'], ENT_QUOTES, 'UTF-8') : ''; ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label for="address">Address</label>
                    <textarea id="address" name="address" placeholder="Enter your complete address" maxlength="255"><?php echo isset($old['address']) ? htmlspecialchars($old['address'], ENT_QUOTES, 'UTF-8') : ''; ?></textarea>
                </div>

                

                <!-- Removed Program and Academic Rank fields -->


                <div class="form-group">
                    <label for="profile_picture">Profile Picture</label>
                    <input type="file" id="profile_picture" name="profile_picture" accept="image/*">
                </div>



                <button type="submit" class="btn">
                    Register
                </button>


                <div class="login-link">
                    <p>Already have an account? <a href="logins.php">Login here</a></p>
                </div>
            </form>
        </div>


    </div>
</div>


<script>
// Validate passwords
document.getElementById('registrationForm').addEventListener('submit', function(e){
    // Passwords match
    const p1 = document.getElementById('password').value;
    const p2 = document.getElementById('confirm_password').value;
    if (p1 !== p2) {
        e.preventDefault();
        document.getElementById('password-error').textContent = 'Passwords do not match!';
        return false;
    }
});

// Toggle password visibility
function setupToggle(btnId, inputId){
    const btn = document.getElementById(btnId);
    const inp = document.getElementById(inputId);
    if(!btn || !inp) return;
    btn.addEventListener('click', function(){
        const type = inp.getAttribute('type') === 'password' ? 'text' : 'password';
        inp.setAttribute('type', type);
        this.querySelector('i').classList.toggle('fa-eye');
        this.querySelector('i').classList.toggle('fa-eye-slash');
    });
}
setupToggle('togglePassword','password');
setupToggle('toggleConfirmPassword','confirm_password');

// Auto-calc age
document.getElementById('date_of_birth').addEventListener('change', function(){
    const dob = new Date(this.value);
    if (isNaN(dob.getTime())) return;
    const today = new Date();
    let age = today.getFullYear() - dob.getFullYear();
    const m = today.getMonth() - dob.getMonth();
    if (m < 0 || (m === 0 && today.getDate() < dob.getDate())) age--;
    document.getElementById('age').value = age >= 0 ? age : '';
});
</script>
<script>
// Map selected department name into hidden 'office' field for backward compatibility
(function(){
  const deptSel = document.getElementById('department_id');
  const officeInput = document.getElementById('office');
  function syncOffice(){
    if (!deptSel || !officeInput) return;
    const opt = deptSel.options[deptSel.selectedIndex];
    if (opt && opt.dataset && opt.dataset.name) {
      officeInput.value = opt.dataset.name;
    }
  }
  if (deptSel) {
    deptSel.addEventListener('change', syncOffice);
    // initialize on load
    syncOffice();
  }
})();
</script>
</body>
</html>