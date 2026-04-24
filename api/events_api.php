<?php
date_default_timezone_set('Asia/Manila');
require_once __DIR__ . '/../database.php';

header('Content-Type: application/json');

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// Get single event for editing
if ($action === 'get') {
    $id = (int)($_GET['id'] ?? 0);
    
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid event ID.']);
        exit;
    }
    
    $sql = "SELECT id, title, event_date, start_time, end_time, 
                   attendance_mode, session_type, year_levels, sections
            FROM events 
            WHERE id = ? AND status = 'active'";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        // Parse year_levels
        $yearLevels = [];
        if (!empty($row['year_levels'])) {
            $decoded = json_decode($row['year_levels'], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $yearLevels = $decoded;
            }
        }
        
        // Parse sections
        $sections = [];
        if (!empty($row['sections'])) {
            $decoded = json_decode($row['sections'], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $sections = $decoded;
            }
        }
        
        $event = [
            'id' => (int)$row['id'],
            'title' => $row['title'],
            'event_date' => $row['event_date'],
            'start_time' => $row['start_time'] ? date('H:i', strtotime($row['start_time'])) : null,
            'end_time' => $row['end_time'] ? date('H:i', strtotime($row['end_time'])) : null,
            'attendance_mode' => $row['attendance_mode'] ?? 'single',
            'session_type' => $row['session_type'] ?? 'am',
            'year_levels' => $yearLevels,
            'sections' => $sections
        ];
        
        echo json_encode(['success' => true, 'event' => $event]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Event not found.']);
    }
    
    $stmt->close();
    exit;
}

if ($action === 'list') {
    $sql = "SELECT id, title, event_date, start_time, end_time, 
                   attendance_mode, session_type, year_levels, sections
            FROM events
            WHERE status = 'active'
            ORDER BY event_date DESC, start_time ASC";

    $result = $conn->query($sql);
    
    if (!$result) {
        echo json_encode(['success' => false, 'message' => 'Query failed: ' . $conn->error]);
        exit;
    }
    
    $events = [];

    while ($row = $result->fetch_assoc()) {
        $dateKey = $row['event_date'];

        if (!isset($events[$dateKey])) {
            $events[$dateKey] = [];
        }

        // Parse year_levels
        $yearLevels = [];
        if (!empty($row['year_levels'])) {
            $decoded = json_decode($row['year_levels'], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $yearLevels = $decoded;
            }
        }

        // Parse sections
        $sections = [];
        if (!empty($row['sections'])) {
            $decoded = json_decode($row['sections'], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $sections = $decoded;
            }
        }

        // Format times
        $start_time = $row['start_time'] ? date('H:i', strtotime($row['start_time'])) : null;
        $end_time = $row['end_time'] ? date('H:i', strtotime($row['end_time'])) : null;

        $eventData = [
            'id' => (int)$row['id'],
            'title' => $row['title'],
            'event_date' => $row['event_date'],
            'start_time' => $start_time,
            'end_time' => $end_time,
            'attendance_mode' => $row['attendance_mode'] ?? 'single',
            'session_type' => $row['session_type'] ?? 'am',
            'year_levels' => $yearLevels,
            'sections' => $sections
        ];

        $events[$dateKey][] = $eventData;
    }

    echo json_encode(['success' => true, 'events' => $events]);
    exit;
}

if ($action === 'add' || $action === 'update') {
    // Log received data for debugging
    error_log("$action action received: " . json_encode($_POST));
    
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $title = trim($_POST['title'] ?? '');
    $event_date = trim($_POST['event_date'] ?? '');
    $start_time = trim($_POST['start_time'] ?? '');
    $end_time = trim($_POST['end_time'] ?? '');
    $attendance_mode = trim($_POST['attendance_mode'] ?? 'single');
    $session_type = trim($_POST['session_type'] ?? 'am');
    
    if ($title === '' || $event_date === '' || $start_time === '' || $end_time === '') {
        echo json_encode([
            'success' => false,
            'message' => 'Missing required fields.',
            'received' => $_POST
        ]);
        exit;
    }

    // Validate attendance mode
    if (!in_array($attendance_mode, ['single', 'session', 'full'])) {
        $attendance_mode = 'single';
    }
    
    // Validate session type
    if (!in_array($session_type, ['am', 'pm'])) {
        $session_type = 'am';
    }

    // Validate that end time is after start time
    if (strtotime($end_time) <= strtotime($start_time)) {
        echo json_encode([
            'success' => false,
            'message' => 'End time must be later than start time.'
        ]);
        exit;
    }

    $year_levels = $_POST['year_levels'] ?? '[]';
    $sections = $_POST['sections'] ?? '[]';

    // Validate JSON
    $yearLevelsArray = json_decode($year_levels, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($yearLevelsArray)) {
        $year_levels = json_encode([]);
    }

    $sectionsArray = json_decode($sections, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($sectionsArray)) {
        $sections = json_encode([]);
    }

    // Create datetime strings for ordering
    $start_datetime = $event_date . ' ' . $start_time . ':00';
    $end_datetime = $event_date . ' ' . $end_time . ':00';

    if ($action === 'add') {
        $sql = "INSERT INTO events (
                    title, event_date, start_time, end_time, 
                    attendance_mode, session_type,
                    year_levels, sections, start_datetime, end_datetime, status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active')";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {
            echo json_encode([
                'success' => false,
                'message' => 'Prepare failed: ' . $conn->error
            ]);
            exit;
        }

        $stmt->bind_param(
            "ssssssssss", 
            $title, $event_date, $start_time, $end_time,
            $attendance_mode, $session_type,
            $year_levels, $sections, $start_datetime, $end_datetime
        );

        if ($stmt->execute()) {
            echo json_encode([
                'success' => true,
                'message' => 'Event added successfully.',
                'id' => $conn->insert_id
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Execute failed: ' . $stmt->error
            ]);
        }
    } else { // update
        if ($id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid event ID.']);
            exit;
        }
        
        $sql = "UPDATE events SET 
                    title = ?,
                    event_date = ?,
                    start_time = ?,
                    end_time = ?,
                    attendance_mode = ?,
                    session_type = ?,
                    year_levels = ?,
                    sections = ?,
                    start_datetime = ?,
                    end_datetime = ?
                WHERE id = ? AND status = 'active'";
        
        $stmt = $conn->prepare($sql);
        
        if (!$stmt) {
            echo json_encode([
                'success' => false,
                'message' => 'Prepare failed: ' . $conn->error
            ]);
            exit;
        }
        
        $stmt->bind_param(
            "ssssssssssi",
            $title, $event_date,
            $start_time, $end_time,
            $attendance_mode, $session_type,
            $year_levels,
            $sections,
            $start_datetime,
            $end_datetime,
            $id
        );
        
        if ($stmt->execute()) {
            if ($stmt->affected_rows > 0) {
                echo json_encode([
                    'success' => true,
                    'message' => 'Event updated successfully.'
                ]);
            } else {
                echo json_encode([
                    'success' => false,
                    'message' => 'No changes made or event not found.'
                ]);
            }
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Update failed: ' . $stmt->error
            ]);
        }
    }

    if (isset($stmt)) {
        $stmt->close();
    }
    exit;
}

if ($action === 'delete') {
    $id = (int)($_POST['id'] ?? 0);

    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid event ID.']);
        exit;
    }

    // Soft delete by setting status to inactive
    $stmt = $conn->prepare("UPDATE events SET status = 'inactive' WHERE id = ?");
    
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Prepare failed: ' . $conn->error]);
        exit;
    }
    
    $stmt->bind_param("i", $id);

    if ($stmt->execute()) {
        if ($stmt->affected_rows > 0) {
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Event not found.']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Delete failed: ' . $stmt->error]);
    }

    $stmt->close();
    exit;
}

if ($action === 'early_dismiss') {
    $id = (int)($_POST['id'] ?? 0);

    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid event ID.']);
        exit;
    }

    $stmt = $conn->prepare("SELECT id, event_date, start_time, end_time FROM events WHERE id = ? AND status = 'active'");
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Prepare failed: ' . $conn->error]);
        exit;
    }

    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $event = $result->fetch_assoc();
    $stmt->close();

    if (!$event) {
        echo json_encode(['success' => false, 'message' => 'Event not found.']);
        exit;
    }

    $today = date('Y-m-d');
    $now = date('H:i:s');
    $now_datetime = date('Y-m-d H:i:s');

    if ($event['event_date'] !== $today) {
        echo json_encode(['success' => false, 'message' => 'Early dismissal is only allowed on the event date.']);
        exit;
    }

    if ($now <= $event['start_time']) {
        echo json_encode(['success' => false, 'message' => 'You can only end an event early after it has started.']);
        exit;
    }

    if ($now >= $event['end_time']) {
        echo json_encode(['success' => false, 'message' => 'This event has already reached its scheduled end time.']);
        exit;
    }

    $update_stmt = $conn->prepare("UPDATE events SET end_time = ?, end_datetime = ? WHERE id = ? AND status = 'active'");
    if (!$update_stmt) {
        echo json_encode(['success' => false, 'message' => 'Prepare failed: ' . $conn->error]);
        exit;
    }

    $update_stmt->bind_param("ssi", $now, $now_datetime, $id);

    if ($update_stmt->execute()) {
        echo json_encode([
            'success' => true,
            'message' => 'Event ended early successfully.',
            'new_end_time' => $now
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Early dismissal failed: ' . $update_stmt->error]);
    }

    $update_stmt->close();
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action: ' . $action]);
?>
