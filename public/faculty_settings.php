<?php
/**
 * CEC RFID Attendance Management System - Faculty Settings Page
 */
require_once __DIR__ . '/../includes/db.php';
session_start();

// Session check
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: login.php');
    exit;
}

// Role-based access restriction
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'Faculty') {
    header('Location: unauthorized.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'] ?? 'Faculty';
$user_role = $_SESSION['user_role'] ?? 'Faculty';

$message = '';
$message_type = '';

$is_faculty = false;
$faculty_id = null;
$user_data = [];

try {
    // Fetch current user details from the 'users' table
    $stmt_user = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt_user->execute([$user_id]);
    $user_data = $stmt_user->fetch(PDO::FETCH_ASSOC);

    if (!$user_data) {
        session_destroy();
        header('Location: login.php');
        exit;
    }

    // Attempt to link this user's email to a faculty member for consistent data update
    $stmt_faculty = $pdo->prepare("SELECT id FROM faculties WHERE email = ?");
    $stmt_faculty->execute([$user_data['email']]);
    $faculty_link = $stmt_faculty->fetch(PDO::FETCH_ASSOC);

    if ($faculty_link) {
        $is_faculty = true;
        $faculty_id = $faculty_link['id'];

        // If a faculty, fetch name components from 'faculties' table
        $stmt_faculty_details = $pdo->prepare("SELECT first_name, middle_name, last_name FROM faculties WHERE id = ?");
        $stmt_faculty_details->execute([$faculty_id]);
        $faculty_data = $stmt_faculty_details->fetch(PDO::FETCH_ASSOC);

        // Use faculty name data for form display
        $user_data['first_name'] = $faculty_data['first_name'] ?? '';
        $user_data['middle_name'] = $faculty_data['middle_name'] ?? '';
        $user_data['last_name'] = $faculty_data['last_name'] ?? '';
    } else {
        // If not a faculty, attempt to parse the name from the 'users' table for display
        $name_parts = explode(' ', $user_data['name'] ?? '');
        $user_data['first_name'] = array_shift($name_parts) ?? '';
        $user_data['last_name'] = array_pop($name_parts) ?? '';
        $user_data['middle_name'] = implode(' ', $name_parts);
    }

} catch (PDOException $e) {
    error_log("Database Fetch Error: " . $e->getMessage());
    $message = "An error occurred while fetching your current profile data.";
    $message_type = 'danger';
}

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_changes'])) {
    $new_first_name = trim($_POST['first_name']);
    $new_middle_name = trim($_POST['middle_name']);
    $new_last_name = trim($_POST['last_name']);
    $new_email = trim($_POST['email']);
    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    // Validation
    if (empty($new_first_name) || empty($new_last_name) || empty($new_email)) {
        $message = "First name, last name, and email are required.";
        $message_type = 'danger';
    } elseif (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";
        $message_type = 'danger';
    } elseif (!empty($new_password)) {
        // If changing password, current password is required
        if (empty($current_password)) {
            $message = "Current password is required to change your password.";
            $message_type = 'danger';
        } elseif (!password_verify($current_password, $user_data['password'])) {
            $message = "Current password is incorrect.";
            $message_type = 'danger';
        } elseif ($new_password !== $confirm_password) {
            $message = "New passwords do not match.";
            $message_type = 'danger';
        }
    } elseif (!empty($current_password) && empty($new_password)) {
        $message = "Please enter a new password if you want to change your password.";
        $message_type = 'danger';
    }
    
    if (empty($message)) {
        try {
            $pdo->beginTransaction();

            // Update users table
            if (!empty($new_password)) {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt_update_user = $pdo->prepare("
                    UPDATE users 
                    SET name = ?, email = ?, password = ?, updated_at = NOW() 
                    WHERE id = ?
                ");
                $stmt_update_user->execute([
                    $new_first_name . ' ' . $new_middle_name . ' ' . $new_last_name,
                    $new_email,
                    $hashed_password,
                    $user_id
                ]);
            } else {
                $stmt_update_user = $pdo->prepare("
                    UPDATE users 
                    SET name = ?, email = ?, updated_at = NOW() 
                    WHERE id = ?
                ");
                $stmt_update_user->execute([
                    $new_first_name . ' ' . $new_middle_name . ' ' . $new_last_name,
                    $new_email,
                    $user_id
                ]);
            }

            // Update faculties table if this user is linked to a faculty
            if ($is_faculty && $faculty_id) {
                $stmt_update_faculty = $pdo->prepare("
                    UPDATE faculties 
                    SET first_name = ?, middle_name = ?, last_name = ?, email = ?, updated_at = NOW() 
                    WHERE id = ?
                ");
                $stmt_update_faculty->execute([
                    $new_first_name,
                    $new_middle_name,
                    $new_last_name,
                    $new_email,
                    $faculty_id
                ]);
            }

            $pdo->commit();
            $message = "Profile updated successfully!";
            $message_type = 'success';

            // Update session data
            $_SESSION['user_name'] = $new_first_name . ' ' . $new_middle_name . ' ' . $new_last_name;

            // Refresh user data
            $stmt_user = $pdo->prepare("SELECT * FROM users WHERE id = ?");
            $stmt_user->execute([$user_id]);
            $user_data = $stmt_user->fetch(PDO::FETCH_ASSOC);

        } catch (PDOException $e) {
            $pdo->rollBack();
            error_log("Database Update Error: " . $e->getMessage());
            $message = "An error occurred while updating your profile. Please try again.";
            $message_type = 'danger';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Faculty Settings | CEC AttendEase</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap');

        :root {
            --gold-yellow: #FFC107;
            --deep-black: #212529;
            --darker-gold: #ffb800;
            --header-color-dark: #CCA300;  
            --header-color-light: #FFD966; 
            --card-bg-light: #fff;
        }

        body {
            font-family: "Poppins", sans-serif;
            background: url('bg.jpg') no-repeat center center fixed;
            background-size: cover;
            color: var(--deep-black);
            min-height: 80vh;
            overflow-x: hidden;
            display: flex;
            flex-direction: column;
        }

        header {
            background: linear-gradient(90deg, #FACC2E 0%, #FFC000 50%, #FFD966 100%);
            padding: 15px 40px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            height: 80px;
            border-bottom: 5px solid #E6B800;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.4);
            position: fixed;
            top: 0;
            width: 100%;
            z-index: 1030;
        }

        header .fw-bold {
            color: var(--deep-black) !important;
            text-shadow: 1px 1px 2px rgba(255, 255, 255, 0.7); 
        }

        .user-profile-toggle {
            background: transparent;
            border: none;
            cursor: pointer;
            color: var(--deep-black);
            padding: 5px 10px;
            border-radius: 8px;
            transition: background-color 0.2s;
            display: flex;
            align-items: center;
            text-align: right;
        }

        .user-profile-toggle:hover {
            background-color: rgba(0, 0, 0, 0.1); 
        }

        .user-icon {
            font-size: 2rem; 
            margin-right: 10px;
            color: var(--deep-black) !important;
        }

        .user-info {
            line-height: 1.1;
        }
        
        .user-info .name-text {
            display: block;
            font-weight: 700;
            font-size: 1rem;
        }
        
        .user-info .role-badge {
            font-size: 0.7rem;
            font-weight: 500;
            background-color: var(--deep-black) !important;
            color: var(--header-color-light) !important;
            padding: 3px 8px;
        }

        main.main-content {
            padding-top: 100px;
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding-left: 6%;
            padding-right: 6%;
            text-align: center;
        }

        .settings-container {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(12px);
            border-radius: 18px;
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.12);
            overflow: hidden;
            max-width: 680px; /* slightly narrower for a tighter appearance */
            width: 100%;
            position: relative;
            z-index: 10;
            margin: 0 12px; /* small horizontal breathing room on narrow screens */
        }

        .settings-header {
            background: linear-gradient(135deg, var(--header-color-mid) 0%, var(--header-color-light) 100%);
            padding: 28px 28px;
            text-align: center;
            position: relative;
            overflow: hidden;
        }

        .settings-header::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.1) 0%, transparent 70%);
            animation: pulse 4s ease-in-out infinite;
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); opacity: 0.5; }
            50% { transform: scale(1.1); opacity: 0.8; }
        }

        .settings-title {
            font-size: 2.5rem;
            font-weight: 800;
            color: var(--deep-black);
            margin-bottom: 10px;
            text-shadow: 2px 2px 4px rgba(0, 0, 0, 0.1);
            position: relative;
            z-index: 2;
        }

        .settings-subtitle {
            font-size: 1.1rem;
            font-weight: 500;
            color: var(--deep-black);
            opacity: 0.9;
            position: relative;
            z-index: 2;
        }

        .settings-body {
            padding: 28px 28px;
        }

        .form-label {
            font-weight: 600;
            color: var(--deep-black);
            margin-bottom: 8px;
        }

        .form-control {
            border: 2px solid #e9ecef;
            border-radius: 12px;
            padding: 15px 20px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: #f8f9fa;
        }

        .form-control:focus {
            border-color: var(--gold-yellow);
            box-shadow: 0 0 0 0.25rem rgba(255, 193, 7, 0.25);
            background: white;
        }

        .btn-save {
            background: linear-gradient(135deg, var(--gold-yellow) 0%, var(--darker-gold) 100%);
            border: none;
            border-radius: 12px;
            padding: 15px 30px;
            font-size: 1.1rem;
            font-weight: 700;
            color: var(--deep-black);
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(255, 193, 7, 0.3);
        }

        .btn-save:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(255, 193, 7, 0.4);
            color: var(--deep-black);
        }

        .btn-back {
            background: #6c757d;
            border: none;
            color: white;
            font-weight: 600;
            padding: 15px 30px;
            border-radius: 12px;
            transition: all 0.3s ease;
        }

        .btn-back:hover {
            background: #5a6268;
            color: white;
            transform: translateY(-2px);
        }

        .alert {
            border-radius: 12px;
            border: none;
            font-weight: 500;
            margin-bottom: 25px;
            animation: slideIn 0.5s ease;
        }

        @keyframes slideIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .alert-danger {
            background: linear-gradient(135deg, #f8d7da 0%, #f5c6cb 100%);
            color: #721c24;
        }

        .alert-success {
            background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
            color: #155724;
        }

        fieldset {
            border: 2px solid #e9ecef;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
            background: rgba(255, 255, 255, 0.7);
        }

        legend {
            font-weight: 700;
            color: var(--deep-black);
            padding: 0 15px;
            font-size: 1.2rem;
        }

        .password-toggle {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #6c757d;
            cursor: pointer;
            font-size: 1.1rem;
            transition: color 0.3s ease;
        }

        .password-toggle:hover {
            color: var(--gold-yellow);
        }

        .input-group {
            position: relative;
        }

        /* Mobile Responsive Design */
        @media (max-width: 768px) {
            header {
                padding: 10px 20px;
                height: 70px;
            }
            
            .user-icon {
                font-size: 1.5rem;
            }
            
            .user-info .name-text {
                font-size: 0.9rem;
            }
            
            .user-info .role-badge {
                font-size: 0.6rem;
                padding: 2px 6px;
            }

            main.main-content {
                padding-top: 80px;
                padding-left: 4%;
                padding-right: 4%;
            }

            .settings-container {
                max-width: 100%;
            }

            .settings-header {
                padding: 22px 18px;
            }

            .settings-title {
                font-size: 2rem;
            }

            .settings-body {
                padding: 22px 18px;
            }
        }

        @media (max-width: 576px) {
            header {
                padding: 8px 15px;
                height: 65px;
            }

            main.main-content {
                padding-top: 75px;
                padding-left: 3%;
                padding-right: 3%;
            }

            .settings-header {
                padding: 18px 14px;
            }

            .settings-title {
                font-size: 1.8rem;
            }

            .settings-body {
                padding: 18px 14px;
            }

            .form-control {
                padding: 12px 15px;
                font-size: 0.9rem;
            }

            .btn-save, .btn-back {
                padding: 12px 25px;
                font-size: 1rem;
                width: 100%;
                margin-bottom: 10px;
            }
        }
    </style>
</head>
<body>
<header>
    <div class="d-flex align-items-center gap-3">
     
        <img src="logo2.png" alt="Logo 2" style="height: 80px;">
        <div class="d-none d-sm-block fw-bold fs-5">CEC AttendEase</div>
    </div>

    <div class="dropdown">
        <button class="user-profile-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="fas fa-user-circle user-icon"></i> 
            <div class="user-info d-none d-md-block">
                <span class="name-text"><?= htmlspecialchars($user_name) ?></span>
                <span class="badge role-badge"><?= htmlspecialchars($user_role) ?></span>
            </div>
        </button>
        <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="faculty_page.php"><i class="fas fa-home me-2"></i> Dashboard</a></li>
            <li><a class="dropdown-item" href="faculty_settings.php"><i class="fas fa-cog me-2"></i> Settings</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item text-danger" href="login.php"><i class="fas fa-sign-out-alt me-2"></i> Logout</a></li>
        </ul>
    </div>
</header>

<main class="main-content">
    <div class="settings-container">
        <div class="settings-header">
            <h1 class="settings-title">
                <i class="fas fa-user-cog me-3"></i>Profile Settings
            </h1>
            <p class="settings-subtitle">Manage your personal information and account settings</p>
        </div>

        <div class="settings-body">
            <?php if ($message): ?>
                <div class="alert alert-<?= $message_type ?> alert-dismissible fade show" role="alert">
                    <i class="fas fa-<?= $message_type === 'success' ? 'check-circle' : 'exclamation-triangle' ?> me-2"></i>
                    <?= htmlspecialchars($message) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <form method="post" action="faculty_settings.php">
                <fieldset class="mb-4">
                    <legend><i class="fas fa-user me-2"></i>Personal Information</legend>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="first_name" class="form-label">First Name</label>
                            <input type="text" class="form-control" id="first_name" name="first_name" 
                                value="<?= htmlspecialchars($user_data['first_name'] ?? '') ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label for="middle_name" class="form-label">Middle Name</label>
                            <input type="text" class="form-control" id="middle_name" name="middle_name" 
                                value="<?= htmlspecialchars($user_data['middle_name'] ?? '') ?>">
                        </div>
                        <div class="col-md-4">
                            <label for="last_name" class="form-label">Last Name</label>
                            <input type="text" class="form-control" id="last_name" name="last_name" 
                                value="<?= htmlspecialchars($user_data['last_name'] ?? '') ?>" required>
                        </div>
                    </div>
                    <div class="row g-3 mt-2">
                        <div class="col-md-12">
                            <label for="email" class="form-label">Email Address</label>
                            <input type="email" class="form-control" id="email" name="email" 
                                value="<?= htmlspecialchars($user_data['email'] ?? '') ?>" required>
                        </div>
                    </div>
                </fieldset>

                <fieldset class="mb-4">
                    <legend><i class="fas fa-lock me-2"></i>Change Password</legend>
                    <div class="row g-3">
                        <div class="col-md-12">
                            <label for="current_password" class="form-label">Current Password <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="current_password" name="current_password" 
                                    placeholder="Enter your current password" autocomplete="current-password" 
                                    <?= !empty($_POST['new_password']) ? 'required' : '' ?>>
                                <button class="password-toggle" type="button" onclick="togglePassword('current_password', 'current-password-toggle')">
                                    <i class="fas fa-eye" id="current-password-toggle"></i>
                                </button>
                            </div>
                            <div class="form-text">Required if you want to change your password.</div>
                        </div>
                        <div class="col-md-6">
                            <label for="new_password" class="form-label">New Password</label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="new_password" name="new_password" 
                                    placeholder="Leave blank to keep current password" autocomplete="new-password">
                                <button class="password-toggle" type="button" onclick="togglePassword('new_password', 'new-password-toggle')">
                                    <i class="fas fa-eye" id="new-password-toggle"></i>
                                </button>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label for="confirm_password" class="form-label">Confirm New Password</label>
                            <div class="input-group">
                                <input type="password" class="form-control" id="confirm_password" name="confirm_password" 
                                    placeholder="Re-type new password" autocomplete="new-password">
                                <button class="password-toggle" type="button" onclick="togglePassword('confirm_password', 'confirm-password-toggle')">
                                    <i class="fas fa-eye" id="confirm-password-toggle"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </fieldset>

                <div class="d-flex justify-content-center gap-3 mt-4">
                    <a href="faculty_page.php" class="btn btn-back">
                        <i class="fas fa-arrow-left me-2"></i> Go Back
                    </a>
                    <button type="submit" name="save_changes" class="btn btn-save">
                        <i class="fas fa-save me-2"></i> Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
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
</script>
</body>
</html>
