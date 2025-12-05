<?php
require_once '../config/constants.php';
require_once '../config/functions.php';

if (!isLoggedIn() || !isAdmin()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

header('Content-Type: application/json');

// Get statistics
$stats = getDashboardStats();

echo json_encode([
    'success' => true,
    'stats' => $stats
]);
?>