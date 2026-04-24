<?php
/**
 * Student Logic
 * Handles student registration and management
 */

require_once __DIR__ . '/../database.php';

/**
 * Register a new student
 * @param string $rfidNumber
 * @param string $studentNumber
 * @param string $name
 * @param string $course
 * @param string $section
 * @return array ['success' => bool, 'message' => string, 'type' => string]
 */
function registerStudent(string $rfidNumber, string $studentNumber, string $name, string $course, string $section): array {
    global $conn;
    
    // Validate required fields
    if (empty($rfidNumber) || empty($studentNumber) || empty($name) || empty($course) || empty($section)) {
        return [
            'success' => false,
            'message' => "All fields are required.",
            'type' => 'error'
        ];
    }
    
    // Check if RFID number already exists in rfid_tb table
    $check_sql = "SELECT rf_id FROM rfid_tb WHERE rfid = ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("s", $rfidNumber);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows > 0) {
        $check_stmt->close();
        return [
            'success' => false,
            'message' => "RFID number already exists in the database.",
            'type' => 'error'
        ];
    }
    $check_stmt->close();
    
    // Check if student number already exists
    $check_sql = "SELECT rf_id FROM rfid_tb WHERE id = ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("s", $studentNumber);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows > 0) {
        $check_stmt->close();
        return [
            'success' => false,
            'message' => "Student number already exists in the database.",
            'type' => 'error'
        ];
    }
    $check_stmt->close();
    
    // Insert new student record into rfid_tb table
    $insert_sql = "INSERT INTO rfid_tb (id, rfid, snames, course, section, status, created_at, synced, phone) VALUES (?, ?, ?, ?, ?, 'active', NOW(), 0, '0')";
    $insert_stmt = $conn->prepare($insert_sql);
    $insert_stmt->bind_param("sssss", $studentNumber, $rfidNumber, $name, $course, $section);
    
    if ($insert_stmt->execute()) {
        $insert_stmt->close();
        return [
            'success' => true,
            'message' => "Student registered successfully!",
            'type' => 'success'
        ];
    } else {
        $error = $conn->error;
        $insert_stmt->close();
        return [
            'success' => false,
            'message' => "Error registering student: " . $error,
            'type' => 'error'
        ];
    }
}

/**
 * Handle student registration form submission
 * @return array|null Result message or null if not a form submission
 */
function handleStudentRegistration(): ?array {
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($_POST['scan_rfid']) && !isset($_POST['display_text']) && !isset($_POST['clear_display'])) {
        $rfid_number = trim($_POST['rfid_number'] ?? '');
        $student_number = trim($_POST['student_number'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $course = trim($_POST['year_level'] ?? '');
        $section = trim($_POST['section'] ?? '');
        
        return registerStudent($rfid_number, $student_number, $name, $course, $section);
    }
    
    return null;
}

/**
 * Get student by RFID
 * @param string $rfid
 * @return array|null Student data or null if not found
 */
function getStudentByRfid(string $rfid): ?array {
    global $conn;
    
    $sql = "SELECT rf_id, id, snames, course, section FROM rfid_tb WHERE rfid = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $rfid);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $student = $result->fetch_assoc();
        $stmt->close();
        return $student;
    }
    
    $stmt->close();
    return null;
}

/**
 * Get student by ID
 * @param string $studentId
 * @return array|null Student data or null if not found
 */
function getStudentById(string $studentId): ?array {
    global $conn;
    
    $sql = "SELECT * FROM rfid_tb WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $studentId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $student = $result->fetch_assoc();
        $stmt->close();
        return $student;
    }
    
    $stmt->close();
    return null;
}

/**
 * Get all students with pagination
 * @param int $page
 * @param int $limit
 * @return array
 */
function getStudentsPaginated(int $page = 1, int $limit = 15): array {
    global $conn;
    $students = [];
    $total_count = 0;
    
    try {
        // Get total count of students
        $sql_count = "SELECT COUNT(*) as count FROM rfid_tb";
        $stmt_count = $conn->prepare($sql_count);
        $stmt_count->execute();
        $result_count = $stmt_count->get_result();
        $total_count = $result_count->fetch_assoc()['count'];
        $stmt_count->close();
        
        // Calculate offset for pagination
        $offset = ($page - 1) * $limit;
        
        // Fetch students with pagination
        $sql = "SELECT * FROM rfid_tb ORDER BY created_at DESC LIMIT ? OFFSET ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ii", $limit, $offset);
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($student = $result->fetch_assoc()) {
            $students[] = $student;
        }
        
        $stmt->close();
    } catch (Exception $e) {
        error_log("Error fetching students: " . $e->getMessage());
    }
    
    return [
        'students' => $students,
        'total_count' => $total_count,
        'current_page' => $page,
        'total_pages' => ceil($total_count / $limit),
        'limit' => $limit
    ];
}

/**
 * Delete a student by student number (id)
 * @param string $studentId
 * @return array ['success' => bool, 'message' => string]
 */
function deleteStudent(string $studentId): array {
    global $conn;
    
    $delete_sql = "DELETE FROM rfid_tb WHERE id = ?";
    $delete_stmt = $conn->prepare($delete_sql);
    $delete_stmt->bind_param("s", $studentId);
    
    if ($delete_stmt->execute()) {
        $delete_stmt->close();
        return [
            'success' => true,
            'message' => "Student deleted successfully!"
        ];
    } else {
        $error = $conn->error;
        $delete_stmt->close();
        return [
            'success' => false,
            'message' => "Error deleting student: " . $error
        ];
    }
}

/**
 * Update a student's information
 * @param string $studentId
 * @param string $rfid
 * @param string $snames
 * @param string $course
 * @param string $section
 * @return array ['success' => bool, 'message' => string]
 */
function updateStudent(string $studentId, string $rfid, string $snames, string $course, string $section): array {
    global $conn;
    
    $update_sql = "UPDATE rfid_tb SET id = ?, rfid = ?, snames = ?, course = ?, section = ? WHERE id = ?";
    $update_stmt = $conn->prepare($update_sql);
    $update_stmt->bind_param("ssssss", $studentId, $rfid, $snames, $course, $section, $studentId);
    
    if ($update_stmt->execute()) {
        $update_stmt->close();
        return [
            'success' => true,
            'message' => "Student updated successfully!"
        ];
    } else {
        $error = $conn->error;
        $update_stmt->close();
        return [
            'success' => false,
            'message' => "Error updating student: " . $error
        ];
    }
}

/**
 * Update a student's RFID status.
 * @param string $studentId
 * @param string $status
 * @return array ['success' => bool, 'message' => string]
 */
function updateStudentStatus(string $studentId, string $status): array {
    global $conn;

    $normalizedStatus = strtolower(trim($status));
    if (!in_array($normalizedStatus, ['active', 'inactive'], true)) {
        return [
            'success' => false,
            'message' => 'Invalid RFID status.'
        ];
    }

    $update_sql = "UPDATE rfid_tb SET status = ? WHERE id = ?";
    $update_stmt = $conn->prepare($update_sql);
    $update_stmt->bind_param("ss", $normalizedStatus, $studentId);

    if ($update_stmt->execute()) {
        $affectedRows = $update_stmt->affected_rows;
        $update_stmt->close();

        if ($affectedRows === 0) {
            return [
                'success' => false,
                'message' => 'Student not found or RFID status is already set.'
            ];
        }

        return [
            'success' => true,
            'message' => 'RFID ' . ucfirst($normalizedStatus) . ' successfully.'
        ];
    }

    $error = $conn->error;
    $update_stmt->close();
    return [
        'success' => false,
        'message' => 'Error updating RFID status: ' . $error
    ];
}

/**
 * Update RFID status for all students in a section.
 * @param string $section
 * @param string $status
 * @return array ['success' => bool, 'message' => string]
 */
function updateSectionStudentStatus(string $section, string $status): array {
    global $conn;

    $normalizedSection = trim($section);
    $normalizedStatus = strtolower(trim($status));

    if ($normalizedSection === '') {
        return [
            'success' => false,
            'message' => 'Please select a section.'
        ];
    }

    if (!in_array($normalizedStatus, ['active', 'inactive'], true)) {
        return [
            'success' => false,
            'message' => 'Invalid RFID status.'
        ];
    }

    $update_sql = "UPDATE rfid_tb SET status = ? WHERE section = ? AND status <> ?";
    $update_stmt = $conn->prepare($update_sql);
    $update_stmt->bind_param("sss", $normalizedStatus, $normalizedSection, $normalizedStatus);

    if ($update_stmt->execute()) {
        $affectedRows = $update_stmt->affected_rows;
        $update_stmt->close();

        if ($affectedRows === 0) {
            return [
                'success' => false,
                'message' => 'No students were updated for section ' . $normalizedSection . '.'
            ];
        }

        return [
            'success' => true,
            'message' => ucfirst($normalizedStatus) . ' RFID for ' . $affectedRows . ' student(s) in section ' . $normalizedSection . '.'
        ];
    }

    $error = $conn->error;
    $update_stmt->close();
    return [
        'success' => false,
        'message' => 'Error updating section RFID status: ' . $error
    ];
}

/**
 * Get students with filtering and pagination
 * @param int $page
 * @param int $limit
 * @param string $filterSection
 * @param string $searchName
 * @return array
 */
function getStudentsFiltered(int $page = 1, int $limit = 15, string $filterSection = '', string $searchName = ''): array {
    global $conn;
    $students = [];
    $total_count = 0;
    
    $offset = ($page - 1) * $limit;
    $where_clause = '';
    $params = [];
    $types = '';
    $conditions = [];
    
    if (!empty($filterSection)) {
        $conditions[] = "section = ?";
        $params[] = $filterSection;
        $types .= 's';
    }
    if (!empty($searchName)) {
        $conditions[] = "snames LIKE ?";
        $params[] = "%{$searchName}%";
        $types .= 's';
    }
    
    if (!empty($conditions)) {
        $where_clause = "WHERE " . implode(' AND ', $conditions);
    }
    
    // Fetch total count with filters
    $count_sql = "SELECT COUNT(*) as count FROM rfid_tb $where_clause";
    $count_stmt = $conn->prepare($count_sql);
    if (!empty($params)) {
        $count_stmt->bind_param($types, ...$params);
    }
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    $total_count = $count_result->fetch_assoc()['count'];
    $count_stmt->close();
    
    // Fetch students with pagination and filtering
    $sql = "SELECT * FROM rfid_tb $where_clause ORDER BY id ASC LIMIT ? OFFSET ?";
    $stmt = $conn->prepare($sql);
    
    if (!empty($params)) {
        $stmt->bind_param($types . "ii", ...array_merge($params, [$limit, $offset]));
    } else {
        $stmt->bind_param("ii", $limit, $offset);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($student = $result->fetch_assoc()) {
        $students[] = $student;
    }
    
    $stmt->close();
    
    return [
        'students' => $students,
        'total_count' => $total_count,
        'current_page' => $page,
        'total_pages' => ceil($total_count / $limit),
        'limit' => $limit
    ];
}

/**
 * Get all unique sections
 * @return array
 */
function getAllSections(): array {
    global $conn;
    $sections = [];
    
    $sql = "SELECT DISTINCT section FROM rfid_tb ORDER BY section";
    $result = $conn->query($sql);
    
    while ($row = $result->fetch_assoc()) {
        $sections[] = $row['section'];
    }
    
    return $sections;
}

/**
 * Handle student deletion form submission
 * @return array|null
 */
function handleStudentDeletion(): ?array {
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_student'])) {
        $student_id = $_POST['id'];
        return deleteStudent($student_id);
    }
    return null;
}

/**
 * Handle student update form submission
 * Check if new RFID is already in the database
 * @return array|null
 */
function handleStudentUpdate(): ?array {
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_student'])) {
        $student_id = $_POST['id'];
        $rfid = $_POST['rfid'];
        $snames = $_POST['snames'];
        $course = $_POST['course'];
        $section = $_POST['section'];
        
        // Check if RFID is already in use by another student
        global $conn;
        $checkSql = "SELECT COUNT(*) as count FROM rfid_tb WHERE rfid = ? AND id != ?";
        $checkStmt = $conn->prepare($checkSql);
        $checkStmt->bind_param("ss", $rfid, $student_id);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();
        $checkRow = $checkResult->fetch_assoc();
        
        if ($checkRow['count'] > 0) {
            // Return error response
            return [
                'success' => false,
                'error' => 'RFID already exists',
                'message' => 'The RFID card is already assigned to another student. Please use a different RFID.'
            ];
        }
        
        return updateStudent($student_id, $rfid, $snames, $course, $section);
    }
    return null;
}

/**
 * Handle RFID activation/deactivation form submission.
 * @return array|null
 */
function handleStudentStatusToggle(): ?array {
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['toggle_student_status'])) {
        $student_id = trim($_POST['id'] ?? '');
        $status = trim($_POST['status'] ?? '');

        if ($student_id === '') {
            return [
                'success' => false,
                'message' => 'Missing student ID.'
            ];
        }

        return updateStudentStatus($student_id, $status);
    }

    return null;
}

/**
 * Handle section RFID activation/deactivation form submission.
 * @return array|null
 */
function handleSectionStatusToggle(): ?array {
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['toggle_section_status'])) {
        $section = trim($_POST['section'] ?? '');
        $status = trim($_POST['status'] ?? '');

        return updateSectionStudentStatus($section, $status);
    }

    return null;
}
?>
