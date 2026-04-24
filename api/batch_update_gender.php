<?php
header('Content-Type: application/json');
require_once '../database.php';

$data = json_decode(file_get_contents('php://input'), true);
$studentIds = $data['student_ids'] ?? [];
$newGender = $data['new_gender'] ?? '';

if (empty($studentIds) || !$newGender) {
    echo json_encode(['success' => false, 'message' => 'Missing required data']);
    exit;
}

if (!in_array($newGender, ['M', 'F'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid gender value']);
    exit;
}

$placeholders = implode(',', array_fill(0, count($studentIds), '?'));
$query = "UPDATE rfid_tb SET sex = ? WHERE id IN ($placeholders)";

$stmt = $conn->prepare($query);
$types = 's' . str_repeat('i', count($studentIds));
$params = array_merge([$newGender], $studentIds);
$stmt->bind_param($types, ...$params);

if ($stmt->execute()) {
    echo json_encode(['success' => true, 'updated_count' => $stmt->affected_rows]);
} else {
    echo json_encode(['success' => false, 'message' => 'Update failed: ' . $conn->error]);
}
?>