<?php

// Create rfid_tb table if it doesn't exist (main student table)
$sql = "CREATE TABLE IF NOT EXISTS rfid_tb (
    id VARCHAR(20) NOT NULL PRIMARY KEY,
    rfid VARCHAR(50) NOT NULL UNIQUE,
    snames VARCHAR(100) NOT NULL,
    course VARCHAR(50) NOT NULL,
    section VARCHAR(50) NOT NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_rfid (rfid),
    INDEX idx_id (id),
    INDEX idx_status (status)
)";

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
)";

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
)";

?>
