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

// Flash messages
if (isset($_SESSION['message'])) {
    if ($_SESSION['message']['type'] === 'success') {
        $success_message = $_SESSION['message']['text'];
    } else {
        $error_message = $_SESSION['message']['text'];
    }
    unset($_SESSION['message']);
}

// Handle Faculty Search and Pagination
$search_query = isset($_GET['search_faculty']) ? trim($_GET['search_faculty']) : "";
$filter_course = isset($_GET['filter_course']) ? trim($_GET['filter_course']) : '';
$filter_status = isset($_GET['filter_status']) ? trim($_GET['filter_status']) : '';
$filter_day = isset($_GET['filter_day']) ? trim($_GET['filter_day']) : '';
$date_from = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
$date_to = isset($_GET['date_to']) ? trim($_GET['date_to']) : '';
$attendance_logs = []; // Initialize to an empty array
$search_active = false;

// Pagination settings
$records_per_page = 10;
$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$current_page = max(1, $current_page); // Ensure page is at least 1
$offset = ($current_page - 1) * $records_per_page;

// Base query for counting total records
$count_sql = "
    SELECT COUNT(*) as total
    FROM attendance_logs al
    LEFT JOIN faculties f ON al.faculty_id = f.id
    LEFT JOIN class_schedules cs ON al.schedule_id = cs.id
    LEFT JOIN rfid_tags rt ON al.faculty_id = rt.faculty_id
";

// Base query for fetching records
$base_sql = "
    SELECT 
        al.log_timestamp AS time_in,
        al.status,
        al.log_type,
        al.schedule_id,
        CONCAT(f.first_name, ' ', IFNULL(f.middle_name, ''), ' ', f.last_name) AS faculty,
        cs.course_code AS course,
        cs.subject_code,
        cs.subject_name,
        cs.year_section,
        cs.assigned_room,
        CONCAT(
            DATE_FORMAT(cs.start_time, '%h:%i %p'),
            ' - ',
            DATE_FORMAT(cs.end_time, '%h:%i %p')
        ) AS schedule,
        rt.rfid_uid AS rfid_code,
        cs.reader_id
    FROM attendance_logs al
    LEFT JOIN faculties f ON al.faculty_id = f.id
    LEFT JOIN class_schedules cs ON al.schedule_id = cs.id
    LEFT JOIN rfid_tags rt ON al.faculty_id = rt.faculty_id
";

// Get distinct courses for filter dropdown
try {
    $stmt_courses = $pdo->query("SELECT DISTINCT course_code FROM class_schedules WHERE course_code IS NOT NULL AND course_code != '' ORDER BY course_code");
    $courses = $stmt_courses->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $courses = [];
    error_log("Course query error: " . $e->getMessage());
}

$where_conditions = [];
$params = [];

if (!empty($search_query)) {
    $where_conditions[] = "(CONCAT(f.first_name, ' ', IFNULL(f.middle_name, ''), ' ', f.last_name) LIKE ? 
                        OR cs.subject_code LIKE ? 
                        OR cs.course_code LIKE ?)";
    $like_param = "%$search_query%";
    $params[] = $like_param;
    $params[] = $like_param;
    $params[] = $like_param;
    $search_active = true;
}

if (!empty($filter_course)) {
    $where_conditions[] = "cs.course_code = ?";
    $params[] = $filter_course;
    $search_active = true;
}

if (!empty($filter_status)) {
    $where_conditions[] = "al.status = ?";
    $params[] = $filter_status;
    $search_active = true;
}

if (!empty($filter_day)) {
    $where_conditions[] = "DAYNAME(al.log_timestamp) = ?";
    $params[] = $filter_day;
    $search_active = true;
}

if (!empty($date_from) && !empty($date_to)) {
    $where_conditions[] = "DATE(al.log_timestamp) BETWEEN ? AND ?";
    $params[] = $date_from;
    $params[] = $date_to;
    $search_active = true;
}

$where_clause = !empty($where_conditions) ? " WHERE " . implode(" AND ", $where_conditions) : "";

// Get total count
try {
    $count_stmt = $pdo->prepare($count_sql . $where_clause);
    $count_stmt->execute($params);
    $total_records = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
    $total_pages = ceil($total_records / $records_per_page);
} catch (PDOException $e) {
    $error_message = "Failed to count records: " . $e->getMessage();
    $total_records = 0;
    $total_pages = 0;
}

// Fetch paginated records
try {
    $sql = $base_sql . $where_clause . " ORDER BY al.log_timestamp DESC, al.id DESC LIMIT $records_per_page OFFSET $offset";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $attendance_logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error_message = "Failed to load attendance logs: " . $e->getMessage();
}

// Fetch email logs
try {
    $stmt = $pdo->query("
        SELECT 
            el.*,
            el.faculty_name AS logged_faculty_name,
            f.email AS faculty_email_address
        FROM email_logs el
        LEFT JOIN faculties f ON el.faculty_name = CONCAT(f.first_name, ' ', f.last_name)
        ORDER BY el.time_in DESC 
        LIMIT 50
    ");
    $email_logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $email_logs = [];
    $error_message .= (empty($error_message) ? '' : ' | ') . "Failed to load email logs: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Monitor Faculty Attendance | CEC AttendEase</title>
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
    .sidebar-header img { height: 85px; }
    .sidebar ul { list-style: none; padding: 0; margin: 0; }
    .sidebar ul li a {
        display: flex; align-items: center;
        text-decoration: none; color: var(--deep-black);
        padding: 12px 25px; font-weight: 500;
        transition: background-color 0.2s ease, color 0.2s ease;
    }
    .sidebar ul li a.active {
        background: var(--card-bg-light);
        color: var(--deep-black);
        font-weight: 600;
        border-right: 5px solid var(--header-color-dark);
    }
    .sidebar ul li a:not(.active):hover { background-color: var(--gold-yellow); }
    .sidebar ul li a i { margin-right: 15px; width: 20px; text-align: center; }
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
    .form-control:focus {
        border-color: var(--gold-yellow);
        box-shadow: 0 0 0 0.25rem rgba(255, 193, 7, 0.25);
    }
    /* Enhanced Buttons */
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
    .nav-tabs { border-bottom: 2px solid var(--darker-gold); }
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
    .table thead { background-color: var(--darker-gold); color: var(--deep-black); font-weight: 600; }
    .table-striped tbody tr:nth-of-type(odd) { background-color: #fcfcfc; }
    .table-striped tbody tr:hover { background-color: var(--main-content-bg-dark); transition: background-color 0.2s; }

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
        <li><a href="monitor_attendance.php" class="active"><i class="fas fa-chalkboard-teacher"></i> Monitor Faculty Attendance</a></li>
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
        <h2 class="main-title">Monitor Faculty Attendance</h2>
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

        <div class="d-flex justify-content-between align-items-start mb-4">
            <h4 class="section-title mb-0"><i class="fas fa-eye me-2"></i> Attendance & Email Logs</h4>
            
            <form method="get" action="monitor_attendance.php" id="filterForm" class="d-flex align-items-end gap-2" style="flex: 1; max-width: 600px; justify-content: flex-end;">
                <div class="input-group" style="flex: 1;">
                    <input type="text" name="search_faculty" class="form-control" 
                           placeholder="Search Faculty, Course..." 
                           value="<?= htmlspecialchars($search_query) ?>">
                    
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
                            <label for="filter_status" class="form-label">Filter by Status</label>
                            <select class="form-select form-select-sm" id="filter_status" name="filter_status">
                                <option value="">All Status</option>
                                <option value="Present" <?= $filter_status === 'Present' ? 'selected' : '' ?>>Present</option>
                                <option value="Late" <?= $filter_status === 'Late' ? 'selected' : '' ?>>Late</option>
                                <option value="Absent" <?= $filter_status === 'Absent' ? 'selected' : '' ?>>Absent</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label for="filter_day" class="form-label">Filter by Day</label>
                            <select class="form-select form-select-sm" id="filter_day" name="filter_day">
                                <option value="">All Days</option>
                                <option value="Monday" <?= $filter_day === 'Monday' ? 'selected' : '' ?>>Monday</option>
                                <option value="Tuesday" <?= $filter_day === 'Tuesday' ? 'selected' : '' ?>>Tuesday</option>
                                <option value="Wednesday" <?= $filter_day === 'Wednesday' ? 'selected' : '' ?>>Wednesday</option>
                                <option value="Thursday" <?= $filter_day === 'Thursday' ? 'selected' : '' ?>>Thursday</option>
                                <option value="Friday" <?= $filter_day === 'Friday' ? 'selected' : '' ?>>Friday</option>
                                <option value="Saturday" <?= $filter_day === 'Saturday' ? 'selected' : '' ?>>Saturday</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label for="date_from" class="form-label">Date From</label>
                            <input type="date" id="date_from" name="date_from" class="form-control form-control-sm" value="<?= htmlspecialchars($date_from) ?>">
                        </div>
                        
                        <div class="mb-3">
                            <label for="date_to" class="form-label">Date To</label>
                            <input type="date" id="date_to" name="date_to" class="form-control form-control-sm" value="<?= htmlspecialchars($date_to) ?>">
                        </div>
                        
                        <hr class="dropdown-divider">
                        <button type="submit" class="btn btn-search btn-sm w-100 mb-2"><i class="fas fa-check me-1"></i> Apply Filters</button>
                        <?php if ($search_active): ?>
                            <a href="monitor_attendance.php" class="btn btn-clear btn-sm w-100"><i class="fas fa-times me-1"></i> Clear Filters</a>
                        <?php endif; ?>
                    </ul>
                </div>
                
                <button type="submit" class="btn btn-search">
                    <i class="fas fa-search"></i> Search
                </button>
                
                <?php if ($search_active): ?>
                    <a href="monitor_attendance.php" class="btn btn-clear">
                        <i class="fas fa-times"></i> Clear
                    </a>
                <?php endif; ?>
            </form>
        </div>

        <ul class="nav nav-tabs" id="attendanceTabs" role="tablist">
            <li class="nav-item">
                <a class="nav-link active" id="view-tab" data-bs-toggle="tab" href="#view" role="tab" aria-controls="view" aria-selected="true">
                    <i class="fas fa-list-alt me-1"></i> Attendance Records
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" id="email-tab" data-bs-toggle="tab" href="#email" role="tab" aria-controls="email" aria-selected="false">
                    <i class="fas fa-envelope me-1"></i> Email Log
                </a>
            </li>
        </ul>

        <div class="tab-content">
            <div class="tab-pane fade show active" id="view" role="tabpanel" aria-labelledby="view-tab">
                <div class="card-box mt-0 rounded-top-0">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Faculty</th>
                                    <th>Course</th>
                                    <th>Subject Code</th>
                                    <th>Yr/Sect</th>
                                    <th>Room</th>
                                    <th>Schedule</th>
                                    <th>Reader ID</th>
                                    <th>Time In</th>
                                    <th>Status</th>
                                    <th>Log Type</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($attendance_logs)): ?>
                                    <?php foreach ($attendance_logs as $row): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($row['faculty'] ?? 'N/A') ?></td>
                                            <td><?= htmlspecialchars($row['course'] ?? 'N/A') ?></td>
                                            <td><?= htmlspecialchars($row['subject_code'] ?? 'N/A') ?></td>
                                            <td><?= htmlspecialchars($row['year_section'] ?? 'N/A') ?></td>
                                            <td><?= htmlspecialchars($row['assigned_room'] ?? 'N/A') ?></td>
                                            <td><?= htmlspecialchars($row['schedule'] ?? 'N/A') ?></td>
                                            <td><?= htmlspecialchars($row['reader_id'] ?? 'N/A') ?></td>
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
                                            <td><?= htmlspecialchars($row['log_type'] ?? 'N/A') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="10" class="text-center text-muted">No attendance records found for the search criteria.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                        <nav aria-label="Attendance records pagination" class="mt-4">
                            <ul class="pagination justify-content-center">
                                <!-- Previous button -->
                                <?php if ($current_page > 1): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $current_page - 1])) ?>" aria-label="Previous">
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
                                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => 1])) ?>">1</a>
                                    </li>
                                    <?php if ($start_page > 2): ?>
                                        <li class="page-item disabled">
                                            <span class="page-link">...</span>
                                        </li>
                                    <?php endif; ?>
                                <?php endif; ?>

                                <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                                    <li class="page-item <?= $i == $current_page ? 'active' : '' ?>">
                                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>"><?= $i ?></a>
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
                                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $total_pages])) ?>"><?= $total_pages ?></a>
                                    </li>
                                <?php endif; ?>

                                <!-- Next button -->
                                <?php if ($current_page < $total_pages): ?>
                                    <li class="page-item">
                                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $current_page + 1])) ?>" aria-label="Next">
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
                            
                            <!-- Pagination info -->
                            <div class="text-center text-muted mt-2">
                                Showing <?= $offset + 1 ?> to <?= min($offset + $records_per_page, $total_records) ?> of <?= $total_records ?> records
                                (Page <?= $current_page ?> of <?= $total_pages ?>)
                            </div>
                        </nav>
                    <?php endif; ?>
                </div>
            </div>

            <div class="tab-pane fade" id="email" role="tabpanel" aria-labelledby="email-tab">
                <div class="card-box mt-0 rounded-top-0">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover align-middle">
                            <thead>
                                <tr>
                                    <th>Faculty Name</th>
                                    <th>Email Address</th>
                                    <th>Course Code</th>
                                    <th>Subject Name</th>
                                    <th>Timestamp</th>
                                    <th>Email Status</th>
                                    
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($email_logs)): ?>
                                    <?php foreach ($email_logs as $log): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($log['logged_faculty_name'] ?? 'N/A') ?></td>
                                            <td><?= htmlspecialchars($log['faculty_email_address'] ?? 'N/A') ?></td>
                                            <td><?= htmlspecialchars($log['course_code'] ?? 'N/A') ?></td>
                                            <td><?= htmlspecialchars($log['subject'] ?? 'N/A') ?></td>
                                            <td><?= date('Y-m-d h:i A', strtotime($log['time_in'] ?? '')) ?></td>
                                            <td>
                                                <span class="badge 
                                                    <?php 
                                                        if (strtolower($log['email_status']) == 'sent') echo 'text-bg-success';
                                                        else if (strtolower($log['email_status']) == 'failed') echo 'text-bg-danger';
                                                        else echo 'text-bg-info';
                                                    ?>">
                                                     <?= htmlspecialchars($log['email_status'] ?? 'N/A') ?>
                                                </span>
                                            </td>

                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="7" class="text-center text-muted">No email logs found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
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
