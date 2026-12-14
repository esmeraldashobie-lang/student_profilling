<?php
require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/includes/email.php';
if (empty($_SESSION['admin_id'])) { header('Location: ../admin_login.php'); exit(); }

// Detect AJAX/fragment requests
$isFragment = (isset($_GET['fragment']) && $_GET['fragment'] == '1') || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

$selected_student = $_GET['student_id'] ?? null;
$selected_date = $_GET['request_date'] ?? null;

// Handle delete clearance requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_clearances'])) {
    $student_id = $_POST['student_id'] ?? '';
    $request_date = $_POST['request_date'] ?? '';
    if ($student_id && $request_date) {
        // Schema no longer uses admin_id filter
        $stmt = $pdo2->prepare("DELETE FROM clearances WHERE student_id = ? AND DATE(created_at) = ?");
        $stmt->execute([$student_id, $request_date]);
    if ($isFragment) { echo 'OK'; exit(); }
    header("Location: clearance.php");
    exit();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_clearances'])) {
    $student_id = $_POST['student_id'] ?? '';
    $actions = $_POST['actions'] ?? [];
    $request_date = $_POST['request_date'] ?? '';

    if ($student_id && $request_date) {
        // Fetch student email and name
        $stmt = $pdo1->prepare("SELECT email, full_name FROM students WHERE student_id = ?");
        $stmt->execute([$student_id]);
        $student = $stmt->fetch();
        $email = $student['email'] ?? '';
        $student_name = $student['full_name'] ?? 'Student';

        $messages = [];
        foreach ($actions as $item_type => $action) {
            // Validate action value
            $valid_statuses = ['approve' => 'Approved', 'decline' => 'Rejected'];
            if (!array_key_exists($action, $valid_statuses)) {
                continue; // Skip invalid actions
            }
            $status = $valid_statuses[$action];
            if ($action === 'approve') {
                $messages[] = "Your $item_type has been approved.";
            } elseif ($action === 'decline') {
                $messages[] = "Your $item_type clearance request has been rejected.";
            }

            // Fetch admin username for approved_by
            $adminStmt = $pdo1->prepare("SELECT username FROM admins WHERE id = ?");
            $adminStmt->execute([$_SESSION['admin_id']]);
            $admin = $adminStmt->fetch();
            $approvedBy = $admin ? $admin['username'] : 'Unknown';

            $stmt = $pdo2->prepare("
                UPDATE clearances SET status = ?, compliance_status = ?, approved_by = ?, approved_at = NOW(), updated_at = NOW()
                WHERE id = (
                    SELECT id FROM (
                        SELECT id FROM clearances
                        WHERE student_id = ? AND item_type = ? AND (admin_id IS NULL OR admin_id = ?)
                        ORDER BY created_at DESC
                        LIMIT 1
                    ) AS subquery
                )
            ");
            $success = $stmt->execute([$status, $compliance_status, $approvedBy, $student_id, $item_type, $_SESSION['admin_id']]);
            if (!$success) {
                error_log("Failed to update clearance status for student_id=$student_id, item_type=$item_type, status=$status");
            }
        }

        if (!empty($messages) && $email) {
            $subject = "Clearance Status Update";
            $htmlBody = nl2br(htmlspecialchars("Dear $student_name,\n\nYour clearance status has been updated:\n\n" . implode("\n\n", $messages) . "\n\nBest regards,\nClearance System"));
            $textBody = "Dear $student_name,\n\nYour clearance status has been updated:\n\n" . implode("\n\n", $messages) . "\n\nBest regards,\nClearance System";
            sendEmail($email, $student_name, $subject, $htmlBody, $textBody);
        }

    if ($isFragment) { echo 'OK'; exit(); }
    header("Location: " . $_SERVER['PHP_SELF'] . "?student_id=$student_id&request_date=$request_date");
    exit();
    }
}

// Fetch grouped clearances by student and request date
// First, get all clearances from student_clearance database
$stmt = $pdo2->prepare("
  SELECT
    student_id,
    item_type,
    status,
    remarks,
    compliance_status,
    created_at,
    admin_id
  FROM clearances
  ORDER BY created_at DESC
");
$stmt->execute();
$clearances = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Group clearances by student and date
$clearance_groups = [];
foreach ($clearances as $clearance) {
    $key = $clearance['student_id'] . '_' . date('Y-m-d', strtotime($clearance['created_at']));
    
    if (!isset($clearance_groups[$key])) {
        $clearance_groups[$key] = [
            'student_id' => $clearance['student_id'],
            'request_date' => date('Y-m-d', strtotime($clearance['created_at'])),
            'item_types' => [],
            'earliest_created_at' => $clearance['created_at'],
            'clearances' => []
        ];
    }
    
    $clearance_groups[$key]['item_types'][] = $clearance['item_type'];
    $clearance_groups[$key]['clearances'][] = $clearance;
    
    if (strtotime($clearance['created_at']) < strtotime($clearance_groups[$key]['earliest_created_at'])) {
        $clearance_groups[$key]['earliest_created_at'] = $clearance['created_at'];
    }
}

// Get student information from student_profilling database
$student_ids = array_unique(array_column($clearance_groups, 'student_id'));
if (!empty($student_ids)) {
    $placeholders = str_repeat('?,', count($student_ids) - 1) . '?';
    $stmt = $pdo1->prepare("SELECT student_id, full_name FROM students WHERE student_id IN ($placeholders)");
    $stmt->execute($student_ids);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Create a lookup array for student names
    $student_lookup = [];
    foreach ($students as $student) {
        $student_lookup[$student['student_id']] = $student['full_name'];
    }
    
    // Add student names to clearance groups
    foreach ($clearance_groups as $key => $group) {
        $student_name = $student_lookup[$group['student_id']] ?? 'Unknown Student';
        $clearance_groups[$key]['full_name'] = $student_name;
        $clearance_groups[$key]['item_types'] = implode(', ', array_unique($group['item_types']));
    }
}

// Convert to array and sort by earliest_created_at
$clearance_groups = array_values($clearance_groups);
usort($clearance_groups, function($a, $b) {
    return strtotime($b['earliest_created_at']) - strtotime($a['earliest_created_at']);
});

$student_detail = null;
if ($selected_student && $selected_date) {
  // DEBUG: Output received values
  echo '<div style="background:#ffeeba;color:#856404;padding:10px;border-radius:6px;margin-bottom:10px;font-size:15px;">';
  echo '<b>DEBUG:</b> student_id = ' . htmlspecialchars($selected_student) . ', request_date = ' . htmlspecialchars($selected_date) . '<br>';
  // Fetch student details from student_profilling database
  $stmt = $pdo1->prepare("
    SELECT
      s.*,
      co.name AS course_name,
      co.code AS course_code
    FROM students s
    LEFT JOIN courses co ON co.id = s.course_id
    WHERE s.student_id = ?
  ");
  $stmt->execute([$selected_student]);
  $student_info = $stmt->fetch(PDO::FETCH_ASSOC);
  // Fetch clearances for the specific date from student_clearance database
  $stmt2 = $pdo2->prepare("
    SELECT
      item_type,
      status,
      remarks,
      compliance_status
    FROM clearances
    WHERE student_id = ? AND DATE(created_at) = ? AND (admin_id IS NULL OR admin_id = ?)
    ORDER BY item_type
  ");
  $stmt2->execute([$selected_student, $selected_date, $_SESSION['admin_id']]);
  $clearances = $stmt2->fetchAll(PDO::FETCH_ASSOC);
  echo 'Clearances found for detail view: <b>' . count($clearances) . '</b><br>';
  if (count($clearances) > 0) {
    echo 'First clearance item_type: ' . htmlspecialchars($clearances[0]['item_type']) . '<br>';
  }
  if ($student_info) {
    echo '</div>';
    $student_detail = [
      'student_id' => $student_info['student_id'],
      'full_name' => $student_info['full_name'],
      'email' => $student_info['email'],
      'course_name' => $student_info['course_name'],
      'course_code' => $student_info['course_code'],
      'phone' => $student_info['phone'] ?? '',
      'letter' => $clearances[0]['remarks'] ?? '', // Assuming same for all
      'items' => array_map(function($clearance) {
        return [
          'item_type' => $clearance['item_type'],
          'status' => $clearance['status']
        ];
      }, $clearances)
    ];
  } else if (count($clearances) > 0) {
    echo '<b>Warning:</b> No student found for this student_id. Showing clearance details only.';
    echo '</div>';
    $student_detail = [
      'student_id' => htmlspecialchars($selected_student),
      'full_name' => 'Unknown Student',
      'email' => '',
      'course_name' => '',
      'course_code' => '',
      'phone' => '',
      'letter' => $clearances[0]['remarks'] ?? '',
      'items' => array_map(function($clearance) {
        return [
          'item_type' => $clearance['item_type'],
          'status' => $clearance['status'],
          'compliance_status' => $clearance['compliance_status']
        ];
      }, $clearances)
    ];
  } else {
    echo 'No student found for this student_id and no clearances for this date.';
    echo '</div>';
  }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Clearance</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<style>
  body {
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
      margin: 20px;
      background-color: #f4f6f8;
      color: #333;
  }
  table {
      width: 100%;
      border-collapse: separate;
      border-spacing: 0 10px;
  }
  th, td {
      padding: 12px 15px;
      text-align: left;
      vertical-align: middle;
  }
  th {
      background-color: #e9ecef;
      color: #495057;
      font-weight: 600;
      border: none;
      border-radius: 8px 8px 0 0;
  }
  tbody tr {
      background: #fff;
      box-shadow: 0 1px 3px rgba(0,0,0,0.1);
      border-radius: 8px;
      transition: background-color 0.3s ease;
  }
  tbody tr:hover {
      background-color: #f1f3f5;
  }
  td {
      border: none;
  }
  .letter {
      border: 1px solid #ccc;
      padding: 15px;
      background: #f9f9f9;
      margin-bottom: 20px;
      white-space: pre-wrap;
      border-radius: 8px;
      box-shadow: 0 1px 3px rgba(0,0,0,0.1);
  }
  button, input[type="submit"] {
      background: linear-gradient(135deg, #667eea, #764ba2);
      border: none;
      color: white;
      padding: 10px 18px;
      border-radius: 6px;
      font-weight: 600;
      cursor: pointer;
      transition: background 0.3s ease;
  }
  button:hover, input[type="submit"]:hover {
      background: linear-gradient(135deg, #5a6edb, #653f9e);
  }
  select {
      padding: 8px 12px;
      border-radius: 6px;
      border: 1px solid #ccc;
      font-size: 14px;
      transition: border-color 0.3s ease;
  }
  select:focus {
      border-color: #667eea;
      outline: none;
      box-shadow: 0 0 5px rgba(102,126,234,0.5);
  }
  a {
      color: #667eea;
      text-decoration: none;
      font-weight: 600;
  }
  a:hover {
      text-decoration: underline;
  }
</style>
<body>
<h1>Clearance Requests</h1>

<?php if ($student_detail): ?>
  <!-- Detail View -->
  <p><a href="clearance.php">← Back to List</a></p>
  <h2>Student Information</h2>
  <?php if (!empty($student_detail['profile_picture']) && is_file(__DIR__ . '/../uploads/' . $student_detail['profile_picture'])): ?>
    <img src="<?= '../uploads/' . htmlspecialchars($student_detail['profile_picture']) ?>" alt="Profile Picture" style="width:150px; height:150px; border-radius: 50%; object-fit: cover; margin-bottom: 15px;">
  <?php endif; ?>
    <p><strong>Student ID:</strong> <?=htmlspecialchars($student_detail['student_id'])?></p>
    <p><strong>Name:</strong> <?=htmlspecialchars($student_detail['full_name'])?></p>
    <p><strong>Course:</strong> <?=htmlspecialchars($student_detail['course_code'] ?? '')?> <?=htmlspecialchars($student_detail['course_name'] ?? '')?></p>
    <p><strong>Email:</strong> <?=htmlspecialchars($student_detail['email'])?></p>
    <p><strong>Phone:</strong> <?=htmlspecialchars($student_detail['phone'] ?? '—')?></p>

  <h3>Clearance Request Letter</h3>
  <div class="letter">
    <?=htmlspecialchars($student_detail['letter'])?>
  </div>

  <h3>Requested Items</h3>
  <ul>
    <?php foreach ($student_detail['items'] as $item): ?>
          <li><?=htmlspecialchars($item['item_type'])?> - Status: 
            <?php if (!empty($item['status'])): ?>
              <?php if ($item['status'] === 'Approved'): ?>
                <span style="background-color: #d1e7dd; color: #0f5132; font-weight: 700; padding: 2px 8px; border-radius: 4px;">
                  <?=htmlspecialchars($item['status'])?>
                </span>
              <?php elseif ($item['status'] === 'Declined'): ?>
                <span style="background-color: #f8d7da; color: #842029; font-weight: 700; padding: 2px 8px; border-radius: 4px;">
                  <?=htmlspecialchars($item['status'])?>
                </span>
              <?php elseif ($item['status'] === 'Hold'): ?>
                <span style="color: orange;">
                  <?=htmlspecialchars($item['status'])?>
                </span>
              <?php else: ?>
                <span style="color: black;">
                  <?=htmlspecialchars($item['status'])?>
                </span>
              <?php endif; ?>
            <?php else: ?>
              -
            <?php endif; ?>
            <?php if (!empty($item['compliance_status'])): ?>
              (<?php
                $compliance = htmlspecialchars($item['compliance_status']);
                if ($item['status'] === 'Approved') {
                    // Make "hereby" green in compliance message
                    $compliance = preg_replace('/(hereby)/i', '<span style="color: green; font-weight: 700;">$1</span>', $compliance);
                }
                if ($item['status'] === 'Declined') {
                    // Make "declined" word red and bold in compliance message
                    $compliance = preg_replace('/(declined)/i', '<span style="color: red; font-weight: 700;">$1</span>', $compliance);
                }
                echo $compliance;
              ?>)
            <?php endif; ?>
          </li>
    <?php endforeach; ?>
  </ul>

  <h3>Actions</h3>
  <form method="POST">
    <input type="hidden" name="student_id" value="<?=htmlspecialchars($student_detail['student_id'])?>">
    <input type="hidden" name="request_date" value="<?=htmlspecialchars($selected_date)?>">
    <table style="width:100%; border-collapse: collapse;">
      <thead>
        <tr style="background-color: #f2f2f2;">
          <th style="border: 1px solid #ddd; padding: 8px;">Item</th>
          <th style="border: 1px solid #ddd; padding: 8px;">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($student_detail['items'] as $item): ?>
        <tr>
          <td style="border: 1px solid #ddd; padding: 8px;"><?=htmlspecialchars($item['item_type'])?></td>
          <td style="border: 1px solid #ddd; padding: 8px;">
          <select name="actions[<?=htmlspecialchars($item['item_type'])?>]">
            <option value="">No Change</option>
            <option value="approve">Approve</option>
            <option value="decline">Decline</option>
          </select>
          </td>
          <td style="border: 1px solid #ddd; padding: 8px;">
            <!-- Removed textarea for reasons as decline option is removed -->
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </style>
    </head>
  </form>

  <!-- Removed Reason (if Decline) column and related textarea as decline option is removed -->

<?php else: ?>
  <!-- List View -->
  <input type="text" id="searchInput" placeholder="Search by student name or course..." style="margin-bottom: 12px; padding: 8px; width: 100%; max-width: 400px; border-radius: 6px; border: 1px solid #ccc; font-size: 14px;">
  <table border="1" cellpadding="6" cellspacing="0" style="width:100%" id="clearanceTable">
  <thead>
      <tr>
        <th>Student Name</th>
        <th>Requested Items</th>
        <th>Request Date</th>
        <th>Actions</th>
      </tr>
  </thead>
    <tbody>
      <?php if (empty($clearance_groups)): ?>
      <tr><td colspan="4">No clearance requests.</td></tr>
      <?php else: ?>
        <?php foreach ($clearance_groups as $group): ?>
        <tr>
          <td><?=htmlspecialchars($group['full_name'])?></td>
          <td><?=htmlspecialchars($group['item_types'])?> <?=htmlspecialchars($group['course_code'] ?? '')?> <?=htmlspecialchars($group['course_name'] ?? '')?></td>
          <td><?=htmlspecialchars($group['request_date'])?></td>
          <td>
            <form method="get" action="clearance.php" style="margin:0;display:inline;">
              <input type="hidden" name="student_id" value="<?=htmlspecialchars($group['student_id'])?>">
              <input type="hidden" name="request_date" value="<?=htmlspecialchars($group['request_date'])?>">
              <button type="submit" style="background:#667eea;color:white;border:none;padding:6px 14px;border-radius:4px;cursor:pointer;font-weight:600;">Manage</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
</table>
<?php endif; ?>

<script>
document.getElementById('searchInput').addEventListener('keyup', function() {
    const filter = this.value.toLowerCase();
    const rows = document.querySelectorAll('#clearanceTable tbody tr');
    rows.forEach(row => {
        const studentName = row.cells[0].textContent.toLowerCase();
        const course = row.cells[1].textContent.toLowerCase();
        const nameParts = studentName.split(' ');
        const courseParts = course.split(' ');
        const nameMatch = nameParts.some(part => part.includes(filter));
        const courseMatch = courseParts.some(part => part.includes(filter));
        if (nameMatch || courseMatch) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
});
</script>

<p style="margin-top:12px"><a href="admin_dashboard.php">Back to Admin Dashboard</a></p>
</body>
</html>
