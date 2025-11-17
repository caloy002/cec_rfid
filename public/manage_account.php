<?php
require_once __DIR__ . '/../includes/db.php';
session_start();

// Redirect if no user ID is provided
if (!isset($_GET['id']) && !isset($_POST['user_id'])) {
    header("Location: acc_mgt.php");
    exit;
}

$userId = isset($_GET['id']) ? $_GET['id'] : $_POST['user_id'];
$success_message = '';
$error_message = '';

// Check for success or error messages from redirection
if (isset($_SESSION['message'])) {
    if ($_SESSION['message']['type'] === 'success') {
        $success_message = $_SESSION['message']['text'];
    } else {
        $error_message = $_SESSION['message']['text'];
    }
    unset($_SESSION['message']); // Clear the message after displaying it
}

// Handle form submission for updating the account
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_account'])) {
    $fullname = trim($_POST['fullname']);
    $email = trim($_POST['email']);
    $role = $_POST['role'];
    $newPassword = $_POST['new_password'];
    $confirmPassword = $_POST['confirm_password'];

    // Basic validation for name, email, and role
    if (empty($fullname) || empty($email) || empty($role)) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'All fields are required.'];
        header("Location: manage_account.php?id=" . $userId);
        exit;
    }

    $passwordUpdate = false;
    $hashedPassword = null;

    // Check if new password fields are filled
    if (!empty($newPassword) || !empty($confirmPassword)) {
        $passwordUpdate = true;
        if ($newPassword !== $confirmPassword) {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'New passwords do not match.'];
            header("Location: manage_account.php?id=" . $userId);
            exit;
        }

        // Hash the new password
        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
        if ($hashedPassword === false) {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'Password hashing failed.'];
            header("Location: manage_account.php?id=" . $userId);
            exit;
        }
    }

    try {
        if ($passwordUpdate) {
            // Update name, email, role, AND password
            $stmt = $pdo->prepare("UPDATE users SET name = ?, email = ?, role = ?, password = ? WHERE id = ?");
            $stmt->execute([$fullname, $email, $role, $hashedPassword, $userId]);
        } else {
            // Only update name, email, and role
            $stmt = $pdo->prepare("UPDATE users SET name = ?, email = ?, role = ? WHERE id = ?");
            $stmt->execute([$fullname, $email, $role, $userId]);
        }

        $_SESSION['message'] = ['type' => 'success', 'text' => 'Account updated successfully!'];
        header("Location: acc_mgt.php"); // Redirect back to the main management page
        exit;
    } catch (PDOException $e) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Failed to update account. Please try again.'];
        error_log("Update error: " . $e->getMessage());
        header("Location: manage_account.php?id=" . $userId);
        exit;
    }
}

// Fetch user data for the form (this part remains the same)
try {
    $stmt = $pdo->prepare("SELECT id, name, email, role FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    // If no user found, redirect
    if (!$user) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'User not found.'];
        header("Location: acc_mgt.php");
        exit;
    }
} catch (PDOException $e) {
    $_SESSION['message'] = ['type' => 'error', 'text' => 'Database error. Failed to retrieve user data.'];
    error_log("Fetch error: " . $e->getMessage());
    header("Location: acc_mgt.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <title>Manage Account</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet" />
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        body { background: #f4f6f9; font-family: "Poppins", sans-serif; color: #333; }
        header { background: linear-gradient(90deg, #ffb703, #ffd60a); padding: 10px 25px; display: flex; align-items: center; justify-content: space-between; height: 60px; box-shadow: 0 3px 6px rgba(0,0,0,0.1); position: fixed; top: 0; width: 100%; z-index: 999; }
        header img { height: 60px;  }
        header .user { display: flex; align-items: center; gap: 10px; font-weight: 600; font-size: 14px; color: #222; }
        .main-content { margin-top: 60px; transition: margin-left 0.3s ease-in-out; padding: 20px; }
        .menu-bar { background: #ffffff; padding: 12px 20px; display: flex; align-items: center; box-shadow: 0 2px 6px rgba(0,0,0,.08); border-radius: 12px; margin-bottom: 20px; }
        .menu-icon { font-size: 22px; margin-right: 15px; cursor: pointer; color: #444; }
        .menu-title { font-size: 18px; font-weight: 600; margin: 0; }
        .card { border-radius: 15px; box-shadow: 0 4px 8px rgba(0,0,0,.1); border: none; background: #fff; }
        .btn-update { background: #ffb703; color: white; border: none; }
        .btn-update:hover { background: #e0a800; }
        .btn-back { background: #6c757d; color: white; border: none; }
        .btn-back:hover { background: #5a6268; }
        .form-feedback { font-size: 12px; margin-top: 5px; }
        
        /* New styles for form sizing and centering */
        .form-container {
            display: flex;
            justify-content: center;
            align-items: flex-start; /* Aligns content to the top */
            min-height: calc(100vh - 80px); /* Adjust height to fill space below header */
            padding-top: 20px; /* Space from the menu bar */
        }
        .form-card {
            width: 100%;
            max-width: 600px; /* Limits the form's maximum width */
        }
    </style>
</head>
<body>
<header>
    <div class="d-flex align-items-center">
        <img src="logo1.png" alt="CEC Logo" />
        <img src="logo2.png" alt="University Logo" class="ms-2" />
    </div>
    <div class="user">
        <i class="fas fa-user-circle fa-2x"></i> Admin
    </div>
</header>

<div class="main-content" id="main">
    <div class="menu-bar">
        <a href="acc_mgt.php" class="text-decoration-none text-dark">
            <i class="fas fa-arrow-left menu-icon"></i>
        </a>
        <h4 class="menu-title">Edit Account: <?= htmlspecialchars($user['name']) ?></h4>
    </div>
    
    <div class="form-container">
        <div class="form-card">
            <?php if ($success_message): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?= htmlspecialchars($success_message) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            <?php if ($error_message): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?= htmlspecialchars($error_message) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            
            <div class="card p-4">
                <form method="post" action="">
                    <input type="hidden" name="user_id" value="<?= htmlspecialchars($user['id']) ?>">
                    <div class="mb-3">
                        <label for="fullname" class="form-label">Full Name</label>
                        <input type="text" name="fullname" id="fullname" class="form-control" value="<?= htmlspecialchars($user['name']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="email" class="form-label">Email</label>
                        <input type="email" name="email" id="email" class="form-control" value="<?= htmlspecialchars($user['email']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label for="role" class="form-label">Role</label>
                        <select name="role" id="role" class="form-select" required>
                            <option value="Admin" <?= ($user['role'] == 'Admin') ? 'selected' : '' ?>>Admin</option>
                            <option value="Attendance Monitoree" <?= ($user['role'] == 'Attendance Monitoree') ? 'selected' : '' ?>>Attendance Monitoree</option>
                            <option value="Dean of CEC" <?= ($user['role'] == 'Dean of CEC') ? 'selected' : '' ?>>Dean of CEC</option>
                        </select>
                    </div>
                    
                    <hr>
                    <h5>Password Reset (Optional)</h5>
                    <p class="text-muted">Fill these fields to change the user's password.</p>
                    <div class="mb-3">
                        <label for="new_password" class="form-label">New Password</label>
                        <div class="input-group">
                            <input type="password" name="new_password" id="new_password" class="form-control">
                            <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('new_password', 'new-password-toggle')">
                                <i class="fas fa-eye" id="new-password-toggle"></i>
                            </button>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="confirm_password" class="form-label">Confirm New Password</label>
                        <div class="input-group">
                            <input type="password" name="confirm_password" id="confirm_password" class="form-control">
                            <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('confirm_password', 'confirm-password-toggle')">
                                <i class="fas fa-eye" id="confirm-password-toggle"></i>
                            </button>
                        </div>
                        <div id="password-feedback" class="form-feedback"></div>
                    </div>
                    
                    <div class="d-flex justify-content-end">
                        <a href="acc_mgt.php" class="btn btn-back me-2">Back</a>
                        <button type="submit" name="update_account" class="btn btn-update">Update Account</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    // Password toggle functionality
    function togglePassword(inputId, iconId) {
        const passwordInput = document.getElementById(inputId);
        const toggleIcon = document.getElementById(iconId);
        
        if (passwordInput.type === 'password') {
            passwordInput.type = 'text';
            toggleIcon.classList.remove('fa-eye');
            toggleIcon.classList.add('fa-eye-slash');
        } else {
            passwordInput.type = 'password';
            toggleIcon.classList.remove('fa-eye-slash');
            toggleIcon.classList.add('fa-eye');
        }
    }

    document.getElementById("new_password").addEventListener("input", validatePasswords);
    document.getElementById("confirm_password").addEventListener("input", validatePasswords);

    function validatePasswords() {
        const newPassword = document.getElementById("new_password").value;
        const confirmPassword = document.getElementById("confirm_password").value;
        const feedback = document.getElementById("password-feedback");

        // Only show feedback if both fields have content
        if (newPassword.length > 0 || confirmPassword.length > 0) {
            if (newPassword !== confirmPassword) {
                feedback.textContent = "Passwords do not match.";
                feedback.style.color = "red";
            } else {
                feedback.textContent = "Passwords match.";
                feedback.style.color = "green";
            }
        } else {
            feedback.textContent = "";
        }
    }
</script>

</body>
</html>