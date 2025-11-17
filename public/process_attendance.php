<?php
require_once __DIR__ . '/../includes/db.php'; // Database connection
session_start();

// Set Philippines timezone
date_default_timezone_set('Asia/Manila');

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Collect form data, including the new schedule fields
        $first_name      = trim($_POST['first_name'] ?? '');
        $middle_name     = trim($_POST['middle_name'] ?? '');
        $last_name       = trim($_POST['last_name'] ?? '');
        $employee_id     = trim($_POST['employee_id'] ?? ''); 
        $course          = trim($_POST['course'] ?? '');
        $sub_code        = trim($_POST['sub_code'] ?? '');
        $yr_section      = trim($_POST['yr_section'] ?? '');
        $assigned_room   = trim($_POST['assigned_room'] ?? '');
        $current_room    = trim($_POST['current_room'] ?? '');
        
        // ** NEW: Collect the separate schedule variables **
        $day_of_week     = trim($_POST['day_of_week'] ?? '');
        $start_time      = trim($_POST['start_time'] ?? '');
        $end_time        = trim($_POST['end_time'] ?? '');
        // ** The old 'schedule' variable is now obsolete **
        
        $rfid_code       = trim($_POST['rfid_code'] ?? '');

        // Generate timestamp using Philippines timezone
        $attendance_timestamp = date('Y-m-d H:i:s'); // Uses Asia/Manila timezone

        // Step 1: Find faculty_id (internal PK) from employee_id (string number)
        $stmt = $pdo->prepare("SELECT id FROM faculties WHERE employee_id = ?");
        $stmt->execute([$employee_id]);
        $faculty = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$faculty) {
            throw new Exception("Employee ID $employee_id not found in faculties table.");
        }
        $faculty_id = $faculty['id'];

        // Step 2: Attempt to locate matching class schedule (optional but preferred)
        $stmt = $pdo->prepare("SELECT id, start_time FROM class_schedules WHERE faculty_id = ? AND (subject_code = ? OR sub_code = ?) AND day_of_week = ? LIMIT 1");
        $stmt->execute([$faculty_id, $sub_code, $sub_code, $day_of_week]);
        $schedule = $stmt->fetch(PDO::FETCH_ASSOC);
        $schedule_id = $schedule['id'] ?? null;
        if (!$schedule_id) {
            error_log("Manual attendance: No matching schedule found for faculty {$faculty_id}, sub_code {$sub_code}, day {$day_of_week}.");
        }

        // Handle selfie upload
        $selfie_path = null;
        if (isset($_FILES['selfie']) && $_FILES['selfie']['error'] === UPLOAD_ERR_OK) {
            $uploadDir = __DIR__ . '/../uploads/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            $fileTmp  = $_FILES['selfie']['tmp_name'];
            $fileName = time() . '_' . basename($_FILES['selfie']['name']);
            $targetFile = $uploadDir . $fileName;

            if (move_uploaded_file($fileTmp, $targetFile)) {
                $selfie_path = 'uploads/' . $fileName;
            } else {
                throw new Exception("Failed to upload selfie.");
            }
        }

        // ** UPDATED Step 3: Save to mannual_attendance **
        // The SQL query and parameters have been changed to match your new table structure.
        $sql = "INSERT INTO mannual_attendance 
                (first_name, middle_name, last_name, employee_id, course, sub_code, yr_section, assigned_room, current_room, day_of_week, start_time, end_time, rfid_code, selfie_path, attendance_timestamp)
                VALUES 
                (:first_name, :middle_name, :last_name, :employee_id, :course, :sub_code, :yr_section, :assigned_room, :current_room, :day_of_week, :start_time, :end_time, :rfid_code, :selfie_path, :attendance_timestamp)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':first_name'         => $first_name,
            ':middle_name'        => $middle_name,
            ':last_name'          => $last_name,
            ':employee_id'        => $employee_id, 
            ':course'             => $course,
            ':sub_code'           => $sub_code,
            ':yr_section'         => $yr_section,
            ':assigned_room'      => $assigned_room,
            ':current_room'       => $current_room,
            ':day_of_week'        => $day_of_week,
            ':start_time'         => $start_time,
            ':end_time'           => $end_time,
            ':rfid_code'          => $rfid_code,
            ':selfie_path'        => $selfie_path,
            ':attendance_timestamp' => $attendance_timestamp
        ]);

        // Step 4: Save to attendance_logs with correct foreign keys
        // NOTE: The attendance_logs table doesn't need the new schedule fields
        // since it is meant to be a simplified log.
        // Compute status similar to RFID flow using start_time with 15-min grace
        $graceMinutes = 15;
        $startTimeForStatus = $schedule['start_time'] ?? $start_time;
        $status = 'Present';
        if (!empty($startTimeForStatus)) {
            $lateThreshold = strtotime($startTimeForStatus) + ($graceMinutes * 60);
            if (strtotime($attendance_timestamp) > $lateThreshold) {
                $status = 'Late';
            }
        }

        $sql = "INSERT INTO attendance_logs 
                (faculty_id, schedule_id, log_timestamp, log_type, status)
                VALUES 
                (:faculty_id, :schedule_id, :log_timestamp, :log_type, :status)";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':faculty_id'      => $faculty_id, 
            ':schedule_id'     => $schedule_id, 
            ':log_timestamp'   => $attendance_timestamp,
            ':log_type'        => 'MANUAL',
            ':status'          => $status
        ]);

        $_SESSION['message'] = [
            'type' => 'success',
            'text' => 'Attendance Submitted Successfully!'
        ];
        header("Location: mannual_attendance.php");
        exit();

    } catch (Exception $e) {
        $_SESSION['message'] = [
            'type' => 'danger',
            'text' => 'Error saving attendance: ' . $e->getMessage()
        ];
        header("Location: mannual_attendance.php");
        exit();
    }
} else {
    header("Location: mannual_attendance.php");
    exit();
}