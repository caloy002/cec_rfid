<?php
// login_process.php
require_once __DIR__ . '/../includes/db.php';
session_start();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    if (empty($email) || empty($password)) {
        $_SESSION['message'] = 'Email and password are required.';
        header('Location: login.php');
        exit;
    }

    try {
        // Prepare and execute the SQL query to find the user by email
        $stmt = $pdo->prepare("SELECT id, name, email, role, password FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        // Verify the password
        if ($user && password_verify($password, $user['password'])) {
            // Login successful. Set session variables.
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['logged_in'] = true; // 🌟 ADDED: Standard flag for checking login status

            // ➡️ Check the user's role and redirect accordingly
            if ($user['role'] === 'Faculty') {
                header('Location: faculty_page.php');
            } elseif ($user['role'] === 'Course Secretary') {
                header('Location: secretary_page.php');
            } elseif ($user['role'] === 'Dean of CEC') {
                header('Location: dean_report.php');
            } else {
                // Default redirection for other roles like 'Admin' and 'Attendance Monitoree'
                header('Location: dashboard.php');
            }
            exit;

        } else {
            // Login failed
            $_SESSION['message'] = 'Invalid email or password.';
            header('Location: login.php');
            exit;
        }

    } catch (PDOException $e) {
        // Handle database errors
        $_SESSION['message'] = 'An error occurred. Please try again later.';
        error_log("Login error: " . $e->getMessage());
        header('Location: login.php');
        exit;
    }
} else {
    // If someone tries to access this file directly via URL (not a POST request)
    header('Location: login.php');
    exit;
}
?>