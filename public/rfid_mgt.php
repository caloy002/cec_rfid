<?php
require_once __DIR__ . '/../includes/db.php';
session_start();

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

// Messages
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

// Handle Edit RFID Tag
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_rfid'])) {
    $rfid_id = intval($_POST['rfid_id']);
    $first_name = trim($_POST['first_name']);
    $middle_name = trim($_POST['middle_name']);
    $last_name = trim($_POST['last_name']);
    $employee_id = trim($_POST['employee_id']);
    $email = trim($_POST['email']);
    $rfid_uid = strtoupper(trim($_POST['rfid_uid']));

    if (empty($first_name) || empty($last_name) || empty($employee_id) || empty($email) || empty($rfid_uid)) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'All required fields must be filled out.'];
        header("Location: rfid_mgt.php");
        exit;
    }

    try {
        $pdo->beginTransaction();

        // Get the faculty_id for this RFID record
        $stmt_get_faculty_id = $pdo->prepare("SELECT faculty_id FROM rfid_tags WHERE id = ?");
        $stmt_get_faculty_id->execute([$rfid_id]);
        $faculty_id = $stmt_get_faculty_id->fetch(PDO::FETCH_ASSOC)['faculty_id'];

        // Check for duplicate RFID UID, excluding the current record
        $stmt_check_rfid = $pdo->prepare("SELECT id FROM rfid_tags WHERE rfid_uid = ? AND id != ?");
        $stmt_check_rfid->execute([$rfid_uid, $rfid_id]);
        if ($stmt_check_rfid->fetch()) {
            $pdo->rollBack();
            $_SESSION['message'] = ['type' => 'error', 'text' => 'This RFID Tag is already registered to another user.'];
            header("Location: rfid_mgt.php");
            exit;
        }

        // Check for duplicate Employee ID, excluding the current faculty
        $stmt_check_emp_id = $pdo->prepare("SELECT id FROM faculties WHERE employee_id = ? AND id != ?");
        $stmt_check_emp_id->execute([$employee_id, $faculty_id]);
        if ($stmt_check_emp_id->fetch()) {
            $pdo->rollBack();
            $_SESSION['message'] = ['type' => 'error', 'text' => 'This Employee ID is already in use.'];
            header("Location: rfid_mgt.php");
            exit;
        }

        // Check for duplicate Email, excluding the current faculty
        $stmt_check_email = $pdo->prepare("SELECT id FROM faculties WHERE email = ? AND id != ?");
        $stmt_check_email->execute([$email, $faculty_id]);
        if ($stmt_check_email->fetch()) {
            $pdo->rollBack();
            $_SESSION['message'] = ['type' => 'error', 'text' => 'This Email is already in use.'];
            header("Location: rfid_mgt.php");
            exit;
        }

        // Update the faculties table first
        $stmt_update_faculty = $pdo->prepare("UPDATE faculties SET first_name=?, middle_name=?, last_name=?, employee_id=?, email=? WHERE id=?");
        $stmt_update_faculty->execute([$first_name, $middle_name, $last_name, $employee_id, $email, $faculty_id]);

        // Then update the rfid_tags table
        $stmt_update_rfid = $pdo->prepare("UPDATE rfid_tags SET rfid_uid=? WHERE id=?");
        $stmt_update_rfid->execute([$rfid_uid, $rfid_id]);

        $pdo->commit();

        $_SESSION['message'] = ['type' => 'success', 'text' => 'RFID record updated successfully!'];
        header("Location: rfid_mgt.php");
        exit;
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Database error: ' . $e->getMessage()];
        error_log("Update RFID error: " . $e->getMessage());
        header("Location: rfid_mgt.php");
        exit;
    }
}

// Handle Add RFID Tag
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_rfid'])) {
    $selected_faculty_id = trim($_POST['selected_faculty']);
    $rfid_uid = strtoupper(trim($_POST['rfid_tag']));

    if (empty($selected_faculty_id) || empty($rfid_uid)) {
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Please select a faculty member and enter RFID Tag.'];
        header("Location: rfid_mgt.php");
        exit;
    }

    try {
        // Step 1: Check if the RFID UID is already in the rfid_tags table
        $stmt_check_rfid = $pdo->prepare("SELECT id FROM rfid_tags WHERE rfid_uid = ?");
        $stmt_check_rfid->execute([$rfid_uid]);
        if ($stmt_check_rfid->fetch()) {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'RFID Tag already registered.'];
            header("Location: rfid_mgt.php");
            exit;
        }

        // Step 2: Get faculty information from users table
        $stmt_get_faculty = $pdo->prepare("SELECT name, email, employee_id FROM users WHERE id = ? AND role = 'Faculty'");
        $stmt_get_faculty->execute([$selected_faculty_id]);
        $faculty_data = $stmt_get_faculty->fetch(PDO::FETCH_ASSOC);

        if (!$faculty_data) {
            $_SESSION['message'] = ['type' => 'error', 'text' => 'Selected faculty member not found.'];
            header("Location: rfid_mgt.php");
            exit;
        }

        // Step 3: Check if faculty already exists in faculties table
        $stmt_check_faculty = $pdo->prepare("SELECT id FROM faculties WHERE employee_id = ? OR email = ?");
        $stmt_check_faculty->execute([$faculty_data['employee_id'], $faculty_data['email']]);
        $existing_faculty = $stmt_check_faculty->fetch(PDO::FETCH_ASSOC);

        if ($existing_faculty) {
            // Case 1: Faculty member already exists in faculties table. Just link the RFID tag.
            $faculty_id = $existing_faculty['id'];
            $stmt_insert_rfid = $pdo->prepare("INSERT INTO rfid_tags (rfid_uid, faculty_id) VALUES (?, ?)");
            $stmt_insert_rfid->execute([$rfid_uid, $faculty_id]);
        } else {
            // Case 2: Faculty member doesn't exist in faculties table. Create entry first, then link RFID.
            $pdo->beginTransaction();

            // Parse the name to get first, middle, last names
            $name_parts = explode(' ', trim($faculty_data['name']));
            $first_name = $name_parts[0] ?? '';
            $middle_name = isset($name_parts[2]) ? $name_parts[1] : '';
            $last_name = isset($name_parts[2]) ? $name_parts[2] : (isset($name_parts[1]) ? $name_parts[1] : '');

            $stmt_insert_faculty = $pdo->prepare("INSERT INTO faculties (first_name, middle_name, last_name, employee_id, email) VALUES (?, ?, ?, ?, ?)");
            $stmt_insert_faculty->execute([$first_name, $middle_name, $last_name, $faculty_data['employee_id'], $faculty_data['email']]);
            $faculty_id = $pdo->lastInsertId();

            $stmt_insert_rfid = $pdo->prepare("INSERT INTO rfid_tags (rfid_uid, faculty_id) VALUES (?, ?)");
            $stmt_insert_rfid->execute([$rfid_uid, $faculty_id]);

            $pdo->commit();
        }

        $_SESSION['message'] = ['type' => 'success', 'text' => 'RFID Tag registered successfully!'];
        header("Location: rfid_mgt.php");
        exit;
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['message'] = ['type' => 'error', 'text' => 'Database error: ' . $e->getMessage()];
        error_log("RFID registration error: " . $e->getMessage());
        header("Location: rfid_mgt.php");
        exit;
    }
}

// Fetch Faculty Members from Users Table
try {
    $stmt_faculty = $pdo->prepare("SELECT id, name, email, employee_id FROM users WHERE role = 'Faculty' ORDER BY name ASC");
    $stmt_faculty->execute();
    $faculty_members = $stmt_faculty->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $faculty_members = [];
    error_log("Failed to fetch faculty members: " . $e->getMessage());
}

// Pagination setup
$records_per_page = 10;
$current_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$current_page = max(1, $current_page); // Ensure page is at least 1
$offset = ($current_page - 1) * $records_per_page;

// Fetch RFID Records with Search and Course Filter
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$filter_course = isset($_GET['filter_course']) ? trim($_GET['filter_course']) : '';
$search_active = !empty($search) || !empty($filter_course);

// Get distinct courses for filter dropdown
try {
    $stmt_courses = $pdo->query("SELECT DISTINCT course_code FROM class_schedules WHERE course_code IS NOT NULL AND course_code != '' ORDER BY course_code");
    $courses = $stmt_courses->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $courses = [];
    error_log("Course query error: " . $e->getMessage());
}

// Build WHERE clause for filtering
$where_conditions = [];
$params = [];

if (!empty($search)) {
    $where_conditions[] = "(faculties.first_name LIKE :search 
                        OR faculties.middle_name LIKE :search
                        OR faculties.last_name LIKE :search
                        OR faculties.employee_id LIKE :search 
                        OR faculties.email LIKE :search
                        OR rfid_tags.rfid_uid LIKE :search)";
    $params[':search'] = "%$search%";
}

if (!empty($filter_course)) {
    // Filter by course - check if faculty has any class schedule with this course
    $where_conditions[] = "EXISTS (
        SELECT 1 FROM class_schedules cs 
        WHERE cs.faculty_id = faculties.id 
        AND cs.course_code = :filter_course
    )";
    $params[':filter_course'] = $filter_course;
}

$where_clause = !empty($where_conditions) ? " WHERE " . implode(" AND ", $where_conditions) : "";

// Get total count of RFID records
try {
    $count_sql = "SELECT COUNT(DISTINCT rfid_tags.id) as total 
                  FROM rfid_tags 
                  JOIN faculties ON rfid_tags.faculty_id = faculties.id
                  $where_clause";
    
    $count_stmt = $pdo->prepare($count_sql);
    foreach ($params as $key => $value) {
        $count_stmt->bindValue($key, $value, PDO::PARAM_STR);
    }
    $count_stmt->execute();
    $total_records = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
    $total_pages = ceil($total_records / $records_per_page);
} catch (PDOException $e) {
    $total_records = 0;
    $total_pages = 0;
    error_log('Count query error: ' . $e->getMessage());
}

try {
    // Use JOIN to fetch faculty data from the faculties table
    $sql = "SELECT DISTINCT
                rfid_tags.id,
                rfid_tags.rfid_uid,
                faculties.first_name,
                faculties.middle_name,
                faculties.last_name,
                faculties.employee_id,
                faculties.email
            FROM rfid_tags
            JOIN faculties ON rfid_tags.faculty_id = faculties.id
            $where_clause
            ORDER BY rfid_tags.id DESC LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value, PDO::PARAM_STR);
    }
    
    $stmt->bindValue(':limit', $records_per_page, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $rfid_records = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $rfid_records = [];
    $error_message = 'Failed to load RFID records: ' . $e->getMessage();
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>RFID Management | CEC AttendEase</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <!-- jQuery and Select2 for searchable selects -->
    <script src="https://code.jquery.com/jquery-3.6.4.min.js"></script>
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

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
}

.main-title {
    font-size: 1.8rem;
    font-weight: 700;
    color: var(--deep-black);
    margin: 0;
    text-shadow: 1px 1px 2px rgba(255, 255, 255, 0.7);
}

/* =============================== */
/* COMPONENTS (Retaining existing rfid_mgt styles) */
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
    margin-bottom: 0;
    text-shadow: 0 2px 4px rgba(0,0,0,0.1);
    display: flex;
    align-items: center;
}

.section-title i {
    margin-right: 12px;
    color: var(--darker-gold);
    font-size: 1.5rem;
}

.btn-register-rfid {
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

.btn-register-rfid::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3), transparent);
    transition: left 0.5s ease;
}

.btn-register-rfid:hover {
    background: linear-gradient(135deg, #E6B800 0%, #FFC107 100%);
    color: var(--deep-black);
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(255, 193, 7, 0.4);
}

.btn-register-rfid:hover::before {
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

.table thead {
    background-color: var(--darker-gold);
    color: var(--deep-black);
    font-weight: 600;
    border-top: none;
}

.table-hover > tbody > tr:hover > * {
    background-color: var(--main-content-bg-dark);
}

.btn-action-edit { 
    background-color: var(--edit-blue); 
    color: #fff; 
    border-radius: 5px;
}
.btn-action-edit:hover {
    background-color: #007bff;
    color: white;
    transition: background-color 0.3s ease;
}

.btn-action-delete { 
    background-color: var(--delete-red); 
    color: #fff; 
    border-radius: 5px;
}
.btn-action-delete:hover {
    background-color: #dc3545;
    color: white;
    transition: background-color 0.3s ease;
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

.form-select {
      background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3e%3cpath fill='none' stroke='%23007bff' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m1 6 7 7 7-7'/%3e%3c/svg%3e");
      background-repeat: no-repeat;
      background-position: right 12px center;
      background-size: 16px 12px;
      padding-right: 40px;
  }
  /* Mobile menu button */
  .mobile-menu-btn {
      display: none;
      background: none;
      border: none;
      font-size: 1.5rem;
      color: var(--deep-black);
      cursor: pointer;
      margin-right: 15px;
  }

  /* Responsive Sidebar */
  @media (max-width: 1200px) {
      .sidebar { width: 250px; }
  }
  @media (max-width: 992px) {
      .sidebar { width: 220px; padding-top: 15px; }
  }
  @media (max-width: 768px) {
      .sidebar {
          width: 100%;
          transform: translateX(-100%);
          z-index: 1030;
      }
      .sidebar.show { transform: translateX(0); }
      .mobile-menu-btn { display: block !important; }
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
      .main-content { padding: 10px 15px; }
      header { padding: 0 15px; height: 60px; }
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
        <li><a href="rfid_mgt.php" class="active"><i class="fas fa-id-card"></i> RFID Management</a></li>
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
        <h2 class="main-title">RFID Management</h2>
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

    <div class="d-flex justify-content-between align-items-start mb-3">
        <h4 class="section-title mt-1"><i class="fas fa-tags me-2"></i> Manage RFID Records</h4>
        
        <div class="d-flex align-items-end gap-2">
            <form method="get" action="rfid_mgt.php" id="filterForm" class="d-flex align-items-end gap-2" style="flex: 1; max-width: 600px;">
                <div class="input-group" style="flex: 1;">
                    <input type="text" name="search" class="form-control" 
                           placeholder="Search Faculty, ID, RFID Tag..." 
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
                        
                        <hr class="dropdown-divider">
                        <button type="submit" class="btn btn-search btn-sm w-100 mb-2"><i class="fas fa-check me-1"></i> Apply Filters</button>
                        <?php if ($search_active): ?>
                            <a href="rfid_mgt.php" class="btn btn-clear btn-sm w-100"><i class="fas fa-times me-1"></i> Clear Filters</a>
                        <?php endif; ?>
                    </ul>
                </div>
                
                <button type="submit" class="btn btn-search">
                    <i class="fas fa-search"></i> Search
                </button>
                
                <?php if ($search_active): ?>
                    <a href="rfid_mgt.php" class="btn btn-clear">
                        <i class="fas fa-times"></i> Clear
                    </a>
                <?php endif; ?>
            </form>
            
            <button class="btn btn-register-rfid" data-bs-toggle="modal" data-bs-target="#addRFIDModal">
                <i class="fas fa-id-card me-1"></i> Register RFID Tag
            </button>
        </div>
    </div>
    <div class="card-box p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th style="width: 25%;">Faculty Name</th>
                        <th style="width: 15%;">Employee ID</th>
                        <th style="width: 25%;">Email</th>
                        <th style="width: 15%;">RFID Tag UID</th>
                        <th class="text-center" style="width: 20%;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($rfid_records)): ?>
                        <?php foreach ($rfid_records as $index => $record): ?>
                            <tr>
                                <?php
                                $middle_initial = !empty($record['middle_name']) ? substr($record['middle_name'], 0, 1) . '.' : '';
                                $formatted_name = htmlspecialchars($record['first_name']) . ' ' . htmlspecialchars($middle_initial) . ' ' . htmlspecialchars($record['last_name']);
                                ?>
                                <td><?= $formatted_name ?></td>
                                <td><?= htmlspecialchars($record['employee_id']) ?></td>
                                <td><?= htmlspecialchars($record['email']) ?></td>
                                <td>
                                    <span class="badge rounded-pill text-bg-info">
                                        <?= htmlspecialchars($record['rfid_uid']) ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <button class="btn btn-sm btn-action-edit" onclick="openEditModal(<?= $record['id'] ?>, '<?= htmlspecialchars($record['first_name']) ?>', '<?= htmlspecialchars($record['middle_name']) ?>', '<?= htmlspecialchars($record['last_name']) ?>', '<?= htmlspecialchars($record['employee_id']) ?>', '<?= htmlspecialchars($record['email']) ?>', '<?= htmlspecialchars($record['rfid_uid']) ?>')">
                                        <i class="fas fa-edit"></i> 
                                    </button>
                                    <a href="delete_rfid.php?id=<?= $record['id'] ?>" class="btn btn-sm btn-action-delete" 
                                        onclick="return confirm('Are you sure you want to delete this RFID record? This cannot be undone.')">
                                        <i class="fas fa-trash-alt"></i> 
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">No RFID tags found.</td></tr>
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
            
            <nav aria-label="RFID pagination">
                <ul class="pagination pagination-sm mb-0">
                    <?php
                    // Build query string for pagination links
                    $query_params = [];
                    if (!empty($search)) $query_params[] = 'search=' . urlencode($search);
                    if (!empty($filter_course)) $query_params[] = 'filter_course=' . urlencode($filter_course);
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

<div class="modal fade" id="addRFIDModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="post" action="">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-id-card me-2"></i> Register New RFID Tag</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-12">
                            <label class="form-label">Select Faculty Member</label>
                            <select name="selected_faculty" id="facultySelect" class="form-select select2" required style="width: 100%;" data-placeholder="Search faculty by name or ID">
                                <option value=""></option>
                                <?php foreach ($faculty_members as $faculty): ?>
                                    <option value="<?= htmlspecialchars($faculty['id']) ?>">
                                        <?= htmlspecialchars($faculty['name']) ?> 
                                        (ID: <?= htmlspecialchars($faculty['employee_id']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (empty($faculty_members)): ?>
                                <div class="alert alert-warning mt-2">
                                    <i class="fas fa-exclamation-triangle me-2"></i>
                                    No faculty members found. Please add faculty accounts first in Account Management.
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="col-md-12">
                            <label class="form-label">RFID Tag UID</label>
                            <input type="text" name="rfid_tag" class="form-control" placeholder="Input Tag UID" required>
                            <div class="form-text">
                                
                               
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-back" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_rfid" class="btn btn-add">Register Tag</button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="editRFIDModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="post" action="">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-edit me-2"></i> Edit RFID Record</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="rfid_id" id="edit_rfid_id">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">First Name</label>
                            <input type="text" name="first_name" id="edit_first_name" class="form-control" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Middle Name (optional)</label>
                            <input type="text" name="middle_name" id="edit_middle_name" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Last Name</label>
                            <input type="text" name="last_name" id="edit_last_name" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Employee ID</label>
                            <input type="text" name="employee_id" id="edit_employee_id" class="form-control" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" id="edit_email" class="form-control" required>
                        </div>
                        <div class="col-md-12">
                            <label class="form-label">RFID Tag UID</label>
                            <input type="text" name="rfid_uid" id="edit_rfid_uid" class="form-control" required>
                            <div class="form-text">
                                <i class="fas fa-info-circle me-1"></i>
                                Enter the RFID tag UID. It will be automatically converted to uppercase.
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-back" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="edit_rfid" class="btn btn-add">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
// Function to open edit modal and populate with data
function openEditModal(id, firstName, middleName, lastName, employeeId, email, rfidUid) {
    // Populate the form fields
    document.getElementById('edit_rfid_id').value = id;
    document.getElementById('edit_first_name').value = firstName;
    document.getElementById('edit_middle_name').value = middleName;
    document.getElementById('edit_last_name').value = lastName;
    document.getElementById('edit_employee_id').value = employeeId;
    document.getElementById('edit_email').value = email;
    document.getElementById('edit_rfid_uid').value = rfidUid;
    
    // Show the modal
    var editModal = new bootstrap.Modal(document.getElementById('editRFIDModal'));
    editModal.show();
}

// Initialize Select2 for Faculty selector inside the Register modal
document.addEventListener('DOMContentLoaded', function () {
    var addModalEl = document.getElementById('addRFIDModal');
    if (!addModalEl) return;

    var $select = $('#facultySelect');
    
    // Initialize Select2 on page load
    if ($select.length && !$select.data('select2')) {
        $select.select2({
            dropdownParent: $('#addRFIDModal'),
            width: '100%',
            placeholder: $select.data('placeholder') || 'Search faculty...',
            allowClear: true
        });
    }

    // Re-initialize if needed when modal is shown
    addModalEl.addEventListener('shown.bs.modal', function () {
        if (!$select.data('select2')) {
            $select.select2({
                dropdownParent: $('#addRFIDModal'),
                width: '100%',
                placeholder: $select.data('placeholder') || 'Search faculty...',
                allowClear: true
            });
        }
    });
});

// Mobile menu toggle for responsive sidebar
document.addEventListener('DOMContentLoaded', function () {
    var mobileMenuBtn = document.getElementById('mobileMenuBtn');
    var sidebar = document.querySelector('.sidebar');
    if (mobileMenuBtn && sidebar) {
        mobileMenuBtn.addEventListener('click', function () {
            sidebar.classList.toggle('show');
        });
        document.addEventListener('click', function (event) {
            if (!sidebar.contains(event.target) && !mobileMenuBtn.contains(event.target)) {
                sidebar.classList.remove('show');
            }
        });
    }
});
</script>

</body>
</html>