<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../TCPDF-main/tcpdf.php'; // Updated line

use TCPDF as PDF;

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['export_type'])) {
    $export_type = $_POST['export_type'];
    $date_from = $_POST['date_from'] ?? null;
    $date_to = $_POST['date_to'] ?? null;
    $where = [];
    $params = [];

    if (!empty($date_from) && !empty($date_to)) {
        $where[] = "DATE(al.log_timestamp) BETWEEN ? AND ?";
        $params[] = $date_from;
        $params[] = $date_to;
    }

    $base_select = "SELECT CONCAT(f.first_name, ' ', IFNULL(f.middle_name, ''), ' ', f.last_name) AS faculty,
                           cs.course_code AS course,
                           cs.subject_code AS sub_code,
                           cs.subject_name,
                           cs.year_section AS yr_section,
                           cs.assigned_room AS room_assignment,
                           CASE WHEN cs.id IS NULL THEN 'N/A'
                                ELSE CONCAT(TIME_FORMAT(cs.start_time, '%h:%i %p'), ' - ', TIME_FORMAT(cs.end_time, '%h:%i %p'))
                           END AS schedule_time,
                           al.log_timestamp AS time_in,
                           al.status
                    FROM attendance_logs al
                    LEFT JOIN faculties f ON al.faculty_id = f.id
                    LEFT JOIN class_schedules cs ON al.schedule_id = cs.id";

    if ($export_type == 'faculty') {
        $faculty_name = $_POST['faculty_name'] ?? '';
        if ($faculty_name) {
            // Use LIKE for more flexible matching in case of extra spaces or formatting differences
            $where[] = "CONCAT(f.first_name, ' ', IFNULL(f.middle_name, ''), ' ', f.last_name) LIKE ?";
            $params[] = '%' . trim($faculty_name) . '%';

            $sql = $base_select;
            if ($where) {
                $sql .= " WHERE " . implode(" AND ", $where);
            }
            $sql .= " ORDER BY al.log_timestamp DESC";

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Debug: Log the query and parameters for troubleshooting
            error_log("Faculty Query: " . $sql);
            error_log("Faculty Params: " . print_r($params, true));
            error_log("Faculty Records Count: " . count($records));
            
            // Additional debug: Check if there are any attendance logs at all
            $debug_sql = "SELECT COUNT(*) as total_logs FROM attendance_logs";
            $debug_stmt = $pdo->query($debug_sql);
            $total_logs = $debug_stmt->fetch()['total_logs'];
            error_log("Total attendance logs in database: " . $total_logs);
            
            // Check if there are any faculties
            $debug_sql2 = "SELECT COUNT(*) as total_faculties FROM faculties";
            $debug_stmt2 = $pdo->query($debug_sql2);
            $total_faculties = $debug_stmt2->fetch()['total_faculties'];
            error_log("Total faculties in database: " . $total_faculties);
            
            // If no records found, try a simpler query without date filters
            if (empty($records) && !empty($date_from) && !empty($date_to)) {
                error_log("No records found with date filters, trying without date filters...");
                $simple_where = ["CONCAT(f.first_name, ' ', IFNULL(f.middle_name, ''), ' ', f.last_name) LIKE ?"];
                $simple_params = ['%' . trim($faculty_name) . '%'];

                $simple_sql = $base_select . " WHERE " . implode(" AND ", $simple_where) . " ORDER BY al.log_timestamp DESC";

                $simple_stmt = $pdo->prepare($simple_sql);
                $simple_stmt->execute($simple_params);
                $simple_records = $simple_stmt->fetchAll(PDO::FETCH_ASSOC);
                error_log("Simple query records count: " . count($simple_records));
                
                if (!empty($simple_records)) {
                    $records = $simple_records;
                }
            }

            generatePDF($records, 'Faculty Attendance Report for ' . $faculty_name, $faculty_name);
        }
    } else if ($export_type == 'department') {
        $course_name = $_POST['course_name'] ?? '';
        if ($course_name) {
            $where[] = "cs.course_code = ?";
            $params[] = $course_name;

            $sql = $base_select;
            if ($where) {
                $sql .= " WHERE " . implode(" AND ", $where);
            }
            $sql .= " ORDER BY al.log_timestamp DESC";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Debug: Log the query and parameters for troubleshooting
            error_log("Department Query: " . $sql);
            error_log("Department Params: " . print_r($params, true));
            error_log("Department Records Count: " . count($records));
            
            // If no records found, try a simpler query without date filters
            if (empty($records) && !empty($date_from) && !empty($date_to)) {
                error_log("No department records found with date filters, trying without date filters...");
                $simple_where = ["cs.course_code = ?"];
                $simple_params = [$course_name];
                
                $simple_sql = $base_select . " WHERE " . implode(" AND ", $simple_where) . " ORDER BY al.log_timestamp DESC";
                
                $simple_stmt = $pdo->prepare($simple_sql);
                $simple_stmt->execute($simple_params);
                $simple_records = $simple_stmt->fetchAll(PDO::FETCH_ASSOC);
                error_log("Simple department query records count: " . count($simple_records));
                
                if (!empty($simple_records)) {
                    $records = $simple_records;
                }
            }

            generatePDF($records, 'Department Attendance Report for ' . $course_name, $course_name);
        }
    } else if ($export_type == 'all_departments') {
        $sql = $base_select;
        if ($where) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }
        $sql .= " ORDER BY cs.course_code ASC, al.log_timestamp DESC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

        generatePDF($records, 'All Departments Attendance Report', 'All Departments');
    }
}

function generatePDF($records, $title, $filter_name = '') {
    $pdf = new PDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);

    // Set document information
    $pdf->SetCreator('CEC AttendEase System');
    $pdf->SetAuthor('CEC AttendEase');
    $pdf->SetTitle($title);
    $pdf->SetSubject('Faculty Attendance Report');
    $pdf->SetKeywords('attendance, faculty, report, CEC');

    // Disable TCPDF's built-in header
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(true);
    
    // Set header and footer fonts
    $pdf->setHeaderFont(Array(PDF_FONT_NAME_MAIN, '', PDF_FONT_SIZE_MAIN));
    $pdf->setFooterFont(Array(PDF_FONT_NAME_DATA, '', PDF_FONT_SIZE_DATA));
    
    // Set default monospaced font
    $pdf->SetDefaultMonospacedFont(PDF_FONT_MONOSPACED);
    
    // Set margins (no header margin since header is disabled)
    $pdf->SetMargins(15, 20, 15);
    $pdf->SetHeaderMargin(0);
    $pdf->SetFooterMargin(10);
    
    // Set auto page breaks
    $pdf->SetAutoPageBreak(TRUE, 25);
    
    // Set image scale factor
    $pdf->setImageScale(PDF_IMAGE_SCALE_RATIO);
    
    // Enable local file access for images
    $pdf->setAllowLocalFiles(true);
    
    // Add a page
    $pdf->AddPage('P');
    
    // Set font
    $pdf->SetFont('helvetica', '', 9);

    // Generate report content
    $html = generateReportHTML($records, $title, $filter_name);
    
    // Write HTML content
    $pdf->writeHTML($html, true, false, true, false, '');

    // Generate filename
    $filename = 'CEC_Attendance_Report_' . $filter_name . '_' . date('Y-m-d_H-i-s') . '.pdf';
    $pdf->Output($filename, 'I');
}

function generateReportHTML($records, $title, $filter_name) {
    $current_date = date('F d, Y');
    $current_time = date('h:i A');
    $total_records = count($records);
    
    // Get the full path to the logo and convert to base64 for TCPDF
    $logo_file = __DIR__ . '/header_logo.png';
    $logo_base64 = '';
    if (file_exists($logo_file)) {
        $image_data = file_get_contents($logo_file);
        $logo_base64 = 'data:image/png;base64,' . base64_encode($image_data);
    }
    
    // Count status statistics
    $status_counts = [
        'Present' => 0,
        'Late' => 0,
        'Absent' => 0
    ];
    
    foreach ($records as $record) {
        $status = strtolower(trim($record['status'] ?? ''));
        if ($status === 'on time' || $status === 'present') {
            $status_counts['Present']++;
        } elseif ($status === 'late') {
            $status_counts['Late']++;
        } elseif ($status === 'absent') {
            $status_counts['Absent']++;
        }
    }

    $html = '
    <style>
        .header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 0;
            padding-bottom: 0;
            border: none;
        }
        .header-table td {
            border: none;
        }
        .header-logo-cell {
            width: 80px;
            vertical-align: middle;
            padding-right: 8px;
            padding-top: 0;
            padding-bottom: 0;
        }
        .header-logo-cell img {
            width: 65px;
            height: 65px;
            display: block;
            margin: 0;
            padding: 0;
        }
        .header-separator-cell {
            width: 1px;
            vertical-align: middle;
            border-left: 1px solid #000;
            padding: 0 8px;
            height: 50px;
        }
        .header-text-cell {
            vertical-align: middle;
            text-align: center;
            padding-left: 8px;
            padding-right: 0;
            width: auto;
            font-family: "Times New Roman", Times, serif;
        }
        .header-text-line1 {
            font-family: "Times New Roman", Times, serif;
            font-size: 8pt;
            font-weight: normal;
            color: #000000;
            margin-bottom: 2px;
            margin-top: 0;
            line-height: 1.3;
            text-align: center;
            padding: 0;
        }
        .header-text-line2 {
            font-family: "Times New Roman", Times, serif;
            font-size: 11pt;
            font-weight: bold;
            color: #000000;
            margin-bottom: 2px;
            margin-top: 0;
            line-height: 1.3;
            text-transform: uppercase;
            text-align: center;
            padding: 0;
            letter-spacing: 0.3px;
        }
        .header-text-line3 {
            font-family: "Times New Roman", Times, serif;
            font-size: 9pt;
            font-weight: normal;
            color: #000000;
            margin-bottom: 0;
            margin-top: 0;
            line-height: 1.3;
            text-align: center;
            padding: 0;
        }
        .header-horizontal-line {
            width: 100%;
            border-bottom: 1px solid #000000;
            margin-top: 6px;
            margin-bottom: 8px;
            padding: 0;
            height: 0;
        }
        .report-title {
            font-size: 14px;
            font-weight: bold;
            color: #0066CC;
            margin-bottom: 5px;
            text-align: center;
            margin-top: 8px;
        }
        .report-subtitle {
            font-size: 12px;
            color: #6c757d;
            text-align: center;
        }
        .report-info {
            margin-bottom: 10px;
            font-size: 10px;
            color: #495057;
        }
        .table-header {
            background-color: #0066CC;
            color: #FFFFFF;
            font-weight: bold;
            font-size: 9px;
            text-align: center;
        }
        .table-cell {
            font-size: 8px;
            padding: 3px 4px;
            border: 1px solid #dee2e6;
        }
        /* Improve alignment for data columns */
        tbody tr td:nth-child(2),
        tbody tr td:nth-child(3),
        tbody tr td:nth-child(4),
        tbody tr td:nth-child(5),
        tbody tr td:nth-child(7),
        tbody tr td:nth-child(8) {
            text-align: center;
        }
        table.report-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-bottom: 8px;
        }
        /* Column widths (apply to both th and td) */
        .col-faculty { width: 18%; }
        .col-course { width: 10%; }
        .col-subcode { width: 10%; }
        .col-year { width: 8%; }
        .col-room { width: 8%; }
        .col-schedule { width: 18%; }
        .col-timein { width: 18%; }
        .col-status { width: 10%; }
        .status-on-time {
            background-color: #d4edda;
            color: #155724;
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 7px;
            font-weight: bold;
        }
        .status-present {
            background-color: #d4edda;
            color: #155724;
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 7px;
            font-weight: bold;
        }
        .status-late {
            background-color: #fff3cd;
            color: #856404;
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 7px;
            font-weight: bold;
        }
        .status-absent {
            background-color: #f8d7da;
            color: #721c24;
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 7px;
            font-weight: bold;
        }
        .status-other {
            background-color: #d1ecf1;
            color: #0c5460;
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 7px;
            font-weight: bold;
        }
        .footer-info {
            margin-top: 20px;
            font-size: 8px;
            color: #6c757d;
            text-align: center;
            border-top: 1px solid #dee2e6;
            padding-top: 10px;
        }
        .summary-inline {
            margin-top: 30px;
            padding-top: 6px;
            border-top: 1px solid #dee2e6;
            font-size: 12px;
            color: #212529;
        }
        .summary-spacer { height: 14px; }
    </style>

    <table class="header-table" cellpadding="0" cellspacing="0">
        <tr>
            <td class="header-logo-cell">
                ' . ($logo_base64 ? '<img src="' . $logo_base64 . '" alt="PSU Logo">' : '') . '
            </td>
            <td class="header-separator-cell"></td>
            <td class="header-text-cell">
                <div class="header-text-line1">Republic of the Philippines</div>
                <div class="header-text-line2">PARTIDO STATE UNIVERSITY</div>
                <div class="header-text-line3">Camarines Sur</div>
            </td>
        </tr>
    </table>
    
    <div class="header-horizontal-line"></div>
    
    <div style="text-align: center; margin-top: 10px;">
        <div class="report-title">' . htmlspecialchars($title) . '</div>
        <div class="report-subtitle">Generated on ' . $current_date . ' at ' . $current_time . '</div>
    </div>

    <div class="report-info">
        <strong>Report Period:</strong> ' . ($_POST['date_from'] ?? 'All Time') . ' to ' . ($_POST['date_to'] ?? 'Present') . '<br>
        <strong>Total Records:</strong> ' . $total_records . '
    </div>

    <table class="report-table" cellpadding="0" cellspacing="0">
        <thead>
            <tr class="table-header">
                <th class="table-cell col-faculty">Faculty Name</th>
                <th class="table-cell col-course">Course</th>
                <th class="table-cell col-subcode">Subject Code</th>
                <th class="table-cell col-year">Year/Section</th>
                <th class="table-cell col-room">Room</th>
                <th class="table-cell col-schedule">Schedule</th>
                <th class="table-cell col-timein">Time In</th>
                <th class="table-cell col-status">Status</th>
            </tr>
        </thead>
        <tbody>';

    if (empty($records)) {
        $html .= '
            <tr>
                <td colspan="8" class="table-cell" style="text-align: center; color: #6c757d; font-style: italic;">
                    No attendance records found for the selected criteria.
                </td>
            </tr>';
    } else {
        foreach ($records as $row) {
            $status_class = 'status-other';
            $status = strtolower(trim($row['status'] ?? ''));
            if ($status === 'on time' || $status === 'present') {
                $status_class = 'status-present';
            } elseif ($status === 'late') {
                $status_class = 'status-late';
            } elseif ($status === 'absent') {
                $status_class = 'status-absent';
            }

            $time_in = '';
            if (!empty($row['time_in'])) {
                $time_in = date('M d, Y h:i A', strtotime($row['time_in']));
            }

            $html .= '
            <tr>
                <td class="table-cell col-faculty" style="text-align:left;">' . htmlspecialchars($row['faculty'] ?? 'N/A') . '</td>
                <td class="table-cell col-course">' . htmlspecialchars($row['course'] ?? 'N/A') . '</td>
                <td class="table-cell col-subcode">' . htmlspecialchars($row['sub_code'] ?? 'N/A') . '</td>
                <td class="table-cell col-year">' . htmlspecialchars($row['yr_section'] ?? 'N/A') . '</td>
                <td class="table-cell col-room">' . htmlspecialchars($row['room_assignment'] ?? 'N/A') . '</td>
                <td class="table-cell col-schedule" style="text-align:left;">' . htmlspecialchars($row['schedule_time'] ?? 'N/A') . '</td>
                <td class="table-cell col-timein">' . $time_in . '</td>
                <td class="table-cell col-status" style="text-align: center;">
                    <span class="' . $status_class . '">' . htmlspecialchars($row['status'] ?? 'N/A') . '</span>
                </td>
            </tr>';
        }
    }

    $html .= '
        </tbody>
    </table>
    <div class="summary-spacer"></div>

    <div class="summary-inline"><strong>Summary:</strong> Present ' . $status_counts['Present'] . ' | Late ' . $status_counts['Late'] . ' | Absent ' . $status_counts['Absent'] . '</div>

    <div class="footer-info">
        <strong>CEC AttendEase System</strong><br>
        This report was generated automatically by the CEC Faculty Attendance Monitoring System.<br>
        For questions or concerns, please contact the system administrator.
    </div>';

    return $html;
}
?>