<?php
/**
 * CEC RFID Attendance Management System - Course Secretary Dashboard
 */
require_once __DIR__ . '/../includes/db.php';
session_start();

// Set Philippines timezone
date_default_timezone_set('Asia/Manila');

// Session check
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: login.php');
    exit;
}

// Role-based access restriction
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'Course Secretary') {
    // Redirect unauthorized users
    header('Location: unauthorized.php'); // You can create this page or redirect to login.php
    exit;
}

$user_name = $_SESSION['user_name'] ?? 'Secretary';
$user_role = $_SESSION['user_role'] ?? 'Course Secretary';
$course_secretary_course = $_SESSION['course'] ?? null; // Assuming course is stored in session


$message = "";
$flashMessage = null;
if (isset($_SESSION['manual_validate_flash'])) {
    $message = $_SESSION['manual_validate_flash'];
    unset($_SESSION['manual_validate_flash']);
}

// ===============================
// PHPMailer setup (mirror API)
// ===============================
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$phpmailer_base_dir = __DIR__ . '/../api/PHPMailer/src/';
if (file_exists($phpmailer_base_dir . 'Exception.php')) {
    require_once $phpmailer_base_dir . 'Exception.php';
    require_once $phpmailer_base_dir . 'PHPMailer.php';
    require_once $phpmailer_base_dir . 'SMTP.php';
}

$smtpHost = 'smtp.gmail.com';
$smtpUsername = 'casingcarlo0@gmail.com';
$smtpPassword = 'nmmyqjwzmrhylzho';
$smtpPort = 465;

function sendEmailNotificationManual($faculty_name, $recipient_email, $course_code, $subject_name, $status) {
    global $smtpHost, $smtpUsername, $smtpPassword, $smtpPort;

    if (!class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
        return ['status' => 'failed', 'error' => 'Mailer not available'];
    }

    $mail = new PHPMailer(true);
    $time_now = date('F j, Y, g:i a');

    try {
        $mail->isSMTP();
        $mail->Host       = $smtpHost;
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtpUsername;
        $mail->Password   = $smtpPassword;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port       = $smtpPort;

        $mail->setFrom($smtpUsername, 'CEC RFID Attendance System');
        $mail->addAddress($recipient_email, $faculty_name);

        $mail->isHTML(true);
        $mail->Subject = "Manual Attendance Validation Confirmation: {$faculty_name} [{$status}]";
        $mail->Body = "
            <h3>CEC Manual Attendance Validation Confirmation</h3>
            <p>Hi <b>{$faculty_name}</b>,</p>
            <p>Your <b>Manual Attendance</b> for <b>{$course_code} - {$subject_name}</b> has been <b>successfully validated</b> and logged as <b>{$status}</b> at {$time_now}.</p>
            <br>
            <p>Thank you for your submission. Your attendance record has been processed and is now part of your official attendance history.</p>
            <br>
            <p>Regards,<br>CEC Attendance Monitoring System</p>
        ";

        $mail->send();
        return ['status' => 'sent'];
    } catch (Exception $e) {
        error_log('Manual validate email failed to send to ' . $recipient_email . ' Error: ' . $mail->ErrorInfo);
        return ['status' => 'failed', 'error' => $mail->ErrorInfo];
    }
}

// ✅ Handle Validation Action (Single or Multiple)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['validate_selected'])) {
    $selected_ids = $_POST['selected_ids'] ?? [];

    if (empty($selected_ids)) {
        $flashMessage = '<div class="alert alert-warning mt-3">Please select at least one record to validate.</div>';
    } else {
        $validated_count = 0;

        foreach ($selected_ids as $id) {
            $id = intval($id);

            try {
                // Fetch the manual log
                $stmt = $pdo->prepare("SELECT * FROM mannual_attendance WHERE id = ?");
                $stmt->execute([$id]);
                $log = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($log) {
                    // Get faculty_id from employee_id
                    $stmt_faculty = $pdo->prepare("SELECT id, first_name, last_name, email FROM faculties WHERE employee_id = ?");
                    $stmt_faculty->execute([$log['employee_id']]);
                    $faculty_row = $stmt_faculty->fetch(PDO::FETCH_ASSOC);
                    $faculty_id = $faculty_row['id'] ?? null;

                    if ($faculty_id) {
                        $attendance_time = date('H:i:s', strtotime($log['attendance_timestamp']));

                        $stmt_sched = $pdo->prepare("
                            SELECT cs.id, cs.subject_code, cs.sub_code, cs.subject_name, cs.course_code,
                                   cs.start_time, cs.end_time, cs.assigned_room,
                                   f.first_name, f.last_name, f.email
                            FROM class_schedules cs
                            JOIN faculties f ON f.id = cs.faculty_id
                            WHERE cs.faculty_id = ?
                              AND cs.day_of_week = ?
                              AND (cs.subject_code = ? OR cs.sub_code = ?)
                            LIMIT 1
                        ");
                        $stmt_sched->execute([
                            $faculty_id,
                            $log['day_of_week'],
                            $log['sub_code'],
                            $log['sub_code']
                        ]);
                        $sched = $stmt_sched->fetch(PDO::FETCH_ASSOC);

                        $status = 'Present';
                        if ($sched && !empty($sched['start_time'])) {
                            $late_time = date('H:i:s', strtotime($sched['start_time']) + 5 * 60);
                            $status = ($attendance_time <= $late_time) ? 'Present' : 'Late';
                        }

                        $schedule_id = $sched['id'] ?? null;

                        $insert = $pdo->prepare(
                            "
                            INSERT INTO attendance_logs (faculty_id, schedule_id, log_timestamp, status, log_type)
                            VALUES (?, ?, ?, ?, ?)
                        "
                        );
                        $insert->execute([
                            $faculty_id,
                            $schedule_id,
                            $log['attendance_timestamp'],
                            $status,
                            'Manual'
                        ]);

                        // Build email details from schedule if available; fallback to manual data
                        $faculty_name  = trim(($sched['first_name'] ?? $faculty_row['first_name'] ?? '') . ' ' . ($sched['last_name'] ?? $faculty_row['last_name'] ?? ''));
                        $faculty_email = $sched['email'] ?? ($faculty_row['email'] ?? '');
                        $subject_code  = $sched['subject_code'] ?? $sched['sub_code'] ?? $log['sub_code'] ?? '';
                        $subject_name  = $sched['subject_name'] ?? ('Manual - ' . ($log['sub_code'] ?? 'Submission'));
                        $course_code   = $sched['course_code'] ?? $log['course'] ?? '';

                        if (!empty($faculty_email)) {
                            $email_result = sendEmailNotificationManual($faculty_name, $faculty_email, $course_code, $subject_name, $status);
                            try {
                                $stmtEmail = $pdo->prepare("INSERT INTO email_logs (faculty_name, course_code, subject, faculty_email, time_in, email_status, error_message) VALUES (?, ?, ?, ?, ?, ?, ?)");
                                $stmtEmail->execute([
                                    $faculty_name,
                                    $course_code,
                                    $subject_name,
                                    $faculty_email,
                                    $log['attendance_timestamp'],
                                    $email_result['status'],
                                    $email_result['status'] === 'failed' ? ($email_result['error'] ?? null) : null
                                ]);
                            } catch (PDOException $e) {
                                error_log('Failed to log email notification: ' . $e->getMessage());
                            }
                        }

                        // Remove from mannual_attendance
                        $delete = $pdo->prepare("DELETE FROM mannual_attendance WHERE id = ?");
                        $delete->execute([$id]);

                        $validated_count++;
                    } else {
                        error_log("Validation: Failed to find faculty_id for manual log ID=$id. employee_id=" . $log['employee_id']);
                    }
                } else {
                    error_log("Validation: Manual log ID=$id not found");
                }
            } catch (PDOException $e) {
                $flashMessage = '<div class="alert alert-danger mt-3">Database error: ' . htmlspecialchars($e->getMessage()) . '</div>';
            }
        }

        if ($validated_count > 0) {
            $flashMessage = '<div class="alert alert-success mt-3">' . $validated_count . ' manual attendance record(s) successfully validated.</div>';
        } else {
            if ($flashMessage === null) {
                $flashMessage = '<div class="alert alert-warning mt-3">No valid records were processed.</div>';
            }
        }
    }

    if ($flashMessage === null) {
        $flashMessage = $message;
    }
    $_SESSION['manual_validate_flash'] = $flashMessage;
    header('Location: validate_manual_logs.php');
    exit;
}

// Fetch the course for the logged-in Course Secretary
$course_secretary_course = null;
try {
    $stmt = $pdo->prepare("SELECT course FROM users WHERE id = ? AND role = 'Course Secretary'");
    $stmt->execute([$_SESSION['user_id']]);
    $course_secretary_course = $stmt->fetchColumn();
} catch (PDOException $e) {
    error_log('Failed to fetch course for Course Secretary: ' . $e->getMessage());
}

// ✅ Fetch Manual Logs filtered by the Course Secretary's course when available
try {
    if (!empty($course_secretary_course)) {
        $manual_logs_stmt = $pdo->prepare("SELECT * FROM mannual_attendance WHERE course = ? ORDER BY attendance_timestamp DESC");
        $manual_logs_stmt->execute([$course_secretary_course]);
    } else {
        $manual_logs_stmt = $pdo->query("SELECT * FROM mannual_attendance ORDER BY attendance_timestamp DESC");
    }
    $manual_logs = $manual_logs_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $manual_logs = [];
    $message = '<div class="alert alert-danger mt-3">Failed to load manual logs: ' . htmlspecialchars($e->getMessage()) . '</div>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Validate Manual Logs | CEC AttendEase</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
<style>
@import url('https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap');

:root {
    --gold-yellow: #FFC107;
    --deep-black: #212529;
    --darker-gold: #b58900;
    --header-color-light: #FFD966;
}

body {
    font-family: "Poppins", sans-serif;
    background: url('bg.jpg') no-repeat center center fixed;
    background-size: cover;
    color: var(--deep-black);
    min-height: 100vh;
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
    text-shadow: 1px 1px 2px rgba(255,255,255,0.7);
}

/* NAVIGATION */
.nav-links {
    display: flex;
    align-items: center;
    gap: 30px;
}
.nav-links a {
    color: var(--deep-black);
    font-weight: 600;
    text-decoration: none;
    font-size: 1rem;
    position: relative;
    padding-bottom: 2px;
    transition: none;
}
.nav-links a::after {
    content: '';
    position: absolute;
    bottom: -4px;
    left: 0;
    width: 0;
    height: 3px;
    background: var(--darker-gold);
    transition: width 0.3s ease;
}
.nav-links a:hover {
    color: var(--deep-black) !important;
}
.nav-links a:hover::after {
    width: 100%;
}

/* USER DROPDOWN */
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

/* MAIN CONTENT */
main {
    padding-top: 120px;
    min-height: calc(100vh - 120px);
    display: flex;
    flex-direction: column;
    padding-left: 7%;
    padding-right: 6%;
}

/* CONTAINER STYLING */
.container-wrapper {
    background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
    border-radius: 20px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
    margin: 20px auto;
    max-width: 1400px;
    overflow: hidden;
}

.container-header {
    background: linear-gradient(90deg, #FFC107 0%, #FFD966 100%);
    padding: 25px 30px;
    border-bottom: 3px solid #E6B800;
}

.container-title {
    font-size: 1.8rem;
    font-weight: 700;
    color: var(--deep-black);
    margin: 0;
    display: flex;
    align-items: center;
}

.container-title i {
    margin-right: 12px;
    font-size: 1.5rem;
}

.content-section {
    background: white;
    padding: 30px;
}

/* BUTTON STYLING */
.btn-validate {
    background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
    border: none;
    border-radius: 12px;
    padding: 12px 25px;
    font-weight: 700;
    color: white;
    transition: all 0.3s ease;
    box-shadow: 0 4px 15px rgba(40, 167, 69, 0.3);
}

.btn-validate:hover {
    background: linear-gradient(135deg, #218838 0%, #1ea085 100%);
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(40, 167, 69, 0.4);
    color: white;
}

.btn-view {
    background: linear-gradient(135deg, #FFC107 0%, #FFD966 100%);
    border: none;
    border-radius: 8px;
    padding: 6px 12px;
    font-weight: 600;
    color: var(--deep-black);
    transition: all 0.3s ease;
    font-size: 0.85rem;
}

.btn-view:hover {
    background: linear-gradient(135deg, #E6B800 0%, #FFC107 100%);
    transform: translateY(-1px);
    box-shadow: 0 4px 10px rgba(255, 193, 7, 0.3);
    color: var(--deep-black);
}

/* TABLE STYLING */
.table-container {
    background: white;
    border-radius: 15px;
    overflow: hidden;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
    margin-top: 20px;
}

.table {
    margin: 0;
    border-collapse: separate;
    border-spacing: 0;
}

.table thead th {
    background: linear-gradient(90deg, #f8f9fa 0%, #e9ecef 100%);
    color: var(--deep-black);
    font-weight: 700;
    padding: 15px 12px;
    border: none;
    border-bottom: 2px solid #dee2e6;
    font-size: 0.9rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.table tbody tr {
    transition: all 0.3s ease;
}

.table tbody tr:hover {
    background: linear-gradient(90deg, #fff3cd 0%, #ffeaa7 100%);
    transform: scale(1.01);
}

.table tbody td {
    padding: 15px 12px;
    border: none;
    border-bottom: 1px solid #f8f9fa;
    vertical-align: middle;
}

/* IMAGE STYLING */
table img {
    width: 60px;
    height: 60px;
    border-radius: 10px;
    border: 3px solid var(--gold-yellow);
    object-fit: cover;
    transition: all 0.3s ease;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
}

table img:hover {
    transform: scale(1.1);
    box-shadow: 0 4px 15px rgba(255, 193, 7, 0.3);
}

/* EXCUSE MESSAGE STYLING */
.excuse-message {
    background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
    border: 1px solid #dee2e6;
    border-radius: 8px;
    padding: 8px 12px;
    margin: 2px 0;
    font-size: 0.85rem;
    line-height: 1.4;
    position: relative;
    transition: all 0.3s ease;
}

.excuse-message:hover {
    background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
    border-color: var(--gold-yellow);
    transform: translateY(-1px);
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
}

.excuse-message i {
    color: var(--gold-yellow);
    font-size: 0.9rem;
}

/* CHECKBOX STYLING */
.form-check-input {
    width: 18px;
    height: 18px;
    border-radius: 4px;
    border: 2px solid #dee2e6;
    transition: all 0.3s ease;
}

.form-check-input:checked {
    background-color: var(--gold-yellow);
    border-color: var(--gold-yellow);
}

.form-check-input:focus {
    box-shadow: 0 0 0 3px rgba(255, 193, 7, 0.1);
}

/* BADGE STYLING */
.badge {
    font-size: 0.75rem;
    padding: 6px 10px;
    border-radius: 8px;
    font-weight: 600;
}

/* MODAL STYLING */
.modal-content {
    border-radius: 20px;
    border: 3px solid var(--darker-gold);
    box-shadow: 0 10px 30px rgba(0,0,0,0.2);
}

.modal-header {
    background: linear-gradient(90deg, #FFC107 0%, #FFD966 100%);
    border-bottom: 3px solid #E6B800;
    border-radius: 17px 17px 0 0;
}

.modal-title {
    font-weight: 700;
    color: var(--deep-black);
    font-size: 1.3rem;
}

.modal-body {
    padding: 30px;
    text-align: center;
}

.modal-body img {
    border-radius: 15px;
    box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
    max-width: 100%;
    height: auto;
}

/* EMPTY STATE */
.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #6c757d;
}

.empty-state i {
    font-size: 4rem;
    margin-bottom: 20px;
    color: #dee2e6;
}

.empty-state h5 {
    font-size: 1.5rem;
    margin-bottom: 10px;
    color: #495057;
}

.empty-state p {
    font-size: 1rem;
    margin-bottom: 0;
}

/* ALERT STYLING */
.alert {
    border-radius: 12px;
    border: none;
    font-weight: 500;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
}

.alert-success {
    background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
    color: #155724;
}

.alert-warning {
    background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
    color: #856404;
}

.alert-danger {
    background: linear-gradient(135deg, #f8d7da 0%, #f5c6cb 100%);
    color: #721c24;
}

/* RESPONSIVE */
@media (max-width: 768px) {
    main {
        padding: 20px;
    }
    .container-wrapper {
        margin: 10px;
    }
    .container-header, .content-section {
        padding: 20px 15px;
    }
    table img {
        width: 50px;
        height: 50px;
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

    <nav class="nav-links d-none d-md-flex">
        <a href="secretary_page.php">Home</a>
        <a href="secretary_manage_sched.php">Manage Schedules</a>
        <a href="validate_manual_logs.php">View & Validate Manual Logs</a>
    </nav>

    <div class="dropdown">
        <button class="user-profile-toggle" type="button" data-bs-toggle="dropdown">
            <i class="fas fa-user-circle user-icon"></i>
            <div class="user-info d-none d-md-block">
                <span class="name-text"><?= htmlspecialchars($user_name) ?></span>
                <span class="badge role-badge">
                    <?= htmlspecialchars(($course_secretary_course ?? 'Unknown') . ' ' . $user_role) ?>
                </span>
            </div>
        </button>
        <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="settings.php">Settings / Profile</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item text-danger" href="login.php">Logout</a></li>
        </ul>
    </div>
</header>

<main>
    <?= $message ?>

    <div class="container-wrapper">
        <div class="container-header">
            <h2 class="container-title">
                <i class="fas fa-clipboard-check"></i>
                Manual Attendance Validation
            </h2>
        </div>
        
        <div class="content-section">
            <form method="POST">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h5 class="mb-0">Pending Manual Logs</h5>
                    <button type="submit" name="validate_selected" class="btn btn-validate">
                        <i class="fas fa-check-double me-2"></i> Validate Selected
                    </button>
                </div>

                <div class="table-container">
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th><input type="checkbox" id="select-all" class="form-check-input"></th>
                                    <th>Photo Proof</th>
                                    <th>Employee ID</th>
                                    <th>Name</th>
                                    <th>Course</th>
                                    <th>Subject Code</th>
                                    <th>Room</th>
                                    <th>Day</th>
                                    <th>Time</th>
                                    <th>Excuse Message</th>
                                    <th>Timestamp</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($manual_logs)): ?>
                                    <?php foreach ($manual_logs as $log): ?>
                                        <tr>
                                            <td class="text-center">
                                                <input type="checkbox" name="selected_ids[]" value="<?= $log['id'] ?>" class="form-check-input">
                                            </td>
                                            <td class="text-center">
                                                <?php if (!empty($log['selfie_path']) && file_exists($log['selfie_path'])): ?>
                                                    <img src="<?= htmlspecialchars($log['selfie_path']) ?>" alt="Proof">
                                                    <br>
                                                    <button type="button" class="btn btn-view mt-2" data-bs-toggle="modal" data-bs-target="#viewImageModal" data-image="<?= htmlspecialchars($log['selfie_path']) ?>">
                                                        <i class="fas fa-eye me-1"></i> View
                                                    </button>
                                                <?php else: ?>
                                                    <div class="empty-state py-3">
                                                        <i class="fas fa-image text-muted"></i>
                                                        <br><small class="text-muted">No Image</small>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                            <td><code><?= htmlspecialchars($log['employee_id']) ?></code></td>
                                            <td><strong><?= htmlspecialchars($log['first_name'] . ' ' . $log['last_name']) ?></strong></td>
                                            <td><span class="badge bg-primary"><?= htmlspecialchars($log['course']) ?></span></td>
                                            <td><strong><?= htmlspecialchars($log['sub_code']) ?></strong></td>
                                            <td><?= htmlspecialchars($log['assigned_room']) ?></td>
                                            <td><span class="badge bg-info"><?= htmlspecialchars($log['day_of_week']) ?></span></td>
                                            <td><small><?= htmlspecialchars($log['start_time']) . ' - ' . htmlspecialchars($log['end_time']) ?></small></td>
                                            <td>
                                                <?php if (!empty($log['excuse_message'])): ?>
                                                    <div class="excuse-message" style="max-width: 200px; word-wrap: break-word;">
                                                        <i class="fas fa-comment-alt text-info me-1"></i>
                                                        <span class="text-muted"><?= htmlspecialchars($log['excuse_message']) ?></span>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-muted"><i class="fas fa-minus"></i> No message</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><small><?= htmlspecialchars($log['attendance_timestamp']) ?></small></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="11" class="empty-state">
                                            <i class="fas fa-clipboard-list"></i>
                                            <h5>No pending manual logs found</h5>
                                            <p>All manual attendance logs have been processed or there are no new submissions.</p>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </form>
        </div>
    </div>
</main>

<!-- 🖼️ View Image Modal -->
<div class="modal fade" id="viewImageModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-warning">
        <h5 class="modal-title"><i class="fas fa-image me-2"></i> Photo Proof</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body text-center">
        <img id="modal-image" src="" class="img-fluid rounded shadow">
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.getElementById('select-all').addEventListener('click', function() {
    document.querySelectorAll('input[name="selected_ids[]"]').forEach(cb => cb.checked = this.checked);
});

// View image modal
const viewModal = document.getElementById('viewImageModal');
viewModal.addEventListener('show.bs.modal', event => {
    const button = event.relatedTarget;
    const imgSrc = button.getAttribute('data-image');
    viewModal.querySelector('#modal-image').src = imgSrc;
});
</script>
</body>
</html>
