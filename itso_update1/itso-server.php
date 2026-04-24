<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

date_default_timezone_set('Asia/Manila');

// Include required files
$required_files = [
    'database.php',
    'logic/auth.php',
    'logic/config.php',
    'logic/student.php',
    'logic/attendance.php'
];

foreach ($required_files as $file) {
    if (file_exists($file)) {
        require_once $file;
    } else {
        die("ERROR: Required file not found: $file");
    }
}

// Handle logout
if (function_exists('handleLogout')) {
    handleLogout();
}

// Require login
if (function_exists('requireLogin')) {
    requireLogin();
}

// Current role
$currentRole = function_exists('getCurrentRole') ? (getCurrentRole() ?? 'viewer') : 'viewer';

// Role permissions for this page
$canRegisterStudents = in_array($currentRole, ['admin'], true);
$canManageStudents   = in_array($currentRole, ['admin', 'staff'], true);
$canViewScans        = in_array($currentRole, ['admin', 'staff', 'viewer'], true);
$canDownloadPdf      = in_array($currentRole, ['admin', 'staff'], true);

// Choose default active tab based on role
$defaultTab = 'scans';
if ($canRegisterStudents) {
    $defaultTab = 'registration';
} elseif ($canManageStudents) {
    $defaultTab = 'students';
}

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

// Optional: block unauthorized POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canRegisterStudents) {
        http_response_code(403);
        exit('Access denied.');
    }

    // If you already have a registration handler elsewhere,
    // keep it there. This block only protects POST submission.
}

// Load event names
if (isset($conn) && $conn) {
    $sql = "SELECT DISTINCT events FROM itso_attendance WHERE events IS NOT NULL AND events != '' ORDER BY events ASC";
    $result = $conn->query($sql);
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $event_options[] = $row['events'];
        }
    }
}

// Load display config
if (function_exists('getDisplayConfig')) {
    $displayConfig = getDisplayConfig();
}

$display_text = $displayConfig['display_text'];
$event_date = $displayConfig['event_date'];
$start_time = $displayConfig['start_time'];
$end_time = $displayConfig['end_time'];
$fine_amount = $displayConfig['fine_amount'];
$scan_mode = $displayConfig['scan_mode'];
?>
<!DOCTYPE html>
<html>
<head>
    <title>ITSO EVENTS ATTENDANCE AND FINES MONITORING SYSTEM</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
            background-color: #f5f5f5;
        }

        .tabs {
            display: flex;
            background-color: #e9ecef;
            border-radius: 10px 10px 0 0;
            overflow: hidden;
        }

        .tab {
            flex: 1;
            padding: 15px 20px;
            text-align: center;
            background-color: #e9ecef;
            color: #495057;
            text-decoration: none;
            font-weight: 500;
            border: none;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .tab:hover {
            background-color: #dee2e6;
        }

        .tab.active {
            background-color: #007bff;
            color: white;
        }

        .tab-content {
            display: none;
            background-color: white;
            padding: 30px;
            border-radius: 0 0 10px 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .tab-content.active {
            display: block;
        }

        .container {
            background-color: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        h1 {
            text-align: center;
            color: #333;
            margin-bottom: 30px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
            color: #555;
        }

        input[type="text"], select {
            width: 100%;
            padding: 12px;
            border: 2px solid #ddd;
            border-radius: 5px;
            font-size: 16px;
            box-sizing: border-box;
        }

        input[type="text"]:focus, select:focus {
            border-color: #4CAF50;
            outline: none;
        }

        .submit-btn {
            background-color: #0d220e;
            color: white;
            padding: 12px 30px;
            border: none;
            border-radius: 5px;
            font-size: 16px;
            cursor: pointer;
            width: 80%;
            margin-left: 50px;
        }

        .submit-btn:hover {
            background-color: #45a049;
        }

        .submitstd-btn {
            background-color: #4CAF50;
            color: white;
            padding: 12px 30px;
            border: none;
            border-radius: 5px;
            font-size: 16px;
            cursor: pointer;
            width: 20%;
            margin-left: 460px;
        }

        .submitstd-btn:hover {
            background-color: #45a049;
        }

        .message {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 5px;
            text-align: center;
        }

        .success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        @media (max-width: 600px) {
            .form-row {
                grid-template-columns: 1fr;
            }

            .submitstd-btn,
            .submit-btn {
                width: 100%;
                margin-left: 0;
            }
        }

        .scan-container {
            margin-top: 40px;
            background-color: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .scan-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .scan-title {
            color: #333;
            margin: 0;
        }

        .scans-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        .scans-table th, .scans-table td {
            padding: 12px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }

        .scans-table th {
            background-color: #f8f9fa;
            font-weight: bold;
            color: #333;
        }

        .scans-table tr:hover {
            background-color: #f5f5f5;
        }

        .no-scans {
            text-align: center;
            color: #666;
            font-style: italic;
            padding: 20px;
        }

        .logout-btn {
            display: inline-block;
            background-color: #dc3545;
            color: white;
            padding: 8px 16px;
            border: none;
            border-radius: 4px;
            font-size: 14px;
            cursor: pointer;
            margin-left: 10px;
            text-decoration: none;
        }

        .logout-btn:hover {
            background-color: #c82333;
        }

        .scan-type-tabs {
            display: flex;
            background-color: #f8f9fa;
            border-radius: 5px;
            overflow: hidden;
            border: 1px solid #dee2e6;
            margin-bottom: 20px;
        }

        .scan-type-tab {
            flex: 1;
            padding: 10px 15px;
            text-align: center;
            background-color: #f8f9fa;
            color: #495057;
            text-decoration: none;
            font-weight: 500;
            border: none;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .scan-type-tab:hover {
            background-color: #e9ecef;
        }

        .scan-type-tab.active {
            background-color: #007bff;
            color: white;
        }

        .role-badge {
            display: inline-block;
            margin-left: 8px;
            padding: 4px 10px;
            font-size: 12px;
            border-radius: 999px;
            background: #e9ecef;
            color: #333;
            font-weight: bold;
            text-transform: uppercase;
        }
    </style>

    <script>
        var currentScanType = 'all';
        var defaultTab = <?php echo json_encode($defaultTab); ?>;
        var canViewScans = <?php echo $canViewScans ? 'true' : 'false'; ?>;
        var canDownloadPdf = <?php echo $canDownloadPdf ? 'true' : 'false'; ?>;

        function showTab(tabName, element) {
            var targetTab = document.getElementById(tabName);
            if (!targetTab) return;

            var contents = document.getElementsByClassName('tab-content');
            for (var i = 0; i < contents.length; i++) {
                contents[i].classList.remove('active');
            }

            var tabs = document.getElementsByClassName('tab');
            for (var j = 0; j < tabs.length; j++) {
                tabs[j].classList.remove('active');
            }

            targetTab.classList.add('active');
            if (element) {
                element.classList.add('active');
            }

            var scanTabs = document.getElementById('scan-type-tabs');
            var courseFilter = document.getElementById('course-section-filter');

            if (tabName === 'scans' && canViewScans) {
                if (scanTabs) scanTabs.style.display = 'flex';
                if (courseFilter) courseFilter.style.display = 'block';
                loadScanData(currentScanType);
            } else {
                if (scanTabs) scanTabs.style.display = 'none';
                if (courseFilter) courseFilter.style.display = 'none';
            }
        }

        function showScanType(type, element) {
            var tabs = document.getElementsByClassName('scan-type-tab');
            for (var i = 0; i < tabs.length; i++) {
                tabs[i].classList.remove('active');
            }

            if (element) {
                element.classList.add('active');
            }

            currentScanType = type;
            loadScanData(type);
        }

        function loadScanData(scanType) {
            if (!canViewScans) return;

            var contentElement = document.getElementById('scan-report-content');
            if (!contentElement) return;

            contentElement.innerHTML = '<div style="text-align:center; padding:20px;">Loading...</div>';

            var url = 'scan_record.php?type=' + encodeURIComponent(scanType);

            if (scanType === 'custom') {
                var customDate = document.getElementById('custom-date').value;
                if (customDate) {
                    url = 'scan_record.php?date=' + encodeURIComponent(customDate);
                } else {
                    alert('Please select a date first');
                    contentElement.innerHTML = '';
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
                .then(function(response) { return response.text(); })
                .then(function(data) {
                    contentElement.innerHTML = data;
                })
                .catch(function() {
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
            loadScanData(currentScanType);
        }

        function clearCourseSectionFilter() {
            var course = document.getElementById('filter-course');
            var section = document.getElementById('filter-section');
            var eventName = document.getElementById('filter-event');

            if (course) course.value = '';
            if (section) section.value = '';
            if (eventName) eventName.value = '';

            loadScanData(currentScanType);
        }

        function downloadScanReportPDF() {
            if (!canDownloadPdf) {
                alert('Access denied.');
                return;
            }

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

        window.addEventListener('DOMContentLoaded', function () {
            var activeTabButton = document.querySelector('.tab[data-tab="' + defaultTab + '"]');
            if (activeTabButton) {
                showTab(defaultTab, activeTabButton);
            }
        });
    </script>
</head>
<body>
    <center><img src="itsologo.png" width="180" height="180" alt="ITSO Logo"></center>

    <div style="text-align: right;">
        <span>
            Welcome, <?php echo htmlspecialchars(getCurrentUsername() ?? 'User'); ?>
            <span class="role-badge"><?php echo htmlspecialchars($currentRole); ?></span>
        </span>
        <a href="?action=logout" class="logout-btn">Logout</a>
    </div>

    <br>

    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
        <h1 style="text-align: center; color: #333; margin-bottom: 30px; flex: 1;"><center>ADMIN PANEL</center></h1>
    </div>

    <div class="tabs">
        <?php if ($canRegisterStudents): ?>
            <button class="tab" data-tab="registration" type="button" onclick="showTab('registration', this)">Student Registration</button>
        <?php endif; ?>

        <?php if ($canManageStudents): ?>
            <button class="tab" data-tab="students" type="button" onclick="showTab('students', this)">Student Management</button>
        <?php endif; ?>

        <?php if ($canViewScans): ?>
            <button class="tab" data-tab="scans" type="button" onclick="showTab('scans', this)">Scan Report</button>
        <?php endif; ?>
    </div>

    <?php if ($canViewScans): ?>
    <div class="scan-type-tabs" id="scan-type-tabs" style="display: none;">
        <button class="scan-type-tab active" type="button" onclick="showScanType('all', this)">All Records</button>
        <button class="scan-type-tab" type="button" onclick="showScanType('today', this)">Today</button>
        <button class="scan-type-tab" type="button" onclick="showScanType('yesterday', this)">Yesterday</button>
        <input type="date" id="custom-date" style="margin-left: 10px; padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
        <button class="scan-type-tab" type="button" onclick="showScanType('custom', this)" style="margin-left: 5px;">View Date</button>
        <button class="scan-type-tab clear-filter" type="button" onclick="clearFilter()" style="margin-left: 10px; background-color: #6c757d;">Clear Filter</button>
    </div>

    <div id="course-section-filter" style="display: none; margin-bottom: 20px; padding: 15px; background-color: #f8f9fa; border-radius: 5px; border: 1px solid #dee2e6;">
        <div style="display: flex; gap: 20px; align-items: center; flex-wrap: wrap;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <label for="filter-course" style="margin: 0; font-weight: bold;">Course:</label>
                <select id="filter-course" style="padding: 8px; border: 1px solid #ddd; border-radius: 4px; min-width: 120px;">
                    <option value="">All Courses</option>
                    <option value="BSIT">BSIT</option>
                </select>
            </div>

            <div style="display: flex; align-items: center; gap: 10px;">
                <label for="filter-section" style="margin: 0; font-weight: bold;">Section:</label>
                <select id="filter-section" style="padding: 8px; border: 1px solid #ddd; border-radius: 4px; min-width: 120px;">
                    <option value="">All Sections</option>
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

            <div style="display: flex; align-items: center; gap: 10px;">
                <label for="filter-event" style="margin: 0; font-weight: bold;">Event:</label>
                <select id="filter-event" style="padding: 8px; border: 1px solid #ddd; border-radius: 4px; min-width: 180px;">
                    <option value="">All Events</option>
                    <?php foreach ($event_options as $event_name): ?>
                        <option value="<?php echo htmlspecialchars($event_name); ?>">
                            <?php echo htmlspecialchars($event_name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <button type="button" onclick="applyCourseSectionFilter()" style="padding: 8px 16px; background-color: #007bff; color: white; border: none; border-radius: 4px; cursor: pointer;">Apply Filter</button>
            <button type="button" onclick="clearCourseSectionFilter()" style="padding: 8px 16px; background-color: #6c757d; color: white; border: none; border-radius: 4px; cursor: pointer;">Clear</button>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($canRegisterStudents): ?>
    <div id="registration" class="tab-content">
        <h2>Student Registration</h2>

        <?php if ($message): ?>
            <div class="message <?php echo htmlspecialchars($message_type); ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <form method="post" action="">
            <div class="form-row">
                <div class="form-group">
                    <label for="rfid_number">RFID Number:</label>
                    <input type="text" id="rfid_number" name="rfid_number" required placeholder="Scan or enter RFID number">
                </div>

                <div class="form-group">
                    <label for="student_number">Student Number:</label>
                    <input type="text" id="student_number" name="student_number" required placeholder="Enter student number">
                </div>
            </div>

            <div class="form-group">
                <label for="name">Full Name:</label>
                <input type="text" id="name" name="name" required placeholder="Enter student's full name">
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="year_level">Course:</label>
                    <select id="year_level" name="year_level" required>
                        <option value="">Select Course</option>
                        <option value="BSIT">BSIT</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="section">Section:</label>
                    <select id="section" name="section" required>
                        <option value="">Select Section</option>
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
            </div>

            <div class="form-group">
                <input type="submit" value="Register Student" class="submitstd-btn">
            </div>
        </form>
    </div>
    <?php endif; ?>

    <?php if ($canManageStudents): ?>
    <div id="students" class="tab-content">
        <h2>Student Management</h2>
        <p style="color: #666; margin-bottom: 20px;">Manage registered students and view their information.</p>

        <div style="text-align: center; margin-bottom: 20px;">
            <button type="button" onclick="window.open('students_log.php', '_blank')" class="submit-btn" style="width: auto; padding: 12px 30px;">
                View Students
            </button>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($canViewScans): ?>
    <div id="scans" class="tab-content">
        <h2>Scan Report</h2>
        <p style="color: #666; margin-bottom: 20px;">This report shows all scans recorded by the RFID scanner interface.</p>

        <div id="recent-scans">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                <h3 id="scan-report-title" style="margin: 0;">Attendance Records</h3>

                <?php if ($canDownloadPdf): ?>
                <button
                    id="download-scan-pdf-btn"
                    type="button"
                    onclick="downloadScanReportPDF()"
                    style="padding: 8px 16px; background-color: #28a745; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; display: flex; align-items: center; gap: 5px;"
                >
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                        <path d="M.5 9.9a.5.5 0 0 1 .5.5v2.5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-2.5a.5.5 0 0 1 1 0v2.5a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2v-2.5a.5.5 0 0 1 .5-.5z"/>
                        <path d="M7.646 11.854a.5.5 0 0 0 .708 0l3-3a.5.5 0 0 0-.708-.708L8.5 10.293V1.5a.5.5 0 0 0-1 0v8.793L5.354 8.146a.5.5 0 1 0-.708.708l3 3z"/>
                    </svg>
                    Download PDF
                </button>
                <?php endif; ?>
            </div>

            <div id="scan-report-content">
                <?php
                if (function_exists('getRecentAttendance')) {
                    $recent_attendance = getRecentAttendance(20);
                    if (count($recent_attendance) > 0):
                ?>
                <table class="scans-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Event</th>
                            <th>Student Name</th>
                            <th>Course</th>
                            <th>Section</th>
                            <th>Login AM</th>
                            <th>Logout AM</th>
                            <th>Login PM</th>
                            <th>Logout PM</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_attendance as $attendance): ?>
                        <tr>
                            <td><?php echo htmlspecialchars(date('M j, Y', strtotime($attendance['attendance_date']))); ?></td>
                            <td><?php echo htmlspecialchars($attendance['events'] ?: 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($attendance['snames']); ?></td>
                            <td><?php echo htmlspecialchars($attendance['course']); ?></td>
                            <td><?php echo htmlspecialchars($attendance['section']); ?></td>
                            <td><?php echo htmlspecialchars($attendance['login_am_time'] ?: '-'); ?></td>
                            <td><?php echo htmlspecialchars($attendance['logout_am_time'] ?: '-'); ?></td>
                            <td><?php echo htmlspecialchars($attendance['login_pm_time'] ?: '-'); ?></td>
                            <td><?php echo htmlspecialchars($attendance['logout_pm_time'] ?: '-'); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                    <div class="no-scans">No attendance records found yet. Records will appear here when students scan their RFID cards.</div>
                <?php
                    endif;
                } else {
                    echo '<div class="no-scans">Attendance function not available</div>';
                }
                ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
</body>
</html>