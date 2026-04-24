<?php
error_reporting(0);
ini_set('display_errors', 0);
ob_start();

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

require_once '../database.php';

// Check if connection exists
if (!isset($conn) || !$conn) {
    ob_clean();
    echo json_encode(['error' => 'Database connection failed']);
    ob_end_flush();
    exit;
}

// Get distinct sections from rfid_tb
$sql = "SELECT DISTINCT section FROM rfid_tb WHERE section IS NOT NULL AND section != '' ORDER BY section ASC";
$result = $conn->query($sql);

$sections = [];
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $sections[] = $row['section'];
    }
}

ob_clean();
echo json_encode($sections);
ob_end_flush();
?>