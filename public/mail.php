<?php
/**
 * mail.php
 * --------------------------------------------------
 * Receives POST data from index.php or IoT device and sends
 * an attendance email using PHPMailer.
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/../vendor/autoload.php'; // path to PHPMailer via Composer

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid request method.']);
    exit;
}

// Simulate database lookup (replace with your actual DB query)
$rfid_uid  = $_POST['rfid_uid'] ?? '';
$reader_id = $_POST['reader_id'] ?? '';
$schedule_id = $_POST['schedule_id'] ?? '';

if (empty($rfid_uid) || empty($reader_id) || empty($schedule_id)) {
    echo json_encode(['status' => 'error', 'message' => 'Missing required parameters.']);
    exit;
}

// For testing, assign a static recipient (faculty email)
$faculty_email = 'facultytest@example.com'; // Change this to your test email
$faculty_name  = 'Faculty Member';

try {
    $mail = new PHPMailer(true);

    // SMTP setup
    $mail->isSMTP();
    $mail->Host = 'smtp.gmail.com';
    $mail->SMTPAuth = true;
    $smtpUsername = 'casingcarlo0@gmail.com'; // Your full SENDER email address
$smtpPassword = 'nmmyqjwzmrhylzho';   // 🔹 16-digit App Password
    $mail->SMTPSecure = 'tls';
    $mail->Port = 587;

    // Sender info
    $mail->setFrom('casingcarlo0@gmail.com', 'CEC RFID System');
    $mail->addAddress($faculty_email, $faculty_name);

    // Email content
    $mail->isHTML(true);
    $mail->Subject = 'RFID Attendance Log';
    $mail->Body = "
        <h2>Faculty Attendance Notification</h2>
        <p>An RFID tap was recorded with the following details:</p>
        <ul>
            <li><strong>RFID UID:</strong> {$rfid_uid}</li>
            <li><strong>Reader ID:</strong> {$reader_id}</li>
            <li><strong>Schedule ID:</strong> {$schedule_id}</li>
            <li><strong>Timestamp:</strong> " . date('Y-m-d H:i:s') . "</li>
        </ul>
        <p>This is an automated message from the RFID Attendance System.</p>
    ";

    $mail->send();

    echo json_encode(['status' => 'success', 'message' => 'Email sent successfully to ' . $faculty_email]);
} catch (Exception $e) {
    echo json_encode(['status' => 'warning', 'message' => 'Mailer Error: ' . $mail->ErrorInfo]);
}
?>
