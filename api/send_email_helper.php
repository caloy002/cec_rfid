<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/PHPMailer/src/Exception.php';
require_once __DIR__ . '/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/src/SMTP.php';

function sendEmailNotification($faculty_name, $recipient_email, $course_code, $subject_name, $status) {
    $smtpHost = 'smtp.gmail.com';
    $smtpUsername = 'casingcarlo0@gmail.com'; // your Gmail
    $smtpPassword = 'nmmyqjwzmrhylzho';       // your Gmail App Password
    $smtpPort = 465;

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
?>
