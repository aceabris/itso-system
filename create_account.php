<?php
// Start session
session_start();

// Include database
require_once 'database.php';

$error = '';
$success = '';

// Handle RFID lookup via AJAX
if (isset($_GET['ajax']) && $_GET['ajax'] == 'get_rfid_info') {
    header('Content-Type: application/json');
    
    if (isset($_GET['rfid'])) {
        $rfid = trim((string)($_GET['rfid'] ?? ''));
        
        // Check if RFID exists in rfid_tb
        $stmt = $conn->prepare("SELECT id, snames, course, section FROM rfid_tb WHERE rfid = ?");
        $stmt->bind_param("s", $rfid);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if (mysqli_num_rows($result) > 0) {
            $data = mysqli_fetch_assoc($result);
            $id_number = $data['id'];
            
            // Check if this ID is already registered and active in users table
            $check_user_stmt = $conn->prepare("SELECT user_id FROM users WHERE id = ? AND status = 'active'");
            $check_user_stmt->bind_param("s", $id_number);
            $check_user_stmt->execute();
            $user_result = $check_user_stmt->get_result();
            
            if (mysqli_num_rows($user_result) > 0) {
                // User exists and is active
                echo json_encode(['success' => false, 'message' => 'This student already has an active account']);
            } else {
                // Check if RFID is synced but user might be deleted or disabled
                $check_synced_stmt = $conn->prepare("SELECT synced FROM rfid_tb WHERE rfid = ?");
                $check_synced_stmt->bind_param("s", $rfid);
                $check_synced_stmt->execute();
                $synced_result = $check_synced_stmt->get_result();
                $synced_data = mysqli_fetch_assoc($synced_result);
                $check_synced_stmt->close();
                
                if ($synced_data['synced'] == 1) {
                    // RFID was synced but user is not active (deleted or disabled)
                    // Allow registration and update synced status
                    echo json_encode([
                        'success' => true, 
                        'data' => $data,
                        'message' => 'Previous account found but inactive. You can register again.'
                    ]);
                } else {
                    // New registration
                    echo json_encode(['success' => true, 'data' => $data]);
                }
            }
            $check_user_stmt->close();
        } else {
            echo json_encode(['success' => false, 'message' => 'RFID not found in database']);
        }
        $stmt->close();
    } else {
        echo json_encode(['success' => false, 'message' => 'No RFID provided']);
    }
    exit;
}

// Handle registration form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rfid = trim((string)($_POST['rfid'] ?? ''));
    $id_number = trim((string)($_POST['id_number'] ?? ''));
    $full_name = trim((string)($_POST['full_name'] ?? ''));
    $course = trim((string)($_POST['course'] ?? ''));
    $section = trim((string)($_POST['section'] ?? ''));
    $username = trim((string)($_POST['username'] ?? ''));
    $password = trim((string)($_POST['password'] ?? ''));
    $confirm_password = $_POST['confirm_password'];
    
    // Validation
    if (empty($rfid) || empty($id_number) || empty($username) || empty($password) || empty($confirm_password) || empty($full_name)) {
        $error = 'All fields are required';
    } elseif ($password !== $confirm_password) {
        $error = 'Passwords do not match';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters long';
    } else {
        // Check if username already exists OR if there's an ACTIVE user with this ID
        $check_stmt = $conn->prepare("SELECT user_id FROM users WHERE username = ? OR (id = ? AND status = 'active')");
        $check_stmt->bind_param("ss", $username, $id_number);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if (mysqli_num_rows($check_result) > 0) {
            $error = 'Username already exists or this student already has an active account';
        } else {
            // Start transaction
            mysqli_begin_transaction($conn);
            
            try {
                // Check if there's a deleted/disabled user with this ID
                $check_disabled_stmt = $conn->prepare("SELECT user_id FROM users WHERE id = ? AND status = 'disabled'");
                $check_disabled_stmt->bind_param("s", $id_number);
                $check_disabled_stmt->execute();
                $disabled_result = $check_disabled_stmt->get_result();
                
                if (mysqli_num_rows($disabled_result) > 0) {
                    // Update existing disabled user instead of creating new one
                    $disabled_data = mysqli_fetch_assoc($disabled_result);
                    $disabled_user_id = $disabled_data['user_id'];
                    
                    $update_user_stmt = $conn->prepare(
                        "UPDATE users SET username = ?, password = ?, full_name = ?, status = 'active', created_at = NOW() WHERE user_id = ?"
                    );
                    $update_user_stmt->bind_param("sssi", $username, $password, $full_name, $disabled_user_id);
                    
                    if (!$update_user_stmt->execute()) {
                        throw new Exception('Failed to update user account');
                    }
                    $update_user_stmt->close();
                } else {
                    // Insert new user
                    $insert_stmt = $conn->prepare(
                        "INSERT INTO users (id, username, password, role, full_name, status, created_at) VALUES (?, ?, ?, 'viewer', ?, 'active', NOW())"
                    );
                    $insert_stmt->bind_param("ssss", $id_number, $username, $password, $full_name);
                    
                    if (!$insert_stmt->execute()) {
                        throw new Exception('Failed to create user account');
                    }
                    $insert_stmt->close();
                }
                $check_disabled_stmt->close();
                
                // Update rfid_tb to mark as synced (set to 1 if not already)
                $update_rfid_stmt = $conn->prepare("UPDATE rfid_tb SET synced = 1 WHERE rfid = ?");
                $update_rfid_stmt->bind_param("s", $rfid);
                if (!$update_rfid_stmt->execute()) {
                    throw new Exception('Failed to update RFID status');
                }
                $update_rfid_stmt->close();
                
                // Commit transaction
                mysqli_commit($conn);
                
                $success = 'Registration successful! You can now login.';
                // Clear form data on success
                $_POST = array();
                
            } catch (Exception $e) {
                mysqli_rollback($conn);
                $error = 'Registration failed: ' . $e->getMessage();
            }
        }
        $check_stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Registration - ITSO</title>
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .register-container {
            max-width: 550px;
            width: 100%;
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            overflow: hidden;
            backdrop-filter: blur(10px);
            animation: fadeIn 0.5s ease;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .register-header {
            background: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%);
            padding: 30px 30px;
            text-align: center;
            border-bottom: 4px solid #ffd700;
        }

        .register-header img {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            border: 4px solid #ffd700;
            margin-bottom: 15px;
        }

        .register-header h1 {
            color: white;
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .register-header p {
            color: #ffd700;
            font-size: 14px;
            font-weight: 500;
        }

        .register-form {
            padding: 30px 30px;
        }

        /* RFID Scanner Section */
        .rfid-scanner-section {
            background: linear-gradient(135deg, #f6f8ff 0%, #f0f3ff 100%);
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 25px;
            border: 2px solid #667eea;
            position: relative;
            transition: all 0.3s ease;
        }

        .rfid-scanner-section.scanning {
            border-color: #48bb78;
            box-shadow: 0 0 20px rgba(72, 187, 120, 0.3);
            animation: pulse 1.5s ease infinite;
        }

        @keyframes pulse {
            0% {
                box-shadow: 0 0 0 0 rgba(72, 187, 120, 0.4);
            }
            70% {
                box-shadow: 0 0 0 10px rgba(72, 187, 120, 0);
            }
            100% {
                box-shadow: 0 0 0 0 rgba(72, 187, 120, 0);
            }
        }

        .rfid-scanner-section.error {
            border-color: #e53e3e;
            background: linear-gradient(135deg, #fff5f5 0%, #fed7d7 100%);
        }

        .rfid-header {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 15px;
        }

        .rfid-header i {
            font-size: 24px;
            color: #667eea;
            background: white;
            padding: 10px;
            border-radius: 12px;
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.2);
        }

        .rfid-header h3 {
            color: #2d3748;
            font-size: 18px;
            font-weight: 600;
        }

        .rfid-header span {
            color: #718096;
            font-size: 13px;
            font-weight: normal;
            margin-left: 5px;
        }

        .rfid-input-group {
            position: relative;
        }

        .rfid-input-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #4a5568;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .rfid-input-group label i {
            color: #667eea;
            margin-right: 5px;
        }

        .rfid-input-wrapper {
            position: relative;
        }

        .rfid-input-wrapper input {
            width: 100%;
            padding: 16px 20px 16px 50px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: 16px;
            transition: all 0.3s ease;
            font-family: 'Inter', sans-serif;
            background: white;
            letter-spacing: 1px;
        }

        .rfid-input-wrapper input:focus {
            border-color: #667eea;
            outline: none;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .rfid-input-wrapper .rfid-icon {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #a0aec0;
            font-size: 20px;
            transition: color 0.3s ease;
            z-index: 1;
        }

        .rfid-input-wrapper input:focus + .rfid-icon {
            color: #667eea;
        }

        .rfid-input-wrapper .scan-indicator {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            display: flex;
            align-items: center;
            gap: 8px;
            color: #718096;
            font-size: 13px;
            background: #f7fafc;
            padding: 5px 10px;
            border-radius: 20px;
            border: 1px solid #e2e8f0;
        }

        .rfid-input-wrapper .scan-indicator i {
            color: #48bb78;
            animation: blink 1s infinite;
        }

        @keyframes blink {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.3; }
        }

        .rfid-status {
            margin-top: 12px;
            padding: 12px 15px;
            border-radius: 10px;
            font-size: 14px;
            display: none;
            align-items: center;
            gap: 10px;
            animation: slideDown 0.3s ease;
        }

        .rfid-status.success {
            background: #d4edda;
            color: #155724;
            display: flex;
            border-left: 4px solid #28a745;
        }

        .rfid-status.error {
            background: #f8d7da;
            color: #721c24;
            display: flex;
            border-left: 4px solid #dc3545;
        }

        .rfid-status.info {
            background: #d1ecf1;
            color: #0c5460;
            display: flex;
            border-left: 4px solid #17a2b8;
        }

        .rfid-status i {
            font-size: 18px;
        }

        /* Auto-filled info section */
        .auto-fill-info {
            background: linear-gradient(135deg, #f0fff4 0%, #e6fffa 100%);
            border-radius: 12px;
            padding: 20px;
            margin: 20px 0 25px;
            border: 1px solid #9ae6b4;
            display: none;
            animation: slideDown 0.3s ease;
        }

        .auto-fill-info.show {
            display: block;
        }

        .info-header {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 15px;
            color: #22543d;
            font-size: 15px;
            font-weight: 600;
            padding-bottom: 10px;
            border-bottom: 1px dashed #9ae6b4;
        }

        .info-header i {
            color: #48bb78;
            font-size: 20px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
        }

        .info-item {
            background: white;
            padding: 12px 15px;
            border-radius: 10px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.05);
        }

        .info-label {
            font-size: 11px;
            color: #718096;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 5px;
        }

        .info-value {
            font-size: 15px;
            font-weight: 600;
            color: #2d3748;
            word-break: break-word;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #4a5568;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .form-group label i {
            color: #667eea;
            margin-right: 5px;
            width: 16px;
        }

        .form-group label .required {
            color: #e53e3e;
            margin-left: 3px;
        }

        .input-group {
            position: relative;
            display: flex;
            align-items: center;
        }

        .input-group .input-icon {
            position: absolute;
            left: 15px;
            color: #a0aec0;
            font-size: 16px;
            z-index: 1;
            transition: color 0.3s ease;
        }

        .input-group input {
            width: 100%;
            padding: 14px 20px 14px 45px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            font-size: 15px;
            transition: all 0.3s ease;
            font-family: 'Inter', sans-serif;
            background: white;
        }

        .input-group input:focus {
            border-color: #667eea;
            outline: none;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .input-group input:focus + .input-icon {
            color: #667eea;
        }

        .input-group input:disabled,
        .input-group input[readonly] {
            background: #f8fafc;
            color: #4a5568;
            cursor: not-allowed;
            border-color: #cbd5e0;
        }

        .input-group input[readonly] {
            background: #f0f4f8;
            border-color: #cbd5e0;
            color: #2d3748;
            font-weight: 500;
        }

        .input-hint {
            margin-top: 5px;
            font-size: 11px;
            color: #a0aec0;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .error-message {
            background: #f8d7da;
            color: #721c24;
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 14px;
            border-left: 4px solid #dc3545;
            animation: shake 0.3s ease;
        }

        .success-message {
            background: #d4edda;
            color: #155724;
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 14px;
            border-left: 4px solid #28a745;
            animation: slideDown 0.3s ease;
        }

        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-5px); }
            75% { transform: translateX(5px); }
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .password-strength {
            margin-top: 8px;
            height: 4px;
            background: #e2e8f0;
            border-radius: 2px;
            overflow: hidden;
        }

        .password-strength-bar {
            height: 100%;
            width: 0;
            transition: width 0.3s ease, background-color 0.3s ease;
        }

        .terms-group {
            margin: 20px 0;
        }

        .terms-checkbox {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .terms-checkbox input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
            accent-color: #667eea;
        }

        .terms-checkbox label {
            color: #4a5568;
            font-size: 14px;
            cursor: pointer;
        }

        .terms-checkbox a {
            color: #667eea;
            text-decoration: none;
            font-weight: 600;
        }

        .register-btn {
            width: 100%;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 16px;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            transition: all 0.3s ease;
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
            margin-top: 10px;
        }

        .register-btn:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 15px 30px rgba(102, 126, 234, 0.4);
        }

        .register-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            background: #cbd5e0;
        }

        .login-link-section {
            text-align: center;
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid #e2e8f0;
        }

        .login-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            color: #667eea;
            font-weight: 600;
            font-size: 15px;
            text-decoration: none;
            padding: 12px 24px;
            border-radius: 10px;
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.1), rgba(118, 75, 162, 0.1));
            transition: all 0.3s ease;
            border: 1px solid rgba(102, 126, 234, 0.2);
            width: 100%;
        }

        .login-link:hover {
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.2), rgba(118, 75, 162, 0.2));
            transform: translateY(-2px);
            border-color: #667eea;
        }

        .register-footer {
            text-align: center;
            margin-top: 20px;
        }

        .register-footer p {
            color: #718096;
            font-size: 12px;
        }

        .register-footer p i {
            color: #ffd700;
        }

        /* Form row for 2 columns */
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }

        /* Loading spinner */
        .loading-spinner {
            display: inline-block;
            width: 16px;
            height: 16px;
            border: 2px solid rgba(102, 126, 234, 0.3);
            border-radius: 50%;
            border-top-color: #667eea;
            animation: spin 0.6s linear infinite;
            margin-right: 8px;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        @media (max-width: 600px) {
            .form-row {
                grid-template-columns: 1fr;
                gap: 0;
            }
            
            .register-form {
                padding: 20px;
            }
            
            .info-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="register-container">
        <div class="register-header">
            <img src="itsologo.png" alt="ITSO Logo" onerror="this.src='https://via.placeholder.com/80'">
            <h1>Student Registration</h1>
            <p>Scan RFID card to auto-fill information</p>
        </div>
        
        <div class="register-form">
            <?php if ($error): ?>
                <div class="error-message">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="success-message">
                    <i class="fas fa-check-circle"></i>
                    <?php echo htmlspecialchars($success); ?>
                </div>
            <?php endif; ?>

            <!-- RFID Scanner Section -->
            <div class="rfid-scanner-section" id="rfidSection">
                <div class="rfid-header">
                    <i class="fas fa-rfid"></i>
                    <h3>RFID Card Scanner</h3>
                </div>
                
                <div class="rfid-input-group">
                    <label>
                        <i class="fas fa-id-card"></i>
                        Scan RFID Card
                    </label>
                    <div class="rfid-input-wrapper">
                        <i class="fas fa-rfid rfid-icon"></i>
                        <input type="text" 
                               id="rfid_input" 
                               placeholder="Tap or scan RFID card here..." 
                               autocomplete="off"
                               autofocus
                               value="">
                        <div class="scan-indicator">
                            <i class="fas fa-circle"></i>
                            <span>Ready to scan</span>
                        </div>
                    </div>
                    <div class="rfid-status" id="rfidStatus"></div>
                </div>
            </div>

            <!-- Auto-filled Information Display -->
            <div class="auto-fill-info" id="autoFillInfo">
                <div class="info-header">
                    <i class="fas fa-check-circle"></i>
                    <span>Student Information Retrieved</span>
                </div>
                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-label">Student ID</div>
                        <div class="info-value" id="display_id">-</div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Full Name</div>
                        <div class="info-value" id="display_name">-</div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Course</div>
                        <div class="info-value" id="display_course">-</div>
                    </div>
                    <div class="info-item">
                        <div class="info-label">Section</div>
                        <div class="info-value" id="display_section">-</div>
                    </div>
                </div>
            </div>

            <form method="POST" action="" id="registrationForm">
                <!-- Hidden RFID field -->
                <input type="hidden" name="rfid" id="rfid_hidden" value="">
                
                <!-- Auto-filled fields (readonly) -->
                <div class="form-group">
                    <label>
                        <i class="fas fa-id-card"></i>
                        ID Number <span class="required">*</span>
                    </label>
                    <div class="input-group">
                        <i class="fas fa-id-card input-icon"></i>
                        <input type="text" 
                               name="id_number" 
                               id="id_number" 
                               placeholder="Auto-filled" 
                               value=""
                               required
                               maxlength="15"
                               readonly>
                    </div>
                </div>

                <div class="form-group">
                    <label>
                        <i class="fas fa-user"></i>
                        Full Name <span class="required">*</span>
                    </label>
                    <div class="input-group">
                        <i class="fas fa-user input-icon"></i>
                        <input type="text" 
                               name="full_name" 
                               id="full_name" 
                               placeholder="Auto-filled" 
                               value=""
                               required
                               maxlength="100"
                               readonly>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>
                            <i class="fas fa-graduation-cap"></i>
                            Course
                        </label>
                        <div class="input-group">
                            <i class="fas fa-graduation-cap input-icon"></i>
                            <input type="text" 
                                   name="course" 
                                   id="course" 
                                   placeholder="Auto-filled" 
                                   value=""
                                   readonly>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>
                            <i class="fas fa-users"></i>
                            Section
                        </label>
                        <div class="input-group">
                            <i class="fas fa-users input-icon"></i>
                            <input type="text" 
                                   name="section" 
                                   id="section" 
                                   placeholder="Auto-filled" 
                                   value=""
                                   readonly>
                        </div>
                    </div>
                </div>

                <!-- User account fields -->
                <div class="form-group">
                    <label>
                        <i class="fas fa-user-circle"></i>
                        Username <span class="required">*</span>
                    </label>
                    <div class="input-group">
                        <i class="fas fa-user-circle input-icon"></i>
                        <input type="text" 
                               name="username" 
                               id="username" 
                               placeholder="Choose a username" 
                               value=""
                               required
                               maxlength="20">
                    </div>
                    <div class="input-hint">
                        <i class="fas fa-info-circle"></i>
                        Max 20 characters, unique username
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label>
                            <i class="fas fa-lock"></i>
                            Password <span class="required">*</span>
                        </label>
                        <div class="input-group">
                            <i class="fas fa-lock input-icon"></i>
                            <input type="password" 
                                   name="password" 
                                   id="password" 
                                   placeholder="Create password" 
                                   required
                                   minlength="6"
                                   maxlength="20">
                            <i class="fas fa-eye toggle-password" onclick="togglePassword('password')"></i>
                        </div>
                        <div class="password-strength">
                            <div class="password-strength-bar" id="passwordStrengthBar"></div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>
                            <i class="fas fa-lock"></i>
                            Confirm Password <span class="required">*</span>
                        </label>
                        <div class="input-group">
                            <i class="fas fa-lock input-icon"></i>
                            <input type="password" 
                                   name="confirm_password" 
                                   id="confirm_password" 
                                   placeholder="Confirm password" 
                                   required
                                   maxlength="20">
                            <i class="fas fa-eye toggle-password" onclick="togglePassword('confirm_password')"></i>
                        </div>
                        <div class="input-hint" id="passwordMatchHint">
                            <i class="fas fa-info-circle"></i>
                            Re-enter your password
                        </div>
                    </div>
                </div>

                <button type="submit" class="register-btn" id="submitBtn" disabled>
                    <i class="fas fa-user-plus"></i>
                    Create Account
                </button>
            </form>

            <div class="login-link-section">
                <a href="itso-login.php" class="login-link">
                    <i class="fas fa-arrow-left"></i>
                    Back to Login
                </a>
            </div>

            <div class="register-footer">
                <p><i class="fas fa-shield-alt"></i> ITSO Event Attendance System v1.0</p>
            </div>
        </div>
    </div>
    <script src="js/create_account.js"></script>
</body>
</html>
