<?php
require_once __DIR__ . '/../includes/db.php';
session_start();

// Email library (PHPMailer)
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
require_once __DIR__ . '/../api/PHPMailer/src/Exception.php';
require_once __DIR__ . '/../api/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/../api/PHPMailer/src/SMTP.php';

// 1. Session Check and User Data Fetch (NEW)
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    // IMPORTANT: Assuming a login page named 'login.php'
    header('Location: login.php'); 
    exit;
}

// Get user data from session
$user_name = $_SESSION['user_name'] ?? 'User';
$user_role = $_SESSION['user_role'] ?? 'Role Undefined';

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
// END NEW HEADER VARIABLES

// Initialize message variables
$success_message = '';
$error_message = '';

// Define allowed roles (Admin is removed)
$allowed_roles = [
    'Attendance Monitoree',
    'Dean of CEC',
    'Faculty',
    'Course Secretary'
];

// Check for success or error messages from redirection
if (isset($_SESSION['message'])) {
    if ($_SESSION['message']['type'] === 'success') {
        $success_message = $_SESSION['message']['text'];
    } else {
        $error_message = $_SESSION['message']['text'];
    }
    unset($_SESSION['message']); // Clear the message after displaying it
}

// --- HANDLE ADD ACCOUNT FORM SUBMISSION ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_account'])) {
    // 1. Get individual name parts
    $firstname = trim($_POST['firstname']);
    $middlename = trim($_POST['middlename'] ?? ''); // Middle name is optional
    $lastname = trim($_POST['lastname']);
    $employee_id = trim($_POST['employee_id']);
    
    $email = trim($_POST['email']);
    $role = $_POST['role'];
    // Default password for newly created accounts
    // We intentionally set a fixed default password so the form no longer requires confirmation
    $password = '12345678';
    $course = $_POST['course'] ?? null; // Get course if provided (optional)
    
    // Construct the full name for the database 'name' column
    $name_parts = array_filter([$firstname, $middlename, $lastname]);
    $fullname = implode(' ', $name_parts);
    // Normalize whitespace in full name
    $fullname = preg_replace('/\s+/', ' ', trim($fullname));

    // Basic server-side validation (password is defaulted server-side)
    if (empty($firstname) || empty($lastname) || empty($employee_id) || empty($email) || empty($role)) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'First Name, Last Name, Employee ID, Email, and Role are required.'];
        header("Location: acc_mgt.php");
        exit;
    }

    // Role check (Admin role removed from validation)
    if (!in_array($role, $allowed_roles)) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Invalid role selected.'];
        header("Location: acc_mgt.php");
        exit;
    }

    // No confirm-password check required since password is defaulted

    // Check for duplicates: name, email, employee_id
    try {
        $conflicts = [];

        // Email conflict
        $stmt_check_email = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt_check_email->execute([$email]);
        if ($stmt_check_email->fetch()) {
            $conflicts[] = 'Email';
        }

        // Employee ID conflict
        $stmt_check_emp = $pdo->prepare("SELECT id FROM users WHERE employee_id = ?");
        $stmt_check_emp->execute([$employee_id]);
        if ($stmt_check_emp->fetch()) {
            $conflicts[] = 'Employee ID';
        }

        // Name conflict (case-insensitive, whitespace-normalized exact match)
        $normalized = mb_strtolower($fullname);
        $stmt_check_name = $pdo->prepare("SELECT id FROM users WHERE LOWER(TRIM(REPLACE(REPLACE(REPLACE(name, '\\t', ' '), '\\n', ' '), '  ', ' '))) = ?");
        $stmt_check_name->execute([$normalized]);
        if ($stmt_check_name->fetch()) {
            $conflicts[] = 'Name';
        }

        if (!empty($conflicts)) {
            $label = count($conflicts) > 1 ? 'already exist' : 'already exists';
            $_SESSION['message'] = ['type' => 'error', 'text' => 'Cannot add account. ' . implode(', ', $conflicts) . ' ' . $label . '.'];
            header("Location: acc_mgt.php");
            exit;
        }
    } catch (PDOException $e) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Database error during duplicate checks.'];
        error_log("Duplicate check error: " . $e->getMessage());
        header("Location: acc_mgt.php");
        exit;
    }

    try {
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

        // Check if hashing was successful
        if ($hashedPassword === false) {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'Password hashing failed.'];
            header("Location: acc_mgt.php");
            exit;
        }

        // Insert using concatenated $fullname
        $stmt = $pdo->prepare("INSERT INTO users (name, email, role, password, employee_id, course) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$fullname, $email, $role, $hashedPassword, $employee_id, $course]);

        // Send account creation email (non-blocking: failures are logged but won't stop flow)
        try {
            $mail = new PHPMailer(true);
            $smtpHost = 'smtp.gmail.com';
            $smtpUsername = 'casingcarlo0@gmail.com';
            $smtpPassword = 'nmmyqjwzmrhylzho';
            $smtpPort = 465;

            $mail->isSMTP();
            $mail->Host = $smtpHost;
            $mail->SMTPAuth = true;
            $mail->Username = $smtpUsername;
            $mail->Password = $smtpPassword;
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            $mail->Port = $smtpPort;

            $mail->setFrom($smtpUsername, 'CEC RFID Attendance System');
            $mail->addAddress($email, $fullname);
            $mail->isHTML(true);
            $mail->Subject = 'Your CEC Faculty Attendance System account is created';

            $body  = '<p>Hi <b>' . htmlspecialchars($fullname) . '</b>,</p>';
            $body .= '<p>Your account to <b>CEC Faculty Attendance Management System Using RFID</b> has been successfully created.</p>';
            $body .= '<p><b>Role:</b> ' . htmlspecialchars($role) . '</p>';
            $body .= '<p><b>Login Email:</b> ' . htmlspecialchars($email) . '<br>';
            $body .= '<b>Default Password:</b> 12345678</p>';
            $body .= '<p>Please change your password immediately after logging in.</p>';
            $body .= '<br><p>Regards,<br>CEC Attendance Monitoring System</p>';

            $mail->Body = $body;
            $mail->AltBody = 'Your account to CEC Faculty Attendance Management System Using RFID has been created. Role: ' . $role . '. Login using your email (' . $email . ') and the default password 12345678. Please change it immediately.';

            $mail->send();
        } catch (Exception $e) {
            error_log('Account creation email failed: ' . $e->getMessage());
        }

        $_SESSION['message'] = ['type' => 'success', 'text' => 'Account added successfully!'];
        header("Location: acc_mgt.php");
        exit;
    } catch (PDOException $e) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Failed to add account. Please try again.'];
        error_log("Insert error: " . $e->getMessage());
        header("Location: acc_mgt.php");
        exit;
    }
}

// Get search and filter parameters
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$filter_course = isset($_GET['filter_course']) ? trim($_GET['filter_course']) : '';
$filter_role = isset($_GET['filter_role']) ? trim($_GET['filter_role']) : '';
$search_active = !empty($search) || !empty($filter_course) || !empty($filter_role);

// Get distinct courses for filter dropdown
try {
    $stmt_courses = $pdo->query("SELECT DISTINCT course_code FROM class_schedules WHERE course_code IS NOT NULL AND course_code != '' ORDER BY course_code");
    $courses = $stmt_courses->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $courses = [];
    error_log("Course query error: " . $e->getMessage());
}

// Pagination setup
$records_per_page = 10;
$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$current_page = max(1, $current_page); // Ensure page is at least 1
$offset = ($current_page - 1) * $records_per_page;

// Build WHERE clause for filtering
$where_conditions = [];
$params = [];

if (!empty($search)) {
    $where_conditions[] = "(name LIKE ? OR email LIKE ? OR employee_id LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

if (!empty($filter_course)) {
    $where_conditions[] = "course = ?";
    $params[] = $filter_course;
}

if (!empty($filter_role)) {
    $where_conditions[] = "role = ?";
    $params[] = $filter_role;
}

$where_clause = !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";

// Get total count of users with filters
try {
    $count_sql = "SELECT COUNT(*) as total FROM users $where_clause";
    $count_stmt = $pdo->prepare($count_sql);
    $count_stmt->execute($params);
    $total_records = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
    $total_pages = ceil($total_records / $records_per_page);
} catch (PDOException $e) {
    $total_records = 0;
    $total_pages = 0;
    error_log('Count query error: ' . $e->getMessage());
}

// Fetch users with pagination and filters
try {
    $sql = "SELECT id, name, email, role, employee_id, course FROM users $where_clause ORDER BY name ASC LIMIT ? OFFSET ?";
    $stmt = $pdo->prepare($sql);
    
    // Add limit and offset to params
    $query_params = array_merge($params, [$records_per_page, $offset]);
    $stmt->execute($query_params);
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $users = [];
    error_log('Database error: ' . $e->getMessage());
    $error_message = 'Failed to load users from the database.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0" />
    <title>Account Management | CEC AttendEase</title>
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

body.is-loading {
    overflow: hidden;
}

body.is-loading .sidebar,
body.is-loading header,
body.is-loading .main-content {
    filter: blur(6px);
    pointer-events: none;
    user-select: none;
}

.page-loader {
    position: fixed;
    inset: 0;
    background: rgba(255, 255, 255, 0.55);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-direction: column;
    z-index: 2000;
    transition: opacity 0.3s ease, visibility 0.3s ease;
    backdrop-filter: blur(8px);
}

.page-loader.hidden {
    opacity: 0;
    visibility: hidden;
    pointer-events: none;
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
    transition: all 0.3s ease;
}

/* Responsive Sidebar */
@media (max-width: 1200px) {
    .sidebar {
        width: 250px;
    }
}

@media (max-width: 992px) {
    .sidebar {
        width: 220px;
        padding-top: 15px;
    }
}

@media (max-width: 768px) {
    .sidebar {
        width: 100%;
        transform: translateX(-100%);
        z-index: 1030;
    }
    
    .sidebar.show {
        transform: translateX(0);
    }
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
/* HEADER (Updated CSS for Dashboard style) */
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

/* Responsive Header */
@media (max-width: 1200px) {
    header {
        left: 250px;
        padding: 0 30px;
        height: 75px;
    }
}

@media (max-width: 992px) {
    header {
        left: 220px;
        padding: 0 25px;
        height: 70px;
    }
}

@media (max-width: 768px) {
    header {
        left: 0;
        padding: 0 20px;
        height: 65px;
    }
    
    .mobile-menu-btn {
        display: block !important;
        background: none;
        border: none;
        font-size: 1.5rem;
        color: var(--deep-black);
        cursor: pointer;
        margin-right: 15px;
    }
}

@media (max-width: 576px) {
    header {
        padding: 0 15px;
        height: 60px;
    }
}

/* === USER DROPDOWN STYLING (Copied from dashboard.php) === */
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
/* ================================================= */

/* =============================== */
/* MAIN CONTENT */
/* =============================== */
.main-content {
    margin-left: 280px;
    margin-top: 80px;
    padding: 30px 40px;
    min-height: calc(100vh - 80px);
    background: linear-gradient(135deg, var(--main-content-bg-light), var(--main-content-bg-dark));
    transition: all 0.3s ease;
}

/* Responsive Main Content */
@media (max-width: 1200px) {
    .main-content {
        margin-left: 250px;
        margin-top: 75px;
        padding: 25px 30px;
        min-height: calc(100vh - 75px);
    }
}

@media (max-width: 992px) {
    .main-content {
        margin-left: 220px;
        margin-top: 70px;
        padding: 20px 25px;
        min-height: calc(100vh - 70px);
    }
}

@media (max-width: 768px) {
    .main-content {
        margin-left: 0;
        margin-top: 65px;
        padding: 15px 20px;
        min-height: calc(100vh - 65px);
    }
}

@media (max-width: 576px) {
    .main-content {
        margin-top: 60px;
        padding: 10px 15px;
        min-height: calc(100vh - 60px);
    }
}

/* Extra responsive tweaks */
@media (max-width: 768px) {
    .section-title { margin-bottom: 10px; }
    .table thead { display: none; }
    .table tbody tr { display: block; margin-bottom: 12px; border: 1px solid rgba(0,0,0,0.07); border-radius: 10px; padding: 10px; background: #fff; }
    .table tbody td { display: flex; justify-content: space-between; align-items: center; padding: 8px 6px; border: none; font-size: 0.92rem; }
    .table tbody td:before { content: attr(data-label); font-weight: 600; color: #555; margin-right: 10px; }
    .actions-cell { justify-content: flex-end; }
}

@media (max-width: 420px) {
    header { padding: 0 16px; height: 60px; }
    .main-title { font-size: 1.2rem; }
    .btn-add-account { padding: 10px 16px; font-size: 0.9rem; }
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

/* Responsive Card Box */
@media (max-width: 1200px) {
    .card-box {
        padding: 25px;
        border-radius: 18px;
    }
}

@media (max-width: 768px) {
    .card-box {
        padding: 20px;
        border-radius: 15px;
        margin-bottom: 20px;
    }
}

@media (max-width: 576px) {
    .card-box {
        padding: 15px;
        border-radius: 12px;
        margin-bottom: 15px;
    }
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

/* Responsive Section Title */
@media (max-width: 1200px) {
    .section-title {
        font-size: 1.6rem;
    }
}

@media (max-width: 768px) {
    .section-title {
        font-size: 1.4rem;
        margin-bottom: 12px;
    }
}

@media (max-width: 576px) {
    .section-title {
        font-size: 1.2rem;
        margin-bottom: 10px;
    }
}

.section-title i {
    margin-right: 12px;
    color: var(--darker-gold);
    font-size: 1.5rem;
}

/* Enhanced Buttons */
.btn-add-account {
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

.btn-add-account::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
    transition: left 0.5s ease;
}

.btn-add-account:hover {
    background: linear-gradient(135deg, #E6B800 0%, #FFC107 100%);
    color: var(--deep-black);
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(255, 193, 7, 0.4);
}

.btn-add-account:hover::before {
    left: 100%;
}

.btn-search {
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

.btn-search::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
    transition: left 0.5s ease;
}

.btn-search:hover {
    background: linear-gradient(135deg, #E6B800 0%, #FFC107 100%);
    color: var(--deep-black);
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(255, 193, 7, 0.4);
}

.btn-search:hover::before {
    left: 100%;
}

.btn-clear {
    background: linear-gradient(135deg, #6c757d 0%, #495057 100%);
    border: none;
    color: white;
    font-weight: 600;
    border-radius: 12px;
    padding: 12px 25px;
    box-shadow: 0 4px 15px rgba(108, 117, 125, 0.3);
    transition: all 0.3s ease;
}

.btn-clear:hover {
    background: linear-gradient(135deg, #495057 0%, #343a40 100%);
    color: white;
    transform: translateY(-1px);
    box-shadow: 0 6px 20px rgba(108, 117, 125, 0.4);
}

/* Enhanced Table */
.table thead {
    background: linear-gradient(135deg, var(--darker-gold) 0%, var(--header-color-mid) 100%);
    color: var(--deep-black);
    font-weight: 700;
    border-top: none;
    text-shadow: 0 1px 2px rgba(0,0,0,0.1);
}

.table thead th {
    border: none;
    padding: 15px 12px;
    font-size: 0.95rem;
    letter-spacing: 0.5px;
}

.table-hover > tbody > tr:hover > * {
    background: linear-gradient(135deg, rgba(255, 193, 7, 0.1) 0%, rgba(255, 217, 102, 0.1) 100%);
    transform: scale(1.01);
    transition: all 0.2s ease;
}

.table tbody td {
    padding: 12px;
    border-bottom: 1px solid rgba(0,0,0,0.05);
    vertical-align: middle;
}

.table tbody td code {
    background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
    color: var(--deep-black);
    padding: 4px 8px;
    border-radius: 6px;
    font-weight: 600;
    border: 1px solid rgba(0,0,0,0.1);
}

/* Action Buttons */
.btn-action-edit {
    background-color: var(--edit-blue);
    color: #fff;
    border-color: var(--edit-blue);
    margin-right: 5px;
}

.btn-action-edit:hover {
    background-color: #0b5ed7;
    border-color: #0a58ca;
}

.btn-action-delete {
    background-color: var(--delete-red);
    color: #fff;
    border-color: var(--delete-red);
}

.btn-action-delete:hover {
    background-color: #bb2d3b;
    border-color: #b02a37;
}

/* Enhanced Modal */
.modal-content {
    border: none;
    border-radius: 20px;
    box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
    overflow: hidden;
}

.modal-header {
    background: linear-gradient(135deg, var(--header-color-mid) 0%, var(--darker-gold) 100%);
    color: var(--deep-black);
    border-bottom: 3px solid var(--header-color-dark);
    padding: 20px 25px;
}

.modal-title {
    font-weight: 800;
    font-size: 1.3rem;
    text-shadow: 0 1px 2px rgba(0,0,0,0.1);
}

.modal-body {
    padding: 25px;
    background: linear-gradient(135deg, rgba(255,255,255,0.95) 0%, rgba(248,249,250,0.95) 100%);
}

.modal-footer {
    background: linear-gradient(135deg, rgba(248,249,250,0.95) 0%, rgba(255,255,255,0.95) 100%);
    border-top: 1px solid rgba(0,0,0,0.1);
    padding: 20px 25px;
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

.modal-footer .btn-add,
.modal-footer .btn-update {
    background: linear-gradient(135deg, #FFC107 0%, #FFD966 100%);
    color: var(--deep-black);
    font-weight: 700;
    border: none;
    border-radius: 10px;
    padding: 10px 20px;
    box-shadow: 0 4px 15px rgba(255, 193, 7, 0.3);
    transition: all 0.3s ease;
}

.modal-footer .btn-add:hover,
.modal-footer .btn-update:hover {
    background: linear-gradient(135deg, #E6B800 0%, #FFC107 100%);
    transform: translateY(-1px);
    box-shadow: 0 6px 20px rgba(255, 193, 7, 0.4);
}

.modal-footer .btn-back {
    background: linear-gradient(135deg, var(--deep-black) 0%, #495057 100%);
    color: var(--card-bg-light);
    border: none;
    border-radius: 10px;
    padding: 10px 20px;
    font-weight: 600;
    transition: all 0.3s ease;
}

.modal-footer .btn-back:hover {
    background: linear-gradient(135deg, #495057 0%, var(--deep-black) 100%);
    transform: translateY(-1px);
    box-shadow: 0 4px 15px rgba(0,0,0,0.2);
}

/* Pagination Styles */
.pagination {
    margin: 0;
}

.pagination .page-link {
    color: var(--deep-black);
    background-color: transparent;
    border: 2px solid #e9ecef;
    border-radius: 8px;
    margin: 0 2px;
    padding: 8px 12px;
    font-weight: 500;
    transition: all 0.3s ease;
}

.pagination .page-link:hover {
    color: var(--gold-yellow);
    background-color: var(--main-content-bg-light);
    border-color: var(--gold-yellow);
    transform: translateY(-1px);
}

.pagination .page-item.active .page-link {
    background-color: var(--gold-yellow);
    border-color: var(--gold-yellow);
    color: var(--deep-black);
    font-weight: 700;
    box-shadow: 0 2px 8px rgba(255, 193, 7, 0.3);
}

.pagination .page-item.disabled .page-link {
    color: #6c757d;
    background-color: #f8f9fa;
    border-color: #e9ecef;
    cursor: not-allowed;
}

.pagination-info {
    font-size: 0.9rem;
    font-weight: 500;
}

/* Responsive pagination */
@media (max-width: 768px) {
    .pagination {
        flex-wrap: wrap;
        justify-content: center;
    }
    
    .pagination .page-link {
        padding: 6px 10px;
        font-size: 0.9rem;
        margin: 1px;
    }
    
    .d-flex.justify-content-between {
        flex-direction: column;
        gap: 15px;
        text-align: center;
    }
}

/* Custom styles for form-select (Employee ID) dropdown arrow */
.form-select {
    background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%23007bff' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m1 6 7 7 7-7'/%3e%3c/svg%3e");
    background-repeat: no-repeat;
    background-position: right 12px center;
    background-size: 16px 12px;
    padding-right: 40px;
}
</style>

</head>
<body class="is-loading">

<div id="pageLoader" class="page-loader">
    <div class="spinner-border text-warning" role="status" aria-hidden="true"></div>
    <p class="mt-3 mb-0 text-dark fw-semibold">Loading...</p>
</div>

<div class="sidebar">
    <div class="sidebar-header">
        <img src="logo2.png" alt="Logo 2">
        <span>CEC AttendEase</span>
    </div>
    <ul>
        <li><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
        <li><a href="acc_mgt.php" class="active"><i class="fas fa-user-cog"></i> Account Management</a></li>
        <li><a href="rfid_mgt.php"><i class="fas fa-id-card"></i> RFID Management</a></li>
        <li><a href="class_sched.php"><i class="fas fa-calendar-alt"></i> Class Schedule Management</a></li>
        <li><a href="monitor_attendance.php"><i class="fas fa-chalkboard-teacher"></i> Monitor Faculty Attendance</a></li>
        <li><a href="attendance_report.php"><i class="fas fa-file-alt"></i> Attendance Report</a></li>
        <li><a href="settings.php"><i class="fas fa-cog"></i> Settings</a></li>
        <li style="margin-top: 20px; border-top: 1px solid rgba(0,0,0,0.1); padding-top: 10px;">
          
        </li>
    </ul>
</div>

<header>
    <div class="d-flex align-items-center">
        <button class="mobile-menu-btn d-none" id="mobileMenuBtn">
            <i class="fas fa-bars"></i>
        </button>
        <h2 class="main-title">Account Management</h2>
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
            <li><a class="dropdown-item" href="settings.php"><i class="fas fa-cog me-2"></i> Settings / Profile</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item text-danger" href="login.php"><i class="fas fa-sign-out-alt me-2"></i> Logout</a></li>
        </ul>
    </div>
</header>
<div class="main-content">
    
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

    <div class="d-flex justify-content-between align-items-start mb-4">
        <h4 class="section-title mt-1"><i class="fas fa-users-cog me-2"></i> Manage Accounts</h4>
        
        <div class="d-flex align-items-end gap-2">
            <form method="get" action="acc_mgt.php" id="filterForm" class="d-flex align-items-end gap-2" style="flex: 1; max-width: 800px;">
                <div class="input-group" style="flex: 1;">
                    <input type="text" name="search" class="form-control" 
                           placeholder="Search by name, email, or ID..." 
                           value="<?= htmlspecialchars($search ?? '') ?>">
                    
                    <button class="btn btn-search dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fas fa-sliders-h me-1"></i> Filters
                    </button>
                    
                    <ul class="dropdown-menu dropdown-menu-end p-3 shadow" style="min-width: 300px;">
                        <h6 class="dropdown-header">Additional Filter Options</h6>
                        
                        <div class="mb-3">
                            <label for="filter_course" class="form-label">Filter by Course</label>
                            <select class="form-select form-select-sm" id="filter_course" name="filter_course">
                                <option value="">All Courses</option>
                                <?php foreach ($courses as $course): ?>
                                    <option value="<?= htmlspecialchars($course['course_code']) ?>" 
                                        <?= $filter_course === $course['course_code'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($course['course_code']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label for="filter_role" class="form-label">Filter by Role</label>
                            <select class="form-select form-select-sm" id="filter_role" name="filter_role">
                                <option value="">All Roles</option>
                                <option value="Attendance Monitoree" <?= $filter_role === 'Attendance Monitoree' ? 'selected' : '' ?>>Attendance Monitoree</option>
                                <option value="Dean of CEC" <?= $filter_role === 'Dean of CEC' ? 'selected' : '' ?>>Dean of CEC</option>
                                <option value="Faculty" <?= $filter_role === 'Faculty' ? 'selected' : '' ?>>Faculty</option>
                                <option value="Course Secretary" <?= $filter_role === 'Course Secretary' ? 'selected' : '' ?>>Course Secretary</option>
                            </select>
                        </div>
                        
                        <hr class="dropdown-divider">
                        <button type="submit" class="btn btn-search btn-sm w-100 mb-2"><i class="fas fa-check me-1"></i> Apply Filters</button>
                        <?php if ($search_active): ?>
                            <a href="acc_mgt.php" class="btn btn-clear btn-sm w-100"><i class="fas fa-times me-1"></i> Clear Filters</a>
                        <?php endif; ?>
                    </ul>
                </div>
                
                <button type="submit" class="btn btn-search">
                    <i class="fas fa-search"></i> Search
                </button>
                
                <?php if ($search_active): ?>
                    <a href="acc_mgt.php" class="btn btn-clear">
                        <i class="fas fa-times"></i> Clear
                    </a>
                <?php endif; ?>
            </form>
            
            <button class="btn btn-add-account" data-bs-toggle="modal" data-bs-target="#addAccountModal">
                <i class="fas fa-user-plus me-1"></i> Add Account
            </button>
        </div>
    </div>

    <div class="card-box">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th style="width: 20%;">Name</th>
                        <th style="width: 15%;">Employee ID</th>
                        <th style="width: 20%;">Email</th>
                        <th style="width: 15%;">Role</th>
                        <th style="width: 15%;">Course</th>
                        <th class="text-center" style="width: 15%;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($users)): ?>
                        <?php foreach ($users as $user): ?>
                            <tr>
                                <td><?= htmlspecialchars($user['name']) ?></td>
                                <td><code><?= htmlspecialchars($user['employee_id'] ?? 'N/A') ?></code></td>
                                <td><?= htmlspecialchars($user['email']) ?></td>
                                <td>
                                    <span class="badge rounded-pill text-bg-warning">
                                        <?= htmlspecialchars($user['role']) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($user['course'])): ?>
                                        <span class="badge rounded-pill text-bg-info">
                                            <?= htmlspecialchars($user['course']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted">N/A</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center actions-cell">
                                    <button class="btn btn-sm btn-action-edit edit-btn"
                                        data-bs-toggle="modal"
                                        data-bs-target="#editAccountModal"
                                        data-id="<?= htmlspecialchars($user['id']) ?>"
                                        data-fullname="<?= htmlspecialchars($user['name']) ?>"
                                        data-email="<?= htmlspecialchars($user['email']) ?>"
                                        data-role="<?= htmlspecialchars($user['role']) ?>">
                                        <i class="fas fa-edit"></i> 
                                    </button>
                                    <a href="remove_user.php?id=<?= urlencode($user['id']) ?>" class="btn btn-sm btn-action-delete"
                                        onclick="return confirm('Are you sure you want to remove this account?')">
                                        <i class="fas fa-trash-alt"></i> 
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="6" class="text-center text-muted">No users found.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
        <div class="d-flex justify-content-between align-items-center mt-4">
            <div class="pagination-info">
                <span class="text-muted">
                    Showing <?= $offset + 1 ?> to <?= min($offset + $records_per_page, $total_records) ?> of <?= $total_records ?> entries
                </span>
            </div>
            
            <nav aria-label="Account pagination">
                <ul class="pagination pagination-sm mb-0">
                    <?php
                    // Build query string for pagination links
                    $query_params = [];
                    if (!empty($search)) $query_params[] = 'search=' . urlencode($search);
                    if (!empty($filter_course)) $query_params[] = 'filter_course=' . urlencode($filter_course);
                    if (!empty($filter_role)) $query_params[] = 'filter_role=' . urlencode($filter_role);
                    $query_string = !empty($query_params) ? '&' . implode('&', $query_params) : '';
                    ?>
                    <!-- Previous button -->
                    <?php if ($current_page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?= $current_page - 1 ?><?= $query_string ?>" aria-label="Previous">
                                <span aria-hidden="true">&laquo;</span>
                            </a>
                        </li>
                    <?php else: ?>
                        <li class="page-item disabled">
                            <span class="page-link" aria-label="Previous">
                                <span aria-hidden="true">&laquo;</span>
                            </span>
                        </li>
                    <?php endif; ?>
                    
                    <!-- Page numbers -->
                    <?php
                    $start_page = max(1, $current_page - 2);
                    $end_page = min($total_pages, $current_page + 2);
                    
                    // Show first page if not in range
                    if ($start_page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=1<?= $query_string ?>">1</a>
                        </li>
                        <?php if ($start_page > 2): ?>
                            <li class="page-item disabled">
                                <span class="page-link">...</span>
                            </li>
                        <?php endif; ?>
                    <?php endif; ?>
                    
                    <!-- Page numbers in range -->
                    <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                        <li class="page-item <?= $i == $current_page ? 'active' : '' ?>">
                            <a class="page-link" href="?page=<?= $i ?><?= $query_string ?>"><?= $i ?></a>
                        </li>
                    <?php endfor; ?>
                    
                    <!-- Show last page if not in range -->
                    <?php if ($end_page < $total_pages): ?>
                        <?php if ($end_page < $total_pages - 1): ?>
                            <li class="page-item disabled">
                                <span class="page-link">...</span>
                            </li>
                        <?php endif; ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?= $total_pages ?><?= $query_string ?>"><?= $total_pages ?></a>
                        </li>
                    <?php endif; ?>
                    
                    <!-- Next button -->
                    <?php if ($current_page < $total_pages): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?= $current_page + 1 ?><?= $query_string ?>" aria-label="Next">
                                <span aria-hidden="true">&raquo;</span>
                            </a>
                        </li>
                    <?php else: ?>
                        <li class="page-item disabled">
                            <span class="page-link" aria-label="Next">
                                <span aria-hidden="true">&raquo;</span>
                            </span>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="modal fade" id="addAccountModal" tabindex="-1" aria-labelledby="addAccountModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="post" id="addAccountForm">
                <div class="modal-header">
                    <h5 class="modal-title" id="addAccountModalLabel"><i class="fas fa-user-plus me-2"></i> Add New Account</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">First Name <span class="text-danger">*</span> <small class="text-muted">(required)</small></label>
                            <input type="text" name="firstname" class="form-control" required />
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Middle Name (Optional)</label>
                            <input type="text" name="middlename" class="form-control" />
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Last Name <span class="text-danger">*</span> <small class="text-muted">(required)</small></label>
                            <input type="text" name="lastname" class="form-control" required />
                        </div>
                        
                        <div class="col-md-6">
                            <label class="form-label">Employee ID <span class="text-danger">*</span> <small class="text-muted">(required)</small></label>
                            <input type="text" name="employee_id" class="form-control" required placeholder="Enter employee ID" maxlength="10" />
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Email <span class="text-danger">*</span> <small class="text-muted">(required)</small></label>
                            <input type="email" name="email" class="form-control" required />
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Role <span class="text-danger">*</span> <small class="text-muted">(required)</small></label>
                            <select name="role" class="form-select" required>
                                <option value="">-- Select Role --</option>
                                <option value="Attendance Monitoree">Attendance Monitoree</option>
                                <option value="Dean of CEC">Dean of CEC</option>
                                <option value="Faculty">Faculty</option>
                                <option value="Course Secretary">Course Secretary</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">(Default) Password </label>
                            <div class="input-group">
                                <!-- Default password pre-filled and readonly so admins can't change it here -->
                                <input type="password" name="password" id="add-password" class="form-control" value="12345678" readonly minlength="8" />
                                <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('add-password', 'add-password-toggle')">
                                    <i class="fas fa-eye" id="add-password-toggle"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Course selection field (initially hidden, optional for Course Secretary) -->
                    <div id="courseField" style="display: none;">
                        <div class="mb-3">
                            <label for="course" class="form-label">Course </label>
                            <select id="course" name="course" class="form-select">
                                <option value=""> Select Course</option>
                                <?php
                                try {
                                    $stmt_courses = $pdo->query("SELECT DISTINCT course_code FROM class_schedules WHERE course_code IS NOT NULL AND course_code != '' ORDER BY course_code");
                                    while ($course = $stmt_courses->fetch(PDO::FETCH_ASSOC)) {
                                        echo '<option value="'.htmlspecialchars($course['course_code']).'">'.htmlspecialchars($course['course_code']).'</option>';
                                    }
                                } catch (PDOException $e) {
                                    error_log("Course query error: " . $e->getMessage());
                                }
                                ?>
                            </select>
                           
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-back" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_account" class="btn btn-add" id="addAccountSubmit">Add Account</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="editAccountModal" tabindex="-1" aria-labelledby="editAccountModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="editAccountForm" method="post" action="update_account.php"> 
                <div class="modal-header">
                    <h5 class="modal-title" id="editAccountModalLabel"><i class="fas fa-edit me-2"></i> Edit Account: <span id="editAccountName"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id" id="edit-id" required>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">First Name</label>
                            <input type="text" name="firstname" id="edit-firstname" class="form-control" required /> 
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Middle Name (Optional)</label>
                            <input type="text" name="middlename" id="edit-middlename" class="form-control" /> 
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Last Name</label>
                            <input type="text" name="lastname" id="edit-lastname" class="form-control" required /> 
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" id="edit-email" class="form-control" required />
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Role</label>
                            <select name="role" id="edit-role" class="form-select" required>
                                <option value="Attendance Monitoree">Attendance Monitoree</option>
                                <option value="Dean of CEC">Dean of CEC</option>
                                <option value="Faculty">Faculty</option>
                                <option value="Course Secretary">Course Secretary</option>
                            </select>
                        </div>
                        
                        <div class="col-12 mt-4">
                            <h6>Password Reset (Optional)</h6>
                            <small class="text-muted">Fill these fields only if you want to change the user's password.</small>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">New Password</label>
                            <div class="input-group">
                                <input type="password" name="new_password" id="edit-new-password" class="form-control" />
                                <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('edit-new-password', 'edit-new-password-toggle')">
                                    <i class="fas fa-eye" id="edit-new-password-toggle"></i>
                                </button>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Confirm New Password</label>
                            <div class="input-group">
                                <input type="password" name="confirm_new_password" id="edit-confirm-new-password" class="form-control" />
                                <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('edit-confirm-new-password', 'edit-confirm-new-password-toggle')">
                                    <i class="fas fa-eye" id="edit-confirm-new-password-toggle"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-back" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_account" class="btn btn-update">Update Account</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    window.addEventListener('DOMContentLoaded', function() {
        const loader = document.getElementById('pageLoader');
        document.body.classList.remove('is-loading');
        if (loader) {
            loader.classList.add('hidden');
        }
    });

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

    // JavaScript to populate the Edit Modal fields
    document.addEventListener('DOMContentLoaded', function () {
        const editModal = document.getElementById('editAccountModal');
        editModal.addEventListener('show.bs.modal', function (event) {
            // Button that triggered the modal
            const button = event.relatedTarget;
            
            // Extract info from data-bs-* attributes
            const id = button.getAttribute('data-id');
            const fullname = button.getAttribute('data-fullname');
            const email = button.getAttribute('data-email');
            const role = button.getAttribute('data-role');

            // Update the modal's content
            document.getElementById('editAccountName').textContent = fullname;
            document.getElementById('edit-id').value = id;

            // Split full name into first, middle, last
            function splitName(name) {
                const parts = name.trim().split(/\s+/);
                if (parts.length === 0) return { first: '', middle: '', last: '' };
                if (parts.length === 1) return { first: parts[0], middle: '', last: '' };
                if (parts.length === 2) return { first: parts[0], middle: '', last: parts[1] };
                const first = parts.shift();
                const last = parts.pop();
                const middle = parts.join(' ');
                return { first, middle, last };
            }
            const nameParts = splitName(fullname);
            document.getElementById('edit-firstname').value = nameParts.first;
            document.getElementById('edit-middlename').value = nameParts.middle;
            document.getElementById('edit-lastname').value = nameParts.last;
            document.getElementById('edit-email').value = email;
            document.getElementById('edit-role').value = role;

            // Reset password fields every time the modal opens
            document.getElementById('edit-new-password').value = '';
            document.getElementById('edit-confirm-new-password').value = '';
        });
    });

    // Mobile menu functionality
    document.addEventListener('DOMContentLoaded', function() {
        const mobileMenuBtn = document.getElementById('mobileMenuBtn');
        const sidebar = document.querySelector('.sidebar');
        
        if (mobileMenuBtn && sidebar) {
            mobileMenuBtn.addEventListener('click', function() {
                sidebar.classList.toggle('show');
            });
            
            // Close sidebar when clicking outside
            document.addEventListener('click', function(event) {
                if (!sidebar.contains(event.target) && !mobileMenuBtn.contains(event.target)) {
                    sidebar.classList.remove('show');
                }
            });
        }
    });

    // Show course selection field based on role selection (optional for Course Secretary)
    document.querySelector('select[name="role"]').addEventListener('change', function() {
        const courseField = document.getElementById('courseField');
        const courseSelect = document.getElementById('course');
        if (this.value === 'Course Secretary') {
            courseField.style.display = 'block';
            courseSelect.required = false; // Make it optional
        } else {
            courseField.style.display = 'none';
            courseSelect.required = false;
            courseSelect.value = ''; // Clear the value when hidden
        }
    });

    document.addEventListener('DOMContentLoaded', function() {
        const addAccountForm = document.getElementById('addAccountForm');
        const loader = document.getElementById('pageLoader');

        if (!addAccountForm || !loader) {
            return;
        }

        addAccountForm.addEventListener('submit', function() {
            // Allow form submission to save data to the database
            // Ensure success message is displayed
        });
    });

</script>

</body>
</html>