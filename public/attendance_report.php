<?php
require_once __DIR__ . '/../includes/db.php';
session_start();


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

$success_message = '';
$error_message = '';
$attendance_logs = [];

// Flash messages
if (isset($_SESSION['message'])) {
    if ($_SESSION['message']['type'] === 'success') {
        $success_message = $_SESSION['message']['text'];
    } else {
        $error_message = $_SESSION['message']['text'];
    }
    unset($_SESSION['message']);
}

// Fetch unique faculty names and courses for the export modal dropdowns
try {
    $stmt_faculty = $pdo->query("SELECT DISTINCT CONCAT(first_name, ' ', middle_name, ' ', last_name) AS faculty_name FROM faculties ORDER BY faculty_name ASC");
    $faculty_list = $stmt_faculty->fetchAll(PDO::FETCH_COLUMN);

    $stmt_courses = $pdo->query("SELECT DISTINCT course_code AS course FROM class_schedules WHERE course_code IS NOT NULL AND course_code != '' ORDER BY course ASC");
    $course_list = $stmt_courses->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    $error_message .= ' Failed to load faculty and course lists: ' . $e->getMessage();
}

// Filters for the main table display
$where = [];
$params = [];
$search_active = false;

if (!empty($_GET['search'])) {
    $search = "%" . trim($_GET['search']) . "%";
    $where[] = "(CONCAT(f.first_name, ' ', IFNULL(f.middle_name, ''), ' ', f.last_name) LIKE ? OR cs.course_code LIKE ? OR cs.subject_code LIKE ? OR cs.subject_name LIKE ? OR cs.year_section LIKE ? OR cs.assigned_room LIKE ?)";
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
    $search_active = true;
}

if (!empty($_GET['date_from']) && !empty($_GET['date_to'])) {
    $where[] = "DATE(al.log_timestamp) BETWEEN ? AND ?";
    $params[] = $_GET['date_from'];
    $params[] = $_GET['date_to'];
    $search_active = true;
}

// New Filter: Filter by Course
if (!empty($_GET['course_filter'])) {
    $where[] = "cs.course_code = ?";
    $params[] = $_GET['course_filter'];
    $search_active = true;
}

// Filter by Status
if (!empty($_GET['status_filter'])) {
    $where[] = "al.status = ?";
    $params[] = $_GET['status_filter'];
    $search_active = true;
}

// Filter by Day (Monday-Saturday)
if (!empty($_GET['day_filter'])) {
    $where[] = "DAYNAME(al.log_timestamp) = ?";
    $params[] = $_GET['day_filter'];
    $search_active = true;
}

$sql = "
    SELECT 
        CONCAT(f.first_name, ' ', IFNULL(f.middle_name, ''), ' ', f.last_name) AS faculty, 
        cs.course_code AS course, 
        cs.subject_code AS sub_code,
        cs.subject_name,
        cs.year_section AS yr_section, 
        cs.assigned_room AS room_assignment, 
        -- FIX APPLIED HERE: Use TIME_FORMAT to convert 24-hour time to 12-hour (h:i A)
        CASE 
            WHEN cs.id IS NULL THEN 'N/A'
            ELSE CONCAT(TIME_FORMAT(cs.start_time, '%h:%i %p'), ' - ', TIME_FORMAT(cs.end_time, '%h:%i %p'))
        END AS schedule_time, 
        rt.rfid_uid AS rfid_code, 
        cs.reader_id, 
        al.log_timestamp AS time_in, 
        al.status
    FROM attendance_logs al 
    LEFT JOIN faculties f ON al.faculty_id = f.id 
    LEFT JOIN class_schedules cs ON al.schedule_id = cs.id 
    LEFT JOIN rfid_tags rt ON al.faculty_id = rt.faculty_id";

if ($where) {
    $sql .= " WHERE " . implode(" AND ", $where);
}
$sql .= " ORDER BY al.log_timestamp DESC, al.id DESC";

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $attendance_logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error_message .= ' Failed to load attendance logs: ' . $e->getMessage();
}

// Capture current search/filter values for sticky form inputs
$search_query = htmlspecialchars($_GET['search'] ?? '');
$date_from = htmlspecialchars($_GET['date_from'] ?? '');
$date_to = htmlspecialchars($_GET['date_to'] ?? '');
$course_filter = htmlspecialchars($_GET['course_filter'] ?? '');
$status_filter = htmlspecialchars($_GET['status_filter'] ?? '');
$day_filter = htmlspecialchars($_GET['day_filter'] ?? '');

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Attendance Report | CEC AttendEase</title>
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
        background: linear-gradient(135deg, var(--main-content-bg-light), var(--main-content-bg-dark));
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

    .sidebar-header {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        padding: 10px 15px 30px;
        color: var(--deep-black);
        font-size: 1.25rem;
        font-weight: 700;
        border-bottom: 1px solid rgba(0,0,0,0.2);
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
        transition: background-color 0.2s ease, color 0.2s ease;
        margin: 0;
    }

    .sidebar ul li a.active {
        background: var(--card-bg-light); /* White background for active */
        color: var(--deep-black);
        font-weight: 600;
        border-right: 5px solid var(--header-color-dark); /* Darker gold active bar */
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

    /* === USER DROPDOWN STYLING (Copied from acc_mgt.php) === */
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

    .mobile-menu-btn {
        display: none;
        background: none;
        border: none;
        font-size: 1.5rem;
        color: var(--deep-black);
        cursor: pointer;
        margin-right: 15px;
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
        transition: all 0.3s ease;
    }
    
    .main-title {
        font-size: 1.8rem;
        font-weight: 700;
        color: var(--deep-black);
        margin: 0;
        text-shadow: 1px 1px 2px rgba(255, 255, 255, 0.7);
        /* This title is now naturally on the left due to justify-content: space-between in header */
    }
    
    /* Removed .menu-icon styles as the button is gone */
    /* Removed .full-width styles as the sidebar is fixed */
    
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

    /* Enhanced Buttons */
    .form-control:focus {
        border-color: var(--gold-yellow);
        box-shadow: 0 0 0 0.25rem rgba(255, 193, 7, 0.25);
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

    .btn-export {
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
         width: 75%;
    }

    .btn-export::before {
        content: '';
        position: absolute;
        top: 0;
        left: -100%;
        width: 100%;
        height: 100%;
        background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
        transition: left 0.5s ease;
    }

    .btn-export:hover {
        background: linear-gradient(135deg, #E6B800 0%, #FFC107 100%);
        color: var(--deep-black);
        transform: translateY(-2px);
        box-shadow: 0 8px 25px rgba(255, 193, 7, 0.4);
    }

    .btn-export:hover::before {
        left: 100%;
    }

    /* Table */
    .table thead {
        background-color: var(--darker-gold);
        color: var(--deep-black);
        font-weight: 600;
        border-top: none;
    }
    
    .table-striped tbody tr:nth-of-type(odd) {
        background-color: #fcfcfc;
    }
    .table-striped tbody tr:hover {
        background-color: var(--main-content-bg-dark);
        transition: background-color 0.2s;
    }
    
    /* Modal Styling for Export */
    .modal-content {
        border-radius: 15px;
        border-top: 5px solid var(--darker-gold);
    }
    .nav-tabs {
        border-bottom: 2px solid var(--darker-gold);
    }
    .nav-tabs .nav-link {
        color: var(--deep-black);
        font-weight: 500;
        border: none;
        border-radius: 10px 10px 0 0;
        margin-right: 5px;
    }
    .nav-tabs .nav-link.active {
        background-color: var(--darker-gold);
        color: var(--deep-black);
        border-color: var(--darker-gold);
        font-weight: 600;
        border-bottom: 3px solid var(--deep-black);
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

        .mobile-menu-btn {
            display: block !important;
        }

        .main-content {
            margin-left: 0;
            margin-top: 65px;
            padding: 15px 20px;
            min-height: calc(100vh - 65px);
        }

        header {
            left: 0;
            padding: 0 20px;
            height: 65px;
        }
    }

    @media (max-width: 576px) {
        .main-content {
            padding: 10px 15px;
        }

        header {
            padding: 0 15px;
            height: 60px;
        }
    }
    </style>
</head>
<body>

<div class="sidebar" id="sidebar">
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
        <li><a href="attendance_report.php" class="active"><i class="fas fa-file-alt"></i> Attendance Report</a></li>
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
        <h2 class="main-title">Attendance Report</h2>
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

<div class="main-content" id="main">
    
    <div class="container-fluid">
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

      

        
        <form method="get" id="filterForm" class="row g-3 align-items-end mb-4">
            
            <div class="col-lg-5 col-md-12">
                <div class="input-group">
                    <input type="text" id="search" name="search" class="form-control" 
                           placeholder="Faculty, Course, Sub-Code, Section, Room" 
                           value="<?= $search_query ?>">
                    
                    <button class="btn btn-search dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="fas fa-sliders-h me-1"></i> Filters
                    </button>
                    
                    <ul class="dropdown-menu dropdown-menu-end p-3 shadow" style="min-width: 300px;">
                        <h6 class="dropdown-header">Additional Filter Options</h6>
                        
                        <div class="mb-3">
                            <label for="course_filter" class="form-label">Filter by Course</label>
                            <select class="form-select form-select-sm" id="course_filter" name="course_filter">
                                <option value="">All Courses</option>
                                <?php foreach ($course_list as $course): ?>
                                    <option value="<?= htmlspecialchars($course) ?>" 
                                        <?= ($course_filter === $course) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($course) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label for="status_filter" class="form-label">Filter by Status</label>
                            <select class="form-select form-select-sm" id="status_filter" name="status_filter">
                                <option value="">All Status</option>
                                <option value="Present" <?= $status_filter === 'Present' ? 'selected' : '' ?>>Present</option>
                                <option value="Late" <?= $status_filter === 'Late' ? 'selected' : '' ?>>Late</option>
                                <option value="Absent" <?= $status_filter === 'Absent' ? 'selected' : '' ?>>Absent</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label for="day_filter" class="form-label">Filter by Day</label>
                            <select class="form-select form-select-sm" id="day_filter" name="day_filter">
                                <option value="">All Days</option>
                                <option value="Monday" <?= $day_filter === 'Monday' ? 'selected' : '' ?>>Monday</option>
                                <option value="Tuesday" <?= $day_filter === 'Tuesday' ? 'selected' : '' ?>>Tuesday</option>
                                <option value="Wednesday" <?= $day_filter === 'Wednesday' ? 'selected' : '' ?>>Wednesday</option>
                                <option value="Thursday" <?= $day_filter === 'Thursday' ? 'selected' : '' ?>>Thursday</option>
                                <option value="Friday" <?= $day_filter === 'Friday' ? 'selected' : '' ?>>Friday</option>
                                <option value="Saturday" <?= $day_filter === 'Saturday' ? 'selected' : '' ?>>Saturday</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label for="date_from" class="form-label">Date From</label>
                            <input type="date" id="date_from" name="date_from" class="form-control form-control-sm" value="<?= $date_from ?>">
                        </div>
                        
                        <div class="mb-3">
                            <label for="date_to" class="form-label">Date To</label>
                            <input type="date" id="date_to" name="date_to" class="form-control form-control-sm" value="<?= $date_to ?>">
                        </div>
                        
                        <hr class="dropdown-divider">
                        <button type="submit" class="btn btn-search btn-sm w-100 mb-2"><i class="fas fa-check me-1"></i> Apply Filters</button>
                        <?php if ($search_active): ?>
                            <a href="attendance_report.php" class="btn btn-clear btn-sm w-100"><i class="fas fa-times me-1"></i> Clear Filters</a>
                        <?php endif; ?>
                    </ul>
                </div>
            </div>
            
            <div class="col-lg-2 col-md-3 d-grid">
                <button type="submit" class="btn btn-search">
                    <i class="fas fa-search"></i> Search
                </button>
            </div>
            
            <?php if ($search_active): ?>
                <div class="col-lg-2 col-md-3 d-grid">
                    <a href="attendance_report.php" class="btn btn-clear">
                        <i class="fas fa-times"></i> Clear
                    </a>
                </div>
            <?php endif; ?>
            
            <div class="col-lg-3 col-md-6 d-grid">
                <button class="btn btn-export" type="button" data-bs-toggle="modal" data-bs-target="#exportModal">
                    <i class="fas fa-download me-1"></i> Generate Export Report
                </button>
            </div>
        </form>
         

        <div class="card-box mt-4">
            <h5 class="section-title mb-3" style="font-size: 1.25rem;"><i class="fas fa-list-alt me-2"></i> Filtered Attendance Records</h5>
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Faculty</th>
                            <th>Course</th>
                            <th>Sub-Code</th>
                            <th>Yr/Sect</th>
                            <th>Room</th>
                            <th>Schedule</th>
                            <th>Time In</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($attendance_logs)): ?>
                            <?php foreach ($attendance_logs as $row): ?>
                                <tr>
                                    <td><?= htmlspecialchars($row['faculty'] ?? 'N/A') ?></td>
                                    <td><?= htmlspecialchars($row['course'] ?? 'N/A') ?></td>
                                    <td><?= htmlspecialchars($row['sub_code'] ?? 'N/A') ?></td>
                                    <td><?= htmlspecialchars($row['yr_section'] ?? 'N/A') ?></td>
                                    <td><?= htmlspecialchars($row['room_assignment'] ?? 'N/A') ?></td>
                                    <td><?= htmlspecialchars($row['schedule_time'] ?? 'N/A') ?></td>
                                    <td><?= date('Y-m-d h:i A', strtotime($row['time_in'] ?? '')) ?></td>
                                     <td>
                                        <?php
                                            $statusRaw = $row['status'] ?? '';
                                            $statusClass = 'bg-secondary';
                                            switch (strtolower($statusRaw)) {
                                                case 'absent':
                                                    $statusClass = 'bg-danger';
                                                    break;
                                                case 'late':
                                                    $statusClass = 'bg-warning text-dark';
                                                    break;
                                                case 'present':
                                                    $statusClass = 'bg-primary';
                                                    break;
                                                default:
                                                    $statusClass = 'bg-secondary';
                                            }
                                        ?>
                                        <span class="badge <?= $statusClass ?>"><?= htmlspecialchars($statusRaw) ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="8" class="text-center text-muted">No attendance records found matching the filters.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="exportModal" tabindex="-1" aria-labelledby="exportModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="exportModalLabel"><i class="fas fa-file-pdf me-2"></i> Export Report</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <ul class="nav nav-tabs" id="myTab" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="faculty-tab" data-bs-toggle="tab" data-bs-target="#faculty-pane" type="button" role="tab" aria-controls="faculty-pane" aria-selected="true">Faculty</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="dept-tab" data-bs-toggle="tab" data-bs-target="#dept-pane" type="button" role="tab" aria-controls="dept-pane" aria-selected="false">Department</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="all-dept-tab" data-bs-toggle="tab" data-bs-target="#all-dept-pane" type="button" role="tab" aria-controls="all-dept-pane" aria-selected="false">All Departments</button>
                    </li>
                </ul>
                <div class="tab-content mt-3" id="myTabContent">
                    <div class="tab-pane fade show active" id="faculty-pane" role="tabpanel" aria-labelledby="faculty-tab">
                        <form action="generate_pdf.php" method="post">
                            <input type="hidden" name="export_type" value="faculty">
                            <div class="mb-3">
                                <label for="faculty_name" class="form-label">Select Faculty:</label>
                                <select class="form-select" id="faculty_name" name="faculty_name" required>
                                    <option value="">-- Choose Faculty --</option>
                                    <?php foreach ($faculty_list as $faculty): ?>
                                        <option value="<?= htmlspecialchars($faculty) ?>"><?= htmlspecialchars($faculty) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="faculty_date_from" class="form-label">Date From</label>
                                    <input type="date" id="faculty_date_from" name="date_from" class="form-control" value="<?= $date_from ?>">
                                </div>
                                <div class="col-md-6">
                                    <label for="faculty_date_to" class="form-label">Date To</label>
                                    <input type="date" id="faculty_date_to" name="date_to" class="form-control" value="<?= $date_to ?>">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-export w-100 mt-3">Export Faculty Report</button>
                        </form>
                    </div>

                    <div class="tab-pane fade" id="dept-pane" role="tabpanel" aria-labelledby="dept-tab">
                        <form action="generate_pdf.php" method="post">
                            <input type="hidden" name="export_type" value="department">
                            <div class="mb-3">
                                <label for="course_name" class="form-label">Select Course:</label>
                                <select class="form-select" id="course_name" name="course_name" required>
                                    <option value="">-- Choose Course --</option>
                                    <?php foreach ($course_list as $course): ?>
                                        <option value="<?= htmlspecialchars($course) ?>"><?= htmlspecialchars($course) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="dept_date_from" class="form-label">Date From</label>
                                    <input type="date" id="dept_date_from" name="date_from" class="form-control" value="<?= $date_from ?>">
                                </div>
                                <div class="col-md-6">
                                    <label for="dept_date_to" class="form-label">Date To</label>
                                    <input type="date" id="dept_date_to" name="date_to" class="form-control" value="<?= $date_to ?>">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-export w-100 mt-3">Export Department Report</button>
                        </form>
                    </div>

                    <div class="tab-pane fade" id="all-dept-pane" role="tabpanel" aria-labelledby="all-dept-tab">
                        <form action="generate_pdf.php" method="post">
                            <input type="hidden" name="export_type" value="all_departments">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="all_dept_date_from" class="form-label">Date From</label>
                                    <input type="date" id="all_dept_date_from" name="date_from" class="form-control" value="<?= $date_from ?>">
                                </div>
                                <div class="col-md-6">
                                    <label for="all_dept_date_to" class="form-label">Date To</label>
                                    <input type="date" id="all_dept_date_to" name="date_to" class="form-control" value="<?= $date_to ?>">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-export w-100 mt-3">Export All Departments Report</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Mobile menu functionality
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
</script>

</body>
</html>