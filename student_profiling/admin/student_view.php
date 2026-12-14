<?php
require_once dirname(__DIR__) . '/config.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: admin_login.php');
    exit();
}

$studentId = $_GET['student_id'] ?? '';
if ($studentId === '') {
    header('Location: students_management.php');
    exit();
}

$stmt = $pdo1->prepare('SELECT * FROM students WHERE student_id = ? LIMIT 1');
$stmt->execute([$studentId]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    header('Location: students_management.php');
    exit();
}

function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
// Fragment mode for modal embedding
$fragment = isset($_GET['fragment']);
if ($fragment) {
    ?>
    <div class="card">
      <div class="row">
        <img class="avatar" src="../uploads/<?php echo h($student['profile_picture']); ?>" alt="Profile">
        <div>
          <h2 style="margin:0 0 8px;"><?php echo h($student['full_name']); ?></h2>
          <div><span class="label">Student ID:</span> <span class="value"><?php echo h($student['student_id']); ?></span></div>
          <div><span class="label">Email:</span> <span class="value"><?php echo h($student['email']); ?></span></div>
          <div><span class="label">Course ID:</span> <span class="value"><?php echo h($student['course_id']); ?></span></div>
          <div><span class="label">Year Level:</span> <span class="value"><?php echo h($student['yearlevel']); ?></span></div>
          <div><span class="label">Section:</span> <span class="value"><?php echo h($student['section']); ?></span></div>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="grid">
        <div><span class="label">Gender:</span> <span class="value"><?php echo h($student['gender']); ?></span></div>
        <div><span class="label">Phone:</span> <span class="value"><?php echo h($student['phone']); ?></span></div>
        <div><span class="label">Date of Birth:</span> <span class="value"><?php echo h($student['date_of_birth']); ?></span></div>
        <div><span class="label">Age:</span> <span class="value"><?php echo h($student['age']); ?></span></div>
        <div style="grid-column:1 / -1"><span class="label">Address:</span> <span class="value"><?php echo nl2br(h($student['address'])); ?></span></div>
        <div><span class="label">Enrollment Date:</span> <span class="value"><?php echo h($student['enrollment_date']); ?></span></div>
        <div><span class="label">Email Verified:</span> <span class="value"><?php echo (int)$student['email_verified'] === 1 ? 'Yes' : 'No'; ?></span></div>
        <div><span class="label">Verified At:</span> <span class="value"><?php echo h($student['verified_at']); ?></span></div>
      </div>
    </div>

    <div class="card" style="display:flex; gap:10px;">
      <form method="POST" action="send_student_code.php" style="display:inline">
        <input type="hidden" name="student_id" value="<?php echo h($student['student_id']); ?>">
        <button type="submit" class="btn-primary">Send Verification Code</button>
      </form>
    </div>
    <?php
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Student Profile View</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
  <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>
  <div class="admin-container">
    <div class="main-content" style="width:100%;">
      <div class="card" style="display:flex; justify-content:space-between; align-items:center;">
        <h1 style="margin:0; font-size:1.4rem; color:#333;">Student Profile</h1>
        <div style="display:flex; gap:10px; align-items:center;">
          <a href="admin_dashboard.php" class="btn-secondary">Back to Dashboard</a>
          <a href="students_management.php" class="btn-secondary">Back to Students</a>
        </div>
      </div>
      <div class="card">
        <div class="row">
          <img class="avatar" src="../uploads/<?php echo h($student['profile_picture']); ?>" alt="Profile">
          <div>
            <h2 style="margin:0 0 8px;"><?php echo h($student['full_name']); ?></h2>
            <div><span class="label">Student ID:</span> <span class="value"><?php echo h($student['student_id']); ?></span></div>
            <div><span class="label">Email:</span> <span class="value"><?php echo h($student['email']); ?></span></div>
            <div><span class="label">Course ID:</span> <span class="value"><?php echo h($student['course_id']); ?></span></div>
            <div><span class="label">Year Level:</span> <span class="value"><?php echo h($student['yearlevel']); ?></span></div>
            <div><span class="label">Section:</span> <span class="value"><?php echo h($student['section']); ?></span></div>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="grid">
          <div><span class="label">Gender:</span> <span class="value"><?php echo h($student['gender']); ?></span></div>
          <div><span class="label">Phone:</span> <span class="value"><?php echo h($student['phone']); ?></span></div>
          <div><span class="label">Date of Birth:</span> <span class="value"><?php echo h($student['date_of_birth']); ?></span></div>
          <div><span class="label">Age:</span> <span class="value"><?php echo h($student['age']); ?></span></div>
          <div style="grid-column:1 / -1"><span class="label">Address:</span> <span class="value"><?php echo nl2br(h($student['address'])); ?></span></div>
          <div><span class="label">Enrollment Date:</span> <span class="value"><?php echo h($student['enrollment_date']); ?></span></div>
          <div><span class="label">Email Verified:</span> <span class="value"><?php echo (int)$student['email_verified'] === 1 ? 'Yes' : 'No'; ?></span></div>
          <div><span class="label">Verified At:</span> <span class="value"><?php echo h($student['verified_at']); ?></span></div>
        </div>
      </div>

      <div class="card" style="display:flex; gap:10px;">
        <a href="admin_dashboard.php" class="btn-secondary">Back to Dashboard</a>
        <form method="POST" action="send_student_code.php" style="display:inline">
          <input type="hidden" name="student_id" value="<?php echo h($student['student_id']); ?>">
          <button type="submit" class="btn-primary">Send Verification Code</button>
        </form>
      </div>
    </div>
  </div>
</body>
</html>