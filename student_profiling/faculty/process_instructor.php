<?php
include '../config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: registers.php");
    exit();
}

function back_with(string $q) {
    // redirect back to the registration form
    header("Location: registers.php?$q");
    exit();
}

function keep_old_inputs(): void {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        @session_start();
    }
    $_SESSION['old'] = [
        'instructor_id' => trim($_POST['instructor_id'] ?? ''),
        'username'      => trim($_POST['username'] ?? ''),
        'full_name'     => trim($_POST['full_name'] ?? ''),
        'email'         => trim($_POST['email'] ?? ''),
        'phone'         => trim($_POST['phone'] ?? ''),
        'gender'        => $_POST['gender'] ?? '',
        'date_of_birth' => $_POST['date_of_birth'] ?? '',
        'age'           => $_POST['age'] ?? '',
        'address'       => trim($_POST['address'] ?? ''),
        'office'        => trim($_POST['office'] ?? ''),
        'program_id'    => $_POST['program_id'] ?? '',
        'academic_rank' => $_POST['academic_rank'] ?? ''
    ];
}

// --- Gather & validate inputs ---
$instructor_id = trim($_POST['instructor_id'] ?? '');
$username      = trim($_POST['username'] ?? '');
$password      = $_POST['password'] ?? '';
$confirm       = $_POST['confirm_password'] ?? '';
$full_name     = trim($_POST['full_name'] ?? '');
$email         = trim($_POST['email'] ?? '');
$phone         = trim($_POST['phone'] ?? '');
$gender        = $_POST['gender'] ?? '';
$date_of_birth = $_POST['date_of_birth'] ?? '';
$age           = $_POST['age'] !== '' ? (int)$_POST['age'] : null;
$address       = trim($_POST['address'] ?? '');
$office        = trim($_POST['office'] ?? '');
$program_id    = $_POST['program_id'] ?? '';
$academic_rank = $_POST['academic_rank'] ?? '';

// Required checks
if ($instructor_id === '' || $username === '' || $password === '' || $confirm === '' ||
    $full_name === '' || $email === '' || $gender === '' || $date_of_birth === '' ||
    $office === '' || $academic_rank === '') {
    keep_old_inputs();
    back_with("error=missing_required");
}
if ($program_id === '') {
    keep_old_inputs();
    back_with("error=missing_program_id");
}
if ($password !== $confirm) {
    keep_old_inputs();
    back_with("error=pw_mismatch");
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    keep_old_inputs();
    back_with("error=email_invalid");
}

$passwordHash = password_hash($password, PASSWORD_DEFAULT);

try {
    // Duplicate checks against faculty_register
    $stmt = $pdo1->prepare("SELECT instructor_id, username, email FROM `faculty_register` WHERE instructor_id = ? OR username = ? OR email = ?");
    $stmt->execute([$instructor_id, $username, $email]);
    while ($row = $stmt->fetch()) {
        if (strcasecmp($row['instructor_id'], $instructor_id) === 0) {
            keep_old_inputs();
            back_with("error=id_exists");
        }
        if (strcasecmp($row['username'], $username) === 0) {
            keep_old_inputs();
            back_with("error=username_exists");
        }
        if (strcasecmp($row['email'], $email) === 0) {
            keep_old_inputs();
            back_with("error=email_exists");
        }
    }

    // Begin transaction
    $pdo1->beginTransaction();

    // Insert faculty member into faculty_register
    $stmt = $pdo1->prepare(
        "INSERT INTO `faculty_register`
        (instructor_id, username, password, full_name, email, phone, gender, date_of_birth, age, address, office, program_id, academic_rank)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );

    $stmt->execute([
        $instructor_id, $username, $passwordHash, $full_name, $email,
        $phone, $gender, $date_of_birth, $age, $address, $office, $program_id, $academic_rank
    ]);

    // Profile picture upload (optional)
    if (!empty($_FILES['profile_picture']['name']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
        $tmp  = $_FILES['profile_picture']['tmp_name'];
        $size = (int)($_FILES['profile_picture']['size'] ?? 0);

        if ($size > 0 && $size <= 5 * 1024 * 1024) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = $finfo->file($tmp) ?: '';
            $map   = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/gif'  => 'gif',
                'image/webp' => 'webp'
            ];
            if (isset($map[$mime])) {
                $ext      = $map[$mime];
                $filename = $instructor_id . '.' . $ext;
                $target   = __DIR__ . "/uploads/$filename";

                if (!is_dir(__DIR__ . "/uploads")) {
                    mkdir(__DIR__ . "/uploads", 0755, true);
                }

                if (move_uploaded_file($tmp, $target)) {
                    $stmt = $pdo1->prepare("UPDATE `faculty_register` SET profile_picture = ? WHERE instructor_id = ?");
                    $stmt->execute([$filename, $instructor_id]);
                }
            }
        }
    }

    $pdo1->commit();

    // Redirect to login
    header("Location: logins.php?registration=success");
    exit();

} catch (Throwable $e) {
    if ($pdo1->inTransaction()) $pdo1->rollBack();

    // log actual error for debugging
    error_log("process_instructor.php - DB error: " . $e->getMessage());

    // For debugging only: uncomment this line to show the real DB error in the browser
    // die("Database error: " . $e->getMessage());

    keep_old_inputs();
    back_with("error=database_error");
}