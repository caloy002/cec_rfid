<?php
// ===============================
// ✅ CONFIGURATION AND SETUP
// ===============================
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
date_default_timezone_set('Asia/Manila');

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$phpmailer_base_dir = __DIR__ . '/PHPMailer/src/';
require_once $phpmailer_base_dir . 'Exception.php';
require_once $phpmailer_base_dir . 'PHPMailer.php';
require_once $phpmailer_base_dir . 'SMTP.php';

// ===============================
// ✅ DATABASE CONNECTION
// ===============================
$hostname = "127.0.0.1"; 
$port = 3307;
$username = "root"; 
$password = ""; 
$dbname = "cec_attendance"; 

$conn = new mysqli($hostname, $username, $password, $dbname, $port);
if ($conn->connect_error) {
    echo json_encode(["status"=>"error","message"=>"Database connection failed"]);
    exit();
}

// ===============================
// ✅ EMAIL SERVER CONFIG
// ===============================
$smtpHost = 'smtp.gmail.com';
$smtpUsername = 'casingcarlo0@gmail.com'; // your Gmail address
$smtpPassword = 'nmmyqjwzmrhylzho'; // Gmail App Password (not your real Gmail password)
$smtpPort = 465;

// ===============================
// ✅ LOG RECEIVED REQUEST
// ===============================
$log_file = __DIR__ . '/rfid_log_input.txt';
file_put_contents($log_file, date('Y-m-d H:i:s') . " | Received POST: " . print_r($_POST, true) . "\n", FILE_APPEND);

// ===============================
// ✅ CHECK REQUIRED DATA
// ===============================
if (!isset($_POST['rfid_uid']) || !isset($_POST['reader_id']) || !isset($_POST['schedule_id'])) {
    echo json_encode(["status"=>"error","message"=>"Missing required parameters"]);
    exit();
}

$rfid_uid = $_POST['rfid_uid'];
$reader_id = $_POST['reader_id'];
$schedule_id = (int)$_POST['schedule_id'];
$log_type = 'IN'; // optional — can change if you add IN/OUT tracking later

// ===============================
// ✅ HELPER FUNCTION: send email
// ===============================
function sendEmailNotification($faculty_name, $recipient_email, $course_code, $subject_name, $status) {
    global $smtpHost, $smtpUsername, $smtpPassword, $smtpPort;

    $mail = new PHPMailer(true);
    $time_now = date("F j, Y, g:i a");

    try {
        $mail->isSMTP();
        $mail->Host = $smtpHost;
        $mail->SMTPAuth = true;
        $mail->Username = $smtpUsername;
        $mail->Password = $smtpPassword;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port = $smtpPort;

        $mail->setFrom($smtpUsername, 'CEC RFID Attendance System');
        $mail->addAddress($recipient_email, $faculty_name);

        $mail->isHTML(true);
        $mail->Subject = "Attendance Log Confirmation: {$faculty_name} [{$status}]";
        $mail->Body = "
            <h3>CEC RFID Attendance Confirmation</h3>
            <p>Hi <b>{$faculty_name}</b>,</p>
            <p>Your attendance for <b>{$course_code} - {$subject_name}</b> has been logged as <b>{$status}</b> at {$time_now}.</p>
            <br>
            <p>Regards,<br>CEC Attendance Monitoring System</p>
        ";

        $mail->send();
        return ["status" => "sent"];
    } catch (Exception $e) {
        return ["status" => "failed", "error" => $mail->ErrorInfo];
    }
}

// ===============================
// ✅ STEP 1: LOOKUP RFID
// ===============================
$stmt = $conn->prepare("SELECT faculty_id FROM rfid_tags WHERE rfid_uid = ?");
$stmt->bind_param("s", $rfid_uid);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(["status"=>"error","message"=>"Unregistered RFID tag"]);
    exit();
}
$row = $result->fetch_assoc();
$faculty_id = $row['faculty_id'];
$stmt->close();

// ===============================
// ✅ STEP 2: GET FACULTY + SUBJECT INFO
// ===============================
$current_day = date('l');
$scheduleQuery = "
    SELECT cs.id, cs.faculty_id, cs.subject_code, cs.sub_code, cs.subject_name, cs.course_code,
           cs.start_time, cs.day_of_week, cs.reader_id,
           f.first_name, f.last_name, f.email
    FROM class_schedules cs
    JOIN faculties f ON f.id = cs.faculty_id
    WHERE cs.id = ?
    LIMIT 1
";
$stmt = $conn->prepare($scheduleQuery);
$stmt->bind_param("i", $schedule_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(["status"=>"error","message"=>"Class schedule not found"]);
    exit();
}

$data = $result->fetch_assoc();
$stmt->close();

$schedule_reader = $data['reader_id'] ?? '';
if (!empty($schedule_reader) && strcasecmp($schedule_reader, $reader_id) !== 0) {
    error_log("send_email.php: reader mismatch (expected {$schedule_reader}, received {$reader_id}).");
}

if ((int)$data['faculty_id'] !== (int)$faculty_id) {
    echo json_encode(["status"=>"error","message"=>"RFID does not match the schedule faculty"]);
    exit();
}

$faculty_name  = $data['first_name'] . ' ' . $data['last_name'];
$faculty_email = $data['email'];
$subject_code  = $data['subject_code'] ?: $data['sub_code'];
$subject_name  = $data['subject_name'] ?: 'Scheduled Class';
$course_code   = $data['course_code'] ?: '';
$start_time    = $data['start_time'];
$schedule_day  = $data['day_of_week'];

if (!empty($schedule_day) && strcasecmp($schedule_day, $current_day) !== 0) {
    // Optional: warn but continue
    error_log("send_email.php: schedule day ({$schedule_day}) does not match current day ({$current_day}).");
}

// ===============================
// ✅ STEP 3: DETERMINE STATUS (Present/Late)
// ===============================
$log_timestamp = date('Y-m-d H:i:s');
$status = 'Present';
if (!empty($start_time)) {
    $grace_period = 10 * 60; // 10 minutes
    if (strtotime(date('H:i:s')) > strtotime($start_time) + $grace_period) {
        $status = 'Late';
    }
}

// ===============================
// ✅ STEP 4: LOG ATTENDANCE
// ===============================
$stmt = $conn->prepare("
    INSERT INTO attendance_logs (faculty_id, schedule_id, log_timestamp, status, log_type) 
    VALUES (?, ?, ?, ?, ?)
");
$stmt->bind_param("iisss", $faculty_id, $schedule_id, $log_timestamp, $status, $log_type);

if (!$stmt->execute()) {
    echo json_encode(["status"=>"error","message"=>"Failed to log attendance"]);
    exit();
}
$stmt->close();

// ===============================
// ✅ STEP 5: SEND EMAIL NOTIFICATION
// ===============================
$email_result = sendEmailNotification($faculty_name, $faculty_email, $course_code ?: $subject_code, $subject_name, $status);

// ===============================
// ✅ STEP 6: RESPONSE TO ESP8266
// ===============================
$response = [
    "status" => "success",
    "message" => "Attendance logged and email " . $email_result['status'],
    "faculty" => $faculty_name,
    "subject" => $subject_name,
    "attendance_status" => $status,
    "schedule_id" => $schedule_id,
    "subject_code" => $subject_code,
    "course_code" => $course_code
];

if ($email_result['status'] === "failed") {
    $response["email_error"] = $email_result["error"];
}

echo json_encode($response);
?>
