<?php
// Include the database connection file. Assuming it connects to the $pdo object.
// You must ensure this path and the $pdo variable are correct for your setup.
require_once __DIR__ . '/../includes/db.php'; 
session_start();

// --- 1. Session Check and User Data Fetch ---
// IMPORTANT: Ensure $_SESSION['user_id'] is set upon successful login.
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true || !isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'] ?? 'User'; // Use for header display
$user_role = $_SESSION['user_role'] ?? 'User'; // Use for header display

// 2. Role-based Access Control - Only Attendance Monitoree can access
if ($user_role !== 'Attendance Monitoree') {
    // Redirect to appropriate page based on role or show access denied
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
            // For any other role or undefined role, redirect to login
            header('Location: login.php');
            break;
    }
    exit;
}

$message = '';
$message_type = '';

$is_faculty = false;
$faculty_id = null;
$user_data = [];

try {
    // A. Fetch current user details from the 'users' table
    $stmt_user = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt_user->execute([$user_id]);
    $user_data = $stmt_user->fetch(PDO::FETCH_ASSOC);

    if (!$user_data) {
        session_destroy();
        header('Location: login.php');
        exit;
    }

    // B. Attempt to link this user's email to a faculty member for consistent data update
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

// --- 2. Handle Form Submission (POST Request) ---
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
        $message = "First Name, Last Name, and Email are required fields.";
        $message_type = 'danger';
    } elseif (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
        $message = "Invalid email format.";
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
            $message = "New password and confirm password do not match.";
            $message_type = 'danger';
        }
    } elseif (!empty($current_password) && empty($new_password)) {
        $message = "Please enter a new password if you want to change your password.";
        $message_type = 'danger';
    }
    
    if (empty($message)) {
        $pdo->beginTransaction();
        try {
            // A. Update 'users' table
            $updates = [];
            $params = [];
            
            // Reconstruct the 'name' field for the 'users' table
            $full_name_user = $new_first_name . ' ' . (!empty($new_middle_name) ? $new_middle_name . ' ' : '') . $new_last_name;
            $updates[] = "`name` = ?";
            $params[] = $full_name_user;

            $updates[] = "`email` = ?";
            $params[] = $new_email;

            if (!empty($new_password)) {
                $updates[] = "`password` = ?";
                $params[] = password_hash($new_password, PASSWORD_DEFAULT);
            }
            
            $sql_user = "UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?";
            $params[] = $user_id;

            $stmt_update_user = $pdo->prepare($sql_user);
            $stmt_update_user->execute($params);

            // B. Update 'faculties' table if the user is linked
            if ($is_faculty && $faculty_id) {
                $sql_faculty = "UPDATE faculties SET 
                                first_name = ?, 
                                middle_name = ?, 
                                last_name = ?, 
                                email = ? 
                                WHERE id = ?";
                $stmt_update_faculty = $pdo->prepare($sql_faculty);
                $stmt_update_faculty->execute([$new_first_name, $new_middle_name, $new_last_name, $new_email, $faculty_id]);
            }
            
            $pdo->commit();
            $message = "Your profile has been updated successfully! Please re-login if you changed your email or password.";
            $message_type = 'success';
            
            // C. Refresh session and data for display
            $_SESSION['user_name'] = $full_name_user; 
            $user_data['first_name'] = $new_first_name;
            $user_data['middle_name'] = $new_middle_name;
            $user_data['last_name'] = $new_last_name;
            $user_data['email'] = $new_email;
            $user_name = $full_name_user; // Update for header display on success

        } catch (PDOException $e) {
            $pdo->rollBack();
            // Check for unique constraint violation (likely for email)
            if ($e->getCode() === '23000') { 
                 $message = "Error updating profile: The email address is already in use by another account.";
            } else {
                 error_log("Database Update Error: " . $e->getMessage());
                 $message = "An unexpected database error occurred while updating your profile.";
            }
            $message_type = 'danger';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <title>Settings | CEC AttendEase</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <style>
@import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap');

:root {
    /* Color Palette */
    --gold-yellow: #FFC107;
    --deep-black: #212529;
    --card-bg-light: #fff;
    --darker-gold: #ffb800;

    /* Header & Sidebar Accent Colors */
    --header-color-light: #FFD966;
    --header-color-mid: #FFC000;
    --header-color-dark: #CCA300;

    /* Main Content Background */
    --main-content-bg-light: #FFFFF0;
    --main-content-bg-dark: #FFF8E1;

    /* Component Colors */
    --edit-blue: #0d6efd;
    --delete-red: #dc3545;
}

body {
    font-family: "Poppins", sans-serif;
    color: var(--deep-black);
    min-height: 100vh;
    display: flex;
    flex-direction: column;
}

/* =============================== */
/* SIDEBAR */
/* =============================== */
.sidebar {
    width: 280px;
    background: linear-gradient(to top, var(--header-color-mid), var(--header-color-light));
    position: fixed;
    top: 0;
    left: 0;
    height: 100%;
    padding-top: 20px;
    box-shadow: 2px 0 10px rgba(0, 0, 0, 0.2);
    z-index: 1020;
}

.sidebar-header {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 10px 15px 30px;
    color: var(--deep-black);
    font-size: 1.25rem;
    font-weight: 700;
    border-bottom: 1px solid rgba(0, 0, 0, 0.2);
    margin: 0 20px 20px;
}

.sidebar-header img {
    height: 85px;
}

.sidebar ul {
    list-style: none;
    padding: 0;
    margin: 0;
}

.sidebar ul li a {
    display: flex;
    align-items: center;
    text-decoration: none;
    color: var(--deep-black);
    padding: 12px 25px;
    font-weight: 500;
    transition: 0.2s ease;
}

.sidebar ul li a.active {
    background: var(--card-bg-light);
    color: var(--deep-black);
    font-weight: 600;
    border-right: 5px solid var(--header-color-dark);
}

.sidebar ul li a:not(.active):hover {
    background-color: var(--gold-yellow);
}

.sidebar ul li a i {
    margin-right: 15px;
    width: 20px;
    text-align: center;
}

/* =============================== */
/* HEADER */
/* =============================== */
header {
    position: fixed;
    top: 0;
    left: 280px;
    right: 0;
    height: 80px;
    background: var(--card-bg-light);
    border-bottom: 5px solid var(--header-color-dark);
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
    padding: 0 40px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    z-index: 1010;
    transition: all 0.3s ease;
}

/* === USER DROPDOWN STYLING === */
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

/* =============================== */
/* MAIN CONTENT */
/* =============================== */
.main-content {
    margin-left: 280px;
    margin-top: 80px;
    padding: 30px 40px;
    min-height: calc(100vh - 80px);
    background: linear-gradient(135deg, var(--main-content-bg-light), var(--main-content-bg-dark));
}

.main-title {
    font-size: 1.8rem;
    font-weight: 700;
    color: var(--deep-black);
    margin: 0;
    text-shadow: 1px 1px 2px rgba(255, 255, 255, 0.7);
}

/* =============================== */
/* COMPONENTS */
/* =============================== */
.card-box {
    background: #fff;
    border: none;
    border-radius: 20px;
    box-shadow: 0 10px 25px rgba(0,0,0,0.1);
    padding: 30px 40px;
    border-top: 5px solid var(--gold-yellow);
    max-width: 800px; /* ✅ smaller, aesthetic size */
    margin: 0 auto; /* ✅ center horizontally */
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
    margin-bottom: 15px;
    text-shadow: 0 2px 4px rgba(0,0,0,0.1);
    display: flex;
    align-items: center;
}

.section-title i {
    margin-right: 12px;
    color: var(--darker-gold);
    font-size: 1.5rem;
}

/* Enhanced Form Styling */
.form-label {
    font-weight: 600;
    color: var(--deep-black);
    margin-bottom: 8px;
    font-size: 0.95rem;
}

.form-control {
    border: 2px solid rgba(0,0,0,0.1);
    border-radius: 10px;
    padding: 12px 15px;
    font-size: 0.95rem;
    transition: all 0.3s ease;
    background: rgba(255,255,255,0.9);
}

.form-control:focus {
    border-color: var(--darker-gold);
    box-shadow: 0 0 0 0.2rem rgba(255, 193, 7, 0.25);
    background: rgba(255,255,255,1);
}

/* Enhanced Buttons */
.btn-save {
    background: linear-gradient(135deg, #FFC107 0%, #FFD966 100%);
    border: none;
    color: var(--deep-black);
    font-weight: 700;
    border-radius: 12px;
    padding: 12px 25px;
    box-shadow: 0 6px 20px rgba(255, 193, 7, 0.3);
    transition: all 0.3s ease;
    position: relative;
    overflow: hidden;
}

.btn-save::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
    transition: left 0.5s ease;
}

.btn-save:hover {
    background: linear-gradient(135deg, #E6B800 0%, #FFC107 100%);
    color: var(--deep-black);
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(255, 193, 7, 0.4);
}

.btn-save:hover::before {
    left: 100%;
}

.btn-back {
    background: linear-gradient(135deg, var(--deep-black) 0%, #495057 100%);
    color: var(--card-bg-light);
    border: none;
    border-radius: 12px;
    padding: 12px 25px;
    font-weight: 600;
    transition: all 0.3s ease;
}

.btn-back:hover {
    background: linear-gradient(135deg, #495057 0%, var(--deep-black) 100%);
    transform: translateY(-1px);
    box-shadow: 0 4px 15px rgba(0,0,0,0.2);
}

/* Fieldset Styling */
fieldset {
    border: 2px solid rgba(0,0,0,0.1) !important;
    border-radius: 12px !important;
    padding: 20px !important;
    margin-bottom: 20px !important;
    background: rgba(255,255,255,0.5);
}

legend {
    font-weight: 600 !important;
    color: var(--deep-black) !important;
    font-size: 1rem !important;
    padding: 0 10px !important;
    background: var(--card-bg-light) !important;
    border-radius: 6px !important;
}

/* Responsive Design */
@media (max-width: 768px) {
    .sidebar {
        width: 100%;
        transform: translateX(-100%);
        z-index: 1030;
    }
    
    .sidebar.show {
        transform: translateX(0);
    }

    header {
        left: 0;
        padding: 0 20px;
        height: 65px;
    }

    .main-content {
        margin-left: 0;
        margin-top: 65px;
        padding: 15px 20px;
        min-height: calc(100vh - 65px);
    }
}
</style>
</head>
<body>

<div class="sidebar">
    <div class="sidebar-header">
        <img src="logo2.png" alt="Logo 2">
        <span>CEC AttendEase</span>
    </div>
    <ul>
        <li><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
        <li><a href="acc_mgt.php"><i class="fas fa-user-cog"></i> Account Management</a></li>
        <li><a href="rfid_mgt.php"><i class="fas fa-id-card"></i> RFID Management</a></li>
        <li><a href="class_sched.php"><i class="fas fa-calendar-alt"></i> Class Schedule Management</a></li>
        <li><a href="monitor_attendance.php"><i class="fas fa-chalkboard-teacher"></i> Monitor Faculty Attendance</a></li>
        <li><a href="attendance_report.php"><i class="fas fa-file-alt"></i> Attendance Report</a></li>
        <li><a href="settings.php" class="active"><i class="fas fa-cog"></i> Settings</a></li>
        <li style="margin-top: 20px; border-top: 1px solid rgba(0,0,0,0.1); padding-top: 10px;">
            
        </li>
    </ul>
</div>

<header>
    <h2 class="main-title">Settings</h2>
    
    <div class="dropdown">
        <button class="user-profile-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="fas fa-user-circle user-icon"></i> 
            <div class="user-info d-none d-md-block">
                <span class="name-text"><?= htmlspecialchars($user_name) ?></span>
                <span class="badge role-badge"><?= htmlspecialchars($user_role) ?></span>
            </div>
        </button>
        <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="settings.php"><i class="fas fa-cog me-2"></i> Settings / Profile</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item text-danger" href="login.php"><i class="fas fa-sign-out-alt me-2"></i> Logout</a></li>
        </ul>
    </div>
</header>

<div class="main-content">
    
    <?php if (!empty($message)): ?>
        <div class="alert alert-<?= $message_type ?> alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <h4 class="section-title"><i class="fas fa-user-cog me-2"></i> Account Settings</h4>

    <div class="card-box">
        <form action="settings.php" method="POST">
            <p class="text-muted mb-4">Update your profile information and password.</p>

            <fieldset class="mb-4">
                <legend>Personal Information</legend>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="first_name" class="form-label">First Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="first_name" name="first_name" 
                            value="<?= htmlspecialchars($user_data['first_name'] ?? '') ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label for="middle_name" class="form-label">Middle Name (Optional)</label>
                        <input type="text" class="form-control" id="middle_name" name="middle_name" 
                            value="<?= htmlspecialchars($user_data['middle_name'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label for="last_name" class="form-label">Last Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="last_name" name="last_name" 
                            value="<?= htmlspecialchars($user_data['last_name'] ?? '') ?>" required>
                    </div>
                </div>

                <div class="mt-3">
                    <label for="email" class="form-label">Email Address <span class="text-danger">*</span></label>
                    <input type="email" class="form-control" id="email" name="email" 
                        value="<?= htmlspecialchars($user_data['email'] ?? '') ?>" required>
                    <div class="form-text">
                        This email is your login credential.
                    </div>
                </div>
            </fieldset>

            <fieldset class="mb-4">
                <legend>Change Password</legend>
                <div class="row g-3">
                    <div class="col-md-12">
                        <label for="current_password" class="form-label">Current Password <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="current_password" name="current_password" 
                                placeholder="Enter your current password" autocomplete="current-password" 
                                <?= !empty($_POST['new_password']) ? 'required' : '' ?>>
                            <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('current_password', 'current-password-toggle')">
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
                            <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('new_password', 'new-password-toggle')">
                                <i class="fas fa-eye" id="new-password-toggle"></i>
                            </button>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label for="confirm_password" class="form-label">Confirm New Password</label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="confirm_password" name="confirm_password" 
                                placeholder="Re-type new password" autocomplete="new-password">
                            <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('confirm_password', 'confirm-password-toggle')">
                                <i class="fas fa-eye" id="confirm-password-toggle"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </fieldset>

            <div class="d-flex justify-content-end gap-3 mt-4">
                <a href="dashboard.php" class="btn btn-back">
                    <i class="fas fa-arrow-left me-2"></i> Go Back
                </a>
                <button type="submit" name="save_changes" class="btn btn-save">
                    <i class="fas fa-save me-2"></i> Save Changes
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
</script>

</body>
</html>