<?php
// update_scan_mode.php - Updates the scan mode config file
header('Content-Type: application/json');

require_once 'logic/config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['scan_mode'])) {
    $scan_mode = $_POST['scan_mode'];
    
    // Validate scan mode
    $valid_modes = ['single', 'half_day', 'full_day'];
    if (!in_array($scan_mode, $valid_modes)) {
        echo json_encode(['success' => false, 'message' => 'Invalid scan mode']);
        exit;
    }
    
    // Update the config file
    $result = file_put_contents(SCAN_MODE_FILE, $scan_mode);
    
    if ($result !== false) {
        echo json_encode(['success' => true, 'message' => 'Scan mode updated', 'scan_mode' => $scan_mode]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to write to config file']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
}
?>