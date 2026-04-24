<?php
/**
 * Generate PDF for Student Fines
 */
require_once 'logic/auth.php';
require_once 'logic/attendance.php';
require_once 'database.php';

// Check if user is logged in
requireLogin();

// Get student ID from URL parameter
$student_id = $_GET['id'] ?? '';

if (empty($student_id)) {
    die('Student ID is required');
}

// Get student fines data (now returns all events)
$fines = getStudentFines($student_id);
$summary = getStudentFinesSummary($student_id);
$totalEvents = getTotalEvents();

// Get student name from database
$student_name = '';
$stmt = $conn->prepare("SELECT snames FROM rfid_tb WHERE id = ?");
$stmt->bind_param("s", $student_id);
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $student_name = $row['snames'];
}
$stmt->close();

// Count present and absent
$present_count = 0;
$absent_count = 0;
foreach ($fines as $fine) {
    if ($fine['status'] === 'present') {
        $present_count++;
    } else {
        $absent_count++;
    }
}

// Require TCPDF library - check if it exists
$tcpdf_path = __DIR__ . '/tcpdf/tcpdf.php';
if (!file_exists($tcpdf_path)) {
    // Fallback to HTML to PDF conversion using browser print
    generateHTMLPDF($student_id, $student_name, $fines, $summary, $totalEvents, $present_count, $absent_count);
    exit;
}

require_once $tcpdf_path;

// Create PDF
class MYPDF extends TCPDF {
    public function Header() {
        $this->SetFont('helvetica', 'B', 16);
        $this->Cell(0, 10, 'ITSO ACTIVITIES ATTENDANCE AND FINES MANAGEMENT SYSTEM', 0, 1, 'C');
        $this->Ln(5);
    }
    
    public function Footer() {
        $this->SetY(-15);
        $this->SetFont('helvetica', 'I', 8);
        $this->Cell(0, 10, 'Page ' . $this->getAliasNumPage() . '/' . $this->getAliasNbPages(), 0, 0, 'C');
    }
}

$pdf = new MYPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
$pdf->SetCreator('ITSO System');
$pdf->SetAuthor('ITSO');
$pdf->SetTitle('Student Fines - ' . $student_name);
$pdf->AddPage();

// Set font for content
$pdf->SetFont('helvetica', '', 11);

// Student Info Summary Box
$html = '
<div style="border: 1px solid #e2e8f0; border-radius: 8px; padding: 15px; margin-bottom: 20px; background-color: #f8fafc;">
    <table cellpadding="5" style="width: 100%;">
        <tr>
            <td style="width: 25%;"><strong>Student Name:</strong></td>
            <td style="width: 25%;">' . htmlspecialchars($student_name) . '</td>
            <td style="width: 25%;"><strong>Total Events:</strong></td>
            <td style="width: 25%;">' . $totalEvents . '</td>
        </tr>
        <tr>
            <td><strong>Student ID:</strong></td>
            <td>' . htmlspecialchars($student_id) . '</td>
            <td><strong>Total Fines:</strong></td>
            <td>₱' . number_format((float)($summary['total_fines'] ?? 0), 2) . '</td>
        </tr>
        <tr>
            <td><strong>Present:</strong></td>
            <td><span style="color: #48bb78;">' . $present_count . '</span></td>
            <td><strong>Absent:</strong></td>
            <td><span style="color: #f56565;">' . $absent_count . '</span></td>
        </tr>
    </table>
</div>';

$pdf->writeHTML($html, true, false, true, false, '');

// Table header
$html = '<table border="1" cellpadding="8" style="border-collapse: collapse; width: 100%;">
    <thead>
        <tr style="background-color: #667eea; color: white; font-weight: bold;">
            <th style="width: 50%; text-align: left;">EVENT NAME</th>
            <th style="width: 25%; text-align: center;">EVENT DATE</th>
            <th style="width: 25%; text-align: right;">FINES</th>
        </tr>
    </thead>
    <tbody>';

if (empty($fines)) {
    $html .= '<tr>
        <td colspan="3" style="text-align: center;">No events found</td>
    </tr>';
} else {
    foreach ($fines as $fine) {
        $formattedDate = !empty($fine['event_date']) ? date('m/d/Y', strtotime($fine['event_date'])) : '-';
        $eventName = !empty($fine['event_name']) ? $fine['event_name'] : '-';
        $status = $fine['status'] ?? 'absent';
        $fineAmount = '₱' . number_format((float)($fine['fine'] ?? 0), 2);
        
        // Add status indicator
        $statusText = $status === 'present' 
            ? '<span style="color: #48bb78;">[PRESENT]</span>' 
            : '<span style="color: #f56565;">[ABSENT]</span>';
        
        $html .= '<tr>
            <td style="text-align: left;">' . htmlspecialchars($eventName) . '<br><span style="font-size: 9px;">' . $statusText . '</span></td>
            <td style="text-align: center;">' . $formattedDate . '</td>
            <td style="text-align: right; ' . ($status === 'absent' ? 'color: #f56565; font-weight: bold;' : '') . '">' . $fineAmount . '</td>
        </tr>';
    }
}

$html .= '</tbody></table>';

// Print date
$html .= '<p style="margin-top: 20px; text-align: right; font-size: 10px;">Generated on: ' . date('F j, Y g:i A') . '</p>';

$pdf->writeHTML($html, true, false, true, false, '');

// Close database connection
$conn->close();

// Output PDF
$pdf->Output('fines_' . $student_id . '.pdf', 'I');

/**
 * Fallback HTML PDF generation (opens print dialog)
 */
function generateHTMLPDF($student_id, $student_name, $fines, $summary, $totalEvents, $present_count, $absent_count) {
    ?>
<!DOCTYPE html>
<html>
<head>
    <title>Student Fines - <?php echo htmlspecialchars($student_name); ?></title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 20px;
        }
        
        h2 {
            text-align: center;
            font-size: 18px;
            margin-bottom: 20px;
            color: #333;
        }
        
        .summary-box {
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
            background-color: #f8fafc;
        }
        
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
        }
        
        .summary-item {
            font-size: 14px;
        }
        
        .summary-label {
            font-size: 12px;
            color: #718096;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 5px;
        }
        
        .summary-value {
            font-size: 16px;
            font-weight: 600;
            color: #2d3748;
        }
        
        .summary-value.present {
            color: #48bb78;
        }
        
        .summary-value.absent {
            color: #f56565;
        }
        
        .summary-value.total-fines {
            color: #f56565;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }
        
        th, td {
            border: 1px solid #000;
            padding: 8px;
        }
        
        th {
            background-color: #667eea;
            color: white;
            font-weight: bold;
        }
        
        .text-left {
            text-align: left;
        }
        
        .text-center {
            text-align: center;
        }
        
        .text-right {
            text-align: right;
        }
        
        .status-present {
            color: #48bb78;
            font-size: 11px;
            font-weight: 600;
        }
        
        .status-absent {
            color: #f56565;
            font-size: 11px;
            font-weight: 600;
        }
        
        .fine-absent {
            color: #f56565;
            font-weight: 600;
        }
        
        .generated-date {
            text-align: right;
            font-size: 12px;
            color: #666;
            margin-top: 20px;
        }
        
        @media print {
            body {
                margin: 0.5in;
            }
            .no-print {
                display: none;
            }
            th {
                background-color: #667eea !important;
                color: white !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
        
        .print-btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 12px 24px;
            border: none;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            margin-bottom: 20px;
        }
        
        .print-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }
    </style>
</head>
<body>
    <div style="text-align: center; margin-bottom: 20px;" class="no-print">
        <button class="print-btn" onclick="window.print()">
            <i class="fas fa-print"></i> Print / Save as PDF
        </button>
    </div>
    
    <h2>ITSO ACTIVITIES ATTENDANCE AND FINES MANAGEMENT SYSTEM</h2>
    
    <!-- Student Info Summary -->
    <div class="summary-box">
        <div class="summary-grid">
            <div class="summary-item">
                <div class="summary-label">Student Name</div>
                <div class="summary-value"><?php echo htmlspecialchars($student_name); ?></div>
            </div>
            <div class="summary-item">
                <div class="summary-label">Student ID</div>
                <div class="summary-value"><?php echo htmlspecialchars($student_id); ?></div>
            </div>
            <div class="summary-item">
                <div class="summary-label">Present / Absent</div>
                <div>
                    <span class="summary-value present"><?php echo $present_count; ?></span>
                    <span style="margin: 0 5px;">/</span>
                    <span class="summary-value absent"><?php echo $absent_count; ?></span>
                </div>
            </div>
            <div class="summary-item">
                <div class="summary-label">Total Fines</div>
                <div class="summary-value total-fines">₱<?php echo number_format((float)($summary['total_fines'] ?? 0), 2); ?></div>
            </div>
        </div>
    </div>
    
    <!-- Fines Table -->
    <table>
        <thead>
            <tr>
                <th style="width: 50%; text-align: left;">EVENT NAME</th>
                <th style="width: 25%; text-align: center;">EVENT DATE</th>
                <th style="width: 25%; text-align: right;">FINES</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($fines)): ?>
            <tr>
                <td colspan="3" style="text-align: center;">No events found</td>
            </tr>
            <?php else: ?>
                <?php foreach ($fines as $fine): ?>
                    <?php 
                    $formattedDate = !empty($fine['event_date']) ? date('m/d/Y', strtotime($fine['event_date'])) : '-';
                    $eventName = !empty($fine['event_name']) ? $fine['event_name'] : '-';
                    $status = $fine['status'] ?? 'absent';
                    $fineAmount = '₱' . number_format((float)($fine['fine'] ?? 0), 2);
                    $statusClass = $status === 'present' ? 'status-present' : 'status-absent';
                    $fineClass = $status === 'absent' ? 'fine-absent' : '';
                    ?>
                    <tr>
                        <td style="text-align: left;">
                            <?php echo htmlspecialchars($eventName); ?>
                            <div class="<?php echo $statusClass; ?>">
                                <?php echo strtoupper($status); ?>
                            </div>
                        </td>
                        <td style="text-align: center;"><?php echo $formattedDate; ?></td>
                        <td style="text-align: right; <?php echo $fineClass; ?>">
                            <?php echo $fineAmount; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
    
    <p class="generated-date">Generated on: <?php echo date('F j, Y g:i A'); ?></p>
</body>
</html>
    <?php
}
?>