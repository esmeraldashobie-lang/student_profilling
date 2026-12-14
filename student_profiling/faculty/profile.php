<?php
// profile.php — Instructor profile view & edit (GET + POST)
require_once '../config.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();

// AUTH: only instructors allowed
if (empty($_SESSION['instructor_id'])) {
    header('Location: logins.php');
    exit();
}

$instructorId = $_SESSION['instructor_id'];

// Use the correct instructor table name
$instructorTable = 'instructor';

// Load list of programs for select box
$programs = [];
try {
    $stmt = $pdo1->query("SELECT id, program FROM program ORDER BY program");
    $programs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    // ignore for now — we'll show program name as-is if join fails
}

// Handle POST (update profile)
$flash = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Collect & sanitize incoming values
    $full_name     = trim($_POST['full_name'] ?? '');
    $email         = trim($_POST['email'] ?? '');
    $phone         = trim($_POST['phone'] ?? '');
    $address       = trim($_POST['address'] ?? '');
    $date_of_birth = $_POST['date_of_birth'] ?? null;
    $age           = $_POST['age'] !== '' ? (int)$_POST['age'] : null;
    $gender        = $_POST['gender'] ?? null;
    $program_id    = isset($_POST['program_id']) && $_POST['program_id'] !== '' ? (int)$_POST['program_id'] : null;
    $academic_rank = trim($_POST['academic_rank'] ?? '');

    // basic validation
    if ($full_name === '' || $email === '') {
        $_SESSION['flash'] = ['type' => 'error', 'text' => 'Name and email are required.'];
        header('Location: profile.php');
        exit();
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $_SESSION['flash'] = ['type' => 'error', 'text' => 'Please enter a valid email address.'];
        header('Location: profile.php');
        exit();
    }

    try {
        $pdo1->beginTransaction();

        // If program_id chosen, optionally validate it exists
        if ($program_id !== null) {
            $stmt = $pdo1->prepare("SELECT 1 FROM program WHERE id = ? LIMIT 1");
            $stmt->execute([$program_id]);
            if (!$stmt->fetchColumn()) {
                $program_id = null; // drop invalid program
            }
        }

        // Update statement (only updating allowed fields)
        $stmt = $pdo1->prepare("
            UPDATE `$instructorTable` SET
                full_name = ?, email = ?, phone = ?, address = ?, date_of_birth = ?, age = ?, gender = ?, program_id = ?, academic_rank = ?
            WHERE instructor_id = ?
        ");
        $stmt->execute([
            $full_name, $email, $phone, $address, $date_of_birth, $age, $gender,
            $program_id, $academic_rank, $instructorId
        ]);

        // Handle optional profile picture upload
        if (!empty($_FILES['profile_picture']['name']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
            $tmp  = $_FILES['profile_picture']['tmp_name'];
            $size = (int)($_FILES['profile_picture']['size'] ?? 0);

            // 2 MB cap
            if ($size > 0 && $size <= 2 * 1024 * 1024) {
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
                    // create safe filename
                    $filename = preg_replace('/[^A-Za-z0-9_\-]/', '_', $instructorId) . '.' . $ext;
                    $target   = __DIR__ . "/uploads/$filename";
                    if (!is_dir(dirname($target))) mkdir(dirname($target), 0775, true);
                    if (move_uploaded_file($tmp, $target)) {
                        $stmt = $pdo1->prepare("UPDATE `$instructorTable` SET profile_picture = ? WHERE instructor_id = ?");
                        $stmt->execute([$filename, $instructorId]);
                    }
                }
            }
        }

        $pdo1->commit();
        $_SESSION['flash'] = ['type' => 'success', 'text' => 'Profile updated successfully.'];
        // reload to avoid post-resubmit
        header('Location: profile.php');
        exit();

    } catch (Throwable $e) {
        if ($pdo1->inTransaction()) $pdo1->rollBack();
        error_log("profile.php update error: " . $e->getMessage());
        $_SESSION['flash'] = ['type' => 'error', 'text' => 'Failed to update profile.'];
        header('Location: profile.php');
        exit();
    }
}

// Load instructor fresh for display
$stmt = $pdo1->prepare("
    SELECT i.*, p.program AS program_name
    FROM `$instructorTable` i
    LEFT JOIN program p ON p.id = i.program_id
    WHERE i.instructor_id = ?
    LIMIT 1
");
$stmt->execute([$instructorId]);
$instructor = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$instructor) {
    // weird — force logout if instructor row vanished
    header('Location: logouts.php');
    exit();
}

// flash message (one-time)
if (!empty($_SESSION['flash'])) {
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
}
$hasPhoto = !empty($instructor['profile_picture']);
$programText = $instructor['program_name'] ?? ($instructor['program_id'] ?? '—');

?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>My Profile</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link rel="stylesheet" href="register.css">
  <style>
    /* small inline styling so it looks OK without external CSS */
    .container{max-width:900px;margin:24px auto;padding:20px;border:1px solid #eee;border-radius:8px;background:#fff}
    .two-col{display:flex;gap:20px;flex-wrap:wrap}
    .left{flex:0 0 240px}
    .right{flex:1}
    img.profile{width:200px;height:200px;border-radius:50%;object-fit:cover;border:4px solid #f0f0f0}
    .flash.success{background:#e6ffed;padding:10px;border-left:4px solid #28a745;margin-bottom:10px}
    .flash.error{background:#ffecec;padding:10px;border-left:4px solid #e74a3b;margin-bottom:10px}
    label{display:block;margin:10px 0;font-weight:600}
    input,textarea,select{width:100%;padding:8px;border:1px solid #ccc;border-radius:4px}
    button.btn{background:#0b5ed7;color:#fff;padding:10px 14px;border:none;border-radius:5px;cursor:pointer}
  </style>
</head>
<body>
  <div class="container">
    <h1>My Profile</h1>
    <?php if (!empty($flash)): ?>
      <div class="flash <?=htmlspecialchars($flash['type'])?>"><?=htmlspecialchars($flash['text'])?></div>
    <?php endif; ?>

    <div class="two-col">
      <div class="left">
        <?php if ($hasPhoto): ?>
          <img src="uploads/<?=htmlspecialchars($instructor['profile_picture'])?>?t=<?=time()?>" alt="photo" class="profile">
        <?php else: ?>
          <div style="width:200px;height:200px;border-radius:50%;background:#f2f2f2;display:flex;align-items:center;justify-content:center;font-size:64px;color:#999">
            <?=htmlspecialchars(strtoupper(substr($instructor['full_name'] ?? $instructor['username'], 0, 1)))?>
          </div>
        <?php endif; ?>
        <p style="margin-top:10px"><strong>ID:</strong> <?=htmlspecialchars($instructor['instructor_id'])?></p>
        <p><strong>Program:</strong> <?=htmlspecialchars($programText)?></p>
        <p><strong>Rank:</strong> <?=htmlspecialchars($instructor['academic_rank'] ?? '—')?></p>
        <p><a href="dashboard.php">Back to Dashboard</a></p>
      </div>

      <div class="right">
        <form method="POST" enctype="multipart/form-data" id="profileForm">
          <label>Full name
            <input name="full_name" type="text" required value="<?=htmlspecialchars($instructor['full_name'] ?? '')?>">
          </label>

          <label>Email
            <input name="email" type="email" required value="<?=htmlspecialchars($instructor['email'] ?? '')?>">
          </label>

          <label>Phone
            <input name="phone" type="text" value="<?=htmlspecialchars($instructor['phone'] ?? '')?>">
          </label>

          <label>Date of birth
            <input name="date_of_birth" type="date" value="<?=htmlspecialchars($instructor['date_of_birth'] ?? '')?>">
          </label>

          <label>Age
            <input name="age" type="number" value="<?=htmlspecialchars($instructor['age'] ?? '')?>">
          </label>

          <label>Gender
            <select name="gender">
              <option value="">Select</option>
              <option value="Male" <?=($instructor['gender'] ?? '') === 'Male' ? 'selected' : ''?>>Male</option>
              <option value="Female" <?=($instructor['gender'] ?? '') === 'Female' ? 'selected' : ''?>>Female</option>
              <option value="Other" <?=($instructor['gender'] ?? '') === 'Other' ? 'selected' : ''?>>Other</option>
            </select>
          </label>

          <label>Address
            <textarea name="address"><?=htmlspecialchars($instructor['address'] ?? '')?></textarea>
          </label>

          <label>Program
            <select name="program_id">
              <option value="">(none)</option>
              <?php foreach ($programs as $pr): ?>
                <option value="<?= (int)$pr['id'] ?>" <?= isset($instructor['program_id']) && (int)$instructor['program_id'] === (int)$pr['id'] ? 'selected' : '' ?>>
                  <?=htmlspecialchars($pr['program'])?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>

          <label>Academic Rank
            <select name="academic_rank">
              <option value="">Select rank</option>
              <option value="Permanent" <?=($instructor['academic_rank'] ?? '') === 'Permanent' ? 'selected' : ''?>>Permanent</option>
              <option value="Contractual" <?=($instructor['academic_rank'] ?? '') === 'Contractual' ? 'selected' : ''?>>Contractual</option>
              <option value="Part-time" <?=($instructor['academic_rank'] ?? '') === 'Part-time' ? 'selected' : ''?>>Part-time</option>
            </select>
          </label>

          <label>Profile picture (optional) — max 2 MB
            <input name="profile_picture" type="file" accept="image/*">
          </label>

          <div style="margin-top:10px">
            <button class="btn" type="submit">Save changes</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</body>
</html>