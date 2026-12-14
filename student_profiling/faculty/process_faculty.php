<?php
include '../config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: registers.php");
    exit();
}

function back_with(string $q) {
    header("Location: registers.php?$q");
    exit();
}

function keep_old_inputs(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        @session_start();
    }
    $_SESSION['old'] = [
        'faculty_id' => trim($_POST['faculty_id'] ?? ''),
        'username'      => trim($_POST['username'] ?? ''),
        'full_name'     => trim($_POST['full_name'] ?? ''),
        'email'         => trim($_POST['email'] ?? ''),
        'phone'         => trim($_POST['phone'] ?? ''),
        'gender'        => $_POST['gender'] ?? '',
        'date_of_birth' => $_POST['date_of_birth'] ?? '',
        'age'           => $_POST['age'] ?? '',
        'address'       => trim($_POST['address'] ?? ''),
        'office'        => trim($_POST['office'] ?? ''),
    ];
}

// Gather inputs
$faculty_id = trim($_POST['faculty_id'] ?? ''); // optional (legacy login)
$username      = trim($_POST['username'] ?? ''); // optional (legacy login)
$password      = $_POST['password'] ?? '';       // optional (legacy login)
$confirm       = $_POST['confirm_password'] ?? '';
$full_name     = trim($_POST['full_name'] ?? ''); // optional, we will derive if empty
$email         = trim($_POST['email'] ?? '');     // required for pdo2
$phone         = trim($_POST['phone'] ?? '');     // optional
$gender        = $_POST['gender'] ?? '';          // optional (legacy only)
$date_of_birth = $_POST['date_of_birth'] ?? '';   // optional (legacy only)
$age           = $_POST['age'] !== '' ? (int)$_POST['age'] : null; // optional
$address       = trim($_POST['address'] ?? '');   // optional
$office        = trim($_POST['office'] ?? '');    // optional (legacy only)

// New faculty master fields (for student_clearance.faculty)
$employee_no   = trim($_POST['employee_no'] ?? '');
$first_name    = trim($_POST['first_name'] ?? '');
$last_name     = trim($_POST['last_name'] ?? '');
$middle_name   = trim($_POST['middle_name'] ?? '');
$department_id = isset($_POST['department_id']) && $_POST['department_id'] !== '' ? (int)$_POST['department_id'] : null;
$hire_date     = $_POST['hire_date'] ?? null;
$emp_status    = $_POST['status'] ?? 'Active';

// If office not provided (e.g., JS didn't map), try to resolve from department_id on server-side
if ($office === '' && $department_id !== null) {
    try {
        if (isset($pdo2) && $pdo2 instanceof PDO) {
            $deptStmt = $pdo2->prepare("SELECT department_name FROM departments WHERE department_id = ? LIMIT 1");
            $deptStmt->execute([$department_id]);
            $officeName = $deptStmt->fetchColumn();
            if ($officeName) {
                $office = $officeName;
            }
        }
    } catch (Throwable $e) {
        error_log('process_faculty.php - dept lookup failed: ' . $e->getMessage());
    }
}

// Validate for student_clearance.faculty (primary)
if ($employee_no === '' || $first_name === '' || $last_name === '' || $department_id === null || $email === '') {
    keep_old_inputs();
    back_with('error=missing_required');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { keep_old_inputs(); back_with('error=email_invalid'); }
// Only validate password match if creds supplied for legacy table
if ($password !== '' || $confirm !== '') {
    if ($password === '' || $confirm === '' || $password !== $confirm) { keep_old_inputs(); back_with('error=pw_mismatch'); }
}

// Only hash if we will insert into legacy table
$passwordHash = $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : null;

// If full_name is empty, build it from first/middle/last
if ($full_name === '') {
    $parts = [];
    if ($first_name !== '') $parts[] = $first_name;
    if ($last_name !== '') $parts[] = $last_name;
    $full_name = trim(implode(' ', $parts));
}

try {
    // First: Insert into student_clearance.faculty (pdo2) — PRIMARY STORAGE
    if (!isset($pdo2) || !($pdo2 instanceof PDO)) {
        keep_old_inputs(); back_with('error=database_error');
    }
    // Duplicate checks on employee_no/email in pdo2
    $dup2 = $pdo2->prepare("SELECT employee_no, email FROM faculty WHERE employee_no = ? OR email = ?");
    $dup2->execute([$employee_no, $email]);
    while ($row = $dup2->fetch()) {
        if (isset($row['employee_no']) && strcasecmp($row['employee_no'], $employee_no) === 0) { keep_old_inputs(); back_with('error=id_exists'); }
        if (isset($row['email']) && strcasecmp($row['email'], $email) === 0) { keep_old_inputs(); back_with('error=email_exists'); }
    }

    $pdo2->beginTransaction();
    $ins2 = $pdo2->prepare("INSERT INTO faculty (employee_no, first_name, last_name, middle_name, department_id, email, phone, hire_date, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $ins2->execute([$employee_no, $first_name, $last_name, ($middle_name !== '' ? $middle_name : null), $department_id, $email, ($phone !== '' ? $phone : null), ($hire_date !== '' ? $hire_date : null), $emp_status]);
    $pdo2->commit();

    // Optional: Insert into legacy faculty_register (pdo1) only if credentials are provided
    if ($faculty_id !== '' && $username !== '' && $passwordHash) {
        try {
            if (isset($pdo1) && $pdo1 instanceof PDO) {
                // Determine primary key column: faculty_id or instructor_id
                $colStmt = $pdo1->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'faculty_register' AND COLUMN_NAME = 'faculty_id'");
                $colStmt->execute();
                $hasFacultyIdCol = (int)$colStmt->fetchColumn() > 0;
                $idColumn = $hasFacultyIdCol ? 'faculty_id' : 'instructor_id';

                // Duplicate checks in legacy table (do not hard fail if duplicates; just skip legacy insert)
                $stmt = $pdo1->prepare("SELECT $idColumn AS id_col, username, email FROM `faculty_register` WHERE $idColumn = ? OR username = ? OR email = ?");
                $stmt->execute([$faculty_id, $username, $email]);
                $dupFound = false;
                while ($row = $stmt->fetch()) {
                    if ((isset($row['id_col']) && strcasecmp($row['id_col'], $faculty_id) === 0) || strcasecmp($row['username'], $username) === 0 || strcasecmp($row['email'], $email) === 0) { $dupFound = true; break; }
                }

                if (!$dupFound) {
                    $pdo1->beginTransaction();
                    if ($hasFacultyIdCol) {
                        $stmt = $pdo1->prepare("INSERT INTO `faculty_register` (faculty_id, username, password, full_name, email, phone, gender, date_of_birth, age, address, office) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute([$faculty_id, $username, $passwordHash, ($full_name!==''?$full_name:null), $email, ($phone!==''?$phone:null), ($gender!==''?$gender:null), ($date_of_birth!==''?$date_of_birth:null), $age, ($address!==''?$address:null), ($office!==''?$office:null)]);
                    } else {
                        $stmt = $pdo1->prepare("INSERT INTO `faculty_register` (instructor_id, username, password, full_name, email, phone, gender, date_of_birth, age, address, office) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        $stmt->execute([$faculty_id, $username, $passwordHash, ($full_name!==''?$full_name:null), $email, ($phone!==''?$phone:null), ($gender!==''?$gender:null), ($date_of_birth!==''?$date_of_birth:null), $age, ($address!==''?$address:null), ($office!==''?$office:null)]);
                    }
                    $pdo1->commit();
                }
            }
        } catch (Throwable $e1) {
            if (isset($pdo1) && $pdo1 instanceof PDO && $pdo1->inTransaction()) $pdo1->rollBack();
            error_log('process_faculty.php - optional legacy insert failed: ' . $e1->getMessage());
            // continue; do not block
        }
    }

    header('Location: logins.php?registration=success');
    exit();

} catch (Throwable $e) {
    if (isset($pdo1) && $pdo1 instanceof PDO && $pdo1->inTransaction()) $pdo1->rollBack();
    error_log('process_faculty.php - DB error: ' . $e->getMessage());
    keep_old_inputs();
    back_with('error=database_error');
}