<?php
// auto_absent_optimized.php
// Automatically records "Absent" when class schedule ends and no RFID tap or manual attendance exists.

date_default_timezone_set('Asia/Manila');

// 🗄 Database Connection
// NOTE: Your database dump header shows "Host: 127.0.0.1:3307" — use that port if MySQL is running on 3307
$host = "127.0.0.1";
$port = 3307; // change if your MySQL uses a different port (default is 3306)
$user = "root";
$pass = "";
$db   = "cec_attendance";

try {
    // Include explicit port in DSN to avoid "connection refused" when MySQL listens on non-default port
    $dsn = "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4";
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    // Provide a helpful error message and log it to the debug log
    $msg = "Database connection failed: " . $e->getMessage() . " (host={$host}, port={$port}, db={$db})";
    // Write to both php error log and file log if available
    error_log($msg);
    if (function_exists('logMsg')) {
        logMsg($msg);
    }
    // Stop execution with a clear message for local debugging
    die($msg);
}

// Current day/time setup
$today = date('l'); // e.g., Monday, Tuesday
$now   = new DateTime();
$date  = $now->format('Y-m-d');

// Configuration: grace period (minutes) after schedule end before marking absent
$grace_minutes = 5;

// File log for easier debugging alongside PHP error log
$logFile = __DIR__ . '/auto_absent.log';
function logMsg($msg) {
    global $logFile;
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $msg;
    error_log($line);
    @file_put_contents($logFile, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
}

// 🔍 Fetch all class schedules for today that already ended
$query = $pdo->prepare("
    SELECT cs.id, cs.faculty_id, cs.subject_code, cs.sub_code, cs.start_time, cs.end_time,
           f.employee_id
    FROM class_schedules cs
    INNER JOIN faculties f ON f.id = cs.faculty_id
    WHERE cs.day_of_week = ? AND cs.end_time < ?
");
$query->execute([$today, $now->format('H:i:s')]);
logMsg("🔎 Query params: day={$today}, now=" . $now->format('H:i:s'));
$schedules = $query->fetchAll(PDO::FETCH_ASSOC);
logMsg("✅ Fetched schedules for {$today}: " . count($schedules));

foreach ($schedules as $sched) {
    $faculty_id   = $sched['faculty_id'];
    $schedule_id  = $sched['id'];
    $employee_id  = $sched['employee_id'];
    $subject_code = $sched['subject_code'] ?: ($sched['sub_code'] ?? '');
    $start_time   = $sched['start_time'];
    $end_time     = $sched['end_time'];

    // Build full datetime objects for the schedule window
    $scheduleStart = DateTime::createFromFormat('Y-m-d H:i:s', $date . ' ' . $start_time);
    $scheduleEnd   = DateTime::createFromFormat('Y-m-d H:i:s', $date . ' ' . $end_time);

    if (!$scheduleStart || !$scheduleEnd) {
        error_log("⚠️ Invalid schedule times for schedule id {$sched['id']}");
        continue;
    }

    // Only process if current time is after schedule end + grace period
    $scheduleEndWithGrace = clone $scheduleEnd;
    $scheduleEndWithGrace->modify("+{$grace_minutes} minutes");
    if ($now < $scheduleEndWithGrace) {
        error_log("⏳ Skipping schedule {$sched['id']} - still within end+grace ({$scheduleEndWithGrace->format('H:i:s')})");
        continue;
    }

        // 🧩 1. Check for any existing attendance record (Present, Absent, etc.) within the schedule window
        $checkExisting = $pdo->prepare(
            "SELECT COUNT(*) FROM attendance_logs
             WHERE faculty_id = ? AND schedule_id = ?
               AND log_timestamp BETWEEN ? AND ?"
        );
        $checkExisting->execute([
            $faculty_id,
            $schedule_id,
            $scheduleStart->format('Y-m-d H:i:s'),
            $scheduleEnd->format('Y-m-d H:i:s')
        ]);
        $alreadyRecorded = (int)$checkExisting->fetchColumn();

        if ($alreadyRecorded > 0) {
            error_log("⏭️ Skipping Faculty {$faculty_id} - attendance already recorded for this schedule window.");
            continue;
        }

    // 🧩 2. Check if faculty tapped RFID between start and end time (Present) within schedule window
    $checkRFID = $pdo->prepare(
        "SELECT COUNT(*) FROM attendance_logs
         WHERE faculty_id = ? AND schedule_id = ?
           AND log_timestamp BETWEEN ? AND ?
           AND status = 'Present'"
    );
    $checkRFID->execute([
        $faculty_id,
        $schedule_id,
        $scheduleStart->format('Y-m-d H:i:s'),
        $scheduleEnd->format('Y-m-d H:i:s')
    ]);
    $hasRFID = (int)$checkRFID->fetchColumn();

    // 🧩 3. Check if manual attendance exists within schedule window
    $checkManual = $pdo->prepare(
        "SELECT COUNT(*) FROM mannual_attendance
         WHERE employee_id = ? AND sub_code = ?
           AND attendance_timestamp BETWEEN ? AND ?"
    );
    $checkManual->execute([
        $employee_id,
        $subject_code,
        $scheduleStart->format('Y-m-d H:i:s'),
        $scheduleEnd->format('Y-m-d H:i:s')
    ]);
    $hasManual = (int)$checkManual->fetchColumn();

    // 🧩 4. If neither RFID nor manual attendance found → mark as Absent
    if ($hasRFID == 0 && $hasManual == 0) {
        // Explicit idempotency: skip if an Auto absent already exists for this schedule
        $checkAuto = $pdo->prepare("SELECT COUNT(*) FROM attendance_logs WHERE schedule_id = ? AND log_type = 'Auto'");
        $checkAuto->execute([$schedule_id]);
        $hasAuto = (int)$checkAuto->fetchColumn();
        if ($hasAuto > 0) {
            logMsg("⏭️ Auto absent already exists for schedule {$schedule_id} (faculty {$faculty_id}). Skipping.");
            continue;
        }

        try {
            $insertAbsent = $pdo->prepare("\n                INSERT INTO attendance_logs (faculty_id, schedule_id, log_timestamp, status, log_type)\n                VALUES (?, ?, NOW(), 'Absent', 'Auto')\n            ");
            $insertAbsent->execute([$faculty_id, $schedule_id]);
            $lastId = $pdo->lastInsertId();
            logMsg("🚨 Marked Absent (id={$lastId}) → Faculty ID: {$faculty_id}, Schedule ID: {$schedule_id}");
        } catch (PDOException $e) {
            logMsg("❌ Insert error (Faculty {$faculty_id}, Schedule {$schedule_id}): " . $e->getMessage());
        }
    } else {
        logMsg("✅ Faculty {$faculty_id} already has attendance (RFID: {$hasRFID}, Manual: {$hasManual}).");
    }
}

echo "<hr>✅ Attendance check complete for {$date} ({$today}).";
?>
