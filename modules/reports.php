<?php
require_once '../config/constants.php';
require_once '../config/functions.php';

if (!isLoggedIn() || !isAdmin()) {
    redirect('../login.php');
}

$page = 'reports';

// Date range filters
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
$report_type = isset($_GET['report_type']) ? $_GET['report_type'] : 'financial';
$export_format = isset($_GET['export']) ? $_GET['export'] : '';

// Generate report data
$report_data = [];

if ($report_type == 'financial') {
    // Financial Report
    $report_data['title'] = 'Financial Report';
    
    // Revenue Summary
    $query = "
        SELECT 
            SUM(total_amount) as total_revenue,
            COUNT(*) as total_bookings,
            AVG(total_amount) as avg_booking_value,
            SUM(CASE WHEN status = 'completed' THEN total_amount ELSE 0 END) as completed_revenue,
            SUM(CASE WHEN status = 'in_progress' THEN total_amount ELSE 0 END) as in_progress_revenue
        FROM rentals 
        WHERE DATE(created_at) BETWEEN '$start_date' AND '$end_date'
        AND status IN ('completed', 'in_progress')
    ";
    $result = $db->query($query);
    $report_data['summary'] = $result->fetch_assoc();
    
    // Revenue by Month
    $query = "
        SELECT 
            DATE_FORMAT(created_at, '%Y-%m') as month,
            SUM(total_amount) as revenue,
            COUNT(*) as bookings
        FROM rentals 
        WHERE DATE(created_at) BETWEEN '$start_date' AND '$end_date'
        AND status IN ('completed', 'in_progress')
        GROUP BY DATE_FORMAT(created_at, '%Y-%m')
        ORDER BY month
    ";
    $result = $db->query($query);
    $report_data['monthly'] = [];
    while ($row = $result->fetch_assoc()) {
        $report_data['monthly'][] = $row;
    }
    
    // Top Revenue Cars
    $query = "
        SELECT 
            c.brand,
            c.model,
            c.plate_number,
            COUNT(r.id) as bookings,
            SUM(r.total_amount) as revenue
        FROM rentals r
        JOIN cars c ON r.car_id = c.id
        WHERE DATE(r.created_at) BETWEEN '$start_date' AND '$end_date'
        AND r.status IN ('completed', 'in_progress')
        GROUP BY c.id
        ORDER BY revenue DESC
        LIMIT 10
    ";
    $result = $db->query($query);
    $report_data['top_cars'] = [];
    while ($row = $result->fetch_assoc()) {
        $report_data['top_cars'][] = $row;
    }
    
} elseif ($report_type == 'rental') {
    // Rental Activity Report
    $report_data['title'] = 'Rental Activity Report';
    
    // Rental Statistics
    $query = "
        SELECT 
            COUNT(*) as total_rentals,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END) as confirmed,
            SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
            AVG(TIMESTAMPDIFF(DAY, start_date, end_date)) as avg_duration
        FROM rentals 
        WHERE DATE(created_at) BETWEEN '$start_date' AND '$end_date'
    ";
    $result = $db->query($query);
    $report_data['stats'] = $result->fetch_assoc();
    
    // Rental Trends
    $query = "
        SELECT 
            DATE(created_at) as date,
            COUNT(*) as rentals,
            SUM(total_amount) as revenue
        FROM rentals 
        WHERE DATE(created_at) BETWEEN '$start_date' AND '$end_date'
        AND status IN ('completed', 'in_progress')
        GROUP BY DATE(created_at)
        ORDER BY date
    ";
    $result = $db->query($query);
    $report_data['trends'] = [];
    while ($row = $result->fetch_assoc()) {
        $report_data['trends'][] = $row;
    }
    
} elseif ($report_type == 'customer') {
    // Customer Report
    $report_data['title'] = 'Customer Report';
    
    // Customer Statistics
    $query = "
        SELECT 
            COUNT(DISTINCT customer_id) as total_customers,
            COUNT(DISTINCT CASE WHEN r.status IN ('completed', 'in_progress') THEN customer_id END) as active_customers,
            AVG(r.total_amount) as avg_spent,
            MAX(r.total_amount) as max_spent
        FROM rentals r
        WHERE DATE(r.created_at) BETWEEN '$start_date' AND '$end_date'
    ";
    $result = $db->query($query);
    $report_data['customer_stats'] = $result->fetch_assoc();
    
    // Top Customers
    $query = "
        SELECT 
            c.first_name,
            c.last_name,
            c.email,
            c.mobile_number,
            COUNT(r.id) as total_bookings,
            SUM(r.total_amount) as total_spent,
            MAX(r.created_at) as last_booking
        FROM customers c
        LEFT JOIN rentals r ON c.id = r.customer_id
        AND DATE(r.created_at) BETWEEN '$start_date' AND '$end_date'
        AND r.status IN ('completed', 'in_progress')
        GROUP BY c.id
        HAVING total_bookings > 0
        ORDER BY total_spent DESC
        LIMIT 20
    ";
    $result = $db->query($query);
    $report_data['top_customers'] = [];
    while ($row = $result->fetch_assoc()) {
        $report_data['top_customers'][] = $row;
    }
    
} elseif ($report_type == 'car') {
    // Car Utilization Report
    $report_data['title'] = 'Car Utilization Report';
    
    // Car Statistics
    $query = "
        SELECT 
            COUNT(*) as total_cars,
            SUM(CASE WHEN status = 'available' THEN 1 ELSE 0 END) as available,
            SUM(CASE WHEN status = 'rented' THEN 1 ELSE 0 END) as rented,
            SUM(CASE WHEN status = 'maintenance' THEN 1 ELSE 0 END) as maintenance,
            AVG(daily_rate) as avg_daily_rate
        FROM cars
    ";
    $result = $db->query($query);
    $report_data['car_stats'] = $result->fetch_assoc();
    
    // Car Utilization
    $query = "
        SELECT 
            c.brand,
            c.model,
            c.plate_number,
            c.daily_rate,
            c.status,
            COUNT(r.id) as total_bookings,
            SUM(CASE WHEN r.status IN ('completed', 'in_progress') THEN 1 ELSE 0 END) as successful_bookings,
            SUM(CASE WHEN r.status IN ('completed', 'in_progress') THEN r.total_amount ELSE 0 END) as total_revenue,
            AVG(TIMESTAMPDIFF(DAY, r.start_date, r.end_date)) as avg_rental_days
        FROM cars c
        LEFT JOIN rentals r ON c.id = r.car_id
        AND DATE(r.created_at) BETWEEN '$start_date' AND '$end_date'
        GROUP BY c.id
        ORDER BY total_revenue DESC
    ";
    $result = $db->query($query);
    $report_data['car_utilization'] = [];
    while ($row = $result->fetch_assoc()) {
        $report_data['car_utilization'][] = $row;
    }
}

// Handle export
if ($export_format) {
    exportReport($report_data, $export_format, $start_date, $end_date, $report_type);
}

function exportReport($data, $format, $start_date, $end_date, $type) {
    if ($format == 'pdf') {
        // Generate PDF
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="report_' . $type . '_' . $start_date . '_to_' . $end_date . '.pdf"');
        
        // Simple HTML to PDF (in real app, use TCPDF or DomPDF)
        echo generatePDF($data, $start_date, $end_date);
        exit;
        
    } elseif ($format == 'excel') {
        // Generate Excel
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment; filename="report_' . $type . '_' . $start_date . '_to_' . $end_date . '.xls"');
        
        echo generateExcel($data, $start_date, $end_date);
        exit;
        
    } elseif ($format == 'csv') {
        // Generate CSV
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="report_' . $type . '_' . $start_date . '_to_' . $end_date . '.csv"');
        
        echo generateCSV($data, $start_date, $end_date);
        exit;
    }
}

function generatePDF($data, $start_date, $end_date) {
    // This is a simplified version. In production, use a proper PDF library.
    $html = '<html><head><style>
        body { font-family: Arial, sans-serif; }
        h1 { color: #1e3a8a; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f2f2f2; }
    </style></head><body>';
    
    $html .= '<h1>' . $data['title'] . '</h1>';
    $html .= '<p>Period: ' . $start_date . ' to ' . $end_date . '</p>';
    $html .= '<p>Generated: ' . date('Y-m-d H:i:s') . '</p>';
    
    // Add report content based on type
    if (isset($data['summary'])) {
        $html .= '<h2>Summary</h2>';
        $html .= '<table>';
        foreach ($data['summary'] as $key => $value) {
            $html .= '<tr><td>' . ucfirst(str_replace('_', ' ', $key)) . '</td><td>' . ($key == 'total_revenue' || $key == 'avg_booking_value' ? '₱' . number_format($value, 2) : $value) . '</td></tr>';
        }
        $html .= '</table>';
    }
    
    return $html . '</body></html>';
}

function generateExcel($data, $start_date, $end_date) {
    $output = '<table border="1">';
    $output .= '<tr><th colspan="2">' . $data['title'] . '</th></tr>';
    $output .= '<tr><td colspan="2">Period: ' . $start_date . ' to ' . $end_date . '</td></tr>';
    $output .= '<tr><td colspan="2">Generated: ' . date('Y-m-d H:i:s') . '</td></tr>';
    
    // Add data
    if (isset($data['summary'])) {
        $output .= '<tr><th>Metric</th><th>Value</th></tr>';
        foreach ($data['summary'] as $key => $value) {
            $output .= '<tr><td>' . ucfirst(str_replace('_', ' ', $key)) . '</td><td>' . ($key == 'total_revenue' || $key == 'avg_booking_value' ? '₱' . number_format($value, 2) : $value) . '</td></tr>';
        }
    }
    
    return $output . '</table>';
}

function generateCSV($data, $start_date, $end_date) {
    $output = '"' . $data['title'] . "\"\n";
    $output .= '"Period: ' . $start_date . ' to ' . $end_date . "\"\n";
    $output .= '"Generated: ' . date('Y-m-d H:i:s') . "\"\n\n";
    
    if (isset($data['summary'])) {
        $output .= '"Metric","Value"' . "\n";
        foreach ($data['summary'] as $key => $value) {
            $output .= '"' . ucfirst(str_replace('_', ' ', $key)) . '","' . ($key == 'total_revenue' || $key == 'avg_booking_value' ? '₱' . number_format($value, 2) : $value) . "\"\n";
        }
    }
    
    return $output;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports | <?php echo SITE_NAME; ?></title>
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <!-- DataTables -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.3.6/css/buttons.bootstrap5.min.css">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/custom.css">
    <style>
        .report-card {
            border-left: 4px solid;
            margin-bottom: 20px;
        }
        
        .report-card.financial { border-left-color: #3b82f6; }
        .report-card.rental { border-left-color: #10b981; }
        .report-card.customer { border-left-color: #f59e0b; }
        .report-card.car { border-left-color: #ef4444; }
        
        .stat-card {
            background: white;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin-bottom: 15px;
        }
        
        .stat-value {
            font-size: 24px;
            font-weight: bold;
            color: #1e3a8a;
        }
        
        .stat-label {
            font-size: 14px;
            color: #6c757d;
        }
        
        .filter-section {
            background: white;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        
        .chart-container {
            background: white;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            height: 300px;
        }
        
        .export-buttons {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        
        .report-type-tabs .nav-link {
            padding: 10px 20px;
            border-radius: 5px 5px 0 0;
            margin-right: 5px;
            font-weight: 500;
        }
        
        .report-type-tabs .nav-link.active {
            background: white;
            border-bottom-color: white;
        }
        
        .report-preview {
            background: white;
            border-radius: 8px;
            padding: 30px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            min-height: 500px;
        }
    </style>
</head>
<body>
    <?php include '../includes/header.php'; ?>
    
    <div class="container-fluid">
        <div class="row">
            <?php include '../includes/sidebar.php'; ?>
            
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2"><i class="fas fa-chart-bar"></i> Reports</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <button type="button" class="btn btn-primary" onclick="printReport()">
                            <i class="fas fa-print"></i> Print Report
                        </button>
                    </div>
                </div>
                
                <!-- Report Type Tabs -->
                <ul class="nav nav-tabs report-type-tabs mb-4" id="reportTab" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link <?php echo $report_type == 'financial' ? 'active' : ''; ?>" 
                                onclick="changeReportType('financial')">
                            <i class="fas fa-money-bill-wave"></i> Financial
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link <?php echo $report_type == 'rental' ? 'active' : ''; ?>" 
                                onclick="changeReportType('rental')">
                            <i class="fas fa-calendar-alt"></i> Rental Activity
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link <?php echo $report_type == 'customer' ? 'active' : ''; ?>" 
                                onclick="changeReportType('customer')">
                            <i class="fas fa-users"></i> Customer
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link <?php echo $report_type == 'car' ? 'active' : ''; ?>" 
                                onclick="changeReportType('car')">
                            <i class="fas fa-car"></i> Car Utilization
                        </button>
                    </li>
                </ul>
                
                <!-- Filters -->
                <div class="filter-section">
                    <form method="GET" action="" id="reportFilterForm">
                        <input type="hidden" name="report_type" value="<?php echo $report_type; ?>">
                        
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label for="start_date" class="form-label">Start Date</label>
                                <input type="date" class="form-control" id="start_date" name="start_date" 
                                       value="<?php echo $start_date; ?>" required>
                            </div>
                            <div class="col-md-3">
                                <label for="end_date" class="form-label">End Date</label>
                                <input type="date" class="form-control" id="end_date" name="end_date" 
                                       value="<?php echo $end_date; ?>" required>
                            </div>
                            <div class="col-md-3">
                                <label for="quick_range" class="form-label">Quick Range</label>
                                <select class="form-select" id="quick_range" onchange="applyQuickRange(this.value)">
                                    <option value="">Select Range</option>
                                    <option value="today">Today</option>
                                    <option value="yesterday">Yesterday</option>
                                    <option value="this_week">This Week</option>
                                    <option value="last_week">Last Week</option>
                                    <option value="this_month">This Month</option>
                                    <option value="last_month">Last Month</option>
                                    <option value="this_year">This Year</option>
                                    <option value="last_year">Last Year</option>
                                </select>
                            </div>
                            <div class="col-md-3 d-flex align-items-end">
                                <div class="export-buttons">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-filter"></i> Generate Report
                                    </button>
                                    <div class="btn-group">
                                        <button type="button" class="btn btn-success dropdown-toggle" 
                                                data-bs-toggle="dropdown">
                                            <i class="fas fa-download"></i> Export
                                        </button>
                                        <ul class="dropdown-menu">
                                            <li><a class="dropdown-item" href="?report_type=<?php echo $report_type; ?>&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>&export=pdf">
                                                <i class="fas fa-file-pdf"></i> PDF
                                            </a></li>
                                            <li><a class="dropdown-item" href="?report_type=<?php echo $report_type; ?>&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>&export=excel">
                                                <i class="fas fa-file-excel"></i> Excel
                                            </a></li>
                                            <li><a class="dropdown-item" href="?report_type=<?php echo $report_type; ?>&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>&export=csv">
                                                <i class="fas fa-file-csv"></i> CSV
                                            </a></li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
                
                <!-- Report Content -->
                <div class="report-preview">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h3><?php echo $report_data['title']; ?></h3>
                        <div class="text-muted">
                            <?php echo date('F d, Y', strtotime($start_date)); ?> - 
                            <?php echo date('F d, Y', strtotime($end_date)); ?>
                        </div>
                    </div>
                    
                    <?php if ($report_type == 'financial'): ?>
                        <!-- Financial Report -->
                        <div class="row mb-4">
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-value">₱<?php echo number_format($report_data['summary']['total_revenue'], 2); ?></div>
                                    <div class="stat-label">Total Revenue</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-value"><?php echo $report_data['summary']['total_bookings']; ?></div>
                                    <div class="stat-label">Total Bookings</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-value">₱<?php echo number_format($report_data['summary']['avg_booking_value'], 2); ?></div>
                                    <div class="stat-label">Avg Booking Value</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-value">₱<?php echo number_format($report_data['summary']['completed_revenue'], 2); ?></div>
                                    <div class="stat-label">Completed Revenue</div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Monthly Revenue Chart -->
                        <div class="chart-container">
                            <h5>Monthly Revenue</h5>
                            <canvas id="monthlyRevenueChart"></canvas>
                        </div>
                        
                        <!-- Top Cars Table -->
                        <div class="card mt-4">
                            <div class="card-header">
                                <h5 class="mb-0">Top Performing Cars</h5>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th>Car</th>
                                                <th>Plate Number</th>
                                                <th>Bookings</th>
                                                <th>Revenue</th>
                                                <th>Avg per Booking</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php $rank = 1; ?>
                                            <?php foreach ($report_data['top_cars'] as $car): ?>
                                            <tr>
                                                <td><?php echo $rank; ?></td>
                                                <td><?php echo $car['brand'] . ' ' . $car['model']; ?></td>
                                                <td><?php echo $car['plate_number']; ?></td>
                                                <td><?php echo $car['bookings']; ?></td>
                                                <td>₱<?php echo number_format($car['revenue'], 2); ?></td>
                                                <td>₱<?php echo number_format($car['revenue'] / max($car['bookings'], 1), 2); ?></td>
                                            </tr>
                                            <?php $rank++; ?>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                        
                    <?php elseif ($report_type == 'rental'): ?>
                        <!-- Rental Activity Report -->
                        <div class="row mb-4">
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-value"><?php echo $report_data['stats']['total_rentals']; ?></div>
                                    <div class="stat-label">Total Rentals</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-value"><?php echo $report_data['stats']['completed']; ?></div>
                                    <div class="stat-label">Completed</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-value"><?php echo number_format($report_data['stats']['avg_duration'], 1); ?></div>
                                    <div class="stat-label">Avg Duration (Days)</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-value"><?php echo $report_data['stats']['pending']; ?></div>
                                    <div class="stat-label">Pending</div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Rental Trends Chart -->
                        <div class="chart-container">
                            <h5>Daily Rental Trends</h5>
                            <canvas id="rentalTrendsChart"></canvas>
                        </div>
                        
                        <!-- Status Distribution -->
                        <div class="row mt-4">
                            <div class="col-md-6">
                                <div class="chart-container">
                                    <h5>Status Distribution</h5>
                                    <canvas id="statusDistributionChart"></canvas>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="card">
                                    <div class="card-header">
                                        <h5 class="mb-0">Rental Statistics</h5>
                                    </div>
                                    <div class="card-body">
                                        <table class="table table-sm">
                                            <tr>
                                                <td>Confirmed:</td>
                                                <td class="text-end"><?php echo $report_data['stats']['confirmed']; ?></td>
                                            </tr>
                                            <tr>
                                                <td>In Progress:</td>
                                                <td class="text-end"><?php echo $report_data['stats']['in_progress']; ?></td>
                                            </tr>
                                            <tr>
                                                <td>Cancelled:</td>
                                                <td class="text-end"><?php echo $report_data['stats']['cancelled']; ?></td>
                                            </tr>
                                            <tr>
                                                <td>Success Rate:</td>
                                                <td class="text-end">
                                                    <?php 
                                                        $success_rate = $report_data['stats']['total_rentals'] > 0 ? 
                                                            (($report_data['stats']['completed'] + $report_data['stats']['in_progress']) / $report_data['stats']['total_rentals'] * 100) : 0;
                                                        echo number_format($success_rate, 1) . '%';
                                                    ?>
                                                </td>
                                            </tr>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                    <?php elseif ($report_type == 'customer'): ?>
                        <!-- Customer Report -->
                        <div class="row mb-4">
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-value"><?php echo $report_data['customer_stats']['total_customers']; ?></div>
                                    <div class="stat-label">Total Customers</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-value"><?php echo $report_data['customer_stats']['active_customers']; ?></div>
                                    <div class="stat-label">Active Customers</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-value">₱<?php echo number_format($report_data['customer_stats']['avg_spent'], 2); ?></div>
                                    <div class="stat-label">Average Spent</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-value">₱<?php echo number_format($report_data['customer_stats']['max_spent'], 2); ?></div>
                                    <div class="stat-label">Maximum Spent</div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Top Customers Table -->
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">Top Customers by Spending</h5>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>#</th>
                                                <th>Customer</th>
                                                <th>Email</th>
                                                <th>Mobile</th>
                                                <th>Bookings</th>
                                                <th>Total Spent</th>
                                                <th>Last Booking</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php $rank = 1; ?>
                                            <?php foreach ($report_data['top_customers'] as $customer): ?>
                                            <tr>
                                                <td><?php echo $rank; ?></td>
                                                <td><?php echo $customer['first_name'] . ' ' . $customer['last_name']; ?></td>
                                                <td><?php echo $customer['email']; ?></td>
                                                <td><?php echo $customer['mobile_number']; ?></td>
                                                <td><?php echo $customer['total_bookings']; ?></td>
                                                <td>₱<?php echo number_format($customer['total_spent'], 2); ?></td>
                                                <td><?php echo date('M d, Y', strtotime($customer['last_booking'])); ?></td>
                                            </tr>
                                            <?php $rank++; ?>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                        
                    <?php elseif ($report_type == 'car'): ?>
                        <!-- Car Utilization Report -->
                        <div class="row mb-4">
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-value"><?php echo $report_data['car_stats']['total_cars']; ?></div>
                                    <div class="stat-label">Total Cars</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-value"><?php echo $report_data['car_stats']['available']; ?></div>
                                    <div class="stat-label">Available</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-value"><?php echo $report_data['car_stats']['rented']; ?></div>
                                    <div class="stat-label">Rented</div>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="stat-card">
                                    <div class="stat-value">₱<?php echo number_format($report_data['car_stats']['avg_daily_rate'], 2); ?></div>
                                    <div class="stat-label">Avg Daily Rate</div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Car Utilization Chart -->
                        <div class="chart-container mb-4">
                            <h5>Car Status Distribution</h5>
                            <canvas id="carStatusChart"></canvas>
                        </div>
                        
                        <!-- Car Utilization Table -->
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">Car Utilization Details</h5>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Car</th>
                                                <th>Plate</th>
                                                <th>Daily Rate</th>
                                                <th>Status</th>
                                                <th>Bookings</th>
                                                <th>Revenue</th>
                                                <th>Avg Days</th>
                                                <th>Utilization</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($report_data['car_utilization'] as $car): ?>
                                            <?php
                                                $utilization = $car['total_bookings'] > 0 ? 'High' : ($car['status'] == 'rented' ? 'In Use' : 'Available');
                                                $utilization_class = $car['total_bookings'] > 0 ? 'success' : ($car['status'] == 'rented' ? 'info' : 'secondary');
                                            ?>
                                            <tr>
                                                <td><?php echo $car['brand'] . ' ' . $car['model']; ?></td>
                                                <td><?php echo $car['plate_number']; ?></td>
                                                <td>₱<?php echo number_format($car['daily_rate'], 2); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php echo $car['status'] == 'available' ? 'success' : ($car['status'] == 'rented' ? 'warning' : 'danger'); ?>">
                                                        <?php echo ucfirst($car['status']); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo $car['total_bookings']; ?></td>
                                                <td>₱<?php echo number_format($car['total_revenue'], 2); ?></td>
                                                <td><?php echo number_format($car['avg_rental_days'], 1); ?> days</td>
                                                <td>
                                                    <span class="badge bg-<?php echo $utilization_class; ?>">
                                                        <?php echo $utilization; ?>
                                                    </span>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </main>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
    <!-- DataTables -->
    <script src="https://code.jquery.com/jquery-3.6.4.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.3.6/js/dataTables.buttons.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.3.6/js/buttons.bootstrap5.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.3.6/js/buttons.html5.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.3.6/js/buttons.print.min.js"></script>
    <!-- Custom JS -->
    <script src="../assets/js/main.js"></script>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Initialize DataTables with export buttons
            $('.table').DataTable({
                dom: 'Bfrtip',
                buttons: ['copy', 'csv', 'excel', 'pdf', 'print'],
                pageLength: 10,
                responsive: true
            });
            
            <?php if ($report_type == 'financial'): ?>
            // Monthly Revenue Chart
            const monthlyCtx = document.getElementById('monthlyRevenueChart').getContext('2d');
            new Chart(monthlyCtx, {
                type: 'bar',
                data: {
                    labels: <?php echo json_encode(array_map(function($m) { 
                        return date('M Y', strtotime($m['month'] . '-01')); 
                    }, $report_data['monthly'])); ?>,
                    datasets: [{
                        label: 'Revenue (₱)',
                        data: <?php echo json_encode(array_map(function($m) { 
                            return $m['revenue']; 
                        }, $report_data['monthly'])); ?>,
                        backgroundColor: 'rgba(59, 130, 246, 0.7)',
                        borderColor: 'rgba(59, 130, 246, 1)',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return '₱' + value.toLocaleString();
                                }
                            }
                        }
                    }
                }
            });
            
            <?php elseif ($report_type == 'rental'): ?>
            // Rental Trends Chart
            const trendsCtx = document.getElementById('rentalTrendsChart').getContext('2d');
            new Chart(trendsCtx, {
                type: 'line',
                data: {
                    labels: <?php echo json_encode(array_map(function($t) { 
                        return date('M d', strtotime($t['date'])); 
                    }, $report_data['trends'])); ?>,
                    datasets: [{
                        label: 'Rentals',
                        data: <?php echo json_encode(array_map(function($t) { 
                            return $t['rentals']; 
                        }, $report_data['trends'])); ?>,
                        borderColor: 'rgba(16, 185, 129, 1)',
                        backgroundColor: 'rgba(16, 185, 129, 0.1)',
                        fill: true,
                        tension: 0.4
                    }]
                },
                options: {
                    responsive: true,
                    scales: {
                        y: {
                            beginAtZero: true
                        }
                    }
                }
            });
            
            // Status Distribution Chart
            const statusCtx = document.getElementById('statusDistributionChart').getContext('2d');
            new Chart(statusCtx, {
                type: 'doughnut',
                data: {
                    labels: ['Completed', 'In Progress', 'Confirmed', 'Pending', 'Cancelled'],
                    datasets: [{
                        data: [
                            <?php echo $report_data['stats']['completed']; ?>,
                            <?php echo $report_data['stats']['in_progress']; ?>,
                            <?php echo $report_data['stats']['confirmed']; ?>,
                            <?php echo $report_data['stats']['pending']; ?>,
                            <?php echo $report_data['stats']['cancelled']; ?>
                        ],
                        backgroundColor: [
                            'rgba(16, 185, 129, 0.8)',
                            'rgba(59, 130, 246, 0.8)',
                            'rgba(245, 158, 11, 0.8)',
                            'rgba(156, 163, 175, 0.8)',
                            'rgba(239, 68, 68, 0.8)'
                        ]
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });
            
            <?php elseif ($report_type == 'car'): ?>
            // Car Status Chart
            const carStatusCtx = document.getElementById('carStatusChart').getContext('2d');
            new Chart(carStatusCtx, {
                type: 'pie',
                data: {
                    labels: ['Available', 'Rented', 'Maintenance'],
                    datasets: [{
                        data: [
                            <?php echo $report_data['car_stats']['available']; ?>,
                            <?php echo $report_data['car_stats']['rented']; ?>,
                            <?php echo $report_data['car_stats']['maintenance']; ?>
                        ],
                        backgroundColor: [
                            'rgba(16, 185, 129, 0.8)',
                            'rgba(245, 158, 11, 0.8)',
                            'rgba(239, 68, 68, 0.8)'
                        ]
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });
            <?php endif; ?>
        });
        
        function changeReportType(type) {
            document.querySelector('input[name="report_type"]').value = type;
            document.getElementById('reportFilterForm').submit();
        }
        
        function applyQuickRange(range) {
            const today = new Date();
            let startDate = new Date();
            let endDate = new Date();
            
            switch(range) {
                case 'today':
                    // Start and end are today
                    break;
                    
                case 'yesterday':
                    startDate.setDate(today.getDate() - 1);
                    endDate.setDate(today.getDate() - 1);
                    break;
                    
                case 'this_week':
                    // Start of week (Monday)
                    const day = today.getDay();
                    const diff = today.getDate() - day + (day == 0 ? -6 : 1);
                    startDate = new Date(today.setDate(diff));
                    endDate = new Date();
                    break;
                    
                case 'last_week':
                    startDate.setDate(today.getDate() - today.getDay() - 6);
                    endDate.setDate(today.getDate() - today.getDay());
                    break;
                    
                case 'this_month':
                    startDate = new Date(today.getFullYear(), today.getMonth(), 1);
                    endDate = new Date();
                    break;
                    
                case 'last_month':
                    startDate = new Date(today.getFullYear(), today.getMonth() - 1, 1);
                    endDate = new Date(today.getFullYear(), today.getMonth(), 0);
                    break;
                    
                case 'this_year':
                    startDate = new Date(today.getFullYear(), 0, 1);
                    endDate = new Date();
                    break;
                    
                case 'last_year':
                    startDate = new Date(today.getFullYear() - 1, 0, 1);
                    endDate = new Date(today.getFullYear() - 1, 11, 31);
                    break;
            }
            
            // Format dates as YYYY-MM-DD
            const formatDate = (date) => {
                return date.toISOString().split('T')[0];
            };
            
            document.getElementById('start_date').value = formatDate(startDate);
            document.getElementById('end_date').value = formatDate(endDate);
        }
        
        function printReport() {
            const printContent = document.querySelector('.report-preview').innerHTML;
            const originalContent = document.body.innerHTML;
            
            document.body.innerHTML = `
                <!DOCTYPE html>
                <html>
                <head>
                    <title><?php echo $report_data['title']; ?> - <?php echo SITE_NAME; ?></title>
                    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
                    <style>
                        @media print {
                            body { padding: 20px; }
                            .no-print { display: none !important; }
                        }
                        .print-header {
                            text-align: center;
                            margin-bottom: 30px;
                            border-bottom: 2px solid #000;
                            padding-bottom: 20px;
                        }
                        .print-footer {
                            margin-top: 30px;
                            text-align: center;
                            font-size: 12px;
                            color: #666;
                        }
                    </style>
                </head>
                <body>
                    <div class="print-header">
                        <h2><?php echo SITE_NAME; ?></h2>
                        <h3><?php echo $report_data['title']; ?></h3>
                        <p>
                            Period: <?php echo date('F d, Y', strtotime($start_date)); ?> - 
                            <?php echo date('F d, Y', strtotime($end_date)); ?>
                        </p>
                        <p>Generated: <?php echo date('F d, Y H:i:s'); ?></p>
                    </div>
                    ${printContent}
                    <div class="print-footer">
                        <p>Report generated by <?php echo SITE_NAME; ?> Rental Management System</p>
                        <p>Page 1 of 1</p>
                    </div>
                    <script>
                        window.onload = function() {
                            window.print();
                            setTimeout(function() {
                                window.close();
                            }, 100);
                        }
                    <\/script>
                </body>
                </html>
            `;
            
            window.print();
            document.body.innerHTML = originalContent;
        }
    </script>
</body>
</html>