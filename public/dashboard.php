<?php
require_once __DIR__ . '/../includes/db.php';
session_start();

date_default_timezone_set('Asia/Manila');

// 1. Session Check and User Data Fetch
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

// --- Recent Attendance Logs ---
try {
    $recent = $pdo->query("
        SELECT 
            CONCAT(f.first_name, ' ', IFNULL(f.middle_name, ''), ' ', f.last_name) AS faculty_name,
            rt.rfid_uid AS rfid_code, 
            al.log_timestamp,
            al.log_type,
            al.status
        FROM 
            attendance_logs al
        LEFT JOIN 
            faculties f ON al.faculty_id = f.id
        LEFT JOIN
            rfid_tags rt ON al.faculty_id = rt.faculty_id
        WHERE 
            DATE(al.log_timestamp) = CURDATE()
        ORDER BY 
            al.log_timestamp DESC, al.id DESC
        LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $recent = [];
    error_log("Database error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CEC Faculty Attendance Dashboard</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="css/responsive.css" rel="stylesheet">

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

    /* Welcome text styling */
    .welcome-text {
        color: var(--edit-blue); /* bootstrap-like blue */
        font-weight: 800;
        display: inline-block;
    }

    /* Dashboard Stats Cards */
    .stats-card {
        background: linear-gradient(135deg, rgba(255,255,255,0.95) 0%, rgba(248,249,250,0.95) 100%);
        border: none;
        border-radius: 16px;
        box-shadow: 0 10px 26px rgba(0, 0, 0, 0.10);
        padding: 18px 16px;
        border-top: 6px solid var(--darker-gold);
        backdrop-filter: saturate(140%) blur(8px);
        position: relative;
        overflow: hidden;
        transition: all 0.3s ease;
    }

    .stats-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 20px 40px rgba(0, 0, 0, 0.15);
    }

    .stats-card::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 6px;
        background: linear-gradient(90deg, #FFC107 0%, #FFD966 50%, #FFC107 100%);
        opacity: 0.9;
    }

    .stats-icon {
        font-size: 2.2rem;
        color: var(--darker-gold);
        margin-bottom: 8px;
    }

    .stats-number {
        font-size: 2rem;
        font-weight: 800;
        color: var(--deep-black);
        margin-bottom: 2px;
    }

    .stats-label {
        font-size: 0.9rem;
        font-weight: 600;
        color: var(--deep-black);
        opacity: 0.8;
    }

    /* Recent Attendance Table */
    .attendance-table {
        background: var(--card-bg-light);
        border-radius: 15px;
        overflow: hidden;
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
    }

    .attendance-table thead {
        background: linear-gradient(135deg, var(--darker-gold) 0%, var(--header-color-mid) 100%);
        color: var(--deep-black);
        font-weight: 700;
    }

    .attendance-table thead th {
        border: none;
        padding: 15px 12px;
        font-size: 0.9rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .attendance-table tbody tr {
        border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        transition: all 0.3s ease;
    }

    .attendance-table tbody tr:hover {
        background-color: rgba(255, 193, 7, 0.1);
    }

    .attendance-table tbody td {
        padding: 12px;
        border: none;
        vertical-align: middle;
    }

    .empty-log-message {
        text-align: center;
        font-style: italic;
        color: #6c757d;
        padding: 40px 0;
    }

    /* =============================== */
    /* RESPONSIVE ADAPTATIONS */
    /* =============================== */
    /* Ensure card-box never overflows and uses box-sizing */
    .card-box { box-sizing: border-box; max-width: 100%; }

    /* Small and medium screens: collapse sidebar into off-canvas */
    @media (max-width: 991px) {
        .sidebar {
            transform: translateX(-100%);
            width: 240px; /* keep a sensible width when opened */
            transition: transform 0.25s ease;
        }

        /* When toggled (via mobile menu button) show the sidebar */
        .sidebar.show {
            transform: translateX(0);
            box-shadow: 2px 0 20px rgba(0,0,0,0.25);
            z-index: 1100;
        }

        /* Header should span full width when sidebar is hidden */
        header { left: 0; padding: 0 20px; }

        /* Main content uses full width when sidebar is collapsed */
        .main-content {
            margin-left: 0;
            padding: 18px 18px;
        }

        /* Make mobile menu button visible and usable */
        .mobile-menu-btn.d-none { display: inline-block !important; }

        /* Slightly reduce heading sizes on smaller screens */
        .main-title { font-size: 1.25rem; }
        .section-title { font-size: 1.15rem; }
    }

    /* Extra small screens: tighten spacing and scale typography */
    @media (max-width: 575px) {
        body { font-size: 14px; }
        .card-box { padding: 14px; border-radius: 12px; }
        .welcome-card { padding: 12px; }
        .section-title { font-size: 1.05rem; }
        .welcome-text { font-size: 1.05rem; }
        .stats-card { padding: 14px 12px; border-radius: 12px; }
        .stats-icon { font-size: 1.8rem; margin-bottom: 6px; }
        .stats-number { font-size: 1.6rem; }
        .stats-label { font-size: 0.85rem; }
        .attendance-table thead th, .attendance-table tbody td { padding: 10px 8px; }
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
        <li><a href="dashboard.php" class="active"><i class="fas fa-home"></i> Dashboard</a></li>
        <li><a href="acc_mgt.php"><i class="fas fa-user-cog"></i> Account Management</a></li>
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
        <h2 class="main-title">Dashboard</h2>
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
    
    <!-- Welcome Message -->
    <div class="card-box mb-4" style="max-width:1160px;">

        <div class="section-title">
            <span class="welcome-text">Welcome, <?= htmlspecialchars($user_name) ?>!</span>
        </div>
        <p class="mb-0">Welcome to the CEC Faculty Attendance Management System Using RFID. Monitor and manage faculty attendance efficiently.</p>
    </div>

    <!-- Dashboard Stats -->
    <div class="row g-4 mb-4">
        <div class="col-md-4">
            <div class="stats-card text-center">
                <i class="fas fa-users stats-icon"></i>
                <div class="stats-number"><?= count($recent) ?></div>
                <div class="stats-label">Today's Check-ins</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stats-card text-center">
                <i class="fas fa-clock stats-icon"></i>
               <div class="stats-number"><?= date('h:i A') ?></div>

                <div class="stats-label">Current Time</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stats-card text-center">
                <i class="fas fa-calendar-day stats-icon"></i>
                <div class="stats-number"><?= date('d') ?></div>
                <div class="stats-label">Day of Month</div>
            </div>
        </div>
       
    </div>

    <!-- Recent Attendance Logs -->
    <div class="card-box">
        <div class="section-title">
            <i class="fas fa-clock"></i>
            Recent Attendance Logs Today
        </div>
        
        <div class="table-responsive">
            <table class="table attendance-table mb-0">
                <thead>
                    <tr>
                        <th>Faculty</th>
                        <th class="d-none d-sm-table-cell">Type</th>
                        <th class="d-none d-sm-table-cell">RFID Code</th>
                        <th>Time In</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($recent)): ?>
                        <?php foreach ($recent as $r): ?>
                            <tr>
                                <td>
                                    <?php if ($r['log_type'] === 'Manual'): ?>
                                        <i class="fas fa-keyboard me-2" style="color: var(--darker-gold);"></i>
                                    <?php else: ?>
                                        <i class="fas fa-user-check me-2" style="color: var(--darker-gold);"></i>
                                    <?php endif; ?>
                                    <?= htmlspecialchars($r['faculty_name'] ?? 'N/A') ?>
                                </td>
                                <td class="d-none d-sm-table-cell">
                                    <span class="badge <?= $r['log_type'] === 'Manual' ? 'text-bg-info' : 'text-bg-success' ?>">
                                        <?= htmlspecialchars($r['log_type'] ?? 'RFID') ?>
                                    </span>
                                </td>
                                <td class="d-none d-sm-table-cell">
                                    <?php if ($r['log_type'] === 'Manual'): ?>
                                        <span class="badge text-bg-secondary">Manual Entry</span>
                                    <?php else: ?>
                                        <span class="badge text-bg-warning">
                                            <?= htmlspecialchars($r['rfid_code'] ?? '--') ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <i class="fas fa-calendar-alt me-1"></i>
                                    <?= $r['log_timestamp'] ? date("h:i A", strtotime($r['log_timestamp'])) : '--' ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="3" class="text-center">
                                <div class="empty-log-message">
                                    <i class="fas fa-exclamation-circle me-1"></i> No attendance logs recorded yet today.
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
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
</script>
</body>
</html>