<?php
// Simple test file - no HTML at all
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Try to include database
require_once 'database.php';

// Query the database
$query = "SELECT id, student_id, fullname, sex FROM rfid_tb LIMIT 5";
$result = $conn->query($query);

$students = [];
while($row = $result->fetch_assoc()) {
    $students[] = $row;
}

// Output as JSON
header('Content-Type: application/json');
echo json_encode($students);
?>