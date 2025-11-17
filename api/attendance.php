<?php
require_once __DIR__ . '/../includes/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rfid = trim($_POST['rfid'] ?? '');

    if ($rfid === '') {
        echo json_encode(['status' => 'error', 'message' => 'No RFID provided']);
        exit;
    }

    $stmt = $pdo->prepare("SELECT faculty_id FROM rfid_tags WHERE rfid_uid = ?");
    $stmt->execute([$rfid]);
    $faculty = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$faculty) {
        echo json_encode(['status' => 'pending', 'message' => 'Unregistered card']);
        exit;
    }

    $insert = $pdo->prepare("INSERT INTO attendance_logs (faculty_id, schedule_id, log_timestamp, status, log_type) VALUES (:faculty_id, NULL, NOW(), 'Present', 'RFID')");
    $insert->execute([':faculty_id' => $faculty['faculty_id']]);

    echo json_encode(['status' => 'success', 'message' => 'Attendance logged']);
}
