<?php
// test_api_debug.php
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h2>Testing API Endpoints</h2>";

// Test get_students.php
echo "<h3>1. Testing get_students.php</h3>";
$url = "http://" . $_SERVER['HTTP_HOST'] . dirname($_SERVER['SCRIPT_NAME']) . "/api/get_students.php";
echo "URL: $url<br>";

$response = file_get_contents($url);
echo "<pre>Raw Response:\n" . htmlspecialchars($response) . "</pre>";

// Check if it's valid JSON
$data = json_decode($response, true);
if (json_last_error() === JSON_ERROR_NONE) {
    echo "✅ Valid JSON response<br>";
    echo "Number of students: " . count($data) . "<br>";
} else {
    echo "❌ Invalid JSON: " . json_last_error_msg() . "<br>";
}

// Test database connection
echo "<h3>2. Testing Database Connection</h3>";
require_once 'database.php';
if (isset($conn) && $conn->ping()) {
    echo "✅ Database connected successfully<br>";
    
    // Check if table exists
    $result = $conn->query("SHOW TABLES LIKE 'rfid_tb'");
    if ($result->num_rows > 0) {
        echo "✅ rfid_tb table exists<br>";
        
        // Check columns
        $result = $conn->query("DESCRIBE rfid_tb");
        echo "<table border='1'>";
        echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th></tr>";
        while ($row = $result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . $row['Field'] . "</td>";
            echo "<td>" . $row['Type'] . "</td>";
            echo "<td>" . $row['Null'] . "</td>";
            echo "<td>" . $row['Key'] . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "❌ rfid_tb table does not exist<br>";
    }
} else {
    echo "❌ Database connection failed<br>";
}
?>