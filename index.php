<?php
/**
 * EKSU International College Portal
 * Main Entry Point
 * 
 * @author School Portal System
 * @version 1.0
 */

session_start();
require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'includes/auth.php';

// Check if user is logged in
if (!isLoggedIn()) {
    header('Location: auth/login.php');
    exit();
}

// Get user data
$user = getCurrentUser();
$userRole = getUserRole($user['role_id']);

// Redirect to appropriate dashboard based on role
switch ($userRole['role_name']) {
    case 'Super Admin':
    case 'Admin':
        header('Location: admin/dashboard.php');
        break;
    case 'Student':
        header('Location: student/dashboard.php');
        break;
    case 'Teacher':
        header('Location: teacher/dashboard.php');
        break;
    case 'Parent':
        header('Location: parent/dashboard.php');
        break;
    case 'Accountant':
        header('Location: finance/dashboard.php');
        break;
    case 'Librarian':
        header('Location: library/dashboard.php');
        break;
    default:
        header('Location: guest/dashboard.php');
        break;
}
exit();
?>