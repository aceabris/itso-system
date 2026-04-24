<?php
/**
 * Database Configuration and Connection
 * Handles database connection and table creation
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

// Set timezone to Philippines (UTC+8)
date_default_timezone_set('Asia/Manila');

// Database credentials
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "if0_39624059_lab_logbook";

// Create connection (without specifying database first)
$conn = new mysqli($servername, $username, $password);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set charset on FIRST connection
$conn->set_charset("utf8mb4");

// Create database if it doesn't exist
$create_db_sql = "CREATE DATABASE IF NOT EXISTS `$dbname` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
if ($conn->query($create_db_sql) !== TRUE) {
    die("Error creating database: " . $conn->error);
}

// Close connection and reconnect to the specific database
$conn->close();
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// IMPORTANT: Set charset again on the NEW connection
$conn->set_charset("utf8mb4");

// Create rfid_tb table if it doesn't exist (main student table)
$rfid_sql = "CREATE TABLE IF NOT EXISTS rfid_tb (
    id VARCHAR(20) NOT NULL PRIMARY KEY,
    rfid VARCHAR(50) NOT NULL UNIQUE,
    snames VARCHAR(100) NOT NULL,
    course VARCHAR(50) NOT NULL,
    section VARCHAR(50) NOT NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    phone VARCHAR(20) DEFAULT '',
    synced TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_rfid (rfid),
    INDEX idx_id (id),
    INDEX idx_status (status)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
$conn->query($rfid_sql);

$rfid_status_check = $conn->query("SHOW COLUMNS FROM rfid_tb LIKE 'status'");
if ($rfid_status_check && $rfid_status_check->num_rows === 0) {
    $conn->query("ALTER TABLE rfid_tb ADD COLUMN status ENUM('active','inactive') NOT NULL DEFAULT 'active' AFTER section");
}

$rfid_status_index_check = $conn->query("SHOW INDEX FROM rfid_tb WHERE Key_name = 'idx_status'");
if ($rfid_status_index_check && $rfid_status_index_check->num_rows === 0) {
    $conn->query("ALTER TABLE rfid_tb ADD INDEX idx_status (status)");
}

// Create itso_scans table if it doesn't exist
$scans_sql = "CREATE TABLE IF NOT EXISTS itso_scans (
    scan_id INT AUTO_INCREMENT PRIMARY KEY,
    id VARCHAR(20) NOT NULL,
    scan_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    scan_source VARCHAR(20) DEFAULT 'manual',
    scan_type VARCHAR(50),
    events TEXT,
    FOREIGN KEY (id) REFERENCES rfid_tb(id) ON DELETE CASCADE,
    INDEX idx_scan_time (scan_time),
    INDEX idx_student_id (id),
    INDEX idx_scan_source (scan_source)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
$conn->query($scans_sql);

// Create itso_attendance table if it doesn't exist
$attendance_sql = "CREATE TABLE IF NOT EXISTS itso_attendance (
    rfid VARCHAR(50) NULL,
    id VARCHAR(20) NOT NULL,
    attendance_date DATE NOT NULL,
    login_am_time TIME NULL,
    logout_am_time TIME NULL,
    login_pm_time TIME NULL,
    logout_pm_time TIME NULL,
    events TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id, attendance_date),
    FOREIGN KEY (id) REFERENCES rfid_tb(id) ON DELETE CASCADE,
    INDEX idx_date (attendance_date)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
$conn->query($attendance_sql);

$attendance_rfid_check = $conn->query("SHOW COLUMNS FROM itso_attendance LIKE 'rfid'");
if ($attendance_rfid_check && $attendance_rfid_check->num_rows === 0) {
    $conn->query("ALTER TABLE itso_attendance ADD COLUMN rfid VARCHAR(50) NULL FIRST");
}

$conn->query("
    UPDATE itso_attendance a
    JOIN rfid_tb r ON r.id = a.id
    SET a.rfid = r.rfid
    WHERE a.rfid IS NULL OR a.rfid = ''
");

$primary_key_result = $conn->query("SHOW INDEX FROM itso_attendance WHERE Key_name = 'PRIMARY' ORDER BY Seq_in_index");
if ($primary_key_result) {
    $primary_key_columns = [];
    while ($primary_key = $primary_key_result->fetch_assoc()) {
        $primary_key_columns[] = $primary_key['Column_name'];
    }

    if ($primary_key_columns !== ['id', 'attendance_date']) {
        $conn->query("ALTER TABLE itso_attendance DROP PRIMARY KEY, ADD PRIMARY KEY (id, attendance_date)");
    }
}

// Create fines table if it doesn't exist
$fines_sql = "CREATE TABLE IF NOT EXISTS fines (
    fine_id INT AUTO_INCREMENT PRIMARY KEY,
    id VARCHAR(20) NOT NULL,
    snames VARCHAR(100) NOT NULL,
    section VARCHAR(50),
    fine DECIMAL(10,2) DEFAULT 0.00,
    event_date DATE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id) REFERENCES rfid_tb(id) ON DELETE CASCADE,
    INDEX idx_student_id (id),
    INDEX idx_event_date (event_date)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
$conn->query($fines_sql);

// Create fines archive table if it doesn't exist
$fines_archive_sql = "CREATE TABLE IF NOT EXISTS fines_archive (
    archive_id INT AUTO_INCREMENT PRIMARY KEY,
    student_name VARCHAR(100) NOT NULL,
    student_id VARCHAR(20) NOT NULL,
    section VARCHAR(50) DEFAULT '',
    amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    semester VARCHAR(20) NOT NULL,
    school_year VARCHAR(30) NOT NULL,
    archived_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_archive_student_id (student_id),
    INDEX idx_archive_section (section),
    INDEX idx_archive_school_year (school_year)
) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
$conn->query($fines_archive_sql);

$archive_section_check = $conn->query("SHOW COLUMNS FROM fines_archive LIKE 'section'");
if ($archive_section_check && $archive_section_check->num_rows === 0) {
    $conn->query("ALTER TABLE fines_archive ADD COLUMN section VARCHAR(50) DEFAULT '' AFTER student_id");
    $conn->query("ALTER TABLE fines_archive ADD INDEX idx_archive_section (section)");
}

/**
 * Get database connection
 * @return mysqli
 */
function getDatabaseConnection() {
    global $conn;
    return $conn;
}

function checkConnection() {
    global $conn;
    if (!$conn || !$conn->ping()) {
        return false;
    }
    return true;
}

/**
 * Close database connection
 */
function closeDatabaseConnection() {
    global $conn;
    $conn->close();
}
