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

$user_name = $_SESSION['user_name'] ?? 'Secretary';
$user_role = $_SESSION['user_role'] ?? 'Course Secretary';



$success_message = '';
$error_message = '';

if (isset($_SESSION['message'])) {
    if ($_SESSION['message']['type'] === 'success') {
        $success_message = $_SESSION['message']['text'];
    } else {
        $error_message = $_SESSION['message']['text'];
    }
    unset($_SESSION['message']);
}

// Fetch the course for the logged-in Course Secretary (if any)
$course_secretary_course = null;
try {
    $stmtCourse = $pdo->prepare("SELECT course FROM users WHERE id = ? AND role = 'Course Secretary'");
    $stmtCourse->execute([$_SESSION['user_id']]);
    $course_secretary_course = $stmtCourse->fetchColumn() ?: null;
} catch (PDOException $e) {
    error_log('Failed to fetch course for Course Secretary: ' . $e->getMessage());
}

// Handle CSV upload (bulk schedule management)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_csv'])) {
    $errors = [];
    $created = 0;

    if (!isset($_FILES['classes_csv']) || $_FILES['classes_csv']['error'] !== UPLOAD_ERR_OK) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Please select a valid CSV file.'];
        header('Location: secretary_manage_sched.php');
        exit;
    }

    $tmpPath = $_FILES['classes_csv']['tmp_name'];
    if (($handle = fopen($tmpPath, 'r')) === false) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Failed to open uploaded file.'];
        header('Location: secretary_manage_sched.php');
        exit;
    }

    $header = fgetcsv($handle);
    if ($header === false) {
        fclose($handle);
        $_SESSION['message'] = ['type' => 'error', 'text' => 'The CSV file is empty.'];
        header('Location: secretary_manage_sched.php');
        exit;
    }

    $norm = function ($label) {
        if ($label === null) {
            return '';
        }
        $label = preg_replace("/^\xEF\xBB\xBF/", '', (string) $label);
        $label = strtolower(trim($label));
        $label = preg_replace('/[^a-z0-9]+/i', ' ', $label);
        $label = preg_replace('/\s+/', ' ', $label);
        return trim($label);
    };

    $normalized = [];
    foreach ($header as $idx => $col) {
        $normalized[$norm($col)] = $idx;
    }

    $aliases = [
        'faculty name'   => ['faculty name', 'faculty', 'instructor', 'teacher', 'professor', 'facultyname'],
        'course'         => ['course', 'course code', 'course_code', 'coursecode'],
        'subject code'   => ['subject code', 'sub code', 'sub-code', 'subcode', 'code'],
        'subject name'   => ['subject name', 'subject', 'subjecttitle', 'title'],
        'year section'   => ['year section', 'yr section', 'year and section', 'year & section', 'yr & section'],
        'assigned room'  => ['assigned room', 'room', 'classroom', 'room name'],
        'reader id'      => ['reader id', 'readerid', 'rfid reader', 'rfidreader'],
        'day of week'    => ['day of week', 'day', 'weekday'],
        'start time'     => ['start time', 'time start', 'start', 'starttime'],
        'end time'       => ['end time', 'time end', 'end', 'endtime'],
    ];

    $colIndex = [];
    $missing = [];
    foreach ($aliases as $key => $opts) {
        $found = null;
        foreach ($opts as $label) {
            $n = $norm($label);
            if (array_key_exists($n, $normalized)) {
                $found = $normalized[$n];
                break;
            }
        }
        if ($found === null) {
            $missing[] = $key;
        } else {
            $colIndex[$key] = $found;
        }
    }

    if (!empty($missing)) {
        fclose($handle);
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Missing required column(s) in CSV: ' . implode(', ', $missing)];
        header('Location: secretary_manage_sched.php');
        exit;
    }

    $validDays = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    while (($row = fgetcsv($handle)) !== false) {
        $isEmpty = true;
        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                $isEmpty = false;
                break;
            }
        }
        if ($isEmpty) {
            continue;
        }

        try {
            $facultyName = trim($row[$colIndex['faculty name']] ?? '');
            $courseCode  = trim($row[$colIndex['course']] ?? '');
            $subCode     = trim($row[$colIndex['subject code']] ?? '');
            $subName     = trim($row[$colIndex['subject name']] ?? '');
            $yrSection   = trim($row[$colIndex['year section']] ?? '');
            $room        = trim($row[$colIndex['assigned room']] ?? '');
            $readerId    = trim($row[$colIndex['reader id']] ?? '');
            $day         = trim($row[$colIndex['day of week']] ?? '');
            $startTime   = trim($row[$colIndex['start time']] ?? '');
            $endTime     = trim($row[$colIndex['end time']] ?? '');

            if ($facultyName === '' || $courseCode === '' || $subCode === '' || $subName === '' || $yrSection === '' || $room === '' || $readerId === '' || $day === '' || $startTime === '' || $endTime === '') {
                $errors[] = "Incomplete data for subject $subCode ($facultyName)";
                continue;
            }

            if ($course_secretary_course && strcasecmp($courseCode, $course_secretary_course) !== 0) {
                $errors[] = "Course mismatch for row with subject $subCode: expected {$course_secretary_course}";
                continue;
            }

            $dayLower = strtolower($day);
            if (!in_array($dayLower, $validDays, true)) {
                $errors[] = "Invalid day of week: $day for subject $subCode";
                continue;
            }
            $dayNormalized = ucfirst($dayLower);

            $startTs = strtotime($startTime);
            $endTs   = strtotime($endTime);
            if ($startTs === false || $endTs === false) {
                $errors[] = "Invalid time format for subject $subCode";
                continue;
            }
            $startFormatted = date('H:i:s', $startTs);
            $endFormatted   = date('H:i:s', $endTs);

            $nameParts = preg_split('/\s+/', $facultyName);
            $firstName = $nameParts[0] ?? '';
            $lastName  = count($nameParts) > 1 ? $nameParts[count($nameParts) - 1] : '';
            if ($firstName === '' || $lastName === '') {
                $errors[] = "Unable to parse faculty name: $facultyName";
                continue;
            }
            $stmtFac = $pdo->prepare("SELECT id FROM faculties WHERE LOWER(first_name)=LOWER(?) AND LOWER(last_name)=LOWER(?) LIMIT 1");
            $stmtFac->execute([$firstName, $lastName]);
            $facultyId = $stmtFac->fetchColumn();
            if (!$facultyId) {
                $errors[] = "Faculty not found: $facultyName";
                continue;
            }

            $stmtReader = $pdo->prepare("SELECT COUNT(*) FROM rfid_readers WHERE reader_id = ? AND assigned_room = ?");
            $stmtReader->execute([$readerId, $room]);
            if ((int) $stmtReader->fetchColumn() === 0) {
                $stmtInsertReader = $pdo->prepare("INSERT INTO rfid_readers (reader_id, assigned_room) VALUES (?, ?)");
                try {
                    $stmtInsertReader->execute([$readerId, $room]);
                } catch (PDOException $e) {
                    // ignore duplicates
                }
            }

            $stmtExisting = $pdo->prepare("SELECT id FROM class_schedules WHERE faculty_id = ? AND subject_code = ? AND day_of_week = ? AND start_time = ? AND end_time = ? LIMIT 1");
            $stmtExisting->execute([$facultyId, $subCode, $dayNormalized, $startFormatted, $endFormatted]);

            if ($existingId = $stmtExisting->fetchColumn()) {
                $stmtUpdate = $pdo->prepare("UPDATE class_schedules SET sub_code = ?, subject_name = ?, course_code = ?, year_section = ?, assigned_room = ?, reader_id = ? WHERE id = ?");
                $stmtUpdate->execute([$subCode, $subName, $courseCode, $yrSection, $room, $readerId, $existingId]);
            } else {
                $stmtClass = $pdo->prepare("INSERT INTO class_schedules (sub_code, faculty_id, year_section, assigned_room, day_of_week, start_time, end_time, reader_id, subject_code, subject_name, course_code) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmtClass->execute([$subCode, $facultyId, $yrSection, $room, $dayNormalized, $startFormatted, $endFormatted, $readerId, $subCode, $subName, $courseCode]);
            }
            $created++;
        } catch (PDOException $e) {
            $errors[] = 'DB error on row import: ' . $e->getMessage();
        }
    }

    fclose($handle);

    if ($created > 0 && empty($errors)) {
        $_SESSION['message'] = ['type' => 'success', 'text' => "Imported $created classes successfully."];
    } elseif ($created > 0) {
        $firstErr = implode('; ', array_slice($errors, 0, 5));
        $_SESSION['message'] = ['type' => 'success', 'text' => "Imported $created classes with warnings: $firstErr"];
    } else {
        $firstErr = implode('; ', array_slice($errors, 0, 5));
        $_SESSION['message'] = ['type' => 'error', 'text' => ($firstErr === '' ? 'No rows imported.' : $firstErr)];
    }

    header('Location: secretary_manage_sched.php');
    exit;
}

// Fetch dropdown data
try {
    $faculties = $pdo->query("SELECT id, first_name, last_name, middle_name FROM faculties ORDER BY last_name")->fetchAll(PDO::FETCH_ASSOC);
    $subject_templates = $pdo->query("SELECT DISTINCT subject_code, subject_name, course_code FROM class_schedules WHERE subject_code IS NOT NULL AND subject_code != '' ORDER BY course_code, subject_code")->fetchAll(PDO::FETCH_ASSOC);
    $courses = $pdo->query("SELECT DISTINCT course_code FROM class_schedules WHERE course_code IS NOT NULL AND course_code != '' ORDER BY course_code")->fetchAll(PDO::FETCH_ASSOC);
    $readers = $pdo->query("SELECT reader_id, assigned_room FROM rfid_readers WHERE assigned_room IS NOT NULL AND assigned_room != '' ORDER BY assigned_room")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $faculties = $subject_templates = $courses = $readers = [];
    $error_message = 'Failed to load data: ' . $e->getMessage();
}

$years = range(1, 4);
$sections = ['A', 'B', 'C', 'D'];

// Fetch class schedules based on the Course Secretary's assigned course
$course_secretary_course = $course_secretary_course ?? ($_SESSION['course'] ?? null);

try {
    $sql = "
        SELECT cs.id, cs.sub_code, cs.subject_code, cs.subject_name, cs.course_code,
               f.first_name, f.middle_name, f.last_name,
               cs.year_section, cs.assigned_room, cs.day_of_week,
               cs.start_time, cs.end_time, cs.reader_id, cs.faculty_id
        FROM class_schedules cs
        JOIN faculties f ON cs.faculty_id = f.id
        JOIN users u ON u.course = cs.course_code
        WHERE u.role = 'Course Secretary' AND u.id = ?
        ORDER BY FIELD(cs.day_of_week, 'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'), cs.start_time
    ";
    $classes = $pdo->prepare($sql);
    $classes->execute([$_SESSION['user_id']]);
    $classes = $classes->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $classes = [];
    $error_message = "Failed to load class schedules: " . $e->getMessage();
    error_log('Database error: ' . $e->getMessage());
}

// $course_secretary_course already determined above
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Manage Schedules | CEC AttendEase</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<style>
@import url('https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap');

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
}

.page-loader {
    position: fixed;
    top: 0;
    left: 0;
    width: 100vw;
    height: 100vh;
    background: rgba(255, 255, 255, 0.9);
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    z-index: 2000;
    transition: opacity 0.3s ease;
}

.page-loader.hide {
    opacity: 0;
    pointer-events: none;
}

.page-loader .spinner-border {
    width: 3rem;
    height: 3rem;
    color: var(--gold-yellow);
}

.page-loader p {
    margin-top: 15px;
    font-weight: 600;
    color: var(--deep-black);
}

/* HEADER (exactly same as other pages) */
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
    text-shadow: 1px 1px 2px rgba(255,255,255,0.7);
}

/* NAVIGATION */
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

/* USER DROPDOWN */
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
main {
    padding-top: 120px;
    min-height: calc(100vh - 120px);
    display: flex;
    flex-direction: column;
    padding-left: 7%;
    padding-right: 6%;
}


/* CONTAINER STYLING */
.container-wrapper {
    background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
    border-radius: 20px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
    margin: 20px auto;
    max-width: 1400px;
    overflow: hidden;
}

.container-header {
    background: linear-gradient(90deg, #FFC107 0%, #FFD966 100%);
    padding: 25px 30px;
    border-bottom: 3px solid #E6B800;
}

.container-title {
    font-size: 1.8rem;
    font-weight: 700;
    color: var(--deep-black);
    margin: 0;
    display: flex;
    align-items: center;
}

.container-title i {
    margin-right: 12px;
    font-size: 1.5rem;
}

.content-section {
    background: white;
    padding: 30px;
}

/* BUTTON STYLING */
.btn-add-class {
    background: linear-gradient(135deg, #FFC107 0%, #FFD966 100%);
    border: none;
    border-radius: 12px;
    padding: 12px 25px;
    font-weight: 700;
    color: var(--deep-black);
    transition: all 0.3s ease;
    box-shadow: 0 4px 15px rgba(255, 193, 7, 0.3);
}

.btn-add-class:hover {
    background: linear-gradient(135deg, #E6B800 0%, #FFC107 100%);
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(255, 193, 7, 0.4);
    color: var(--deep-black);
}

/* TABLE STYLING */
.table-container {
    background: white;
    border-radius: 15px;
    overflow: hidden;
    box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
    margin-top: 20px;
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

/* ACTION BUTTONS */
.btn-action {
    padding: 6px 12px;
    border-radius: 8px;
    font-weight: 600;
    font-size: 0.85rem;
    transition: all 0.3s ease;
    margin: 2px;
}

.btn-edit {
    background: linear-gradient(135deg, #007bff 0%, #0056b3 100%);
    color: white;
    border: none;
}

.btn-edit:hover {
    background: linear-gradient(135deg, #0056b3 0%, #004085 100%);
    transform: translateY(-1px);
    box-shadow: 0 4px 10px rgba(0, 123, 255, 0.3);
    color: white;
}

.btn-delete {
    background: linear-gradient(135deg, #dc3545 0%, #c82333 100%);
    color: white;
    border: none;
}

.btn-delete:hover {
    background: linear-gradient(135deg, #c82333 0%, #bd2130 100%);
    transform: translateY(-1px);
    box-shadow: 0 4px 10px rgba(220, 53, 69, 0.3);
    color: white;
}

/* MODAL STYLING */
.modal-content {
    border-radius: 20px;
    border: 3px solid var(--darker-gold);
    box-shadow: 0 10px 30px rgba(0,0,0,0.2);
}

.modal-header {
    background: linear-gradient(90deg, #FFC107 0%, #FFD966 100%);
    border-bottom: 3px solid #E6B800;
    border-radius: 17px 17px 0 0;
}

.modal-title {
    font-weight: 700;
    color: var(--deep-black);
    font-size: 1.3rem;
}

.modal-body {
    padding: 30px;
}

.form-label {
    font-weight: 600;
    color: var(--deep-black);
    margin-bottom: 8px;
}

.form-select, .form-control {
    border: 2px solid #e9ecef;
    border-radius: 10px;
    padding: 12px 15px;
    transition: all 0.3s ease;
    background: #f8f9fa;
}

.form-select:focus, .form-control:focus {
    border-color: #FFC107;
    background: white;
    box-shadow: 0 0 0 3px rgba(255, 193, 7, 0.1);
}

.modal-footer {
    background: #f8f9fa;
    border-top: 1px solid #e9ecef;
    padding: 20px 30px;
    border-radius: 0 0 17px 17px;
}

.btn-add {
    background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
    border: none;
    border-radius: 10px;
    padding: 12px 25px;
    font-weight: 600;
    color: white;
    transition: all 0.3s ease;
}

.btn-add:hover {
    background: linear-gradient(135deg, #218838 0%, #1ea085 100%);
    transform: translateY(-2px);
    box-shadow: 0 4px 15px rgba(40, 167, 69, 0.3);
    color: white;
}

.btn-back {
    background: linear-gradient(135deg, #6c757d 0%, #495057 100%);
    border: none;
    border-radius: 10px;
    padding: 12px 25px;
    font-weight: 600;
    color: white;
    transition: all 0.3s ease;
}

.btn-back:hover {
    background: linear-gradient(135deg, #5a6268 0%, #343a40 100%);
    transform: translateY(-2px);
    box-shadow: 0 4px 15px rgba(108, 117, 125, 0.3);
    color: white;
}

/* EMPTY STATE */
.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #6c757d;
}

.empty-state i {
    font-size: 4rem;
    margin-bottom: 20px;
    color: #dee2e6;
}

.empty-state h5 {
    font-size: 1.5rem;
    margin-bottom: 10px;
    color: #495057;
}

.empty-state p {
    font-size: 1rem;
    margin-bottom: 0;
}

/* RESPONSIVE */
@media (max-width: 768px) {
    main {
        padding: 20px;
    }
    .container-wrapper {
        margin: 10px;
    }
    .container-header, .content-section {
        padding: 20px 15px;
    }
}
</style>
</head>
<body>

<div id="pageLoader" class="page-loader">
    <div class="spinner-border" role="status" aria-hidden="true"></div>
    <p>Loading, please wait...</p>
</div>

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
            <li><a class="dropdown-item" href="settings.php">Settings / Profile</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item text-danger" href="login.php">Logout</a></li>
        </ul>
    </div>
</header>

<main>
    <?php if ($success_message): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle me-2"></i>
            <?= htmlspecialchars($success_message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if ($error_message): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-circle me-2"></i>
            <?= htmlspecialchars($error_message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="container-wrapper">
        <div class="container-header">
            <h2 class="container-title">
                <i class="fas fa-calendar-alt"></i>
                Class Schedules Management
            </h2>
        </div>
        
        <div class="content-section">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h5 class="mb-0">Current Schedules</h5>
                <button class="btn btn-add-class" data-bs-toggle="modal" data-bs-target="#csvImportModal">
                    <i class="fas fa-file-csv me-2"></i> Import CSV
                </button>
            </div>

            <div class="table-container">
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Sub-Code</th>
                                <th>Subject</th>
                                <th>Faculty</th>
                                <th>Yr/Sect</th>
                                <th>Room</th>
                                <th>Day</th>
                                <th>Time</th>
                                <th>Reader ID</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($classes)): ?>
                                <?php foreach ($classes as $class): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($class['subject_code'] ?: ($class['sub_code'] ?: 'N/A')) ?></strong></td>
                                        <td><?= htmlspecialchars($class['subject_name'] ?: 'N/A') ?></td>
                                        <td><?= htmlspecialchars($class['first_name'].' '.substr($class['middle_name'],0,1).'. '.$class['last_name']) ?></td>
                                        <td><span class="badge bg-primary"><?= htmlspecialchars($class['year_section']) ?></span></td>
                                        <td><?= htmlspecialchars($class['assigned_room']) ?></td>
                                        <td><span class="badge bg-info"><?= htmlspecialchars($class['day_of_week']) ?></span></td>
                                        <td><small><?= date('h:i A', strtotime($class['start_time'])).' - '.date('h:i A', strtotime($class['end_time'])) ?></small></td>
                                        <td><code><?= htmlspecialchars($class['reader_id']) ?></code></td>
                                        <td>
                                            <button class="btn btn-action btn-edit" data-bs-toggle="modal" data-bs-target="#editClassModal"
                                                data-id="<?= $class['id'] ?>"
                                                data-course-code="<?= htmlspecialchars($class['course_code']) ?>"
                                                data-subject-code="<?= htmlspecialchars($class['subject_code'] ?: ($class['sub_code'] ?: '')) ?>"
                                                data-subject-name="<?= htmlspecialchars($class['subject_name'] ?: '') ?>"
                                                data-faculty-id="<?= $class['faculty_id'] ?>"
                                                data-year-section="<?= $class['year_section'] ?>"
                                                data-room="<?= $class['assigned_room'] ?>"
                                                data-day="<?= $class['day_of_week'] ?>"
                                                data-start-time="<?= $class['start_time'] ?>"
                                                data-end-time="<?= $class['end_time'] ?>"
                                                data-reader-id="<?= $class['reader_id'] ?>">
                                                <i class="fas fa-edit me-1"></i> Edit
                                            </button>
                                            <a href="delete_class.php?id=<?= urlencode($class['id']) ?>" class="btn btn-action btn-delete"
                                               onclick="return confirm('Are you sure you want to delete this class schedule?')">
                                                <i class="fas fa-trash me-1"></i> Delete
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="9" class="empty-state">
                                        <i class="fas fa-calendar-times"></i>
                                        <h5>No class schedules found</h5>
                                        <p>Use the "Import CSV" button to upload class schedules in bulk.</p>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</main>

<!-- Import CSV Modal -->
<div class="modal fade" id="csvImportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" enctype="multipart/form-data">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-file-csv me-2"></i> Import Schedules from CSV</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Upload CSV <span class="text-danger">*</span></label>
                        <input type="file" name="classes_csv" class="form-control" accept=".csv,text/csv" required>
                        <div class="form-text mt-2">
                            Expected columns:<br>
                            <code>Faculty Name, Course, Subject Code, Subject Name, Year &amp; Section, Assigned Room, Reader ID, Day of Week, Start Time, End Time</code><br>
                            <?= $course_secretary_course ? 'Rows must belong to course <strong>' . htmlspecialchars($course_secretary_course) . '</strong>.' : '' ?>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-back" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="upload_csv" class="btn btn-add">Import</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit Class Modal (same as your working one) -->
<div class="modal fade" id="editClassModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="post" action="update_class.php">
                <div class="modal-header">
                    <h5 class="modal-title">Edit Class Schedule</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id" id="edit-class-id">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label>Course Code</label>
                            <input type="text" id="edit-course-code" name="course_code" class="form-control" list="course_options" required>
                        </div>
                        <div class="col-md-6">
                            <label>Subject Code</label>
                            <input type="text" id="edit-subject-code" name="sub_code" class="form-control" list="subject_code_options" required>
                        </div>
                        <div class="col-md-12">
                            <label>Subject Name</label>
                            <input type="text" id="edit-subject-name" name="subject_name" class="form-control" list="subject_name_options" required>
                        </div>
                        <div class="col-md-6">
                            <label>Faculty</label>
                            <select id="edit-faculty-id" name="faculty_id" class="form-select">
                                <?php foreach($faculties as $f){ echo "<option value='{$f['id']}'>{$f['first_name']} {$f['last_name']}</option>"; } ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label>Yr & Section</label>
                            <select id="edit-year-section" name="year_section" class="form-select">
                                <?php foreach($years as $year){foreach($sections as $sec){echo "<option>$year-$sec</option>";}} ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label>Room</label>
                            <select id="edit-room-reader-select" class="form-select">
                                <?php foreach($readers as $reader){ echo "<option value='{$reader['assigned_room']}' data-reader-id='{$reader['reader_id']}'>{$reader['assigned_room']} (Reader: {$reader['reader_id']})</option>"; } ?>
                            </select>
                        </div>
                        <div class="col-md-6"><label>Day</label><select id="edit-day-of-week" name="day_of_week" class="form-select"><option>Monday</option><option>Tuesday</option><option>Wednesday</option><option>Thursday</option><option>Friday</option><option>Saturday</option></select></div>
                        <div class="col-md-6"><label>Start Time</label><input type="time" id="edit-start-time" name="start_time" class="form-control"></div>
                        <div class="col-md-6"><label>End Time</label><input type="time" id="edit-end-time" name="end_time" class="form-control"></div>
                        <input type="hidden" name="assigned_room" id="edit-assigned-room-hidden">
                        <input type="hidden" name="reader_id" id="edit-reader-id-hidden">
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-back" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-add" type="submit" name="update_class">Update</button>
                </div>
            </form>
        </div>
    </div>
</div>

<datalist id="course_options">
    <?php foreach ($courses as $course): ?>
        <option value="<?= htmlspecialchars($course['course_code']) ?>"></option>
    <?php endforeach; ?>
</datalist>

<datalist id="subject_code_options">
    <?php foreach ($subject_templates as $tmpl): ?>
        <?php if (!empty($tmpl['subject_code'])): ?>
            <option value="<?= htmlspecialchars($tmpl['subject_code']) ?>"></option>
        <?php endif; ?>
    <?php endforeach; ?>
</datalist>

<datalist id="subject_name_options">
    <?php foreach ($subject_templates as $tmpl): ?>
        <?php if (!empty($tmpl['subject_name'])): ?>
            <option value="<?= htmlspecialchars($tmpl['subject_name']) ?>"></option>
        <?php endif; ?>
    <?php endforeach; ?>
</datalist>

<!-- JS -->
<script>
document.addEventListener('DOMContentLoaded', () => {
    const loader = document.getElementById('pageLoader');
    window.addEventListener('load', () => {
        if (loader) {
            loader.classList.add('hide');
            setTimeout(() => loader.remove(), 300);
        }
    });

    const subjectTemplates = <?php echo json_encode($subject_templates); ?>;

    const editModal = document.getElementById('editClassModal');
    const editCourseInput = document.getElementById('edit-course-code');
    const editSubjectCodeInput = document.getElementById('edit-subject-code');
    const editSubjectNameInput = document.getElementById('edit-subject-name');
    const editRoomSelect = document.getElementById('edit-room-reader-select');
    const editAssignedRoomHidden = document.getElementById('edit-assigned-room-hidden');
    const editReaderHidden = document.getElementById('edit-reader-id-hidden');

    const applyTemplateToEdit = (codeValue, override = false) => {
        if (!codeValue) {
            return;
        }
        const match = subjectTemplates.find(t => t.subject_code === codeValue);
        if (match) {
            if (editSubjectNameInput && (override || !editSubjectNameInput.value)) {
                editSubjectNameInput.value = match.subject_name || '';
            }
            if (editCourseInput && (override || !editCourseInput.value)) {
                editCourseInput.value = match.course_code || '';
            }
        }
    };

    if (editSubjectCodeInput) {
        ['change', 'blur'].forEach(evt => {
            editSubjectCodeInput.addEventListener(evt, () => applyTemplateToEdit(editSubjectCodeInput.value));
        });
    }

    if (editSubjectNameInput) {
        ['change', 'blur'].forEach(evt => {
            editSubjectNameInput.addEventListener(evt, () => {
                const match = subjectTemplates.find(t => (t.subject_name || '').toLowerCase() === editSubjectNameInput.value.toLowerCase());
                if (match) {
                    if (editSubjectCodeInput && !editSubjectCodeInput.value) {
                        editSubjectCodeInput.value = match.subject_code || '';
                    }
                    if (editCourseInput && !editCourseInput.value) {
                        editCourseInput.value = match.course_code || '';
                    }
                }
            });
        });
    }

    const syncEditRoomFields = () => {
        if (!editRoomSelect) {
            return;
        }
        const option = editRoomSelect.options[editRoomSelect.selectedIndex];
        if (!option) {
            return;
        }
        if (editAssignedRoomHidden) {
            editAssignedRoomHidden.value = option.value || '';
        }
        if (editReaderHidden) {
            editReaderHidden.value = option.dataset.readerId || '';
        }
    };

    if (editRoomSelect) {
        editRoomSelect.addEventListener('change', syncEditRoomFields);
    }

    if (editModal) {
        editModal.addEventListener('show.bs.modal', event => {
            const button = event.relatedTarget;
            if (!button) {
                return;
            }

            document.getElementById('edit-class-id').value = button.dataset.id || '';
            editCourseInput.value = button.dataset.courseCode || '';
            editSubjectCodeInput.value = button.dataset.subjectCode || '';
            editSubjectNameInput.value = button.dataset.subjectName || '';
            document.getElementById('edit-faculty-id').value = button.dataset.facultyId || '';
            document.getElementById('edit-year-section').value = button.dataset.yearSection || '';
            document.getElementById('edit-day-of-week').value = button.dataset.day || '';
            document.getElementById('edit-start-time').value = button.dataset.startTime || '';
            document.getElementById('edit-end-time').value = button.dataset.endTime || '';

            if (editRoomSelect) {
                const room = button.dataset.room || '';
                editRoomSelect.value = room;
                if (editRoomSelect.value !== room) {
                    const tempOption = new Option(room || 'Select Room', room, true, true);
                    editRoomSelect.add(tempOption);
                }
            }

            if (editAssignedRoomHidden) {
                editAssignedRoomHidden.value = button.dataset.room || '';
            }
            if (editReaderHidden) {
                editReaderHidden.value = button.dataset.readerId || '';
            }

            applyTemplateToEdit(editSubjectCodeInput.value, true);
            syncEditRoomFields();
        });
    }
});
</script>

</body>
</html>
