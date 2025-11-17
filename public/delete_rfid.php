<?php
require_once __DIR__ . '/../includes/db.php';
session_start();

if (!isset($_GET['id'])) {
    $_SESSION['message'] = ['type' => 'error', 'text' => 'No RFID ID provided.'];
    header("Location: rfid_mgt.php");
    exit;
}

$rfid_id = intval($_GET['id']);

if ($rfid_id <= 0) {
    $_SESSION['message'] = ['type' => 'error', 'text' => 'Invalid RFID ID.'];
    header("Location: rfid_mgt.php");
    exit;
}

try {
    // Before deleting the RFID tag, get the faculty_id associated with it.
    $stmt_get_faculty_id = $pdo->prepare("SELECT faculty_id FROM rfid_tags WHERE id = ?");
    $stmt_get_faculty_id->execute([$rfid_id]);
    $result = $stmt_get_faculty_id->fetch(PDO::FETCH_ASSOC);

    if (!$result) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'RFID record not found.'];
        header("Location: rfid_mgt.php");
        exit;
    }

    $faculty_id = $result['faculty_id'];

    // Start a transaction to ensure both delete operations succeed or fail together.
    $pdo->beginTransaction();

    // Step 1: Delete the RFID tag record.
    $stmt_delete_rfid = $pdo->prepare("DELETE FROM rfid_tags WHERE id = ?");
    $stmt_delete_rfid->execute([$rfid_id]);

    // Step 2: Check if this faculty_id is associated with any other RFID tags.
    // If not, delete the faculty record as well to avoid orphaned data.
    $stmt_check_other_tags = $pdo->prepare("SELECT COUNT(*) FROM rfid_tags WHERE faculty_id = ?");
    $stmt_check_other_tags->execute([$faculty_id]);
    $tag_count = $stmt_check_other_tags->fetchColumn();

    if ($tag_count == 0) {
        $stmt_delete_faculty = $pdo->prepare("DELETE FROM faculties WHERE id = ?");
        $stmt_delete_faculty->execute([$faculty_id]);
    }

    $pdo->commit();

    $_SESSION['message'] = ['type' => 'success', 'text' => 'RFID record and associated faculty (if no other tags) deleted successfully.'];
    header("Location: rfid_mgt.php");
    exit;

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $_SESSION['message'] = ['type' => 'error', 'text' => 'Database error: ' . $e->getMessage()];
    error_log("RFID deletion error: " . $e->getMessage());
    header("Location: rfid_mgt.php");
    exit;
}
?>