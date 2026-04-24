<?php
session_start();
require_once 'database.php';

// Check if user is admin (add your admin check here)
// if (!isAdmin()) { header('Location: login.php'); exit; }

$message = '';

if (isset($_POST['free_rfid'])) {
    $rfid = trim((string)($_POST['rfid'] ?? ''));

    $stmt = $conn->prepare("UPDATE rfid_tb SET synced = 0 WHERE rfid = ?");
    $stmt->bind_param("s", $rfid);

    if ($stmt->execute()) {
        $message = '<div class="success-message">RFID card freed successfully!</div>';
    } else {
        $message = '<div class="error-message">Error freeing RFID card.</div>';
    }
    $stmt->close();
}

if (isset($_POST['free_by_id'])) {
    $id_number = trim((string)($_POST['id_number'] ?? ''));

    $stmt = $conn->prepare("UPDATE rfid_tb SET synced = 0 WHERE id = ?");
    $stmt->bind_param("s", $id_number);

    if ($stmt->execute()) {
        $message = '<div class="success-message">RFID card for student ID ' . $id_number . ' freed successfully!</div>';
    } else {
        $message = '<div class="error-message">Error freeing RFID card.</div>';
    }
    $stmt->close();
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Free RFID Cards</title>
    <style>
        body { font-family: Arial; padding: 20px; background: #f0f2f5; }
        .container { max-width: 600px; margin: 0 auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        h2 { color: #1a1a2e; margin-bottom: 20px; }
        .form-group { margin-bottom: 20px; }
        label { display: block; margin-bottom: 5px; font-weight: bold; }
        input[type="text"] { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 5px; }
        button { background: #667eea; color: white; padding: 12px 20px; border: none; border-radius: 5px; cursor: pointer; }
        button:hover { background: #5a67d8; }
        .success-message { background: #d4edda; color: #155724; padding: 10px; border-radius: 5px; margin-bottom: 20px; }
        .error-message { background: #f8d7da; color: #721c24; padding: 10px; border-radius: 5px; margin-bottom: 20px; }
        hr { margin: 30px 0; border: none; border-top: 1px solid #eee; }
    </style>
</head>
<body>
    <div class="container">
        <h2>Free RFID Card for Reuse</h2>
        
        <?php echo $message; ?>
        
        <form method="POST">
            <div class="form-group">
                <label>Free by RFID Number:</label>
                <input type="text" name="rfid" placeholder="Enter RFID number" required>
            </div>
            <button type="submit" name="free_rfid">Free RFID Card</button>
        </form>
        
        <hr>
        
        <form method="POST">
            <div class="form-group">
                <label>Free by Student ID Number:</label>
                <input type="text" name="id_number" placeholder="Enter Student ID" required>
            </div>
            <button type="submit" name="free_by_id">Free by Student ID</button>
        </form>
        
        <hr>
        
        <h3>Recently Used RFID Cards</h3>
        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                <th style="text-align: left; padding: 10px; border-bottom: 2px solid #ddd;">RFID</th>
                <th style="text-align: left; padding: 10px; border-bottom: 2px solid #ddd;">Student ID</th>
                <th style="text-align: left; padding: 10px; border-bottom: 2px solid #ddd;">Name</th>
                <th style="text-align: left; padding: 10px; border-bottom: 2px solid #ddd;">Status</th>
            </tr>
            <?php
            $stmt = $conn->prepare("SELECT * FROM rfid_tb WHERE synced = 1 ORDER BY created_at DESC LIMIT 10");
            $stmt->execute();
            $result = $stmt->get_result();
            
            while ($row = mysqli_fetch_assoc($result)) {
                echo "<tr>";
                echo "<td style='padding: 10px; border-bottom: 1px solid #ddd;'>" . $row['rfid'] . "</td>";
                echo "<td style='padding: 10px; border-bottom: 1px solid #ddd;'>" . $row['id'] . "</td>";
                echo "<td style='padding: 10px; border-bottom: 1px solid #ddd;'>" . $row['snames'] . "</td>";
                echo "<td style='padding: 10px; border-bottom: 1px solid #ddd;'><span style='color: #e53e3e;'>Synced</span></td>";
                echo "</tr>";
            }
            $stmt->close();
            ?>
        </table>
    </div>
</body>
</html>
