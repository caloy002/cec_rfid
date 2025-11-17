<?php
require_once __DIR__ . '/../includes/db.php';
session_start();

if (isset($_GET['id'])) {
    $class_id = $_GET['id'];

    try {
        $stmt = $pdo->prepare("DELETE FROM class_schedules WHERE id = ?");
        $stmt->execute([$class_id]);

        $_SESSION['message'] = [
            'type' => 'success', 
            'text' => 'Class deleted successfully!'
        ];
    } catch (PDOException $e) {
        $_SESSION['message'] = [
            'type' => 'error', 
            'text' => 'Database error: ' . $e->getMessage()
        ];
    }
}

header("Location: class_sched.php");
exit;
?>