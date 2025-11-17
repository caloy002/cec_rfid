<?php
require_once __DIR__ . '/../includes/db.php';
session_start();


session_start();

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: login.php'); 
    exit;
}

// Restrict access to Dean of CEC only
if ($_SESSION['user_role'] !== 'Dean of CEC') {
    header('Location: unauthorized.php');
    exit;
}
$user_name = $_SESSION['user_name'] ?? 'User';
$user_role = $_SESSION['user_role'] ?? 'Role Undefined';


// Initialize message
$message = "";

$success_message = '';
$error_message = '';
$attendance_logs = [];

// Fetch unique faculty names and courses for the export modal dropdowns
try {
    $stmt_faculty = $pdo->query(
        "SELECT DISTINCT 
            CONCAT(f.first_name, ' ', f.middle_name, ' ', f.last_name) AS faculty
         FROM attendance_logs al
         JOIN faculties f ON al.faculty_id = f.id
         ORDER BY faculty ASC"
    );
    $faculty_list = $stmt_faculty->fetchAll(PDO::FETCH_COLUMN);

    $stmt_courses = $pdo->query(
        "SELECT DISTINCT 
            cs.course_code AS course
         FROM attendance_logs al
         LEFT JOIN class_schedules cs ON al.schedule_id = cs.id
         WHERE cs.course_code IS NOT NULL AND cs.course_code != ''
         ORDER BY course ASC"
    );
    $course_list = $stmt_courses->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    $error_message = 'Failed to load faculty and course lists.';
}


// Filters for the main table display
$where = [];
$params = [];

if (!empty($_GET['search'])) {
    $search = "%" . trim($_GET['search']) . "%";
    $where[] = "(
        CONCAT_WS(' ', f.first_name, NULLIF(f.middle_name, ''), f.last_name) LIKE ?
        OR COALESCE(cs.course_code, '') LIKE ?
        OR COALESCE(cs.subject_code, cs.sub_code, '') LIKE ?
        OR COALESCE(cs.year_section, '') LIKE ?
        OR COALESCE(cs.assigned_room, '') LIKE ?
    )";
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
    $params[] = $search;
}

if (!empty($_GET['date_from']) && !empty($_GET['date_to'])) {
    $where[] = "DATE(al.log_timestamp) BETWEEN ? AND ?";
    $params[] = $_GET['date_from'];
    $params[] = $_GET['date_to'];
}

if (!empty($_GET['course_filter'])) {
    $where[] = "COALESCE(cs.course_code, '') = ?";
    $params[] = $_GET['course_filter'];
}

// Pagination settings
$records_per_page = 10;
$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($current_page - 1) * $records_per_page;

// Count total records for pagination
$count_sql = "SELECT COUNT(*) as total
        FROM attendance_logs al
        JOIN faculties f ON al.faculty_id = f.id
        LEFT JOIN class_schedules cs ON al.schedule_id = cs.id
        LEFT JOIN rfid_tags rt ON al.faculty_id = rt.faculty_id";
if ($where) {
    $count_sql .= " WHERE " . implode(" AND ", $where);
}

$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute($params);
$total_records = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
$total_pages = ceil($total_records / $records_per_page);

// Main query with pagination
$sql = "SELECT 
            TRIM(CONCAT_WS(' ', f.first_name, NULLIF(f.middle_name, ''), f.last_name)) AS faculty,
            COALESCE(cs.course_code, 'N/A') AS course,
            COALESCE(cs.subject_code, cs.sub_code, 'N/A') AS sub_code,
            COALESCE(cs.year_section, 'N/A') AS yr_section,
            COALESCE(cs.assigned_room, 'N/A') AS room_assignment,
            CASE WHEN cs.start_time IS NOT NULL AND cs.end_time IS NOT NULL THEN CONCAT(cs.start_time, ' - ', cs.end_time) ELSE 'N/A' END AS schedule_time,
            rt.rfid_uid AS rfid_code,
            cs.reader_id,
            al.log_timestamp AS time_in,
            al.status
        FROM attendance_logs al
        JOIN faculties f ON al.faculty_id = f.id
        LEFT JOIN class_schedules cs ON al.schedule_id = cs.id
        LEFT JOIN rfid_tags rt ON al.faculty_id = rt.faculty_id";
if ($where) {
    $sql .= " WHERE " . implode(" AND ", $where);
}
$sql .= " ORDER BY al.log_timestamp DESC, al.id DESC LIMIT $records_per_page OFFSET $offset";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$attendance_logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Attendance Report</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
    body {
        font-family: "Poppins", sans-serif;
        background: url('bg.jpg') no-repeat center center fixed;
        background-size: cover;
        color: var(--deep-black);
        min-height: 100vh;
        overflow-x: hidden;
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
        display: inline-block;
        font-size: 0.8rem;
        font-weight: 600;
        background-color: #212529 !important; /* deep black */
        color: #FFD966 !important; /* golden text */
        padding: 6px 12px;
        border-radius: 20px;
        box-shadow: 0 2px 6px rgba(0,0,0,0.25);
        text-transform: none;
        vertical-align: middle;
        margin-top: 4px;
    }
      
        main.main-content {
            padding-top: 120px;
            min-height: calc(100vh - 120px);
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
            margin-bottom: 2rem;
        }

        .hero-title {
            font-size: 3rem;
            font-weight: 800;
            line-height: 1.2;
            color: #fff;
        }

        .highlight-text {
            background: linear-gradient(90deg, #FFC107 0%, #FFD966 100%);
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

        .btn-get-started {
            background-color: #FFC107;
            color: #000000ff;
            font-weight: 700;
            padding: 14px 35px;
            border-radius: 50px;
            font-size: 1.1rem;
            margin: 10px 15px 0 0;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
        }

        .btn-get-started:hover {
            background-color: #FFC107;
            color: #ffffffff;
            transform: scale(1.05);
        }

        .btn-search {
            background-color: var(--darker-gold);
            color: var(--deep-black);
            border: none;
            font-weight: 600;
        }

        .btn-search:hover {
            background-color: var(--header-color-dark);
            color: white;
        }

        .btn-clear {
            background-color: #6c757d;
            color: white;
            border: none;
        }

        .btn-clear:hover {
            background-color: #5a6268;
            color: white;
        }

        /* Reports Section Styling */
        .reports-container {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            margin: 20px auto;
            max-width: 1200px;
            overflow: hidden;
        }

        .reports-header {
            background: linear-gradient(90deg, #FFC107 0%, #FFD966 100%);
            padding: 25px 30px;
            border-bottom: 3px solid #E6B800;
        }

        .reports-title {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--deep-black);
            margin: 0;
            display: flex;
            align-items: center;
        }

        .reports-title i {
            margin-right: 12px;
            font-size: 1.5rem;
        }

        .filter-section {
            background: white;
            padding: 25px 30px;
            border-bottom: 1px solid #e9ecef;
        }

        .search-container {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
            border: 2px solid #f8f9fa;
            transition: all 0.3s ease;
        }

        .search-container:hover {
            border-color: #FFC107;
            box-shadow: 0 6px 20px rgba(255, 193, 7, 0.15);
        }

        .search-input {
            border: 2px solid #e9ecef;
            border-radius: 12px;
            padding: 12px 20px;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: #f8f9fa;
        }

        .search-input:focus {
            border-color: #FFC107;
            background: white;
            box-shadow: 0 0 0 3px rgba(255, 193, 7, 0.1);
        }

        .filter-dropdown {
            background: linear-gradient(135deg, #FFC107 0%, #FFD966 100%);
            border: none;
            border-radius: 12px;
            padding: 12px 20px;
            font-weight: 600;
            color: var(--deep-black);
            transition: all 0.3s ease;
        }

        .filter-dropdown:hover {
            background: linear-gradient(135deg, #E6B800 0%, #FFC107 100%);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(255, 193, 7, 0.3);
        }

        .filter-menu {
            border-radius: 15px;
            border: 2px solid #FFC107;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.15);
            padding: 20px;
            min-width: 350px;
        }

        .filter-menu .dropdown-header {
            background: linear-gradient(90deg, #FFC107 0%, #FFD966 100%);
            color: var(--deep-black);
            font-weight: 700;
            padding: 10px 15px;
            margin: -20px -20px 15px -20px;
            border-radius: 13px 13px 0 0;
        }

        .form-label {
            font-weight: 600;
            color: var(--deep-black);
            margin-bottom: 8px;
        }

        .form-select, .form-control {
            border: 2px solid #e9ecef;
            border-radius: 10px;
            padding: 10px 15px;
            transition: all 0.3s ease;
        }

        .form-select:focus, .form-control:focus {
            border-color: #FFC107;
            box-shadow: 0 0 0 3px rgba(255, 193, 7, 0.1);
        }

        .btn-apply-filters {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            border: none;
            border-radius: 10px;
            padding: 10px 20px;
            font-weight: 600;
            color: white;
            transition: all 0.3s ease;
        }

        .btn-apply-filters:hover {
            background: linear-gradient(135deg, #218838 0%, #1ea085 100%);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(40, 167, 69, 0.3);
        }

        .btn-clear-filters {
            background: linear-gradient(135deg, #6c757d 0%, #495057 100%);
            border: none;
            border-radius: 10px;
            padding: 10px 20px;
            font-weight: 600;
            color: white;
            transition: all 0.3s ease;
        }

        .btn-clear-filters:hover {
            background: linear-gradient(135deg, #5a6268 0%, #343a40 100%);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(108, 117, 125, 0.3);
        }

        .table-container {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
            margin: 20px;
        }

        .table-header {
            background: linear-gradient(90deg, #FFC107 0%, #FFD966 100%);
            padding: 20px 30px;
            border-bottom: 3px solid #E6B800;
        }

        .table-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--deep-black);
            margin: 0;
            display: flex;
            align-items: center;
        }

        .table-title i {
            margin-right: 10px;
            font-size: 1.3rem;
        }

        .table {
            margin: 0;
            border-collapse: separate;
            border-spacing: 0;
        }

        .table thead th {
            background: linear-gradient(90deg, #f8f9fa 0%, #e9ecef 100%);
            color: var(--deep-black);
            font-weight: 700;
            padding: 15px 12px;
            border: none;
            border-bottom: 2px solid #dee2e6;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .table tbody tr {
            transition: all 0.3s ease;
        }

        .table tbody tr:hover {
            background: linear-gradient(90deg, #fff3cd 0%, #ffeaa7 100%);
            transform: scale(1.01);
        }

        .table tbody td {
            padding: 15px 12px;
            border: none;
            border-bottom: 1px solid #f8f9fa;
            vertical-align: middle;
        }

        .export-btn {
            background: linear-gradient(135deg, #FFC107 0%, #FFD966 100%);
            border: none;
            border-radius: 10px;
            padding: 10px 20px;
            font-weight: 600;
            color: var(--deep-black);
            transition: all 0.3s ease;
        }

        .export-btn:hover {
            background: linear-gradient(135deg, #E6B800 0%, #FFC107 100%);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(255, 193, 7, 0.3);
        }

        /* Pagination Styling */
        .pagination-container {
            background: white;
            padding: 20px 30px;
            border-top: 1px solid #e9ecef;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .pagination-info {
            color: #6c757d;
            font-weight: 500;
        }

        .pagination {
            margin: 0;
            display: flex;
            list-style: none;
            gap: 5px;
        }

        .pagination .page-item {
            margin: 0;
        }

        .pagination .page-link {
            background: #f8f9fa;
            border: 2px solid #e9ecef;
            color: var(--deep-black);
            padding: 8px 12px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s ease;
            min-width: 40px;
            text-align: center;
        }

        .pagination .page-link:hover {
            background: linear-gradient(135deg, #FFC107 0%, #FFD966 100%);
            border-color: #FFC107;
            color: var(--deep-black);
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(255, 193, 7, 0.3);
        }

        .pagination .page-item.active .page-link {
            background: linear-gradient(135deg, #FFC107 0%, #FFD966 100%);
            border-color: #E6B800;
            color: var(--deep-black);
            font-weight: 700;
        }

        .pagination .page-item.disabled .page-link {
            background: #e9ecef;
            color: #6c757d;
            cursor: not-allowed;
        }

        .pagination .page-item.disabled .page-link:hover {
            transform: none;
            box-shadow: none;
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
            .hero-title { 
                font-size: 2.2rem; 
            }
            .hero-description { 
                font-size: 1rem; 
            }
            .reports-container {
                margin: 10px;
                max-width: none;
            }
            .reports-header, .filter-section {
                padding: 20px 15px;
            }
            .table-container {
                margin: 10px;
            }
        }
        /* Menu Bar */
        .menu-bar {
            background: #ffffff;
            padding: 12px 20px;
            display: flex;
            align-items: center;
            box-shadow: 0 2px 6px rgba(0,0,0,.08);
            border-radius: 12px;
        }
        .menu-icon { font-size: 22px; margin-right: 15px; cursor: pointer; color: #444; }
        .menu-title { font-size: 18px; font-weight: 600; margin: 0; }
        .search-bar {
            position: relative;
        }
        .search-bar input {
            padding-right: 35px; /* space for the icon */
        }
        .search-bar i {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            color: #aaa;
            cursor: pointer;
        }
        .btn-export {
            background-color: #f6c700;
            color: #000;
            font-weight: bold;
        }
        .btn-export:hover {
            background-color: #f8d83e;
            color: #000;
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
            <li><a class="dropdown-item" href="dean_settings.php"><i class="fas fa-cog me-2"></i> Settings / Profile</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item text-danger" href="login.php"><i class="fas fa-sign-out-alt me-2"></i> Logout</a></li>
        </ul>
    </div>
</header>

<main class="main-content">
    <div class="hero-section">
        <h1 class="hero-title">
            <span class="highlight-text">Welcome, Dean</span>
        </h1>
        <p class="hero-description">
            This section provides comprehensive attendance reports for CEC. Use filters, export summaries, or download full records for auditing and compliance. Monitor faculty attendance patterns and generate detailed reports for administrative purposes.
        </p>
        <div>
            <button class="btn btn-get-started" onclick="scrollToReports()">
                <i class="fas fa-chart-line me-2"></i> Get Started
            </button>
        </div>
    </div>
</main>

<div class="container-fluid" style="padding-top: 100px; min-height: 100vh;">

    <div class="reports-container" id="reports-section">
        <div class="reports-header">
            <h2 class="reports-title">
                <i class="fas fa-chart-bar"></i>
                Attendance Reports
            </h2>
        </div>
        
        <div class="filter-section">
            <div class="search-container">
                <form method="get" id="filterForm">
                    <div class="row g-3 align-items-end">
                        <div class="col-lg-8 col-md-12">
                            <div class="input-group">
                                <input type="text" id="search" name="search" class="form-control search-input" 
                                       placeholder="Search Faculty, Course, Sub-Code, Section, Room..." 
                                       value="<?= htmlspecialchars($_GET['search'] ?? '') ?>">
                                
                                <button class="btn filter-dropdown dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                    <i class="fas fa-sliders-h me-2"></i> Filters
                                </button>
                                
                                <ul class="dropdown-menu filter-menu dropdown-menu-end">
                                    <h6 class="dropdown-header">Filter Options</h6>
                                    
                                    <div class="mb-3">
                                        <label for="course_filter" class="form-label">Filter by Course</label>
                                        <select class="form-select" id="course_filter" name="course_filter">
                                            <option value="">All Courses</option>
                                            <?php foreach ($course_list as $course): ?>
                                                <option value="<?= htmlspecialchars($course) ?>" 
                                                    <?= (($_GET['course_filter'] ?? '') === $course) ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($course) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label for="date_from" class="form-label">Date From</label>
                                        <input type="date" id="date_from" name="date_from" class="form-control" value="<?= htmlspecialchars($_GET['date_from'] ?? '') ?>">
                                    </div>
                                    
                                    <div class="mb-3">
                                        <label for="date_to" class="form-label">Date To</label>
                                        <input type="date" id="date_to" name="date_to" class="form-control" value="<?= htmlspecialchars($_GET['date_to'] ?? '') ?>">
                                    </div>
                                    
                                    <hr class="dropdown-divider">
                                    <div class="d-grid gap-2">
                                        <button type="submit" class="btn btn-apply-filters">
                                            <i class="fas fa-check me-2"></i> Apply Filters
                                        </button>
                                        <a href="dean_report.php" class="btn btn-clear-filters">
                                            <i class="fas fa-times me-2"></i> Clear All Filters
                                        </a>
                                    </div>
                                </ul>
                            </div>
                        </div>
                        <div class="col-lg-4 col-md-12">
                            <button class="btn export-btn w-100" type="button" data-bs-toggle="modal" data-bs-target="#exportModal">
                                <i class="fas fa-download me-2"></i> Generate Export Report
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="table-container">
            <div class="table-header">
                <h3 class="table-title">
                    <i class="fas fa-table"></i>
                    Attendance Records
                </h3>
            </div>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Faculty</th>
                            <th>Course</th>
                            <th>Sub-Code</th>
                            <th>Yr & Section</th>
                            <th>Room Assignment</th>
                            <th>Schedule</th>
                            <th>RFID Code</th>
                            <th>Reader ID</th>
                            <th>Time In</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($attendance_logs)): ?>
                            <?php foreach ($attendance_logs as $i => $row): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($row['faculty']) ?></strong></td>
                                    <td><span class="badge bg-primary"><?= htmlspecialchars($row['course']) ?></span></td>
                                    <td><?= htmlspecialchars($row['sub_code'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($row['yr_section']) ?></td>
                                    <td><?= htmlspecialchars($row['room_assignment']) ?></td>
                                    <td><small><?= htmlspecialchars($row['schedule_time']) ?></small></td>
                                    <td><code><?= htmlspecialchars($row['rfid_code']) ?></code></td>
                                    <td><?= htmlspecialchars($row['reader_id']) ?></td>
                                    <td><small><?= htmlspecialchars($row['time_in']) ?></small></td>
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
                            <tr>
                                <td colspan="10" class="text-center text-muted py-5">
                                    <i class="fas fa-inbox fa-3x mb-3 d-block"></i>
                                    <h5>No attendance records found</h5>
                                    <p>Try adjusting your search criteria or date range.</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
        <div class="pagination-container">
            <div class="pagination-info">
                Showing <?= $offset + 1 ?> to <?= min($offset + $records_per_page, $total_records) ?> of <?= $total_records ?> records
            </div>
            <nav aria-label="Page navigation">
                <ul class="pagination">
                    <!-- Previous button -->
                    <li class="page-item <?= $current_page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $current_page - 1])) ?>#reports-section" aria-label="Previous">
                            <span aria-hidden="true">&laquo;</span>
                        </a>
                    </li>

                    <!-- Page numbers -->
                    <?php
                    $start_page = max(1, $current_page - 2);
                    $end_page = min($total_pages, $current_page + 2);
                    
                    // Show first page if not in range
                    if ($start_page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => 1])) ?>#reports-section">1</a>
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
                            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>#reports-section"><?= $i ?></a>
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
                            <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $total_pages])) ?>#reports-section"><?= $total_pages ?></a>
                        </li>
                    <?php endif; ?>

                    <!-- Next button -->
                    <li class="page-item <?= $current_page >= $total_pages ? 'disabled' : '' ?>">
                        <a class="page-link" href="?<?= http_build_query(array_merge($_GET, ['page' => $current_page + 1])) ?>#reports-section" aria-label="Next">
                            <span aria-hidden="true">&raquo;</span>
                        </a>
                    </li>
                </ul>
            </nav>
        </div>
        <?php endif; ?>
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
                        <button class="nav-link active" id="faculty-tab" data-bs-toggle="tab" data-bs-target="#faculty-pane" type="button" role="tab" aria-controls="faculty-pane" aria-selected="true">Faculty Report</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="dept-tab" data-bs-toggle="tab" data-bs-target="#dept-pane" type="button" role="tab" aria-controls="dept-pane" aria-selected="false">Department Report</button>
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
                                    <input type="date" id="faculty_date_from" name="date_from" class="form-control" value="<?= htmlspecialchars($_GET['date_from'] ?? '') ?>">
                                </div>
                                <div class="col-md-6">
                                    <label for="faculty_date_to" class="form-label">Date To</label>
                                    <input type="date" id="faculty_date_to" name="date_to" class="form-control" value="<?= htmlspecialchars($_GET['date_to'] ?? '') ?>">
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
                                    <input type="date" id="dept_date_from" name="date_from" class="form-control" value="<?= htmlspecialchars($_GET['date_from'] ?? '') ?>">
                                </div>
                                <div class="col-md-6">
                                    <label for="dept_date_to" class="form-label">Date To</label>
                                    <input type="date" id="dept_date_to" name="date_to" class="form-control" value="<?= htmlspecialchars($_GET['date_to'] ?? '') ?>">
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
                                    <input type="date" id="all_dept_date_from" name="date_from" class="form-control" value="<?= htmlspecialchars($_GET['date_from'] ?? '') ?>">
                                </div>
                                <div class="col-md-6">
                                    <label for="all_dept_date_to" class="form-label">Date To</label>
                                    <input type="date" id="all_dept_date_to" name="date_to" class="form-control" value="<?= htmlspecialchars($_GET['date_to'] ?? '') ?>">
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

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.23/jspdf.plugin.autotable.min.js"></script>
<script>
document.getElementById("menuBtn").addEventListener("click", function() {
    document.getElementById("sidebar").classList.toggle("active");
    document.getElementById("main").classList.toggle("shifted");
});

function scrollToReports() {
    document.getElementById('reports-section').scrollIntoView({ 
        behavior: 'smooth',
        block: 'start'
    });
}

// Handle pagination clicks to maintain scroll position
document.addEventListener('DOMContentLoaded', function() {
    // Check if URL has hash fragment for reports section
    if (window.location.hash === '#reports-section') {
        // Small delay to ensure page is fully loaded
        setTimeout(function() {
            scrollToReports();
        }, 200);
    }
    
    // Add click handlers to pagination links
    const paginationLinks = document.querySelectorAll('.pagination .page-link');
    paginationLinks.forEach(function(link) {
        link.addEventListener('click', function(e) {
            // Small delay to allow the page to load, then scroll to reports section
            setTimeout(function() {
                scrollToReports();
            }, 100);
        });
    });
});

</script>

</div>

</body>
</html>