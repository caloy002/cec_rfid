<?php
require_once __DIR__ . "/../includes/db.php"; // adjust path if needed


if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $name     = trim($_POST['name']);
    $email    = trim($_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $role     = $_POST['role'];

    // Check if passwords match
    if ($password !== $confirm_password) {
        die("❌ Passwords do not match. <a href='register.php'>Go back</a>");
    }

    // Check if email already exists
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);

    if ($stmt->rowCount() > 0) {
        die("❌ Email already registered. <a href='register.php'>Go back</a>");
    }

    // Hash password
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);

    // Insert new user
    $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)");
    $result = $stmt->execute([$name, $email, $hashed_password, $role]);

    if ($result) {
        echo "✅ Registration successful. <a href='login.php'>Login here</a>";
    } else {
        echo "❌ Something went wrong. Please try again.";
    }
} else {
    header("Location: register.php");
    exit();
}
?>
