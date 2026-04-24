<?php
// api/get_sections.php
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
    $query = "SELECT DISTINCT section FROM rfid_tb WHERE section != '' AND section IS NOT NULL ORDER BY section";
    $result = $conn->query($query);
    
    $sections = [];
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $sections[] = $row['section'];
        }
    }
    
    echo json_encode($sections);
    
} catch(Exception $e) {
    echo json_encode([]);
}
?>