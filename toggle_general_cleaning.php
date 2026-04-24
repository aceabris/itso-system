<?php
session_start();
require_once 'logic/config.php';

header('Content-Type: application/json');

$user_role = $_SESSION['user_role'] ?? $_SESSION['user_type'] ?? '';
if (!in_array($user_role, ['admin', 'officer'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

$active = ($_POST['active'] ?? '0') === '1';
$result = setGeneralCleaningActive($active);

echo json_encode($result);
?>
