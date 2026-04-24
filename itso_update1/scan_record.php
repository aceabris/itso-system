<?php
// Set timezone to Philippines (UTC+8)
date_default_timezone_set('Asia/Manila');

// Include logic files
require_once 'logic/attendance.php';
require_once 'database.php';

// AJAX handler for attendance filtering
$type = $_GET['type'] ?? 'all';
$date = $_GET['date'] ?? null;
$course = $_GET['course'] ?? null;
$section = $_GET['section'] ?? null;
$event = $_GET['event'] ?? null;
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

// Build the query with filters
global $conn;

$where_clauses = [];
$params = [];
$param_types = '';

// Date filters
if ($date) {
    $where_clauses[] = 'a.attendance_date = ?';
    $params[] = $date;
    $param_types .= 's';
} elseif ($type === 'today') {
    $where_clauses[] = 'a.attendance_date = ?';
    $params[] = date('Y-m-d');
    $param_types .= 's';
} elseif ($type === 'yesterday') {
    $where_clauses[] = 'a.attendance_date = ?';
    $params[] = date('Y-m-d', strtotime('-1 day'));
    $param_types .= 's';
}

// Event filter - FIXED: Use $where_clauses instead of $conditions
if (!empty($event)) {
    $where_clauses[] = 'a.events = ?';
    $params[] = $event;
    $param_types .= 's';
}

// Section filter
if (!empty($section)) {
    $where_clauses[] = 'st.section = ?';
    $params[] = $section;
    $param_types .= 's';
}

// Course filter - ADD THIS if you want course filtering
if (!empty($course)) {
    $where_clauses[] = 'st.course = ?';
    $params[] = $course;
    $param_types .= 's';
}

$where_sql = '';
if (!empty($where_clauses)) {
    $where_sql = 'WHERE ' . implode(' AND ', $where_clauses);
}

$order_sql = ($type === 'all' && !$date) ? 'ORDER BY a.attendance_date DESC, a.updated_at DESC' : 'ORDER BY st.snames';

$count_sql = "SELECT COUNT(*) AS total
              FROM itso_attendance a
              JOIN rfid_tb st ON a.id = st.id
              $where_sql";

$count_stmt = $conn->prepare($count_sql);
if (!empty($params)) {
    $count_stmt->bind_param($param_types, ...$params);
}
$count_stmt->execute();
$count_result = $count_stmt->get_result();
$total_records = (int)(($count_result->fetch_assoc()['total'] ?? 0));
$count_stmt->close();
$total_pages = max(1, (int)ceil($total_records / $limit));

$attendance_sql = "SELECT a.attendance_date, st.snames, st.id, st.section, st.course,
                  a.login_am_time, a.logout_am_time, a.login_pm_time, a.logout_pm_time, a.events
                  FROM itso_attendance a
                  JOIN rfid_tb st ON a.id = st.id
                  $where_sql
                  $order_sql LIMIT ? OFFSET ?";

$params[] = $limit;
$params[] = $offset;
$param_types .= 'ii';

// Debug: Log the SQL query and parameters (remove in production)
error_log("SQL: " . $attendance_sql);
error_log("Params: " . print_r($params, true));

$stmt = $conn->prepare($attendance_sql);
if (!empty($params)) {
    $stmt->bind_param($param_types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

$attendance = [];
while ($row = $result->fetch_assoc()) {
    $attendance[] = $row;
}
$stmt->close();

if (count($attendance) > 0):
?>
<table class="scans-table">
    <thead>
        <tr>
            <th>Date</th>
            <th>Student Name</th>
            <th>Student ID</th>
            <th>Course</th>
            <th>Section</th>
            <th>Login AM</th>
            <th>Logout AM</th>
            <th>Login PM</th>
            <th>Logout PM</th>
            <th>Event</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($attendance as $record): ?>
        <tr>
            <td><?php echo htmlspecialchars(date('M j, Y', strtotime($record['attendance_date']))); ?></td>
            <td><?php echo htmlspecialchars($record['snames']); ?></td>
            <td><?php echo htmlspecialchars($record['id'] ?? '') ?></td>
            <td><?php echo htmlspecialchars($record['course'] ?? 'N/A'); ?></td>
            <td><?php echo htmlspecialchars($record['section']); ?></td>
            <td><?php echo htmlspecialchars($record['login_am_time'] ?: '-'); ?></td>
            <td><?php echo htmlspecialchars($record['logout_am_time'] ?: '-'); ?></td>
            <td><?php echo htmlspecialchars($record['login_pm_time'] ?: '-'); ?></td>
            <td><?php echo htmlspecialchars($record['logout_pm_time'] ?: '-'); ?></td>
            <td><?php echo htmlspecialchars($record['events'] ?: 'N/A'); ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php else: ?>
<div class="no-scans">No attendance records found matching the selected filters.</div>
<?php endif; ?>

<?php if ($total_records > 0 && $total_pages > 1): ?>
<div class="pagination">
    <?php if ($page > 1): ?>
        <button type="button" class="pagination-btn" onclick="loadScanPage(1)" title="First Page">&laquo;&laquo;</button>
        <button type="button" class="pagination-btn" onclick="loadScanPage(<?php echo $page - 1; ?>)">&laquo;</button>
    <?php endif; ?>

    <?php
    $start_page = max(1, $page - 2);
    $end_page = min($total_pages, $page + 2);

    if ($start_page > 1) {
        echo '<span class="pagination-btn">...</span>';
    }

    for ($i = $start_page; $i <= $end_page; $i++):
    ?>
        <button type="button"
            class="pagination-btn <?php echo $i === $page ? 'active' : ''; ?>"
            onclick="loadScanPage(<?php echo $i; ?>)">
            <?php echo $i; ?>
        </button>
    <?php endfor; ?>

    <?php if ($end_page < $total_pages) echo '<span class="pagination-btn">...</span>'; ?>

    <?php if ($page < $total_pages): ?>
        <button type="button" class="pagination-btn" onclick="loadScanPage(<?php echo $page + 1; ?>)">&raquo;</button>
        <button type="button" class="pagination-btn" onclick="loadScanPage(<?php echo $total_pages; ?>)" title="Last Page">&raquo;&raquo;</button>
    <?php endif; ?>
</div>
<?php endif; ?>
