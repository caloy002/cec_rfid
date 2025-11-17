<?php
require_once __DIR__ . '/../includes/db.php';
session_start();

// Set Philippines timezone
date_default_timezone_set('Asia/Manila');

// Placeholder for message display (success or error)
$message = '';
// In a real application, you would handle form submission here
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Basic validation and handling (Replace with actual database logic)
    if (!empty($_POST['employee_id']) && !empty($_POST['rfid_code'])) {
        $message = '<div class="alert alert-success alert-dismissible fade show" role="alert">
            Attendance successfully submitted for Employee ID: ' . htmlspecialchars($_POST['employee_id']) . ' (Placeholder Action).
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>';
    } else {
        $message = '<div class="alert alert-danger alert-dismissible fade show" role="alert">
            Submission failed. Employee ID and RFID code are required.
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manual Attendance</title>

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
        border-bottom: 12px solid var(--gold-yellow);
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

    /* Dashboard Card Styling - Used for the form container */
    .dashboard-card {
        border-radius: 15px;
        padding: 30px;
        background: var(--card-bg-light);
        box-shadow: 0 0 0 2px var(--gold-yellow), 0 5px 20px rgba(0, 0, 0, 0.1);
        border-left: 2px solid var(--gold-yellow);
        border-top: 2px solid var(--gold-yellow);
        border-right: 2px solid var(--gold-yellow);
        border-bottom: 2px solid var(--gold-yellow);
        transition: all 0.3s ease;
        margin-bottom: 30px;
        max-width: 800px; /* Limit width for form readability */
        margin: 0 auto; /* Center the card */
    }
    
    /* Custom Form Control Styling */
    .form-control, .form-select {
        border-radius: 8px;
        border-color: #ced4da;
        padding: 10px 15px;
        transition: border-color 0.2s, box-shadow 0.2s;
    }

    .form-control:focus, .form-select:focus {
        border-color: #ffd54f;
        box-shadow: 0 0 0 0.25rem rgba(255, 193, 7, 0.25);
    }
    
    .form-label {
        font-weight: 500;
        margin-bottom: 5px;
        color: var(--secondary-color);
    }

    /* Submit Button Style */
    .btn-gold {
        background-color: var(--gold-yellow);
        color: var(--deep-black);
        font-weight: 600;
        border: none;
        padding: 12px 30px;
        border-radius: 8px;
        transition: background-color 0.2s, transform 0.2s, box-shadow 0.2s;
        box-shadow: 0 3px 6px rgba(0, 0, 0, 0.1);
    }
    
    .btn-gold:hover {
        background-color: #ffd750;
        transform: translateY(-2px);
        box-shadow: 0 6px 12px rgba(255, 193, 7, 0.3);
        color: var(--deep-black);
    }

    @media (max-width: 768px) {
        .main-content {
            padding: 100px 20px 40px;
        }
        .page-title {
            font-size: 1.8rem;
        }
        header {
            padding: 10px 20px;
        }
        .dashboard-card {
            padding: 20px;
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
            <i class="fas fa-user-circle fa-2x" style="color: var(--gold-yellow);"></i> Faculty 
        </div>
    </div>
</header>

<main class="main-content">
    <div class="container-fluid">
        <div class="page-title text-center">
            <i class="fas fa-keyboard me-3" style="color: var(--gold-yellow);"></i> Manual Attendance 
        </div>

        <?= $message ?>

        <div class="dashboard-card">
            <h3 class="fw-bold mb-4 text-center" style="color: var(--secondary-color);">Faculty Time-in Entry</h3>
            
            <form action="manual_attendance.php" method="post" enctype="multipart/form-data">
                
                <!-- Faculty Names & ID -->
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label for="first_name" class="form-label">First Name:</label>
                        <input type="text" id="first_name" name="first_name" class="form-control" required>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label for="middle_name" class="form-label">Middle Name:</label>
                        <input type="text" id="middle_name" name="middle_name" class="form-control">
                    </div>
                    <div class="col-md-4 mb-3">
                        <label for="last_name" class="form-label">Last Name:</label>
                        <input type="text" id="last_name" name="last_name" class="form-control" required>
                    </div>
                </div>

                <div class="mb-4">
                    <label for="employee_id" class="form-label">Employee ID:</label>
                    <input type="text" id="employee_id" name="employee_id" class="form-control" required>
                </div>
                
                <hr class="mb-4">

                <!-- Class Details -->
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="course" class="form-label">Course:</label>
                        <select id="course" name="course" class="form-select" required>
                            <option value="">Select a Course</option>
                            <option value="BSCE">BSCE</option>
                            <option value="BSSE">BSSE</option>
                            <option value="BET-MET-AUTO">BET-MET-AUTO</option>
                            <option value="BEET-EET">BEET-EET</option>
                            <option value="BET-MET-RAC">BET-MET-RAC</option>
                            <option value="BSCS">BSCS</option>
                            <option value="BSIT">BSIT</option>
                            <option value="BSMATH">BSMATH</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="sub_code" class="form-label">Sub-Code:</label>
                        <input type="text" id="sub_code" name="sub_code" class="form-control" required>
                    </div>
                </div>

                <div class="mb-4">
                    <label for="yr_section" class="form-label">Yr & Section:</label>
                    <select id="yr_section" name="yr_section" class="form-select" required>
                        <option value="">Select Year & Section</option>
                        <?php
                        $years = range(1, 4);
                        $sections = ['A', 'B', 'C', 'D'];
                        foreach ($years as $year) {
                            foreach ($sections as $section) {
                                $value = $year . '-' . $section;
                                echo "<option value=\"$value\">$value</option>";
                            }
                        }
                        ?>
                    </select>
                </div>

                <!-- Room and Time -->
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="assigned_room" class="form-label">Assigned Room:</label>
                        <input type="text" id="assigned_room" name="assigned_room" class="form-control" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label for="current_room" class="form-label">Current Room:</label>
                        <input type="text" id="current_room" name="current_room" class="form-control" required>
                    </div>
                </div>

                <div class="row mb-4">
                    <div class="col-md-4 mb-3">
                        <label for="day_of_week" class="form-label">Day:</label>
                        <select id="day_of_week" name="day_of_week" class="form-select" required>
                            <option value="">Select Day</option>
                            <option>Monday</option>
                            <option>Tuesday</option>
                            <option>Wednesday</option>
                            <option>Thursday</option>
                            <option>Friday</option>
                            <option>Saturday</option>
                        </select>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label for="start_time" class="form-label">Start Time:</label>
                        <input type="time" id="start_time" name="start_time" class="form-control" required>
                    </div>
                    <div class="col-md-4 mb-3">
                        <label for="end_time" class="form-label">End Time:</label>
                        <input type="time" id="end_time" name="end_time" class="form-control" required>
                    </div>
                </div>
                
                <hr class="mb-4">

                <!-- Authentication -->
                <div class="mb-3">
                    <label for="rfid_code" class="form-label">RFID Code (For Authentication):</label>
                    <input type="text" id="rfid_code" name="rfid_code" class="form-control" required>
                    <small class="text-muted">Enter the faculty's registered RFID tag code.</small>
                </div>

                <div class="mb-5">
                    <label for="selfie" class="form-label">Selfie/Photo Proof (Required):</label>
                    <input type="file" id="selfie" name="selfie" class="form-control" 
                           accept="image/*" capture="user" required>
                    <small class="text-muted">Upload a photo for verification. Accepts JPG, JPEG, and PNG.</small>
                </div>

                <div class="d-grid gap-2">
                    <button type="submit" class="btn btn-gold btn-lg">
                        <i class="fas fa-check-circle me-2"></i> Submit Manual Attendance
                    </button>
                </div>
            </form>
        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
