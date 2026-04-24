<?php
include 'database.php';

// Fetch students with their photo status
$query = "
    SELECT 
        r.rf_id,
        r.id,
        r.rfid,
        r.snames,
        r.course,
        r.section,
        r.created_at,
        r.synced,
        r.phone,
        CASE WHEN p.photo_url IS NOT NULL THEN 1 ELSE 0 END as has_photo,
        p.photo_url,
        p.public_id,
        p.uploaded_at as photo_uploaded_at
    FROM rfid_tb r
    LEFT JOIN user_photos p ON r.id = p.id
    ORDER BY r.snames
";

$result = mysqli_query($conn, $query);
$students = [];

if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $students[] = $row;
    }
}

// Get unique sections for dropdown
$sections = array_unique(array_column($students, 'section'));
sort($sections);

$totalStudents = count($students);
$hasPhoto = count(array_filter($students, function($s) { return $s['has_photo'] == 1; }));
$noPhoto = $totalStudents - $hasPhoto;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="itsologo.png">
    <title>Student Photo Status Checker</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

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
            border-radius: 15px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            overflow: hidden;
        }

        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            text-align: center;
        }

        .header h1 {
            font-size: 28px;
            margin-bottom: 10px;
        }

        .header p {
            opacity: 0.9;
            font-size: 14px;
        }

        .stats {
            display: flex;
            justify-content: space-around;
            padding: 20px 30px;
            background: #f8f9fa;
            border-bottom: 1px solid #e0e0e0;
        }

        .stat-card {
            text-align: center;
        }

        .stat-number {
            font-size: 28px;
            font-weight: bold;
            color: #667eea;
        }

        .stat-label {
            font-size: 12px;
            color: #666;
            margin-top: 5px;
        }

        .filters {
            padding: 20px 30px;
            background: white;
            border-bottom: 1px solid #e0e0e0;
            display: flex;
            gap: 15px;
            align-items: center;
            flex-wrap: wrap;
        }

        .filter-group {
            flex: 1;
            min-width: 200px;
        }

        .filter-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 600;
            color: #333;
            font-size: 13px;
        }

        .filter-group select,
        .filter-group input {
            width: 100%;
            padding: 10px 12px;
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            font-size: 14px;
            transition: all 0.3s;
            background: white;
        }

        .filter-group select:focus,
        .filter-group input:focus {
            outline: none;
            border-color: #667eea;
        }

        .reset-btn {
            background: #6c757d;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.3s;
            margin-top: 22px;
        }

        .reset-btn:hover {
            background: #5a6268;
            transform: translateY(-1px);
        }

        .table-wrapper {
            overflow-x: auto;
            padding: 0 30px 30px 30px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }

        thead {
            background: #f8f9fa;
            border-bottom: 2px solid #e0e0e0;
            position: sticky;
            top: 0;
        }

        th {
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: #333;
        }

        td {
            padding: 15px;
            border-bottom: 1px solid #e0e0e0;
            color: #555;
        }

        tr:hover {
            background: #f8f9fa;
            transition: background 0.3s;
        }

        .status-icon {
            display: inline-block;
            width: 30px;
            height: 30px;
            line-height: 28px;
            text-align: center;
            border-radius: 50%;
            font-weight: bold;
            font-size: 18px;
        }

        .status-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .status-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .badge {
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
        }

        .badge-yes {
            background: #28a745;
            color: white;
        }

        .badge-no {
            background: #dc3545;
            color: white;
        }

        footer {
            background: #f8f9fa;
            padding: 15px;
            text-align: center;
            color: #666;
            font-size: 12px;
            border-top: 1px solid #e0e0e0;
        }

        @media (max-width: 768px) {
            .stats {
                flex-direction: column;
                gap: 10px;
            }
            
            .filters {
                flex-direction: column;
            }
            
            .filter-group {
                width: 100%;
            }
            
            .reset-btn {
                width: 100%;
                margin-top: 5px;
            }
            
            th, td {
                padding: 10px;
                font-size: 12px;
            }
            
            .header h1 {
                font-size: 22px;
            }
        }
        
        .submit-btn, .submitstd-btn {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            padding: 16px 30px;
            border: none;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            width: auto;
            min-width: 200px;
            margin: 20px auto 0;
            display: block;
            transition: all 0.3s ease;
            text-transform: uppercase;
            letter-spacing: 1px;
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }

        .submit-btn:hover, .submitstd-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 15px 30px rgba(102, 126, 234, 0.4);
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>📸 ITSO ID Checker</h1>
        </div>
        <br>
        <div style="text-align: center;">
                            <a href="dashboard.php?tab=students" class="submit-btn" style="display: inline-block; text-decoration: none; padding: 16px 30px; background: linear-gradient(135deg, #667eea, #764ba2); color: white; border-radius: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: 1px; box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);">
                                <i class="fas fa-eye"></i> Back to Dashboard
                            </a>
                        </div>

        <div class="stats">
            <div class="stat-card">
                <div class="stat-number"><?php echo $totalStudents; ?></div>
                <div class="stat-label">Total Students</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $hasPhoto; ?></div>
                <div class="stat-label">✓ Have Photo</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $noPhoto; ?></div>
                <div class="stat-label">✗ No Photo</div>
            </div>
        </div>

        <div class="filters">
            <div class="filter-group">
                <label>🔍 Search by Name</label>
                <input type="text" id="searchName" placeholder="Enter student name..." autocomplete="off">
            </div>
            <div class="filter-group">
                <label>📚 Filter by Section</label>
                <select id="sectionFilter">
                    <option value="">All Sections</option>
                    <?php foreach ($sections as $section): ?>
                        <option value="<?php echo strtolower(htmlspecialchars($section)); ?>">
                            <?php echo htmlspecialchars($section); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <button class="reset-btn" id="resetBtn">Reset Filters</button>
            </div>
        </div>

        <div class="table-wrapper">
            <table id="studentTable">
                <thead>
                    <tr>
                        <th>Student Name</th>
                        <th>Student ID</th>
                        <th>Course</th>
                        <th>Section</th>
                        <th>RFID</th>
                       <th>ID Status</th>
                    </tr>
                </thead>
                <tbody id="studentTableBody">
                    <?php foreach ($students as $index => $student): ?>
                    <tr data-name="<?php echo strtolower(htmlspecialchars($student['snames'])); ?>" 
                        data-section="<?php echo strtolower(htmlspecialchars($student['section'])); ?>">
                        <td><strong><?php echo htmlspecialchars($student['snames']); ?></strong></td>
                        <td><?php echo htmlspecialchars($student['id']); ?></td>
                        <td><?php echo htmlspecialchars($student['course']); ?></td>
                        <td><?php echo htmlspecialchars($student['section']); ?></td>
                        <td><code><?php echo htmlspecialchars($student['rfid']); ?></code></td>
                        <td>
                            <?php if ($student['has_photo'] == 1): ?>
                                <span class="status-icon status-success">✓</span>
                            <?php else: ?>
                                <span class="status-icon status-error">✗</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <div id="noResults" style="display: none; text-align: center; padding: 40px; color: #666;">
                No students found matching your filters.
            </div>
        </div>
        <footer>
            ✓ = Has photo uploaded | ✗ = No photo found
        </footer>
    </div>

    <script>
        const searchInput = document.getElementById('searchName');
        const sectionFilter = document.getElementById('sectionFilter');
        const resetBtn = document.getElementById('resetBtn');
        const rows = document.querySelectorAll('#studentTableBody tr');
        const noResults = document.getElementById('noResults');
        const studentTable = document.getElementById('studentTable');

        function filterTable() {
            const searchTerm = searchInput.value.toLowerCase().trim();
            const selectedSection = sectionFilter.value;
            let visibleCount = 0;
            
            rows.forEach(row => {
                const name = row.getAttribute('data-name');
                const section = row.getAttribute('data-section');
                
                let matchesSearch = true;
                let matchesSection = true;
                
                // Check name search
                if (searchTerm !== '') {
                    matchesSearch = name.includes(searchTerm);
                }
                
                // Check section filter
                if (selectedSection !== '') {
                    matchesSection = section === selectedSection;
                }
                
                if (matchesSearch && matchesSection) {
                    row.style.display = '';
                    visibleCount++;
                } else {
                    row.style.display = 'none';
                }
            });
            
            // Show/hide no results message
            if (visibleCount === 0) {
                noResults.style.display = 'block';
                studentTable.style.display = 'none';
            } else {
                noResults.style.display = 'none';
                studentTable.style.display = 'table';
            }
        }
        
        // Reset all filters
        function resetFilters() {
            searchInput.value = '';
            sectionFilter.value = '';
            filterTable();
        }
        
        // Add event listeners
        searchInput.addEventListener('input', filterTable);
        sectionFilter.addEventListener('change', filterTable);
        resetBtn.addEventListener('click', resetFilters);
    </script>
</body>
</html>