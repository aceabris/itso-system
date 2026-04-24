<?php
// api/get_courses.php
error_reporting(0);
ini_set('display_errors', 0);

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once '../database.php';

if (!isset($conn) || !$conn) {
    echo json_encode([]);
    exit();
}

try {
    $query = "SELECT DISTINCT course FROM rfid_tb WHERE course != '' AND course IS NOT NULL ORDER BY course";
    $result = $conn->query($query);
    
    $courses = [];
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $courses[] = $row['course'];
        }
    }
    
    echo json_encode($courses);
    
} catch(Exception $e) {
    echo json_encode([]);
}
?>