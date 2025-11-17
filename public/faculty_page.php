<?php
/**
 * CEC RFID Attendance Management System - Faculty Dashboard with Popup Manual Attendance Form
 * Functional version: inserts data into mannual_attendance table.
 */

require_once __DIR__ . '/../includes/db.php'; 
session_start();

// Set Philippines timezone
date_default_timezone_set('Asia/Manila');

// Session Check
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: login.php'); 
    exit;
}
// Restrict access to Faculty role only
if ($_SESSION['user_role'] !== 'Faculty') {
    header('Location: unauthorized.php'); // redirect unauthorized users
    exit;
}

// Get user info
$user_name = $_SESSION['user_name'] ?? 'User';
$user_role = $_SESSION['user_role'] ?? 'Role Undefined';
$user_id = $_SESSION['user_id'] ?? null;

// Initialize message
$message = "";
$flashMessage = null;
if (isset($_SESSION['faculty_flash'])) {
    $message = $_SESSION['faculty_flash'];
    unset($_SESSION['faculty_flash']);
}
$manual_pending_logs = [];
$manual_validated_logs = [];
$faculty_employee_id = null;

// Get faculty_id for the logged-in user
$faculty_id = null;
$schedules = [];
if ($user_id) {
    try {
        // First, get the user's name from users table
        $stmt_user = $pdo->prepare("SELECT name FROM users WHERE id = ? AND role = 'Faculty'");
        $stmt_user->execute([$user_id]);
        $user_data = $stmt_user->fetch(PDO::FETCH_ASSOC);
        
        if ($user_data && !empty($user_data['name'])) {
            // Debug: Log the user name we're trying to match
            error_log("Trying to match user name: " . $user_data['name']);
            
            // Then find the faculty_id in faculties table by matching the name
            // Try to match by full name first, then by first and last name parts
            $stmt_faculty = $pdo->prepare("
                SELECT id, first_name, last_name, middle_name, employee_id FROM faculties 
                WHERE CONCAT(first_name, ' ', last_name) = ? 
                   OR CONCAT(first_name, ' ', IFNULL(middle_name, ''), ' ', last_name) = ?
            ");
            $stmt_faculty->execute([$user_data['name'], $user_data['name']]);
            $faculty_data = $stmt_faculty->fetch(PDO::FETCH_ASSOC);
            
            // Debug: Log the faculty data found
            if ($faculty_data) {
                error_log("Found faculty: " . print_r($faculty_data, true));
                $faculty_id = $faculty_data['id'];
                $faculty_employee_id = $faculty_data['employee_id'] ?? null;
                
                // Fetch schedules for this faculty for TODAY only
                $today = date('l'); // Monday, Tuesday, ...
                $stmt = $pdo->prepare("
                    SELECT 
                        cs.id,
                        cs.subject_code,
                        cs.subject_name,
                        cs.sub_code,
                        cs.course_code,
                        cs.year_section,
                        cs.assigned_room,
                        cs.day_of_week,
                        cs.start_time,
                        cs.end_time
                    FROM class_schedules cs
                    WHERE cs.faculty_id = ? AND cs.day_of_week = ?
                    ORDER BY cs.start_time
                ");
                $stmt->execute([$faculty_id, $today]);
                $schedules = $stmt->fetchAll(PDO::FETCH_ASSOC);
                if ($schedules) {
                    $schedules = array_map(function ($row) {
                        $fallbackCode = $row['sub_code'] ?? null;
                        $row['subject_code'] = $row['subject_code'] ?: $fallbackCode;
                        $row['subject_name'] = $row['subject_name'] ?: ($row['subject_code'] ?: $fallbackCode ?: 'N/A');
                        $row['course_code'] = $row['course_code'] ?: 'N/A';
                        return $row;
                    }, $schedules);
                }

                // Fetch pending manual attendance submissions (awaiting validation)
                if ($faculty_employee_id) {
                    try {
                        $stmt_pending = $pdo->prepare("
                            SELECT id, course, sub_code, yr_section, assigned_room, attendance_timestamp, excuse_message
                            FROM mannual_attendance
                            WHERE employee_id = ?
                            ORDER BY attendance_timestamp DESC
                            LIMIT 20
                        ");
                        $stmt_pending->execute([$faculty_employee_id]);
                        $manual_pending_logs = $stmt_pending->fetchAll(PDO::FETCH_ASSOC);
                    } catch (PDOException $e) {
                        error_log('Error fetching pending manual attendance logs: ' . $e->getMessage());
                    }
                }

                // Fetch validated manual attendance history
                try {
                    $stmt_validated = $pdo->prepare("
                        SELECT al.id, al.log_timestamp, al.status, al.schedule_id,
                               cs.subject_code, cs.subject_name, cs.sub_code, cs.course_code, cs.year_section, cs.assigned_room
                        FROM attendance_logs al
                        LEFT JOIN class_schedules cs ON al.schedule_id = cs.id
                        WHERE al.faculty_id = ? AND al.log_type = 'Manual'
                        ORDER BY al.log_timestamp DESC
                        LIMIT 20
                    ");
                    $stmt_validated->execute([$faculty_id]);
                    $manual_validated_logs = $stmt_validated->fetchAll(PDO::FETCH_ASSOC);
                } catch (PDOException $e) {
                    error_log('Error fetching validated manual attendance logs: ' . $e->getMessage());
                }

                // Remove any pending entries that have already been validated (safety net)
                if (!empty($manual_pending_logs) && !empty($manual_validated_logs)) {
                    $validatedLookup = [];
                    foreach ($manual_validated_logs as $validatedRow) {
                        if (!empty($validatedRow['log_timestamp'])) {
                            $validatedLookup[$validatedRow['log_timestamp']] = true;
                        }
                    }
                    $manual_pending_logs = array_values(array_filter($manual_pending_logs, function ($pendingRow) use ($validatedLookup) {
                        $timestamp = $pendingRow['attendance_timestamp'] ?? null;
                        if (!$timestamp) {
                            return true;
                        }
                        return !isset($validatedLookup[$timestamp]);
                    }));
                }
            } else {
                error_log("No faculty found matching name: " . $user_data['name']);
            }
        }
    } catch (PDOException $e) {
        error_log("Error fetching faculty_id: " . $e->getMessage());
    }
}

// ✅ Handle Manual Attendance Form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['schedule_id'])) {
    $schedule_id = trim($_POST['schedule_id']);
    $excuse_message = trim($_POST['excuse_message'] ?? '');
    $attendance_timestamp = date('Y-m-d H:i:s'); // Uses Philippines timezone (Asia/Manila)

    // ✅ Handle selfie upload
    $selfie_path = null;
    if (isset($_FILES['selfie']) && $_FILES['selfie']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = __DIR__ . '/uploads/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);

        $filename = time() . '_' . preg_replace("/[^a-zA-Z0-9.]/", "_", $_FILES['selfie']['name']);
        $target_file = $upload_dir . $filename;

        if (move_uploaded_file($_FILES['selfie']['tmp_name'], $target_file)) {
            $selfie_path = 'uploads/' . $filename;
        } else {
            $message = '<div class="alert alert-danger mt-3">❌ Failed to upload selfie image.</div>';
        }
    }

    // ✅ Get schedule details and faculty info
    if (!empty($schedule_id) && $faculty_id) {
        try {
            // Get schedule details
            $stmt_schedule = $pdo->prepare("
                SELECT 
                    cs.*,
                    f.first_name,
                    f.middle_name,
                    f.last_name,
                    f.employee_id
                FROM class_schedules cs
                JOIN faculties f ON cs.faculty_id = f.id
                WHERE cs.id = ? AND cs.faculty_id = ?
            ");
            $stmt_schedule->execute([$schedule_id, $faculty_id]);
            $schedule_data = $stmt_schedule->fetch(PDO::FETCH_ASSOC);

            if ($schedule_data) {
                $fallbackCode = $schedule_data['sub_code'] ?? null;
                $schedule_data['subject_code'] = $schedule_data['subject_code'] ?: $fallbackCode;
                $schedule_data['subject_name'] = $schedule_data['subject_name'] ?: ($schedule_data['subject_code'] ?: $fallbackCode ?: 'N/A');
                $schedule_data['course_code'] = $schedule_data['course_code'] ?: 'N/A';
                $canSubmit = true;
                try {
                    $dupPendingStmt = $pdo->prepare("SELECT COUNT(*) FROM mannual_attendance WHERE employee_id = ? AND sub_code = ? AND DATE(attendance_timestamp) = CURDATE()");
                    $dupPendingStmt->execute([
                        $schedule_data['employee_id'],
                        $schedule_data['subject_code']
                    ]);
                    $hasPendingToday = (int)$dupPendingStmt->fetchColumn() > 0;

                    $dupValidatedStmt = $pdo->prepare("SELECT COUNT(*) FROM attendance_logs WHERE faculty_id = ? AND schedule_id = ? AND DATE(log_timestamp) = CURDATE() AND log_type = 'Manual'");
                    $dupValidatedStmt->execute([
                        $faculty_id,
                        $schedule_id
                    ]);
                    $hasValidatedToday = (int)$dupValidatedStmt->fetchColumn() > 0;

                    if ($hasPendingToday || $hasValidatedToday) {
                        $flashMessage = '<div class="alert alert-warning mt-3">\n                                <i class="fas fa-exclamation-triangle me-2"></i> You have already submitted a manual attendance request for <strong>'
                                . htmlspecialchars($schedule_data['subject_code'] . ' - ' . $schedule_data['subject_name']) . "</strong> today.\n                                <br>Please wait for validation or contact the course secretary if you need assistance.\n                            </div>";
                        $canSubmit = false;
                    }
                } catch (PDOException $dupEx) {
                    error_log('Duplicate submission check failed: ' . $dupEx->getMessage());
                }

                if ($canSubmit) {
                    // Validate day and time: must be today and within schedule time window
                    $today = date('l');
                    if ($schedule_data['day_of_week'] !== $today) {
                        $flashMessage = '<div class="alert alert-danger mt-3">❌ Invalid selection: The selected schedule is not for today.</div>';
                    } else {
                        $current_time = date('H:i:s');
                        if (!($current_time >= $schedule_data['start_time'] && $current_time <= $schedule_data['end_time'])) {
                            $flashMessage = '<div class="alert alert-danger mt-3">❌ Invalid selection: Current time does not match the selected schedule time window.</div>';
                        } else {
                    // Calculate attendance status based on 15-minute grace period
                    $grace_period_minutes = 15;
                    $late_time = date('H:i:s', strtotime($schedule_data['start_time']) + ($grace_period_minutes * 60));
                    $status = ($current_time <= $late_time) ? 'Present' : 'Late';

                    // Insert into mannual_attendance with schedule data
                    $stmt = $pdo->prepare("
                        INSERT INTO mannual_attendance (
                            first_name, middle_name, last_name, employee_id,
                            course, sub_code, yr_section, assigned_room, current_room,
                            day_of_week, start_time, end_time, rfid_code, attendance_timestamp, selfie_path, excuse_message
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $schedule_data['first_name'], 
                        $schedule_data['middle_name'], 
                        $schedule_data['last_name'], 
                        $schedule_data['employee_id'],
                        $schedule_data['course_code'], 
                        $schedule_data['subject_code'], 
                        $schedule_data['year_section'] ?? 'N/A', // Provide default value if null
                        $schedule_data['assigned_room'], 
                        $schedule_data['assigned_room'], // current_room same as assigned_room
                        $schedule_data['day_of_week'], 
                        $schedule_data['start_time'], 
                        $schedule_data['end_time'], 
                        'MANUAL_' . $schedule_data['employee_id'] . '_' . time(), // Generate unique RFID code
                        $attendance_timestamp, 
                        $selfie_path,
                        $excuse_message
                    ]);

                    $flashMessage = '<div class="alert alert-success alert-dismissible fade show mt-3 mb-4" role="alert">
                                    <i class="fas fa-check-circle me-2"></i> Manual attendance successfully submitted for 
                                    <strong>' . htmlspecialchars($schedule_data['subject_code'] . ' - ' . $schedule_data['subject_name']) . '</strong>.
                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                </div>';
                        }
                    }
                }
            } else {
                $flashMessage = '<div class="alert alert-danger mt-3">❌ Schedule not found or access denied.</div>';
            }
        } catch (PDOException $e) {
            $flashMessage = '<div class="alert alert-danger mt-3">Database Error: ' . htmlspecialchars($e->getMessage()) . '</div>';
        }
    } else {
        $flashMessage = '<div class="alert alert-danger mt-3">⚠️ Please select a valid schedule.</div>';
    }

    if ($flashMessage !== null) {
        $_SESSION['faculty_flash'] = $flashMessage;
        header('Location: faculty_page.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Faculty Dashboard | CEC AttendEase</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">

    <style>
    @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap');

    :root {
        --gold-yellow: #FFC107;
        --deep-black: #212529;
        --darker-gold: #ffb800;
        --header-color-dark: #CCA300;  
        --header-color-light: #FFD966; 
        --card-bg-light: #fff;
    }

    body {
        font-family: "Poppins", sans-serif;
        background: url('bg.jpg') no-repeat center center fixed;
        background-size: cover;
        color: var(--deep-black);
        min-height: 80vh;
        overflow-x: hidden;
        display: flex;
        flex-direction: column;
    }

     header {
        background: linear-gradient(90deg, #FACC2E 0%, #FFC000 50%, #FFD966 100%);
        padding: 15px 40px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        height: 80px;
        border-bottom: 5px solid #E6B800;
        box-shadow: 0 4px 10px rgba(0, 0, 0, 0.4);
        position: fixed;
        top: 0;
        width: 100%;
        z-index: 1030;
    }

    header .fw-bold {
        color: var(--deep-black) !important;
        text-shadow: 1px 1px 2px rgba(255, 255, 255, 0.7); 
    }

    .btn-history {
        background: var(--deep-black);
        color: var(--gold-yellow);
        border: none;
        font-weight: 600;
        padding: 8px 18px;
        border-radius: 12px;
        box-shadow: 0 4px 10px rgba(0,0,0,0.2);
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }

    /* Keep hover/active state visually consistent with the default button color */
    .btn-history:hover,
    .btn-history:active {
        background: var(--deep-black);
        color: var(--gold-yellow);
        transform: translateY(-2px);
        box-shadow: 0 6px 16px rgba(0,0,0,0.25);
        border: none;
    }

    .btn-history:focus {
        outline: none;
        box-shadow: 0 0 0 4px rgba(255, 193, 7, 0.35);
    }

    .user-profile-toggle {
        background: transparent;
        border: none;
        cursor: pointer;
        color: var(--deep-black);
        padding: 5px 10px;
        border-radius: 8px;
        transition: background-color 0.2s;
        display: flex;
        align-items: center;
        text-align: right;
    }

    .user-profile-toggle:hover {
        background-color: rgba(0, 0, 0, 0.1); 
    }

    .user-icon {
        font-size: 2rem; 
        margin-right: 10px;
        color: var(--deep-black) !important;
    }

    .user-info {
        line-height: 1.1;
    }
    
    .user-info .name-text {
        display: block;
        font-weight: 700;
        font-size: 1rem;
    }
    
    .user-info .role-badge {
        font-size: 0.7rem;
        font-weight: 500;
        background-color: var(--deep-black) !important;
        color: var(--header-color-light) !important;
        padding: 3px 8px;
    }

    main.main-content {
        padding-top: 100px;
        flex: 1;
        display: flex;
        align-items: center;
        justify-content: flex-start;
        padding-left: 6%;
        padding-right: 6%;
        text-align: start;
    }

    .hero-section {
        max-width: 800px;
        background: rgba(0, 0, 0, 0.8);
        padding: 40px;
        border-radius: 20px;
        color: #fff;
        box-shadow: 0 8px 30px rgba(0,0,0,0.3);
    }

    .hero-title {
        font-size: 3rem;
        font-weight: 800;
        line-height: 1.2;
    }

    .highlight-text {
        color: var(--darker-gold);
        background: linear-gradient(90deg, #e0e0e0ff 0%, #ffffffff 100%);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
    }

    .hero-description {
        font-size: 1.1rem;
        color: #f8f9fa;
        line-height: 1.6;
        margin-bottom: 2rem;
    }

    .btn-get-started {
        background-color: var(--darker-gold);
        color: var(--deep-black);
        font-weight: 700;
        padding: 12px 30px;
        border-radius: 50px;
        font-size: 1.1rem;
        transition: all 0.3s ease;
        display: inline-flex;
        align-items: center;
    }

    .btn-get-started:hover {
        background-color: var(--header-color-dark);
        color: white;
        transform: scale(1.05);
    }

    .modal-content {
        border-radius: 20px;
        border: 3px solid var(--darker-gold);
        box-shadow: 0 5px 20px rgba(0,0,0,0.2);
    }

    .modal-header {
        background-color: var(--gold-yellow);
        border-bottom: 3px solid var(--darker-gold);
    }

    /* =============================== */
    /* MOBILE RESPONSIVE DESIGN */
    /* =============================== */
    
    /* Mobile Header Adjustments */
    @media (max-width: 768px) {
        header {
            padding: 10px 20px;
            height: 70px;
        }
        
        header .d-flex {
            gap: 10px;
        }
        
        header img {
            height: 35px !important;
        }
        
        .user-profile-toggle {
            padding: 3px 8px;
        }
        
        .user-icon {
            font-size: 1.5rem;
        }
        
        .user-info .name-text {
            font-size: 0.9rem;
        }
        
        .user-info .role-badge {
            font-size: 0.6rem;
            padding: 2px 6px;
        }
    }

    @media (max-width: 576px) {
        header {
            padding: 8px 15px;
            height: 65px;
        }
        
        header img {
            height: 30px !important;
        }
        
        .user-icon {
            font-size: 1.3rem;
        }
        
        .user-info .name-text {
            font-size: 0.8rem;
        }
    }

    /* Mobile Main Content */
    @media (max-width: 768px) {
        main.main-content {
            padding-top: 80px;
            padding-left: 4%;
            padding-right: 4%;
        }
        
        .hero-section {
            max-width: 100%;
            padding: 30px 25px;
        }
        
        .hero-title {
            font-size: 2.2rem;
            line-height: 1.3;
        }
        
        .hero-description {
            font-size: 1rem;
            margin-bottom: 1.5rem;
        }
        
        .btn-get-started {
            padding: 10px 25px;
            font-size: 1rem;
        }
    }

    @media (max-width: 576px) {
        main.main-content {
            padding-top: 75px;
            padding-left: 3%;
            padding-right: 3%;
        }
        
        .hero-title {
            font-size: 1.8rem;
            line-height: 1.2;
        }
        
        .hero-description {
            font-size: 0.9rem;
            margin-bottom: 1.2rem;
        }
        
        .btn-get-started {
            padding: 8px 20px;
            font-size: 0.9rem;
            width: 100%;
            text-align: center;
        }
    }

    @media (max-width: 400px) {
        .hero-title {
            font-size: 1.6rem;
        }
        
        .hero-description {
            font-size: 0.85rem;
        }
    }

    /* Mobile Modal Responsiveness */
    @media (max-width: 768px) {
        .modal-dialog {
            margin: 10px;
            max-width: calc(100% - 20px);
        }
        
        .modal-content {
            border-radius: 15px;
        }
        
        .modal-header {
            padding: 15px 20px;
        }
        
        .modal-header .modal-title {
            font-size: 1.1rem;
        }
        
        .modal-body {
            padding: 20px;
        }
        
        .form-label {
            font-size: 0.9rem;
        }
        
        .form-select, .form-control {
            font-size: 0.9rem;
            padding: 10px 12px;
        }
        
        .btn-get-started {
            width: 100%;
            padding: 12px 20px;
            font-size: 0.9rem;
        }
    }

    @media (max-width: 576px) {
        .modal-dialog {
            margin: 5px;
            max-width: calc(100% - 10px);
        }
        
        .modal-header {
            padding: 12px 15px;
        }
        
        .modal-header .modal-title {
            font-size: 1rem;
        }
        
        .modal-body {
            padding: 15px;
        }
        
        .form-label {
            font-size: 0.85rem;
        }
        
        .form-select, .form-control {
            font-size: 0.85rem;
            padding: 8px 10px;
        }
        
        .btn-get-started {
            padding: 10px 15px;
            font-size: 0.85rem;
        }
        
        .alert {
            font-size: 0.8rem;
            padding: 8px 12px;
        }
    }

    /* Mobile Alert Messages */
    @media (max-width: 768px) {
        .alert {
            font-size: 0.9rem;
            padding: 10px 15px;
            margin-bottom: 15px;
        }
    }

    @media (max-width: 576px) {
        .alert {
            font-size: 0.8rem;
            padding: 8px 12px;
            margin-bottom: 12px;
        }
    }

    /* Mobile Dropdown Menu */
    @media (max-width: 768px) {
        .dropdown-menu {
            min-width: 200px;
            font-size: 0.9rem;
        }
        
        .dropdown-item {
            padding: 8px 16px;
        }
    }

    @media (max-width: 576px) {
        .dropdown-menu {
            min-width: 180px;
            font-size: 0.85rem;
        }
        
        .dropdown-item {
            padding: 6px 12px;
        }
    }

    /* Mobile Form Elements */
    @media (max-width: 768px) {
        .form-group {
            margin-bottom: 15px;
        }
        
        textarea.form-control {
            min-height: 80px;
        }
    }

    @media (max-width: 576px) {
        .form-group {
            margin-bottom: 12px;
        }
        
        textarea.form-control {
            min-height: 70px;
        }
    }

    /* Mobile Touch Targets */
    @media (max-width: 768px) {
        .btn, .form-control, .form-select {
            min-height: 44px;
        }
        
        .password-toggle {
            min-width: 44px;
            min-height: 44px;
        }
    }

    /* Landscape orientation for mobile */
    @media (max-height: 500px) and (orientation: landscape) {
        main.main-content {
            padding-top: 60px;
        }
        
        .hero-title {
            font-size: 1.8rem;
        }
        
        .hero-description {
            font-size: 0.9rem;
            margin-bottom: 1rem;
        }
        
        .btn-get-started {
            padding: 8px 20px;
            font-size: 0.9rem;
        }
    }

    /* Very small screens */
    @media (max-width: 320px) {
        header {
            padding: 5px 10px;
            height: 60px;
        }
        
        header img {
            height: 25px !important;
        }
        
        main.main-content {
            padding-top: 70px;
            padding-left: 2%;
            padding-right: 2%;
        }
        
        .hero-section {
            padding: 25px 20px;
        }
        
        .hero-title {
            font-size: 1.4rem;
        }
        
        .hero-description {
            font-size: 0.8rem;
        }
        
        .btn-get-started {
            padding: 6px 15px;
            font-size: 0.8rem;
        }
        
        .modal-dialog {
            margin: 2px;
            max-width: calc(100% - 4px);
        }
        
        .modal-header {
            padding: 8px 10px;
        }
        
        .modal-body {
            padding: 10px;
        }
    }
    </style>
</head>
<body>
<header>
    <div class="d-flex align-items-center gap-3">
        <img src="logo2.png" alt="Logo 2" style="height: 80px;">
        <div class="d-none d-sm-block fw-bold fs-5">CEC AttendEase</div>
    </div>

    <div class="d-flex align-items-center gap-3">
        <button class="btn btn-history" type="button" data-bs-toggle="offcanvas" data-bs-target="#manualHistoryOffcanvas" aria-controls="manualHistoryOffcanvas">
            <i class="fas fa-history me-2"></i> History
        </button>
        <div class="dropdown">
            <button class="user-profile-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="fas fa-user-circle user-icon"></i> 
                <div class="user-info d-none d-md-block">
                    <span class="name-text"><?= htmlspecialchars($user_name) ?></span>
                    <span class="badge role-badge"><?= htmlspecialchars($user_role) ?></span>
                </div>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="faculty_settings.php"><i class="fas fa-cog me-2"></i> Settings / Profile</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item text-danger" href="login.php"><i class="fas fa-sign-out-alt me-2"></i> Logout</a></li>
            </ul>
        </div>
    </div>
</header>

<main class="main-content">
    <div class="hero-section">
        <h1 class="hero-title mb-4">
            <span class="highlight-text">Manual Attendance</span> Entry
        </h1>
        <p class="hero-description">
            Record attendance seamlessly with our alternative logging feature. 
            This manual entry ensures accurate tracking even when RFID devices are unavailable, 
            allowing authorized faculty to maintain verified and transparent attendance records anytime.
        </p>
        <button class="btn btn-get-started" data-bs-toggle="modal" data-bs-target="#manualAttendanceModal">
            <i class="fas fa-pencil-alt me-2"></i> Open Manual Log Form
        </button>
        <?= $message ?>
    </div>

</main>

<!-- ✅ Manual Attendance Modal -->
<div class="modal fade" id="manualAttendanceModal" tabindex="-1" aria-labelledby="manualAttendanceModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" style="max-width: 40%;">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="manualAttendanceModalLabel">
            <i class="fas fa-keyboard me-2"></i> Manual Attendance Form
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        <form method="POST" enctype="multipart/form-data">
          <!-- Updated simplified form for faculty -->
          <div class="mb-3">
              <label class="form-label fw-semibold"><i class="fas fa-calendar-alt me-2"></i>Select Your Class Schedule</label>
              <select name="schedule_id" class="form-select" required>
                  <option value="">-- Select Schedule --</option>
                  <?php
                  if ($faculty_id && !empty($schedules)) {
                      foreach ($schedules as $sched) {
                          echo '<option value="'.$sched['id'].'">'.
                          htmlspecialchars("{$sched['subject_code']} - {$sched['subject_name']} | {$sched['course_code']} | {$sched['year_section']} | {$sched['day_of_week']} | {$sched['assigned_room']} | " . date('h:i A', strtotime($sched['start_time'])) . " - " . date('h:i A', strtotime($sched['end_time'])))
                          .'</option>';
                      }
                  } elseif ($faculty_id && empty($schedules)) {
                      echo '<option value="" disabled>No schedules found for this faculty</option>';
                  } else {
                      echo '<option value="" disabled>Faculty profile not found. Please contact administrator.</option>';
                  }
                  ?>
              </select>
              <?php if (!$faculty_id): ?>
                  <div class="alert alert-warning mt-2">
                      <i class="fas fa-exclamation-triangle me-2"></i>
                      Your faculty profile is not linked to your account. Please contact the administrator to set up your class schedules.
                  </div>
              <?php elseif ($faculty_id && empty($schedules)): ?>
                  <div class="alert alert-info mt-2">
                      <i class="fas fa-info-circle me-2"></i>
                      No class schedules found. Please contact the administrator to add your class schedules.
                  </div>
              <?php endif; ?>
          </div>

          <div class="mb-3">
              <label class="form-label fw-semibold">Upload Selfie / Photo Proof</label>
              <input type="file" name="selfie" accept="image/*" class="form-control" required>
          </div>

          <div class="mb-3">
              <label class="form-label fw-semibold">Message / Excuse (Optional)</label>
              <textarea name="excuse_message" class="form-control" rows="3" placeholder="Optional reason or notes..."></textarea>
          </div>

          <div class="text-center mt-4">
              <button type="submit" name="submit_manual_log" class="btn btn-get-started px-5">
                  <i class="fas fa-check-circle me-2"></i> Submit
          </div>
        </form>
      </div>
    </div>
  </div>
</div>


<!-- 📜 Manual Attendance History Offcanvas -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="manualHistoryOffcanvas" aria-labelledby="manualHistoryOffcanvasLabel">
  <div class="offcanvas-header">
    <h5 class="offcanvas-title" id="manualHistoryOffcanvasLabel"><i class="fas fa-history me-2"></i>Manual Attendance History</h5>
    <button type="button" class="btn-close text-reset" data-bs-dismiss="offcanvas" aria-label="Close"></button>
  </div>
  <div class="offcanvas-body d-flex flex-column gap-4">
    <div>
        <h6 class="fw-semibold mb-3 text-warning"><i class="fas fa-hourglass-half me-2"></i>Pending Validation</h6>
        <?php if (!empty($manual_pending_logs)): ?>
            <div class="table-responsive small">
                <table class="table table-sm align-middle">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">Logged</th>
                            <th scope="col">Class</th>
                            <th scope="col">Room</th>
                            <th scope="col" class="text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($manual_pending_logs as $pending): ?>
                            <tr>
                                <td>
                                    <?= htmlspecialchars(date('M d, Y h:i A', strtotime($pending['attendance_timestamp'] ?? 'now'))) ?>
                                    <?php if (!empty($pending['excuse_message'])): ?>
                                        <div class="text-muted mt-1">"<?= nl2br(htmlspecialchars($pending['excuse_message'])) ?>"</div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-semibold">
                                        <?= htmlspecialchars(trim(($pending['course'] ?? '') . (!empty($pending['course']) && !empty($pending['sub_code']) ? ' - ' : '') . ($pending['sub_code'] ?? 'N/A'))) ?>
                                    </div>
                                    <div class="text-muted">Section <?= htmlspecialchars($pending['yr_section'] ?? 'N/A') ?></div>
                                </td>
                                <td><?= htmlspecialchars($pending['assigned_room'] ?? 'N/A') ?></td>
                                <td class="text-center"><span class="badge rounded-pill text-bg-warning">Awaiting Validation</span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="text-muted mb-0">No pending manual attendance submissions.</p>
        <?php endif; ?>
    </div>

    <div>
        <h6 class="fw-semibold mb-3 text-success"><i class="fas fa-check-double me-2"></i>Validated Records</h6>
        <?php if (!empty($manual_validated_logs)): ?>
            <div class="table-responsive small">
                <table class="table table-sm align-middle">
                    <thead class="table-light">
                        <tr>
                            <th scope="col">Validated</th>
                            <th scope="col">Class</th>
                            <th scope="col" class="text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($manual_validated_logs as $validated): ?>
                            <?php
                                $validatedSubjectCode = $validated['subject_code'] ?? $validated['sub_code'] ?? 'Manual Entry';
                                $validatedSubjectName = $validated['subject_name'] ?? 'Manual Submission';
                                $validatedCourseCode = $validated['course_code'] ?? '';
                                $validatedSection = $validated['year_section'] ?? '';
                                $statusBadgeClass = ($validated['status'] ?? '') === 'Late' ? 'text-bg-warning text-dark' : 'text-bg-success';
                            ?>
                            <tr>
                                <td><?= htmlspecialchars(date('M d, Y h:i A', strtotime($validated['log_timestamp'] ?? 'now'))) ?></td>
                                <td>
                                    <div class="fw-semibold">
                                        <?= htmlspecialchars(trim(($validatedCourseCode ? $validatedCourseCode . ' - ' : '') . $validatedSubjectCode)) ?>
                                    </div>
                                    <div class="text-muted">
                                        <?= htmlspecialchars($validatedSubjectName) ?>
                                        <?php if (!empty($validatedSection)): ?>
                                            · Section <?= htmlspecialchars($validatedSection) ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <span class="badge rounded-pill text-bg-secondary me-1">Validated</span>
                                    <span class="badge rounded-pill <?= $statusBadgeClass ?>"><?= htmlspecialchars($validated['status'] ?? 'Recorded') ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="text-muted mb-0">You have no validated manual attendance records yet.</p>
        <?php endif; ?>
    </div>
  </div>
</div>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
