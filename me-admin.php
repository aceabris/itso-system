<?php
// Add error reporting at the VERY TOP
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Set timezone
date_default_timezone_set('Asia/Manila');

// Start session to persist login state on server side
session_start();

// Include database connection
require_once 'database.php';

function bindDynamicParams(mysqli_stmt $stmt, string $types, array &$values): void {
    if ($types === '') {
        return;
    }

    $refs = [];
    foreach ($values as $key => &$value) {
        $refs[$key] = &$value;
    }

    $stmt->bind_param($types, ...$refs);
}

// Initialize variables
$message = '';
$message_type = '';
$is_logged_in = isset($_SESSION['super_admin_logged_in']) && $_SESSION['super_admin_logged_in'] === true;

// Handle Login via AJAX or POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_action'])) {
    header('Content-Type: application/json');
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    $remember = isset($_POST['remember']) && $_POST['remember'] === 'true';
    
    if ($username === 'cubhiiexd' && $password === 'ihateDota2') {
        $_SESSION['super_admin_logged_in'] = true;
        if ($remember) {
            setcookie('super_admin_remember', 'true', time() + (86400 * 30), "/"); // 30 days
        }
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid username or password']);
    }
    exit;
}

// Handle Logout
if (isset($_GET['logout']) && $_GET['logout'] === 'true') {
    session_destroy();
    if (isset($_COOKIE['super_admin_remember'])) {
        setcookie('super_admin_remember', '', time() - 3600, "/");
    }
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

// Check if we should auto-login from cookie
if (!$is_logged_in && isset($_COOKIE['super_admin_remember'])) {
    $_SESSION['super_admin_logged_in'] = true;
    $is_logged_in = true;
}

// If not logged in, only show login form and don't process other actions
if (!$is_logged_in) {
    // Don't process any account management actions if not logged in
    $users = [];
    $stats = ['total' => 0, 'admin' => 0, 'officer' => 0, 'viewer' => 0];
    $total_pages = 0;
    $page = 1;
    $offset = 0;
} else {
    // Handle Create Account
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_account') {
        $username = trim((string)($_POST['username'] ?? ''));
        $password = trim((string)($_POST['password'] ?? ''));
        $full_name = trim((string)($_POST['full_name'] ?? ''));
        $role = trim((string)($_POST['role'] ?? ''));
        $status = isset($_POST['status']) ? trim((string)$_POST['status']) : 'active';
        $student_id = isset($_POST['student_id']) ? trim((string)$_POST['student_id']) : null;
        
        // Check if username already exists
        $check_stmt = $conn->prepare("SELECT user_id FROM users WHERE username = ?");
        $check_stmt->bind_param("s", $username);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows > 0) {
            $message = "Username already exists. Please choose another username.";
            $message_type = "error";
        } else {
            // Check if student_id is provided and unique when role is viewer (student)
            if ($role === 'viewer' && !empty($student_id)) {
                $check_student_stmt = $conn->prepare("SELECT user_id FROM users WHERE id = ?");
                $check_student_stmt->bind_param("s", $student_id);
                $check_student_stmt->execute();
                $check_student_result = $check_student_stmt->get_result();
                
                if ($check_student_result->num_rows > 0) {
                    $message = "Student ID already exists. Please check and try again.";
                    $message_type = "error";
                    $show_modal = true; // Keep modal open
                } else {
                    // Insert new user with student_id into the 'id' column
                    $insert_stmt = $conn->prepare(
                        "INSERT INTO users (username, password, role, full_name, status, id, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())"
                    );
                    $insert_stmt->bind_param("ssssss", $username, $password, $role, $full_name, $status, $student_id);

                    if ($insert_stmt->execute()) {
                        $message = "Student account created successfully!";
                        $message_type = "success";
                    } else {
                        $message = "Error creating account: " . $conn->error;
                        $message_type = "error";
                    }
                    $insert_stmt->close();
                }
                $check_student_stmt->close();
            } else {
                // Insert new user without student_id (id column will be NULL)
                $insert_stmt = $conn->prepare(
                    "INSERT INTO users (username, password, role, full_name, status, created_at) VALUES (?, ?, ?, ?, ?, NOW())"
                );
                $insert_stmt->bind_param("sssss", $username, $password, $role, $full_name, $status);

                if ($insert_stmt->execute()) {
                    $message = "Account created successfully!";
                    $message_type = "success";
                } else {
                    $message = "Error creating account: " . $conn->error;
                    $message_type = "error";
                }
                $insert_stmt->close();
            }
        }
        $check_stmt->close();
    }
    
    // Handle Delete Account
    if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
        $user_id = (int)$_GET['delete'];
        $delete_stmt = $conn->prepare("DELETE FROM users WHERE user_id = ?");
        $delete_stmt->bind_param("i", $user_id);

        if ($delete_stmt->execute()) {
            $message = "Account deleted successfully!";
            $message_type = "success";
        } else {
            $message = "Error deleting account: " . $conn->error;
            $message_type = "error";
        }
        $delete_stmt->close();
    }
    
    // Handle Update Account Status
    if (isset($_GET['toggle_status']) && is_numeric($_GET['toggle_status'])) {
        $user_id = (int)$_GET['toggle_status'];
        $status_stmt = $conn->prepare("UPDATE users SET status = IF(status = 'active', 'disabled', 'active') WHERE user_id = ?");
        $status_stmt->bind_param("i", $user_id);

        if ($status_stmt->execute()) {
            $message = "Account status updated successfully!";
            $message_type = "success";
        } else {
            $message = "Error updating status: " . $conn->error;
            $message_type = "error";
        }
        $status_stmt->close();
    }
    
    // Get search and filter parameters
    $search = isset($_GET['search']) ? trim((string)$_GET['search']) : '';
    $role_filter = isset($_GET['role']) ? trim((string)$_GET['role']) : '';
    $status_filter = isset($_GET['status']) ? trim((string)$_GET['status']) : '';
    
    // Pagination settings
    $limit = 10; // Number of accounts per page
    $page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
    $offset = ($page - 1) * $limit;
    
    // Build WHERE clause for search and filters
    $where_clauses = [];
    $filter_types = '';
    $filter_values = [];
    
    if (!empty($search)) {
        $where_clauses[] = "(full_name LIKE ? OR username LIKE ? OR id LIKE ?)";
        $search_like = '%' . $search . '%';
        $filter_types .= 'sss';
        $filter_values[] = $search_like;
        $filter_values[] = $search_like;
        $filter_values[] = $search_like;
    }
    
    if (!empty($role_filter)) {
        $where_clauses[] = "role = ?";
        $filter_types .= 's';
        $filter_values[] = $role_filter;
    }
    
    if (!empty($status_filter)) {
        $where_clauses[] = "status = ?";
        $filter_types .= 's';
        $filter_values[] = $status_filter;
    }
    
    $where_sql = !empty($where_clauses) ? "WHERE " . implode(" AND ", $where_clauses) : "";
    
    // Get total number of users for pagination (with filters)
    $count_sql = "SELECT COUNT(*) as total FROM users $where_sql";
    $count_stmt = $conn->prepare($count_sql);
    bindDynamicParams($count_stmt, $filter_types, $filter_values);
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    $total_users = $count_result->fetch_assoc()['total'];
    $total_pages = ceil($total_users / $limit);
    $count_stmt->close();
    
    // Get users for current page with pagination and filters
    $users = [];
    $stats = [
        'total' => 0,
        'admin' => 0,
        'officer' => 0,
        'viewer' => 0
    ];
    
    // Get stats counts (without pagination, but with filters)
    $stats_sql = "SELECT 
        COUNT(*) as total_count,
        SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) as admin_count,
        SUM(CASE WHEN role = 'officer' THEN 1 ELSE 0 END) as officer_count,
        SUM(CASE WHEN role = 'viewer' THEN 1 ELSE 0 END) as viewer_count
    FROM users $where_sql";
    $stats_stmt = $conn->prepare($stats_sql);
    bindDynamicParams($stats_stmt, $filter_types, $filter_values);
    $stats_stmt->execute();
    $stats_result = $stats_stmt->get_result();
    if ($stats_result && $row = $stats_result->fetch_assoc()) {
        $stats['total'] = $row['total_count'] ?? 0;
        $stats['admin'] = $row['admin_count'] ?? 0;
        $stats['officer'] = $row['officer_count'] ?? 0;
        $stats['viewer'] = $row['viewer_count'] ?? 0;
    }
    $stats_stmt->close();
    
    // Modified query to include id column with pagination and filters
    $users_sql = "SELECT user_id, username, full_name, role, status, id, created_at 
                  FROM users 
                  $where_sql
                  ORDER BY created_at DESC 
                  LIMIT ? OFFSET ?";
    $users_stmt = $conn->prepare($users_sql);
    $users_types = $filter_types . 'ii';
    $users_values = $filter_values;
    $users_values[] = $limit;
    $users_values[] = $offset;
    bindDynamicParams($users_stmt, $users_types, $users_values);
    $users_stmt->execute();
    $users_result = $users_stmt->get_result();
    
    if ($users_result && $users_result->num_rows > 0) {
        while ($row = $users_result->fetch_assoc()) {
            $users[] = $row;
        }
    }
    $users_stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="itsologo.png">
    <title>Super Admin Login | ITSO</title>
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        /* Hide containers initially to prevent flash */
        .login-container, .superadmin-container {
            display: none;
        }
        
        .login-container.visible {
            display: block;
        }
        
        .superadmin-container.visible {
            display: block;
        }
        
        /* Rest of your existing styles remain the same */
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

        .login-container {
            max-width: 420px;
            width: 100%;
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            overflow: hidden;
            backdrop-filter: blur(10px);
            animation: fadeIn 0.5s ease;
        }

        .superadmin-container {
            max-width: 1400px;
            width: 100%;
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            overflow: hidden;
            backdrop-filter: blur(10px);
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

        .login-header {
            background: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%);
            padding: 40px 30px;
            text-align: center;
            border-bottom: 4px solid #ffd700;
        }

        .login-header img {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            border: 4px solid #ffd700;
            margin-bottom: 20px;
        }

        .login-header h1 {
            color: white;
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .login-header p {
            color: #ffd700;
            font-size: 14px;
            font-weight: 500;
        }

        .login-form {
            padding: 40px 30px;
        }

        .form-group {
            margin-bottom: 25px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #4a5568;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .form-group label i {
            color: #667eea;
            margin-right: 5px;
        }

        .input-group {
            position: relative;
            display: flex;
            align-items: center;
            border-radius: 10px;
        }

        .input-group .input-icon {
            position: absolute;
            left: 15px;
            color: #a0aec0;
            font-size: 18px;
            z-index: 1;
        }

        .input-group input,
.input-group select {
    width: 100%;
    padding: 16px 20px 16px 50px;
    border: 2px solid #e2e8f0;
    border-radius: 12px;
    font-size: 16px;
    transition: all 0.3s ease;
    font-family: 'Inter', sans-serif;
    background: white;
}

        .input-group .toggle-password {
            position: absolute;
            right: 15px;
            color: #a0aec0;
            cursor: pointer;
            font-size: 18px;
            z-index: 1;
            transition: color 0.3s ease;
        }

        .input-group .toggle-password:hover {
            color: #667eea;
        }

        .input-group input:focus,
.input-group select:focus {
    border-color: #667eea;
    outline: none;
    box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
}

        .remember-forgot {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
        }

        .remember {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .remember input[type="checkbox"] {
            width: 18px;
            height: 18px;
            border-radius: 10px;
            cursor: pointer;
            accent-color: #667eea;
        }

        .remember label {
            color: #4a5568;
            font-size: 14px;
            cursor: pointer;
        }

        .forgot-link {
            color: #667eea;
            font-size: 14px;
            text-decoration: none;
            font-weight: 500;
        }

        .forgot-link:hover {
            text-decoration: underline;
        }

        .login-btn {
            width: 100%;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 16px;
            border: none;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            transition: all 0.3s ease;
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }

        .login-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 15px 30px rgba(102, 126, 234, 0.4);
        }

        .login-btn:active {
            transform: translateY(0);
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

        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-5px); }
            75% { transform: translateX(5px); }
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
            animation: slideIn 0.3s ease;
        }

        @keyframes slideIn {
            from {
                transform: translateX(-10px);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }

        .error-message i,
        .success-message i {
            font-size: 18px;
        }

        .login-footer {
            text-align: center;
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid #e2e8f0;
        }

        .login-footer p {
            color: #718096;
            font-size: 13px;
        }

        .login-footer p i {
            color: #ffd700;
        }

        /* Super Admin Dashboard Styles */
        .superadmin-header {
            background: linear-gradient(135deg, #1a1a2e 0%, #16213e 100%);
            padding: 25px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 4px solid #ffd700;
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .header-left img {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            border: 3px solid #ffd700;
        }

        .header-left h1 {
            color: white;
            font-size: 24px;
            font-weight: 700;
        }

        .header-left h1 span {
            color: #ffd700;
            font-size: 14px;
            display: block;
            font-weight: 400;
            margin-top: 5px;
        }

        .header-right {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .superadmin-badge {
            background: rgba(255, 215, 0, 0.2);
            color: #ffd700;
            padding: 8px 16px;
            border-radius: 50px;
            font-size: 14px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .logout-btn {
            background: linear-gradient(135deg, #ff416c, #ff4b2b);
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 50px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
        }

        .logout-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(255, 75, 43, 0.4);
        }

        .superadmin-content {
            padding: 30px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.05);
            display: flex;
            align-items: center;
            gap: 15px;
            transition: all 0.3s ease;
            border: 1px solid #e2e8f0;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }

        .stat-icon.admin {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
        }

        .stat-icon.officer {
            background: linear-gradient(135deg, #f093fb, #f5576c);
            color: white;
        }

        .stat-icon.viewer {
            background: linear-gradient(135deg, #4facfe, #00f2fe);
            color: white;
        }

        .stat-icon.total {
            background: linear-gradient(135deg, #43e97b, #38f9d7);
            color: white;
        }

        .stat-details h3 {
            font-size: 14px;
            color: #718096;
            font-weight: 500;
            margin-bottom: 5px;
        }

        .stat-details .stat-number {
            font-size: 28px;
            font-weight: 700;
            color: #2d3748;
        }

        .action-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            flex-wrap: wrap;
            gap: 15px;
        }

        .action-bar h2 {
            color: #2d3748;
            font-size: 22px;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .action-bar h2 i {
            color: #667eea;
        }

        .action-bar .showing-info {
            color: #718096;
            font-size: 14px;
            font-weight: 500;
        }

        .create-btn {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 14px 28px;
            border: none;
            border-radius: 12px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 10px;
            transition: all 0.3s ease;
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }

        .create-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 15px 30px rgba(102, 126, 234, 0.4);
        }

        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(5px);
            z-index: 1000;
            justify-content: center;
            align-items: center;
        }

        .modal-overlay.active {
            display: flex;
        }

        .create-modal {
            background: white;
            border-radius: 20px;
            width: 90%;
            max-width: 600px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            animation: modalSlideIn 0.3s ease;
        }

        @keyframes modalSlideIn {
            from {
                transform: translateY(-50px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .modal-header {
            padding: 25px 30px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-header h3 {
            font-size: 20px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .modal-close {
            background: rgba(255, 255, 255, 0.2);
            border: none;
            color: white;
            width: 35px;
            height: 35px;
            border-radius: 50%;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            transition: all 0.3s ease;
        }

        .modal-close:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: rotate(90deg);
        }

        .modal-body {
            padding: 30px;
        }
        
        .modal-body input,
.modal-body select {
    width: 100%;
    padding: 14px 16px;
    border: 2px solid #e2e8f0;
    border-radius: 12px;
    font-size: 14px;
    font-family: 'Inter', sans-serif;
    transition: all 0.3s ease;
}

.modal-body input:focus,
.modal-body select:focus {
    border-color: #667eea;
    outline: none;
    box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
}

.modal-body input[type="password"] {
    letter-spacing: 2px;
}

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }

        .student-id-field {
            display: none;
            animation: slideDown 0.3s ease;
        }

        .student-id-field.visible {
            display: block;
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

        .role-selection {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin: 20px 0;
        }

        .role-card {
            background: #f8f9fa;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            padding: 20px 15px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .role-card:hover {
            border-color: #667eea;
            transform: translateY(-2px);
        }

        .role-card.active {
            border-color: #667eea;
            background: linear-gradient(135deg, #667eea10, #764ba210);
        }

        .role-card i {
            font-size: 32px;
            margin-bottom: 10px;
        }

        .role-card.admin i { color: #667eea; }
        .role-card.officer i { color: #f093fb; }
        .role-card.viewer i { color: #4facfe; }

        .role-card h4 {
            font-size: 16px;
            font-weight: 600;
            color: #2d3748;
            margin-bottom: 5px;
        }

        .role-card p {
            font-size: 12px;
            color: #718096;
        }

        .permissions-list {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 20px;
            margin: 20px 0;
        }

        .permissions-list h4 {
            color: #2d3748;
            font-size: 16px;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .permission-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 0;
            border-bottom: 1px solid #e2e8f0;
        }

        .permission-item:last-child {
            border-bottom: none;
        }

        .permission-item i.fa-check-circle {
            color: #28a745;
        }

        .permission-item i.fa-times-circle {
            color: #dc3545;
        }

        .permission-item span {
            flex: 1;
            color: #4a5568;
            font-size: 14px;
        }

        .modal-footer {
            padding: 20px 30px;
            background: #f8f9fa;
            display: flex;
            justify-content: flex-end;
            gap: 15px;
            border-top: 1px solid #e2e8f0;
        }

        .modal-footer button {
            padding: 12px 25px;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .cancel-btn {
            background: white;
            border: 2px solid #e2e8f0;
            color: #718096;
        }

        .cancel-btn:hover {
            background: #f8f9fa;
            border-color: #cbd5e0;
        }

        .save-btn {
            background: linear-gradient(135deg, #667eea, #764ba2);
            border: none;
            color: white;
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.3);
        }

        .save-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.4);
        }

        .search-filter {
            display: flex;
            gap: 15px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }

        .search-box {
            flex: 1;
            min-width: 250px;
            position: relative;
        }

        .search-box i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #a0aec0;
        }

        .search-box input {
    width: 100%;
    padding: 14px 20px 14px 45px;
    border: 2px solid #e2e8f0;
    border-radius: 12px;
    font-size: 15px;
    font-family: 'Inter', sans-serif;
    transition: all 0.3s ease;
}
        .search-box input:focus {
    border-color: #667eea;
    outline: none;
    box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
}

        .filter-dropdown {
            min-width: 150px;
        }

        .filter-dropdown select {
    width: 100%;
    padding: 14px 20px;
    border: 2px solid #e2e8f0;
    border-radius: 12px;
    font-size: 15px;
    font-family: 'Inter', sans-serif;
    background: white;
    cursor: pointer;
    transition: all 0.3s ease;
}

.filter-dropdown select:focus {
    border-color: #667eea;
    outline: none;
    box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
}

        .clear-filters {
            background: #f8f9fa;
            border: 2px solid #e2e8f0;
            color: #4a5568;
            padding: 12px 24px;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
        }

        .clear-filters:hover {
            background: #e2e8f0;
            border-color: #cbd5e0;
        }

        .accounts-table-container {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.05);
            border: 1px solid #e2e8f0;
            margin-top: 20px;
        }

        .accounts-table {
            width: 100%;
            border-collapse: collapse;
        }

        .accounts-table th {
            background: #f8f9fa;
            padding: 18px 15px;
            text-align: left;
            font-weight: 600;
            color: #4a5568;
            font-size: 14px;
            border-bottom: 2px solid #e2e8f0;
        }

        .accounts-table td {
            padding: 18px 15px;
            border-bottom: 1px solid #e2e8f0;
            color: #2d3748;
            font-size: 14px;
        }

        .accounts-table tbody tr:hover {
            background: #f8f9fa;
        }

        .role-badge {
            padding: 6px 12px;
            border-radius: 50px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .role-badge.admin {
            background: linear-gradient(135deg, #667eea20, #764ba220);
            color: #667eea;
        }

        .role-badge.officer {
            background: linear-gradient(135deg, #f093fb20, #f5576c20);
            color: #f5576c;
        }

        .role-badge.viewer {
            background: linear-gradient(135deg, #4facfe20, #00f2fe20);
            color: #4facfe;
        }

        .status-badge {
            padding: 6px 12px;
            border-radius: 50px;
            font-size: 12px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .status-badge.active {
            background: #d4edda;
            color: #155724;
        }

        .status-badge.disabled {
            background: #f8d7da;
            color: #721c24;
        }

        .student-id-badge {
            background: #e2e8f0;
            color: #4a5568;
            padding: 4px 8px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .student-id-badge i {
            color: #667eea;
            font-size: 12px;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
        }

        .action-btn {
            width: 35px;
            height: 35px;
            border-radius: 8px;
            border: none;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            transition: all 0.3s ease;
            text-decoration: none;
        }

        .action-btn.toggle {
            background: #e2e8f0;
            color: #4a5568;
        }

        .action-btn.toggle:hover {
            background: #f093fb;
            color: white;
        }

        .action-btn.delete {
            background: #e2e8f0;
            color: #4a5568;
        }

        .action-btn.delete:hover {
            background: #ff416c;
            color: white;
        }

        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            margin-top: 25px;
            padding: 15px 0;
            flex-wrap: wrap;
        }

        .pagination-btn {
            padding: 10px 16px;
            border: 2px solid #e2e8f0;
            background: white;
            color: #4a5568;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
        }

        .pagination-btn:hover {
            border-color: #667eea;
            color: #667eea;
            transform: translateY(-2px);
        }

        .pagination-btn.active {
            background: linear-gradient(135deg, #667eea, #764ba2);
            border-color: #667eea;
            color: white;
        }

        .pagination-btn.disabled {
            opacity: 0.5;
            pointer-events: none;
            cursor: not-allowed;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            background: white;
            border-radius: 15px;
            border: 2px dashed #e2e8f0;
        }

        .empty-state i {
            font-size: 64px;
            color: #cbd5e0;
            margin-bottom: 20px;
        }

        .empty-state h3 {
            color: #2d3748;
            font-size: 20px;
            font-weight: 600;
            margin-bottom: 10px;
        }

        .empty-state p {
            color: #718096;
            font-size: 16px;
            margin-bottom: 25px;
        }

        .empty-state .create-first-btn {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 14px 28px;
            border: none;
            border-radius: 12px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            transition: all 0.3s ease;
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }

        .empty-state .create-first-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 15px 30px rgba(102, 126, 234, 0.4);
        }

        .access-matrix {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-top: 30px;
            border: 1px solid #e2e8f0;
        }

        .access-matrix h3 {
            color: #2d3748;
            font-size: 18px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .matrix-grid {
            display: grid;
            grid-template-columns: 200px repeat(3, 1fr);
            gap: 10px;
            overflow-x: auto;
        }

        .matrix-header {
            font-weight: 600;
            color: #4a5568;
            padding: 12px;
            background: #f8f9fa;
            border-radius: 8px;
        }

        .matrix-item {
            padding: 12px;
            text-align: center;
            background: #f8f9fa;
            border-radius: 8px;
        }

        .matrix-item i.fa-check {
            color: #28a745;
        }

        .matrix-item i.fa-times {
            color: #dc3545;
        }

        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .form-row {
                grid-template-columns: 1fr;
            }

            .role-selection {
                grid-template-columns: 1fr;
            }

            .search-filter {
                flex-direction: column;
            }

            .accounts-table {
                display: block;
                overflow-x: auto;
            }

            .header-left h1 {
                font-size: 18px;
            }

            .pagination {
                flex-wrap: wrap;
            }
        }
    </style>
</head>
<body>
    <!-- Login Form -->
    <div class="login-container <?php echo !$is_logged_in ? 'visible' : ''; ?>" id="loginContainer">
        <div class="login-header">
            <img src="itsologo.png" alt="ITSO Logo" onerror="this.src='https://via.placeholder.com/100'">
            <h1>Super Admin Access</h1>
            <p>Authorized Personnel Only</p>
        </div>
        <div class="login-form">
            <div id="loginErrorMessage" class="error-message" style="display: none;">
                <i class="fas fa-exclamation-circle"></i>
                <span id="errorText"></span>
            </div>
            <form id="loginForm" onsubmit="handleLogin(event)">
                <div class="form-group">
                    <label><i class="fas fa-user"></i> Username</label>
                    <div class="input-group">
                        <input type="text" id="username" placeholder="Enter your username" required>
                    </div>
                </div>
                <div class="form-group">
                    <label><i class="fas fa-lock"></i> Password</label>
                    <div class="input-group">
                        <input type="password" id="password" placeholder="Enter your password" required>
                        <i class="fas fa-eye toggle-password" onclick="togglePassword()"></i>
                    </div>
                </div>
                <div class="remember-forgot">
                    <div class="remember">
                        <input type="checkbox" id="remember">
                        <label for="remember">Remember me</label>
                    </div>
                    <a href="#" class="forgot-link">Forgot Password?</a>
                </div>
                <button type="submit" class="login-btn">
                    <i class="fas fa-sign-in-alt"></i>
                    Login to Dashboard
                </button>
            </form>
            <div class="login-footer">
                <p><i class="fas fa-shield-alt"></i> ITSO Event Attendance System v1.0</p>
            </div>
        </div>
    </div>

    <!-- Super Admin Dashboard -->
    <div class="superadmin-container <?php echo $is_logged_in ? 'visible' : ''; ?>" id="dashboardContainer">
        <!-- Header -->
        <div class="superadmin-header">
            <div class="header-left">
                <img src="itsologo.png" alt="ITSO Logo" onerror="this.src='https://via.placeholder.com/60'">
                <h1>
                    SUPER ADMIN DASHBOARD
                    <span>Account Management & Access Control</span>
                </h1>
            </div>
            <div class="header-right">
                <div class="superadmin-badge">
                    <i class="fas fa-shield-alt"></i>
                    Super Admin
                </div>
                <a href="?logout=true" class="logout-btn">
                    <i class="fas fa-sign-out-alt"></i>
                    Logout
                </a>
            </div>
        </div>

        <!-- Main Content -->
        <div class="superadmin-content">
            <!-- Message Display -->
            <?php if ($message): ?>
                <div class="<?php echo $message_type === 'success' ? 'success-message' : 'error-message'; ?>" style="display: flex;">
                    <i class="fas <?php echo $message_type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
                    <span><?php echo htmlspecialchars($message); ?></span>
                </div>
            <?php endif; ?>

            <!-- Stats Cards -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon total">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-details">
                        <h3>Total Accounts</h3>
                        <div class="stat-number"><?php echo $stats['total']; ?></div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon admin">
                        <i class="fas fa-crown"></i>
                    </div>
                    <div class="stat-details">
                        <h3>Admins</h3>
                        <div class="stat-number"><?php echo $stats['admin']; ?></div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon officer">
                        <i class="fas fa-user-tie"></i>
                    </div>
                    <div class="stat-details">
                        <h3>Officers</h3>
                        <div class="stat-number"><?php echo $stats['officer']; ?></div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon viewer">
                        <i class="fas fa-user-graduate"></i>
                    </div>
                    <div class="stat-details">
                        <h3>Students</h3>
                        <div class="stat-number"><?php echo $stats['viewer']; ?></div>
                    </div>
                </div>
            </div>

            <!-- Action Bar -->
            <div class="action-bar">
                <div style="display: flex; align-items: center; gap: 20px; flex-wrap: wrap;">
                    <h2>
                        <i class="fas fa-user-lock"></i>
                        Account Management
                    </h2>
                    <?php if ($stats['total'] > 0): ?>
                    <span class="showing-info">
                        Showing <?php echo min($offset + 1, $stats['total']); ?> - <?php echo min($offset + $limit, $stats['total']); ?> of <?php echo $stats['total']; ?> accounts
                    </span>
                    <?php endif; ?>
                </div>
                <button class="create-btn" onclick="openCreateModal()">
                    <i class="fas fa-plus-circle"></i>
                    Create New Account
                </button>
            </div>

            <!-- Search and Filter -->
            <form method="GET" action="" id="searchForm" class="search-filter">
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" name="search" id="searchInput" placeholder="Search by name, username, or student ID..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <div class="filter-dropdown">
                    <select name="role" id="roleFilter">
                        <option value="">All Roles</option>
                        <option value="admin" <?php echo $role_filter === 'admin' ? 'selected' : ''; ?>>Admin</option>
                        <option value="officer" <?php echo $role_filter === 'officer' ? 'selected' : ''; ?>>Officer</option>
                        <option value="viewer" <?php echo $role_filter === 'viewer' ? 'selected' : ''; ?>>Student</option>
                    </select>
                </div>
                <div class="filter-dropdown">
                    <select name="status" id="statusFilter">
                        <option value="">All Status</option>
                        <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>Active</option>
                        <option value="disabled" <?php echo $status_filter === 'disabled' ? 'selected' : ''; ?>>Disabled</option>
                    </select>
                </div>
                <button type="submit" class="create-btn" style="background: linear-gradient(135deg, #667eea, #764ba2); padding: 12px 24px;">
                    <i class="fas fa-filter"></i>
                    Apply Filters
                </button>
                <?php if (!empty($search) || !empty($role_filter) || !empty($status_filter)): ?>
                <a href="?" class="clear-filters">
                    <i class="fas fa-times-circle"></i>
                    Clear Filters
                </a>
                <?php endif; ?>
            </form>

            <!-- Accounts Table -->
            <?php if (count($users) > 0): ?>
            <div class="accounts-table-container">
                <table class="accounts-table" id="accountsTable">
                    <thead>
                        <tr>
                            <th>Full Name</th>
                            <th>Username</th>
                            <th>Student ID</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Created At</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user): ?>
                        <tr>
                            <td>
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <i class="fas fa-user-circle" style="font-size: 32px; color: #667eea;"></i>
                                    <strong><?php echo htmlspecialchars($user['full_name']); ?></strong>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars($user['username']); ?></td>
                            <td>
                                <?php if (!empty($user['id'])): ?>
                                <span class="student-id-badge">
                                    <i class="fas fa-id-card"></i>
                                    <?php echo htmlspecialchars($user['id']); ?>
                                </span>
                                <?php else: ?>
                                <span style="color: #a0aec0;">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="role-badge <?php echo $user['role']; ?>">
                                    <i class="fas fa-<?php echo $user['role'] === 'admin' ? 'crown' : ($user['role'] === 'officer' ? 'user-tie' : 'user-graduate'); ?>"></i>
                                    <?php echo $user['role'] === 'viewer' ? 'Student' : ucfirst($user['role']); ?>
                                </span>
                            </td>
                            <td>
                                <span class="status-badge <?php echo $user['status']; ?>">
                                    <i class="fas fa-circle"></i>
                                    <?php echo ucfirst($user['status']); ?>
                                </span>
                            </td>
                            <td><?php echo date('M j, Y', strtotime($user['created_at'])); ?></td>
                            <td>
                                <div class="action-buttons">
                                    <a href="?toggle_status=<?php echo $user['user_id']; ?>&page=<?php echo $page; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($role_filter) ? '&role=' . urlencode($role_filter) : ''; ?><?php echo !empty($status_filter) ? '&status=' . urlencode($status_filter) : ''; ?>" class="action-btn toggle" title="Toggle Status" onclick="return confirm('Toggle account status?')">
                                        <i class="fas fa-power-off"></i>
                                    </a>
                                    <a href="?delete=<?php echo $user['user_id']; ?>&page=<?php echo $page; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($role_filter) ? '&role=' . urlencode($role_filter) : ''; ?><?php echo !empty($status_filter) ? '&status=' . urlencode($status_filter) : ''; ?>" class="action-btn delete" title="Delete Account" onclick="return confirm('Are you sure you want to delete this account? This action cannot be undone.')">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <a href="?page=1<?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($role_filter) ? '&role=' . urlencode($role_filter) : ''; ?><?php echo !empty($status_filter) ? '&status=' . urlencode($status_filter) : ''; ?>" class="pagination-btn <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                    <i class="fas fa-angle-double-left"></i>
                </a>
                <a href="?page=<?php echo $page - 1; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($role_filter) ? '&role=' . urlencode($role_filter) : ''; ?><?php echo !empty($status_filter) ? '&status=' . urlencode($status_filter) : ''; ?>" class="pagination-btn <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                    <i class="fas fa-angle-left"></i>
                    Previous
                </a>
                <?php
                $start_page = max(1, $page - 2);
                $end_page = min($total_pages, $page + 2);
                
                for ($i = $start_page; $i <= $end_page; $i++): ?>
                    <a href="?page=<?php echo $i; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($role_filter) ? '&role=' . urlencode($role_filter) : ''; ?><?php echo !empty($status_filter) ? '&status=' . urlencode($status_filter) : ''; ?>" class="pagination-btn <?php echo $i == $page ? 'active' : ''; ?>">
                        <?php echo $i; ?>
                    </a>
                <?php endfor; ?>
                <a href="?page=<?php echo $page + 1; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($role_filter) ? '&role=' . urlencode($role_filter) : ''; ?><?php echo !empty($status_filter) ? '&status=' . urlencode($status_filter) : ''; ?>" class="pagination-btn <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                    Next
                    <i class="fas fa-angle-right"></i>
                </a>
                <a href="?page=<?php echo $total_pages; ?><?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?><?php echo !empty($role_filter) ? '&role=' . urlencode($role_filter) : ''; ?><?php echo !empty($status_filter) ? '&status=' . urlencode($status_filter) : ''; ?>" class="pagination-btn <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                    <i class="fas fa-angle-double-right"></i>
                </a>
            </div>
            <?php endif; ?>

            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-users-slash"></i>
                <h3>No Accounts Found</h3>
                <p>
                    <?php if (!empty($search) || !empty($role_filter) || !empty($status_filter)): ?>
                        No accounts match your search criteria. Try adjusting your filters.
                    <?php else: ?>
                        Get started by creating your first account. You can create Admin, Officer, or Student accounts with specific permissions.
                    <?php endif; ?>
                </p>
                <?php if (!empty($search) || !empty($role_filter) || !empty($status_filter)): ?>
                    <a href="?" class="create-first-btn">
                        <i class="fas fa-times-circle"></i>
                        Clear All Filters
                    </a>
                <?php else: ?>
                    <button class="create-first-btn" onclick="openCreateModal()">
                        <i class="fas fa-plus-circle"></i>
                        Create Your First Account
                    </button>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <!-- Access Matrix -->
           <!-- <div class="access-matrix">
                <h3>
                    <i class="fas fa-table"></i>
                    Role-Based Access Matrix
                </h3>
                <div class="matrix-grid">
                    <div class="matrix-header">Module / Permission</div>
                    <div class="matrix-header">Admin</div>
                    <div class="matrix-header">Officer</div>
                    <div class="matrix-header">Student</div>

                    <div class="matrix-item" style="text-align: left;">Dashboard</div>
                    <div class="matrix-item"><i class="fas fa-check"></i> Full Access</div>
                    <div class="matrix-item"><i class="fas fa-check"></i> View Only</div>
                    <div class="matrix-item"><i class="fas fa-check"></i> Limited View</div>

                    <div class="matrix-item" style="text-align: left;">Student Registration</div>
                    <div class="matrix-item"><i class="fas fa-check"></i> Full Access</div>
                    <div class="matrix-item"><i class="fas fa-check"></i> Full Access</div>
                    <div class="matrix-item"><i class="fas fa-times"></i> No Access</div>

                    <div class="matrix-item" style="text-align: left;">Attendance Monitoring</div>
                    <div class="matrix-item"><i class="fas fa-check"></i> Full Access</div>
                    <div class="matrix-item"><i class="fas fa-check"></i> Full Access</div>
                    <div class="matrix-item"><i class="fas fa-check"></i> View Own</div>

                    <div class="matrix-item" style="text-align: left;">Fines Management</div>
                    <div class="matrix-item"><i class="fas fa-check"></i> Full Access</div>
                    <div class="matrix-item"><i class="fas fa-check"></i> View & Collect</div>
                    <div class="matrix-item"><i class="fas fa-check"></i> View Own</div>

                    <div class="matrix-item" style="text-align: left;">Generate Reports</div>
                    <div class="matrix-item"><i class="fas fa-check"></i> Full Access</div>
                    <div class="matrix-item"><i class="fas fa-check"></i> Limited</div>
                    <div class="matrix-item"><i class="fas fa-times"></i> No Access</div>

                    <div class="matrix-item" style="text-align: left;">Account Management</div>
                    <div class="matrix-item"><i class="fas fa-check"></i> Full Access</div>
                    <div class="matrix-item"><i class="fas fa-times"></i> No Access</div>
                    <div class="matrix-item"><i class="fas fa-times"></i> No Access</div>

                    <div class="matrix-item" style="text-align: left;">System Settings</div>
                    <div class="matrix-item"><i class="fas fa-check"></i> Full Access</div>
                    <div class="matrix-item"><i class="fas fa-times"></i> No Access</div>
                    <div class="matrix-item"><i class="fas fa-times"></i> No Access</div>
                </div>
            </div> -->
        </div>
    </div>

    <!-- Create Account Modal -->
    <div class="modal-overlay" id="createModal">
        <div class="create-modal">
            <div class="modal-header">
                <h3>
                    <i class="fas fa-user-plus"></i>
                    Create New Account
                </h3>
                <button class="modal-close" onclick="closeCreateModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body">
                <form method="POST" action="" id="createAccountForm">
                    <input type="hidden" name="action" value="create_account">
                    
                    <div class="role-selection">
                        <div class="role-card admin active" onclick="selectRole('admin', this)">
                            <input type="radio" name="role" value="admin" checked style="display: none;">
                            <i class="fas fa-crown"></i>
                            <h4>Admin</h4>
                            <p>Full system access</p>
                        </div>
                        <div class="role-card officer" onclick="selectRole('officer', this)">
                            <input type="radio" name="role" value="officer" style="display: none;">
                            <i class="fas fa-user-tie"></i>
                            <h4>Officer</h4>
                            <p>Registration & Fines</p>
                        </div>
                        <div class="role-card viewer" onclick="selectRole('viewer', this)">
                            <input type="radio" name="role" value="viewer" style="display: none;">
                            <i class="fas fa-user-graduate"></i>
                            <h4>Student</h4>
                            <p>View own fines & attendance</p>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label><i class="fas fa-user"></i> Full Name</label>
                            <input type="text" name="full_name" placeholder="Enter full name" required>
                        </div>
                        <div class="form-group">
                            <label><i class="fas fa-user"></i> Username</label>
                            <input type="text" name="username" placeholder="Enter username" required>
                        </div>
                    </div>

                    <div class="form-group student-id-field" id="studentIdField">
                        <label><i class="fas fa-id-card"></i> Student ID Number</label>
                        <input type="text" name="student_id" placeholder="Enter student ID (e.g., 2024-0001)">
                        <small style="color: #718096; font-size: 12px; margin-top: 5px; display: block;">
                            <i class="fas fa-info-circle"></i> Required for student accounts
                        </small>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label><i class="fas fa-lock"></i> Password</label>
                            <input type="password" name="password" placeholder="Enter password" required>
                        </div>
                        <div class="form-group">
                            <label><i class="fas fa-lock"></i> Confirm Password</label>
                            <input type="password" id="confirmPassword" placeholder="Confirm password" required onkeyup="validatePassword(this)">
                        </div>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-toggle-on"></i> Status</label>
                        <select name="status">
                            <option value="active">Active</option>
                            <option value="disabled">Disabled</option>
                        </select>
                    </div>

                    <div class="permissions-list" id="permissionsPreview">
                        <h4><i class="fas fa-shield-alt"></i> Account Permissions</h4>
                        <div class="permission-item">
                            <i class="fas fa-check-circle"></i>
                            <span>Dashboard Access</span>
                        </div>
                        <div class="permission-item">
                            <i class="fas fa-check-circle"></i>
                            <span>Student Registration</span>
                        </div>
                        <div class="permission-item">
                            <i class="fas fa-check-circle"></i>
                            <span>Student Management</span>
                        </div>
                        <div class="permission-item">
                            <i class="fas fa-check-circle"></i>
                            <span>Attendance Monitoring</span>
                        </div>
                        <div class="permission-item">
                            <i class="fas fa-check-circle"></i>
                            <span>Fines Management</span>
                        </div>
                        <div class="permission-item">
                            <i class="fas fa-check-circle"></i>
                            <span>Fines Monitoring</span>
                        </div>
                        <div class="permission-item">
                            <i class="fas fa-check-circle"></i>
                            <span>Report Generation</span>
                        </div>
                        <div class="permission-item">
                            <i class="fas fa-check-circle"></i>
                            <span>Account Management</span>
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="cancel-btn" onclick="closeCreateModal()">Cancel</button>
                        <button type="submit" class="save-btn" onclick="return validateForm()">Create Account</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Handle login via AJAX
        async function handleLogin(event) {
            event.preventDefault();
            
            const username = document.getElementById('username').value;
            const password = document.getElementById('password').value;
            const remember = document.getElementById('remember').checked;
            
            try {
                const response = await fetch(window.location.href, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `login_action=true&username=${encodeURIComponent(username)}&password=${encodeURIComponent(password)}&remember=${remember}`
                });
                
                const data = await response.json();
                
                if (data.success) {
                    // Reload the page to show dashboard
                    window.location.reload();
                } else {
                    showLoginError(data.message || 'Invalid username or password');
                }
            } catch (error) {
                showLoginError('An error occurred. Please try again.');
            }
        }
        
        function showLoginError(message) {
            const errorDiv = document.getElementById('loginErrorMessage');
            const errorText = document.getElementById('errorText');
            if (errorDiv && errorText) {
                errorText.textContent = message;
                errorDiv.style.display = 'flex';
                setTimeout(() => {
                    errorDiv.style.display = 'none';
                }, 3000);
            }
        }
        
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const toggleIcon = document.querySelector('.toggle-password');
            
            if (passwordInput && toggleIcon) {
                if (passwordInput.type === 'password') {
                    passwordInput.type = 'text';
                    toggleIcon.classList.remove('fa-eye');
                    toggleIcon.classList.add('fa-eye-slash');
                } else {
                    passwordInput.type = 'password';
                    toggleIcon.classList.remove('fa-eye-slash');
                    toggleIcon.classList.add('fa-eye');
                }
            }
        }
        
        function openCreateModal() {
            const modal = document.getElementById('createModal');
            if (modal) modal.classList.add('active');
        }
        
        function closeCreateModal() {
            const modal = document.getElementById('createModal');
            if (modal) modal.classList.remove('active');
        }
        
        function selectRole(role, element) {
            const cards = document.querySelectorAll('.role-card');
            cards.forEach(card => card.classList.remove('active'));
            element.classList.add('active');
            
            const radio = element.querySelector('input[type="radio"]');
            if (radio) radio.checked = true;
            
            const studentIdField = document.getElementById('studentIdField');
            const studentIdInput = document.querySelector('input[name="student_id"]');
            
            if (role === 'viewer') {
                if (studentIdField) studentIdField.classList.add('visible');
                if (studentIdInput) studentIdInput.setAttribute('required', 'required');
            } else {
                if (studentIdField) studentIdField.classList.remove('visible');
                if (studentIdInput) {
                    studentIdInput.removeAttribute('required');
                    studentIdInput.value = '';
                }
            }
            
            updatePermissions(role);
        }
        
        function updatePermissions(role) {
            const permissions = {
                admin: [
                    { name: 'Dashboard Access', allowed: true },
                    { name: 'Student Registration', allowed: true },
                    { name: 'Student Management', allowed: true },
                    { name: 'Attendance Monitoring', allowed: true },
                    { name: 'Fines Management', allowed: true },
                    { name: 'Report Generation', allowed: true },
                    { name: 'Account Management', allowed: true }
                ],
                officer: [
                    { name: 'Dashboard Access', allowed: true },
                    { name: 'Student Registration', allowed: true },
                    { name: 'Student Management', allowed: true },
                    { name: 'Attendance Monitoring', allowed: true },
                    { name: 'Fines Management', allowed: true },
                    { name: 'Report Generation', allowed: true },
                    { name: 'Account Management', allowed: false }
                ],
                viewer: [
                    { name: 'Dashboard Access', allowed: true },
                    { name: 'Student Registration', allowed: false },
                    { name: 'Attendance Monitoring', allowed: true },
                    { name: 'Fines Monitoring', allowed: true },
                    { name: 'Report Generation', allowed: false },
                    { name: 'Account Management', allowed: false }
                ]
            };
            
            const preview = document.getElementById('permissionsPreview');
            if (!preview) return;
            
            const rolePermissions = permissions[role];
            let html = '<h4><i class="fas fa-shield-alt"></i> Account Permissions</h4>';
            
            rolePermissions.forEach(perm => {
                html += `
                    <div class="permission-item">
                        <i class="fas fa-${perm.allowed ? 'check-circle' : 'times-circle'}" style="color: ${perm.allowed ? '#28a745' : '#dc3545'};"></i>
                        <span>${perm.name}</span>
                    </div>
                `;
            });
            
            preview.innerHTML = html;
        }
        
        function validatePassword(input) {
            const password = document.querySelector('input[name="password"]');
            if (password && input.value !== password.value) {
                input.setCustomValidity('Passwords do not match');
            } else if (input) {
                input.setCustomValidity('');
            }
        }
        
        function validateForm() {
            const password = document.querySelector('input[name="password"]');
            const confirm = document.getElementById('confirmPassword');
            const roleRadio = document.querySelector('input[name="role"]:checked');
            const studentId = document.querySelector('input[name="student_id"]');
            
            if (!password || !confirm) return false;
            
            if (password.value !== confirm.value) {
                alert('Passwords do not match!');
                return false;
            }
            
            if (roleRadio && roleRadio.value === 'viewer' && studentId) {
                if (!studentId.value || studentId.value.trim() === '') {
                    alert('Student ID is required for student accounts!');
                    return false;
                }
                
                const studentIdRegex = /^\d{2}-\d{4}$/;
                if (!studentIdRegex.test(studentId.value)) {
                    alert('Please enter a valid student ID in format: YY-#### (e.g., 24-0001)');
                    return false;
                }
            }
            
            return true;
        }
        
        // Handle search form submission with debounce
        let searchTimeout;
        const searchInput = document.getElementById('searchInput');
        if (searchInput) {
            searchInput.addEventListener('input', function() {
                clearTimeout(searchTimeout);
                searchTimeout = setTimeout(() => {
                    document.getElementById('searchForm').submit();
                }, 500);
            });
        }
        
        // Auto-submit when filters change
        const roleFilter = document.getElementById('roleFilter');
        const statusFilter = document.getElementById('statusFilter');
        
        if (roleFilter) {
            roleFilter.addEventListener('change', function() {
                document.getElementById('searchForm').submit();
            });
        }
        
        if (statusFilter) {
            statusFilter.addEventListener('change', function() {
                document.getElementById('searchForm').submit();
            });
        }
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            // Initialize permissions for default role (admin)
            updatePermissions('admin');
        });
        
        window.onclick = function(event) {
            const modal = document.getElementById('createModal');
            if (event.target === modal) {
                closeCreateModal();
            }
        }
    </script>
</body>
</html>
