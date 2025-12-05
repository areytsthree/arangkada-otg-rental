<?php
require_once '../config/constants.php';
require_once '../config/functions.php';

if (!isLoggedIn() || !isAdmin()) {
    echo json_encode(['labels' => [], 'values' => []]);
    exit;
}

header('Content-Type: application/json');

$type = isset($_GET['type']) ? $_GET['type'] : 'monthly';

if ($type == 'monthly') {
    $labels = [];
    $values = [];
    
    for ($i = 11; $i >= 0; $i--) {
        $month = date('Y-m', strtotime("-$i months"));
        $labels[] = date('M', strtotime($month . '-01'));
        
        $result = $db->query("
            SELECT COALESCE(SUM(total_amount), 0) as revenue 
            FROM rentals 
            WHERE DATE_FORMAT(created_at, '%Y-%m') = '$month'
            AND status IN ('completed', 'in_progress')
        ");
        $values[] = $result->fetch_assoc()['revenue'];
    }
    
} elseif ($type == 'weekly') {
    $labels = [];
    $values = [];
    
    for ($i = 11; $i >= 0; $i--) {
        $week_start = date('Y-m-d', strtotime('-' . ($i * 7) . ' days'));
        $week_end = date('Y-m-d', strtotime('-' . (($i - 1) * 7 - 1) . ' days'));
        
        $labels[] = date('M d', strtotime($week_start));
        
        $result = $db->query("
            SELECT COALESCE(SUM(total_amount), 0) as revenue 
            FROM rentals 
            WHERE DATE(created_at) BETWEEN '$week_start' AND '$week_end'
            AND status IN ('completed', 'in_progress')
        ");
        $values[] = $result->fetch_assoc()['revenue'];
    }
    
} else { // yearly
    $labels = [];
    $values = [];
    
    $current_year = date('Y');
    
    for ($i = 5; $i >= 0; $i--) {
        $year = $current_year - $i;
        $labels[] = $year;
        
        $result = $db->query("
            SELECT COALESCE(SUM(total_amount), 0) as revenue 
            FROM rentals 
            WHERE YEAR(created_at) = '$year'
            AND status IN ('completed', 'in_progress')
        ");
        $values[] = $result->fetch_assoc()['revenue'];
    }
}

echo json_encode([
    'labels' => $labels,
    'values' => $values
]);
?>