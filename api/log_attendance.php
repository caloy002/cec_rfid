<?php 
// ==========================================================
// log_attendance.php
// Stable version: Clean JSON output for ESP8266 + async email
// With Duplicate Log Prevention
// ==========================================================

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// ---------- PHPMailer ----------
require_once __DIR__ . '/PHPMailer/src/Exception.php';
require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/src/SMTP.php';

// ---------- Config ----------
$host = '127.0.0.1';
$db   = 'cec_attendance';
$user = 'root';
$pass = '';
$port = 3307;

$smtpHost = 'smtp.gmail.com';
$smtpUsername = 'casingcarlo0@gmail.com';
$smtpPassword = 'nmmyqjwzmrhylzho'; // Gmail App Password
$smtpPort = 465;

date_default_timezone_set('Asia/Manila');

// ---------- Headers & Error Handling ----------
error_reporting(0);
ini_set('display_errors', 0);
header('Content-Type: application/json; charset=utf-8');
ob_clean();

// ---------- DB Connection ----------
try {
    $dsn = "mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4";
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    echo json_encode(['status' => 'error', 'message' => 'DB connection failed']);
    exit;
}

// ---------- Validate POST ----------
if (empty($_POST['rfid_uid']) || empty($_POST['reader_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Missing parameters']);
    exit;
}

$rfid_uid  = strtoupper(trim($_POST['rfid_uid']));
$reader_id = strtoupper(trim($_POST['reader_id']));
$log_timestamp = date('Y-m-d H:i:s');
$day_of_week   = date('l');
$current_time  = date('H:i:s');

try {
    $pdo->beginTransaction();

    // Validate RFID
    $stmt = $pdo->prepare("SELECT faculty_id FROM rfid_tags WHERE rfid_uid = ?");
    $stmt->execute([$rfid_uid]);
    $rfid_data = $stmt->fetch();

    if (!$rfid_data) {
        $pdo->rollBack();
        echo json_encode(['status' => 'error', 'message' => 'RFID UID not found']);
        exit;
    }

    $faculty_id = $rfid_data['faculty_id'];

    // Check for active schedule
    $sql = "
        SELECT cs.id AS schedule_id,
               cs.subject_code,
               cs.sub_code,
               cs.subject_name,
               cs.course_code,
               f.first_name,
               f.last_name,
               f.email,
               cs.start_time,
               cs.end_time,
               cs.assigned_room
        FROM class_schedules cs
        JOIN faculties f ON f.id = cs.faculty_id
        WHERE cs.faculty_id = ? 
          AND cs.reader_id = ? 
          AND cs.day_of_week = ? 
          AND cs.start_time <= ? 
          AND cs.end_time >= ?
        LIMIT 1
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$faculty_id, $reader_id, $day_of_week, $current_time, $current_time]);
    $schedule = $stmt->fetch();

    if (!$schedule) {
        $pdo->rollBack();
        echo json_encode(['status' => 'error', 'type' => 'NO_SCHEDULE', 'message' => 'No active schedule found']);
        exit;
    }

    $schedule_id   = $schedule['schedule_id'];
    $subject_code  = $schedule['subject_code'] ?: ($schedule['sub_code'] ?? '');
    $subject_name  = $schedule['subject_name'] ?? '';
    $course_code   = $schedule['course_code'] ?? '';
    if ($subject_name === '') {
        $subject_name = $subject_code ?: 'Scheduled Class';
    }
    if ($course_code === null) {
        $course_code = '';
    }
    $faculty_name  = $schedule['first_name'] . ' ' . $schedule['last_name'];
    $faculty_email = $schedule['email'];
    $assigned_room = $schedule['assigned_room'];
    $start_time    = $schedule['start_time'];

    // ---------- Prevent Duplicate Log ----------
    $today_date = date('Y-m-d');
    $stmt = $pdo->prepare("
        SELECT id FROM attendance_logs 
        WHERE faculty_id = ? 
          AND schedule_id = ? 
          AND DATE(log_timestamp) = ?
          AND log_type = 'RFID'
        LIMIT 1
    ");
    $stmt->execute([$faculty_id, $schedule_id, $today_date]);
    $existing_log = $stmt->fetch();

    if ($existing_log) {
        $pdo->rollBack();
        echo json_encode([
            'status' => 'error',
            'type' => 'DUPLICATE_LOG',
            'message' => 'Attendance already logged for this schedule.'
        ]);
        exit;
    }

    // ---------- Attendance Status ----------
    $grace_period_minutes = 15;
    $late_time = date('H:i:s', strtotime($start_time) + ($grace_period_minutes * 60));
    $status = ($current_time <= $late_time) ? 'Present' : 'Late';

    // ---------- Insert Attendance ----------
    $stmt = $pdo->prepare("
        INSERT INTO attendance_logs (faculty_id, schedule_id, log_timestamp, status, log_type)
        VALUES (?, ?, ?, ?, 'RFID')
    ");
    $stmt->execute([$faculty_id, $schedule_id, $log_timestamp, $status]);

    $pdo->commit();

    // ---------- Send Immediate JSON Response ----------
    $response = [
        'status'      => 'success',
        'message'     => 'Attendance logged',
        'faculty_id'  => $faculty_id,
        'schedule_id' => $schedule_id,
        'status_text' => $status,
        'room'        => $assigned_room
    ];

    ignore_user_abort(true);
    ob_clean();
    echo json_encode($response);
    $size = ob_get_length();
    header("Content-Length: $size");
    header("Connection: close");
    ob_end_flush();
    flush();

    // ---------- Continue Background Tasks ----------
    // Send Email
    $mail = new PHPMailer(true);
    $time_now = date("F j, Y, g:i a");

    try {
        $mail->isSMTP();
        $mail->Host       = $smtpHost;
        $mail->SMTPAuth   = true;
        $mail->Username   = $smtpUsername;
        $mail->Password   = $smtpPassword;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port       = $smtpPort;

        $mail->setFrom($smtpUsername, 'CEC RFID Attendance System');
        $mail->addAddress($faculty_email, $faculty_name);

        $mail->isHTML(true);
        $mail->Subject = "Attendance Log: {$faculty_name} [{$status}]";
        $mail->Body = "
            <h3>CEC RFID Attendance Confirmation</h3>
            <p>Hi <b>{$faculty_name}</b>,</p>
            <p>Your attendance for <b>{$subject_code} - {$subject_name}</b> has been logged as <b>{$status}</b> at {$time_now}.</p>
            <p>Room: <b>{$assigned_room}</b></p>
            <br><p>Regards,<br>CEC Attendance Monitoring System</p>
        ";
        $mail->send();
        $email_status = 'sent';
        $error_message = null;
    } catch (Exception $e) {
        $email_status = 'failed';
        $error_message = $e->getMessage();
        error_log("Email failed: " . $error_message);
    }

    // ---------- Email Log ----------
    try {
        $stmt_email_log = $pdo->prepare("
            INSERT INTO email_logs (faculty_name, course_code, subject, faculty_email, time_in, email_status, error_message)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt_email_log->execute([
            $faculty_name,
            $course_code ?: $subject_code,
            $subject_name,
            $faculty_email,
            $log_timestamp,
            $email_status,
            $error_message
        ]);
    } catch (Exception $e) {
        error_log("Email log failed: " . $e->getMessage());
    }

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if (!headers_sent()) {
        ob_clean();
        echo json_encode(['status' => 'error', 'message' => 'Server exception']);
    } else {
        error_log("Server exception after response: " . $e->getMessage());
    }
    exit;
}
?>

