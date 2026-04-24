<?php
/**
 * PDF Generation Page for ITSO Attendance & Fines Management System
 */
require_once 'logic/auth.php';
require_once 'logic/attendance.php';
require_once 'logic/student.php';
require_once 'database.php';

// Check if user is logged in
requireLogin();

// Get parameters
$student_id = $_GET['student_id'] ?? null;
$type = $_GET['type'] ?? 'all';
$filter = $_GET['filter'] ?? 'all';
$date = $_GET['date'] ?? null;
$course = $_GET['course'] ?? null;
$section = $_GET['section'] ?? null;
$event = $_GET['event'] ?? null;

$attendanceReportTitle = 'Attendance Report';
if ($type === 'attendance') {
    $attendanceTitleParts = [];

    if ($filter === 'today') {
        $attendanceTitleParts[] = date('F j, Y');
    } elseif ($filter === 'yesterday') {
        $attendanceTitleParts[] = date('F j, Y', strtotime('-1 day'));
    } elseif (!empty($date)) {
        $attendanceTitleParts[] = date('F j, Y', strtotime($date));
    }

    if (!empty($section)) {
        $attendanceTitleParts[] = 'Section ' . $section;
    }

    if (!empty($event)) {
        $attendanceTitleParts[] = $event;
    }

    if (!empty($attendanceTitleParts)) {
        $attendanceReportTitle .= ' - ' . implode(' | ', $attendanceTitleParts);
    }
}

// Start output buffering
ob_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($type === 'attendance' ? $attendanceReportTitle : 'Generate PDF - ITSO System'); ?></title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 20px;
            background: #f3f4f6;
        }

        .pdf-container {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            max-width: 210mm;
            margin: 0 auto;
        }

        .header {
            text-align: center;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #3b82f6;
        }

        .header h1 {
            color: #1f2937;
            font-size: 18px;
            margin-bottom: 5px;
        }

        .header p {
            color: #6b7280;
            font-size: 12px;
        }

        .filter-box {
            background-color: #f0f0f0;
            padding: 10px;
            margin-bottom: 20px;
            border-radius: 5px;
            font-size: 12px;
            text-align: center;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }

        th, td {
            padding: 8px;
            border: 1px solid #ddd;
            text-align: left;
            font-size: 11px;
        }

        th {
            background: #3b82f6;
            color: white;
            font-weight: 600;
        }

        thead {
            display: table-header-group;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
            margin: 20px 0;
        }

        .stat-card {
            text-align: center;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
        }

        .stat-card h3 {
            color: #6b7280;
            font-size: 12px;
            margin-bottom: 5px;
        }

        .stat-card .value {
            font-size: 24px;
            font-weight: bold;
            color: #3b82f6;
        }

        .generated-date {
            text-align: right;
            font-size: 10px;
            color: #6b7280;
            margin-top: 20px;
        }

        .no-data {
            text-align: center;
            padding: 20px;
            color: #6b7280;
            font-style: italic;
        }

        .page-info {
            font-size: 10px;
            color: #666;
            margin: 10px 0;
            text-align: right;
        }

        .report-page {
            width: 210mm;
            min-height: 297mm;
            margin: 0 auto;
            padding: 15mm 15mm 20mm 15mm;
            box-sizing: border-box;
            background: white;
            position: relative;
            display: block;
            page-break-after: always;
            break-after: page;
        }

        .report-page:last-child {
            page-break-after: auto;
            break-after: auto;
        }

        @page {
            size: A4;
            margin: 0;
        }

        @media print {
            body {
                margin: 0;
                padding: 0;
                background: white;
            }

            .pdf-container {
                margin: 0;
                padding: 0;
                box-shadow: none;
                max-width: none;
                border-radius: 0;
            }

            .report-page {
                page-break-after: always;
                break-after: page;
            }

            .report-page:last-child {
                page-break-after: auto;
                break-after: auto;
            }

            table {
                page-break-inside: auto;
            }

            tr {
                page-break-inside: avoid;
                break-inside: avoid;
            }

            thead {
                display: table-header-group;
            }

            tfoot {
                display: table-footer-group;
            }
        }
    </style>
</head>
<body>
    <div class="pdf-container" id="pdf-content">

        <?php if ($type === 'dashboard'): ?>
            <?php $stats = getDashboardStats(); ?>
            <h2>Dashboard Statistics</h2>
            <div class="stats-grid">
                <div class="stat-card">
                    <h3>Total Students</h3>
                    <p class="value"><?php echo $stats['total_students']; ?></p>
                </div>
                <div class="stat-card">
                    <h3>Today's Attendance</h3>
                    <p class="value"><?php echo $stats['today_attendance']; ?></p>
                </div>
                <div class="stat-card">
                    <h3>Active Students</h3>
                    <p class="value"><?php echo $stats['active_students']; ?></p>
                </div>
                <div class="stat-card">
                    <h3>Total Scans Today</h3>
                    <p class="value"><?php echo $stats['total_scans']; ?></p>
                </div>
            </div>

        <?php elseif ($type === 'users'): ?>
            <?php
            $pagination_data = getStudentsPaginated(1, 1000);
            $students = $pagination_data['students'];
            ?>
            <h2>Students List</h2>
            <table>
                <thead>
                    <tr>
                        <th>RFID Number</th>
                        <th>Student Number</th>
                        <th>Name</th>
                        <th>Year Level</th>
                        <th>Section</th>
                        <th>Registered Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($students)): ?>
                        <?php foreach ($students as $student): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($student['rfid']); ?></td>
                                <td><?php echo htmlspecialchars($student['id']); ?></td>
                                <td><?php echo htmlspecialchars($student['snames']); ?></td>
                                <td><?php echo htmlspecialchars($student['course']); ?></td>
                                <td><?php echo htmlspecialchars($student['section']); ?></td>
                                <td><?php echo htmlspecialchars(date('M j, Y', strtotime($student['created_at']))); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="no-data">No students registered yet.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>

        <?php elseif ($type === 'fines' && $student_id): ?>
            <?php
            $fines = getStudentFines($student_id);
            $summary = getStudentFinesSummary($student_id);
            $totalEvents = getTotalEvents();
            $student_name = '';

            if (!empty($fines)) {
                $student_name = $fines[0]['snames'] ?? '';
            } else {
                $stmt = $conn->prepare("SELECT snames FROM rfid_tb WHERE id = ?");
                $stmt->bind_param("s", $student_id);
                $stmt->execute();
                $result = $stmt->get_result();
                if ($row = $result->fetch_assoc()) {
                    $student_name = $row['snames'];
                }
                $stmt->close();
            }
            ?>
            <h2>Student Fines Report</h2>
            <table>
                <thead>
                    <tr>
                        <th>STUDENT</th>
                        <th>ID #</th>
                        <th>DATE</th>
                        <th>FINE</th>
                        <th># OF ACTIVITIES</th>
                        <th>TOTAL FINES</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($fines)): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($student_name); ?></td>
                            <td><?php echo htmlspecialchars($student_id); ?></td>
                            <td style="text-align: center;">-</td>
                            <td style="text-align: right;">₱0.00</td>
                            <td style="text-align: center;"><?php echo $totalEvents; ?></td>
                            <td style="text-align: right;">₱0.00</td>
                        </tr>
                    <?php else: ?>
                        <?php $rowCount = count($fines); ?>
                        <?php $firstRow = true; ?>
                        <?php foreach ($fines as $fine): ?>
                            <?php
                            $formattedDate = $fine['event_date'] ? date('m/d/Y', strtotime($fine['event_date'])) : '-';
                            $formattedFine = '₱' . number_format((float)$fine['fine'], 2);
                            ?>
                            <?php if ($firstRow): ?>
                                <tr>
                                    <td rowspan="<?php echo $rowCount; ?>"><?php echo htmlspecialchars($student_name); ?></td>
                                    <td rowspan="<?php echo $rowCount; ?>"><?php echo htmlspecialchars($student_id); ?></td>
                                    <td style="text-align: center;"><?php echo $formattedDate; ?></td>
                                    <td style="text-align: right;"><?php echo $formattedFine; ?></td>
                                    <td rowspan="<?php echo $rowCount; ?>" style="text-align: center;"><?php echo $totalEvents; ?></td>
                                    <td rowspan="<?php echo $rowCount; ?>" style="text-align: right;">₱<?php echo number_format($summary['total_fines'], 2); ?></td>
                                </tr>
                                <?php $firstRow = false; ?>
                            <?php else: ?>
                                <tr>
                                    <td style="text-align: center;"><?php echo $formattedDate; ?></td>
                                    <td style="text-align: right;"><?php echo $formattedFine; ?></td>
                                </tr>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

        <?php elseif ($type === 'attendance'): ?>
    <?php
    global $conn;

    $where_clauses = [];
    $params = [];
    $param_types = '';

    if ($date) {
        $where_clauses[] = 'a.attendance_date = ?';
        $params[] = $date;
        $param_types .= 's';
    } elseif ($filter === 'today') {
        $where_clauses[] = 'a.attendance_date = CURDATE()';
    } elseif ($filter === 'yesterday') {
        $where_clauses[] = 'a.attendance_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY)';
    }

    if ($course) {
        $where_clauses[] = 's.course = ?';
        $params[] = $course;
        $param_types .= 's';
    }

    if ($section) {
        $where_clauses[] = 's.section = ?';
        $params[] = $section;
        $param_types .= 's';
    }

    if ($event) {
        $where_clauses[] = 'a.events = ?';
        $params[] = $event;
        $param_types .= 's';
    }

    $where_sql = '';
    if (!empty($where_clauses)) {
        $where_sql = 'WHERE ' . implode(' AND ', $where_clauses);
    }

    // Sort by most recent login time descending
    $sql = "SELECT a.*, s.snames, s.course, s.section, s.id as student_id
            FROM itso_attendance a
            LEFT JOIN rfid_tb s ON a.id = s.id
            $where_sql
            ORDER BY GREATEST(
                COALESCE(a.login_am_time, '0000-00-00 00:00:00'),
                COALESCE(a.login_pm_time, '0000-00-00 00:00:00')
            ) ASC, a.attendance_date ASC";

    $stmt = $conn->prepare($sql);
    if (!empty($params)) {
        $stmt->bind_param($param_types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();

    $all_records = [];
    while ($row = $result->fetch_assoc()) {
        $all_records[] = $row;
    }
    $stmt->close();

    $records_per_page = 32;
    $chunks = array_chunk($all_records, $records_per_page);
    $total_pages = count($chunks);
    $total_records = count($all_records);

    $filter_parts = [];
    if ($filter === 'today') {
        $filter_parts[] = "Date: " . date('F j, Y');
    } elseif ($filter === 'yesterday') {
        $filter_parts[] = "Date: " . date('F j, Y', strtotime('-1 day'));
    } elseif ($date) {
        $filter_parts[] = "Date: " . date('F j, Y', strtotime($date));
    }

    if ($course) $filter_parts[] = "Course: $course";
    if ($section) $filter_parts[] = "Section: $section";
    if ($event) $filter_parts[] = "Event: $event";

    $filter_text = !empty($filter_parts) ? implode(' | ', $filter_parts) : 'All Records';
    ?>

    <?php if (empty($all_records)): ?>
        <div style="text-align: center; padding: 50px;">
            <h2>No attendance records found</h2>
            <p>Filters applied: <?php echo htmlspecialchars($filter_text); ?></p>
        </div>
    <?php else: ?>
        <?php foreach ($chunks as $page_num => $page_records): ?>
            <div class="report-page">
                <div style="text-align: center; margin-bottom: 15px;">
                    <img src="itsologo.png" alt="ITSO Logo" style="max-width: 50px; height: 50px;">
                    <h1 style="font-size: 16px; margin: 5px 0; color: #1f2937;">ITSO ACTIVITIES ATTENDANCE AND FINES MANAGEMENT SYSTEM</h1>
                    <p style="font-size: 10px; margin: 0; color: #6b7280;">Generated Report</p>
                </div>

                <h2 style="text-align: center; font-size: 14px; margin: 10px 0 15px 0;"><?php echo htmlspecialchars($attendanceReportTitle); ?></h2>

                <div style="background: #f0f0f0; padding: 8px; margin-bottom: 15px; border-radius: 5px; text-align: center; font-size: 11px;">
                    <strong><?php echo htmlspecialchars($filter_text); ?></strong>
                </div>

                <div style="font-size: 9px; color: #666; margin-bottom: 10px; text-align: right;">
                    Page <?php echo $page_num + 1; ?> of <?php echo $total_pages; ?> |
                    Records <?php echo ($page_num * $records_per_page) + 1; ?> - <?php echo min(($page_num + 1) * $records_per_page, $total_records); ?>
                    of <?php echo $total_records; ?> |
                    Sorted by: Most recent login time
                </div>

                <table style="width: 100%; border-collapse: collapse; font-size: 9px;">
                    <thead>
                        <tr>
                            <th style="padding: 6px; border: 1px solid #ddd; background: #3b82f6; color: white; text-align: center; width: 40px;">#</th>
                            <th style="padding: 6px; border: 1px solid #ddd; background: #3b82f6; color: white; text-align: left;">Student Name</th>
                            <th style="padding: 6px; border: 1px solid #ddd; background: #3b82f6; color: white; text-align: left;">Student ID</th>
                            <th style="padding: 6px; border: 1px solid #ddd; background: #3b82f6; color: white; text-align: center;">Login AM</th>
                            <th style="padding: 6px; border: 1px solid #ddd; background: #3b82f6; color: white; text-align: center;">Logout AM</th>
                            <th style="padding: 6px; border: 1px solid #ddd; background: #3b82f6; color: white; text-align: center;">Login PM</th>
                            <th style="padding: 6px; border: 1px solid #ddd; background: #3b82f6; color: white; text-align: center;">Logout PM</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $row_counter = ($page_num * $records_per_page) + 1;
                        foreach ($page_records as $record): 
                        ?>
                            <tr>
                                <td style="padding: 4px; border: 1px solid #ddd; text-align: center;"><?php echo $row_counter++; ?></td>
                                <td style="padding: 4px; border: 1px solid #ddd;"><?php echo htmlspecialchars($record['snames'] ?? '-'); ?></td>
                                <td style="padding: 4px; border: 1px solid #ddd; text-align: center;"><?php echo htmlspecialchars($record['student_id'] ?? $record['id'] ?? '-'); ?></td>
                                <td style="padding: 4px; border: 1px solid #ddd; text-align: center;"><?php echo htmlspecialchars($record['login_am_time'] ?? '-'); ?></td>
                                <td style="padding: 4px; border: 1px solid #ddd; text-align: center;"><?php echo htmlspecialchars($record['logout_am_time'] ?? '-'); ?></td>
                                <td style="padding: 4px; border: 1px solid #ddd; text-align: center;"><?php echo htmlspecialchars($record['login_pm_time'] ?? '-'); ?></td>
                                <td style="padding: 4px; border: 1px solid #ddd; text-align: center;"><?php echo htmlspecialchars($record['logout_pm_time'] ?? '-'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div style="position: absolute; bottom: 15mm; right: 15mm; font-size: 8px; color: #666;">
                    Generated on: <?php echo date('F j, Y g:i A'); ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
<?php endif; ?>

    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const urlParams = new URLSearchParams(window.location.search);
            const type = urlParams.get('type');

            if (type) {
                setTimeout(function () {
                    window.print();
                }, 300);
            }
        });
    </script>
</body>
</html>
<?php
ob_end_flush();
?>
