<?php
require_once __DIR__ . '/../database.php';
require_once __DIR__ . '/config.php';

function getOngoingEvent() {
    global $conn;

    date_default_timezone_set('Asia/Manila');

    $today = date('Y-m-d');
    $now = date('H:i:s');

    $sql = "SELECT id, title, event_date, start_time, end_time
            FROM events
            WHERE status = 'active'
            AND event_date = ?
            AND start_time <= ?
            AND end_time >= ?
            ORDER BY start_datetime ASC
            LIMIT 1";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("sss", $today, $now, $now);
    $stmt->execute();
    $result = $stmt->get_result();

    $event = $result->fetch_assoc();

    $stmt->close();

    return $event ?: null;
}

function recordAttendance(string $rfidNumber, string $events = ''): array {
    global $conn;

    date_default_timezone_set('Asia/Manila');

    $event = getOngoingEvent();

    if (!$event) {
        return [
            'success' => false,
            'error' => 'No ongoing event or activity.'
        ];
    }

    // FIX #1: Don't overwrite events parameter, use $event_title for display
    $event_title = $event['title'] ?? 'Event';
    $current_time = date('H:i:s');
    $current_hour = (int) date('H');
    $current_minute = (int) date('i');
    $current_date = date('Y-m-d');

    // First, find the student
    $find_student_sql = "SELECT id, snames, course, section, status FROM rfid_tb WHERE rfid = ?";
    $find_stmt = $conn->prepare($find_student_sql);
    $find_stmt->bind_param("s", $rfidNumber);
    $find_stmt->execute();
    $result = $find_stmt->get_result();

    if ($result->num_rows == 0) {
        $find_stmt->close();
        return ['success' => false, 'error' => 'Student not found'];
    }

    $student = $result->fetch_assoc();
    $student_id = $student['id'];
    $find_stmt->close();

    if (($student['status'] ?? 'active') !== 'active') {
        return [
            'success' => false,
            'error' => 'This RFID card is inactive.',
            'snames' => $student['snames'],
            'course' => $student['course'],
            'section' => $student['section']
        ];
    }

    // FIX #2: Add duplicate scan prevention (within 5 seconds)
    $check_duplicate_sql = "SELECT MAX(created_at) as last_scan 
                            FROM itso_attendance 
                            WHERE id = ? AND attendance_date = ?";
    $check_duplicate_stmt = $conn->prepare($check_duplicate_sql);
    $check_duplicate_stmt->bind_param("ss", $student_id, $current_date);
    $check_duplicate_stmt->execute();
    $duplicate_result = $check_duplicate_stmt->get_result();
    $last_scan = $duplicate_result->fetch_assoc();
    $check_duplicate_stmt->close();
    
    if ($last_scan && !empty($last_scan['last_scan'])) {
        $last_scan_time = strtotime($last_scan['last_scan']);
        $current_time_seconds = time();
        $time_diff = $current_time_seconds - $last_scan_time;
        
        if ($time_diff < 5) { // Less than 5 seconds
            return [
                'success' => false,
                'error' => 'Please wait before scanning again. Duplicate scan detected.',
                'snames' => $student['snames'],
                'course' => $student['course'],
                'section' => $student['section']
            ];
        }
    }

    // Get start/end time from ongoing event
    $start_time = $event['start_time'];
    $end_time = $event['end_time'];

    $start_hour = 0;
    $start_minute = 0;
    if ($start_time) {
        $start_parts = explode(':', $start_time);
        if (count($start_parts) >= 2) {
            $start_hour = (int) $start_parts[0];
            $start_minute = (int) $start_parts[1];
        }
    }

    $end_hour = 17;
    $end_minute = 0;
    if ($end_time) {
        $end_parts = explode(':', $end_time);
        if (count($end_parts) >= 2) {
            $end_hour = (int) $end_parts[0];
            $end_minute = (int) $end_parts[1];
        }
    }

    // Convert to minutes for easier comparison
    $current_minutes = $current_hour * 60 + $current_minute;
    $start_minutes = $start_hour * 60 + $start_minute;
    $end_minutes = $end_hour * 60 + $end_minute;

    // Check if current time is before event start time
    if ($current_minutes < $start_minutes) {
        return [
            'success' => false,
            'error' => 'Scanning not allowed before event start time',
            'snames' => $student['snames'],
            'course' => $student['course'],
            'section' => $student['section']
        ];
    }

    // Check if current time is after event end time
    if ($current_minutes > $end_minutes) {
        return [
            'success' => false,
            'error' => 'Event has already ended',
            'snames' => $student['snames'],
            'course' => $student['course'],
            'section' => $student['section']
        ];
    }

    // Get scan mode from config
    $scan_mode = getScanMode();

    // Calculate login and logout windows
    $login_window_end = $start_minutes + 45; // 45 minutes after start (flexible)
    $logout_window_start = $end_minutes - 30; // 30 minutes before end
    
    // Determine if it's morning or afternoon session
    $is_morning_session = ($current_hour < 12);
    $is_afternoon_session = ($current_hour >= 12);

    // Determine scan type based on scan mode and time rules
    $time_column = null;
    $action = null;

    // SINGLE SCAN MODE - Only one scan total (just login)
    if ($scan_mode === SCAN_MODE_SINGLE) {
        // FIX #3: Add safety check - reject if trying to logout in single mode
        // Check if student already has any attendance record for today
        $check_sql = "SELECT login_am_time, logout_am_time, login_pm_time, logout_pm_time 
                      FROM itso_attendance 
                      WHERE id = ? AND attendance_date = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("ss", $student_id, $current_date);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        $has_attendance = false;
        
        if ($check_result->num_rows > 0) {
            $existing = $check_result->fetch_assoc();
            // Check if ANY time column is filled (login or logout)
            $has_attendance = !empty($existing['login_am_time']) || 
                             !empty($existing['logout_am_time']) || 
                             !empty($existing['login_pm_time']) || 
                             !empty($existing['logout_pm_time']);
            
            // If already has attendance, reject
            if ($has_attendance) {
                $check_stmt->close();
                return [
                    'success' => false,
                    'error' => 'Attendance already recorded for today. Single scan mode only allows one login.',
                    'snames' => $student['snames'],
                    'course' => $student['course'],
                    'section' => $student['section']
                ];
            }
        }
        $check_stmt->close();
        
        // FIX #4: Only allow login if within appropriate time window
        // For single scan mode, we only record login, never logout
        if ($current_minutes >= $start_minutes && $current_minutes <= $login_window_end) {
            // Within login window - record as login
            if ($is_morning_session) {
                $time_column = 'login_am_time';
                $action = 'login';
            } else {
                $time_column = 'login_pm_time';
                $action = 'login';
            }
        } else {
            return [
                'success' => false,
                'error' => 'Login window has passed. In single scan mode, attendance is only recorded within the first 45 minutes of the event.',
                'snames' => $student['snames'],
                'course' => $student['course'],
                'section' => $student['section']
            ];
        }
    }
    // HALF DAY MODE - Only ONE session (morning OR afternoon) with login and logout = 2 scans total
    elseif ($scan_mode === SCAN_MODE_HALF_DAY) {
        // Check existing attendance to determine which session is active
        $check_sql = "SELECT login_am_time, logout_am_time, login_pm_time, logout_pm_time 
                      FROM itso_attendance 
                      WHERE id = ? AND attendance_date = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("ss", $student_id, $current_date);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        $has_am_login = false;
        $has_am_logout = false;
        $has_pm_login = false;
        $has_pm_logout = false;
        
        if ($check_result->num_rows > 0) {
            $existing = $check_result->fetch_assoc();
            $has_am_login = !empty($existing['login_am_time']);
            $has_am_logout = !empty($existing['logout_am_time']);
            $has_pm_login = !empty($existing['login_pm_time']);
            $has_pm_logout = !empty($existing['logout_pm_time']);
        }
        $check_stmt->close();
        
        // Determine if this is a morning or afternoon event based on time
        // For half day, we only allow scans during one session
        if ($is_morning_session) {
            // Morning session handling
            
            // Check if morning session is already complete
            if ($has_am_login && $has_am_logout) {
                return [
                    'success' => false,
                    'error' => 'Morning session attendance already completed',
                    'snames' => $student['snames'],
                    'course' => $student['course'],
                    'section' => $student['section']
                ];
            }
            
            if (!$has_am_login) {
                // No login yet - this should be a login
                if ($current_minutes >= $start_minutes && $current_minutes <= $login_window_end) {
                    $time_column = 'login_am_time';
                    $action = 'login_am';
                } else {
                    return [
                        'success' => false,
                        'error' => 'Login window has passed. Login is only allowed within first 45 minutes of event.',
                        'snames' => $student['snames'],
                        'course' => $student['course'],
                        'section' => $student['section']
                    ];
                }
            } else {
                // Has login but no logout - this should be logout
                if ($has_am_logout) {
                    return [
                        'success' => false,
                        'error' => 'Logout already recorded for morning session',
                        'snames' => $student['snames'],
                        'course' => $student['course'],
                        'section' => $student['section']
                    ];
                }
                
                if ($current_minutes >= $logout_window_start && $current_minutes <= $end_minutes) {
                    $time_column = 'logout_am_time';
                    $action = 'logout_am';
                } else {
                    return [
                        'success' => false,
                        'error' => 'Logout window not yet open. Logout only allowed in last 30 minutes of event.',
                        'snames' => $student['snames'],
                        'course' => $student['course'],
                        'section' => $student['section']
                    ];
                }
            }
        } else {
            // Afternoon session handling
            if ($has_pm_login && $has_pm_logout) {
                return [
                    'success' => false,
                    'error' => 'Afternoon session attendance already completed',
                    'snames' => $student['snames'],
                    'course' => $student['course'],
                    'section' => $student['section']
                ];
            }
            
            if (!$has_pm_login) {
                // No login yet - this should be a login
                if ($current_minutes >= $start_minutes && $current_minutes <= $login_window_end) {
                    $time_column = 'login_pm_time';
                    $action = 'login_pm';
                } else {
                    return [
                        'success' => false,
                        'error' => 'Login window has passed. Login is only allowed within first 45 minutes of event.',
                        'snames' => $student['snames'],
                        'course' => $student['course'],
                        'section' => $student['section']
                    ];
                }
            } else {
                // Has login but no logout - this should be logout
                if ($has_pm_logout) {
                    return [
                        'success' => false,
                        'error' => 'Logout already recorded for afternoon session',
                        'snames' => $student['snames'],
                        'course' => $student['course'],
                        'section' => $student['section']
                    ];
                }
                
                if ($current_minutes >= $logout_window_start && $current_minutes <= $end_minutes) {
                    $time_column = 'logout_pm_time';
                    $action = 'logout_pm';
                } else {
                    return [
                        'success' => false,
                        'error' => 'Logout window not yet open. Logout only allowed in last 30 minutes of event.',
                        'snames' => $student['snames'],
                        'course' => $student['course'],
                        'section' => $student['section']
                    ];
                }
            }
        }
    }
    // FULL DAY MODE - Both morning AND afternoon sessions with login+logout each = 4 scans total
    else {
        // Check existing attendance
        $check_sql = "SELECT login_am_time, logout_am_time, login_pm_time, logout_pm_time 
                      FROM itso_attendance 
                      WHERE id = ? AND attendance_date = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("ss", $student_id, $current_date);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        $has_am_login = false;
        $has_am_logout = false;
        $has_pm_login = false;
        $has_pm_logout = false;
        
        if ($check_result->num_rows > 0) {
            $existing = $check_result->fetch_assoc();
            $has_am_login = !empty($existing['login_am_time']);
            $has_am_logout = !empty($existing['logout_am_time']);
            $has_pm_login = !empty($existing['login_pm_time']);
            $has_pm_logout = !empty($existing['logout_pm_time']);
        }
        $check_stmt->close();
        
        // Morning session (before 12 PM)
        if ($is_morning_session) {
            // Check if morning session is already complete
            if ($has_am_login && $has_am_logout) {
                return [
                    'success' => false,
                    'error' => 'Morning session already completed',
                    'snames' => $student['snames'],
                    'course' => $student['course'],
                    'section' => $student['section']
                ];
            }
            
            if (!$has_am_login) {
                // No morning login yet
                if ($current_minutes >= $start_minutes && $current_minutes <= $login_window_end) {
                    $time_column = 'login_am_time';
                    $action = 'login_am';
                } else {
                    return [
                        'success' => false,
                        'error' => 'Morning login window has passed. Login only allowed within first 45 minutes.',
                        'snames' => $student['snames'],
                        'course' => $student['course'],
                        'section' => $student['section']
                    ];
                }
            } else {
                // Has morning login but no morning logout
                if ($has_am_logout) {
                    return [
                        'success' => false,
                        'error' => 'Morning logout already recorded',
                        'snames' => $student['snames'],
                        'course' => $student['course'],
                        'section' => $student['section']
                    ];
                }
                
                if ($current_minutes >= $logout_window_start && $current_minutes <= $end_minutes) {
                    $time_column = 'logout_am_time';
                    $action = 'logout_am';
                } else {
                    return [
                        'success' => false,
                        'error' => 'Morning logout window not yet open. Logout only allowed in last 30 minutes.',
                        'snames' => $student['snames'],
                        'course' => $student['course'],
                        'section' => $student['section']
                    ];
                }
            }
        } 
        // Afternoon session (12 PM or later)
        else {
            // Check if afternoon session is already complete
            if ($has_pm_login && $has_pm_logout) {
                return [
                    'success' => false,
                    'error' => 'Afternoon session already completed',
                    'snames' => $student['snames'],
                    'course' => $student['course'],
                    'section' => $student['section']
                ];
            }
            
            if (!$has_pm_login) {
                // No afternoon login yet
                if ($current_minutes >= $start_minutes && $current_minutes <= $login_window_end) {
                    $time_column = 'login_pm_time';
                    $action = 'login_pm';
                } else {
                    return [
                        'success' => false,
                        'error' => 'Afternoon login window has passed. Login only allowed within first 45 minutes.',
                        'snames' => $student['snames'],
                        'course' => $student['course'],
                        'section' => $student['section']
                    ];
                }
            } else {
                // Has afternoon login but no afternoon logout
                if ($has_pm_logout) {
                    return [
                        'success' => false,
                        'error' => 'Afternoon logout already recorded',
                        'snames' => $student['snames'],
                        'course' => $student['course'],
                        'section' => $student['section']
                    ];
                }
                
                if ($current_minutes >= $logout_window_start && $current_minutes <= $end_minutes) {
                    $time_column = 'logout_pm_time';
                    $action = 'logout_pm';
                } else {
                    return [
                        'success' => false,
                        'error' => 'Afternoon logout window not yet open. Logout only allowed in last 30 minutes.',
                        'snames' => $student['snames'],
                        'course' => $student['course'],
                        'section' => $student['section']
                    ];
                }
            }
        }
    }

    // FIX #5: Safety check - if in single mode and action contains logout, reject
    if ($scan_mode === SCAN_MODE_SINGLE && (strpos($action, 'logout') !== false || strpos($time_column, 'logout') !== false)) {
        return [
            'success' => false,
            'error' => 'System configuration error: Logout attempted in single scan mode. Please contact administrator.',
            'snames' => $student['snames'],
            'course' => $student['course'],
            'section' => $student['section']
        ];
    }

    // Final duplicate check before database operation
    $check_sql = "SELECT * FROM itso_attendance WHERE id = ? AND attendance_date = ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("ss", $student_id, $current_date);
    $check_stmt->execute();
    $attendance_result = $check_stmt->get_result();

    if ($attendance_result->num_rows > 0) {
        // Student already has a record for today, check if this specific time column is already filled
        $existing_record = $attendance_result->fetch_assoc();
        
        if (!empty($existing_record[$time_column])) {
            // This specific time slot is already recorded
            $check_stmt->close();
            return [
                'success' => false,
                'error' => ucfirst(str_replace('_', ' ', $action)) . ' already recorded for today at ' . $existing_record[$time_column],
                'snames' => $student['snames'],
                'course' => $student['course'],
                'section' => $student['section'],
                'existing_time' => $existing_record[$time_column]
            ];
        }
        
        // Time slot is empty, update the existing record
        $update_sql = "UPDATE itso_attendance
                       SET {$time_column} = ?, events = ?, updated_at = CURRENT_TIMESTAMP
                       WHERE id = ? AND attendance_date = ?";
        $update_stmt = $conn->prepare($update_sql);
        $update_stmt->bind_param("ssss", $current_time, $event_title, $student_id, $current_date);

        if (!$update_stmt->execute()) {
            $error = $update_stmt->error;
            $update_stmt->close();
            $check_stmt->close();
            return [
                'success' => false,
                'error' => 'Update failed: ' . $error
            ];
        }
        $update_stmt->close();
    } else {
        // No record exists for this student today, insert new one
        $insert_sql = "INSERT INTO itso_attendance (rfid, id, attendance_date, {$time_column}, events)
                       VALUES (?, ?, ?, ?, ?)";
        $insert_stmt = $conn->prepare($insert_sql);
        $insert_stmt->bind_param("sssss", $rfidNumber, $student_id, $current_date, $current_time, $event_title);

        if (!$insert_stmt->execute()) {
            $error = $insert_stmt->error;
            $insert_stmt->close();
            $check_stmt->close();
            return [
                'success' => false,
                'error' => 'Insert failed: ' . $error
            ];
        }
        $insert_stmt->close();
    }

    $check_stmt->close();

    return [
        'success' => true,
        'name' => $student['snames'],
        'snames' => $student['snames'],
        'course' => $student['course'],
        'section' => $student['section'],
        'scan_time' => date('Y-m-d H:i:s'),
        'action' => $action,
        'time_column' => $time_column
    ];
}

function recordGeneralCleaningAttendance(string $rfidNumber, string $eventTitle = 'GENERAL CLEANING CCS'): array {
    global $conn;

    date_default_timezone_set('Asia/Manila');

    $current_time = date('H:i:s');
    $current_date = date('Y-m-d');

    $find_student_sql = "SELECT id, snames, course, section, status FROM rfid_tb WHERE rfid = ?";
    $find_stmt = $conn->prepare($find_student_sql);
    $find_stmt->bind_param("s", $rfidNumber);
    $find_stmt->execute();
    $result = $find_stmt->get_result();

    if ($result->num_rows === 0) {
        $find_stmt->close();
        return ['success' => false, 'error' => 'Student not found'];
    }

    $student = $result->fetch_assoc();
    $student_id = $student['id'];
    $find_stmt->close();

    if (($student['status'] ?? 'active') !== 'active') {
        return [
            'success' => false,
            'error' => 'This RFID card is inactive.',
            'snames' => $student['snames'],
            'course' => $student['course'],
            'section' => $student['section']
        ];
    }

    $duplicate_stmt = $conn->prepare("SELECT MAX(created_at) AS last_scan FROM itso_attendance WHERE id = ? AND attendance_date = ?");
    $duplicate_stmt->bind_param("ss", $student_id, $current_date);
    $duplicate_stmt->execute();
    $duplicate_result = $duplicate_stmt->get_result();
    $last_scan = $duplicate_result->fetch_assoc();
    $duplicate_stmt->close();

    if ($last_scan && !empty($last_scan['last_scan'])) {
        $time_diff = time() - strtotime($last_scan['last_scan']);
        if ($time_diff < 5) {
            return [
                'success' => false,
                'error' => 'Please wait before scanning again. Duplicate scan detected.',
                'snames' => $student['snames'],
                'course' => $student['course'],
                'section' => $student['section']
            ];
        }
    }

    $check_stmt = $conn->prepare("SELECT login_am_time, logout_am_time, login_pm_time, logout_pm_time FROM itso_attendance WHERE id = ? AND attendance_date = ?");
    $check_stmt->bind_param("ss", $student_id, $current_date);
    $check_stmt->execute();
    $attendance_result = $check_stmt->get_result();

    if ($attendance_result->num_rows > 0) {
        $existing = $attendance_result->fetch_assoc();
        $has_attendance = !empty($existing['login_am_time']) ||
                          !empty($existing['logout_am_time']) ||
                          !empty($existing['login_pm_time']) ||
                          !empty($existing['logout_pm_time']);

        if ($has_attendance) {
            $check_stmt->close();
            return [
                'success' => false,
                'error' => 'Attendance already recorded for today. General cleaning allows one scan only.',
                'snames' => $student['snames'],
                'course' => $student['course'],
                'section' => $student['section']
            ];
        }

        $update_stmt = $conn->prepare("UPDATE itso_attendance SET login_am_time = ?, events = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND attendance_date = ?");
        $update_stmt->bind_param("ssss", $current_time, $eventTitle, $student_id, $current_date);
        if (!$update_stmt->execute()) {
            $error = $update_stmt->error;
            $update_stmt->close();
            $check_stmt->close();
            return ['success' => false, 'error' => 'Update failed: ' . $error];
        }
        $update_stmt->close();
    } else {
        $insert_stmt = $conn->prepare("INSERT INTO itso_attendance (rfid, id, attendance_date, login_am_time, events) VALUES (?, ?, ?, ?, ?)");
        $insert_stmt->bind_param("sssss", $rfidNumber, $student_id, $current_date, $current_time, $eventTitle);
        if (!$insert_stmt->execute()) {
            $error = $insert_stmt->error;
            $insert_stmt->close();
            $check_stmt->close();
            return ['success' => false, 'error' => 'Insert failed: ' . $error];
        }
        $insert_stmt->close();
    }

    $check_stmt->close();

    return [
        'success' => true,
        'name' => $student['snames'],
        'snames' => $student['snames'],
        'course' => $student['course'],
        'section' => $student['section'],
        'scan_time' => date('Y-m-d H:i:s'),
        'action' => 'general_cleaning',
        'time_column' => 'login_am_time'
    ];
}

// ... rest of the functions remain the same ...

function autoApplyFinesIfNeeded(): ?array {
    global $conn;

    $today = date('Y-m-d');
    $current_time = date('H:i:s');
    $fine_amount = (float)getFineAmount();

    if ($fine_amount <= 0) {
        return null;
    }

    $sql = "SELECT title, event_date, end_time
            FROM events
            WHERE status = 'active'
            AND event_date = ?
            AND end_time < ?
            ORDER BY end_time DESC
            LIMIT 1";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ss", $today, $current_time);
    $stmt->execute();
    $result = $stmt->get_result();
    $event = $result->fetch_assoc();
    $stmt->close();

    if (!$event) {
        return null;
    }

    $event_date = $event['event_date'];

    $check_sql = "SELECT COUNT(*) as count FROM fines WHERE event_date = ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("s", $event_date);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    $row = $check_result->fetch_assoc();
    $check_stmt->close();

    if (($row['count'] ?? 0) > 0) {
        return null;
    }

    return applyFinesForMissedAttendance($event_date, $fine_amount);
}

/**
 * Get total attendance count
 */
function getTotalAttendanceCount() {
    global $conn;
    
    $total = 0;
    
    // Check if connection exists
    if (!$conn) {
        error_log("Database connection error in getTotalAttendanceCount");
        return 0;
    }
    
    $sql = "SELECT COUNT(*) as total FROM itso_attendance";
    $result = $conn->query($sql);
    
    if ($result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $total = $row['total'];
    }
    
    return $total;
}

/**
 * Get recent attendance records with pagination
 */
function getRecentAttendance($limit, $offset = 0) {
    global $conn;
    
    $attendance = [];
    
    $sql = "SELECT a.*, s.snames, s.course, s.section 
            FROM itso_attendance a
            LEFT JOIN rfid_tb s ON a.id = s.id
            ORDER BY a.attendance_date DESC, a.id DESC 
            LIMIT ? OFFSET ?";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $limit, $offset);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $attendance[] = $row;
    }
    
    $stmt->close();
    return $attendance;
}

/**
 * Get all attendance records with sorting options (for PDF reports)
 * @param int $limit Number of records per page
 * @param int $offset Pagination offset
 * @param string $sort_by Column to sort by (login_am_time, login_pm_time, attendance_date, etc.)
 * @param string $sort_order ASC or DESC
 * @return array Attendance records with student details
 */
function getAttendanceRecords($limit = 100, $offset = 0, $sort_by = 'login_time', $sort_order = 'DESC') {
    global $conn;
    
    $attendance = [];
    
    // Build the query with sorting options
    $sql = "SELECT a.*, s.snames, s.course, s.section 
            FROM itso_attendance a
            LEFT JOIN rfid_tb s ON a.id = s.id";
    
    // Add sorting logic
    if ($sort_by === 'login_time') {
        // Sort by the most recent login time (AM or PM)
        $sql .= " ORDER BY GREATEST(
                    COALESCE(a.login_am_time, '0000-00-00 00:00:00'),
                    COALESCE(a.login_pm_time, '0000-00-00 00:00:00')
                ) " . ($sort_order === 'DESC' ? 'DESC' : 'ASC');
    } elseif ($sort_by === 'attendance_date') {
        $sql .= " ORDER BY a.attendance_date " . ($sort_order === 'DESC' ? 'DESC' : 'ASC');
    } elseif ($sort_by === 'student_name') {
        $sql .= " ORDER BY s.snames " . ($sort_order === 'DESC' ? 'DESC' : 'ASC');
    } else {
        // Default sorting by login times descending
        $sql .= " ORDER BY GREATEST(
                    COALESCE(a.login_am_time, '0000-00-00 00:00:00'),
                    COALESCE(a.login_pm_time, '0000-00-00 00:00:00')
                ) DESC";
    }
    
    $sql .= " LIMIT ? OFFSET ?";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $limit, $offset);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $attendance[] = $row;
    }
    
    $stmt->close();
    return $attendance;
}

/**
 * Get attendance records with pagination and sorting for PDF (includes date filtering)
 * @param string $date_from Start date filter
 * @param string $date_to End date filter
 * @param string $search Student name or ID search
 * @param int $page Page number (0-indexed)
 * @param int $per_page Records per page
 * @return array Associative array with 'records' and 'total' keys
 */
function getAttendanceForPDF($date_from = '', $date_to = '', $search = '', $page = 0, $per_page = 50) {
    global $conn;
    
    $records = [];
    $total_records = 0;
    
    // Build WHERE clause
    $where_clauses = [];
    $params = [];
    $types = "";
    
    if (!empty($date_from)) {
        $where_clauses[] = "a.attendance_date >= ?";
        $params[] = $date_from;
        $types .= "s";
    }
    
    if (!empty($date_to)) {
        $where_clauses[] = "a.attendance_date <= ?";
        $params[] = $date_to;
        $types .= "s";
    }
    
    if (!empty($search)) {
        $where_clauses[] = "(s.snames LIKE ? OR s.id LIKE ?)";
        $search_param = "%{$search}%";
        $params[] = $search_param;
        $params[] = $search_param;
        $types .= "ss";
    }
    
    $where_sql = "";
    if (!empty($where_clauses)) {
        $where_sql = "WHERE " . implode(" AND ", $where_clauses);
    }
    
    // Count total records
    $count_sql = "SELECT COUNT(*) as total 
                  FROM itso_attendance a
                  LEFT JOIN rfid_tb s ON a.id = s.id
                  {$where_sql}";
    
    $count_stmt = $conn->prepare($count_sql);
    if (!empty($params)) {
        $count_stmt->bind_param($types, ...$params);
    }
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    $total_records = $count_result->fetch_assoc()['total'];
    $count_stmt->close();
    
    // Get records with pagination and sorting by most recent login time
    $sql = "SELECT a.*, s.snames, s.course, s.section 
            FROM itso_attendance a
            LEFT JOIN rfid_tb s ON a.id = s.id
            {$where_sql}
            ORDER BY GREATEST(
                COALESCE(a.login_am_time, '0000-00-00 00:00:00'),
                COALESCE(a.login_pm_time, '0000-00-00 00:00:00')
            ) DESC
            LIMIT ? OFFSET ?";
    
    $stmt = $conn->prepare($sql);
    
    // Add pagination parameters
    $params[] = $per_page;
    $params[] = $page * $per_page;
    $types .= "ii";
    
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $records[] = $row;
    }
    
    $stmt->close();
    
    return [
        'records' => $records,
        'total' => $total_records
    ];
}

/**
 * Get all fines for one student (only finished events)
 */
function extractStudentYearFromSection(string $section): ?int {
    $section = trim($section);
    if ($section === '') {
        return null;
    }

    if (preg_match('/^(\d+)/', $section, $matches)) {
        return (int)$matches[1];
    }

    return null;
}

function isStudentEligibleForEventFines(array $event, string $studentSection): bool {
    $studentSection = trim($studentSection);
    $studentYear = extractStudentYearFromSection($studentSection);

    $yearLevels = !empty($event['year_levels']) ? json_decode((string)$event['year_levels'], true) : [];
    $sections = !empty($event['sections']) ? json_decode((string)$event['sections'], true) : [];

    if (!is_array($yearLevels)) {
        $yearLevels = [];
    }

    if (!is_array($sections)) {
        $sections = [];
    }

    $yearLevels = array_map('intval', $yearLevels);
    $sections = array_map('trim', $sections);

    $yearAllowed = empty($yearLevels) || ($studentYear !== null && in_array($studentYear, $yearLevels, true));
    $sectionAllowed = empty($sections) || in_array($studentSection, $sections, true);

    return $yearAllowed && $sectionAllowed;
}

function getStudentFines($student_id) {
    global $conn;

    $student_stmt = $conn->prepare("SELECT section FROM rfid_tb WHERE id = ?");
    if (!$student_stmt) {
        throw new Exception("Prepare failed in getStudentFines student lookup: " . $conn->error);
    }

    $student_stmt->bind_param("s", $student_id);
    $student_stmt->execute();
    $student_result = $student_stmt->get_result();
    $student = $student_result->fetch_assoc();
    $student_stmt->close();

    if (!$student) {
        return [];
    }

    $studentSection = (string)($student['section'] ?? '');
    
    $query = "SELECT 
                e.title,
                e.event_date,
                e.year_levels,
                e.sections,
                CASE 
                    WHEN a.id IS NOT NULL THEN 0  -- Student has attendance record (present)
                    ELSE COALESCE(f.fine, 0)  -- No attendance = absent, use fine from fines table if exists
                END as fine,
                CASE 
                    WHEN a.id IS NOT NULL THEN 'present'
                    ELSE 'absent'
                END as status
              FROM events e
              LEFT JOIN itso_attendance a ON e.event_date = a.attendance_date 
                                         AND e.title = a.events 
                                         AND a.id = ?
              LEFT JOIN fines f ON e.event_date = f.event_date 
                                AND e.title = f.event_name 
                                AND f.id = ?
              WHERE e.end_datetime < NOW()  -- Only finished events (end_datetime is in the past)
              ORDER BY e.event_date DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ss", $student_id, $student_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $fines = [];
    while ($row = $result->fetch_assoc()) {
        if (!isStudentEligibleForEventFines($row, $studentSection)) {
            continue;
        }

        $fines[] = [
            'event_name' => $row['title'],
            'event_date' => $row['event_date'],
            'status' => $row['status'],
            'fine' => $row['fine']
        ];
    }
    $stmt->close();
    
    return $fines;
}

/**
 * Get fines summary for one student
 */
function getStudentFinesSummary($student_id) {
    global $conn;

    $sql = "SELECT COUNT(*) AS event_count,
                   COALESCE(SUM(fine), 0) AS total_fines
            FROM fines
            WHERE id = ?";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        throw new Exception("Prepare failed in getStudentFinesSummary: " . $conn->error);
    }

    $stmt->bind_param("s", $student_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $summary = $result->fetch_assoc();
    $stmt->close();

    return [
        'event_count' => (int)($summary['event_count'] ?? 0),
        'total_fines' => (float)($summary['total_fines'] ?? 0)
    ];
}

/**
 * Get total number of distinct events
 */
function getTotalEvents() {
    global $conn;

    $sql = "SELECT COUNT(DISTINCT events) AS total_events
            FROM itso_attendance
            WHERE events IS NOT NULL
            AND events != ''";

    $result = $conn->query($sql);
    if (!$result) {
        throw new Exception("Query failed in getTotalEvents: " . $conn->error);
    }

    $row = $result->fetch_assoc();
    return (int)($row['total_events'] ?? 0);
}

function getTotalEventsForStudent(string $student_id): int {
    global $conn;

    $student_stmt = $conn->prepare("SELECT section FROM rfid_tb WHERE id = ?");
    if (!$student_stmt) {
        throw new Exception("Prepare failed in getTotalEventsForStudent student lookup: " . $conn->error);
    }

    $student_stmt->bind_param("s", $student_id);
    $student_stmt->execute();
    $student_result = $student_stmt->get_result();
    $student = $student_result->fetch_assoc();
    $student_stmt->close();

    if (!$student) {
        return 0;
    }

    $studentSection = (string)($student['section'] ?? '');

    $events_stmt = $conn->prepare("SELECT title, event_date, year_levels, sections FROM events WHERE end_datetime < NOW()");
    if (!$events_stmt) {
        throw new Exception("Prepare failed in getTotalEventsForStudent events lookup: " . $conn->error);
    }

    $events_stmt->execute();
    $events_result = $events_stmt->get_result();

    $totalEvents = 0;
    while ($event = $events_result->fetch_assoc()) {
        if (isStudentEligibleForEventFines($event, $studentSection)) {
            $totalEvents++;
        }
    }

    $events_stmt->close();

    return $totalEvents;
}

/**
 * Apply fines for missed attendance
 */
function applyFinesForMissedAttendance($event_date, $fine_amount) {
    global $conn;
    
    // This function should be implemented based on your business logic
    // Returns the number of fines applied or null if none
    
    return null;
}
?>
