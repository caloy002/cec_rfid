<?php
require_once __DIR__ . '/../includes/db.php';
session_start();

// Check if ID is passed
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $userId = (int) $_GET['id'];

    try {
        // Prevent deleting your own account (optional safeguard)
        if (isset($_SESSION['user_id']) && $_SESSION['user_id'] == $userId) {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'You cannot delete your own account.'];
            header("Location: acc_mgt.php");
            exit;
        }

        // Delete user
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
        $stmt->execute([$userId]);

        if ($stmt->rowCount() > 0) {
            $_SESSION['message'] = ['type' => 'success', 'text' => 'Account removed successfully.'];
        } else {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'Account not found or could not be deleted.'];
        }
    } catch (PDOException $e) {
        error_log("Delete error: " . $e->getMessage());
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Database error while deleting account.'];
    }
} else {
    $_SESSION['message'] = ['type' => 'error', 'text' => 'Invalid account ID.'];
}

header("Location: acc_mgt.php");
exit;
