<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'database.php';

$student_id = trim($_GET["id"] ?? $_GET["user_id"] ?? "");
if ($student_id === "") die("Missing id (use ?id=STUDENT_ID)");

$stmt = $conn->prepare("
  SELECT photo_url, photo_id
  FROM user_photos
  WHERE id = ?
  ORDER BY photo_id DESC
  LIMIT 1
");
$stmt->bind_param("s", $student_id);
$stmt->execute();
$res = $stmt->get_result();
$row = $res->fetch_assoc();
$stmt->close();

if (!$row) die("No photo found for: " . htmlspecialchars($student_id));

$photo_url = $row["photo_url"];
?>
<!doctype html>
<html>
<head><meta charset="utf-8"><title>View Photo</title></head>
<body style="font-family:Arial;padding:20px;">
  <center><img src="<?= htmlspecialchars($photo_url) ?>" style="max-width:400px;border:1px solid #ccc;border-radius:8px;"></center>
</body>
</html>