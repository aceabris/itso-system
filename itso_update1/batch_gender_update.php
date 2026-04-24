<?php
// Absolute minimal output - no whitespace before this line
ob_start();
error_reporting(0);
ini_set('display_errors', 0);

// Database connection
require_once 'database.php';

// Check if connection exists
if (!isset($conn) || $conn->connect_error) {
    die('Database connection failed');
}

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (isset($input['action']) && $input['action'] === 'update_gender') {
        $studentIds = $input['student_ids'] ?? [];
        $newGender = $input['new_gender'] ?? '';
        
        if (empty($studentIds)) {
            echo json_encode(['success' => false, 'message' => 'No students selected']);
            exit;
        }
        
        if (!in_array($newGender, ['M', 'F'])) {
            echo json_encode(['success' => false, 'message' => 'Invalid gender']);
            exit;
        }
        
        $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
        $query = "UPDATE rfid_tb SET Sex = ? WHERE rf_id IN ($placeholders)";
        $stmt = $conn->prepare($query);
        $types = 's' . str_repeat('i', count($studentIds));
        $params = array_merge([$newGender], $studentIds);
        $stmt->bind_param($types, ...$params);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'updated_count' => $stmt->affected_rows]);
        } else {
            echo json_encode(['success' => false, 'message' => $stmt->error]);
        }
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['fetch_students'])) {
    header('Content-Type: application/json');
    
    $section = $_GET['section'] ?? '';
    $course = $_GET['course'] ?? '';
    $gender = $_GET['gender'] ?? '';
    $search = $_GET['search'] ?? '';
    
    $query = "SELECT rf_id, id as student_id, rfid, snames, course, section, Sex FROM rfid_tb WHERE 1=1";
    $params = [];
    $types = "";
    
    if (!empty($section)) {
        $query .= " AND section = ?";
        $params[] = $section;
        $types .= "s";
    }
    if (!empty($course)) {
        $query .= " AND course = ?";
        $params[] = $course;
        $types .= "s";
    }
    if (!empty($gender)) {
        $query .= " AND Sex = ?";
        $params[] = $gender;
        $types .= "s";
    }
    if (!empty($search)) {
        $query .= " AND (id LIKE ? OR snames LIKE ? OR rfid LIKE ?)";
        $like = "%$search%";
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $types .= "sss";
    }
    
    $query .= " ORDER BY snames ASC";
    
    $stmt = $conn->prepare($query);
    if ($stmt) {
        if (!empty($params)) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        $students = [];
        while ($row = $result->fetch_assoc()) {
            $students[] = $row;
        }
        echo json_encode($students);
    } else {
        echo json_encode([]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['get_sections'])) {
    header('Content-Type: application/json');
    $result = $conn->query("SELECT DISTINCT section FROM rfid_tb WHERE section IS NOT NULL AND section != '' ORDER BY section");
    $sections = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $sections[] = $row['section'];
        }
    }
    echo json_encode($sections);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['get_courses'])) {
    header('Content-Type: application/json');
    $result = $conn->query("SELECT DISTINCT course FROM rfid_tb WHERE course IS NOT NULL AND course != '' ORDER BY course");
    $courses = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $courses[] = $row['course'];
        }
    }
    echo json_encode($courses);
    exit;
}

// If not AJAX, show HTML
ob_clean();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Batch Gender Update</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }
        .container {
            max-width: 1400px;
            margin: 0 auto;
            background: white;
            border-radius: 12px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            text-align: center;
        }
        .header h1 { font-size: 28px; margin-bottom: 10px; }
        .content { padding: 30px; }
        .filters-section {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 30px;
        }
        .filters-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
            margin-bottom: 15px;
        }
        .filter-group {
            display: flex;
            flex-direction: column;
        }
        .filter-group label {
            font-weight: 600;
            margin-bottom: 5px;
            color: #555;
            font-size: 14px;
        }
        .filter-group input, .filter-group select {
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 14px;
        }
        .filter-actions { display: flex; gap: 10px; margin-top: 10px; }
        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.3s;
        }
        .btn-primary { background: #667eea; color: white; }
        .btn-primary:hover { background: #5a67d8; }
        .btn-secondary { background: #48bb78; color: white; }
        .btn-secondary:hover { background: #38a169; }
        .btn-gender { background: #ed8936; color: white; font-size: 16px; padding: 12px 24px; }
        .btn-gender:hover { background: #dd6b20; }
        .stats-bar {
            background: #e9f7fe;
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
        }
        .stats-info { font-weight: 600; color: #2c5282; }
        .selected-info {
            background: #667eea;
            color: white;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 14px;
        }
        .table-container {
            overflow-x: auto;
            max-height: 600px;
            overflow-y: auto;
            margin-bottom: 30px;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
        }
        table { width: 100%; border-collapse: collapse; }
        th {
            background: #f7fafc;
            padding: 15px;
            text-align: left;
            font-weight: 600;
            position: sticky;
            top: 0;
            z-index: 10;
            border-bottom: 2px solid #e2e8f0;
        }
        td { padding: 12px 15px; border-bottom: 1px solid #e2e8f0; }
        tr:hover { background: #f7fafc; }
        .checkbox-col { width: 40px; text-align: center; }
        .student-id { font-family: monospace; font-weight: 600; color: #667eea; }
        .badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
            background: #e2e8f0;
        }
        .gender-badge {
            display: inline-block;
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
        }
        .gender-m { background: #bee3f8; color: #2c5282; }
        .gender-f { background: #fed7e2; color: #9b2c2c; }
        .update-form {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            padding: 25px;
            border-radius: 8px;
            margin-top: 20px;
            display: none;
        }
        .update-form h3 { margin-bottom: 20px; color: #2d3748; }
        .form-group { margin-bottom: 20px; }
        .form-group select {
            padding: 12px;
            border: 2px solid #cbd5e0;
            border-radius: 8px;
            font-size: 16px;
            width: 250px;
        }
        .message {
            padding: 12px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: none;
        }
        .message.success { background: #c6f6d5; color: #22543d; border-left: 4px solid #48bb78; }
        .message.error { background: #fed7d7; color: #742a2a; border-left: 4px solid #f56565; }
        .loading { text-align: center; padding: 40px; color: #718096; }
        .empty-state { text-align: center; padding: 60px; color: #a0aec0; }
        .dashboard-link {
            display: inline-block;
            text-decoration: none;
            padding: 12px 24px;
            background: white;
            color: #667eea;
            border-radius: 8px;
            font-weight: 600;
            margin-top: 20px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>👥 Batch Gender Update</h1>
            <p>Select students and update their gender in bulk</p>
        </div>
        
        <div style="text-align: center;">
            <a href="dashboard.php?tab=students" class="dashboard-link">← Back to Dashboard</a>
        </div>

        <div class="content">
            <div id="message" class="message"></div>

            <div class="filters-section">
                <div class="filters-grid">
                    <div class="filter-group">
                        <label>Filter by Section</label>
                        <select id="filterSection">
                            <option value="">All Sections</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>Filter by Course</label>
                        <select id="filterCourse">
                            <option value="">All Courses</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>Current Gender</label>
                        <select id="filterGender">
                            <option value="">All Genders</option>
                            <option value="M">Male</option>
                            <option value="F">Female</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label>Search</label>
                        <input type="text" id="searchInput" placeholder="Search by name, RFID, or ID...">
                    </div>
                </div>
                <div class="filter-actions">
                    <button class="btn btn-primary" onclick="loadStudents()">🔍 Apply Filters</button>
                    <button class="btn btn-secondary" onclick="resetFilters()">🔄 Reset</button>
                </div>
            </div>

            <div class="stats-bar">
                <div class="stats-info">📊 Total Students: <span id="totalStudents">0</span></div>
                <div class="selected-info">✓ Selected: <span id="selectedCount">0</span></div>
            </div>

            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th class="checkbox-col"><input type="checkbox" id="selectAll" onchange="toggleSelectAll()"></th>
                            <th>Student ID</th>
                            <th>RFID</th>
                            <th>Student Name</th>
                            <th>Course</th>
                            <th>Section</th>
                            <th>Current Gender</th>
                        </tr>
                    </thead>
                    <tbody id="studentsTableBody">
                        <tr><td colspan="7" class="loading">Loading students...</td></tr>
                    </tbody>
                </table>
            </div>

            <div class="update-form" id="updateForm">
                <h3>✏️ Batch Update Gender</h3>
                <div class="form-group">
                    <label>Change selected students to:</label>
                    <select id="newGender">
                        <option value="">Select gender...</option>
                        <option value="M">👨 Male (M)</option>
                        <option value="F">👩 Female (F)</option>
                    </select>
                </div>
                <button class="btn btn-gender" onclick="batchUpdateGender()">🚀 Update Selected Students' Gender</button>
            </div>
        </div>
    </div>

    <script>
        let currentStudents = [];
        let selectedStudents = new Set();

        async function loadFilters() {
            try {
                const sectionsResp = await fetch('?get_sections=1&t=' + Date.now());
                const sections = await sectionsResp.json();
                const sectionSelect = document.getElementById('filterSection');
                sections.forEach(section => {
                    const option = document.createElement('option');
                    option.value = section;
                    option.textContent = section;
                    sectionSelect.appendChild(option);
                });

                const coursesResp = await fetch('?get_courses=1&t=' + Date.now());
                const courses = await coursesResp.json();
                const courseSelect = document.getElementById('filterCourse');
                courses.forEach(course => {
                    const option = document.createElement('option');
                    option.value = course;
                    option.textContent = course;
                    courseSelect.appendChild(option);
                });
            } catch (error) {
                console.error('Error loading filters:', error);
                showError('Failed to load filters');
            }
        }

        async function loadStudents() {
            const section = document.getElementById('filterSection').value;
            const course = document.getElementById('filterCourse').value;
            const gender = document.getElementById('filterGender').value;
            const search = document.getElementById('searchInput').value;
            
            const tbody = document.getElementById('studentsTableBody');
            tbody.innerHTML = '<tr><td colspan="7" class="loading">Loading...</td></tr>';
            
            try {
                const params = new URLSearchParams({ 
                    fetch_students: 1, 
                    section: section, 
                    course: course, 
                    gender: gender, 
                    search: search,
                    t: Date.now()
                });
                
                const response = await fetch('?' + params.toString());
                const text = await response.text();
                
                let students;
                try {
                    students = JSON.parse(text);
                } catch(e) {
                    console.error('Raw response:', text.substring(0, 500));
                    throw new Error('Server returned invalid JSON. Check if PHP has errors.');
                }
                
                if (students.error) {
                    throw new Error(students.message);
                }
                
                currentStudents = students;
                renderStudentsTable(students);
                document.getElementById('totalStudents').textContent = students.length;
                selectedStudents.clear();
                updateSelectedCount();
                document.getElementById('selectAll').checked = false;
                document.getElementById('updateForm').style.display = 'none';
                
            } catch (error) {
                console.error('Load error:', error);
                tbody.innerHTML = `<tr><td colspan="7" class="empty-state">Error: ${error.message}<br><br>Check browser console (F12) for details</td></tr>`;
                showError('Failed to load students: ' + error.message);
            }
        }

        function renderStudentsTable(students) {
            const tbody = document.getElementById('studentsTableBody');
            
            if (!students || students.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" class="empty-state">No students found</td></tr>';
                return;
            }
            
            tbody.innerHTML = students.map(student => `
                <tr>
                    <td class="checkbox-col">
                        <input type="checkbox" class="student-checkbox" value="${student.rf_id}" onchange="toggleStudentSelection(${student.rf_id})" ${selectedStudents.has(student.rf_id) ? 'checked' : ''}>
                    </td>
                    <td class="student-id">${escapeHtml(student.student_id)}</td>
                    <td>${escapeHtml(student.rfid || 'N/A')}</td>
                    <td>${escapeHtml(student.snames)}</td>
                    <td><span class="badge">${escapeHtml(student.course)}</span></td>
                    <td><span class="badge">${escapeHtml(student.section)}</span></td>
                    <td><span class="gender-badge gender-${student.Sex?.toLowerCase()}">${student.Sex === 'M' ? '👨 Male' : student.Sex === 'F' ? '👩 Female' : '❓ N/A'}</span></td>
                </tr>
            `).join('');
        }

        function toggleStudentSelection(studentId) {
            if (selectedStudents.has(studentId)) {
                selectedStudents.delete(studentId);
            } else {
                selectedStudents.add(studentId);
            }
            updateSelectedCount();
            updateSelectAllCheckbox();
        }

        function toggleSelectAll() {
            const selectAllCheckbox = document.getElementById('selectAll');
            if (selectAllCheckbox.checked) {
                currentStudents.forEach(student => selectedStudents.add(student.rf_id));
            } else {
                selectedStudents.clear();
            }
            renderStudentsTable(currentStudents);
            updateSelectedCount();
        }

        function updateSelectAllCheckbox() {
            const selectAllCheckbox = document.getElementById('selectAll');
            if (currentStudents.length === 0) {
                selectAllCheckbox.checked = false;
                selectAllCheckbox.indeterminate = false;
            } else if (selectedStudents.size === currentStudents.length) {
                selectAllCheckbox.checked = true;
                selectAllCheckbox.indeterminate = false;
            } else if (selectedStudents.size > 0) {
                selectAllCheckbox.checked = false;
                selectAllCheckbox.indeterminate = true;
            } else {
                selectAllCheckbox.checked = false;
                selectAllCheckbox.indeterminate = false;
            }
        }

        function updateSelectedCount() {
            const count = selectedStudents.size;
            document.getElementById('selectedCount').textContent = count;
            document.getElementById('updateForm').style.display = count > 0 ? 'block' : 'none';
        }

        async function batchUpdateGender() {
            const newGender = document.getElementById('newGender').value;
            
            if (!newGender) {
                showError('Please select a gender');
                return;
            }
            
            if (selectedStudents.size === 0) {
                showError('No students selected');
                return;
            }
            
            const genderName = newGender === 'M' ? 'Male' : 'Female';
            if (!confirm(`Are you sure you want to update ${selectedStudents.size} student(s) to ${genderName}?`)) {
                return;
            }
            
            const studentIds = Array.from(selectedStudents);
            
            try {
                const response = await fetch('', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'update_gender', student_ids: studentIds, new_gender: newGender })
                });
                
                const result = await response.json();
                
                if (result.success) {
                    showSuccess(`✅ Successfully updated ${result.updated_count} student(s) to ${genderName}`);
                    selectedStudents.clear();
                    loadStudents();
                    document.getElementById('newGender').value = '';
                } else {
                    showError(result.message || 'Update failed');
                }
            } catch (error) {
                console.error('Update error:', error);
                showError('Failed to update students');
            }
        }

        function resetFilters() {
            document.getElementById('filterSection').value = '';
            document.getElementById('filterCourse').value = '';
            document.getElementById('filterGender').value = '';
            document.getElementById('searchInput').value = '';
            loadStudents();
        }

        function showSuccess(message) {
            const msgDiv = document.getElementById('message');
            msgDiv.textContent = message;
            msgDiv.className = 'message success';
            msgDiv.style.display = 'block';
            setTimeout(() => msgDiv.style.display = 'none', 3000);
        }

        function showError(message) {
            const msgDiv = document.getElementById('message');
            msgDiv.textContent = message;
            msgDiv.className = 'message error';
            msgDiv.style.display = 'block';
            setTimeout(() => msgDiv.style.display = 'none', 5000);
        }

        function escapeHtml(str) {
            if (!str) return '';
            return str.replace(/[&<>]/g, function(m) {
                if (m === '&') return '&amp;';
                if (m === '<') return '&lt;';
                if (m === '>') return '&gt;';
                return m;
            });
        }

        // Initialize on page load
        loadFilters();
        loadStudents();
    </script>
</body>
</html>