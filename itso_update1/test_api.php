<?php
// test_api.php
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h2>Testing get_students.php</h2>";

// Get the raw output from get_students.php
$url = 'http://essu-scanner.free.nf/api/get_students.php';
$response = file_get_contents($url);

echo "<h3>Raw Response:</h3>";
echo "<pre>" . htmlspecialchars($response) . "</pre>";

echo "<h3>First 200 characters:</h3>";
echo "<pre>" . htmlspecialchars(substr($response, 0, 200)) . "</pre>";

// Check if it's valid JSON
$data = json_decode($response, true);
if (json_last_error() === JSON_ERROR_NONE) {
    echo "<h3 style='color:green'>✓ Valid JSON</h3>";
    echo "Number of students: " . count($data);
} else {
    echo "<h3 style='color:red'>✗ Invalid JSON: " . json_last_error_msg() . "</h3>";
}
?>