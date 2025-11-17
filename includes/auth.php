<?php
session_start();

function is_logged_in(): bool {
    return isset($_SESSION['user_id']);
}

function require_login(): void {
    if (!is_logged_in()) {
        header('Location: login.php');
        exit;
    }
}

// Role-based access control functions
function get_user_role(): string {
    return $_SESSION['user_role'] ?? 'Role Undefined';
}

function require_role(string $required_role): void {
    if (!is_logged_in()) {
        header('Location: login.php');
        exit;
    }
    
    $user_role = get_user_role();
    if ($user_role !== $required_role) {
        // Redirect to appropriate page based on role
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
}

function require_attendance_monitoree(): void {
    require_role('Attendance Monitoree');
}

// Simple sanitization helper (optional but good)
function esc($str) {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}