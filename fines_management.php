<?php

date_default_timezone_set('Asia/Manila');
require_once 'database.php';

session_start();
$user_role = $_SESSION['user_role'] ?? $_SESSION['user_type'] ?? '';
$current_username = $_SESSION['username'] ?? 'User';
$current_user_role = strtolower((string)($user_role ?: 'viewer'));
$current_role_label = $current_user_role === 'admin'
    ? 'Administrator'
    : ($current_user_role === 'officer' ? 'Officer' : 'Student');
$current_role_icon = $current_user_role === 'admin'
    ? 'crown'
    : ($current_user_role === 'officer' ? 'user-tie' : 'user-graduate');

if (!in_array($user_role, ['admin', 'officer'])) {
    header('Location: dashboard.php');
    exit;
}

$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_paid') {
    $student_id = trim((string)($_POST['student_id'] ?? ''));
    $semester = trim((string)($_POST['semester'] ?? ''));
    $school_year = trim((string)($_POST['school_year'] ?? ''));

    if ($student_id === '' || $semester === '' || $school_year === '') {
        $message = 'Student, semester, and school year are required.';
        $message_type = 'error';
    } else {
        $conn->begin_transaction();

        try {
            $summary_stmt = $conn->prepare("SELECT id, snames, MAX(section) AS section, COALESCE(SUM(fine), 0) AS total_amount FROM fines WHERE id = ? GROUP BY id, snames");
            $summary_stmt->bind_param("s", $student_id);
            $summary_stmt->execute();
            $summary_result = $summary_stmt->get_result();
            $student_summary = $summary_result->fetch_assoc();
            $summary_stmt->close();

            if (!$student_summary) {
                throw new Exception('No active fines found for this student.');
            }

            $archive_stmt = $conn->prepare(
                "INSERT INTO fines_archive (student_name, student_id, section, amount, semester, school_year) VALUES (?, ?, ?, ?, ?, ?)"
            );
            $archive_stmt->bind_param(
                "sssdss",
                $student_summary['snames'],
                $student_summary['id'],
                $student_summary['section'],
                $student_summary['total_amount'],
                $semester,
                $school_year
            );
            if (!$archive_stmt->execute()) {
                throw new Exception('Failed to archive paid fines.');
            }
            $archive_stmt->close();

            $delete_stmt = $conn->prepare("DELETE FROM fines WHERE id = ?");
            $delete_stmt->bind_param("s", $student_id);
            if (!$delete_stmt->execute()) {
                throw new Exception('Failed to remove paid fines from active list.');
            }
            $delete_stmt->close();

            $conn->commit();
            $message = 'Student fines marked as paid and archived successfully.';
            $message_type = 'success';
        } catch (Throwable $e) {
            $conn->rollback();
            $message = $e->getMessage();
            $message_type = 'error';
        }
    }
}

$total_stmt = $conn->prepare("SELECT COUNT(*) AS total_fines, COALESCE(SUM(fine), 0) AS total_amount, COUNT(DISTINCT id) AS total_students FROM fines");
$total_stmt->execute();
$totals = $total_stmt->get_result()->fetch_assoc();
$total_stmt->close();

$sections_stmt = $conn->prepare("SELECT DISTINCT section FROM fines WHERE section IS NOT NULL AND section != '' ORDER BY section");
$sections_stmt->execute();
$sections_result = $sections_stmt->get_result();

$students_sql = "SELECT 
                    id,
                    MAX(snames) AS snames,
                    MAX(section) AS section,
                    COUNT(*) AS fine_count,
                    COALESCE(SUM(fine), 0) AS total_amount,
                    MAX(event_date) AS latest_event_date
                 FROM fines
                 GROUP BY id
                 ORDER BY latest_event_date DESC, snames ASC";
$students_stmt = $conn->prepare($students_sql);
$students_stmt->execute();
$students_result = $students_stmt->get_result();

$students = [];
$student_breakdowns = [];

while ($row = $students_result->fetch_assoc()) {
    $students[] = $row;
}
$students_stmt->close();

$breakdown_stmt = $conn->prepare("SELECT fine_id, event_name, event_date, fine FROM fines WHERE id = ? ORDER BY event_date DESC, fine_id DESC");
foreach ($students as $student) {
    $student_id = (string)$student['id'];
    $breakdown_stmt->bind_param("s", $student_id);
    $breakdown_stmt->execute();
    $breakdown_result = $breakdown_stmt->get_result();
    $student_breakdowns[$student_id] = [];

    while ($fine = $breakdown_result->fetch_assoc()) {
        $student_breakdowns[$student_id][] = $fine;
    }
}
$breakdown_stmt->close();

$paid_sections_stmt = $conn->prepare("SELECT DISTINCT section FROM fines_archive WHERE section IS NOT NULL AND section != '' ORDER BY section");
$paid_sections_stmt->execute();
$paid_sections_result = $paid_sections_stmt->get_result();
$section_options = [];

while ($section_row = $sections_result->fetch_assoc()) {
    $section_value = trim((string)$section_row['section']);
    if ($section_value !== '') {
        $section_options[$section_value] = true;
    }
}
$sections_stmt->close();

while ($section_row = $paid_sections_result->fetch_assoc()) {
    $section_value = trim((string)$section_row['section']);
    if ($section_value !== '') {
        $section_options[$section_value] = true;
    }
}
$paid_sections_stmt->close();

$paid_fines_stmt = $conn->prepare("SELECT archive_id, student_name, student_id, section, amount, semester, school_year, archived_at FROM fines_archive ORDER BY archived_at DESC, archive_id DESC");
$paid_fines_stmt->execute();
$paid_fines_result = $paid_fines_stmt->get_result();
$paid_fines = [];
while ($row = $paid_fines_result->fetch_assoc()) {
    $paid_fines[] = $row;
}
$paid_fines_stmt->close();

ksort($section_options);

$default_semester = ((int)date('n') >= 8 || (int)date('n') <= 1) ? '1st Semester' : '2nd Semester';
$current_year = (int)date('Y');
$default_school_year = ((int)date('n') >= 8)
    ? $current_year . '-' . ($current_year + 1)
    : ($current_year - 1) . '-' . $current_year;
?>
<!DOCTYPE html>
<html>
<head>
    <title>Fines Management</title>
    <style>
        :root {
            --dashboard-sidebar-width: 270px;
        }

        body {
            font-family: 'Inter', Arial, sans-serif;
            margin: 0;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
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
        .container {
            max-width: 1400px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
        }
        h1 {
            color: #333;
            margin-bottom: 30px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        h1 i {
            color: #667eea;
        }
        .summary-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        .summary-card {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 20px;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(102, 126, 234, 0.3);
        }
        .summary-card .label {
            font-size: 14px;
            opacity: 0.9;
            margin-bottom: 5px;
        }
        .summary-card .value {
            font-size: 32px;
            font-weight: 700;
        }
        .header-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            gap: 12px;
            flex-wrap: wrap;
        }
        .back-btn, .export-btn, .primary-btn, .secondary-btn, .danger-btn {
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        .back-btn {
            padding: 10px 20px;
            background: #6c757d;
            color: white;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 20px;
        }
        .back-btn:hover {
            background: #5a6268;
            transform: translateY(-2px);
        }
        .export-btn {
            background: #48bb78;
            color: white;
            padding: 10px 20px;
        }
        .export-btn:hover {
            background: #38a169;
        }
        .header-action-group {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        .primary-btn {
            background: #667eea;
            color: white;
            padding: 8px 14px;
        }
        .primary-btn:hover {
            background: #5a67d8;
        }
        .danger-btn {
            background: #f56565;
            color: white;
            padding: 8px 14px;
        }
        .danger-btn:hover {
            background: #c53030;
        }
        .secondary-btn {
            background: #edf2f7;
            color: #2d3748;
            padding: 10px 16px;
        }
        .secondary-btn:hover {
            background: #e2e8f0;
        }
        .filters {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
            align-items: center;
        }
        .filters input, .filters select, .modal-body input, .modal-body select {
            padding: 10px 15px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: 14px;
            min-width: 200px;
        }
        .table-container {
            overflow-x: auto;
            border-radius: 10px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        table {
            width: 100%;
            border-collapse: collapse;
            background: white;
        }
        th {
            background: #667eea;
            color: white;
            padding: 15px 12px;
            text-align: left;
            font-weight: 600;
            font-size: 14px;
        }
        td {
            padding: 12px;
            border-bottom: 1px solid #e2e8f0;
            color: #4a5568;
            vertical-align: top;
        }
        tr:hover {
            background: #f7fafc;
        }
        .actions-cell {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        .total-row {
            background: #e9ecef;
            font-weight: 700;
        }
        .no-data {
            text-align: center;
            padding: 50px;
            color: #a0aec0;
            font-size: 16px;
        }
        .no-data i {
            font-size: 48px;
            margin-bottom: 20px;
            color: #cbd5e0;
        }
        .flash-message {
            padding: 14px 18px;
            border-radius: 10px;
            margin-bottom: 18px;
            font-weight: 600;
        }
        .flash-success {
            background: #c6f6d5;
            color: #22543d;
        }
        .flash-error {
            background: #fed7d7;
            color: #742a2a;
        }
        .modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.6);
            display: none;
            align-items: center;
            justify-content: center;
            padding: 20px;
            z-index: 999;
        }
        .modal-overlay.active {
            display: flex;
        }
        .modal-card {
            background: #fff;
            border-radius: 16px;
            width: min(720px, 100%);
            max-height: 90vh;
            overflow: auto;
            box-shadow: 0 24px 48px rgba(15, 23, 42, 0.25);
        }
        .modal-header {
            padding: 18px 22px;
            border-bottom: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .modal-body {
            padding: 22px;
        }
        .breakdown-list {
            width: 100%;
            border-collapse: collapse;
            margin-top: 12px;
        }
        .breakdown-list th {
            background: #edf2f7;
            color: #2d3748;
        }
        .breakdown-list td, .breakdown-list th {
            padding: 10px;
            border-bottom: 1px solid #e2e8f0;
        }
        .modal-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 14px;
        }
        .modal-footer {
            padding: 18px 22px;
            border-top: 1px solid #e2e8f0;
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }
        .info-chip {
            display: inline-block;
            padding: 6px 10px;
            border-radius: 999px;
            background: #edf2f7;
            color: #2d3748;
            font-size: 12px;
            font-weight: 600;
            margin-right: 8px;
            margin-bottom: 8px;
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
                padding: 20px;
                border-radius: 16px;
            }
        }
        @media (max-width: 480px) {
            .main-content {
                padding: 12px;
            }
            .container {
                padding: 16px;
                border-radius: 12px;
            }
            h1 {
                margin-bottom: 20px;
                font-size: 1.5rem;
            }
            .header-actions,
            .header-action-group,
            .filters,
            .actions-cell,
            .modal-footer {
                flex-direction: column;
                align-items: stretch;
            }
            .filters input,
            .filters select,
            .modal-body input,
            .modal-body select,
            .back-btn,
            .export-btn,
            .primary-btn,
            .secondary-btn,
            .danger-btn {
                width: 100%;
                min-width: 0;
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
                    aria-label="Open navigation"
                    aria-controls="dashboardSidebar"
                    aria-expanded="false">
                <i class="fas fa-bars"></i>
            </button>
            <div class="mobile-topbar-title">
                <strong>Fines Management</strong>
                <span><?php echo htmlspecialchars($current_role_label); ?></span>
            </div>
            <button type="button"
                    class="mobile-events-btn"
                    onclick="window.location.href='dashboard.php'"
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
                <a class="sidebar-tab-link" href="students_log.php">
                    <i class="fas fa-users"></i>
                    <span>Student Management</span>
                </a>
                <a class="sidebar-tab-link" href="dashboard.php?tab=scans">
                    <i class="fas fa-qrcode"></i>
                    <span>Scan Records</span>
                </a>
                <a class="sidebar-tab-link active" href="fines_management.php">
                    <i class="fas fa-money-bill-wave"></i>
                    <span>Fines Management</span>
                </a>
                <?php if ($current_user_role === 'admin'): ?>
                    <a class="sidebar-tab-link" href="dashboard.php?tab=users">
                        <i class="fas fa-user-lock"></i>
                        <span>User Accounts</span>
                    </a>
                <?php endif; ?>
                <a class="sidebar-logout" href="dashboard.php?action=logout">
                    <i class="fas fa-sign-out-alt"></i>
                    <span>Logout</span>
                </a>
            </nav>
        </aside>

        <div class="main-content">
            <div class="content-wrapper">
                <div class="container">
                    <div class="header-actions">
                        <h1>
                            <i class="fas fa-money-bill-wave"></i>
                            Fines Management
                        </h1>
                        <div class="header-action-group">
                            <button class="secondary-btn" type="button" onclick="openPaidHistoryModal()">
                                <i class="fas fa-clock-rotate-left"></i> Paid Fines
                            </button>
                            <button class="export-btn" onclick="exportToCSV()">
                                <i class="fas fa-download"></i> Export CSV
                            </button>
                        </div>
                    </div>

                    <button class="back-btn" onclick="window.location.href='dashboard.php'">
                        <i class="fas fa-arrow-left"></i>
                        Back to Dashboard
                    </button>

                    <?php if ($message !== ''): ?>
                        <div class="flash-message <?php echo $message_type === 'success' ? 'flash-success' : 'flash-error'; ?>">
                            <?php echo htmlspecialchars($message); ?>
                        </div>
                    <?php endif; ?>

                    <div class="summary-cards">
                        <div class="summary-card">
                            <div class="label">Total Active Fines</div>
                            <div class="value">PHP <?php echo number_format((float)($totals['total_amount'] ?? 0), 2); ?></div>
                        </div>
                        <div class="summary-card">
                            <div class="label">Students With Fines</div>
                            <div class="value"><?php echo (int)($totals['total_students'] ?? 0); ?></div>
                        </div>
                        <div class="summary-card">
                            <div class="label">Fine Entries</div>
                            <div class="value"><?php echo (int)($totals['total_fines'] ?? 0); ?></div>
                        </div>
                    </div>

                    <div class="filters">
                        <input type="text" id="searchInput" placeholder="Search by name or ID..." onkeyup="filterTable()">
                        <select id="sectionFilter" onchange="filterTable()">
                            <option value="">All Sections</option>
                            <?php foreach (array_keys($section_options) as $section): ?>
                                <option value="<?php echo htmlspecialchars($section); ?>">
                                    <?php echo htmlspecialchars($section); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button class="secondary-btn" onclick="resetFilters()">Reset Filters</button>
                    </div>

                    <div class="table-container">
                        <table id="finesTable">
                            <thead>
                                <tr>
                                    <th>Student ID</th>
                                    <th>Student Name</th>
                                    <th>Section</th>
                                    <th>Fine Entries</th>
                                    <th>Total Fines</th>
                                    <th>Latest Event Date</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($students)): ?>
                                    <?php foreach ($students as $student): ?>
                                        <?php $student_id = (string)$student['id']; ?>
                                        <tr data-student-id="<?php echo htmlspecialchars($student_id); ?>"
                                            data-student-name="<?php echo htmlspecialchars($student['snames']); ?>"
                                            data-section="<?php echo htmlspecialchars($student['section']); ?>"
                                            data-total="<?php echo htmlspecialchars(number_format((float)$student['total_amount'], 2, '.', '')); ?>"
                                            data-breakdown="<?php echo htmlspecialchars(json_encode($student_breakdowns[$student_id] ?? [], JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8'); ?>">
                                            <td><?php echo htmlspecialchars($student['id']); ?></td>
                                            <td><?php echo htmlspecialchars($student['snames']); ?></td>
                                            <td><?php echo htmlspecialchars($student['section']); ?></td>
                                            <td><?php echo (int)$student['fine_count']; ?></td>
                                            <td>PHP <?php echo number_format((float)$student['total_amount'], 2); ?></td>
                                            <td><?php echo !empty($student['latest_event_date']) ? date('M j, Y', strtotime($student['latest_event_date'])) : '-'; ?></td>
                                            <td class="actions-cell">
                                                <button class="primary-btn" type="button" onclick="openBreakdownModal(this)">View Total Fines</button>
                                                <button class="danger-btn" type="button" onclick="openPaidModal(this)">Mark as Paid</button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr class="no-data-row">
                                        <td colspan="7" class="no-data">
                                            <i class="fas fa-money-bill-wave"></i>
                                            <p>No fines recorded yet.</p>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                            <?php if (!empty($students)): ?>
                                <tfoot>
                                    <tr class="total-row">
                                        <td colspan="4" style="text-align: right;">Total:</td>
                                        <td>PHP <?php echo number_format((float)($totals['total_amount'] ?? 0), 2); ?></td>
                                        <td colspan="2"></td>
                                    </tr>
                                </tfoot>
                            <?php endif; ?>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="breakdownModal">
        <div class="modal-card">
            <div class="modal-header">
                <h2>Fine Breakdown</h2>
                <button class="secondary-btn" type="button" onclick="closeModal('breakdownModal')">Close</button>
            </div>
            <div class="modal-body">
                <div id="breakdownSummary"></div>
                <table class="breakdown-list">
                    <thead>
                        <tr>
                            <th>Event</th>
                            <th>Date</th>
                            <th>Amount</th>
                        </tr>
                    </thead>
                    <tbody id="breakdownTableBody"></tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="modal-overlay" id="paidModal">
        <div class="modal-card">
            <form method="post">
                <input type="hidden" name="action" value="mark_paid">
                <input type="hidden" name="student_id" id="paidStudentId">
                <div class="modal-header">
                    <h2>Mark Fines as Paid</h2>
                    <button class="secondary-btn" type="button" onclick="closeModal('paidModal')">Close</button>
                </div>
                <div class="modal-body">
                    <div id="paidSummary" style="margin-bottom: 16px;"></div>
                    <div class="modal-grid">
                        <div>
                            <label for="semesterInput">Semester</label><br>
                            <select id="semesterInput" name="semester" required>
                                <option value="1st Semester" <?php echo $default_semester === '1st Semester' ? 'selected' : ''; ?>>1st Semester</option>
                                <option value="2nd Semester" <?php echo $default_semester === '2nd Semester' ? 'selected' : ''; ?>>2nd Semester</option>
                                <option value="Summer">Summer</option>
                            </select>
                        </div>
                        <div>
                            <label for="schoolYearInput">School Year</label><br>
                            <input type="text" id="schoolYearInput" name="school_year" value="<?php echo htmlspecialchars($default_school_year); ?>" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="secondary-btn" type="button" onclick="closeModal('paidModal')">Cancel</button>
                    <button class="danger-btn" type="submit">Archive and Mark Paid</button>
                </div>
            </form>
        </div>
    </div>

    <div class="modal-overlay" id="paidHistoryModal">
        <div class="modal-card">
            <div class="modal-header">
                <h2>Paid Fines</h2>
                <button class="secondary-btn" type="button" onclick="closeModal('paidHistoryModal')">Close</button>
            </div>
            <div class="modal-body">
                <table class="breakdown-list" id="paidFinesTable">
                    <thead>
                        <tr>
                            <th>Student ID</th>
                            <th>Student Name</th>
                            <th>Section</th>
                            <th>Amount</th>
                            <th>Semester</th>
                            <th>School Year</th>
                            <th>Date Paid</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($paid_fines)): ?>
                            <?php foreach ($paid_fines as $paid): ?>
                                <tr data-section="<?php echo htmlspecialchars($paid['section'] ?? ''); ?>">
                                    <td><?php echo htmlspecialchars($paid['student_id']); ?></td>
                                    <td><?php echo htmlspecialchars($paid['student_name']); ?></td>
                                    <td><?php echo htmlspecialchars($paid['section'] ?? ''); ?></td>
                                    <td>PHP <?php echo number_format((float)$paid['amount'], 2); ?></td>
                                    <td><?php echo htmlspecialchars($paid['semester']); ?></td>
                                    <td><?php echo htmlspecialchars($paid['school_year']); ?></td>
                                    <td><?php echo !empty($paid['archived_at']) ? date('M j, Y h:i A', strtotime($paid['archived_at'])) : '-'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr class="no-data-row">
                                <td colspan="7" style="text-align:center; padding:16px;">No paid fines archived yet.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <script src="js/fines_management.js"></script>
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
