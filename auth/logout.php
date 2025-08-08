<?php
/**
 * Logout Page
 * EKSU International College Portal
 */

session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

// Perform logout
logoutUser();

// Redirect to login page with success message
redirectWithMessage('login.php', 'You have been successfully logged out.', 'success');
?>