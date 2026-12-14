<?php
session_start();
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}
include("../clearance_db.php");
include("../db.php");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $course_id = trim($_POST['course_id']);
    $course_code = trim($_POST['course_code']);
    $course_name = trim($_POST['course_name']);

    if (empty($course_id) || empty($course_code) || empty($course_name)) {
        echo json_encode(['success' => false, 'message' => 'All fields are required.']);
        exit();
    }

    // Check if the new course code already exists (excluding current course)
    $stmt = $conn->prepare("SELECT id FROM courses WHERE code = ? AND id != ?");
    $stmt->bind_param("ss", $course_code, $course_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'Course code already exists.']);
        exit();
    }

    // Update course
    $stmt = $conn->prepare("UPDATE courses SET code = ?, name = ? WHERE id = ?");
    $stmt->bind_param("sss", $course_code, $course_name, $course_id);

    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Course updated successfully.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update course.']);
    }

    $stmt->close();
    $conn->close();
    exit();
}
?>