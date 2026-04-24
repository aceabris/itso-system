<?php
// api/batch_update_section.php
error_reporting(E_ALL);
ini_set('display_errors', 1);

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

require_once '../database.php';

// Get and log the input
$input = json_decode(file_get_contents('php://input'), true);

// Return debug info to see what's being received
if (!isset($input['student_ids']) || empty($input['student_ids'])) {
    echo json_encode([
        'error' => 'No students selected',
        'debug' => [
            'received_data' => $input,
            'student_ids_exists' => isset($input['student_ids']),
            'student_ids_empty' => empty($input['student_ids'])
        ]
    ]);
    exit();
}

if (!isset($input['new_section']) || empty($input['new_section'])) {
    echo json_encode([
        'error' => 'New section is required',
        'debug' => ['new_section' => $input['new_section'] ?? 'not set']
    ]);
    exit();
}

$studentIds = $input['student_ids'];
$newSection = $input['new_section'];
$newCourse = isset($input['new_course']) && !empty($input['new_course']) ? $input['new_course'] : null;
$synced = isset($input['synced']) ? (int)$input['synced'] : 0;

// Debug: First, check if these IDs exist in the database
$placeholders = implode(',', array_fill(0, count($studentIds), '?'));
$check_sql = "SELECT id FROM rfid_tb WHERE id IN ($placeholders)";
$check_stmt = $conn->prepare($check_sql);
$check_types = str_repeat("s", count($studentIds));
$check_stmt->bind_param($check_types, ...$studentIds);
$check_stmt->execute();
$check_result = $check_stmt->get_result();

$existing_ids = [];
while ($row = $check_result->fetch_assoc()) {
    $existing_ids[] = $row['id'];
}

$missing_ids = array_diff($studentIds, $existing_ids);

$conn->begin_transaction();

try {
    if ($newCourse) {
        $sql = "UPDATE rfid_tb SET section = ?, course = ?, synced = ? WHERE id IN (" . implode(',', array_fill(0, count($studentIds), '?')) . ")";
        $params = array_merge([$newSection, $newCourse, $synced], $studentIds);
        $types = "ssi" . str_repeat("s", count($studentIds));
    } else {
        $sql = "UPDATE rfid_tb SET section = ?, synced = ? WHERE id IN (" . implode(',', array_fill(0, count($studentIds), '?')) . ")";
        $params = array_merge([$newSection, $synced], $studentIds);
        $types = "si" . str_repeat("s", count($studentIds));
    }
    
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception("Prepare failed: " . $conn->error);
    }
    
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $updatedCount = $stmt->affected_rows;
    
    $conn->commit();
    
    // Also get a sample of what the IDs look like in the database
    $sample_sql = "SELECT id FROM rfid_tb LIMIT 3";
    $sample_result = $conn->query($sample_sql);
    $sample_ids = [];
    while ($row = $sample_result->fetch_assoc()) {
        $sample_ids[] = $row['id'];
    }
    
    echo json_encode([
        'success' => true,
        'message' => "Successfully updated $updatedCount student(s) to section: $newSection",
        'debug' => [
            'sent_ids' => $studentIds,
            'existing_ids_found' => $existing_ids,
            'missing_ids' => $missing_ids,
            'sample_db_ids' => $sample_ids,
            'sql' => $sql,
            'student_count' => count($studentIds),
            'updated_count' => $updatedCount
        ]
    ]);
    
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode([
        'error' => $e->getMessage(),
        'debug' => ['sql' => $sql ?? 'not prepared']
    ]);
}
?>