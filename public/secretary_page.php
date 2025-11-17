<?php
/**
 * CEC RFID Attendance Management System - Course Secretary Dashboard
 */
require_once __DIR__ . '/../includes/db.php';
session_start();

// Session check
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: login.php');
    exit;
}

// Role-based access restriction
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'Course Secretary') {
    // Redirect unauthorized users
    header('Location: unauthorized.php'); // You can create this page or redirect to login.php
    exit;
}

// Fetch the course for the logged-in Course Secretary
$course_secretary_course = null;
try {
    $stmt = $pdo->prepare("SELECT course FROM users WHERE id = ? AND role = 'Course Secretary'");
    $stmt->execute([$_SESSION['user_id']]);
    $course_secretary_course = $stmt->fetchColumn();
} catch (PDOException $e) {
    error_log('Failed to fetch course for Course Secretary: ' . $e->getMessage());
}

$user_name = $_SESSION['user_name'] ?? 'Secretary';
$user_role = $_SESSION['user_role'] ?? 'Course Secretary';
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Course Secretary Dashboard | CEC AttendEase</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
<style>
@import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');

:root {
    --gold-yellow: #FFC107;
    --deep-black: #212529;
    --darker-gold: #b58900;
    --header-color-dark: #CCA300;
    --header-color-light: #FFD966;
}
body {
    font-family: "Poppins", sans-serif;
    background: url('bg.jpg') no-repeat center center fixed;
    background-size: cover;
    color: var(--deep-black);
    min-height: 100vh;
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
    box-shadow: 0 4px 10px rgba(0,0,0,0.4);
    position: fixed;
    top: 0; width: 100%;
    z-index: 1030;
}
header .fw-bold { 
    color: var(--deep-black) !important; 
    text-shadow: 1px 1px 2px rgba(255,255,255,0.7); 
}

/* === NAVIGATION LINKS === */
.nav-links {
    display: flex;
    align-items: center;
    gap: 30px;
}
.nav-links a {
    color: var(--deep-black);
    font-weight: 600;
    text-decoration: none;
    font-size: 1rem;
    position: relative;
    padding-bottom: 2px;
    transition: none;
}
.nav-links a::after {
    content: '';
    position: absolute;
    bottom: -4px;
    left: 0;
    width: 0;
    height: 3px;
    background: var(--darker-gold);
    transition: width 0.3s ease;
}
.nav-links a:hover {
    color: var(--deep-black) !important;
}
.nav-links a:hover::after {
    width: 100%;
}

/* USER PROFILE */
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
/* MAIN CONTENT */
main.main-content {
    padding-top: 120px;
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: flex-start;
    padding-left: 7%;
    padding-right: 6%;
    text-align: left;
}
.hero-section {
    max-width: 700px;
    background: rgba(0, 0, 0, 0.8);
    padding: 40px;
    border-radius: 20px;
    color: #fff;
    box-shadow: 0 8px 30px rgba(0,0,0,0.3);
}
.hero-title {
    font-size: 3rem;
    font-weight: 800;
    line-height: 1.2;
    color: #fff;
}
.highlight-text {
    background: linear-gradient(90deg, #ffffffff 0%, #f3f3f3ff 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}
.hero-description {
    font-size: 1.1rem;
    line-height: 1.6;
    margin-top: 1rem;
    margin-bottom: 2rem;
    color: #f8f9fa;
}
.btn-action {
    background-color: #FFC107;
    color: var(--deep-black);
    font-weight: 700;
    padding: 14px 35px;
    border-radius: 50px;
    font-size: 1.1rem;
    margin: 10px 15px 0 0;
    transition: all 0.3s ease;
}
.btn-action:hover { 
    background-color: var(--header-color-dark); 
    color: #fff; 
    transform: scale(1.05); 
}
@media (max-width: 768px) {
    main.main-content {
        justify-content: center;
        text-align: center;
        padding: 20px;
    }
    .hero-section {
        padding: 25px;
    }
    .hero-title { font-size: 2.2rem; }
    .hero-description { font-size: 1rem; }
    .nav-links { display: none; }
}
</style>
</head>
<body>

<header>
    <div class="d-flex align-items-center gap-3">
       
        <img src="logo2.png" alt="Logo 2" style="height: 80px;">
        <div class="d-none d-sm-block fw-bold fs-5">CEC AttendEase</div>
    </div>

    <nav class="nav-links d-none d-md-flex">
        <a href="secretary_page.php">Home</a>
        <a href="secretary_manage_sched.php">Manage Schedules</a>
        <a href="validate_manual_logs.php">View & Validate Manual Logs</a>
    </nav>

    <div class="dropdown">
        <button class="user-profile-toggle" type="button" data-bs-toggle="dropdown">
            <i class="fas fa-user-circle user-icon"></i>
            <div class="user-info d-none d-md-block">
                <span class="name-text"><?= htmlspecialchars($user_name) ?></span>
                <span class="badge role-badge">
                    <?= htmlspecialchars(($course_secretary_course ?? 'Unknown') . ' ' . $user_role) ?>
                </span>
            </div>
        </button>
        <ul class="dropdown-menu dropdown-menu-end">
            <li><a class="dropdown-item" href="secretary_settings.php">Settings / Profile</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item text-danger" href="login.php">Logout</a></li>
        </ul>
    </div>
</header>

<main class="main-content">
    <div class="hero-section">
        <h1 class="hero-title"><span class="highlight-text">Welcome</span> Course Secretary</h1>
        <p class="hero-description">
            Empower your role in ensuring accurate and transparent faculty attendance. 
            Here, you can easily manage class schedules, review submitted manual attendance entries, 
            and validate records to maintain a smooth and reliable monitoring system for the College of Engineering and Computing.
        </p>
        <div>
            <a href="secretary_manage_sched.php" class="btn btn-action">Manage Schedule</a>
            <a href="validate_manual_logs.php" class="btn btn-action">View & Validate Manual Logs</a>
        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
