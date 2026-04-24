<?php
// Add error reporting at the VERY TOP (disable in production)
error_reporting(E_ALL);
ini_set('display_errors', 0); // Set to 0 in production
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/logs/error.log');

header('Content-Type: text/html; charset=utf-8');

// Set timezone
date_default_timezone_set('Asia/Manila');

// Session configuration for better performance and security
ini_set('session.cookie_httponly', 1);
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_secure', 1); // Enable if using HTTPS
ini_set('session.gc_maxlifetime', 7200); // 2 hour session lifetime
ini_set('session.gc_probability', 1);
ini_set('session.gc_divisor', 100);

// Start session with custom settings
session_start();

// Regenerate session ID periodically to prevent fixation
if (!isset($_SESSION['created'])) {
    $_SESSION['created'] = time();
} elseif (time() - $_SESSION['created'] > 1800) {
    // Regenerate session ID every 30 minutes
    session_regenerate_id(true);
    $_SESSION['created'] = time();
}

// FIRST - Include all required files
$required_files = [
    'database.php',           // Include database FIRST
    'logic/itso_auth.php',
    'logic/config.php', 
    'logic/student.php',
    'logic/attendance.php',
    'logic/database_sync.php'
];

foreach ($required_files as $file) {
    if (file_exists($file)) {
        require_once $file;
    } else {
        error_log("ERROR: Required file not found: $file");
        die("System configuration error. Please contact administrator.");
    }
}

if (empty($_SESSION['sync_csrf_token'])) {
    $_SESSION['sync_csrf_token'] = bin2hex(random_bytes(32));
}

// Handle logout if function exists
if (function_exists('handleLogout')) {
    handleLogout();
}

// Check login if function exists
if (function_exists('requireLogin')) {
    requireLogin();
}

// Handle student registration form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['rfid_number'])) {
    // Debug logging
    error_log("=== REGISTRATION FORM SUBMITTED ===");
    error_log("POST data: " . print_r($_POST, true));
    
    // Call the function from student.php to handle registration
    $registration_result = handleStudentRegistration();
    error_log("Registration result: " . print_r($registration_result, true));
    
    if ($registration_result) {
        // Store the message in session for display after redirect
        $_SESSION['registration_message'] = $registration_result['message'];
        $_SESSION['registration_type'] = $registration_result['type'];
        $_SESSION['registration_debug'] = $registration_result;
        
        // ALSO STORE DIRECT MESSAGE FOR TESTING
        $_SESSION['direct_message'] = $registration_result['message'];
        $_SESSION['direct_type'] = $registration_result['type'];
        
        error_log("Stored in session: " . $registration_result['message']);
        
        // Redirect to prevent form resubmission
        header("Location: dashboard.php?tab=registration");
        exit;
    } else {
        // Handle case where registration_result is null
        $_SESSION['registration_message'] = "Registration function returned no result. Check if form fields match.";
        $_SESSION['registration_type'] = "error";
        $_SESSION['direct_message'] = "Registration function returned no result. Check if form fields match.";
        $_SESSION['direct_type'] = "error";
        $_SESSION['registration_debug'] = "handleStudentRegistration() returned null. POST data: " . print_r($_POST, true);
        
        error_log("ERROR: handleStudentRegistration() returned null");
        
        header("Location: dashboard.php?tab=registration");
        exit;
    }
}

// Handle AJAX request to get photo (add this before any HTML output)
if (isset($_GET['action']) && $_GET['action'] === 'get_photo' && isset($_GET['id'])) {
    header('Content-Type: application/json; charset=utf-8');
    ini_set('display_errors', 0);

    try {
        $student_id = trim($_GET['id']);

        $stmt = $conn->prepare("SELECT photo_url FROM user_photos WHERE id = ? LIMIT 1");
        $stmt->bind_param("s", $student_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();
        $stmt->close();

        echo json_encode([
            'success' => true,
            'photo_url' => $row['photo_url'] ?? ''
        ]);
    } catch (Throwable $e) {
        echo json_encode([
            'success' => false,
            'error' => $e->getMessage()
        ]);
    }

    $conn->close();
    exit;
}

// Get current user info with null coalescing
$current_username = getCurrentUsername() ?? 'Guest';
$current_user_role = getCurrentUserRole() ?? 'viewer';
$current_user_id = getCurrentUserId() ?? 0;
$current_full_name = getCurrentFullName() ?? $current_username;

function getStudentPhotoUrl($conn, $student_id) {
    if (!$student_id) return '';
    
    $stmt = $conn->prepare("SELECT photo_url FROM user_photos WHERE id = ? LIMIT 1");
    $stmt->bind_param("s", $student_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();
    
    return $row['photo_url'] ?? '';
}

// Debug logging (remove in production)
error_log("User accessed dashboard - Username: $current_username, Role: $current_user_role, ID: $current_user_id");

// Initialize variables
$message = '';
$message_type = '';
$display_message = '';
$event_options = [];
$displayConfig = [
    'display_text' => '', 
    'event_date' => '', 
    'start_time' => '', 
    'end_time' => '', 
    'fine_amount' => '', 
    'scan_mode' => ''
];

// Display registration message from session
if (isset($_SESSION['direct_message'])) {
    $message = $_SESSION['direct_message'];
    $message_type = $_SESSION['direct_type'];
    unset($_SESSION['direct_message']);
    unset($_SESSION['direct_type']);
}

$sync_feedback = $_SESSION['sync_feedback'] ?? null;
$sync_result = $_SESSION['sync_result'] ?? null;
unset($_SESSION['sync_feedback'], $_SESSION['sync_result']);
$sync_result_for_modal = !empty($sync_result['tables']) ? $sync_result : null;

// Use a single database connection with error handling
if (!isset($conn) || !$conn) {
    error_log("Database connection failed in dashboard");
    die("Database connection error. Please try again later.");
}

$sync_table_columns = [];
$selected_sync_tables = is_array($sync_result['selected_tables'] ?? null)
    ? $sync_result['selected_tables']
    : [];
$sync_table_aliases = [];
$sync_table_alias_overrides = [
    'rfid_tb' => 'Students',
    'users' => 'User Accounts',
    'itso_attendance' => 'Attendance Logs',
    'report_logs' => 'Reports',
    'events' => 'Events',
    'event_logs' => 'Event Logs',
    'violations' => 'Violations',
    'scan_records' => 'Scan Records',
    'display_config' => 'Display Settings',
    'db_sync_state' => 'Sync Status'
];

if (function_exists('isAdmin') && isAdmin()) {
    try {
        $syncConfig = require __DIR__ . '/config/sync_config.php';
        $syncMetadataService = new DatabaseSyncService($conn, $syncConfig);
        $sync_table_columns = $syncMetadataService->getSelectableColumns();

        foreach ($sync_table_columns as $syncTableIndex => $syncTableOption) {
            $tableName = $syncTableOption['table'];
            $sync_table_aliases[$tableName] = $sync_table_alias_overrides[$tableName]
                ?? ucwords(str_replace('_', ' ', $tableName));
        }
    } catch (Throwable $syncMetadataError) {
        error_log('Unable to load sync column options: ' . $syncMetadataError->getMessage());
    }
}

// Load event names with proper error handling
try {
    $sql = "SELECT DISTINCT events FROM itso_attendance WHERE events IS NOT NULL AND events != '' ORDER BY events ASC";
    $result = $conn->query($sql);
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $event_options[] = $row['events'];
        }
    }
} catch (Exception $e) {
    error_log("Error loading events: " . $e->getMessage());
}

// Load display config if function exists
if (function_exists('getDisplayConfig')) {
    $displayConfig = getDisplayConfig();
}

// Extract display config variables with null coalescing
$display_text = $displayConfig['display_text'] ?? '';
$event_date = $displayConfig['event_date'] ?? '';
$start_time = $displayConfig['start_time'] ?? '';
$end_time = $displayConfig['end_time'] ?? '';
$fine_amount = $displayConfig['fine_amount'] ?? '';
$scan_mode = $displayConfig['scan_mode'] ?? '';

// Get user statistics with error handling
$user_stats = [
    'total' => 0,
    'admin' => 0,
    'officer' => 0,
    'student' => 0
];

if (in_array($current_user_role, ['admin', 'officer'])) {
    try {
        $stats_sql = "SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) as admin_count,
            SUM(CASE WHEN role = 'officer' THEN 1 ELSE 0 END) as officer_count,
            SUM(CASE WHEN role = 'viewer' THEN 1 ELSE 0 END) as student_count
            FROM users WHERE status = 'active'";
        $stats_result = $conn->query($stats_sql);
        if ($stats_result && $row = $stats_result->fetch_assoc()) {
            $user_stats['total'] = $row['total'] ?? 0;
            $user_stats['admin'] = $row['admin_count'] ?? 0;
            $user_stats['officer'] = $row['officer_count'] ?? 0;
            $user_stats['student'] = $row['student_count'] ?? 0;
        }
    } catch (Exception $e) {
        error_log("Error loading user stats: " . $e->getMessage());
    }
}

// Get recent users with error handling
$recent_users = [];
if (in_array($current_user_role, ['admin', 'officer'])) {
    try {
        $users_sql = "SELECT user_id, username, full_name, role, status, id as student_id, created_at 
                      FROM users 
                      WHERE role IN ('admin', 'officer', 'viewer')
                      ORDER BY created_at DESC 
                      LIMIT 10";
        $users_result = $conn->query($users_sql);
        if ($users_result && $users_result->num_rows > 0) {
            while ($row = $users_result->fetch_assoc()) {
                $recent_users[] = $row;
            }
        }
    } catch (Exception $e) {
        error_log("Error loading recent users: " . $e->getMessage());
    }
}

// Get student information for viewer
$student_info = null;
$student_fines = [];
$student_attendance = [];
$student_photo_url = '';

if ($current_user_role === 'viewer') {
    $current_user_id = (int)$current_user_id;
    
    // Use a transaction to ensure data consistency
    $conn->begin_transaction();
    
    try {
        // Get user data first
        $user_stmt = $conn->prepare("SELECT * FROM users WHERE user_id = ? AND status = 'active'");
        $user_stmt->bind_param("i", $current_user_id);
        $user_stmt->execute();
        $user_result = $user_stmt->get_result();
        
        if ($user_result && $user_result->num_rows > 0) {
            $user_data = $user_result->fetch_assoc();
            
            // Then get RFID data using the student ID
            if (!empty($user_data['id'])) {
                $rfid_stmt = $conn->prepare("SELECT * FROM rfid_tb WHERE id = ?");
                $rfid_stmt->bind_param("s", $user_data['id']);
                $rfid_stmt->execute();
                $rfid_result = $rfid_stmt->get_result();
                
                if ($rfid_result && $rfid_result->num_rows > 0) {
                    $rfid_data = $rfid_result->fetch_assoc();
                    // Merge the data
                    $student_info = array_merge($user_data, $rfid_data);
                } else {
                    $student_info = $user_data;
                }
                $rfid_stmt->close();
            } else {
                $student_info = $user_data;
            }
            
            // Commit transaction
            $conn->commit();
            
            // Get student ID for photo
            $student_id_for_photo = $student_info['id'] ?? '';
            if ($student_id_for_photo) {
                $student_photo_url = getStudentPhotoUrl($conn, $student_id_for_photo);
            }
            
            // Get student fines (can be outside transaction for read-only)
            $student_id_for_queries = (string)($student_info['id'] ?? '');
            
            $fines_stmt = $conn->prepare("SELECT * FROM fines WHERE id = ? ORDER BY event_date DESC");
            $fines_stmt->bind_param("s", $student_id_for_queries);
            $fines_stmt->execute();
            $fines_result = $fines_stmt->get_result();

            if ($fines_result && $fines_result->num_rows > 0) {
                while ($row = $fines_result->fetch_assoc()) {
                    $student_fines[] = $row;
                }
            }
            $fines_stmt->close();
            
            // Get student attendance
            $attendance_stmt = $conn->prepare(
                "SELECT * FROM itso_attendance WHERE id = ? ORDER BY attendance_date DESC LIMIT 20"
            );
            $attendance_stmt->bind_param("s", $student_id_for_queries);
            $attendance_stmt->execute();
            $attendance_result = $attendance_stmt->get_result();
            if ($attendance_result && $attendance_result->num_rows > 0) {
                while ($row = $attendance_result->fetch_assoc()) {
                    $student_attendance[] = $row;
                }
            }
            $attendance_stmt->close();
            
        } else {
            $conn->rollback();
            error_log("No user found for viewer ID: " . $current_user_id);
        }
        $user_stmt->close();
    } catch (Exception $e) {
        $conn->rollback();
        error_log("Error loading student data: " . $e->getMessage());
    }
}

// Function to check if user has permission for current page
function checkPagePermission($required_role) {
    global $current_user_role;
    
    $permission_matrix = [
        'viewer' => ['my_id', 'my_fines', 'my_attendance'],
        'officer' => ['registration', 'students', 'scans'],
        'admin' => ['registration', 'students', 'scans', 'users']
    ];
    
    $current_page = $_GET['tab'] ?? 'my_id';
    
    if (!in_array($current_page, $permission_matrix[$current_user_role] ?? [])) {
        header('Location: dashboard.php?tab=' . $permission_matrix[$current_user_role][0]);
        exit;
    }
}

// Set active tab based on role
$active_tab = $_GET['tab'] ?? ($current_user_role === 'viewer' ? 'my_id' : 'registration');
checkPagePermission($active_tab);
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="itsologo.png">
<title>ITSO EVENTS ATTENDANCE AND FINES MONITORING SYSTEM</title>
    <!-- Add Google Fonts for better typography -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <!-- Add Font Awesome for icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
        <link rel="stylesheet" href="css/dashboard.css?v=gap-fix-20260423">      

    <!-- JavaScript functions -->
    <script src="js/dashboard.js"></script>
    <script>
    console.log('Checking if dashboard.js loaded...');
    if (typeof openScannerModal === 'function') {
        console.log('openScannerModal function found!');
    } else {
        console.error('openScannerModal function NOT found!');
    }
    </script>
<style>
    .page-loader {
        position: fixed;
        inset: 0;
        z-index: 9999;
        display: none;
        align-items: center;
        justify-content: center;
        background: rgba(248, 250, 252, 0.72);
    }

    .page-loader.active {
        display: flex;
    }

    .page-loader-spinner {
        width: 46px;
        height: 46px;
        border: 4px solid rgba(102, 126, 234, 0.2);
        border-top-color: #667eea;
        border-radius: 50%;
        animation: pageLoaderSpin 0.75s linear infinite;
    }

    @keyframes pageLoaderSpin {
        to { transform: rotate(360deg); }
    }

    :root {
        --dashboard-sidebar-width: 270px;
    }

    @media (min-width: 901px) {
        .mobile-topbar,
        .sidebar-backdrop,
        .mobile-sidebar-close {
            display: none !important;
        }

        .sidebar {
            width: var(--dashboard-sidebar-width) !important;
            transform: none !important;
        }

        .main-content {
            margin-left: var(--dashboard-sidebar-width) !important;
            width: calc(100% - var(--dashboard-sidebar-width)) !important;
            padding-left: 16px !important;
        }
    }

    @media (max-width: 900px) {
        .mobile-topbar {
            display: flex !important;
        }

        .sidebar {
            width: min(86vw, 330px) !important;
            transform: translateX(-105%) !important;
        }

        .sidebar.mobile-open {
            transform: translateX(0) !important;
        }

        .main-content {
            margin-left: 0 !important;
            width: 100% !important;
        }
    }

    .content-wrapper,
    .form-card,
    .welcome-banner,
    .tab-content,
    .modal-container {
        content-visibility: auto;
    }

    .welcome-banner {
        gap: 18px;
        flex-wrap: wrap;
    }

    .welcome-stats {
        display: flex;
        gap: 12px;
        flex-wrap: wrap;
    }

    .stat-item {
        min-width: 90px;
    }

    .sidebar-tab {
        min-height: 48px;
    }

    #scannerModal .modal-container {
        width: min(96vw, 1200px);
        max-height: min(92vh, 860px);
        border-radius: 18px;
    }

    #eventsModal .modal-container {
        width: min(96vw, 1500px);
        height: 92vh;
        max-height: 92vh;
        border-radius: 18px;
    }

    #eventsModal .modal-body {
        min-height: 0;
    }

    .scanner-iframe,
    .calendar-iframe {
        display: block;
        width: 100%;
        height: 100%;
    }

    @media (max-width: 1024px) {
        .main-content,
        .content-wrapper {
            min-width: 0;
        }

        .welcome-banner {
            align-items: flex-start;
        }
    }

    @media (max-width: 768px) {
        body {
            overflow-x: hidden;
        }

        .sidebar-tab {
            width: 100%;
            justify-content: flex-start;
        }

        .welcome-banner {
            padding: 18px;
        }

        .welcome-text h1 {
            font-size: clamp(1.4rem, 4vw, 2rem);
        }

        #scannerModal .modal-container,
        #eventsModal .modal-container {
            width: 100vw;
            height: 100dvh;
            max-width: none;
            max-height: none;
            border-radius: 0;
        }
    }

    @media (max-width: 540px) {
        .welcome-banner,
        .form-card {
            padding: 14px;
        }

        .welcome-stats {
            width: 100%;
        }

        .stat-item {
            flex: 1 1 90px;
        }

        .view-events-btn,
        .scanner-btn,
        .submit-btn,
        .submitstd-btn {
            width: 100%;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        *, *::before, *::after {
            animation-duration: 0.01ms !important;
            animation-iteration-count: 1 !important;
            transition-duration: 0.01ms !important;
            scroll-behavior: auto !important;
        }
    }
</style>
</head>
<body>
    <div class="app-container">
        <div class="mobile-topbar">
            <button type="button"
                    class="mobile-menu-toggle"
                    onclick="toggleMobileSidebar()"
                    aria-label="Open dashboard navigation"
                    aria-controls="dashboardSidebar"
                    aria-expanded="false">
                <i class="fas fa-bars"></i>
            </button>
            <div class="mobile-topbar-title">
                <strong>ITSO Dashboard</strong>
                <span><?php echo htmlspecialchars(ucfirst($current_user_role)); ?></span>
            </div>
            <button type="button"
                    class="mobile-events-btn"
                    onclick="openEventsModal()"
                    aria-label="View events">
                <i class="fas fa-calendar-alt"></i>
            </button>
        </div>
        <div class="sidebar-backdrop" onclick="closeMobileSidebar()" aria-hidden="true"></div>
        <!-- Sidebar -->
        <div class="sidebar" id="dashboardSidebar">
            <div class="sidebar-header">
                <button type="button" class="mobile-sidebar-close" onclick="closeMobileSidebar()" aria-label="Close dashboard navigation">
                    <i class="fas fa-times"></i>
                </button>
                <img src="itsologo.png" alt="ITSO Logo">
                <h2>ITSO EVENTS ATTENDANCE AND FINES MONITORING SYSTEM</h2>
            </div>

            <div class="user-info">
                <div class="user-details">
                    <span>Welcome,</span>
                    <strong><?php echo htmlspecialchars($current_username); ?></strong>
                    <span class="role-badge-sidebar">
                        <i class="fas fa-<?php echo $current_user_role === 'admin' ? 'crown' : ($current_user_role === 'officer' ? 'user-tie' : 'user-graduate'); ?>"></i>
                        <?php 
                        echo $current_user_role === 'admin' ? 'Administrator' : 
                             ($current_user_role === 'officer' ? 'Officer' : 'Student'); 
                        ?>
                    </span>
                    <a href="?action=logout" class="sidebar-logout">
                        <i class="fas fa-sign-out-alt"></i>
                        <span>Logout</span>
                    </a>
                </div>
            </div>

            <div class="sidebar-tabs">
                <?php if ($current_user_role === 'viewer'): ?>
                    <button class="sidebar-tab <?php echo $active_tab === 'my_id' ? 'active' : ''; ?>" 
                            type="button" onclick="showTab('my_id', this)">
                        <i class="fas fa-id-card"></i>
                        <span>My ID Card</span>
                    </button>
                    <button class="sidebar-tab <?php echo $active_tab === 'my_fines' ? 'active' : ''; ?>" 
                            type="button" onclick="showTab('my_fines', this)">
                        <i class="fas fa-money-bill-wave"></i>
                        <span>My Fines</span>
                    </button>
                    <button class="sidebar-tab <?php echo $active_tab === 'my_attendance' ? 'active' : ''; ?>" 
                            type="button" onclick="showTab('my_attendance', this)">
                        <i class="fas fa-calendar-check"></i>
                        <span>My Attendance</span>
                    </button>
                <?php endif; ?>

                <?php if (in_array($current_user_role, ['admin', 'officer'])): ?>
                <?php $general_cleaning_active = function_exists('isGeneralCleaningActive') && isGeneralCleaningActive(); ?>
                
                <button class="sidebar-tab scanner-btn" type="button" onclick="openScannerModal()">
                    <i class="fas fa-qrcode"></i>
                    <span>Open Scanner</span>
                </button>
                <div style="margin: 10px 0 14px; padding: 12px; border-radius: 12px; background: rgba(102, 126, 234, 0.12); border: 1px solid rgba(102, 126, 234, 0.22);">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px;">
                        <div style="font-weight: 700; color: #2d3748; font-size: 13px;">GENERAL CLEANING CCS</div>
                        <label style="position: relative; display: inline-block; width: 52px; height: 28px; flex-shrink: 0;">
                            <input type="checkbox"
                                   id="generalCleaningToggle"
                                   <?php echo $general_cleaning_active ? 'checked' : ''; ?>
                                   onchange="toggleGeneralCleaning(this)"
                                   style="opacity: 0; width: 0; height: 0;">
                            <span style="position: absolute; cursor: pointer; inset: 0; background: <?php echo $general_cleaning_active ? '#48bb78' : '#cbd5e0'; ?>; transition: .3s; border-radius: 999px;" id="generalCleaningSlider">
                                <span id="generalCleaningKnob" style="position: absolute; height: 22px; width: 22px; left: <?php echo $general_cleaning_active ? '26px' : '3px'; ?>; top: 3px; background: white; transition: .3s; border-radius: 50%; box-shadow: 0 2px 6px rgba(0,0,0,0.2);"></span>
                            </span>
                        </label>
                    </div>
                </div>
                    <button class="sidebar-tab <?php echo $active_tab === 'registration' ? 'active' : ''; ?>" 
                            type="button" onclick="showTab('registration', this)">
                        <i class="fas fa-user-plus"></i>
                        <span>Student Registration</span>
                    </button>
                    <button class="sidebar-tab <?php echo $active_tab === 'students' ? 'active' : ''; ?>" 
                            type="button" onclick="showTab('students', this)">
                        <i class="fas fa-users"></i>
                        <span>Student Management</span>
                    </button>
                    <button class="sidebar-tab <?php echo $active_tab === 'scans' ? 'active' : ''; ?>" 
                            type="button" onclick="showTab('scans', this)">
                        <i class="fas fa-qrcode"></i>
                        <span>Scan Records</span>
                    </button>
                <button class="sidebar-tab" type="button" data-page-loader onclick="window.location.href='fines_management.php'">
                    <i class="fas fa-money-bill-wave"></i>
                    <span>Fines Management</span>
                </button>
                <?php endif; ?>

                <?php if ($current_user_role === 'admin'): ?>
                    <button class="sidebar-tab <?php echo $active_tab === 'users' ? 'active' : ''; ?>" 
                            type="button" onclick="showTab('users', this)">
                        <i class="fas fa-user-lock"></i>
                        <span>User Accounts</span>
                    </button>
                    <button class="sidebar-tab <?php echo $active_tab === 'sync' ? 'active' : ''; ?>" 
                            type="button" onclick="showTab('sync', this)">
                        <i class="fas fa-database"></i>
                        <span>Database Sync</span>
                    </button>
                    <button class="sidebar-tab" type="button" data-page-loader onclick="window.location.href='system_update.php'">
                        <i class="fas fa-box-open"></i>
                        <span>System Update</span>
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Main Content -->
        <div class="main-content">
            <div class="content-wrapper">
                <!-- Welcome Banner -->
                <div class="welcome-banner">
                    <div class="welcome-text">
                        <h1>Hello <?php echo htmlspecialchars($current_full_name); ?>!</h1>
                        <p>
                            <?php if ($current_user_role === 'admin'): ?>
                                You have full system access. Manage students, officers, and view recently created user accounts.
                            <?php elseif ($current_user_role === 'officer'): ?>
                                You can register students, track attendance, and manage fines.
                            <?php elseif ($current_user_role === 'viewer'): ?>
                                View your student details, check your fines, and see your attendance records and ITSO events calendar.
                            <?php endif; ?>
                        </p>
                    </div>
                    <div style="display: flex; gap: 15px;">
                        <button class="view-events-btn" onclick="openEventsModal()">
                            <i class="fas fa-calendar-alt"></i>
                            <span>View Events</span>
                        </button>
                        <?php if (in_array($current_user_role, ['admin', 'officer'])): ?>
                        <div class="welcome-stats">
                            <div class="stat-item">
                                <div class="stat-value"><?php echo $user_stats['total']; ?></div>
                                <div class="stat-label">Total Users</div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-value"><?php echo $user_stats['student']; ?></div>
                                <div class="stat-label">Students</div>
                            </div>
                            <div class="stat-item">
                                <div class="stat-value"><?php echo $user_stats['officer']; ?></div>
                                <div class="stat-label">Officers</div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Events Modal -->
                <div class="modal-overlay" id="eventsModal">
                    <div class="modal-container">
                        <div class="modal-header">
                            <h3>
                                <i class="fas fa-calendar-alt"></i>
                                Event Calendar
                                <?php if ($current_user_role === 'viewer'): ?>
                                    <span style="font-size: 14px; margin-left: 15px; opacity: 0.8;">
                                        <i class="fas fa-eye"></i> View Only Mode
                                    </span>
                                <?php endif; ?>
                            </h3>
                            <button class="modal-close" onclick="closeEventsModal()">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                        <div class="modal-body">
                            <?php if ($current_user_role === 'viewer'): ?>
                            <div class="view-only-notice">
                                <i class="fas fa-info-circle"></i>
                                You are in view-only mode. You can browse events but cannot create, edit, or delete them.
                            </div>
                            <?php endif; ?>
                            <iframe class="calendar-iframe" id="calendarIframe" src="about:blank"></iframe>
                        </div>
                    </div>
                </div>
                
                <!-- Scanner Modal -->
<div class="modal-overlay" id="scannerModal">
    <div class="modal-container modal-scanner">
        <div class="modal-header">
            <div style="display: flex; gap: 10px; margin-left: auto;">
                <button class="modal-close" id="fullscreenScannerBtn" onclick="toggleScannerFullscreen()" style="background: rgba(255,255,255,0.2); width: 40px; height: 40px; border-radius: 50%; border: none; color: white; cursor: pointer; display: flex; align-items: center; justify-content: center;">
                    <i class="fas fa-expand"></i>
                </button>
                <button class="modal-close" onclick="closeScannerModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>
        <div class="modal-body" style="padding: 0;">
            <iframe class="scanner-iframe" id="scannerIframe" src="about:blank" loading="lazy" style="width: 100%; height: 100%; border: none;"></iframe>
        </div>
    </div>
</div>

                <!-- Viewer Tabs Content -->
                <?php if ($current_user_role === 'viewer'): ?>
                <div id="my_id" class="tab-content <?php echo $active_tab === 'my_id' ? 'active' : ''; ?>">
                    <div class="form-card">
                        <h2><i class="fas fa-id-card"></i> My Student ID Card</h2>
                        
                        <div class="student-id-card">
                            <div class="student-photo" id="student-photo-container">
                                <?php if ($student_photo_url): ?>
                                    <img src="<?php echo htmlspecialchars($student_photo_url); ?>" 
                                         alt="Student Photo" 
                                         id="student-photo-img">
                                <?php else: ?>
                                    <i class="fas fa-user-graduate" id="student-photo-placeholder"></i>
                                <?php endif; ?>
                            </div>
                            <div class="student-details">
                                <h2><?php echo htmlspecialchars($student_info['snames'] ?? $current_full_name); ?></h2>
                                <p><strong>Student ID:</strong> <span id="student-id-display"><?php echo htmlspecialchars($student_info['id'] ?? 'N/A'); ?></span></p>
                                <p><strong>Course:</strong> <?php echo htmlspecialchars($student_info['course'] ?? 'N/A'); ?></p>
                                <p><strong>Section:</strong> <?php echo htmlspecialchars($student_info['section'] ?? 'N/A'); ?></p>
                                <p><strong>RFID:</strong> <?php echo htmlspecialchars($student_info['rfid'] ?? 'Not assigned'); ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="my_fines" class="tab-content <?php echo $active_tab === 'my_fines' ? 'active' : ''; ?>">
                    <div class="form-card">
                        <h2><i class="fas fa-money-bill-wave"></i> My Fines</h2>
                        <p style="color: #4a5568; margin-bottom: 20px;">View your outstanding fines.</p>

                        <?php if (count($student_fines) > 0): ?>
                            <table class="fines-table">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Event</th>
                                        <th>Amount</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $total_fines = 0;
                                    foreach ($student_fines as $fine): 
                                        $total_fines += $fine['fine'];
                                    ?>
                                    <tr>
                                        <td><?php echo date('M j, Y', strtotime($fine['event_date'])); ?></td>
                                        <td><?php echo htmlspecialchars($fine['event_name']); ?></td>
                                        <td>₱<?php echo number_format($fine['fine'], 2); ?></td>
                                        <td>
                                            <span class="status-unpaid"><i class="fas fa-exclamation-circle"></i> Unpaid</span>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot style="background: #f8f9fa; font-weight: bold;">
                                    <tr>
                                        <td colspan="2" style="text-align: right;">Total:</td>
                                        <td>₱<?php echo number_format($total_fines, 2); ?></td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            </table>
                        <?php else: ?>
                            <div class="no-scans">
                                <i class="fas fa-check-circle fa-3x" style="color: #28a745;"></i>
                                <p>You have no fines. Great job!</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div id="my_attendance" class="tab-content <?php echo $active_tab === 'my_attendance' ? 'active' : ''; ?>">
                    <div class="form-card">
                        <h2><i class="fas fa-calendar-check"></i> My Attendance</h2>
                        <p style="color: #4a5568; margin-bottom: 20px;">View your attendance records.</p>

                        <?php if (count($student_attendance) > 0): ?>
                            <table class="scans-table">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Event</th>
                                        <th>Login AM</th>
                                        <th>Logout AM</th>
                                        <th>Login PM</th>
                                        <th>Logout PM</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($student_attendance as $attendance): ?>
                                    <tr>
                                        <td><?php echo date('M j, Y', strtotime($attendance['attendance_date'])); ?></td>
                                        <td><?php echo htmlspecialchars($attendance['events'] ?? 'N/A'); ?></td>
                                        <td><?php echo $attendance['login_am_time'] ?? '-'; ?></td>
                                        <td><?php echo $attendance['logout_am_time'] ?? '-'; ?></td>
                                        <td><?php echo $attendance['login_pm_time'] ?? '-'; ?></td>
                                        <td><?php echo $attendance['logout_pm_time'] ?? '-'; ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php else: ?>
                            <div class="no-scans">
                                <i class="fas fa-calendar-times fa-3x"></i>
                                <p>No attendance records found.</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Admin/Officer Tabs Content -->
                <?php if (in_array($current_user_role, ['admin', 'officer'])): ?>
                <!-- Scan Type Tabs -->
                <div class="scan-type-tabs" id="scan-type-tabs" style="display: none;">
                    <button class="scan-type-tab active" id="all-scan-tab" type="button" onclick="showScanType('all', this)">
                        <i class="fas fa-list"></i> All Records
                    </button>
                    <button class="scan-type-tab" id="today-scan-tab" type="button" onclick="showScanType('today', this)">
                        <i class="fas fa-calendar-day"></i> Today
                    </button>
                    <button class="scan-type-tab" id="yesterday-scan-tab" type="button" onclick="showScanType('yesterday', this)">
                        <i class="fas fa-calendar-alt"></i> Yesterday
                    </button>
                    <button class="scan-type-tab" id="custom-scan-tab" type="button" onclick="showScanType('custom', this)">
                        <i class="fas fa-search"></i> View Date
                    </button>
                    <button class="scan-type-tab clear-filter" type="button" onclick="clearFilter()">
                        <i class="fas fa-times"></i> Clear
                    </button>
                </div>

                <!-- Course, Section & Event Filter -->
                <div id="course-section-filter" style="display: none; margin-bottom: 20px; padding: 15px; background: #f8f9fa; border-radius: 5px; border: 1px solid #dee2e6;">
                    <div style="display: flex; gap: 20px; align-items: center; flex-wrap: wrap;">
                        <div>
                            <label for="custom-date"><i class="fas fa-calendar"></i> Date:</label>
                            <input
                                type="date"
                                id="custom-date"
                                onchange="handleScanDateChange()"
                                style="padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 4px; min-width: 180px;"
                            >
                        </div>
                        <div>
                            <label for="filter-course"><i class="fas fa-graduation-cap"></i> Course:</label>
                            <select id="filter-course">
                                <option value="">All</option>
                                <option value="BSIT">BSIT</option>
                            </select>
                        </div>
                        <div>
                            <label for="filter-section"><i class="fas fa-layer-group"></i> Section:</label>
                            <select id="filter-section">
                                <option value="">All</option>
                                <option value="1A">1A</option>
                                <option value="1B">1B</option>
                                <option value="1C">1C</option>
                                <option value="2A">2A</option>
                                <option value="2B">2B</option>
                                <option value="2C">2C</option>
                                <option value="3A">3A</option>
                                <option value="3B">3B</option>
                                <option value="3C">3C</option>
                                <option value="4A">4A</option>
                                <option value="4B">4B</option>
                                <option value="4C">4C</option>
                            </select>
                        </div>
                        <div>
                            <label for="filter-event"><i class="fas fa-calendar-check"></i> Event:</label>
                            <select id="filter-event">
                                <option value="">All</option>
                                <?php foreach ($event_options as $event_name): ?>
                                    <option value="<?php echo htmlspecialchars($event_name); ?>">
                                        <?php echo htmlspecialchars($event_name); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button onclick="applyCourseSectionFilter()" style="padding: 8px 16px; background: #007bff; color: white; border: none; border-radius: 4px;">
                            <i class="fas fa-filter"></i> Apply
                        </button>
                        <button onclick="clearCourseSectionFilter()" style="padding: 8px 16px; background: #6c757d; color: white; border: none; border-radius: 4px;">
                            <i class="fas fa-undo"></i> Clear
                        </button>
                    </div>
                </div>

                <!-- Student Registration Tab -->
                <div id="registration" class="tab-content <?php echo $active_tab === 'registration' ? 'active' : ''; ?>">
                    <div class="form-card">
                        <h2><i class="fas fa-user-graduate"></i> Student Registration</h2>

                        <!-- DIRECT MESSAGE DISPLAY FROM SESSION -->
                        <?php
                        // Check session directly for messages
                        if (isset($_SESSION['direct_message'])) {
                            $direct_msg = $_SESSION['direct_message'];
                            $direct_type = $_SESSION['direct_type'] ?? 'success';
                            unset($_SESSION['direct_message']);
                            unset($_SESSION['direct_type']);
                        ?>
                            <div style="padding: 15px 20px; margin-bottom: 25px; border-radius: 8px; font-weight: 500; display: flex; align-items: center; gap: 10px; 
                                <?php echo $direct_type === 'success' ? 
                                    'background: #d4edda; color: #155724; border-left: 5px solid #28a745;' : 
                                    'background: #f8d7da; color: #721c24; border-left: 5px solid #dc3545;'; ?>">
                                <i class="fas <?php echo $direct_type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>" style="font-size: 20px;"></i>
                                <span style="flex: 1;"><?php echo htmlspecialchars($direct_msg); ?></span>
                                <button type="button" style="background: none; border: none; font-size: 20px; cursor: pointer; color: inherit; opacity: 0.7;" onclick="this.parentElement.style.display='none'">&times;</button>
                            </div>
                        <?php } ?>

                        <!-- Original message display -->
                        <?php if ($message): ?>
                            <div class="message <?php echo $message_type; ?>" style="padding: 15px 20px; margin-bottom: 25px; border-radius: 8px; font-weight: 500; display: flex; align-items: center; gap: 10px; <?php echo $message_type === 'success' ? 'background: #d4edda; color: #155724; border-left: 5px solid #28a745;' : 'background: #f8d7da; color: #721c24; border-left: 5px solid #dc3545;'; ?>">
                                <i class="fas <?php echo $message_type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>" style="font-size: 20px;"></i>
                                <span style="flex: 1;"><?php echo htmlspecialchars($message); ?></span>
                                <button type="button" style="background: none; border: none; font-size: 20px; cursor: pointer; color: inherit; opacity: 0.7;" onclick="this.parentElement.style.display='none'">&times;</button>
                            </div>
                        <?php endif; ?>

                        <form method="post" action="">
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="rfid_number"><i class="fas fa-id-card"></i> RFID:</label>
                                    <input type="text" id="rfid_number" name="rfid_number" required
                                           placeholder="Scan RFID">
                                </div>
                                <div class="form-group">
                                    <label for="student_number"><i class="fas fa-id-badge"></i> Student #:</label>
                                    <input type="text" id="student_number" name="student_number" required
                                           placeholder="Enter number">
                                </div>
                            </div>
                            <div class="form-group">
                                <label for="name"><i class="fas fa-user"></i> Full Name:</label>
                                <input type="text" id="name" name="name" required
                                       placeholder="Enter full name">
                            </div>
                            <div class="form-row">
                                <div class="form-group">
                                    <label for="year_level">Course:</label>
                                    <select id="year_level" name="year_level" required>
                                        <option value="">Select</option>
                                        <option value="BSIT">BSIT</option>
                                        <option value="TBD">NO COURSE</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="section">Section:</label>
                                    <select id="section" name="section" required>
                                        <option value="">Select</option>
                                        <option value="1A">1A</option>
                                        <option value="1B">1B</option>
                                        <option value="1C">1C</option>
                                        <option value="2A">2A</option>
                                        <option value="2B">2B</option>
                                        <option value="2C">2C</option>
                                        <option value="3A">3A</option>
                                        <option value="3B">3B</option>
                                        <option value="3C">3C</option>
                                        <option value="4A">4A</option>
                                        <option value="4B">4B</option>
                                        <option value="4C">4C</option>
                                        <option value="TBD">NO SECTION</option>
                                    </select>
                                </div>
                            </div>
                            <div class="form-group">
                                <input type="submit" value="Register Student" class="submitstd-btn">
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Student Management Tab -->
                <div id="students" class="tab-content <?php echo $active_tab === 'students' ? 'active' : ''; ?>">
                    <div class="form-card">
                        <h2><i class="fas fa-users-cog"></i> Student Management</h2>
                        <p style="color: #4a5568; margin-bottom: 20px;">Manage registered students.</p>
                        
                        <!-- View Students Button -->
                        <div style="text-align: center;">
                            <a href="students_log.php" class="submit-btn" style="display: inline-block; text-decoration: none; padding: 16px 30px; background: linear-gradient(135deg, #667eea, #764ba2); color: white; border-radius: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: 1px; box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);">
                                <i class="fas fa-eye"></i> View Students
                            </a>
                        </div>
                        <div style="text-align: center;">
                            <a href="advancement.php" class="submit-btn" style="display: inline-block; text-decoration: none; padding: 16px 30px; background: linear-gradient(135deg, #667eea, #764ba2); color: white; border-radius: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: 1px; box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);">
                                📚 Section Updates
                            </a>
                        </div>
                        <div style="text-align: center;">
                            <a href="itso_ids.php" class="submit-btn" style="display: inline-block; text-decoration: none; padding: 16px 30px; background: linear-gradient(135deg, #667eea, #764ba2); color: white; border-radius: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: 1px; box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);">
                                🔍 ID Status
                            </a>
                        </div>
                    </div>
                </div>

                <!-- Scan Report Tab -->
                <div id="scans" class="tab-content <?php echo $active_tab === 'scans' ? 'active' : ''; ?>">
                    <div class="form-card">
                        <h2><i class="fas fa-chart-bar"></i> Scan Records</h2>
                        <p style="color: #4a5568; margin-bottom: 20px;">RFID scan records.</p>
                        <div id="recent-scans">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; height:auto">
                                <h3 style="margin: 0;"><i class="fas fa-clock"></i> Attendance</h3>
                                <button id="download-scan-pdf-btn" onclick="downloadScanReportPDF()">
                                    <i class="fas fa-download"></i> PDF
                                </button>
                            </div>
                            <div id="scan-report-content" style="height: 600px; overflow-y: auto; overflow-x: auto;">
                                <?php
                                if (function_exists('getRecentAttendance')) {
                                    $current_page = isset($_GET['scan_page']) ? (int)$_GET['scan_page'] : 1;
                                    $records_per_page = 20;
                                    $offset = ($current_page - 1) * $records_per_page;
                                    
                                    $total_records = getTotalAttendanceCount();
                                    $total_pages = ceil($total_records / $records_per_page);
                                    
                                    $recent = getRecentAttendance($records_per_page, $offset);
                                    
                                    if (count($recent) > 0): ?>
                                        <table class="scans-table">
                                            <thead>
                                                <tr>
                                                    <th>Date</th>
                                                    <th>Event</th>
                                                    <th>Student</th>
                                                    <th>Course</th>
                                                    <th>Section</th>
                                                    <th>AM In</th>
                                                    <th>AM Out</th>
                                                    <th>PM In</th>
                                                    <th>PM Out</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                            <?php foreach ($recent as $a): ?>
                                            <tr>
                                                <td><?php echo date('M j, Y', strtotime($a['attendance_date'])); ?></td>
                                                <td><?php echo htmlspecialchars($a['events'] ?: 'N/A'); ?></td>
                                                <td><?php echo htmlspecialchars($a['snames']); ?></td>
                                                <td><?php echo htmlspecialchars($a['course']); ?></td>
                                                <td><?php echo htmlspecialchars($a['section']); ?></td>
                                                <td><?php echo $a['login_am_time'] ?: '-'; ?></td>
                                                <td><?php echo $a['logout_am_time'] ?: '-'; ?></td>
                                                <td><?php echo $a['login_pm_time'] ?: '-'; ?></td>
                                                <td><?php echo $a['logout_pm_time'] ?: '-'; ?></td>
                                            </tr>
                                            <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                        
                                        <?php if ($total_pages > 1): ?>
                                        <div class="pagination">
                                            <?php if ($current_page > 1): ?>
                                                <button type="button" class="pagination-btn" onclick="loadScanPage(1)" title="First Page">&laquo;&laquo;</button>
                                                <button type="button" class="pagination-btn" onclick="loadScanPage(<?php echo ($current_page - 1); ?>)">&laquo;</button>
                                            <?php endif; ?>
                                            
                                            <?php
                                            $start_page = max(1, $current_page - 2);
                                            $end_page = min($total_pages, $current_page + 2);
                                            
                                            if ($start_page > 1) echo '<span class="pagination-btn">...</span>';
                                            
                                            for ($i = $start_page; $i <= $end_page; $i++): ?>
                                                <button type="button"
                                                   onclick="loadScanPage(<?php echo $i; ?>)"
                                                   class="pagination-btn <?php echo $i == $current_page ? 'active' : ''; ?>">
                                                    <?php echo $i; ?>
                                                </button>
                                            <?php endfor; ?>
                                            
                                            <?php if ($end_page < $total_pages) echo '<span class="pagination-btn">...</span>'; ?>
                                            
                                            <?php if ($current_page < $total_pages): ?>
                                                <button type="button" class="pagination-btn" onclick="loadScanPage(<?php echo ($current_page + 1); ?>)">&raquo;</button>
                                                <button type="button" class="pagination-btn" onclick="loadScanPage(<?php echo $total_pages; ?>)" title="Last Page">&raquo;&raquo;</button>
                                            <?php endif; ?>
                                        </div>
                                        <?php endif; ?>
                                        
                                    <?php else: ?>
                                        <div class="no-scans">No records found.</div>
                                    <?php endif;
                                } ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- User Accounts Tab (Admin Only) -->
                <?php if ($current_user_role === 'admin'): ?>
                <div id="users" class="tab-content <?php echo $active_tab === 'users' ? 'active' : ''; ?>">
                    <div class="form-card">
                        <h2><i class="fas fa-user-lock"></i> User Accounts</h2>
                        <p style="color: #4a5568; margin-bottom: 20px;">See recently created user accounts.</p>

                        <div class="modal-overlay" id="syncSummaryModal">
                            <div class="modal-container" style="max-width: 920px; width: min(92vw, 920px);">
                                <div class="modal-header">
                                    <div>
                                        <h3 style="margin: 0; color: #1e293b;">Sync Summary</h3>
                                        <p id="syncSummarySubtitle" style="margin: 6px 0 0; color: #64748b; font-size: 14px;">Latest database sync result</p>
                                    </div>
                                    <button class="modal-close" onclick="closeSyncSummaryModal()">
                                        <i class="fas fa-times"></i>
                                    </button>
                                </div>
                                <div class="modal-body" style="padding: 20px;">
                                    <div id="syncSummaryTotals" style="display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 16px;"></div>
                                    <div style="overflow-x: auto;">
                                        <table class="users-table" id="syncSummaryTable">
                                            <thead>
                                                <tr>
                                                    <th>Table</th>
                                                    <th>Inserted</th>
                                                    <th>Updated</th>
                                                    <th>Deleted</th>
                                                    <th>Skipped</th>
                                                    <th>Failed</th>
                                                </tr>
                                            </thead>
                                            <tbody id="syncSummaryTableBody"></tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <?php if (count($recent_users) > 0): ?>
                        <h3 style="margin: 30px 0 20px;">Recent Users</h3>
                        <table class="users-table">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Username</th>
                                    <th>Student ID</th>
                                    <th>Role</th>
                                    <th>Created</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($recent_users as $user): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($user['full_name']); ?></td>
                                <td><?php echo htmlspecialchars($user['username']); ?></td>
                                <td>
                                    <?php if ($user['student_id']): ?>
                                        <span class="student-id-badge">
                                            <i class="fas fa-id-card"></i> <?php echo htmlspecialchars($user['student_id']); ?>
                                        </span>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                 </td>
                                 <td>
                                    <span class="role-badge <?php echo $user['role']; ?>">
                                        <i class="fas fa-<?php echo $user['role'] === 'admin' ? 'crown' : ($user['role'] === 'officer' ? 'user-tie' : 'user-graduate'); ?>"></i>
                                        <?php echo ucfirst($user['role']); ?>
                                    </span>
                                 </td>
                                 <td><?php echo date('M j, Y', strtotime($user['created_at'])); ?></td>
                             </tr>
                            <?php endforeach; ?>
                            </tbody>
                         </table>
                        <?php endif; ?>
                    </div>
                </div>

                <div id="sync" class="tab-content <?php echo $active_tab === 'sync' ? 'active' : ''; ?>">
                    <div class="form-card">
                        <h2><i class="fas fa-database"></i> Database Sync</h2>
                        <p style="color: #4a5568; margin-bottom: 20px;">Sync selected local tables with the online database.</p>

                        <div style="margin: 25px 0; padding: 20px; border: 1px solid #e2e8f0; border-radius: 12px; background: #f8fafc;">
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap;">
                                <div style="flex: 1; min-width: 240px;">
                                    <h3 style="margin: 0; color: #1a202c;">Database Sync</h3>
                                </div>
                                <button
                                    type="button"
                                    id="syncSectionToggle"
                                    onclick="toggleSyncSection()"
                                    aria-expanded="true"
                                    style="width: 38px; height: 38px; border: 1px solid #cbd5e1; border-radius: 999px; background: #ffffff; color: #334155; cursor: pointer; font-size: 20px; font-weight: 700; line-height: 1;"
                                >^</button>
                            </div>

                            <div id="syncSectionContent" style="margin-top: 16px;">
                                <?php if (!empty($sync_table_columns)): ?>
                                <div style="width: 100%; margin-top: 4px; padding: 16px; border-radius: 10px; background: #ffffff; border: 1px solid #dbeafe;">
                                    <div style="display: flex; justify-content: space-between; gap: 12px; align-items: center; flex-wrap: wrap;">
                                        <strong style="color: #1e3a8a;">Choose tables to sync for this run</strong>
                                        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                            <button type="button" onclick="setAllSyncTables(true)" style="padding: 6px 12px; border-radius: 999px; border: 1px solid #93c5fd; background: #eff6ff; color: #1d4ed8; cursor: pointer;">Select all</button>
                                            <button type="button" onclick="setAllSyncTables(false)" style="padding: 6px 12px; border-radius: 999px; border: 1px solid #cbd5e1; background: #f8fafc; color: #334155; cursor: pointer;">Clear all</button>
                                        </div>
                                    </div>
                                    <p style="margin: 10px 0 0; color: #64748b; font-size: 13px; line-height: 1.5;">
                                        Choose which table groups to include in this sync run. If nothing is unchecked, all available table groups will sync.
                                    </p>

                                    <div style="margin-top: 14px; display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 14px;">
                                        <?php foreach ($sync_table_columns as $syncTableIndex => $sync_table_option): ?>
                                            <?php
                                            $tableName = $sync_table_option['table'];
                                            $visibleTableLabel = $sync_table_aliases[$tableName] ?? ('Sync Group ' . ($syncTableIndex + 1));
                                            $isChecked = empty($selected_sync_tables) || in_array($tableName, $selected_sync_tables, true);
                                            ?>
                                            <div class="sync-table-config" data-sync-table="<?php echo htmlspecialchars($tableName); ?>" style="padding: 14px; border: 1px solid #e2e8f0; border-radius: 10px; background: #f8fafc;">
                                                <label style="display: flex; align-items: center; gap: 10px; cursor: pointer;">
                                                    <input
                                                        type="checkbox"
                                                        class="sync-table-checkbox"
                                                        data-sync-table="<?php echo htmlspecialchars($tableName); ?>"
                                                        value="<?php echo htmlspecialchars($tableName); ?>"
                                                        <?php echo $isChecked ? 'checked' : ''; ?>
                                                    >
                                                    <span>
                                                        <strong style="color: #0f172a; display: block;"><?php echo htmlspecialchars($visibleTableLabel); ?></strong>
                                                    </span>
                                                </label>
                                                <div style="margin-top: 10px; display: flex; gap: 6px;">
                                                    <button type="button" onclick="setTableSyncSelection('<?php echo htmlspecialchars($tableName, ENT_QUOTES); ?>', true)" style="padding: 4px 8px; border-radius: 999px; border: 1px solid #bfdbfe; background: #eff6ff; color: #1d4ed8; cursor: pointer; font-size: 12px;">Include</button>
                                                    <button type="button" onclick="setTableSyncSelection('<?php echo htmlspecialchars($tableName, ENT_QUOTES); ?>', false)" style="padding: 4px 8px; border-radius: 999px; border: 1px solid #cbd5e1; background: #ffffff; color: #475569; cursor: pointer; font-size: 12px;">Skip</button>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <?php endif; ?>
                                <div style="display: flex; gap: 12px; flex-wrap: wrap;">
                                    <form method="post" action="sync_handler.php" onsubmit="return startDatabaseSync(event, 'push_to_online');" style="margin: 0;">
                                        <input type="hidden" name="sync_action" value="push_to_online">
                                        <input type="hidden" name="sync_csrf_token" value="<?php echo htmlspecialchars($_SESSION['sync_csrf_token']); ?>">
                                        <button type="submit" class="sync-action-btn" style="padding: 10px 18px; border: none; border-radius: 8px; background: #2563eb; color: white; font-weight: 600; cursor: pointer;">
                                            <i class="fas fa-cloud-upload-alt"></i> Sync to Online
                                        </button>
                                    </form>

                                    <form method="post" action="sync_handler.php" onsubmit="return startDatabaseSync(event, 'pull_from_online');" style="margin: 0;">
                                        <input type="hidden" name="sync_action" value="pull_from_online">
                                        <input type="hidden" name="sync_csrf_token" value="<?php echo htmlspecialchars($_SESSION['sync_csrf_token']); ?>">
                                        <button type="submit" class="sync-action-btn" style="padding: 10px 18px; border: none; border-radius: 8px; background: #0f766e; color: white; font-weight: 600; cursor: pointer;">
                                            <i class="fas fa-cloud-download-alt"></i> Sync to Local from Online
                                        </button>
                                    </form>
                                </div>
                            </div>

                            <div style="margin-top: 12px; color: #64748b; font-size: 14px;">
                                Remote credentials are read from <code>config/sync_config.php</code>. Sync activity is logged to <code>logs/db_sync.log</code>.
                            </div>

                            <div id="syncProgressPanel" style="display: none; margin-top: 18px; padding: 16px; border-radius: 10px; background: #eff6ff; border: 1px solid #bfdbfe;">
                                <div style="display: flex; justify-content: space-between; gap: 12px; align-items: center; flex-wrap: wrap;">
                                    <strong id="syncProgressTitle" style="color: #1e3a8a;">Sync in progress...</strong>
                                    <span id="syncProgressPercent" style="color: #1d4ed8; font-weight: 700;">0%</span>
                                </div>
                                <div style="margin-top: 12px; width: 100%; height: 12px; border-radius: 999px; background: #dbeafe; overflow: hidden;">
                                    <div id="syncProgressBar" style="width: 0%; height: 100%; background: linear-gradient(90deg, #2563eb 0%, #0f766e 100%); transition: width 0.25s ease;"></div>
                                </div>
                                <div id="syncProgressMessage" style="margin-top: 12px; color: #334155; line-height: 1.5;">Preparing sync...</div>
                                <div id="syncProgressStats" style="margin-top: 8px; color: #475569; font-size: 14px;">Processed 0 of 0 candidate rows.</div>
                            </div>

                            <?php if ($sync_feedback): ?>
                                <div style="padding: 15px 20px; margin-top: 20px; border-radius: 8px; font-weight: 500; display: flex; align-items: center; gap: 10px; <?php echo $sync_feedback['type'] === 'success' ? 'background: #d4edda; color: #155724; border-left: 5px solid #28a745;' : 'background: #f8d7da; color: #721c24; border-left: 5px solid #dc3545;'; ?>">
                                    <i class="fas <?php echo $sync_feedback['type'] === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>" style="font-size: 20px;"></i>
                                    <span style="flex: 1;"><?php echo htmlspecialchars($sync_feedback['message']); ?></span>
                                    <button type="button" style="background: none; border: none; font-size: 20px; cursor: pointer; color: inherit; opacity: 0.7;" onclick="this.parentElement.style.display='none'">&times;</button>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($sync_result['tables'])): ?>
                                <div style="margin-top: 20px;">
                                    <div style="display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 15px;">
                                        <span style="padding: 6px 12px; border-radius: 999px; background: #dbeafe; color: #1d4ed8; font-weight: 600;">Inserted: <?php echo (int)$sync_result['totals']['inserted']; ?></span>
                                        <span style="padding: 6px 12px; border-radius: 999px; background: #dcfce7; color: #166534; font-weight: 600;">Updated: <?php echo (int)$sync_result['totals']['updated']; ?></span>
                                        <span style="padding: 6px 12px; border-radius: 999px; background: #fef3c7; color: #92400e; font-weight: 600;">Skipped: <?php echo (int)$sync_result['totals']['skipped']; ?></span>
                                        <span style="padding: 6px 12px; border-radius: 999px; background: #fee2e2; color: #991b1b; font-weight: 600;">Failed: <?php echo (int)$sync_result['totals']['failed']; ?></span>
                                    </div>

                                    <div style="overflow-x: auto;">
                                        <table class="users-table">
                                            <thead>
                                                <tr>
                                                    <th>Table</th>
                                                    <th>Inserted</th>
                                                    <th>Updated</th>
                                                    <th>Skipped</th>
                                                    <th>Failed</th>
                                                    <th>Notes</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                            <?php foreach ($sync_result['tables'] as $table_sync): ?>
                                                <?php $visibleResultTableLabel = $sync_table_aliases[$table_sync['table']] ?? 'Sync Group'; ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars($visibleResultTableLabel); ?></td>
                                                    <td><?php echo (int)$table_sync['inserted']; ?></td>
                                                    <td><?php echo (int)$table_sync['updated']; ?></td>
                                                    <td><?php echo (int)$table_sync['skipped']; ?></td>
                                                    <td><?php echo (int)$table_sync['failed']; ?></td>
                                                    <td>
                                                        <?php
                                                        $syncNotes = [];
                                                        foreach (($table_sync['notes'] ?? []) as $note) {
                                                            if (stripos($note, 'Selected columns:') === 0) {
                                                                continue;
                                                            }

                                                            if (stripos($note, 'Incremental sync using ') === 0) {
                                                                $syncNotes[] = 'Incremental sync enabled';
                                                                continue;
                                                            }

                                                            $syncNotes[] = $note;
                                                        }
                                                        foreach (array_slice(($table_sync['errors'] ?? []), 0, 2) as $error) {
                                                            $syncNotes[] = $error;
                                                        }
                                                        echo htmlspecialchars($syncNotes ? implode(' | ', $syncNotes) : 'OK');
                                                        ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script>
    function showTab(tabName, element) {
        // Hide all tab contents
        var contents = document.getElementsByClassName('tab-content');
        for (var i = 0; i < contents.length; i++) {
            contents[i].classList.remove('active');
        }
        
        // Remove active from all sidebar tabs
        var tabs = document.getElementsByClassName('sidebar-tab');
        for (var i = 0; i < tabs.length; i++) {
            tabs[i].classList.remove('active');
        }
        
        // Show selected
        document.getElementById(tabName).classList.add('active');
        element.classList.add('active');
        
        // Update URL without page reload (for bookmarking)
        var url = new URL(window.location);
        url.searchParams.set('tab', tabName);
        window.history.pushState({}, '', url);
        
        // Handle scan tabs visibility
        var scanTabs = document.getElementById('scan-type-tabs');
        var courseFilter = document.getElementById('course-section-filter');
        
        if (tabName === 'scans') {
            if (scanTabs) scanTabs.style.display = 'flex';
            if (courseFilter) courseFilter.style.display = 'block';
            loadScanData('all');
        } else {
            if (scanTabs) scanTabs.style.display = 'none';
            if (courseFilter) courseFilter.style.display = 'none';
        }

        closeMobileSidebar();
    }

    function toggleMobileSidebar() {
        var sidebar = document.getElementById('dashboardSidebar');
        var toggle = document.querySelector('.mobile-menu-toggle');
        var isOpen = sidebar && sidebar.classList.contains('mobile-open');

        if (isOpen) {
            closeMobileSidebar();
        } else {
            openMobileSidebar();
        }

        if (toggle && sidebar) {
            toggle.setAttribute('aria-expanded', sidebar.classList.contains('mobile-open') ? 'true' : 'false');
        }
    }

    function openMobileSidebar() {
        var sidebar = document.getElementById('dashboardSidebar');
        var toggle = document.querySelector('.mobile-menu-toggle');

        if (!sidebar) return;

        sidebar.classList.add('mobile-open');
        document.body.classList.add('mobile-nav-open');

        if (toggle) {
            toggle.setAttribute('aria-expanded', 'true');
        }
    }

    function closeMobileSidebar() {
        var sidebar = document.getElementById('dashboardSidebar');
        var toggle = document.querySelector('.mobile-menu-toggle');

        if (sidebar) {
            sidebar.classList.remove('mobile-open');
        }

        document.body.classList.remove('mobile-nav-open');

        if (toggle) {
            toggle.setAttribute('aria-expanded', 'false');
        }
    }

    var syncEventSource = null;
    var syncRunning = false;
    var syncTableLabels = <?php echo json_encode($sync_table_aliases, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    var initialSyncSummary = <?php echo json_encode($sync_result_for_modal, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    var initialDashboardTab = <?php echo json_encode($active_tab, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    var pendingSyncRedirectUrl = null;

    function toggleSyncSection(forceExpand) {
        var content = document.getElementById('syncSectionContent');
        var button = document.getElementById('syncSectionToggle');

        if (!content || !button) {
            return;
        }

        var shouldExpand = typeof forceExpand === 'boolean'
            ? forceExpand
            : content.style.display === 'none';

        content.style.display = shouldExpand ? 'block' : 'none';
        button.textContent = shouldExpand ? '^' : 'v';
        button.setAttribute('aria-expanded', shouldExpand ? 'true' : 'false');
        button.title = shouldExpand ? 'Collapse database sync' : 'Expand database sync';
    }

    function openSyncSummaryModal(summary) {
        var modal = document.getElementById('syncSummaryModal');
        var subtitle = document.getElementById('syncSummarySubtitle');
        var totals = document.getElementById('syncSummaryTotals');
        var tableBody = document.getElementById('syncSummaryTableBody');

        if (!modal || !subtitle || !totals || !tableBody || !summary) {
            return;
        }

        var summaryTotals = summary.totals || {};
        var tables = Array.isArray(summary.tables) ? summary.tables : [];
        var startedAt = summary.started_at || '';
        var finishedAt = summary.finished_at || '';

        subtitle.textContent = finishedAt
            ? 'Started ' + startedAt + ' | Finished ' + finishedAt
            : 'Latest database sync result';

        totals.innerHTML = [
            renderSyncSummaryChip('Inserted', summaryTotals.inserted || 0, '#dbeafe', '#1d4ed8'),
            renderSyncSummaryChip('Updated', summaryTotals.updated || 0, '#dcfce7', '#166534'),
            renderSyncSummaryChip('Deleted', summaryTotals.deleted || 0, '#fee2e2', '#991b1b'),
            renderSyncSummaryChip('Skipped', summaryTotals.skipped || 0, '#fef3c7', '#92400e'),
            renderSyncSummaryChip('Failed', summaryTotals.failed || 0, '#fce7f3', '#9d174d')
        ].join('');

        tableBody.innerHTML = '';

        for (var i = 0; i < tables.length; i++) {
            var table = tables[i] || {};
            var row = document.createElement('tr');
            var tableName = table.table || 'Table';
            var label = syncTableLabels[tableName] || tableName;

            row.innerHTML =
                '<td>' + escapeHtml(label) + '</td>' +
                '<td>' + Number(table.inserted || 0) + '</td>' +
                '<td>' + Number(table.updated || 0) + '</td>' +
                '<td>' + Number(table.deleted || 0) + '</td>' +
                '<td>' + Number(table.skipped || 0) + '</td>' +
                '<td>' + Number(table.failed || 0) + '</td>';

            tableBody.appendChild(row);
        }

        modal.classList.add('active');
    }

    function closeSyncSummaryModal() {
        var modal = document.getElementById('syncSummaryModal');
        if (modal) {
            modal.classList.remove('active');
        }

        if (pendingSyncRedirectUrl) {
            var redirectUrl = pendingSyncRedirectUrl;
            pendingSyncRedirectUrl = null;
            window.location.href = redirectUrl;
        }
    }

    function renderSyncSummaryChip(label, value, backgroundColor, textColor) {
        return '<span style="padding: 6px 12px; border-radius: 999px; background: '
            + backgroundColor
            + '; color: '
            + textColor
            + '; font-weight: 600;">'
            + escapeHtml(label)
            + ': '
            + Number(value || 0)
            + '</span>';
    }

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function confirmDatabaseSync(message) {
        return window.confirm(message + '\n\nThis action will upsert records and will not delete rows automatically.');
    }

    function buildSyncSelectionParams() {
        var params = new URLSearchParams();
        var checkedTables = document.querySelectorAll('.sync-table-checkbox:checked');

        for (var i = 0; i < checkedTables.length; i++) {
            if (checkedTables[i].value) {
                params.append('sync_tables[]', checkedTables[i].value);
            }
        }

        return params;
    }

    function setAllSyncTables(checked) {
        var checkboxes = document.querySelectorAll('.sync-table-checkbox');
        for (var i = 0; i < checkboxes.length; i++) {
            checkboxes[i].checked = checked;
        }
    }

    function setTableSyncSelection(tableName, checked) {
        var checkboxes = document.querySelectorAll('.sync-table-checkbox');
        for (var i = 0; i < checkboxes.length; i++) {
            if (checkboxes[i].value === tableName) {
                checkboxes[i].checked = checked;
            }
        }
    }

    function startDatabaseSync(event, action) {
        if (event) {
            event.preventDefault();
        }

        if (syncRunning) {
            return false;
        }

        var confirmMessage = action === 'push_to_online'
            ? 'Sync local data to the online database?'
            : 'Pull online data into the local database?';

        if (!confirmDatabaseSync(confirmMessage)) {
            return false;
        }

        syncRunning = true;
        toggleSyncButtons(true);
        updateSyncProgress({
            percent: 2,
            message: 'Opening sync stream...',
            processed: 0,
            total: 0
        });

        var token = <?php echo json_encode($_SESSION['sync_csrf_token']); ?>;
        var syncSelectionParams = buildSyncSelectionParams();
        var url = 'sync_stream.php?sync_action=' + encodeURIComponent(action)
            + '&sync_csrf_token=' + encodeURIComponent(token)
            + (syncSelectionParams.toString() ? '&' + syncSelectionParams.toString() : '')
            + '&_=' + Date.now();

        syncEventSource = new EventSource(url);

        syncEventSource.addEventListener('progress', function (streamEvent) {
            var data = JSON.parse(streamEvent.data);
            updateSyncProgress(data);
        });

        syncEventSource.addEventListener('complete', function (streamEvent) {
            var data = JSON.parse(streamEvent.data);
            updateSyncProgress({
                percent: 100,
                message: data.message || 'Sync completed.',
                processed: (data.summary && data.summary.totals && data.summary.totals.processed) || 0,
                total: (data.summary && data.summary.totals && data.summary.totals.total_candidates) || 0
            });
            finishSyncStream();
            if (data.summary) {
                pendingSyncRedirectUrl = null;
                openSyncSummaryModal(data.summary);
            } else {
                window.location.href = 'dashboard.php?tab=sync';
            }
        });

        syncEventSource.addEventListener('failure', function (streamEvent) {
            var data = JSON.parse(streamEvent.data);
            updateSyncProgress({
                percent: 100,
                message: data.message || 'Sync failed.',
                processed: 0,
                total: 0
            });
            finishSyncStream();
        });

        syncEventSource.onerror = function () {
            if (!syncRunning) {
                return;
            }

            updateSyncProgress({
                percent: 100,
                message: 'Sync connection ended unexpectedly. Please reload and check the latest result.',
                processed: 0,
                total: 0
            });
            finishSyncStream();
        };

        return false;
    }

    function updateSyncProgress(data) {
        var panel = document.getElementById('syncProgressPanel');
        var bar = document.getElementById('syncProgressBar');
        var percent = document.getElementById('syncProgressPercent');
        var message = document.getElementById('syncProgressMessage');
        var stats = document.getElementById('syncProgressStats');

        if (!panel || !bar || !percent || !message || !stats) {
            return;
        }

        var progressValue = typeof data.percent === 'number' ? data.percent : 0;
        var processed = typeof data.processed === 'number' ? data.processed : 0;
        var total = typeof data.total === 'number' ? data.total : 0;

        panel.style.display = 'block';
        toggleSyncSection(true);
        bar.style.width = Math.max(0, Math.min(100, progressValue)) + '%';
        percent.textContent = Math.max(0, Math.min(100, progressValue)) + '%';
        message.textContent = data.message || 'Sync in progress...';
        stats.textContent = 'Processed ' + processed + ' of ' + total + ' candidate rows.';
    }

    function toggleSyncButtons(disabled) {
        var buttons = document.querySelectorAll('.sync-action-btn');
        for (var i = 0; i < buttons.length; i++) {
            buttons[i].disabled = disabled;
            buttons[i].style.opacity = disabled ? '0.65' : '1';
            buttons[i].style.cursor = disabled ? 'not-allowed' : 'pointer';
        }
    }

    function finishSyncStream() {
        syncRunning = false;
        toggleSyncButtons(false);

        if (syncEventSource) {
            syncEventSource.close();
            syncEventSource = null;
        }
    }

    if (initialSyncSummary && initialDashboardTab === 'sync') {
        window.setTimeout(function () {
            openSyncSummaryModal(initialSyncSummary);
        }, 120);
    }

    // Global variable to track current filter
    var currentScanType = 'all';
    var currentScanPage = 1;

    function showScanType(type, element) {
        var tabs = document.getElementsByClassName('scan-type-tab');
        for (var i = 0; i < tabs.length; i++) {
            tabs[i].classList.remove('active');
        }
        
        element.classList.add('active');
        currentScanType = type;
        currentScanPage = 1;
        loadScanData(type, 1);
    }

    function setActiveScanTab(type) {
        var tabIds = {
            all: 'all-scan-tab',
            today: 'today-scan-tab',
            yesterday: 'yesterday-scan-tab',
            custom: 'custom-scan-tab'
        };
        var matchingTab = document.getElementById(tabIds[type] || '');

        if (matchingTab) {
            showScanType(type, matchingTab);
            return true;
        }

        return false;
    }

    function handleScanDateChange() {
        var customDate = document.getElementById('custom-date');
        if (!customDate) return;

        if (customDate.value) {
            setActiveScanTab('custom');
        } else if (currentScanType === 'custom') {
            setActiveScanTab('all');
        }
    }

    function loadScanPage(page) {
        currentScanPage = Math.max(1, parseInt(page, 10) || 1);
        loadScanData(currentScanType, currentScanPage);
    }

    function loadScanData(scanType, page) {
        var contentElement = document.getElementById('scan-report-content');
        if (!contentElement) return;
        
        currentScanType = scanType || currentScanType;
        currentScanPage = Math.max(1, parseInt(page, 10) || currentScanPage || 1);
        contentElement.innerHTML = '<div class="loading"></div>';
        
        var url = 'scan_record.php?type=' + encodeURIComponent(currentScanType)
            + '&page=' + encodeURIComponent(currentScanPage);
        
        if (currentScanType === 'custom') {
            var customDate = document.getElementById('custom-date').value;
            if (customDate) {
                url = 'scan_record.php?date=' + encodeURIComponent(customDate)
                    + '&page=' + encodeURIComponent(currentScanPage);
            } else {
                alert('Please select a date first');
                return;
            }
        }
        
        var course = document.getElementById('filter-course')?.value || '';
        var section = document.getElementById('filter-section')?.value || '';
        var eventName = document.getElementById('filter-event')?.value || '';
        
        if (course) url += '&course=' + encodeURIComponent(course);
        if (section) url += '&section=' + encodeURIComponent(section);
        if (eventName) url += '&event=' + encodeURIComponent(eventName);
        
        fetch(url)
            .then(response => response.text())
            .then(data => {
                contentElement.innerHTML = data;
            })
            .catch(error => {
                contentElement.innerHTML = '<div style="color:red; text-align:center; padding:20px;">Error loading data</div>';
            });
    }

    function clearFilter() {
        var customDate = document.getElementById('custom-date');
        if (customDate) customDate.value = '';
        
        var firstScanTab = document.querySelector('.scan-type-tab');
        if (firstScanTab) {
            showScanType('all', firstScanTab);
        }
    }

    function applyCourseSectionFilter() {
        currentScanPage = 1;
        var customDate = document.getElementById('custom-date');
        if (customDate && customDate.value) {
            setActiveScanTab('custom');
            return;
        }

        loadScanData(currentScanType, 1);
    }

    function clearCourseSectionFilter() {
        document.getElementById('custom-date').value = '';
        document.getElementById('filter-course').value = '';
        document.getElementById('filter-section').value = '';
        document.getElementById('filter-event').value = '';
        currentScanPage = 1;
        setActiveScanTab('all');
    }

    function downloadScanReportPDF() {
        var scanType = currentScanType || 'all';
        var customDate = document.getElementById('custom-date')?.value || '';
        var course = document.getElementById('filter-course')?.value || '';
        var section = document.getElementById('filter-section')?.value || '';
        var eventName = document.getElementById('filter-event')?.value || '';
        
        var url = 'generatepdf.php?type=attendance&filter=' + encodeURIComponent(scanType);
        
        if (scanType === 'custom' && customDate) {
            url += '&date=' + encodeURIComponent(customDate);
        }
        
        if (course) url += '&course=' + encodeURIComponent(course);
        if (section) url += '&section=' + encodeURIComponent(section);
        if (eventName) url += '&event=' + encodeURIComponent(eventName);
        
        window.open(url, '_blank');
    }

    // Events Modal Functions
    function openEventsModal() {
        var modal = document.getElementById('eventsModal');
        var iframe = document.getElementById('calendarIframe');
        
        if (!modal || !iframe) return;
        
        iframe.src = 'itso_calendar.php';
        modal.classList.add('active');
        document.body.style.overflow = 'hidden';
    }

    function closeEventsModal() {
        var modal = document.getElementById('eventsModal');
        var iframe = document.getElementById('calendarIframe');
        
        if (modal) modal.classList.remove('active');
        document.body.style.overflow = '';
        document.documentElement.style.overflowY = 'auto';
        
        setTimeout(function() {
            if (iframe) iframe.src = 'about:blank';
        }, 300);
    }

    // Scanner Modal Functions
    function openScannerModal() {
        console.log('Opening scanner modal');
        var modal = document.getElementById('scannerModal');
        var iframe = document.getElementById('scannerIframe');
        
        if (!modal) {
            console.error('Scanner modal not found');
            alert('Scanner modal not found. Please check the page.');
            return;
        }
        
        if (!iframe) {
            console.error('Scanner iframe not found');
            alert('Scanner iframe not found. Please check the page.');
            return;
        }
        
        // Reload scanner.php when opening with cache-busting parameter
        var timestamp = new Date().getTime();
        iframe.src = 'scanner.php?' + timestamp;
        
        // Show modal
        modal.classList.add('active');
        document.body.style.overflow = 'hidden';
        
        console.log('Scanner modal opened');
    }

    function closeScannerModal() {
        console.log('Closing scanner modal');
        var modal = document.getElementById('scannerModal');
        var iframe = document.getElementById('scannerIframe');
        
        if (modal) {
            modal.classList.remove('active');
        }
        
        // Restore body scrolling
        document.body.style.overflow = '';
        document.documentElement.style.overflowY = 'auto';
        
        // Clear iframe content
        if (iframe) {
            iframe.src = 'about:blank';
        }
        
        // Refresh scan data if on scans tab
        var activeTab = document.querySelector('.tab-content.active');
        if (activeTab && activeTab.id === 'scans' && typeof loadScanData === 'function') {
            loadScanData(currentScanType);
        }
    }
        
        // Full-screen toggle for scanner modal
function toggleScannerFullscreen() {
    const modalContainer = document.querySelector('#scannerModal .modal-container');
    const fullscreenBtn = document.getElementById('fullscreenScannerBtn');
    const icon = fullscreenBtn.querySelector('i');
    
    if (!document.fullscreenElement) {
        // Enter fullscreen
        if (modalContainer.requestFullscreen) {
            modalContainer.requestFullscreen();
        } else if (modalContainer.webkitRequestFullscreen) {
            modalContainer.webkitRequestFullscreen();
        } else if (modalContainer.msRequestFullscreen) {
            modalContainer.msRequestFullscreen();
        }
        
        // Change icon to compress
        icon.className = 'fas fa-compress';
        
        // Add fullscreen change event listener
        document.addEventListener('fullscreenchange', handleFullscreenChange);
        document.addEventListener('webkitfullscreenchange', handleFullscreenChange);
        document.addEventListener('msfullscreenchange', handleFullscreenChange);
    } else {
        // Exit fullscreen
        if (document.exitFullscreen) {
            document.exitFullscreen();
        } else if (document.webkitExitFullscreen) {
            document.webkitExitFullscreen();
        } else if (document.msExitFullscreen) {
            document.msExitFullscreen();
        }
    }
}

function handleFullscreenChange() {
    const fullscreenBtn = document.getElementById('fullscreenScannerBtn');
    const icon = fullscreenBtn.querySelector('i');
    
    if (!document.fullscreenElement) {
        // Exited fullscreen
        icon.className = 'fas fa-expand';
        
        // Remove event listeners
        document.removeEventListener('fullscreenchange', handleFullscreenChange);
        document.removeEventListener('webkitfullscreenchange', handleFullscreenChange);
        document.removeEventListener('msfullscreenchange', handleFullscreenChange);
    }
}

// Also update closeScannerModal to handle fullscreen cleanup
const originalCloseScannerModal = closeScannerModal;
closeScannerModal = function() {
    // Exit fullscreen if active
    if (document.fullscreenElement) {
        if (document.exitFullscreen) {
            document.exitFullscreen();
        } else if (document.webkitExitFullscreen) {
            document.webkitExitFullscreen();
        } else if (document.msExitFullscreen) {
            document.msExitFullscreen();
        }
    }
    
    // Call original close function
    originalCloseScannerModal();
};

    // Close with Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            var scannerModal = document.getElementById('scannerModal');
            if (scannerModal && scannerModal.classList.contains('active')) {
                closeScannerModal();
            }
            
            var eventsModal = document.getElementById('eventsModal');
            if (eventsModal && eventsModal.classList.contains('active')) {
                closeEventsModal();
            }
        }
    });

    // Function to refresh student photo
    function refreshStudentPhoto() {
        const studentId = document.getElementById('student-id-display')?.textContent;
        if (!studentId || studentId === 'N/A') return;
        
        fetch(`dashboard.php?action=get_photo&id=${encodeURIComponent(studentId)}`)
            .then(response => response.json())
            .then(data => {
                if (data.success && data.photo_url) {
                    const container = document.getElementById('student-photo-container');
                    const existingImg = document.getElementById('student-photo-img');
                    
                    if (existingImg && existingImg.src === data.photo_url) return;
                    
                    if (container) {
                        container.innerHTML = '';
                        const img = document.createElement('img');
                        img.id = 'student-photo-img';
                        img.src = data.photo_url;
                        img.alt = 'Student Photo';
                        img.style.width = '100%';
                        img.style.height = '100%';
                        img.style.objectFit = 'cover';
                        
                        img.onerror = function() {
                            this.style.display = 'none';
                            container.innerHTML = '<i class="fas fa-user-graduate" id="student-photo-placeholder"></i>';
                        };
                        
                        container.appendChild(img);
                    }
                }
            })
            .catch(error => console.error('Error refreshing photo:', error));
    }

    function updateGeneralCleaningUI(isActive) {
        const slider = document.getElementById('generalCleaningSlider');
        const knob = document.getElementById('generalCleaningKnob');
        const status = document.getElementById('generalCleaningStatus');

        if (slider) {
            slider.style.background = isActive ? '#48bb78' : '#cbd5e0';
        }

        if (knob) {
            knob.style.left = isActive ? '26px' : '3px';
        }

        if (status) {
            status.textContent = isActive
                ? 'Scanner active for general cleaning attendance.'
                : 'Turn on to allow student scanning for general cleaning.';
        }
    }

    function toggleGeneralCleaning(toggle) {
        const previousState = !toggle.checked;
        toggle.disabled = true;

        const formData = new URLSearchParams();
        formData.append('active', toggle.checked ? '1' : '0');

        fetch('toggle_general_cleaning.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: formData.toString()
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                updateGeneralCleaningUI(toggle.checked);
            } else {
                toggle.checked = previousState;
                updateGeneralCleaningUI(previousState);
                alert(data.message || 'Failed to update GENERAL CLEANING CCS.');
            }
        })
        .catch(error => {
            console.error('Error updating GENERAL CLEANING CCS:', error);
            toggle.checked = previousState;
            updateGeneralCleaningUI(previousState);
            alert('Failed to update GENERAL CLEANING CCS.');
        })
        .finally(() => {
            toggle.disabled = false;
        });
    }

    // Set active tab on page load
    document.addEventListener('DOMContentLoaded', function() {
        console.log('Dashboard loaded - Scanner functions available');
        
        // Test if functions are defined
        if (typeof openScannerModal === 'function') {
            console.log('openScannerModal function is available');
        } else {
            console.error('openScannerModal function is NOT defined');
        }
        
        var urlParams = new URLSearchParams(window.location.search);
        var tab = urlParams.get('tab');
        
        if (tab) {
            var tabButtons = document.querySelectorAll('.sidebar-tab');
            for (var i = 0; i < tabButtons.length; i++) {
                var btn = tabButtons[i];
                var onclickAttr = btn.getAttribute('onclick');
                if (onclickAttr && onclickAttr.includes("'" + tab + "'")) {
                    btn.click();
                    break;
                }
            }
        }
        
        const generalCleaningToggle = document.getElementById('generalCleaningToggle');
        if (generalCleaningToggle) {
            updateGeneralCleaningUI(generalCleaningToggle.checked);
        }

        setTimeout(refreshStudentPhoto, 1000);
    });

    setInterval(refreshStudentPhoto, 30000);

    document.addEventListener('visibilitychange', function() {
        if (!document.hidden) {
            refreshStudentPhoto();
        }
    });

    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            closeMobileSidebar();
        }
    });
    </script>

    <!-- Include libraries -->
    <script src="js/page_loader.js?v=<?php echo urlencode((string)@filemtime(__DIR__ . '/js/page_loader.js')); ?>" defer></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
</body>
</html>
<?php
$conn->close();
?>
