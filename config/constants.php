<?php
session_start();

// Site Constants
define('SITE_NAME', 'Arangkada OTG PH');
define('SITE_URL', 'http://localhost/arangkada-otg-rental/');
define('ADMIN_EMAIL', 'admin@arangkada.com');

// Paths
define('BASE_PATH', dirname(dirname(__FILE__)));
define('UPLOAD_PATH', BASE_PATH . '/assets/uploads/');
define('PROFILE_UPLOAD_PATH', UPLOAD_PATH . 'profile/');
define('CAR_UPLOAD_PATH', UPLOAD_PATH . 'cars/');
define('DOC_UPLOAD_PATH', UPLOAD_PATH . 'documents/');

// File upload settings
define('MAX_FILE_SIZE', 5 * 1024 * 1024); // 5MB
define('ALLOWED_IMAGE_TYPES', ['jpg', 'jpeg', 'png', 'gif']);
define('ALLOWED_DOC_TYPES', ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png']);

// Create upload directories if they don't exist
$directories = [UPLOAD_PATH, PROFILE_UPLOAD_PATH, CAR_UPLOAD_PATH, DOC_UPLOAD_PATH];
foreach ($directories as $dir) {
    if (!file_exists($dir)) {
        mkdir($dir, 0777, true);
    }
}

// Include database
require_once 'database.php';
$db = new Database();
?>