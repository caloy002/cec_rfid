<?php
// Make sure this path correctly points to your database connection file
require_once __DIR__ . '/../includes/db.php'; 
session_start();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_class'])) {
    // 1. Get and trim data from POST
    $id = trim($_POST['id']);
    $course_code = trim($_POST['course_code'] ?? '');
    $subject_code = trim($_POST['sub_code'] ?? '');
    $subject_name = trim($_POST['subject_name'] ?? '');
    $faculty_id = trim($_POST['faculty_id']);
    $year_section = trim($_POST['year_section']);
    $assigned_room = trim($_POST['assigned_room']);
    $reader_id = trim($_POST['reader_id']);
    $day_of_week = trim($_POST['day_of_week']);
    $start_time = trim($_POST['start_time']);
    $end_time = trim($_POST['end_time']);

    // Basic Validation
    if (
        empty($id) || empty($course_code) || empty($subject_code) || empty($subject_name) ||
        empty($faculty_id) || empty($assigned_room) || empty($reader_id) ||
        empty($day_of_week) || empty($start_time) || empty($end_time)
    ) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'All fields are required to update the class.'];
        header("Location: class_sched.php");
        exit;
    }

    try {
        $pdo->beginTransaction(); 

        // Prepare and execute the UPDATE statement
        $stmt_update = $pdo->prepare("
            UPDATE class_schedules 
            SET 
                sub_code = ?,
                subject_code = ?,
                subject_name = ?,
                course_code = ?,
                faculty_id = ?, 
                year_section = ?, 
                assigned_room = ?, 
                day_of_week = ?, 
                start_time = ?, 
                end_time = ?, 
                reader_id = ? 
            WHERE id = ?
        ");
        $stmt_update->execute([
            $subject_code,
            $subject_code,
            $subject_name,
            $course_code,
            $faculty_id,
            $year_section, 
            $assigned_room,
            $day_of_week,
            $start_time,
            $end_time,
            $reader_id,
            $id // The class ID used for the WHERE clause
        ]);
        
        $pdo->commit();

        $_SESSION['message'] = ['type' => 'success', 'text' => 'Class schedule **updated successfully!**'];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Update failed due to a database error. ' . $e->getMessage()];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Database error: ' . $e->getMessage()];
    }

    header("Location: class_sched.php");
    exit;
} else {
    // Redirect if accessed directly without POST data
    $_SESSION['message'] = ['type' => 'error', 'text' => 'Invalid request to update class.'];
    header("Location: class_sched.php");
    exit;
}
?>