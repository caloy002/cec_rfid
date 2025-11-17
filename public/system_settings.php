<?php 
require_once __DIR__ . '/../includes/db.php';
session_start();

// 1. Session Check and User Data Fetch
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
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

// --- Placeholder for loading existing settings from DB ---
// In a real application, you would fetch global settings here.
$settings = [
    'system_name' => 'CEC Faculty AttendEase',
    'late_grace_period' => 10, // minutes
    'session_timeout' => 3600, // seconds
    'is_active' => true,
];

// Placeholder for handling POST request (saving changes)
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // In a real application, sanitize inputs and update the database
    // For demonstration, we just show a success message
    $message = '<div class="alert alert-success alert-dismissible fade show" role="alert">Settings updated successfully (Placeholder Action).
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>';
    
    // Example of setting update (mock)
    $settings['system_name'] = htmlspecialchars($_POST['system_name'] ?? $settings['system_name']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Settings</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">

    <style>
    @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap');

    :root {
        --gold-yellow: #FFC107;
        --deep-black: #212529;
        --light-bg: #f8f9fa;
        --card-bg-light: #fff;
        --secondary-color: #343a40;
    }

    body {
        font-family: "Poppins", sans-serif;
        background: var(--light-bg);
        color: var(--deep-black);
        transition: all 0.3s ease;
        min-height: 100vh;
        overflow-x: hidden;
    }

    header {
        background: #ffff;
        padding: 15px 40px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        height: 80px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        position: fixed;
        top: 0;
        width: 100%;
        z-index: 1030;
        border-bottom: 12px solid #FFC107;
        transition: all 0.3s ease;
    }

    header .user {
        color: var(--deep-black);
    }

    .main-content {
        padding: 110px 40px 60px;
        min-height: calc(100vh - 80px);
    }
    
    .page-title {
        font-size: 2.2rem;
        font-weight: 700;
        margin-bottom: 40px;
        color: var(--deep-black);
        border-bottom: 3px solid var(--gold-yellow);
        display: inline-block;
        padding-bottom: 5px;
    }

    .dashboard-card {
        border-radius: 15px;
        padding: 30px;
        background: var(--card-bg-light);
        box-shadow: 0 0 0 2px var(--gold-yellow), 0 5px 20px rgba(0, 0, 0, 0.1);
        border-left: 8px solid var(--gold-yellow);
        border-top: 2px solid var(--gold-yellow);
        border-right: 2px solid var(--gold-yellow);
        border-bottom: 2px solid var(--gold-yellow);
        transition: all 0.3s ease;
        margin-bottom: 30px;
    }
    
    .card-header-settings {
        font-weight: 600;
        font-size: 1.5rem;
        color: var(--deep-black);
        margin-bottom: 25px;
        padding-bottom: 10px;
        border-bottom: 1px solid rgba(0, 0, 0, 0.1);
        display: flex;
        align-items: center;
        gap: 15px;
    }

    /* Custom Form Control Styling */
    .form-control, .form-select {
        border-radius: 8px;
        border-color: #ced4da;
        padding: 10px 15px;
    }
    
    .form-label {
        font-weight: 500;
        margin-bottom: 5px;
    }

    /* Save Button Style */
    .btn-gold {
        background-color: var(--gold-yellow);
        color: var(--deep-black);
        font-weight: 600;
        border: none;
        padding: 10px 25px;
        border-radius: 8px;
        transition: background-color 0.2s, transform 0.2s, box-shadow 0.2s;
    }
    
    .btn-gold:hover {
        background-color: #ffd750; /* Slightly darker yellow */
        transform: translateY(-2px);
        box-shadow: 0 4px 8px rgba(255, 193, 7, 0.4);
        color: var(--deep-black);
    }
    
    /* Toggle switch aesthetic */
    .form-switch .form-check-input {
        background-color: #dee2e6;
        border: 1px solid #ced4da;
    }
    .form-switch .form-check-input:checked {
        background-color: var(--gold-yellow);
        border-color: #e3a900;
    }

    @media (max-width: 768px) {
        .main-content {
            padding: 100px 20px 40px;
        }
        .page-title {
            font-size: 1.8rem;
        }
    }
    </style>
</head>
<body>
<header>
    <div class="d-flex align-items-center gap-3">
        <img src="logo1.png" alt="Logo 1" style="height: 50px;">
        <img src="logo2.png" alt="Logo 2" style="height: 50px;">
        <div class="d-none d-sm-block fw-bold fs-5" style="color: var(--deep-black);">
            CEC AttendEase
        </div>
    </div>

    <div class="d-flex align-items-center gap-3">
        <div class="user">
            <i class="fas fa-user-circle fa-2x" style="color: var(--gold-yellow);"></i> Attendance Monitoree
        </div>
    </div>
</header>

<main class="main-content">
    <div class="container-fluid">
        <div class="page-title">
            <i class="fas fa-sliders-h me-3" style="color: var(--gold-yellow);"></i> System Settings
        </div>

        <?= $message ?>

        <form method="POST" action="system_settings.php">
            
            <div class="row">
                
                <!-- General Settings -->
                <div class="col-lg-6">
                    <div class="dashboard-card h-100">
                        <div class="card-header-settings">
                            <i class="fas fa-cog"></i> General Configuration
                        </div>
                        
                        <div class="mb-3">
                            <label for="system_name" class="form-label">System Name</label>
                            <input type="text" class="form-control" id="system_name" name="system_name" value="<?= htmlspecialchars($settings['system_name']) ?>" required>
                        </div>
                        
                        <div class="mb-3">
                            <label for="admin_email" class="form-label">Primary Admin Contact Email</label>
                            <input type="email" class="form-control" id="admin_email" name="admin_email" value="admin@cecease.edu" required>
                        </div>

                        <div class="mb-4">
                            <label for="timezone" class="form-label">Timezone</label>
                            <select class="form-select" id="timezone" name="timezone">
                                <option value="Asia/Manila" selected>(UTC+08:00) Asia/Manila</option>
                                <option value="UTC">UTC (Coordinated Universal Time)</option>
                            </select>
                        </div>

                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" role="switch" id="system_active" name="system_active" <?= $settings['is_active'] ? 'checked' : '' ?>>
                            <label class="form-check-label" for="system_active">System Status: Currently **Active**</label>
                            <small class="text-muted d-block">If unchecked, all attendance logging will be paused.</small>
                        </div>
                    </div>
                </div>

                <!-- Attendance Rules -->
                <div class="col-lg-6">
                    <div class="dashboard-card h-100">
                        <div class="card-header-settings">
                            <i class="fas fa-business-time"></i> Attendance Rules
                        </div>
                        
                        <div class="mb-3">
                            <label for="grace_period" class="form-label">Late Grace Period (Minutes)</label>
                            <div class="input-group">
                                <input type="number" class="form-control" id="grace_period" name="grace_period" value="<?= htmlspecialchars($settings['late_grace_period']) ?>" min="0" required>
                                <span class="input-group-text">minutes</span>
                            </div>
                            <small class="text-muted">Max time allowed after scheduled class start before a faculty is marked late.</small>
                        </div>

                        <div class="mb-3">
                            <label for="max_absences" class="form-label">Max Absences Before Flag</label>
                            <input type="number" class="form-control" id="max_absences" name="max_absences" value="5" min="1" required>
                            <small class="text-muted">Automatic alert flag is raised after this many unexcused absences.</small>
                        </div>

                        <div class="mb-4">
                            <label for="log_format" class="form-label">Default Log Format</label>
                            <select class="form-select" id="log_format" name="log_format">
                                <option value="IN-OUT">IN/OUT (2 Logs per day)</option>
                                <option value="IN-ONLY" selected>IN ONLY (1 Log per day)</option>
                            </select>
                            <small class="text-muted">Determines if faculty log time-in only, or both time-in and time-out.</small>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Save Button -->
            <div class="text-center mt-5">
                <button type="submit" class="btn btn-gold btn-lg">
                    <i class="fas fa-save me-2"></i> Save All Settings
                </button>
            </div>
            
        </form>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
