<?php
session_start();

if (isset($_SESSION['user_id'])) {
    require_once 'config/constants.php';
    require_once 'config/functions.php';
    logAction('User logged out', 'Authentication', $_SESSION['user_id']);
}

session_destroy();
header("Location: login.php");
exit();
?>