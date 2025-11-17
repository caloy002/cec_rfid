<?php
// Ensure the path to your db.php is correct!
// If db.php is in the same directory, use this:
require_once __DIR__ . '/../includes/db.php'; 

// Set the response type to plain text for the ESP8266
header('Content-Type: text/plain'); 

// Set the correct timezone for accurate schedule matching.
// IMPORTANT: Change 'Asia/Manila' to your local timezone!
date_default_timezone_set('Asia/Manila'); 

// Check if data was sent via HTTP POST from the ESP8266
if (isset($_POST['rfid_uid']) && isset($_POST['reader_id'])) {
    
    // Sanitize and normalize input from the ESP8266
    $rfid_uid = strtoupper(trim($_POST['rfid_uid']));
    $reader_id = strtoupper(trim($_POST['reader_id']));
    
    // Get current date and time information
    $log_timestamp = date('Y-m-d H:i:s');
    $day_of_week = date('l'); // e.g., 'Wednesday'
    $current_time = date('H:i:s');

    // --- Start Database Transaction for safety ---
    try {
        $pdo->beginTransaction();

        // 1. Find the faculty_id using the rfid_uid from the rfid_tags table
        $stmt_faculty = $pdo->prepare("SELECT faculty_id FROM rfid_tags WHERE rfid_uid = ?");
        $stmt_faculty->execute([$rfid_uid]);
        $rfid_data = $stmt_faculty->fetch();

        if ($rfid_data) {
            $faculty_id = $rfid_data['faculty_id'];

            // 2. Find the active subject/schedule based on Faculty ID, Reader ID, Day, and Time
            $sql_schedule = "SELECT id AS schedule_id, subject_code, sub_code, assigned_room 
                             FROM class_schedules 
                             WHERE faculty_id = ? 
                             AND reader_id = ? 
                             AND day_of_week = ? 
                             AND start_time <= ? 
                             AND end_time >= ? 
                             LIMIT 1";
            
            $stmt_schedule = $pdo->prepare($sql_schedule);
            $stmt_schedule->execute([$faculty_id, $reader_id, $day_of_week, $current_time, $current_time]);
            $schedule_data = $stmt_schedule->fetch();

            if ($schedule_data) {
                // Schedule found! Log attendance.
                $schedule_id = $schedule_data['schedule_id'];
                $assigned_room = $schedule_data['assigned_room'];
                $status = 'Present';
                $log_type = 'IN';

                // 3. Insert the log into the attendance_logs table
                $sql_log = "INSERT INTO attendance_logs (faculty_id, schedule_id, log_timestamp, status, log_type) 
                            VALUES (?, ?, ?, ?, ?)";
                
                $stmt_log = $pdo->prepare($sql_log);
                $stmt_log->execute([$faculty_id, $schedule_id, $log_timestamp, $status, $log_type]);
                
                // Commit the transaction to save changes
                $pdo->commit();
                echo "SUCCESS: Logged attendance for Faculty ID: " . $faculty_id . " in room: " . $assigned_room;
                
            } else {
                // No active schedule found
                $pdo->rollBack();
                echo "ERROR: No active schedule found for Faculty ID: " . $faculty_id . " at reader: " . $reader_id . " at this time.";
            }

        } else {
            // RFID UID is not registered
            $pdo->rollBack();
            echo "ERROR: RFID UID not found: " . $rfid_uid;
        }

    } catch (PDOException $e) {
        // Handle any database errors
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        // Log the detailed error on the server side (for debugging)
        error_log("DB Error in attendance logging: " . $e->getMessage()); 
        // Return a generic error to the ESP8266
        echo "ERROR: Database operation failed. Check server logs.";
    }

} else {
    // Request was not a valid POST request
    echo "ERROR: Invalid request. Missing rfid_uid or reader_id.";
}
?>