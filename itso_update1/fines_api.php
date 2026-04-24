<?php
date_default_timezone_set('Asia/Manila');
require_once 'database.php';


header('Content-Type: application/json');

// Start session to check user role
session_start();
$user_role = $_SESSION['user_role'] ?? $_SESSION['user_type'] ?? '';

// Check if user is authorized (admin or officer only)
if (!in_array($user_role, ['admin', 'officer'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit;
}

$action = $_POST['action'] ?? '';

function getExpectedScanColumns(string $attendance_mode, string $session_type): array {
    if ($attendance_mode === 'full') {
        return ['login_am_time', 'logout_am_time', 'login_pm_time', 'logout_pm_time'];
    }

    if ($attendance_mode === 'session') {
        return $session_type === 'pm'
            ? ['login_pm_time', 'logout_pm_time']
            : ['login_am_time', 'logout_am_time'];
    }

    return $session_type === 'pm'
        ? ['login_pm_time']
        : ['login_am_time'];
}

function countCompletedScans(array $attendance_row, array $expected_columns): int {
    $completed = 0;

    foreach ($expected_columns as $column) {
        if (!empty($attendance_row[$column])) {
            $completed++;
        }
    }

    return $completed;
}

if ($action === 'apply_fines') {
    $event_id = (int)($_POST['event_id'] ?? 0);
    $fine_per_scan = 25.00;
    
    if ($event_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid event ID.']);
        exit;
    }
    
    // Begin transaction
    $conn->begin_transaction();
    
    try {
        // Get event details
        $stmt = $conn->prepare("SELECT id, title, event_date, attendance_mode, session_type, year_levels, sections FROM events WHERE id = ?");
        $stmt->bind_param("i", $event_id);
        $stmt->execute();
        $event_result = $stmt->get_result();
        $event = $event_result->fetch_assoc();
        $stmt->close();
        
        if (!$event) {
            throw new Exception('Event not found.');
        }

        $attendance_mode = (string)($event['attendance_mode'] ?? 'single');
        $session_type = (string)($event['session_type'] ?? 'am');
        $expected_columns = getExpectedScanColumns($attendance_mode, $session_type);
        $max_fine = count($expected_columns) * $fine_per_scan;
        
        // Parse year levels and sections from JSON
        $year_levels = !empty($event['year_levels']) ? json_decode($event['year_levels'], true) : [];
        $sections = !empty($event['sections']) ? json_decode($event['sections'], true) : [];
        
        // Build SQL for students who should attend
        $student_sql = "SELECT id, snames, section FROM rfid_tb WHERE 1=1";
        $params = [];
        $types = "";
        
        // Add year level filter based on sections (since section contains year, e.g., "1A")
        if (!empty($year_levels)) {
            $year_conditions = [];
            foreach ($year_levels as $year) {
                $year_conditions[] = "section LIKE ?";
                $params[] = $year . "%";
                $types .= "s";
            }
            $student_sql .= " AND (" . implode(" OR ", $year_conditions) . ")";
        }
        
        // Add section filter
        if (!empty($sections)) {
            $section_conditions = [];
            foreach ($sections as $section) {
                $section_conditions[] = "section = ?";
                $params[] = $section;
                $types .= "s";
            }
            $student_sql .= " AND (" . implode(" OR ", $section_conditions) . ")";
        }
        
        // Get all eligible students
        $stmt = $conn->prepare($student_sql);
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $students_result = $stmt->get_result();
        
        $eligible_students = [];
        while ($row = $students_result->fetch_assoc()) {
            $eligible_students[$row['id']] = $row;
        }
        $stmt->close();
        
        // Get students who attended this event
        $attended_sql = "SELECT id, login_am_time, logout_am_time, login_pm_time, logout_pm_time
                         FROM itso_attendance 
                         WHERE attendance_date = ? 
                         AND events = ?";
        
        $stmt = $conn->prepare($attended_sql);
        $stmt->bind_param("ss", $event['event_date'], $event['title']);
        $stmt->execute();
        $attended_result = $stmt->get_result();
        
        $attendance_by_student = [];
        while ($row = $attended_result->fetch_assoc()) {
            $attendance_by_student[$row['id']] = $row;
        }
        $stmt->close();
        
        // Compute fines based on the number of completed scans for the event mode
        $students_to_fine = [];
        foreach ($eligible_students as $id => $student) {
            $attendance_row = $attendance_by_student[$id] ?? [];
            $completed_scans = countCompletedScans($attendance_row, $expected_columns);
            $fine_amount = max(0, $max_fine - ($completed_scans * $fine_per_scan));

            if ($fine_amount > 0) {
                $student['fine_amount'] = $fine_amount;
                $student['completed_scans'] = $completed_scans;
                $students_to_fine[] = $student;
            }
        }
        
        // Check for existing fines for this event
        $existing_fines_sql = "SELECT id FROM fines WHERE event_name = ? AND event_date = ?";
        $stmt = $conn->prepare($existing_fines_sql);
        $stmt->bind_param("ss", $event['title'], $event['event_date']);
        $stmt->execute();
        $existing_result = $stmt->get_result();
        
        if ($existing_result->num_rows > 0) {
            // Delete existing fines for this event
            $delete_sql = "DELETE FROM fines WHERE event_name = ? AND event_date = ?";
            $stmt = $conn->prepare($delete_sql);
            $stmt->bind_param("ss", $event['title'], $event['event_date']);
            $stmt->execute();
            $stmt->close();
        }
        $stmt->close();
        
        // Insert fines for each student
        $insert_sql = "INSERT INTO fines (id, snames, section, fine, event_name, event_date) 
                       VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($insert_sql);
        
        $fined_count = 0;
        $total_amount = 0.0;
        foreach ($students_to_fine as $student) {
            $fine_amount = (float)$student['fine_amount'];

            $stmt->bind_param("sssdss", 
                $student['id'], 
                $student['snames'], 
                $student['section'], 
                $fine_amount, 
                $event['title'], 
                $event['event_date']
            );
            
            if ($stmt->execute()) {
                $fined_count++;
                $total_amount += $fine_amount;
            }
        }
        $stmt->close();
        
        // Commit transaction
        $conn->commit();
        
        echo json_encode([
            'success' => true, 
            'message' => "Fines applied successfully to $fined_count students.",
            'total_fined' => $fined_count,
            'total_amount' => $total_amount
        ]);
        
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }
    
    exit;
}

// Get fines for a specific student
if ($action === 'get_student_fines') {
    $student_id = $_POST['student_id'] ?? $_GET['student_id'] ?? '';
    
    if (empty($student_id)) {
        echo json_encode(['success' => false, 'message' => 'Student ID required.']);
        exit;
    }
    
    $sql = "SELECT * FROM fines WHERE id = ? ORDER BY event_date DESC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $student_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $fines = [];
    $total = 0;
    
    while ($row = $result->fetch_assoc()) {
        $fines[] = $row;
        $total += $row['fine'];
    }
    $stmt->close();
    
    echo json_encode([
        'success' => true,
        'fines' => $fines,
        'total' => $total
    ]);
    exit;
}

// Get all fines (for admin/officer view)
if ($action === 'get_all_fines') {
    $sql = "SELECT * FROM fines ORDER BY event_date DESC, id ASC";
    $result = $conn->query($sql);
    
    $fines = [];
    $total_amount = 0;
    $total_fines = 0;
    
    while ($row = $result->fetch_assoc()) {
        $fines[] = $row;
        $total_amount += $row['fine'];
        $total_fines++;
    }
    
    echo json_encode([
        'success' => true,
        'fines' => $fines,
        'total_fines' => $total_fines,
        'total_amount' => $total_amount
    ]);
    exit;
}

// Mark fine as paid
if ($action === 'mark_paid') {
    $fine_id = (int)($_POST['fine_id'] ?? 0);
    
    if ($fine_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid fine ID.']);
        exit;
    }
    
    // Since your fines table doesn't have a status column yet,
    // you might want to add one. For now, we'll just delete it
    // or you can add a status column to the table
    
    $sql = "DELETE FROM fines WHERE fine_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $fine_id);
    
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Fine marked as paid.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update fine.']);
    }
    $stmt->close();
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action.']);
?>
