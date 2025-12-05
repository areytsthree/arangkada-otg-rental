<?php
require_once '../config/constants.php';
require_once '../config/functions.php';

if (!isLoggedIn() || !isAdmin()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

header('Content-Type: application/json');

// Get POST data
$data = json_decode(file_get_contents('php://input'), true);
$days = isset($data['days']) ? intval($data['days']) : 30;

if ($days > 0) {
    $cutoff_date = date('Y-m-d H:i:s', strtotime("-$days days"));
    $query = "DELETE FROM action_trail WHERE created_at < '$cutoff_date'";
} else {
    $query = "DELETE FROM action_trail";
}

$result = $db->query($query);

if ($result) {
    $deleted = $db->affected_rows;
    logAction("Cleared $deleted old logs", 'System');
    
    echo json_encode([
        'success' => true,
        'message' => "Successfully deleted $deleted logs",
        'deleted' => $deleted
    ]);
} else {
    echo json_encode([
        'success' => false,
        'message' => 'Failed to clear logs'
    ]);
}
?>