<?php
session_start();
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

include("../db.php");
include("../clearance_db.php");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $course_code = trim($_POST['course_code']);
    $course_name = trim($_POST['course_name']);

    if (empty($course_code) || empty($course_name)) {
        echo json_encode(['success' => false, 'message' => 'Course code and name are required.']);
        exit();
    }

    // Check if course code already exists
    $stmt = $conn->prepare("SELECT id FROM courses WHERE code = ?");
    $stmt->bind_param("s", $course_code);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'Course code already exists.']);
        exit();
    }

    // Insert new course
    $stmt = $conn->prepare("INSERT INTO courses (id, code, name) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $course_code, $course_code, $course_name);

    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Course added successfully.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to add course.']);
    }

    $stmt->close();
    $conn->close();
    exit();
}
?>