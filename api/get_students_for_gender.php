<?php
header('Content-Type: application/json');
require_once '../database.php'; // Adjust path as needed

$section = $_GET['section'] ?? '';
$course = $_GET['course'] ?? '';
$gender = $_GET['gender'] ?? '';
$search = $_GET['search'] ?? '';

$query = "SELECT id, student_id, rfid, fullname, course, section, sex FROM rfid_tb WHERE 1=1";
$params = [];

if ($section) {
    $query .= " AND section = ?";
    $params[] = $section;
}
if ($course) {
    $query .= " AND course = ?";
    $params[] = $course;
}
if ($gender) {
    $query .= " AND sex = ?";
    $params[] = $gender;
}
if ($search) {
    $query .= " AND (student_id LIKE ? OR fullname LIKE ? OR rfid LIKE ?)";
    $like = "%$search%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$query .= " ORDER BY fullname ASC";

$stmt = $conn->prepare($query);
if (!empty($params)) {
    $types = str_repeat('s', count($params));
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

$students = [];
while ($row = $result->fetch_assoc()) {
    $students[] = $row;
}

echo json_encode($students);
?>