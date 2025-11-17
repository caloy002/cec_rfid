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

// Initialize message variables
$success_message = '';
$error_message = '';

// Check for success or error messages from redirection
if (isset($_SESSION['message'])) {
    if ($_SESSION['message']['type'] === 'success') {
        $success_message = $_SESSION['message']['text'];
    } else {
        $error_message = $_SESSION['message']['text'];
    }
    unset($_SESSION['message']); // Clear the message after displaying it
}

// Handle Add Room
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_room'])) {
    $assigned_room = trim($_POST['assigned_room_name'] ?? '');
    $reader_id = trim($_POST['reader_id'] ?? '');

    if (empty($assigned_room) || empty($reader_id)) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Room name and Reader ID are required.'];
        header('Location: class_sched.php');
        exit;
    }

    try {
        // Prevent duplicate reader_id or assigned_room
        $stmt_check = $pdo->prepare("SELECT COUNT(*) FROM rfid_readers WHERE reader_id = ? OR assigned_room = ?");
        $stmt_check->execute([$reader_id, $assigned_room]);
        $exists = (int)$stmt_check->fetchColumn() > 0;
        if ($exists) {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'Reader ID or Room already exists.'];
            header('Location: class_sched.php');
            exit;
        }

        $stmt_insert = $pdo->prepare("INSERT INTO rfid_readers (reader_id, assigned_room) VALUES (?, ?)");
        $stmt_insert->execute([$reader_id, $assigned_room]);

        $_SESSION['message'] = ['type' => 'success', 'text' => 'Room added successfully.'];
    } catch (PDOException $e) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Failed to add room: ' . $e->getMessage()];
    }

    header('Location: class_sched.php');
    exit;
}

// Handle CSV Upload for bulk class creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_csv'])) {
    $errors = [];
    $created = 0;

    if (!isset($_FILES['classes_csv']) || $_FILES['classes_csv']['error'] !== UPLOAD_ERR_OK) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Please select a valid CSV file.'];
        header('Location: class_sched.php');
        exit;
    }

    $tmpPath = $_FILES['classes_csv']['tmp_name'];
    if (($handle = fopen($tmpPath, 'r')) === false) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Failed to open uploaded file.'];
        header('Location: class_sched.php');
        exit;
    }

    // Read header
    $header = fgetcsv($handle);
    if ($header === false) {
        fclose($handle);
        $_SESSION['message'] = ['type' => 'error', 'text' => 'The CSV file is empty.'];
        header('Location: class_sched.php');
        exit;
    }

    // Helper to normalize header labels (remove BOM, lowercase, replace non-alnum with single space)
    $norm = function($label) {
        if ($label === null) return '';
        // Strip UTF-8 BOM if present
        $label = preg_replace("/^\xEF\xBB\xBF/", '', (string)$label);
        $label = strtolower(trim($label));
        $label = preg_replace('/[^a-z0-9]+/i', ' ', $label); // replace non-alnum with space
        $label = preg_replace('/\s+/', ' ', $label); // collapse spaces
        return trim($label);
    };

    // Build map: normalized header => index
    $normalized = [];
    foreach ($header as $idx => $col) {
        $normalized[$norm($col)] = $idx;
    }

    // Define required columns with aliases (all normalized)
    $aliases = [
        'faculty name'   => ['faculty name','faculty','instructor','teacher','professor','facultyname'],
        'course'         => ['course','course code','course_code','coursecode'],
        'subject code'   => ['subject code','sub code','sub-code','subcode','code'],
        'subject name'   => ['subject name','subject','subjecttitle','title'],
        'year section'   => ['year section','yr section','year and section','year & section','yr & section'],
        'assigned room'  => ['assigned room','room','classroom','room name'],
        'reader id'      => ['reader id','readerid','rfid reader','rfidreader'],
        'day of week'    => ['day of week','day','weekday'],
        'start time'     => ['start time','time start','start','starttime'],
        'end time'       => ['end time','time end','end','endtime'],
    ];

    // Resolve actual column indexes using aliases
    $colIndex = [];
    $missing = [];
    foreach ($aliases as $key => $opts) {
        $found = null;
        foreach ($opts as $label) {
            $n = $norm($label);
            if (array_key_exists($n, $normalized)) { $found = $normalized[$n]; break; }
        }
        if ($found === null) { $missing[] = $key; }
        else { $colIndex[$key] = $found; }
    }

    if (!empty($missing)) {
        fclose($handle);
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Missing required column(s) in CSV: ' . implode(', ', $missing)];
        header('Location: class_sched.php');
        exit;
    }

    // Helpers
    $validDays = ['monday','tuesday','wednesday','thursday','friday','saturday','sunday'];

    while (($row = fgetcsv($handle)) !== false) {
        // Skip empty rows
        $isEmpty = true;
        foreach ($row as $cell) { if (trim((string)$cell) !== '') { $isEmpty = false; break; } }
        if ($isEmpty) { continue; }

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

            // Normalize day
            $dayLower = strtolower($day);
            if (!in_array($dayLower, $validDays, true)) {
                $errors[] = "Invalid day of week: $day for subject $subCode";
                continue;
            }
            $dayNormalized = ucfirst($dayLower);

            // Normalize times to H:i:s using strtotime
            $startTs = strtotime($startTime);
            $endTs   = strtotime($endTime);
            if ($startTs === false || $endTs === false) {
                $errors[] = "Invalid time format for subject $subCode";
                continue;
            }
            $startFormatted = date('H:i:s', $startTs);
            $endFormatted   = date('H:i:s', $endTs);

            // Resolve Faculty by name (First [Middle] Last)
            $nameParts = preg_split('/\s+/', $facultyName);
            $firstName = $nameParts[0] ?? '';
            $lastName  = count($nameParts) > 1 ? $nameParts[count($nameParts)-1] : '';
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

            // Ensure reader mapping exists; if room+reader combo missing, create it
            $stmtReader = $pdo->prepare("SELECT COUNT(*) FROM rfid_readers WHERE reader_id = ? AND assigned_room = ?");
            $stmtReader->execute([$readerId, $room]);
            if ((int)$stmtReader->fetchColumn() === 0) {
                // If the reader id exists with another room, we still insert mapping for this room
                $stmtInsertReader = $pdo->prepare("INSERT INTO rfid_readers (reader_id, assigned_room) VALUES (?, ?)");
                try { $stmtInsertReader->execute([$readerId, $room]); } catch (PDOException $e) { /* ignore duplicates */ }
            }

            // Avoid duplicate schedules for same faculty/course/day/time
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
        $firstErr = implode("; ", array_slice($errors, 0, 5));
        $_SESSION['message'] = ['type' => 'success', 'text' => "Imported $created classes with warnings: $firstErr" ];
    } else {
        $firstErr = implode("; ", array_slice($errors, 0, 5));
        $_SESSION['message'] = ['type' => 'error', 'text' => (empty($firstErr) ? 'No rows imported.' : $firstErr)];
    }

    header('Location: class_sched.php');
    exit;
}

// Fetch supporting data
try {
    $faculties = $pdo->query("
        SELECT id, first_name, last_name, middle_name 
        FROM faculties 
        ORDER BY last_name
    ")->fetchAll(PDO::FETCH_ASSOC);

    $readers = $pdo->query("
        SELECT reader_id, assigned_room 
        FROM rfid_readers 
        WHERE assigned_room IS NOT NULL AND assigned_room != '' 
        ORDER BY assigned_room
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $faculties = $readers = [];
    $error_message = 'Failed to load data: ' . $e->getMessage();
}

// Pagination setup
$records_per_page = 10;
$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$current_page = max(1, $current_page); // Ensure page is at least 1
$offset = ($current_page - 1) * $records_per_page;

// Get total count of class schedules
try {
    $count_sql = "SELECT COUNT(*) as total FROM class_schedules cs
                  JOIN faculties f ON cs.faculty_id = f.id";
    $count_stmt = $pdo->query($count_sql);
    $total_records = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
    $total_pages = ceil($total_records / $records_per_page);
} catch (PDOException $e) {
    $total_records = 0;
    $total_pages = 0;
    error_log('Count query error: ' . $e->getMessage());
}

// Fetch classes with pagination
try {
    $sql = "
        SELECT 
            cs.id,
            cs.sub_code,
            cs.subject_name,
            cs.course_code,
            f.first_name,
            f.middle_name,
            f.last_name,
            cs.year_section,
            cs.assigned_room,
            cs.day_of_week,
            cs.start_time,
            cs.end_time,
            cs.reader_id,
            cs.faculty_id
        FROM class_schedules cs
        JOIN faculties f ON cs.faculty_id = f.id
        ORDER BY FIELD(cs.day_of_week, 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'), cs.start_time
        LIMIT :limit OFFSET :offset
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':limit', $records_per_page, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $classes = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $classes = [];
    $error_message = "Failed to load class schedules: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <title>Class Schedule Management | CEC AttendEase</title>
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

    /* Enhanced Buttons */
    .btn-add-class {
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

    .btn-add-class::before {
        content: '';
        position: absolute;
        top: 0;
        left: -100%;
        width: 100%;
        height: 100%;
        background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
        transition: left 0.5s ease;
    }

    .btn-add-class:hover {
        background: linear-gradient(135deg, #E6B800 0%, #FFC107 100%);
        color: var(--deep-black);
        transform: translateY(-2px);
        box-shadow: 0 8px 25px rgba(255, 193, 7, 0.4);
    }

    .btn-add-class:hover::before {
        left: 100%;
    }

    /* Table */
    .table thead {
        background: linear-gradient(135deg, var(--darker-gold) 0%, var(--header-color-mid) 100%);
        color: var(--deep-black);
        font-weight: 600;
        border-top: none;
        box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    }

    .table thead th {
        border: none;
        padding: 15px 12px;
        font-size: 0.9rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .table tbody tr {
        transition: all 0.3s ease;
        border-bottom: 1px solid #f0f0f0;
    }

    .table tbody tr:hover {
        background-color: var(--main-content-bg-light);
        transform: translateY(-1px);
        box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    }

    .table tbody td {
        padding: 12px;
        vertical-align: middle;
        border: none;
    }
    
    .table-hover > tbody > tr:hover > * {
        background-color: var(--main-content-bg-dark);
    }
    
    /* Action Buttons */
    .btn-action-edit {
        color: var(--card-bg-light);
        background-color: var(--edit-blue);
        border-radius: 5px;
    }
    .btn-action-edit:hover {
        background-color: #0b5ed7;
        color: var(--card-bg-light);
    }

    .btn-action-delete {
        color: var(--card-bg-light);
        background-color: var(--delete-red);
        border-radius: 5px;
        margin-left: 5px;
    }
    .btn-action-delete:hover {
        background-color: #bb2d3b;
        color: var(--card-bg-light);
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
        padding: 20px 30px;
    }

    .modal-title {
        font-size: 1.4rem;
        font-weight: 700;
        margin: 0;
        display: flex;
        align-items: center;
    }

    .modal-body {
        padding: 30px;
        background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%);
    }

    .form-label {
        font-weight: 600;
        color: var(--deep-black);
        margin-bottom: 8px;
        font-size: 0.95rem;
        display: flex;
        align-items: center;
    }

    .form-select,
    .form-control {
        border: 2px solid #e9ecef;
        border-radius: 12px;
        padding: 12px 16px;
        font-size: 0.95rem;
        transition: all 0.3s ease;
        background: #ffffff;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.05);
    }

    .form-select:focus,
    .form-control:focus {
        border-color: var(--gold-yellow);
        box-shadow: 0 0 0 0.25rem rgba(255, 193, 7, 0.25);
        background: #ffffff;
        transform: translateY(-1px);
    }

    .form-select:hover,
    .form-control:hover {
        border-color: var(--header-color-mid);
        box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
    }

    .modal-footer {
        background: linear-gradient(135deg, #f8f9fa 0%, #ffffff 100%);
        border-top: 1px solid #e9ecef;
        padding: 20px 30px;
        display: flex;
        justify-content: flex-end;
        gap: 12px;
    }

    .btn-add {
        background: linear-gradient(135deg, var(--gold-yellow) 0%, var(--darker-gold) 100%);
        color: var(--deep-black);
        font-weight: 700;
        border: none;
        border-radius: 12px;
        padding: 12px 25px;
        box-shadow: 0 6px 20px rgba(255, 193, 7, 0.3);
        transition: all 0.3s ease;
        position: relative;
        overflow: hidden;
    }

    .btn-add::before {
        content: '';
        position: absolute;
        top: 0;
        left: -100%;
        width: 100%;
        height: 100%;
        background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
        transition: left 0.5s ease;
    }

    .btn-add:hover {
        background: linear-gradient(135deg, var(--darker-gold) 0%, var(--gold-yellow) 100%);
        color: var(--deep-black);
        transform: translateY(-2px);
        box-shadow: 0 8px 25px rgba(255, 193, 7, 0.4);
    }

    .btn-add:hover::before {
        left: 100%;
    }

    .btn-back {
        background: linear-gradient(135deg, #6c757d 0%, #495057 100%);
        color: white;
        font-weight: 600;
        border: none;
        border-radius: 12px;
        padding: 12px 25px;
        box-shadow: 0 4px 15px rgba(108, 117, 125, 0.3);
        transition: all 0.3s ease;
    }

    .btn-back:hover {
        background: linear-gradient(135deg, #495057 0%, #343a40 100%);
        color: white;
        transform: translateY(-1px);
        box-shadow: 0 6px 20px rgba(108, 117, 125, 0.4);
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

    /* Section Header Styling */
    .section-header {
        flex: 1;
    }

    .section-subtitle {
        font-size: 0.95rem;
        margin-top: 5px;
        opacity: 0.8;
    }

    /* Form Row Styling */
    .row.g-3 {
        margin: 0 -8px;
    }

    .row.g-3 > * {
        padding: 0 8px;
        margin-bottom: 20px;
    }

    /* Input Group Enhancements */
    .form-group {
        position: relative;
        margin-bottom: 20px;
    }

    .form-group .form-label {
        margin-bottom: 8px;
    }

    /* Special styling for time inputs */
    input[type="time"] {
        position: relative;
    }

    input[type="time"]::-webkit-calendar-picker-indicator {
        background: transparent;
        bottom: 0;
        color: transparent;
        cursor: pointer;
        height: auto;
        left: 0;
        position: absolute;
        right: 0;
        top: 0;
        width: auto;
    }

    /* Enhanced select dropdown styling */
    .form-select {
        background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%23FFC107' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m1 6 7 7 7-7'/%3e%3c/svg%3e");
        background-repeat: no-repeat;
        background-position: right 12px center;
        background-size: 16px 12px;
        padding-right: 40px;
    }

    /* Form validation states */
    .form-select.is-valid,
    .form-control.is-valid {
        border-color: #28a745;
        box-shadow: 0 0 0 0.25rem rgba(40, 167, 69, 0.25);
    }

    .form-select.is-invalid,
    .form-control.is-invalid {
        border-color: #dc3545;
        box-shadow: 0 0 0 0.25rem rgba(220, 53, 69, 0.25);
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

<div class="sidebar">
    <div class="sidebar-header">
        <img src="logo2.png" alt="Logo 2">
        <span>CEC AttendEase</span>
    </div>
    <ul>
        <li><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
        <li><a href="acc_mgt.php"><i class="fas fa-user-cog"></i> Account Management</a></li>
        <li><a href="rfid_mgt.php"><i class="fas fa-id-card"></i> RFID Management</a></li>
        <li><a href="class_sched.php" class="active"><i class="fas fa-calendar-alt"></i> Class Schedule Management</a></li>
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
        <h2 class="main-title">Class Schedule Management</h2>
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

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div class="section-header">
            <h4 class="section-title mb-0"><i class="fas fa-calendar-check me-2"></i>  Manage Schedules</h4>
        </div>
        <button class="btn btn-add-class" data-bs-toggle="modal" data-bs-target="#csvImportModal">
            <i class="fas fa-file-csv me-1"></i> Import CSV
        </button>
    </div>

    <div class="card-box">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>Course</th>
                        <th>Sub-Code</th>
                        <th>Subject</th>
                        <th>Faculty</th>
                        <th>Yr/Sect</th>
                        <th>Room</th>
                        <th>Day</th>
                        <th>Time</th>
                        <th>Reader ID</th>
                        <th class="text-center" style="width: 15%;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!empty($classes)): ?>
                    <?php foreach ($classes as $class): ?>
                        <tr>
                            <td><?= htmlspecialchars($class['course_code']) ?></td>
                            <td><?= htmlspecialchars($class['sub_code']) ?></td>
                            <td><?= htmlspecialchars($class['subject_name']) ?></td>
                            <td>
                                <?php
                                $mi = !empty($class['middle_name']) ? substr($class['middle_name'], 0, 1) . '.' : '';
                                echo htmlspecialchars($class['first_name'] . ' ' . $mi . ' ' . $class['last_name']);
                                ?>
                            </td>
                            <td><?= htmlspecialchars($class['year_section']) ?></td>
                            <td><?= htmlspecialchars($class['assigned_room']) ?></td>
                            <td><?= htmlspecialchars($class['day_of_week']) ?></td>
                            <td><?= date('h:i A', strtotime($class['start_time'])) . ' - ' . date('h:i A', strtotime($class['end_time'])) ?></td>
                            <td><?= htmlspecialchars($class['reader_id']) ?></td>
                            <td class="text-center actions-cell">
                                <button class="btn btn-sm btn-action-edit edit-btn"
                                    data-bs-toggle="modal"
                                    data-bs-target="#editClassModal"
                                    data-id="<?= htmlspecialchars($class['id']) ?>"
                                    data-course-code="<?= htmlspecialchars($class['course_code']) ?>"
                                    data-sub-code="<?= htmlspecialchars($class['sub_code']) ?>"
                                    data-subject-name="<?= htmlspecialchars($class['subject_name']) ?>"
                                    data-faculty-id="<?= htmlspecialchars($class['faculty_id']) ?>"
                                    data-year-section="<?= htmlspecialchars($class['year_section']) ?>"
                                    data-room="<?= htmlspecialchars($class['assigned_room']) ?>"
                                    data-day="<?= htmlspecialchars($class['day_of_week']) ?>"
                                    data-start-time="<?= htmlspecialchars($class['start_time']) ?>"
                                    data-end-time="<?= htmlspecialchars($class['end_time']) ?>"
                                    data-reader-id="<?= htmlspecialchars($class['reader_id']) ?>"
                                >
                                    <i class="fas fa-edit"></i> 
                                </button>
                                <a href="delete_class.php?id=<?= urlencode($class['id']) ?>" class="btn btn-sm btn-action-delete"
                                    onclick="return confirm('Are you sure you want to delete this class schedule?')">
                                    <i class="fas fa-trash-alt"></i> 
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr><td colspan="10" class="text-center text-muted">No class schedules found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Pagination -->
        <?php if ($total_pages > 1): ?>
        <div class="d-flex justify-content-between align-items-center mt-4 px-3 pb-3">
            <div class="pagination-info">
                <span class="text-muted">
                    Showing <?= $offset + 1 ?> to <?= min($offset + $records_per_page, $total_records) ?> of <?= $total_records ?> entries
                </span>
            </div>
            
            <nav aria-label="Class schedule pagination">
                <ul class="pagination pagination-sm mb-0">
                    <!-- Previous button -->
                    <?php if ($current_page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?= $current_page - 1 ?>" aria-label="Previous">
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
                            <a class="page-link" href="?page=1">1</a>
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
                            <a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a>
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
                            <a class="page-link" href="?page=<?= $total_pages ?>"><?= $total_pages ?></a>
                        </li>
                    <?php endif; ?>
                    
                    <!-- Next button -->
                    <?php if ($current_page < $total_pages): ?>
                        <li class="page-item">
                            <a class="page-link" href="?page=<?= $current_page + 1 ?>" aria-label="Next">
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

<!-- Import CSV Modal -->
<div class="modal fade" id="csvImportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post" enctype="multipart/form-data">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-file-csv me-2"></i> Import Classes from CSV</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Upload CSV <span class="text-danger">*</span></label>
                        <input type="file" name="classes_csv" class="form-control" accept=".csv,text/csv" required />
                        <div class="form-text mt-2">
                            Expected columns (exact headers):<br>
                            <code>Faculty Name, Course, Subject Code, Subject Name, Year & Section, Assigned Room, Reader ID, Day of Week, Start Time, End Time</code>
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

<!-- Add Room Modal -->
<div class="modal fade" id="addRoomModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-door-open me-2"></i> Add Room</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Room Name <span class="text-danger">*</span></label>
                        <input type="text" name="assigned_room_name" class="form-control" required placeholder="e.g., Room 101" />
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Reader ID <span class="text-danger">*</span></label>
                        <input type="text" name="reader_id" class="form-control" required placeholder="Exact Reader ID" />
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-back" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_room" class="btn btn-add">Add Room</button>
                </div>
            </form>
        </div>
    </div>
    </div>

<div class="modal fade" id="editClassModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="editClassForm" method="post" action="update_class.php">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-edit me-2"></i> Edit Class Schedule</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id" id="edit-class-id">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="form-label">Course Code</label>
                                <input type="text" name="course_code" id="edit-course-code" class="form-control" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="form-label">Subject Code</label>
                                <input type="text" name="sub_code" id="edit-sub-code" class="form-control" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group">
                                <label class="form-label">Subject Name</label>
                                <input type="text" name="subject_name" id="edit-subject-name" class="form-control" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Faculty</label>
                                <select id="edit-faculty-id" name="faculty_id" class="form-select" required>
                                    <option value="">Select Faculty</option>
                                    <?php foreach ($faculties as $faculty): ?>
                                        <option value="<?= $faculty['id'] ?>">
                                            <?= $faculty['first_name'] . ' ' . (!empty($faculty['middle_name']) ? substr($faculty['middle_name'], 0, 1) . '. ' : '') . $faculty['last_name'] ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Year & Section</label>
                                <input type="text" name="year_section" id="edit-year-section" class="form-control" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Assigned Room</label>
                                <select id="edit-room-reader-select" name="assigned_room" class="form-select" required>
                                    <option value="">Select Room</option>
                                    <?php foreach ($readers as $reader): ?>
                                        <option 
                                            value="<?= htmlspecialchars($reader['assigned_room']) ?>" 
                                            data-reader-id="<?= htmlspecialchars($reader['reader_id']) ?>">
                                            <?= htmlspecialchars($reader['assigned_room']) ?> (Reader: <?= htmlspecialchars($reader['reader_id']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Reader ID</label>
                                <input type="text" id="edit-reader-id-display" class="form-control" readonly>
                                <input type="hidden" name="reader_id" id="edit-reader-id-hidden">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Day of Week</label>
                                <select id="edit-day-of-week" name="day_of_week" class="form-select" required>
                                    <option value="">Select Day</option>
                                    <option>Monday</option>
                                    <option>Tuesday</option>
                                    <option>Wednesday</option>
                                    <option>Thursday</option>
                                    <option>Friday</option>
                                    <option>Saturday</option>
                                    <option>Sunday</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">Start Time</label>
                                <input type="time" name="start_time" id="edit-start-time" class="form-control" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label class="form-label">End Time</label>
                                <input type="time" name="end_time" id="edit-end-time" class="form-control" required>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-back" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="update_class" class="btn btn-add">Update Class</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const editModal = document.getElementById('editClassModal');
        const roomSelect = document.getElementById('edit-room-reader-select');
        const readerHidden = document.getElementById('edit-reader-id-hidden');
        const readerDisplay = document.getElementById('edit-reader-id-display');

        const syncReaderFields = () => {
            if (!roomSelect) return;
            const option = roomSelect.options[roomSelect.selectedIndex];
            const readerId = option ? option.getAttribute('data-reader-id') : '';
            const room = option ? option.value : '';
            if (readerHidden) readerHidden.value = readerId || '';
            if (readerDisplay) readerDisplay.value = readerId || '';
        };

        if (roomSelect) {
            roomSelect.addEventListener('change', syncReaderFields);
        }

        if (editModal) {
            editModal.addEventListener('show.bs.modal', function (event) {
                const button = event.relatedTarget;
                if (!button) return;

                document.getElementById('edit-class-id').value = button.getAttribute('data-id');
                document.getElementById('edit-course-code').value = button.getAttribute('data-course-code') || '';
                document.getElementById('edit-sub-code').value = button.getAttribute('data-sub-code') || '';
                document.getElementById('edit-subject-name').value = button.getAttribute('data-subject-name') || '';
                document.getElementById('edit-faculty-id').value = button.getAttribute('data-faculty-id') || '';
                document.getElementById('edit-year-section').value = button.getAttribute('data-year-section') || '';
                document.getElementById('edit-day-of-week').value = button.getAttribute('data-day') || '';
                document.getElementById('edit-start-time').value = button.getAttribute('data-start-time') || '';
                document.getElementById('edit-end-time').value = button.getAttribute('data-end-time') || '';

                if (roomSelect) {
                    const room = button.getAttribute('data-room') || '';
                    roomSelect.value = room;
                    if (roomSelect.value !== room) {
                        // If exact match not found, append temporary option so value is displayed
                        const tempOption = new Option(room ? `${room}` : 'Select Room', room, true, true);
                        roomSelect.add(tempOption);
                    }
                }

                if (readerHidden) readerHidden.value = button.getAttribute('data-reader-id') || '';
                if (readerDisplay) readerDisplay.value = button.getAttribute('data-reader-id') || '';

                syncReaderFields();
            });
        }

        const mobileMenuBtn = document.getElementById('mobileMenuBtn');
        const sidebar = document.querySelector('.sidebar');

        if (mobileMenuBtn && sidebar) {
            mobileMenuBtn.addEventListener('click', function() {
                sidebar.classList.toggle('show');
            });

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