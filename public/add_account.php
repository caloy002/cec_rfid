<?php
require_once __DIR__ . '/../includes/db.php';
session_start();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $name     = trim($_POST['name']);
    $username = trim($_POST['username']);
    $email    = trim($_POST['email']);
    $role     = trim($_POST['role']);
    $password = "12345678"; // Set default password

    try {
        $hashedPassword = password_hash($password, PASSWORD_BCRYPT);

        $stmt = $pdo->prepare("INSERT INTO users (name, username, email, role, password) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$name, $username, $email, $role, $hashedPassword]);

        $_SESSION['success'] = "Account added successfully!";
    } catch (PDOException $e) {
        $_SESSION['error'] = "Database error: " . $e->getMessage();
    }
}

header("Location: acc_mgt.php");
exit;
?>
