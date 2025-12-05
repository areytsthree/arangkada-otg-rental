<?php
require_once 'config/constants.php';
require_once 'config/functions.php';

// Redirect to login if not logged in, otherwise to dashboard
if (isLoggedIn()) {
    redirect('dashboard.php');
} else {
    redirect('login.php');
}
?>