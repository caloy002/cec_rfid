<?php
require_once __DIR__ . '/../includes/db.php';
session_start();

// Session Check and User Data Fetch
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: login.php'); 
    exit;
}

// Get user data from session
$user_name = $_SESSION['user_name'] ?? 'User';
$user_role = $_SESSION['user_role'] ?? 'Role Undefined';

// Role-based Access Control - Only Attendance Monitoree can access
if ($user_role !== 'Attendance Monitoree') {
    switch ($user_role) {
        case 'Faculty':
            header('Location: faculty_page.php');
            break;
        case 'Course Secretary':
            header('Location: secretary_page.php');
            break;
        case 'Dean of CEC':
            header('Location: dean_report.php');
            break;
        default:
            header('Location: login.php');
            break;
    }
    exit;
}

// Define allowed roles
$allowed_roles = [
    'Attendance Monitoree',
    'Dean of CEC',
    'Faculty',
    'Course Secretary'
];

// Initialize message variables
$success_message = '';
$error_message = '';

// Check for success or error messages from redirection
if (isset($_SESSION['message'])) {
    if ($_SESSION['message']['type'] === 'success') {
        $success_message = $_SESSION['message']['text'];
    } else {
        $error_message = $_SESSION['message']['text'];
    }
    unset($_SESSION['message']);
}

// Get user ID from POST data
$user_id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

if ($user_id <= 0) {
    $_SESSION['message'] = ['type' => 'error', 'text' => 'Invalid user ID.'];
    header("Location: acc_mgt.php");
    exit;
}

// Fetch existing user data
try {
    $stmt = $pdo->prepare("SELECT id, name, email, role, employee_id FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'User not found.'];
        header("Location: acc_mgt.php");
        exit;
    }
} catch (PDOException $e) {
    $_SESSION['message'] = ['type' => 'error', 'text' => 'Database error: ' . $e->getMessage()];
    error_log("Update account fetch error: " . $e->getMessage());
    header("Location: acc_mgt.php");
    exit;
}

// Handle update form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_account'])) {
    $firstname = trim($_POST['firstname'] ?? '');
    $middlename = trim($_POST['middlename'] ?? '');
    $lastname = trim($_POST['lastname'] ?? '');
    $name_parts = array_filter([$firstname, $middlename, $lastname]);
    $fullname = implode(' ', $name_parts);
    // Normalize whitespace in full name
    $fullname = preg_replace('/\s+/', ' ', trim($fullname));
    $email = trim($_POST['email']);
    $role = $_POST['role'];
    $new_password = $_POST['new_password'] ?? '';
    $confirm_new_password = $_POST['confirm_new_password'] ?? '';

    // Basic validation
    if (empty($firstname) || empty($lastname) || empty($email) || empty($role)) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'First Name, Last Name, Email, and Role are required.'];
        header("Location: acc_mgt.php");
        exit;
    }

    // Role validation
    if (!in_array($role, $allowed_roles)) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Invalid role selected.'];
        header("Location: acc_mgt.php");
        exit;
    }

    // Email validation
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Please enter a valid email address.'];
        header("Location: acc_mgt.php");
        exit;
    }

    // Password validation (if provided)
    if (!empty($new_password) || !empty($confirm_new_password)) {
        if ($new_password !== $confirm_new_password) {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'New passwords do not match.'];
            header("Location: acc_mgt.php");
            exit;
        }
        
        if (strlen($new_password) < 6) {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'Password must be at least 6 characters long.'];
            header("Location: acc_mgt.php");
            exit;
        }
    }

    try {
        // Check if email already exists for another user
        $stmt_check = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
        $stmt_check->execute([$email, $user_id]);
        if ($stmt_check->fetch()) {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'Email already exists for another user.'];
            header("Location: acc_mgt.php");
            exit;
        }

        // Check if name already exists for another user (case-insensitive, whitespace-normalized exact match)
        $normalized = mb_strtolower($fullname);
        $stmt_check_name = $pdo->prepare("SELECT id FROM users WHERE LOWER(TRIM(REPLACE(REPLACE(REPLACE(name, '\\t', ' '), '\\n', ' '), '  ', ' '))) = ? AND id != ?");
        $stmt_check_name->execute([$normalized, $user_id]);
        if ($stmt_check_name->fetch()) {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'Name already exists for another user.'];
            header("Location: acc_mgt.php");
            exit;
        }

        // Prepare update query
        if (!empty($new_password)) {
            // Update with new password
            $hashedPassword = password_hash($new_password, PASSWORD_DEFAULT);
            
            if ($hashedPassword === false) {
                $_SESSION['message'] = ['type' => 'error', 'text' => 'Password hashing failed.'];
                header("Location: acc_mgt.php");
                exit;
            }

            $stmt = $pdo->prepare("UPDATE users SET name = ?, email = ?, role = ?, password = ? WHERE id = ?");
            $stmt->execute([$fullname, $email, $role, $hashedPassword, $user_id]);
        } else {
            // Update without changing password
            $stmt = $pdo->prepare("UPDATE users SET name = ?, email = ?, role = ? WHERE id = ?");
            $stmt->execute([$fullname, $email, $role, $user_id]);
        }

        // Keep RFID management (faculties table) in sync when editing Faculty accounts
        if ($role === 'Faculty') {
            try {
                $old_email = $user['email'];
                $employee_id_existing = $user['employee_id'] ?? null;

                // Split name for faculties table
                $first_name_sync = $firstname;
                $middle_name_sync = $middlename;
                $last_name_sync = $lastname;

                // Prefer matching by employee_id, fallback to previous email
                if (!empty($employee_id_existing)) {
                    $stmt_sync = $pdo->prepare("UPDATE faculties SET first_name = ?, middle_name = ?, last_name = ?, email = ? WHERE employee_id = ?");
                    $stmt_sync->execute([$first_name_sync, $middle_name_sync, $last_name_sync, $email, $employee_id_existing]);
                    if ($stmt_sync->rowCount() === 0 && !empty($old_email)) {
                        $stmt_sync2 = $pdo->prepare("UPDATE faculties SET first_name = ?, middle_name = ?, last_name = ?, email = ? WHERE email = ?");
                        $stmt_sync2->execute([$first_name_sync, $middle_name_sync, $last_name_sync, $email, $old_email]);
                    }
                } elseif (!empty($old_email)) {
                    $stmt_sync2 = $pdo->prepare("UPDATE faculties SET first_name = ?, middle_name = ?, last_name = ?, email = ? WHERE email = ?");
                    $stmt_sync2->execute([$first_name_sync, $middle_name_sync, $last_name_sync, $email, $old_email]);
                }
            } catch (PDOException $e) {
                error_log('Faculties sync failed: ' . $e->getMessage());
            }
        }

        if ($stmt->rowCount() > 0) {
            $_SESSION['message'] = ['type' => 'success', 'text' => 'Account updated successfully!'];
        } else {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'No changes were made to the account.'];
        }

    } catch (PDOException $e) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Failed to update account. Please try again.'];
        error_log("Update account error: " . $e->getMessage());
    }

    header("Location: acc_mgt.php");
    exit;
}

// If we reach here, it means we're displaying the form (GET request or no POST data)
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Update Account | CEC AttendEase</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap');

        :root {
            --gold-yellow: #FFC107;
            --deep-black: #212529;
            --card-bg-light: #fff;
            --darker-gold: #ffb800;
            --header-color-light: #FFD966;
            --header-color-mid: #FFC000;
            --header-color-dark: #CCA300;
            --main-content-bg-light: #FFFFF0;
            --main-content-bg-dark: #FFF8E1;
        }

        body {
            font-family: "Poppins", sans-serif;
            color: var(--deep-black);
            background: linear-gradient(135deg, var(--main-content-bg-light), var(--main-content-bg-dark));
            min-height: 100vh;
            padding: 20px 0;
        }

        .container {
            max-width: 800px;
        }

        .card-box {
            background: linear-gradient(135deg, rgba(255,255,255,0.95) 0%, rgba(248,249,250,0.95) 100%);
            border: none;
            border-radius: 20px;
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.12);
            padding: 30px;
            border-top: 6px solid var(--darker-gold);
            backdrop-filter: saturate(140%) blur(8px);
            position: relative;
            overflow: hidden;
        }

        .card-box::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 6px;
            background: linear-gradient(90deg, #FFC107 0%, #FFD966 50%, #FFC107 100%);
            opacity: 0.9;
        }

        .section-title {
            font-size: 1.8rem;
            font-weight: 800;
            color: var(--deep-black);
            margin-bottom: 25px;
            text-shadow: 0 2px 4px rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
        }

        .section-title i {
            margin-right: 12px;
            color: var(--darker-gold);
            font-size: 1.5rem;
        }

        .form-label {
            font-weight: 600;
            color: var(--deep-black);
            margin-bottom: 8px;
            font-size: 0.95rem;
        }

        .form-control, .form-select {
            border: 2px solid rgba(0,0,0,0.1);
            border-radius: 10px;
            padding: 12px 15px;
            font-size: 0.95rem;
            transition: all 0.3s ease;
            background: rgba(255,255,255,0.9);
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--darker-gold);
            box-shadow: 0 0 0 0.2rem rgba(255, 193, 7, 0.25);
            background: rgba(255,255,255,1);
        }

        .btn-update {
            background: linear-gradient(135deg, #FFC107 0%, #FFD966 100%);
            color: var(--deep-black);
            font-weight: 700;
            border: none;
            border-radius: 10px;
            padding: 12px 25px;
            box-shadow: 0 4px 15px rgba(255, 193, 7, 0.3);
            transition: all 0.3s ease;
        }

        .btn-update:hover {
            background: linear-gradient(135deg, #E6B800 0%, #FFC107 100%);
            transform: translateY(-1px);
            box-shadow: 0 6px 20px rgba(255, 193, 7, 0.4);
            color: var(--deep-black);
        }

        .btn-back {
            background: linear-gradient(135deg, var(--deep-black) 0%, #495057 100%);
            color: var(--card-bg-light);
            border: none;
            border-radius: 10px;
            padding: 12px 25px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-back:hover {
            background: linear-gradient(135deg, #495057 0%, var(--deep-black) 100%);
            transform: translateY(-1px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
            color: var(--card-bg-light);
        }

        .alert {
            border-radius: 10px;
            border: none;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }

        .password-section {
            background: rgba(255, 193, 7, 0.05);
            border-radius: 10px;
            padding: 20px;
            margin-top: 20px;
            border-left: 4px solid var(--darker-gold);
        }

        .password-section h6 {
            color: var(--deep-black);
            font-weight: 600;
            margin-bottom: 10px;
        }

        .input-group .btn {
            border-color: rgba(0,0,0,0.1);
        }

        .input-group .btn:hover {
            background-color: rgba(0,0,0,0.05);
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="card-box">
            <h2 class="section-title">
                <i class="fas fa-user-edit"></i>
                Update Account: <?= htmlspecialchars($user['name']) ?>
            </h2>

            <?php if ($success_message): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i>
                    <?= htmlspecialchars($success_message) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if ($error_message): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i>
                    <?= htmlspecialchars($error_message) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <form method="post">
                <input type="hidden" name="id" value="<?= htmlspecialchars($user['id']) ?>">
                
                <div class="row g-3">
                    <?php
                        $nameTokens = preg_split('/\s+/', trim($user['name']));
                        $uFirst = $nameTokens[0] ?? '';
                        $uLast = '';
                        $uMiddle = '';
                        if (count($nameTokens) >= 2) {
                            $uLast = array_pop($nameTokens);
                            $uFirst = array_shift($nameTokens) ?: $uFirst;
                            $uMiddle = implode(' ', $nameTokens);
                        }
                    ?>
                    <div class="col-md-4">
                        <label class="form-label">First Name</label>
                        <input type="text" name="firstname" class="form-control" 
                               value="<?= htmlspecialchars($uFirst) ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Middle Name (Optional)</label>
                        <input type="text" name="middlename" class="form-control" 
                               value="<?= htmlspecialchars($uMiddle) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Last Name</label>
                        <input type="text" name="lastname" class="form-control" 
                               value="<?= htmlspecialchars($uLast ?: ($nameTokens[1] ?? '')) ?>" required>
                    </div>
                    
                    <div class="col-md-6">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control" 
                               value="<?= htmlspecialchars($user['email']) ?>" required>
                    </div>
                    
                    <div class="col-md-6">
                        <label class="form-label">Role</label>
                        <select name="role" class="form-select" required>
                            <?php foreach ($allowed_roles as $allowed_role): ?>
                                <option value="<?= htmlspecialchars($allowed_role) ?>" 
                                        <?= $user['role'] === $allowed_role ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($allowed_role) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-6">
                        <label class="form-label">Employee ID</label>
                        <input type="text" class="form-control" 
                               value="<?= htmlspecialchars($user['employee_id'] ?? 'N/A') ?>" 
                               readonly>
                        <small class="text-muted">Employee ID cannot be changed</small>
                    </div>
                </div>

                <div class="password-section">
                    <h6><i class="fas fa-key me-2"></i>Password Reset (Optional)</h6>
                    <small class="text-muted mb-3 d-block">Fill these fields only if you want to change the user's password.</small>
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">New Password</label>
                            <div class="input-group">
                                <input type="password" name="new_password" id="new-password" class="form-control">
                                <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('new-password', 'new-password-toggle')">
                                    <i class="fas fa-eye" id="new-password-toggle"></i>
                                </button>
                            </div>
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Confirm New Password</label>
                            <div class="input-group">
                                <input type="password" name="confirm_new_password" id="confirm-new-password" class="form-control">
                                <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('confirm-new-password', 'confirm-new-password-toggle')">
                                    <i class="fas fa-eye" id="confirm-new-password-toggle"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-between mt-4">
                    <a href="acc_mgt.php" class="btn btn-back">
                        <i class="fas fa-arrow-left me-2"></i>Back to Account Management
                    </a>
                    <button type="submit" name="update_account" class="btn btn-update">
                        <i class="fas fa-save me-2"></i>Update Account
                    </button>
                </div>
            </form>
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

        // Form validation
        document.querySelector('form').addEventListener('submit', function(e) {
            const newPassword = document.getElementById('new-password').value;
            const confirmPassword = document.getElementById('confirm-new-password').value;
            
            if (newPassword !== confirmPassword) {
                e.preventDefault();
                alert('New passwords do not match!');
                return false;
            }
            
            if (newPassword && newPassword.length < 6) {
                e.preventDefault();
                alert('Password must be at least 6 characters long!');
                return false;
            }
        });
    </script>
</body>
</html>
