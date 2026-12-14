<?php
session_start();
if (!isset($_SESSION['admin_id'])) {
    header("Location: admin_login.php");
    exit();
}

include("../db.php");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $course_id = trim($_POST['course_id']);

    if (empty($course_id)) {
        echo json_encode(['success' => false, 'message' => 'Course ID is required.']);
        exit();
    }

    // Delete course (foreign key will set course_id to NULL for students)
    $stmt = $conn->prepare("DELETE FROM courses WHERE id = ?");
    $stmt->bind_param("s", $course_id);

    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Course deleted successfully.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to delete course.']);
    }

    $stmt->close();
    $conn->close();
    exit();
}
?>