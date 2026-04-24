<?php
// Include logic files
require_once 'logic/auth.php';
require_once 'logic/student.php';
require_once 'logic/attendance.php';
require_once 'database.php';

// Set charset
mysqli_set_charset($conn, "utf8mb4");

// Check if user is logged in
requireLogin();
handleLogout();

$current_username = $_SESSION['username'] ?? 'User';
$current_user_role = strtolower((string)($_SESSION['user_role'] ?? $_SESSION['user_type'] ?? 'viewer'));
$current_role_label = $current_user_role === 'admin'
    ? 'Administrator'
    : ($current_user_role === 'officer' ? 'Officer' : 'Student');
$current_role_icon = $current_user_role === 'admin'
    ? 'crown'
    : ($current_user_role === 'officer' ? 'user-tie' : 'user-graduate');

// Handle AJAX request to get student data
if (isset($_GET['action']) && $_GET['action'] === 'get_student' && isset($_GET['id'])) {
    header('Content-Type: application/json; charset=utf-8');
    ini_set('display_errors', 0);

    try {
        $student_id = trim($_GET['id']);
        $student = getStudentById($student_id);

        if ($student) {
            echo json_encode(['success' => true, 'student' => $student]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Student not found']);
        }
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }

    $conn->close();
    exit;
}

// Handle AJAX request to get photo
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

// Handle AJAX request to get student fines
if (isset($_GET['action']) && $_GET['action'] === 'get_fines' && isset($_GET['id'])) {
    header('Content-Type: application/json; charset=utf-8');
    ini_set('display_errors', 0);

    try {
        $student_id = trim($_GET['id']);

        $fines = getStudentFines($student_id);
        $summary = getStudentFinesSummary($student_id);
        $total_events = getTotalEventsForStudent($student_id);

        if (!is_array($fines)) {
            $fines = [];
        }

        if (!is_array($summary)) {
            $summary = [
                'total_fines' => 0,
                'event_count' => 0
            ];
        }

        if (!isset($summary['total_fines']) || !is_numeric($summary['total_fines'])) {
            $summary['total_fines'] = 0;
        }

        if (!isset($summary['event_count']) || !is_numeric($summary['event_count'])) {
            $summary['event_count'] = 0;
        }

        echo json_encode([
            'success' => true,
            'fines' => $fines,
            'summary' => $summary,
            'total_events' => (int)$total_events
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

// Handle AJAX request to toggle RFID status
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_student_status']) && strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest') {
    header('Content-Type: application/json; charset=utf-8');
    ini_set('display_errors', 0);

    try {
        $statusToggleResult = handleStudentStatusToggle();

        if ($statusToggleResult === null) {
            $statusToggleResult = [
                'success' => false,
                'message' => 'Unable to update RFID status.'
            ];
        }

        echo json_encode($statusToggleResult);
    } catch (Throwable $e) {
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    }

    $conn->close();
    exit;
}

// Handle AJAX request to toggle section RFID status
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_section_status']) && strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest') {
    header('Content-Type: application/json; charset=utf-8');
    ini_set('display_errors', 0);

    try {
        $sectionToggleResult = handleSectionStatusToggle();

        if ($sectionToggleResult === null) {
            $sectionToggleResult = [
                'success' => false,
                'message' => 'Unable to update section RFID status.'
            ];
        }

        echo json_encode($sectionToggleResult);
    } catch (Throwable $e) {
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    }

    $conn->close();
    exit;
}

$message = '';
$message_type = '';

// Handle student deletion
$deleteResult = handleStudentDeletion();
if ($deleteResult !== null) {
    $message = $deleteResult['message'];
    $message_type = $deleteResult['success'] ? 'success' : 'error';
}

// Handle student update
$updateResult = handleStudentUpdate();
if ($updateResult !== null) {
    $message = $updateResult['message'];
    $message_type = $updateResult['success'] ? 'success' : 'error';
}

// Handle RFID activation/deactivation
$statusToggleResult = handleStudentStatusToggle();
if ($statusToggleResult !== null) {
    $message = $statusToggleResult['message'];
    $message_type = $statusToggleResult['success'] ? 'success' : 'error';
}

// Handle section RFID activation/deactivation
$sectionStatusToggleResult = handleSectionStatusToggle();
if ($sectionStatusToggleResult !== null) {
    $message = $sectionStatusToggleResult['message'];
    $message_type = $sectionStatusToggleResult['success'] ? 'success' : 'error';
}

// Get pagination and filtering parameters
$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$current_page = max($current_page, 1);
$limit = 20;

$filter_section = isset($_GET['section']) ? $_GET['section'] : '';
$search_name = isset($_GET['search']) ? $_GET['search'] : '';

// Fetch students with filtering and pagination
$pagination_data = getStudentsFiltered($current_page, $limit, $filter_section, $search_name);
$students = $pagination_data['students'];
$total_count = $pagination_data['total_count'];
$total_pages = $pagination_data['total_pages'];

// Fetch all unique sections for filter dropdown
$sections = getAllSections();

function renderStudentsListSection(array $students, int $total_count, int $current_page, int $total_pages, int $limit, string $filter_section, string $search_name): string
{
    ob_start();
    ?>
    <?php if (count($students) > 0): ?>
        <div style="margin-bottom: 20px;">
            <div class="stats-card">
                <div class="number"><?php echo $total_count; ?></div>
                <div class="label">Total Students</div>
            </div>
        </div>

        <div class="table-container">
            <table class="students-table">
                <thead>
                    <tr>
                        <th><i class="fas fa-id-card"></i> RFID Number</th>
                        <th><i class="fas fa-hashtag"></i> Student Number</th>
                        <th><i class="fas fa-user"></i> Student Name</th>
                        <th><i class="fas fa-graduation-cap"></i> Course</th>
                        <th><i class="fas fa-layer-group"></i> Section</th>
                        <th><i class="fas fa-toggle-on"></i> RFID Status</th>
                        <th><i class="fas fa-cog"></i> Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($students as $student): ?>
                    <?php $studentStatus = strtolower((string)($student['status'] ?? 'active')); ?>
                    <tr>
                        <td><span class="badge"><?php echo htmlspecialchars($student['rfid']); ?></span></td>
                        <td><strong><?php echo htmlspecialchars($student['id']); ?></strong></td>
                        <td><?php echo htmlspecialchars($student['snames']); ?></td>
                        <td><?php echo htmlspecialchars($student['course']); ?></td>
                        <td><span class="badge" style="background: #e2e8f0;"><?php echo htmlspecialchars($student['section']); ?></span></td>
                        <td>
                            <span class="badge" style="background: <?php echo $studentStatus === 'active' ? '#c6f6d5' : '#fed7d7'; ?>; color: <?php echo $studentStatus === 'active' ? '#22543d' : '#742a2a'; ?>;">
                                <?php echo ucfirst($studentStatus); ?>
                            </span>
                        </td>
                        <td>
                            <div class="action-buttons">
                                <button class="action-btn edit-btn"
                                        type="button"
                                        onclick="editStudent('<?php echo htmlspecialchars($student['id'], ENT_QUOTES); ?>', this)"
                                        data-rfid="<?php echo htmlspecialchars($student['rfid'], ENT_QUOTES); ?>"
                                        data-name="<?php echo htmlspecialchars($student['snames'], ENT_QUOTES); ?>"
                                        data-course="<?php echo htmlspecialchars($student['course'], ENT_QUOTES); ?>"
                                        data-section="<?php echo htmlspecialchars($student['section'], ENT_QUOTES); ?>"
                                        data-tooltip="Edit Student">
                                    <i class="fas fa-edit"></i>
                                </button>

                                <button class="action-btn upl-btn" type="button" onclick="openUploadModal('<?php echo htmlspecialchars($student['id'], ENT_QUOTES); ?>')" data-tooltip="Upload Photo">
                                    <i class="fas fa-camera"></i>
                                </button>

                                <button class="action-btn vw-btn" type="button" onclick="openPhotoByStudentId('<?php echo htmlspecialchars($student['id'], ENT_QUOTES); ?>')" data-tooltip="View Photo">
                                    <i class="fas fa-image"></i>
                                </button>

                                <button class="action-btn view-fines-btn" type="button"
                                    onclick="viewFines('<?php echo htmlspecialchars($student['id'], ENT_QUOTES); ?>', '<?php echo htmlspecialchars($student['snames'], ENT_QUOTES); ?>')" data-tooltip="View Fines">
                                    <i class="fas fa-money-bill-wave"></i>
                                </button>

                                <form method="post" action="" class="status-toggle-form" style="display: inline;" data-confirm="Are you sure you want to <?php echo $studentStatus === 'active' ? 'deactivate' : 'activate'; ?> this RFID card?">
                                    <input type="hidden" name="id" value="<?php echo htmlspecialchars($student['id']); ?>">
                                    <input type="hidden" name="status" value="<?php echo $studentStatus === 'active' ? 'inactive' : 'active'; ?>">
                                    <input type="hidden" name="toggle_student_status" value="1">
                                    <button type="submit" class="action-btn <?php echo $studentStatus === 'active' ? 'status-off-btn' : 'status-on-btn'; ?>" data-tooltip="<?php echo $studentStatus === 'active' ? 'Deactivate RFID' : 'Activate RFID'; ?>">
                                        <i class="fas <?php echo $studentStatus === 'active' ? 'fa-toggle-off' : 'fa-toggle-on'; ?>"></i>
                                    </button>
                                </form>

                                <form method="post" action="" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this student? This action cannot be undone.')">
                                    <input type="hidden" name="id" value="<?php echo htmlspecialchars($student['id']); ?>">
                                    <input type="hidden" name="delete_student" value="1">
                                    <button type="submit" class="action-btn delete-btn" data-tooltip="Delete Student">
                                        <i class="fas fa-trash-alt"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="pagination">
            <button type="button" onclick="loadStudentsPage(<?php echo $current_page - 1; ?>)" <?php echo $current_page == 1 ? 'disabled' : ''; ?>>
                <i class="fas fa-chevron-left"></i>
            </button>

            <?php
            $start_page = max(1, $current_page - 2);
            $end_page = min($total_pages, $current_page + 2);

            if ($start_page > 1): ?>
                <button type="button" onclick="loadStudentsPage(1)">1</button>
                <?php if ($start_page > 2): ?>
                    <span>...</span>
                <?php endif; ?>
            <?php endif; ?>

            <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                <button type="button" onclick="loadStudentsPage(<?php echo $i; ?>)" <?php echo $i == $current_page ? 'class="active"' : ''; ?>>
                    <?php echo $i; ?>
                </button>
            <?php endfor; ?>

            <?php if ($end_page < $total_pages): ?>
                <?php if ($end_page < $total_pages - 1): ?>
                    <span>...</span>
                <?php endif; ?>
                <button type="button" onclick="loadStudentsPage(<?php echo $total_pages; ?>)">
                    <?php echo $total_pages; ?>
                </button>
            <?php endif; ?>

            <button type="button" onclick="loadStudentsPage(<?php echo $current_page + 1; ?>)" <?php echo $current_page == $total_pages ? 'disabled' : ''; ?>>
                <i class="fas fa-chevron-right"></i>
            </button>
        </div>

        <div class="info-text">
            <i class="far fa-eye"></i>
            Showing <?php echo min($total_count, ($current_page - 1) * $limit + 1); ?> - <?php echo min($current_page * $limit, $total_count); ?> of <?php echo $total_count; ?> students
        </div>

    <?php else: ?>
        <div class="no-students">
            <i class="fas fa-user-slash"></i>
            <h3>No Students Found</h3>
            <p>There are no registered students in the system yet.</p>
            <button class="btn-primary" onclick="window.location.href='server.php'" style="margin-top: 20px;">
                <i class="fas fa-plus"></i> Add New Student
            </button>
        </div>
    <?php endif; ?>
    <?php

    return ob_get_clean();
}

if (isset($_GET['action']) && $_GET['action'] === 'students_list') {
    header('Content-Type: text/html; charset=utf-8');
    echo renderStudentsListSection($students, $total_count, $current_page, $total_pages, $limit, $filter_section, $search_name);
    $conn->close();
    exit;
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>View Students - Student Registration System</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --dashboard-sidebar-width: 270px;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            margin: 0;
            overflow-x: hidden;
        }

        body.mobile-nav-open {
            overflow: hidden;
        }

        .app-container {
            display: block;
            min-height: 100vh;
        }

        .mobile-topbar,
        .sidebar-backdrop,
        .mobile-sidebar-close {
            display: none !important;
        }

        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: var(--dashboard-sidebar-width);
            height: 100vh;
            padding: 20px 16px;
            background: rgba(245, 245, 245, 0.78);
            backdrop-filter: blur(12px);
            box-shadow: inset -1px 0 0 rgba(0, 0, 0, 0.05), 2px 0 10px rgba(0, 0, 0, 0.02);
            overflow-y: auto;
            z-index: 900;
        }

        .sidebar-header {
            text-align: center;
            padding: 10px 12px 18px;
        }

        .sidebar-header img {
            width: 88px;
            height: 88px;
            object-fit: contain;
            margin-bottom: 12px;
        }

        .sidebar-header h2 {
            font-size: 12px;
            line-height: 1.5;
            color: #1f2937;
            letter-spacing: 0.08em;
        }

        .sidebar-user-info {
            margin: 0 8px 18px;
            padding: 16px;
            background: rgba(255, 255, 255, 0.88);
            border: 1px solid rgba(148, 163, 184, 0.18);
            border-radius: 18px;
            box-shadow: 0 12px 24px rgba(15, 23, 42, 0.08);
        }

        .sidebar-user-info span {
            display: block;
            color: #64748b;
            font-size: 12px;
            font-weight: 600;
        }

        .sidebar-user-info strong {
            display: block;
            margin-top: 4px;
            color: #111827;
            font-size: 16px;
        }

        .role-badge-sidebar {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-top: 12px;
            padding: 8px 12px;
            border-radius: 999px;
            background: rgba(102, 126, 234, 0.12);
            color: #4c51bf;
            font-size: 12px;
            font-weight: 700;
        }

        .sidebar-nav {
            display: flex;
            flex-direction: column;
            gap: 8px;
            padding: 0 8px 20px;
        }

        .sidebar-tab-link,
        .sidebar-logout {
            width: 100%;
            border: 0;
            border-radius: 12px;
            padding: 12px 14px;
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.25s ease;
        }

        .sidebar-tab-link {
            color: #334155;
            background: transparent;
        }

        .sidebar-tab-link:hover {
            background: rgba(102, 126, 234, 0.12);
            color: #4338ca;
            transform: translateX(4px);
        }

        .sidebar-tab-link.active {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: #fff;
            box-shadow: 0 12px 24px rgba(102, 126, 234, 0.28);
        }

        .sidebar-logout {
            margin-top: 8px;
            justify-content: center;
            color: #fff;
            background: linear-gradient(135deg, #ef4444, #dc2626);
        }

        .sidebar-logout:hover {
            transform: translateY(-1px);
            box-shadow: 0 12px 24px rgba(220, 38, 38, 0.24);
        }

        .main-content {
            margin-left: var(--dashboard-sidebar-width);
            width: calc(100% - var(--dashboard-sidebar-width));
            min-height: 100vh;
            padding: 24px;
            background: #f8fafc;
        }

        .content-wrapper {
            width: 100%;
            max-width: none;
        }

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

        .container {
            max-width: 1400px;
            margin: 0 auto;
            background: white;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.18);
            overflow: auto;
            content-visibility: auto;
            contain-intrinsic-size: 900px;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 30px 40px;
            color: white;
        }

        .header h1 {
            font-size: 2.5em;
            font-weight: 700;
            margin-bottom: 10px;
            letter-spacing: -0.5px;
        }

        .header p {
            font-size: 1.1em;
            opacity: 0.95;
        }

        .nav-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 40px;
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
        }

        .back-btn {
            background: white;
            color: #4a5568;
            padding: 12px 24px;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .back-btn i {
            font-size: 14px;
        }

        .back-btn:hover {
            background: #edf2f7;
            transform: translateX(-5px);
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .user-info span {
            color: #2d3748;
            font-weight: 500;
        }

        .logout-btn {
            background: #f56565;
            color: white;
            padding: 10px 20px;
            border-radius: 10px;
            text-decoration: none;
            font-weight: 600;
            font-size: 14px;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .logout-btn:hover {
            background: #c53030;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(245, 101, 101, 0.4);
        }

        .content {
            padding: 40px;
        }

        .message {
            padding: 16px 24px;
            margin-bottom: 30px;
            border-radius: 12px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 12px;
            animation: slideDown 0.3s ease-out;
        }

        .message i {
            font-size: 20px;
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

        .message.success {
            background: #c6f6d5;
            color: #22543d;
            border-left: 4px solid #48bb78;
        }

        .message.error {
            background: #fed7d7;
            color: #742a2a;
            border-left: 4px solid #f56565;
        }

        .filter-container {
            background: #f8fafc;
            padding: 25px;
            border-radius: 16px;
            margin-bottom: 30px;
            border: 1px solid #e2e8f0;
            content-visibility: auto;
            contain-intrinsic-size: 180px;
        }

        .filter-form {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            align-items: flex-end;
        }

        .section-toggle-controls {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            align-items: center;
        }

        .section-toggle-btn {
            border: none;
            border-radius: 12px;
            padding: 12px 16px;
            font-weight: 600;
            color: white;
            cursor: pointer;
            transition: transform 0.2s ease, box-shadow 0.2s ease, opacity 0.2s ease;
        }

        .section-toggle-btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.12);
        }

        .section-toggle-btn.activate {
            background: linear-gradient(135deg, #2f855a, #38a169);
        }

        .section-toggle-btn.deactivate {
            background: linear-gradient(135deg, #c05621, #dd6b20);
        }

        .filter-group {
            flex: 1;
            min-width: 200px;
        }

        .filter-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #4a5568;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .filter-group select,
        .filter-group input {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: 15px;
            transition: all 0.3s ease;
            background: white;
            font-family: 'Inter', sans-serif;
        }

        .filter-group select:focus,
        .filter-group input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .filter-group input::placeholder {
            color: #a0aec0;
        }

        .stats-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 20px;
            border-radius: 16px;
            color: white;
            display: inline-block;
            min-width: 200px;
        }

        .stats-card .number {
            font-size: 2em;
            font-weight: 700;
            line-height: 1.2;
        }

        .stats-card .label {
            font-size: 0.9em;
            opacity: 0.9;
        }

        .table-container {
            overflow-x: auto;
            background: white;
            border-radius: 16px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 2px 4px rgba(0,0,0,0.04);
            contain: content;
        }

        .students-list-shell {
            position: relative;
            content-visibility: auto;
            contain-intrinsic-size: 780px;
        }

        .students-list-shell.is-loading {
            opacity: 0.72;
            pointer-events: none;
        }

        .students-list-shell.is-loading::after {
            content: '';
            position: absolute;
            top: 16px;
            right: 16px;
            width: 18px;
            height: 18px;
            border: 3px solid rgba(102, 126, 234, 0.18);
            border-top-color: #667eea;
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
            background: transparent;
        }

        .students-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1000px;
            table-layout: fixed;
        }

        .students-table th {
            background: #f8fafc;
            padding: 18px 16px;
            text-align: left;
            font-weight: 600;
            color: #4a5568;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 2px solid #e2e8f0;
        }

        .students-table td {
            padding: 16px;
            border-bottom: 1px solid #e2e8f0;
            color: #2d3748;
            font-size: 15px;
        }

        .students-table tbody tr:hover {
            background: #f7fafc;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .action-btn {
            width: 40px;
            height: 40px;
            border: none;
            border-radius: 10px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: background-color 0.15s ease, border-color 0.15s ease;
            background: white;
            border: 1px solid #e2e8f0;
        }

        .action-btn:hover {
            border-color: #cbd5e0;
        }

        .action-btn.edit-btn:hover {
            background: #faf089;
            border-color: #ecc94b;
        }

        .action-btn.upl-btn:hover {
            background: #9ae6b4;
            border-color: #48bb78;
        }

        .action-btn.vw-btn:hover {
            background: #81e6d9;
            border-color: #38b2ac;
        }

        .action-btn.view-fines-btn:hover {
            background: #b794f4;
            border-color: #805ad5;
        }

        .action-btn.status-on-btn:hover {
            background: #9ae6b4;
            border-color: #38a169;
        }

        .action-btn.status-off-btn:hover {
            background: #fbd38d;
            border-color: #dd6b20;
        }

        .action-btn.delete-btn:hover {
            background: #fc8181;
            border-color: #f56565;
        }

        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            margin-top: 30px;
            flex-wrap: wrap;
        }

        .pagination button {
            padding: 10px 16px;
            border: 1px solid #e2e8f0;
            background: white;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 500;
            color: #4a5568;
            transition: all 0.2s ease;
            min-width: 45px;
        }

        .pagination button:hover:not(:disabled) {
            background: #667eea;
            color: white;
            border-color: #667eea;
            transform: translateY(-2px);
        }

        .pagination button.active {
            background: #667eea;
            color: white;
            border-color: #667eea;
        }

        .pagination button:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .pagination span {
            padding: 0 8px;
            color: #718096;
            font-weight: 500;
        }

        .info-text {
            text-align: center;
            margin-top: 15px;
            color: #718096;
            font-size: 14px;
            font-weight: 500;
        }

        .no-students {
            text-align: center;
            padding: 60px;
            background: #f8fafc;
            border-radius: 16px;
            color: #718096;
            font-size: 1.2em;
        }

        .no-students i {
            font-size: 48px;
            margin-bottom: 20px;
            color: #a0aec0;
        }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            overflow: auto;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .modal-content {
            background: white;
            margin: 5% auto;
            padding: 30px;
            border-radius: 24px;
            width: 90%;
            max-width: 600px;
            box-shadow: 0 12px 32px rgba(0,0,0,0.22);
            position: relative;
            contain: content;
        }

        #editModal {
            background: rgba(15, 23, 42, 0.48);
        }

        #editModal .modal-content {
            margin-top: 4%;
            content-visibility: visible;
        }

        .modal-content.large {
            max-width: 1000px;
        }

        @keyframes modalSlideIn {
            from {
                opacity: 0;
                transform: translateY(-30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .close {
            position: absolute;
            right: 25px;
            top: 20px;
            font-size: 28px;
            font-weight: 600;
            color: #a0aec0;
            cursor: pointer;
            transition: color 0.15s ease, background-color 0.15s ease;
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
        }

        .close:hover {
            color: #4a5568;
            background: #f7fafc;
            transform: rotate(90deg);
        }

        .modal h3 {
            font-size: 24px;
            color: #2d3748;
            margin-bottom: 25px;
            font-weight: 700;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #4a5568;
            font-size: 14px;
        }

        .form-group input {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: 15px;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
            font-family: 'Inter', sans-serif;
        }

        .edit-select {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: 15px;
            font-family: 'Inter', sans-serif;
            background: white;
        }

        .form-group input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .modal-actions {
            display: flex;
            gap: 12px;
            margin-top: 25px;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 12px 24px;
            border: none;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            flex: 1;
            font-size: 15px;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }

        .btn-secondary {
            background: #edf2f7;
            color: #4a5568;
            padding: 12px 24px;
            border: none;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            flex: 1;
            font-size: 15px;
        }

        .btn-secondary:hover {
            background: #e2e8f0;
            transform: translateY(-2px);
        }

        .btn-success {
            background: linear-gradient(135deg, #48bb78 0%, #38a169 100%);
            color: white;
            padding: 12px 24px;
            border: none;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .btn-success:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(72, 187, 120, 0.3);
        }

        /* Fines Table Styles */
        .fines-table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
        }

        .fines-table th {
            background: #f8fafc;
            padding: 15px;
            font-weight: 600;
            color: #4a5568;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border: 1px solid #e2e8f0;
        }

        .fines-table td {
            padding: 12px 15px;
            border: 1px solid #e2e8f0;
            color: #2d3748;
        }

        .fines-table .title {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            font-size: 16px;
            text-align: center;
        }

        .fines-table input.cell-input {
            width: 100%;
            border: none;
            background: transparent;
            font-family: 'Inter', sans-serif;
            font-size: 14px;
            color: inherit;
            text-align: inherit;
            padding: 4px;
        }

        .fines-table input.cell-input:focus {
            outline: 1px solid #667eea;
            border-radius: 4px;
        }

        /* Upload Modal */
        #upload_photo_file {
            width: 100%;
            padding: 12px;
            border: 2px dashed #e2e8f0;
            border-radius: 12px;
            cursor: pointer;
            margin: 15px 0;
        }

        #upload_photo_file:hover {
            border-color: #667eea;
        }

        #uploadStatus {
            margin-top: 15px;
            padding: 12px;
            border-radius: 8px;
            font-weight: 500;
            text-align: center;
        }

        /* Photo Modal */
        #photoModal {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,0.9);
            z-index: 2000;
            align-items: center;
            justify-content: center;
        }

        .photo-modal-img {
            max-width: 90%;
            max-height: 80vh;
            border-radius: 16px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.4);
            animation: zoomIn 0.3s ease-out;
        }

        @keyframes zoomIn {
            from {
                opacity: 0;
                transform: scale(0.9);
            }
            to {
                opacity: 1;
                transform: scale(1);
            }
        }

        .photo-modal-msg {
            position: absolute;
            bottom: 30px;
            color: white;
            text-align: center;
            width: 100%;
            font-size: 16px;
        }

        #photoModal .close {
            position: absolute;
            top: 30px;
            right: 40px;
            font-size: 40px;
            color: white;
            background: rgba(255,255,255,0.1);
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        #photoModal .close:hover {
            background: rgba(255,255,255,0.2);
            transform: rotate(90deg);
            color: white;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .header {
                padding: 20px;
            }

            .header h1 {
                font-size: 1.8em;
            }

            .nav-bar {
                flex-direction: column;
                gap: 15px;
                padding: 15px;
            }

            .content {
                padding: 20px;
            }

            .filter-form {
                flex-direction: column;
            }

            .filter-group {
                width: 100%;
            }

            .modal-content {
                margin: 10% auto;
                padding: 20px;
            }
        }

        /* Loading Animation */
        .loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255,255,255,.3);
            border-radius: 50%;
            border-top-color: white;
            animation: spin 1s ease-in-out infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        @media (max-width: 900px) {
            .mobile-topbar {
                position: sticky;
                top: 0;
                z-index: 950;
                display: flex !important;
                align-items: center;
                justify-content: space-between;
                gap: 12px;
                min-height: 64px;
                padding: 10px 14px;
                background: rgba(255, 255, 255, 0.94);
                border-bottom: 1px solid rgba(15, 23, 42, 0.08);
                box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
                backdrop-filter: blur(12px);
            }

            .mobile-menu-toggle,
            .mobile-events-btn,
            .mobile-sidebar-close {
                width: 42px;
                height: 42px;
                border: 0;
                border-radius: 10px;
                color: #fff;
                background: linear-gradient(135deg, #667eea, #764ba2);
                display: inline-flex !important;
                align-items: center;
                justify-content: center;
                cursor: pointer;
                flex: 0 0 auto;
            }

            .mobile-topbar-title {
                min-width: 0;
                flex: 1;
                display: flex;
                flex-direction: column;
                gap: 2px;
                color: #1f2937;
            }

            .mobile-topbar-title strong {
                font-size: 15px;
                line-height: 1.2;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }

            .mobile-topbar-title span {
                color: #64748b;
                font-size: 12px;
                font-weight: 600;
            }

            .sidebar-backdrop {
                display: none !important;
                position: fixed;
                inset: 0;
                z-index: 980;
                background: rgba(15, 23, 42, 0.52);
                backdrop-filter: blur(2px);
            }

            body.mobile-nav-open .sidebar-backdrop {
                display: block !important;
            }

            .sidebar {
                width: min(86vw, 330px);
                max-width: 330px;
                height: 100dvh;
                z-index: 990;
                transform: translateX(-105%);
                transition: transform 0.25s ease;
                background: rgba(255, 255, 255, 0.98);
                box-shadow: 16px 0 36px rgba(15, 23, 42, 0.25);
            }

            .sidebar.mobile-open {
                transform: translateX(0);
            }

            .mobile-sidebar-close {
                position: absolute;
                top: 12px;
                right: 12px;
            }

            .sidebar-header {
                padding: 18px 56px 14px 18px;
                text-align: left;
            }

            .sidebar-header img {
                width: 64px;
                height: 64px;
                margin-bottom: 10px;
            }

            .sidebar-header h2 {
                font-size: 10px;
                line-height: 1.35;
            }

            .main-content {
                margin-left: 0;
                width: 100%;
                padding: 16px;
            }

            .container {
                border-radius: 16px;
            }
        }

        @media (max-width: 480px) {
            .main-content {
                padding: 12px;
            }

            .container {
                border-radius: 12px;
            }
        }

        /* Tooltip */
        [data-tooltip] {
            position: relative;
            cursor: pointer;
        }

        [data-tooltip]:before {
            content: attr(data-tooltip);
            position: absolute;
            bottom: 100%;
            left: 50%;
            transform: translateX(-50%);
            padding: 6px 12px;
            background: #2d3748;
            color: white;
            font-size: 12px;
            border-radius: 6px;
            white-space: nowrap;
            opacity: 0;
            visibility: hidden;
            transition: all 0.2s ease;
            pointer-events: none;
            z-index: 100;
        }

        [data-tooltip]:hover:before {
            opacity: 1;
            visibility: visible;
            bottom: 120%;
        }
    </style>

        <script src="js/students_log.js?v=<?php echo urlencode((string)@filemtime(__DIR__ . '/js/students_log.js')); ?>" defer></script>
        <script src="js/page_loader.js?v=<?php echo urlencode((string)@filemtime(__DIR__ . '/js/page_loader.js')); ?>" defer></script>
</head>
<body>
    <div class="app-container">
        <div class="mobile-topbar">
            <button type="button"
                    class="mobile-menu-toggle"
                    onclick="toggleMobileSidebar()"
                    aria-label="Open navigation"
                    aria-controls="dashboardSidebar"
                    aria-expanded="false">
                <i class="fas fa-bars"></i>
            </button>
            <div class="mobile-topbar-title">
                <strong>Student Management</strong>
                <span><?php echo htmlspecialchars($current_role_label); ?></span>
            </div>
            <button type="button"
                    class="mobile-events-btn"
                    onclick="window.location.href='dashboard.php?tab=students'"
                    aria-label="Back to dashboard">
                <i class="fas fa-arrow-left"></i>
            </button>
        </div>

        <div class="sidebar-backdrop" onclick="closeMobileSidebar()" aria-hidden="true"></div>

        <aside class="sidebar" id="dashboardSidebar">
            <div class="sidebar-header">
                <button type="button" class="mobile-sidebar-close" onclick="closeMobileSidebar()" aria-label="Close navigation">
                    <i class="fas fa-times"></i>
                </button>
                <img src="itsologo.png" alt="ITSO Logo">
                <h2>ITSO EVENTS ATTENDANCE AND FINES MONITORING SYSTEM</h2>
            </div>

            <div class="sidebar-user-info">
                <span>Welcome,</span>
                <strong><?php echo htmlspecialchars($current_username); ?></strong>
                <span class="role-badge-sidebar">
                    <i class="fas fa-<?php echo htmlspecialchars($current_role_icon); ?>"></i>
                    <?php echo htmlspecialchars($current_role_label); ?>
                </span>
            </div>

            <nav class="sidebar-nav" aria-label="Page navigation">
                <a class="sidebar-tab-link" href="dashboard.php">
                    <i class="fas fa-house"></i>
                    <span>Dashboard</span>
                </a>
                <a class="sidebar-tab-link" href="dashboard.php?tab=registration">
                    <i class="fas fa-user-plus"></i>
                    <span>Student Registration</span>
                </a>
                <a class="sidebar-tab-link active" href="students_log.php">
                    <i class="fas fa-users"></i>
                    <span>Student Management</span>
                </a>
                <a class="sidebar-tab-link" href="dashboard.php?tab=scans">
                    <i class="fas fa-qrcode"></i>
                    <span>Scan Records</span>
                </a>
                <a class="sidebar-tab-link" href="fines_management.php">
                    <i class="fas fa-money-bill-wave"></i>
                    <span>Fines Management</span>
                </a>
                <?php if ($current_user_role === 'admin'): ?>
                    <a class="sidebar-tab-link" href="dashboard.php?tab=users">
                        <i class="fas fa-user-lock"></i>
                        <span>User Accounts</span>
                    </a>
                <?php endif; ?>
                <a class="sidebar-logout" href="?action=logout">
                    <i class="fas fa-sign-out-alt"></i>
                    <span>Logout</span>
                </a>
            </nav>
        </aside>

        <div class="main-content">
            <div class="content-wrapper">
                <div class="container">
                    <div class="header">
                        <h1><i class="fas fa-users" style="margin-right: 15px;"></i>Student Management</h1>
                        <p>View and manage all registered students in the system</p>
                    </div>

                    <div class="nav-bar">
                        <button class="back-btn" data-page-loader onclick="window.location.href='dashboard.php?tab=students'">
                            <i class="fas fa-arrow-left"></i>
                            Back to Dashboard
                        </button>
                    </div>

                    <div class="content">
            <?php if ($message): ?>
                <div class="message <?php echo $message_type; ?>">
                    <i class="fas <?php echo $message_type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'; ?>"></i>
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <div class="filter-container">
                <form method="get" action="" id="filterForm" class="filter-form" onsubmit="return false;">
                    <div class="filter-group">
                        <label><i class="fas fa-filter"></i> Filter by Section</label>
                        <select id="section" name="section" onchange="loadStudentsPage(1)">
                            <option value="">All Sections</option>
                            <?php foreach ($sections as $section): ?>
                                <option value="<?php echo htmlspecialchars($section); ?>" <?php echo $filter_section == $section ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($section); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="filter-group">
                        <label><i class="fas fa-search"></i> Search by Name</label>
                        <input type="text" id="search" name="search" placeholder="Enter student name..."
                               value="<?php echo htmlspecialchars($search_name); ?>"
                               oninput="searchStudents()">
                    </div>

                    <div class="filter-group">
                        <label><i class="fas fa-toggle-on"></i> Toggle RFID by Section</label>
                        <div class="section-toggle-controls">
                            <select id="sectionToggleSelect" name="section_toggle">
                                <option value="">Select Section</option>
                                <?php foreach ($sections as $section): ?>
                                    <option value="<?php echo htmlspecialchars($section); ?>" <?php echo $filter_section == $section ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($section); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" class="section-toggle-btn activate" onclick="toggleSectionStatus('active')">
                                Activate
                            </button>
                            <button type="button" class="section-toggle-btn deactivate" onclick="toggleSectionStatus('inactive')">
                                Deactivate
                            </button>
                        </div>
                    </div>

                    <input type="hidden" name="page" value="1">
                </form>
            </div>

            <div id="studentsListContainer" class="students-list-shell">
                <?php echo renderStudentsListSection($students, $total_count, $current_page, $total_pages, $limit, $filter_section, $search_name); ?>
            </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Modal  -->
<div id="editModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeModal()">&times;</span>
        <h3><i class="fas fa-edit" style="margin-right: 10px; color: #667eea;"></i>Edit Student</h3>
        <form id="editForm" class="modal-form" method="post" action="">
            <input type="hidden" id="edit_student_id" name="id">
            <div class="form-group">
                <label><i class="fas fa-id-card"></i> RFID Number:</label>
                <input type="text" id="edit_rfid" name="rfid" required>
            </div>
            <div class="form-group">
                <label><i class="fas fa-user"></i> Student Name:</label>
                <input type="text" id="edit_snames" name="snames" required>
            </div>
            <div class="form-group">
                <label><i class="fas fa-graduation-cap"></i> Course:</label>
                <select id="edit_course" name="course" required class="edit-select">
                    <option value="">Select Course</option>
                </select>
            </div>
            <div class="form-group">
                <label><i class="fas fa-layer-group"></i> Section:</label>
                <select id="edit_section" name="section" required class="edit-select">
                    <option value="">Select Section</option>
                </select>
            </div>
            <div class="modal-actions">
                <button type="submit" name="update_student" class="btn-primary">
                    <i class="fas fa-save"></i> Save Changes
                </button>
                <button type="button" class="btn-secondary" onclick="closeModal()">
                    <i class="fas fa-times"></i> Cancel
                </button>
            </div>
        </form>
    </div>
</div>

    <!-- Fines Modal -->
<div id="finesModal" class="modal">
    <div class="modal-content large">
        <span class="close" onclick="closeFinesModal()">&times;</span>
        <h3><i class="fas fa-money-bill-wave" style="margin-right: 10px; color: #48bb78;"></i>Student Fines</h3>
        
        <!-- Student Info Summary -->
        <div id="finesSummary" style="background: #f8fafc; padding: 20px; border-radius: 12px; margin-bottom: 20px; border: 1px solid #e2e8f0;">
            <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 15px;">
                <div>
                    <div style="font-size: 12px; color: #718096; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 5px;">Student Name</div>
                    <div style="font-size: 16px; font-weight: 600; color: #2d3748;" id="summaryStudentName">-</div>
                </div>
                <div>
                    <div style="font-size: 12px; color: #718096; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 5px;">Student ID</div>
                    <div style="font-size: 16px; font-weight: 600; color: #2d3748;" id="summaryStudentId">-</div>
                </div>
                <div>
                    <div style="font-size: 12px; color: #718096; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 5px;">Total Activities</div>
                    <div style="font-size: 16px; font-weight: 600; color: #48bb78;" id="summaryTotalEvents">0</div>
                </div>
                <div>
                    <div style="font-size: 12px; color: #718096; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 5px;">Total Fines</div>
                    <div style="font-size: 16px; font-weight: 600; color: #f56565;" id="summaryTotalFines">₱0.00</div>
                </div>
            </div>
        </div>
        
        <div id="finesContent">
            <table class="fines-table">
                <thead>
                    <tr>
                        <th class="title" colspan="3">ITSO ACTIVITIES ATTENDANCE AND FINES MANAGEMENT SYSTEM</th>
                    </tr>
                    <tr>
                        <th>EVENT NAME</th>
                        <th>EVENT DATE</th>
                        <th>FINES</th>
                    </tr>
                </thead>
                <tbody id="finesTableBody"></tbody>
            </table>
        </div>
        <div style="margin-top: 30px; display: flex; gap: 15px; justify-content: flex-end;">
            <button type="button" id="downloadPdfBtn" class="btn-success">
                <i class="fas fa-file-pdf"></i> Download PDF
            </button>
            <button type="button" class="btn-secondary" onclick="closeFinesModal()">
                <i class="fas fa-times"></i> Close
            </button>
        </div>
    </div>
</div>

    <!-- Upload Modal -->
    <div id="uploadModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeUploadModal()">&times;</span>
            <h3><i class="fas fa-camera" style="margin-right: 10px; color: #667eea;"></i>Upload Student Photo</h3>
            <input type="hidden" id="upload_student_id">
            <div class="form-group">
                <label><i class="fas fa-image"></i> Select Photo</label>
                <input type="file" id="upload_photo_file" accept="image/*">
            </div>
            <div class="modal-actions">
                <button type="button" onclick="uploadStudentPhoto()" class="btn-primary">
                    <i class="fas fa-upload"></i> Upload
                </button>
                <button type="button" onclick="closeUploadModal()" class="btn-secondary">
                    <i class="fas fa-times"></i> Cancel
                </button>
            </div>
            <p id="uploadStatus" style="margin-top: 15px; text-align: center;"></p>
        </div>
    </div>

    <!-- Photo Modal -->
    <div id="photoModal" class="modal" onclick="closePhotoIfOutside(event)">
        <span class="close" onclick="closePhotoModal()">&times;</span>
        <img id="photoModalImg" class="photo-modal-img" alt="Student Photo">
        <div id="photoModalMsg" class="photo-modal-msg"></div>
    </div>
    <script>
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

        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeMobileSidebar();
            }
        });

        window.addEventListener('resize', function() {
            if (window.innerWidth > 900) {
                closeMobileSidebar();
            }
        });
    </script>
</body>
</html>
<?php
$conn->close();
?>
