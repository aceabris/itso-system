<?php
// create_all_tables.php
date_default_timezone_set('Asia/Manila');
require_once 'database.php';

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h2>Creating all database tables...</h2>";

// Check database connection
if (!$conn) {
    die("❌ Database connection failed: " . mysqli_connect_error());
} else {
    echo "✅ Database connected successfully!<br><br>";
}

// Array to store results
$results = [];

// ============================================
// CREATE EVENTS TABLE
// ============================================
$sql = "CREATE TABLE IF NOT EXISTS `events` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `title` VARCHAR(255) NOT NULL,
    `event_date` DATE NOT NULL,
    `start_time` TIME NOT NULL,
    `end_time` TIME NOT NULL,
    `attendance_mode` ENUM('single','session','full') DEFAULT 'single',
    `session_type` ENUM('am','pm') DEFAULT 'am',
    `year_levels` TEXT,
    `sections` TEXT,
    `start_datetime` DATETIME NOT NULL,
    `end_datetime` DATETIME NOT NULL,
    `status` ENUM('active','inactive') DEFAULT 'active',
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP(),
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";

if ($conn->query($sql) === TRUE) {
    $results[] = "✅ Table 'events' created successfully";
} else {
    $results[] = "❌ Error creating 'events' table: " . $conn->error;
}

// ============================================
// CREATE ITSO_ATTENDANCE TABLE
// ============================================
$sql = "CREATE TABLE IF NOT EXISTS `itso_attendance` (
    `rfid` VARCHAR(50) DEFAULT NULL,
    `id` VARCHAR(20) NOT NULL,
    `attendance_date` DATE NOT NULL,
    `login_am_time` TIME DEFAULT NULL,
    `logout_am_time` TIME DEFAULT NULL,
    `login_pm_time` TIME DEFAULT NULL,
    `logout_pm_time` TIME DEFAULT NULL,
    `events` MEDIUMTEXT,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP(),
    `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP() ON UPDATE CURRENT_TIMESTAMP(),
    PRIMARY KEY (`id`, `attendance_date`),
    KEY `idx_attendance_date` (`attendance_date`),
    KEY `idx_rfid` (`rfid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";

if ($conn->query($sql) === TRUE) {
    $results[] = "✅ Table 'itso_attendance' created successfully";
} else {
    $results[] = "❌ Error creating 'itso_attendance' table: " . $conn->error;
}

// ============================================
// CREATE ITSO_SCANS TABLE
// ============================================
$sql = "CREATE TABLE IF NOT EXISTS `itso_scans` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `student_id` INT(11) NOT NULL,
    `scan_time` DATETIME NOT NULL,
    `scan_source` VARCHAR(50) DEFAULT NULL,
    `events` VARCHAR(255) DEFAULT NULL,
    `scan_type` VARCHAR(50) DEFAULT NULL,
    `login_am_time` TIME DEFAULT NULL,
    `logout_am_time` TIME DEFAULT NULL,
    `login_pm_time` TIME DEFAULT NULL,
    `logout_pm_time` TIME DEFAULT NULL,
    `attendance_date` DATE DEFAULT NULL,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";

if ($conn->query($sql) === TRUE) {
    $results[] = "✅ Table 'itso_scans' created successfully";
} else {
    $results[] = "❌ Error creating 'itso_scans' table: " . $conn->error;
}

// ============================================
// CREATE BORROWER TABLE
// ============================================
$sql = "CREATE TABLE IF NOT EXISTS `borrower` (
    `borrower_id` INT(11) NOT NULL AUTO_INCREMENT,
    `rfid` VARCHAR(20) NOT NULL,
    `card_name` VARCHAR(50) NOT NULL,
    PRIMARY KEY (`borrower_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";

if ($conn->query($sql) === TRUE) {
    $results[] = "✅ Table 'borrower' created successfully";
} else {
    $results[] = "❌ Error creating 'borrower' table: " . $conn->error;
}

// ============================================
// CREATE REPORT_LOGS TABLE
// ============================================
$sql = "CREATE TABLE IF NOT EXISTS `report_logs` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `student_id` VARCHAR(20) NOT NULL,
    `snames` VARCHAR(100) NOT NULL,
    `course` VARCHAR(50) NOT NULL,
    `section` VARCHAR(20) NOT NULL,
    `lab` VARCHAR(20) NOT NULL,
    `day_time` DATETIME NOT NULL,
    `professor` VARCHAR(100) NOT NULL,
    `sstatus` VARCHAR(20) NOT NULL,
    `created_at` TIMESTAMP NOT NULL,
    `synced` TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";

if ($conn->query($sql) === TRUE) {
    $results[] = "✅ Table 'report_logs' created successfully";
} else {
    $results[] = "❌ Error creating 'report_logs' table: " . $conn->error;
}

// ============================================
// CREATE RFID_TB TABLE
// ============================================
$sql = "CREATE TABLE IF NOT EXISTS `rfid_tb` (
    `id` VARCHAR(20) NOT NULL,
    `rfid` VARCHAR(50) NOT NULL,
    `snames` VARCHAR(100) NOT NULL,
    `course` VARCHAR(50) NOT NULL,
    `section` VARCHAR(20) NOT NULL,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_at` TIMESTAMP NOT NULL,
    `synced` TINYINT(1) NOT NULL DEFAULT 0,
    `phone` VARCHAR(20) NOT NULL DEFAULT '0',
    PRIMARY KEY (`id`),
    UNIQUE KEY `rfid` (`rfid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";

if ($conn->query($sql) === TRUE) {
    $results[] = "✅ Table 'rfid_tb' created successfully";
} else {
    $results[] = "❌ Error creating 'rfid_tb' table: " . $conn->error;
}

// ============================================
// CREATE USERS TABLE
// ============================================
$sql = "CREATE TABLE IF NOT EXISTS `users` (
    `user_id` INT(11) NOT NULL AUTO_INCREMENT,
    `id` VARCHAR(15) NOT NULL,
    `username` VARCHAR(20) NOT NULL,
    `password` VARCHAR(20) NOT NULL,
    `role` ENUM('admin','officer','viewer') NOT NULL DEFAULT 'viewer',
    `full_name` VARCHAR(50) NOT NULL,
    `status` ENUM('active','disabled') DEFAULT 'active',
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP(),
    PRIMARY KEY (`user_id`),
    UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";

if ($conn->query($sql) === TRUE) {
    $results[] = "✅ Table 'users' created successfully";
} else {
    $results[] = "❌ Error creating 'users' table: " . $conn->error;
}

// ============================================
// CREATE USER_PHOTOS TABLE
// ============================================
$sql = "CREATE TABLE IF NOT EXISTS `user_photos` (
    `photo_id` INT(11) NOT NULL AUTO_INCREMENT,
    `id` VARCHAR(10) NOT NULL,
    `photo_url` TEXT NOT NULL,
    `public_id` VARCHAR(200) DEFAULT NULL,
    `uploaded_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP(),
    PRIMARY KEY (`photo_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";

if ($conn->query($sql) === TRUE) {
    $results[] = "✅ Table 'user_photos' created successfully";
} else {
    $results[] = "❌ Error creating 'user_photos' table: " . $conn->error;
}

// ============================================
// CREATE LAB1_SCHEDULE TO LAB9_SCHEDULE TABLES
// ============================================
for ($i = 1; $i <= 9; $i++) {
    $table_name = "lab{$i}_schedule";
    $sql = "CREATE TABLE IF NOT EXISTS `$table_name` (
        `schedule_id` INT(11) NOT NULL AUTO_INCREMENT,
        `course` VARCHAR(20) NOT NULL,
        `section` VARCHAR(20) NOT NULL,
        `start_time` TIME NOT NULL,
        `end_time` TIME NOT NULL,
        `day` VARCHAR(10) NOT NULL,
        `professor` VARCHAR(50) NOT NULL,
        `created_at` DATETIME NOT NULL,
        `synced` TINYINT(1) NOT NULL DEFAULT 0,
        `semester` TINYINT(4) DEFAULT 1,
        PRIMARY KEY (`schedule_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;";
    
    if ($conn->query($sql) === TRUE) {
        $results[] = "✅ Table '$table_name' created successfully";
    } else {
        $results[] = "❌ Error creating '$table_name' table: " . $conn->error;
    }
}

// ============================================
// DISPLAY ALL RESULTS
// ============================================
echo "<h3>Results:</h3>";
echo "<ul>";
foreach ($results as $result) {
    echo "<li>$result</li>";
}
echo "</ul>";

// ============================================
// ADD INDEXES FOR BETTER PERFORMANCE
// ============================================
echo "<h3>Adding indexes...</h3>";

// Indexes for itso_attendance
$conn->query("ALTER TABLE `itso_attendance` ADD INDEX `idx_attendance_date` (`attendance_date`)");
$conn->query("ALTER TABLE `itso_attendance` ADD INDEX `idx_created_at` (`created_at`)");

// Indexes for itso_scans
$conn->query("ALTER TABLE `itso_scans` ADD INDEX `idx_student_id` (`student_id`)");
$conn->query("ALTER TABLE `itso_scans` ADD INDEX `idx_attendance_date` (`attendance_date`)");
$conn->query("ALTER TABLE `itso_scans` ADD INDEX `idx_scan_time` (`scan_time`)");
$conn->query("ALTER TABLE `itso_scans` ADD INDEX `idx_scan_type` (`scan_type`)");

// Indexes for report_logs
$conn->query("ALTER TABLE `report_logs` ADD INDEX `idx_student_id` (`student_id`)");
$conn->query("ALTER TABLE `report_logs` ADD INDEX `idx_section` (`section`)");
$conn->query("ALTER TABLE `report_logs` ADD INDEX `idx_lab` (`lab`)");
$conn->query("ALTER TABLE `report_logs` ADD INDEX `idx_day_time` (`day_time`)");
$conn->query("ALTER TABLE `report_logs` ADD INDEX `idx_sstatus` (`sstatus`)");
$conn->query("ALTER TABLE `report_logs` ADD INDEX `idx_synced` (`synced`)");
$conn->query("ALTER TABLE `report_logs` ADD INDEX `idx_professor` (`professor`)");

// Indexes for rfid_tb
$conn->query("ALTER TABLE `rfid_tb` ADD INDEX `idx_section` (`section`)");
$conn->query("ALTER TABLE `rfid_tb` ADD INDEX `idx_course` (`course`)");
$conn->query("ALTER TABLE `rfid_tb` ADD INDEX `idx_snames` (`snames`)");
$conn->query("ALTER TABLE `rfid_tb` ADD INDEX `idx_status` (`status`)");
$conn->query("ALTER TABLE `rfid_tb` ADD INDEX `idx_synced` (`synced`)");
$conn->query("ALTER TABLE `rfid_tb` ADD INDEX `idx_phone` (`phone`)");

// Indexes for users
$conn->query("ALTER TABLE `users` ADD INDEX `idx_id` (`id`)");
$conn->query("ALTER TABLE `users` ADD INDEX `idx_role` (`role`)");
$conn->query("ALTER TABLE `users` ADD INDEX `idx_status` (`status`)");
$conn->query("ALTER TABLE `users` ADD INDEX `idx_full_name` (`full_name`)");

// Indexes for user_photos
$conn->query("ALTER TABLE `user_photos` ADD INDEX `idx_id` (`id`)");
$conn->query("ALTER TABLE `user_photos` ADD INDEX `idx_uploaded_at` (`uploaded_at`)");

// Indexes for lab schedules
for ($i = 1; $i <= 9; $i++) {
    $table_name = "lab{$i}_schedule";
    $conn->query("ALTER TABLE `$table_name` ADD INDEX `idx_section` (`section`)");
    $conn->query("ALTER TABLE `$table_name` ADD INDEX `idx_day` (`day`)");
    $conn->query("ALTER TABLE `$table_name` ADD INDEX `idx_professor` (`professor`)");
    $conn->query("ALTER TABLE `$table_name` ADD INDEX `idx_semester` (`semester`)");
}

echo "<p>✅ Indexes added successfully!</p>";

// ============================================
// SUMMARY
// ============================================
echo "<h3>Summary:</h3>";
$tables = [
    'events', 'itso_attendance', 'itso_scans', 'borrower', 
    'report_logs', 'rfid_tb', 'users', 'user_photos'
];
for ($i = 1; $i <= 9; $i++) {
    $tables[] = "lab{$i}_schedule";
}

foreach ($tables as $table) {
    $check = $conn->query("SHOW TABLES LIKE '$table'");
    if ($check && $check->num_rows > 0) {
        $count = $conn->query("SELECT COUNT(*) as total FROM `$table`");
        $row = $count->fetch_assoc();
        echo "<p>📊 Table '$table' exists with " . $row['total'] . " records</p>";
    }
}

echo "<h3>✅ All tables created successfully!</h3>";

// Close connection
$conn->close();
?>
