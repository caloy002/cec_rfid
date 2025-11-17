<?php
require_once __DIR__ . '/../includes/db.php';
session_start();

// Example: from RFID scan input
$employee_id       = $_POST['employee_id'] ?? '';
$class_schedule_id = isset($_POST['class_schedule_id']) ? (int)$_POST['class_schedule_id'] : 0;
$reader_id         = $_POST['reader_id'] ?? '';
$log_type          = "RFID"; // or "Manual"

$attendance_timestamp = date('Y-m-d H:i:s');

// ✅ Resolve faculty from employee ID
$stmt = $pdo->prepare("SELECT id FROM faculties WHERE employee_id = ?");
$stmt->execute([$employee_id]);
$faculty = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$faculty) {
    echo "Error: Faculty not found.";
    exit;
}

$faculty_id = (int)$faculty['id'];

// ✅ Get class schedule
$stmt = $pdo->prepare("SELECT id, faculty_id, start_time, end_time, reader_id FROM class_schedules WHERE id = ?");
$stmt->execute([$class_schedule_id]);
$schedule = $stmt->fetch(PDO::FETCH_ASSOC);

if ($schedule) {
    if ((int)$schedule['faculty_id'] !== $faculty_id) {
        echo "Error: Schedule does not belong to this faculty.";
        exit;
    }

    if (!empty($schedule['reader_id']) && $reader_id && strcasecmp($schedule['reader_id'], $reader_id) !== 0) {
        error_log("rfid_reader.php: reader mismatch for schedule {$class_schedule_id} (expected {$schedule['reader_id']}, got {$reader_id})");
    }

    $start_dt = new DateTime($schedule['start_time']);
    $end_dt   = new DateTime($schedule['end_time']);
    $attendance_dt = new DateTime($attendance_timestamp);

    // Difference in minutes from start
    $diff = $start_dt->diff($attendance_dt);
    $diff_minutes = ($diff->h * 60) + $diff->i;

    // ✅ Decide status
    if ($attendance_dt <= $end_dt) {
        $status = ($diff_minutes <= 15) ? "Present" : "Late";
    } else {
        $status = "Absent";
    }

    // ✅ Save to DB
    $sql = "INSERT INTO attendance_logs 
            (faculty_id, schedule_id, log_timestamp, log_type, status)
            VALUES (:faculty_id, :schedule_id, :log_timestamp, :log_type, :status)";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':faculty_id' => $faculty_id,
        ':schedule_id' => $class_schedule_id,
        ':log_timestamp' => $attendance_timestamp,
        ':log_type' => $log_type,
        ':status' => $status
    ]);

    echo "Attendance saved as $status";
} else {
    echo "Error: Class schedule not found!";
}
