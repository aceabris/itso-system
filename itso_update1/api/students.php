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

// Get parameters
$section = isset($_GET['section']) ? $_GET['section'] : '';
$course = isset($_GET['course']) ? $_GET['course'] : '';
$search = isset($_GET['search']) ? $_GET['search'] : '';

// Build query - removed phone and synced columns
$sql = "SELECT id, rfid, snames, course, section FROM rfid_tb WHERE 1=1";
$params = [];
$types = "";

if (!empty($section)) {
    $sql .= " AND section = ?";
    $params[] = $section;
    $types .= "s";
}

if (!empty($course)) {
    $sql .= " AND course = ?";
    $params[] = $course;
    $types .= "s";
}

if (!empty($search)) {
    $sql .= " AND (snames LIKE ? OR rfid LIKE ? OR id LIKE ?)";
    $searchTerm = "%$search%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $types .= "sss";
}

$sql .= " ORDER BY snames ASC";

// Execute query
if (empty($params)) {
    $result = $conn->query($sql);
    $students = [];
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $students[] = $row;
        }
    }
    ob_clean();
    echo json_encode($students);
} else {
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        $students = [];
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $students[] = $row;
            }
        }
        ob_clean();
        echo json_encode($students);
        $stmt->close();
    } else {
        ob_clean();
        echo json_encode(['error' => 'Failed to prepare statement']);
    }
}
ob_end_flush();
?>