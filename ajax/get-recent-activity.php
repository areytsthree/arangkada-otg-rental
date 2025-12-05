<?php
require_once '../config/constants.php';
require_once '../config/functions.php';

if (!isLoggedIn() || !isAdmin()) {
    echo json_encode([]);
    exit;
}

header('Content-Type: application/json');

$query = "
    SELECT a.*, CONCAT(u.first_name, ' ', u.last_name) as user_name
    FROM action_trail a
    LEFT JOIN users u ON a.user_id = u.id
    ORDER BY a.created_at DESC
    LIMIT 10
";

$result = $db->query($query);
$activities = [];

while ($row = $result->fetch_assoc()) {
    $activities[] = $row;
}

echo json_encode($activities);
?>