<?php
    
    
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <link rel="icon" type="image/png" href="itsologo.png">
    <title>Batch Section Update - Student Management</title>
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

        .header h1 {
            font-size: 28px;
            margin-bottom: 10px;
        }

        .header p {
            opacity: 0.9;
        }

        .content {
            padding: 30px;
        }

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

        .filter-group input,
        .filter-group select {
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 14px;
            transition: all 0.3s;
        }

        .filter-group input:focus,
        .filter-group select:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
        }

        .filter-actions {
            display: flex;
            gap: 10px;
            margin-top: 10px;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.3s;
        }

        .btn-primary {
            background: #667eea;
            color: white;
        }

        .btn-primary:hover {
            background: #5a67d8;
            transform: translateY(-1px);
        }

        .btn-secondary {
            background: #48bb78;
            color: white;
        }

        .btn-secondary:hover {
            background: #38a169;
        }

        .btn-danger {
            background: #f56565;
            color: white;
        }

        .btn-danger:hover {
            background: #e53e3e;
        }

        .btn-warning {
            background: #ed8936;
            color: white;
        }

        .btn-warning:hover {
            background: #dd6b20;
        }

        .stats-bar {
            background: #e9f7fe;
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }

        .stats-info {
            font-weight: 600;
            color: #2c5282;
        }

        .selected-info {
            background: #667eea;
            color: white;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 14px;
        }

        .table-container {
            overflow-x: auto;
            overflow-y: scroll;
            height: 700px;
            margin-bottom: 30px;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            background: #f7fafc;
            padding: 15px;
            text-align: left;
            font-weight: 600;
            color: #4a5568;
            border-bottom: 2px solid #e2e8f0;
            position: sticky;
            top: 0;
            background: #f7fafc;
            z-index: 10;
        }

        td {
            padding: 12px 15px;
            border-bottom: 1px solid #e2e8f0;
        }

        tr:hover {
            background: #f7fafc;
        }

        .checkbox-col {
            width: 40px;
            text-align: center;
        }

        .student-id {
            font-family: monospace;
            font-weight: 600;
            color: #667eea;
        }

        .badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
            background: #e2e8f0;
            color: #2d3748;
        }

        .batch-update-form {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            padding: 25px;
            border-radius: 8px;
            margin-top: 20px;
            display: none;
        }

        .batch-update-form h3 {
            margin-bottom: 20px;
            color: #2d3748;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .form-group label {
            font-weight: 600;
            margin-bottom: 8px;
            color: #4a5568;
        }

        .form-group input,
        .form-group select {
            padding: 10px;
            border: 1px solid #cbd5e0;
            border-radius: 6px;
            font-size: 14px;
        }

        /* Set width for new section dropdown */
        #newSection {
            width: 300px;
        }

        .message {
            padding: 12px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            animation: slideDown 0.3s ease;
            display: none;
        }

        @keyframes slideDown {
            from {
                transform: translateY(-20px);
                opacity: 0;
            }
            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .message.success {
            background: #c6f6d5;
            color: #22543d;
            border-left: 4px solid #48bb78;
        }

        .message.error {
            background: #fed7d7;
            color: #742a2a;
            border-left: 4px solid #f56565;
        }

        .loading {
            text-align: center;
            padding: 40px;
            color: #718096;
        }

        .empty-state {
            text-align: center;
            padding: 60px;
            color: #a0aec0;
        }

        button:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        .debug-section {
            margin-top: 20px;
            padding: 15px;
            background: #f0f0f0;
            border-radius: 8px;
            border: 2px solid #667eea;
        }

        .debug-section h4 {
            margin-bottom: 10px;
            color: #2d3748;
        }

        .debug-section pre {
            margin-top: 10px;
            padding: 10px;
            background: white;
            border: 1px solid #ddd;
            border-radius: 4px;
            overflow: auto;
            max-height: 200px;
            font-size: 12px;
        }

        @media (max-width: 768px) {
            .content {
                padding: 20px;
            }
            
            .stats-bar {
                flex-direction: column;
                align-items: flex-start;
            }
            
            #newSection {
                width: 100%;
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
            <h1>📚 Batch Section Update</h1>
            <p>Select students and move them to a new section/course</p>
        </div>
        
        <div style="text-align: center;">
                            <a href="dashboard.php?tab=students" class="submit-btn" style="display: inline-block; text-decoration: none; padding: 16px 30px; background: linear-gradient(135deg, #667eea, #764ba2); color: white; border-radius: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: 1px; box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);">
                                <i class="fas fa-eye"></i> Back to Dashboard
                            </a>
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
                        <label>Search</label>
                        <input type="text" id="searchInput" placeholder="Search by name, RFID, or ID...">
                    </div>
                </div>
                <div class="filter-actions">
                    <button class="btn btn-primary" onclick="loadStudents()">🔍 Apply Filters</button>
                    <button class="btn btn-secondary" onclick="resetFilters()">🔄 Reset</button>
                </div>
            </div>

            <div class="stats-bar" id="statsBar">
                <div class="stats-info">
                    📊 Total Students: <span id="totalStudents">0</span>
                </div>
                <div class="selected-info" id="selectedInfo">
                    ✓ Selected: <span id="selectedCount">0</span>
                </div>
            </div>

            <div class="table-container">
                 <table>
                    <thead>
                         <tr>
                            <th class="checkbox-col">
                                <input type="checkbox" id="selectAll" onchange="toggleSelectAll()">
                            </th>
                            <th>Student ID</th>
                            <th>RFID</th>
                            <th>Student Name</th>
                            <th>Course</th>
                            <th>Current Section</th>
                         </tr>
                    </thead>
                    <tbody id="studentsTableBody">
                         <tr>
                            <td colspan="6" class="loading">Loading students...</td>
                         </tr>
                    </tbody>
                 </table>
            </div>
            

            <div class="batch-update-form" id="batchUpdateForm">
                <h3>✏️ Batch Update Selected Students</h3>
                <div class="form-grid">
                    <div class="form-group">
                        <label>New Section *</label>
                        <select id="newSection">
                            <option value="">Select a section...</option>
                        </select>
                    </div>
                </div>
                <button class="btn btn-warning" onclick="batchUpdate()" id="updateBtn">
                    🚀 Update Selected Students
                </button>
            </div>
        </div>
    </div>

    
    <script src="js/advancement.js"></script>
</body>
</html>