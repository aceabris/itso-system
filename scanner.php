<?php
// Set timezone to Philippines (UTC+8)
date_default_timezone_set('Asia/Manila');

// Include logic files
require_once 'database.php';
require_once 'logic/config.php';
require_once 'logic/attendance.php';

// Function to get today's scans
function getTodayScans($limit = 5) {
    global $conn;
    
    $today = date('Y-m-d');
    
    $sql = "SELECT a.*, s.snames,
                   GREATEST(
                       COALESCE(a.login_am_time, '00:00:00'),
                       COALESCE(a.logout_am_time, '00:00:00'),
                       COALESCE(a.login_pm_time, '00:00:00'),
                       COALESCE(a.logout_pm_time, '00:00:00')
                   ) AS latest_scan_time
            FROM itso_attendance a
            LEFT JOIN rfid_tb s ON a.id = s.id
            WHERE a.attendance_date = ?
            ORDER BY latest_scan_time DESC
            LIMIT ?";
    
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        error_log('getTodayScans prepare failed: ' . $conn->error);
        return [];
    }

    $stmt->bind_param("si", $today, $limit);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $scans = [];
    while ($row = $result->fetch_assoc()) {
        $scans[] = $row;
    }
    
    $stmt->close();
    return $scans;
}

$recentScans = getTodayScans(5);

function getActiveEvent($conn) {
    date_default_timezone_set('Asia/Manila');

    $today = date('Y-m-d');
    $current_time = date('H:i:s');

    $sql = "SELECT *
            FROM events
            WHERE status = 'active'
            AND event_date = ?
            AND start_time <= ?
            AND end_time >= ?
            ORDER BY start_datetime ASC
            LIMIT 1";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("sss", $today, $current_time, $current_time);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result && $result->num_rows > 0) {
        $event = $result->fetch_assoc();
        
        // Parse year_levels and sections from JSON
        $event['year_levels'] = !empty($event['year_levels']) ? json_decode($event['year_levels'], true) : [];
        $event['sections'] = !empty($event['sections']) ? json_decode($event['sections'], true) : [];
        
        // Convert year_levels to integers for proper comparison
        if (!empty($event['year_levels'])) {
            $event['year_levels'] = array_map('intval', $event['year_levels']);
        }
        
        $stmt->close();
        return $event;
    }

    $stmt->close();
    return null;
}

// Function to extract year number from combined section field (e.g., "1A" -> 1)
function extractYearFromSection($section) {
    if (empty($section)) {
        return null;
    }
    
    $section = trim($section);
    
    // Extract the number at the beginning (1 from "1A", 2 from "2B", etc.)
    preg_match('/^(\d+)/', $section, $matches);
    
    if (count($matches) > 0) {
        return intval($matches[1]);
    }
    
    return null;
}

// Function to check if student is allowed to scan for this event
function isStudentAllowed($student, $event) {
    // If no event, allow all (but will show warning)
    if (!$event) {
        return true;
    }
    
    // Get the section field (contains combined value like "1A")
    $studentFullSection = isset($student['section']) ? trim($student['section']) : '';
    
    // Extract year number from section
    $studentYear = extractYearFromSection($studentFullSection);
    
    error_log("Student: Full Section='$studentFullSection', Year=" . ($studentYear ?? 'null'));
    
    // Check year allowance
    if (empty($event['year_levels']) || count($event['year_levels']) === 0) {
        $yearAllowed = true;
        error_log("Year check: No year restrictions, allowing all");
    } else {
        if ($studentYear === null) {
            $yearAllowed = false;
            error_log("Year check failed: Cannot extract year from '$studentFullSection'");
        } else {
            $yearAllowed = in_array($studentYear, $event['year_levels']);
            error_log("Year check - Student year: $studentYear, Allowed years: " . implode(',', $event['year_levels']) . " = " . ($yearAllowed ? 'YES' : 'NO'));
        }
    }
    
    // Check section allowance - COMPARE FULL SECTION STRINGS
    if (empty($event['sections']) || count($event['sections']) === 0) {
        $sectionAllowed = true;
        error_log("Section check: No section restrictions, allowing all");
    } else {
        // Compare the FULL section string (e.g., "1A") against allowed sections
        $sectionAllowed = in_array($studentFullSection, $event['sections']);
        error_log("Section check - Student section: '$studentFullSection', Allowed sections: " . implode(',', $event['sections']) . " = " . ($sectionAllowed ? 'YES' : 'NO'));
    }
    
    $isAllowed = $yearAllowed && $sectionAllowed;
    error_log("Final authorization: " . ($isAllowed ? 'ALLOWED' : 'NOT ALLOWED'));
    
    return $isAllowed;
}

// Function to check if logout is allowed (last hour of event)
function canLogout($event) {
    if (!$event) return false;
    
    $current_time = date('H:i:s');
    $end_time = $event['end_time'];
    
    // Calculate logout window start (1 hour before end)
    $logout_start = date('H:i:s', strtotime($end_time . ' -1 hour'));
    
    return ($current_time >= $logout_start && $current_time <= $end_time);
}

// Function to check if login is allowed (first hour of event)
function canLogin($event) {
    if (!$event) return false;
    
    $current_time = date('H:i:s');
    $start_time = $event['start_time'];
    
    // Calculate login window end (1 hour after start)
    $login_end = date('H:i:s', strtotime($start_time . ' +1 hour'));
    
    return ($current_time >= $start_time && $current_time <= $login_end);
}

// Helper function to get student by RFID
function getStudentByRFID($rfid) {
    global $conn;
    
    $stmt = $conn->prepare("SELECT id, snames, course, section, rfid, status FROM rfid_tb WHERE rfid = ?");
    $stmt->bind_param("s", $rfid);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result && $result->num_rows > 0) {
        $student = $result->fetch_assoc();
        $stmt->close();
        return $student;
    }
    
    $stmt->close();
    return null;
}

// Helper function to get student photo from Cloudinary
// Helper function to get student photo from Cloudinary by joining rfid_tb and user_photos
// Helper function to get student photo from Cloudinary
function getStudentPhoto($studentId) {
    global $conn;
    
    // First, get the student's identifier (like student_number or email) from rfid_tb
    $stmt = $conn->prepare("SELECT id, snames FROM rfid_tb WHERE id = ?");
    $stmt->bind_param("s", $studentId);
    $stmt->execute();
    $studentResult = $stmt->get_result();
    
    if ($studentResult && $studentResult->num_rows > 0) {
        $student = $studentResult->fetch_assoc();
        $stmt->close();
        
        // Now use the student_number or email to find the correct photo
        // Option 1: If user_photos has a student_number field
        $photoStmt = $conn->prepare("SELECT photo_url FROM user_photos WHERE id = ? ORDER BY uploaded_at DESC LIMIT 1");
        $photoStmt->bind_param("s", $student['id']);
        
        // Option 2: If user_photos has an email field
        // $photoStmt = $conn->prepare("SELECT photo_url FROM user_photos WHERE email = ? ORDER BY uploaded_at DESC LIMIT 1");
        // $photoStmt->bind_param("s", $student['email']);
        
        $photoStmt->execute();
        $photoResult = $photoStmt->get_result();
        
        if ($photoResult && $photoResult->num_rows > 0) {
            $photo = $photoResult->fetch_assoc();
            $photoStmt->close();
            return $photo['photo_url'];
        }
        $photoStmt->close();
    } else {
        $stmt->close();
    }
    
    return null;
}
// Helper function for ordinal suffixes
function getOrdinalSuffix($number) {
    $number = intval($number);
    if ($number == 1) return 'st';
    if ($number == 2) return 'nd';
    if ($number == 3) return 'rd';
    return 'th';
}

$activeEvent = getActiveEvent($conn);
$generalCleaningActive = function_exists('isGeneralCleaningActive') && isGeneralCleaningActive();

if ($generalCleaningActive) {
    $activeEvent = [
        'title' => 'GENERAL CLEANING CCS',
        'event_date' => date('Y-m-d'),
        'start_time' => '00:00:00',
        'end_time' => '23:59:59',
        'year_levels' => [],
        'sections' => []
    ];
}

// Automatically apply fines if event has ended
if (function_exists('autoApplyFinesIfNeeded')) {
    autoApplyFinesIfNeeded();
}

$scan_message = '';
$message_type = '';
$student_photo = '';
$student_name = '';
$student_course = '';
$student_section = '';

// Use active event from calendar
$display_text = $activeEvent['title'] ?? '';
$event_date   = $activeEvent['event_date'] ?? '';
$start_time   = $activeEvent['start_time'] ?? '';
$end_time     = $activeEvent['end_time'] ?? '';

// Determine current scan mode
$scan_mode = 'none';
if ($generalCleaningActive) {
    $scan_mode = 'login';
} elseif ($activeEvent) {
    if (canLogin($activeEvent)) {
        $scan_mode = 'login';
    } elseif (canLogout($activeEvent)) {
        $scan_mode = 'logout';
    } else {
        $scan_mode = 'between';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rfid = trim((string)($_POST['rfid'] ?? ''));
    
    // Block empty or invalid RFID
    if ($rfid === '' || strlen($rfid) < 6) {
        $scan_message = "Scan Failed\nRFID: " . htmlspecialchars($rfid) .
                        "\nError: Invalid or empty RFID";
        $message_type = 'error';
    } else {
        // First, get student info WITHOUT recording attendance
        $studentInfo = getStudentByRFID($rfid);
        
        if (!$studentInfo) {
            $scan_message =
                "Scan Failed\n" .
                "RFID not registered";
            $message_type = 'error';
        } else {
            // Get student photo URL
            $student_photo = getStudentPhoto($studentInfo['id']);
            $student_name = $studentInfo['snames'] ?? '';
            $student_course = $studentInfo['course'] ?? '';
            $student_section = $studentInfo['section'] ?? '';
            $student_status = strtolower((string)($studentInfo['status'] ?? 'active'));
            
            if ($student_status !== 'active') {
                $scan_message =
                    "Scan Failed\n" .
                    "Name: " . htmlspecialchars($student_name) . "\n" .
                    "Section: " . htmlspecialchars($student_section) . "\n" .
                    "Error: This RFID card is disabled.";
                $message_type = 'error';
            }
            // Check if there's an active event
            elseif (!$activeEvent) {
                $scan_message =
                   "No Active Event\n" .
                    "Name: " . htmlspecialchars($student_name) . "\n" .
                    "Section: " . htmlspecialchars($student_section) . "\n" .
                    "Note: There is no active event right now.\n";
                $message_type = 'warning';
            } 
            // Check if scan is within event time
            elseif ($scan_mode === 'between' && !$generalCleaningActive) {
                $scan_message =
                    "Login/Logout not available\n" .
                    "Name: " . htmlspecialchars($student_name) . "\n" .
                    "Section: " . htmlspecialchars($student_section) . "\n" .
                    "Event: " . htmlspecialchars($activeEvent['title']) . "\n" .
                    "Time: " . date('h:i A', strtotime($start_time)) . " - " . date('h:i A', strtotime($end_time)) . "\n\n";
                $message_type = 'warning';
            }
            // Check if student is authorized for this event
            elseif (!isStudentAllowed($studentInfo, $activeEvent)) {
                // Extract student year for display
                $studentYear = extractYearFromSection($student_section);
                $yearDisplay = $studentYear ? $studentYear . getOrdinalSuffix($studentYear) . ' Year' : 'Unknown Year';
                
                // Build unauthorized message with event details
                $scan_message =
                    "Scan Failed - Not Authorized for this Event\n" .
                    "Name: " . htmlspecialchars($student_name) . "\n" .
                    "Section: " . htmlspecialchars($student_section) . " ($yearDisplay)\n" .
                    "This event is only for:\n";
                
                // Show which years are allowed
                if (!empty($activeEvent['year_levels']) && count($activeEvent['year_levels']) > 0) {
                    $years = array_map(function($y) {
                        return $y . getOrdinalSuffix($y) . " Year";
                                   }, $activeEvent['year_levels']);
                    $scan_message .= "🎓 Years: " . implode(', ', $years) . "\n";
                } else {
                    $scan_message .= "🎓 Years: All Years\n";
                }
                
                // Show which sections are allowed (FULL section strings)
                if (!empty($activeEvent['sections']) && count($activeEvent['sections']) > 0) {
                    $sections = array_map(function($s) {
                        return "Section " . $s;
                    }, $activeEvent['sections']);
                    $scan_message .= "👥 Sections: " . implode(', ', $sections);
                } else {
                    $scan_message .= "👥 Sections: All Sections";
                }
                
                
                $message_type = 'error';
                
                // Log unauthorized attempt
                error_log("UNAUTHORIZED SCAN ATTEMPT (NOT RECORDED): Student {$student_name} (Section {$student_section}) for event {$activeEvent['title']}");
            } else {
                // Student is authorized and within scan window, record attendance
                $scan_result = $generalCleaningActive
                    ? recordGeneralCleaningAttendance($rfid, 'GENERAL CLEANING CCS')
                    : recordAttendance($rfid, $scan_mode);
                
                if (isset($scan_result['success']) && $scan_result['success'] === true) {
                    $studentName = (string)($scan_result['snames']
                                    ?? $scan_result['sname']
                                    ?? $scan_result['fullname']
                                    ?? $student_name);
                    
                    $course   = (string)($scan_result['course'] ?? $student_course);
                    $section  = (string)($scan_result['section'] ?? $student_section);
                    $action   = (string)($scan_result['action'] ?? '');
                    $scanTime = (string)($scan_result['scan_time'] ?? '');
                    
                    // Extract year for display
                    $studentYear = extractYearFromSection($section);
                    $yearDisplay = $studentYear ? $studentYear . getOrdinalSuffix($studentYear) . ' Year' : '';
                    
                    $scan_message =
                        "✅ scan recorded successfully!\n" .
                        "Name: " . htmlspecialchars($student_name) . "\n" .
                        "Course: " . htmlspecialchars($course) . "\n" .
                        "Section: " . htmlspecialchars($section) . " ($yearDisplay)\n" .
                        "Action: " . htmlspecialchars(str_replace('_', ' ', $action)) . "\n" .
                        "Time: " . htmlspecialchars(
                            $scanTime ? date('h:i A', strtotime($scanTime)) : date('h:i A')
                        );
                    
                    $message_type = 'success';
                } else {
                    $scan_message =
                        "Scan Failed\n" .
                        "Name: " . htmlspecialchars($student_name) . "\n" .
                        "Error: " . htmlspecialchars((string)($scan_result['error'] ?? 'Unknown error'));
                    $message_type = 'error';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="itsologo.png">
    <title>RFID Scanner v2</title>
    <link rel="stylesheet" href="css/scanner.css?v=<?php echo urlencode((string)@filemtime(__DIR__ . '/css/scanner.css')); ?>">
</head>
<body>
    <!-- Recent Scans Panel -->
<div class="recent-scans-panel">
    <?php if (count($recentScans) > 0): ?>
        <div class="recent-scan-message" style="text-align: center; font-size: 10px; color: #ffd700; margin-bottom: 8px; padding-bottom: 5px; border-bottom: 1px solid rgba(255,215,0,0.3);">
            <i class="fas fa-clock"></i> Today's scans
        </div>
    <?php endif; ?>
    <ul class="recent-scans-list">
        <?php if (count($recentScans) > 0): ?>
            <?php $position = 1; ?>
            <?php foreach ($recentScans as $scan): ?>
                <li class="scan-item-<?php echo $position; ?>">
                    <?php 
                    $name = htmlspecialchars($scan['snames'] ?? 'Unknown');
                    $displayName = strlen($name) > 20 ? substr($name, 0, 18) . '...' : $name;
                    ?>
                    <span title="<?php echo $name; ?>"><?php echo $displayName; ?></span>
                </li>
                <?php $position++; ?>
            <?php endforeach; ?>
        <?php else: ?>
            <li class="empty-scans"> </li>
        <?php endif; ?>
    </ul>
</div>

    <h3>ITSO ATTENDANCE & FINES MONITORING SYSTEM</h3>
    <img src="itsologo.png" width="150px" height="150px" alt="ITSO Logo">
    <div id="time"></div>

    <div class="current-event-box">
        <?php if ($activeEvent): ?>
            <h3>📅 Current Event</h3>
            <p><strong><?php echo htmlspecialchars($activeEvent['title']); ?></strong></p>
            <p>
                <?php echo date('F j, Y', strtotime($activeEvent['event_date'])); ?> |
                <?php echo date('h:i A', strtotime($activeEvent['start_time'])); ?> -
                <?php echo date('h:i A', strtotime($activeEvent['end_time'])); ?>
            </p>
            
            <!-- Display current scan mode 
            <div class="scan-mode-badge <?php echo $scan_mode; ?>">
                <?php 
                if ($scan_mode === 'login') echo 'LOGIN';
                elseif ($scan_mode === 'logout') echo 'LOGOUT';
                elseif ($scan_mode === 'between') echo 'EVENT ON GOING';
                else echo 'NO ACTIVE WINDOW';
                ?>
            </div> -->

            <!-- Display allowed audience -->
            <div class="event-audience">
                <strong>👥 Scan Access:</strong><br>
                <?php 
                // Show allowed years
                if (!empty($activeEvent['year_levels']) && count($activeEvent['year_levels']) > 0): 
                    $years = array_map(function($y) {
                        return $y . getOrdinalSuffix($y) . ' Year';
                    }, $activeEvent['year_levels']);
                    echo '<span>🎓 ' . implode('</span><span>🎓 ', $years) . '</span>';
                else:
                    echo '<span>🎓 All Years</span>';
                endif;
                
                // Show allowed sections (FULL section strings)
                if (!empty($activeEvent['sections']) && count($activeEvent['sections']) > 0): 
                    $sections = array_map(function($s) {
                        return 'Section ' . $s;
                    }, $activeEvent['sections']);
                    echo '<span>👥 ' . implode('</span><span>👥 ', $sections) . '</span>';
                else:
                    echo '<span>👥 All Sections</span>';
                endif;
                ?>
            </div>
        <?php else: ?>
            <h3>No active event right now</h3>
            <p>Please wait for the next scheduled event</p>
        <?php endif; ?>
    </div>

    <form method="post" id="rfid-form">
        <input type="text"
               name="rfid"
               id="rfid"
               autofocus
               autocomplete="off"
               spellcheck="false"
               placeholder="Scan RFID here...">
    </form>
    
    <div class="auto-submit-indicator" id="auto-submit-indicator"></div>

    <?php if ($scan_message): ?>
    <div id="scan-result"
         class="scan-result <?php echo htmlspecialchars($message_type); ?>"
         style="display:flex;">
        <div class="result-content">
            <div class="result-info">
                <!-- Main Message -->
                <div class="result-message">
                    <?php 
                    // Extract and display the main message
                    $lines = explode("\n", $scan_message);
                    echo nl2br(htmlspecialchars($lines[0] ?? ''));
                    ?>
                </div>
                
                <!-- Details -->
                <div class="result-details">
                    <?php 
                    // Display additional details if any
                    if (count($lines) > 1) {
                        $details = array_slice($lines, 1);
                        foreach ($details as $line) {
                            $line = trim($line);
                            if (empty($line)) continue;
                            
                            if (strpos($line, ':') !== false) {
                                $parts = explode(':', $line, 2);
                                echo '<div class="detail-row">';
                                echo '<div class="detail-label">' . htmlspecialchars(trim($parts[0])) . ':</div>';
                                echo '<div class="detail-value">' . htmlspecialchars(trim($parts[1])) . '</div>';
                                echo '</div>';
                            } else {
                                echo '<div style="text-align: center; margin: 10px 0;">' . htmlspecialchars($line) . '</div>';
                            }
                        }
                    }
                    ?>
                </div>
            </div>

            <!-- Student Photo -->
            <div class="student-photo-container">
                <?php if (!empty($student_photo)): ?>
                    <img src="<?php echo htmlspecialchars($student_photo); ?>" alt="Student Photo" class="student-photo">
                <?php else: ?>
                    <div class="student-photo-placeholder">
                        No Photo Available
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script>
    // Real-time clock update
    function updateClock() {
        const now = new Date();
        const options = { 
            weekday: 'long', 
            year: 'numeric', 
            month: 'long', 
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit'
        };
        document.getElementById('time').textContent = now.toLocaleDateString('en-US', options);
    }
    
    const rfidInput = document.getElementById('rfid');
    const form = document.getElementById('rfid-form');
    const indicator = document.getElementById('auto-submit-indicator');
    let scanTimeout;

    function isEmbeddedScanner() {
        return window.parent && window.parent !== window;
    }

    function isScannerModalOpen() {
        if (!isEmbeddedScanner()) {
            return false;
        }

        const parentModal = window.parent.document.getElementById('scannerModal');
        return !!(parentModal && parentModal.classList.contains('active'));
    }

    function focusScannerInput() {
        if (!rfidInput) {
            return;
        }

        window.requestAnimationFrame(() => {
            rfidInput.focus();
            rfidInput.select();
        });
    }

    if (isEmbeddedScanner()) {
        document.body.classList.add('embedded-scanner');
    }

    // Auto-refresh page every 30 seconds to check for event changes
    let refreshInterval = setInterval(function() {
        const resultDiv = document.getElementById('scan-result');
        const hasVisibleResult = resultDiv && resultDiv.style.display !== 'none';

        if (!isScannerModalOpen() && !hasVisibleResult) {
            window.location.replace(window.location.pathname);
        }
    }, 30000);
    
    rfidInput.addEventListener('input', function() {
        // Clear previous timeout
        clearTimeout(scanTimeout);
        
        const value = this.value.trim();
        
        if (value.length > 0) {
            indicator.innerHTML = `
                <div class="neon-loader">
                    <div class="neon-loader-ring"></div>
                    <span class="loader-text">Processing scan in 0.5s...</span>
                </div>
            `;
            
            // Set new timeout
            scanTimeout = setTimeout(function() {
                if (value.length >= 6) { // Minimum RFID length
                    indicator.innerHTML = `<div class="neon-text">
                    <span class="loader-accept">RFID accepted...</span>
                    </div>`;

                    form.submit();
                } else {
                    indicator.innerHTML = `<div class="neon-text">
                    <span class="loader-error">RFID too short (minimum 6 characters)</span>
                    </div>`;
                    setTimeout(() => {
                        indicator.textContent = '';
                    }, 2000);
                }
            }, 500); // 0.5 second delay
        } else {
            indicator.textContent = '';
        }
    });
    
    // Prevent manual submission
    form.addEventListener('submit', function(e) {
        e.preventDefault(); // Prevent default form submission
        
        const value = rfidInput.value.trim();
        if (value.length >= 6) {
            this.submit(); // Submit if valid
        } else {
            alert('Please scan a valid RFID');
            focusScannerInput();
        }
    });

    // Function to hide result and clear input
    function hideResult() {
        const resultDiv = document.getElementById('scan-result');
        if (resultDiv) {
            resultDiv.classList.add('fade-out');
            setTimeout(() => {
                resultDiv.style.display = 'none';
                document.body.classList.remove('blur-content');
                rfidInput.value = '';
                focusScannerInput();
                
                // After hiding result, check if scan was successful and close modal
                const resultType = resultDiv.classList.contains('success');
                if (resultType) {
                    if (isEmbeddedScanner() && window.parent && typeof window.parent.closeScannerModal === 'function') {
                        window.parent.closeScannerModal();
                    } else {
                        setTimeout(() => {
                            window.location.replace(window.location.pathname);
                        }, 250);
                    }
                }

                resultDiv.classList.remove('fade-out');
            }, 200); // Match fade-out animation duration
        }
    }

    // Auto-hide result after 1 second
    <?php if ($scan_message): ?>
    // Add blur effect to background
    document.body.classList.add('blur-content');
    
    // Focus on the result container (remove focus from input)
    if (rfidInput) rfidInput.blur();
    
    // Hide result after delay
    setTimeout(function() {
        hideResult();
    }, 1500); // 1.5 second delay
    
    <?php endif; ?>
    
    // Initialize clock
    updateClock();
    setInterval(updateClock, 1000);
    
    // Focus input on page load (if no result showing)
    window.addEventListener('load', function() {
        <?php if (!$scan_message): ?>
        focusScannerInput();
        <?php endif; ?>
    });
    
    // Clean up interval when page is unloaded (for modal)
    window.addEventListener('beforeunload', function() {
        if (refreshInterval) {
            clearInterval(refreshInterval);
        }
    });
    
    // Optional: Listen for messages from parent window
    window.addEventListener('message', function(event) {
        // Check if the message is to reset the scanner
        if (event.data === 'resetScanner') {
            if (rfidInput) {
                rfidInput.value = '';
                focusScannerInput();
            }
            // Hide any visible result
            const resultDiv = document.getElementById('scan-result');
            if (resultDiv && resultDiv.style.display !== 'none') {
                hideResult();
            }
        }
    });
</script>

</body>
</html>
