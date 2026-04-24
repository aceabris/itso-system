<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'database.php'; // must provide $conn (mysqli)

header('Content-Type: text/plain');

if (!isset($conn) || $conn->connect_error) {
  http_response_code(500);
  die("DB connection failed: " . ($conn->connect_error ?? 'no $conn'));
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
  echo "OK - endpoint ready. Send POST with: id, photo_url, public_id(optional)";
  exit;
}

$raw = file_get_contents("php://input");
$data = json_decode($raw, true);

$student_id = trim(($data['id'] ?? $data['user_id'] ?? $_POST['id'] ?? $_POST['user_id'] ?? ''));
$photo_url  = trim(($data['photo_url'] ?? $_POST['photo_url'] ?? ''));
$public_id  = trim(($data['public_id'] ?? $_POST['public_id'] ?? ''));

if ($student_id === "" || $photo_url === "") {
  http_response_code(400);
  die("Missing fields. RAW=" . $raw);
}

$stmt = $conn->prepare("INSERT INTO user_photos (id, photo_url, public_id) VALUES (?, ?, ?)");
if (!$stmt) {
  http_response_code(500);
  die("Prepare failed: " . $conn->error);
}

$stmt->bind_param("sss", $student_id, $photo_url, $public_id);

if (!$stmt->execute()) {
  http_response_code(500);
  die("Execute failed: " . $stmt->error);
}

echo "OK";