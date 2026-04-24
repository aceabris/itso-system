<?php
/**
 * Get dropdown options for courses and sections
 */

// Enable error reporting for debugging (remove in production)
error_reporting(E_ALL);
ini_set('display_errors', 0); // Don't display errors, we'll return them in JSON

// Set JSON header first
header('Content-Type: application/json; charset=utf-8');

// Check if database.php exists
if (!file_exists(__DIR__ . '/database.php')) {
    echo json_encode(['success' => false, 'error' => 'Database configuration file not found']);
    exit;
}

require_once __DIR__ . '/database.php';

// Check if database connection exists
if (!isset($conn) || !$conn) {
    echo json_encode(['success' => false, 'error' => 'Database connection failed']);
    exit;
}

if (!isset($_GET['type'])) {
    echo json_encode(['success' => false, 'error' => 'No type specified']);
    exit;
}

$type = $_GET['type'];
$options = [];

try {
    if ($type === 'courses') {
        $sql = "SELECT DISTINCT course FROM rfid_tb WHERE course IS NOT NULL AND course != '' ORDER BY course ASC";
        $result = mysqli_query($conn, $sql);
        
        if (!$result) {
            throw new Exception('Query failed: ' . mysqli_error($conn));
        }
        
        while ($row = mysqli_fetch_assoc($result)) {
            if (!empty($row['course'])) {
                $options[] = htmlspecialchars($row['course'], ENT_QUOTES, 'UTF-8');
            }
        }
        mysqli_free_result($result);
        
    } elseif ($type === 'sections') {
        $sql = "SELECT DISTINCT section FROM rfid_tb WHERE section IS NOT NULL AND section != '' ORDER BY section ASC";
        $result = mysqli_query($conn, $sql);
        
        if (!$result) {
            throw new Exception('Query failed: ' . mysqli_error($conn));
        }
        
        while ($row = mysqli_fetch_assoc($result)) {
            if (!empty($row['section'])) {
                $options[] = htmlspecialchars($row['section'], ENT_QUOTES, 'UTF-8');
            }
        }
        mysqli_free_result($result);
        
    } else {
        echo json_encode(['success' => false, 'error' => 'Invalid type. Use "courses" or "sections"']);
        exit;
    }
    
    echo json_encode(['success' => true, 'options' => $options]);
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

// Close connection if using mysqli
if (isset($conn) && $conn) {
    mysqli_close($conn);
}
?>