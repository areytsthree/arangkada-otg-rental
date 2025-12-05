<?php
require_once '../config/constants.php';
require_once '../config/functions.php';

if (!isLoggedIn() || !isAdmin()) {
    redirect('../login.php');
}

$page = 'sales';

// Get date range filters
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
$filter_type = isset($_GET['filter_type']) ? $_GET['filter_type'] : 'monthly';

// Calculate statistics
$stats = [];

// Total Revenue
$stats['total_revenue'] = $db->query("
    SELECT COALESCE(SUM(total_amount), 0) as total 
    FROM rentals 
    WHERE DATE(created_at) BETWEEN '$start_date' AND '$end_date'
    AND status IN ('completed', 'in_progress')
")->fetch_assoc()['total'];

// Total Rentals
$stats['total_rentals'] = $db->query("
    SELECT COUNT(*) as total 
    FROM rentals 
    WHERE DATE(created_at) BETWEEN '$start_date' AND '$end_date'
    AND status IN ('completed', 'in_progress', 'confirmed')
")->fetch_assoc()['total'];

// Average Rental Value
$stats['avg_rental_value'] = $stats['total_rentals'] > 0 ? 
    $stats['total_revenue'] / $stats['total_rentals'] : 0;

// Top Performing Cars
$top_cars = $db->query("
    SELECT c.brand, c.model, c.plate_number, 
           COUNT(r.id) as rental_count,
           COALESCE(SUM(r.total_amount), 0) as total_revenue
    FROM cars c
    LEFT JOIN rentals r ON c.id = r.car_id 
    AND DATE(r.created_at) BETWEEN '$start_date' AND '$end_date'
    AND r.status IN ('completed', 'in_progress')
    GROUP BY c.id
    ORDER BY total_revenue DESC
    LIMIT 5
");

// Monthly Revenue Data
$monthly_data = [];
for ($i = 11; $i >= 0; $i--) {
    $month = date('Y-m', strtotime("-$i months"));
    $result = $db->query("
        SELECT COALESCE(SUM(total_amount), 0) as revenue 
        FROM rentals 
        WHERE DATE_FORMAT(created_at, '%Y-%m') = '$month'
        AND status IN ('completed', 'in_progress')
    ");
    $monthly_data[$month] = $result->fetch_assoc()['revenue'];
}

// Revenue by Car Type
$revenue_by_car = $db->query("
    SELECT c.brand, COALESCE(SUM(r.total_amount), 0) as revenue
    FROM cars c
    LEFT JOIN rentals r ON c.id = r.car_id 
    AND DATE(r.created_at) BETWEEN '$start_date' AND '$end_date'
    AND r.status IN ('completed', 'in_progress')
    GROUP BY c.brand
    ORDER BY revenue DESC
");

// Recent Transactions
$recent_transactions = $db->query("
    SELECT r.*, c.brand, c.model, 
           CONCAT(cust.first_name, ' ', cust.last_name) as customer_name
    FROM rentals r
    LEFT JOIN cars c ON r.car_id = c.id
    LEFT JOIN customers cust ON r.customer_id = cust.id
    WHERE DATE(r.created_at) BETWEEN '$start_date' AND '$end_date'
    AND r.status IN ('completed', 'in_progress')
    ORDER BY r.created_at DESC
    LIMIT 10
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sales Dashboard | <?php echo SITE_NAME; ?></title>
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <!-- DataTables -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .sales-card {
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            color: white;
            transition: transform 0.3s;
        }
        
        .sales-card:hover {
            transform: translateY(-5px);
        }
        
        .sales-card.revenue { background: linear-gradient(135deg, #1e3a8a, #3b82f6); }
        .sales-card.rentals { background: linear-gradient(135deg, #059669, #10b981); }
        .sales-card.average { background: linear-gradient(135deg, #d97706, #f59e0b); }
        .sales-card.profit { background: linear-gradient(135deg, #dc2626, #ef4444); }
        
        .stat-icon {
            font-size: 40px;
            opacity: 0.8;
        }
        
        .stat-value {
            font-size: 28px;
            font-weight: bold;
            margin: 10px 0;
        }
        
        .stat-label {
            font-size: 14px;
            opacity: 0.9;
        }
        
        .chart-container {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        
        .top-car-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 0;
            border-bottom: 1px solid #f1f1f1;
        }
        
        .top-car-item:last-child {
            border-bottom: none;
        }
        
        .car-rank {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: #3b82f6;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }
        
        .rank-1 { background: linear-gradient(135deg, #f59e0b, #d97706); }
        .rank-2 { background: linear-gradient(135deg, #6b7280, #4b5563); }
        .rank-3 { background: linear-gradient(135deg, #92400e, #78350f); }
        
        .filter-buttons .btn {
            margin-right: 5px;
            margin-bottom: 5px;
        }
        
        .date-range-picker {
            background: white;
            border-radius: 8px;
            padding: 15px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        
        .transaction-item {
            padding: 10px;
            border-left: 4px solid #3b82f6;
            margin-bottom: 10px;
            background: #f8f9fa;
            border-radius: 0 5px 5px 0;
        }
        
        .transaction-item:hover {
            background: #e9ecef;
        }
        
        .export-buttons .btn {
            margin-right: 5px;
            margin-bottom: 5px;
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
                    <h1 class="h2"><i class="fas fa-chart-line"></i> Sales Dashboard</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <div class="export-buttons">
                            <button class="btn btn-success" onclick="exportToExcel()">
                                <i class="fas fa-file-excel"></i> Export Excel
                            </button>
                            <button class="btn btn-danger" onclick="exportToPDF()">
                                <i class="fas fa-file-pdf"></i> Export PDF
                            </button>
                            <button class="btn btn-primary" onclick="printReport()">
                                <i class="fas fa-print"></i> Print
                            </button>
                        </div>
                    </div>
                </div>
                
                <!-- Date Range Filter -->
                <div class="date-range-picker mb-4">
                    <form method="GET" action="" class="row g-3">
                        <div class="col-md-3">
                            <label for="start_date" class="form-label">Start Date</label>
                            <input type="date" class="form-control" id="start_date" name="start_date" value="<?php echo $start_date; ?>">
                        </div>
                        <div class="col-md-3">
                            <label for="end_date" class="form-label">End Date</label>
                            <input type="date" class="form-control" id="end_date" name="end_date" value="<?php echo $end_date; ?>">
                        </div>
                        <div class="col-md-3">
                            <label for="filter_type" class="form-label">View By</label>
                            <select class="form-select" id="filter_type" name="filter_type">
                                <option value="daily" <?php echo $filter_type == 'daily' ? 'selected' : ''; ?>>Daily</option>
                                <option value="weekly" <?php echo $filter_type == 'weekly' ? 'selected' : ''; ?>>Weekly</option>
                                <option value="monthly" <?php echo $filter_type == 'monthly' ? 'selected' : ''; ?>>Monthly</option>
                                <option value="yearly" <?php echo $filter_type == 'yearly' ? 'selected' : ''; ?>>Yearly</option>
                            </select>
                        </div>
                        <div class="col-md-3 d-flex align-items-end">
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fas fa-filter"></i> Apply Filter
                            </button>
                        </div>
                    </form>
                    
                    <!-- Quick Filter Buttons -->
                    <div class="filter-buttons mt-3">
                        <a href="?start_date=<?php echo date('Y-m-d'); ?>&end_date=<?php echo date('Y-m-d'); ?>&filter_type=daily" 
                           class="btn btn-sm btn-outline-primary">Today</a>
                        <a href="?start_date=<?php echo date('Y-m-d', strtotime('-7 days')); ?>&end_date=<?php echo date('Y-m-d'); ?>&filter_type=weekly" 
                           class="btn btn-sm btn-outline-primary">Last 7 Days</a>
                        <a href="?start_date=<?php echo date('Y-m-01'); ?>&end_date=<?php echo date('Y-m-d'); ?>&filter_type=monthly" 
                           class="btn btn-sm btn-outline-primary">This Month</a>
                        <a href="?start_date=<?php echo date('Y-01-01'); ?>&end_date=<?php echo date('Y-12-31'); ?>&filter_type=yearly" 
                           class="btn btn-sm btn-outline-primary">This Year</a>
                    </div>
                </div>
                
                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-xl-3 col-md-6">
                        <div class="sales-card revenue">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <div class="stat-label">Total Revenue</div>
                                    <div class="stat-value"><?php echo formatCurrency($stats['total_revenue']); ?></div>
                                    <div class="stat-label">
                                        <?php echo date('M d, Y', strtotime($start_date)); ?> - 
                                        <?php echo date('M d, Y', strtotime($end_date)); ?>
                                    </div>
                                </div>
                                <div class="stat-icon">
                                    <i class="fas fa-money-bill-wave"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-xl-3 col-md-6">
                        <div class="sales-card rentals">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <div class="stat-label">Total Rentals</div>
                                    <div class="stat-value"><?php echo $stats['total_rentals']; ?></div>
                                    <div class="stat-label">Completed Rentals</div>
                                </div>
                                <div class="stat-icon">
                                    <i class="fas fa-car"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-xl-3 col-md-6">
                        <div class="sales-card average">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <div class="stat-label">Average Rental Value</div>
                                    <div class="stat-value"><?php echo formatCurrency($stats['avg_rental_value']); ?></div>
                                    <div class="stat-label">Per Rental</div>
                                </div>
                                <div class="stat-icon">
                                    <i class="fas fa-chart-bar"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-xl-3 col-md-6">
                        <div class="sales-card profit">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <div class="stat-label">Profit Margin</div>
                                    <div class="stat-value">65%</div>
                                    <div class="stat-label">Estimated</div>
                                </div>
                                <div class="stat-icon">
                                    <i class="fas fa-chart-pie"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Charts Row -->
                <div class="row mb-4">
                    <div class="col-lg-8">
                        <div class="chart-container">
                            <h5><i class="fas fa-chart-bar"></i> Monthly Revenue</h5>
                            <canvas id="revenueChart" height="150"></canvas>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="chart-container">
                            <h5><i class="fas fa-chart-pie"></i> Revenue by Car Type</h5>
                            <canvas id="carTypeChart" height="150"></canvas>
                        </div>
                    </div>
                </div>
                
                <!-- Top Performing Cars & Recent Transactions -->
                <div class="row">
                    <!-- Top Performing Cars -->
                    <div class="col-lg-6">
                        <div class="card shadow">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0"><i class="fas fa-trophy"></i> Top Performing Cars</h5>
                            </div>
                            <div class="card-body">
                                <?php if ($top_cars->num_rows > 0): ?>
                                <div class="top-cars-list">
                                    <?php $rank = 1; ?>
                                    <?php while ($car = $top_cars->fetch_assoc()): ?>
                                    <div class="top-car-item">
                                        <div class="d-flex align-items-center">
                                            <div class="car-rank rank-<?php echo $rank; ?>">
                                                <?php echo $rank; ?>
                                            </div>
                                            <div class="ms-3">
                                                <h6 class="mb-1"><?php echo $car['brand'] . ' ' . $car['model']; ?></h6>
                                                <small class="text-muted"><?php echo $car['plate_number']; ?></small>
                                            </div>
                                        </div>
                                        <div class="text-end">
                                            <div class="text-success fw-bold">
                                                <?php echo formatCurrency($car['total_revenue']); ?>
                                            </div>
                                            <small class="text-muted"><?php echo $car['rental_count']; ?> rentals</small>
                                        </div>
                                    </div>
                                    <?php $rank++; ?>
                                    <?php endwhile; ?>
                                </div>
                                <?php else: ?>
                                <p class="text-muted text-center py-4">No rental data available</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Recent Transactions -->
                    <div class="col-lg-6">
                        <div class="card shadow">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0"><i class="fas fa-exchange-alt"></i> Recent Transactions</h5>
                            </div>
                            <div class="card-body">
                                <?php if ($recent_transactions->num_rows > 0): ?>
                                <div class="transactions-list">
                                    <?php while ($transaction = $recent_transactions->fetch_assoc()): ?>
                                    <div class="transaction-item">
                                        <div class="d-flex justify-content-between align-items-start">
                                            <div>
                                                <h6 class="mb-1"><?php echo $transaction['brand'] . ' ' . $transaction['model']; ?></h6>
                                                <p class="mb-0"><?php echo $transaction['customer_name']; ?></p>
                                                <small class="text-muted">
                                                    <?php echo date('M d, Y', strtotime($transaction['created_at'])); ?>
                                                </small>
                                            </div>
                                            <div class="text-end">
                                                <div class="text-success fw-bold">
                                                    <?php echo formatCurrency($transaction['total_amount']); ?>
                                                </div>
                                                <span class="badge bg-<?php 
                                                    echo $transaction['status'] == 'completed' ? 'success' : 'info';
                                                ?>">
                                                    <?php echo ucfirst($transaction['status']); ?>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endwhile; ?>
                                </div>
                                <?php else: ?>
                                <p class="text-muted text-center py-4">No transactions available</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Detailed Report -->
                <div class="card shadow mt-4">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0"><i class="fas fa-file-alt"></i> Detailed Sales Report</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table id="salesTable" class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Rental ID</th>
                                        <th>Customer</th>
                                        <th>Car</th>
                                        <th>Dates</th>
                                        <th>Duration</th>
                                        <th>Rate</th>
                                        <th>Additional</th>
                                        <th>Discount</th>
                                        <th>Total</th>
                                        <th>Status</th>
                                        <th>Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php 
                                    $detailed_report = $db->query("
                                        SELECT r.*, c.brand, c.model, 
                                               CONCAT(cust.first_name, ' ', cust.last_name) as customer_name
                                        FROM rentals r
                                        LEFT JOIN cars c ON r.car_id = c.id
                                        LEFT JOIN customers cust ON r.customer_id = cust.id
                                        WHERE DATE(r.created_at) BETWEEN '$start_date' AND '$end_date'
                                        ORDER BY r.created_at DESC
                                    ");
                                    
                                    while ($rental = $detailed_report->fetch_assoc()):
                                        $start = new DateTime($rental['start_date']);
                                        $end = new DateTime($rental['end_date']);
                                        $duration = $start->diff($end)->days;
                                    ?>
                                    <tr>
                                        <td>#<?php echo str_pad($rental['id'], 5, '0', STR_PAD_LEFT); ?></td>
                                        <td><?php echo $rental['customer_name']; ?></td>
                                        <td><?php echo $rental['brand'] . ' ' . $rental['model']; ?></td>
                                        <td>
                                            <?php echo date('M d', strtotime($rental['start_date'])); ?> - 
                                            <?php echo date('M d', strtotime($rental['end_date'])); ?>
                                        </td>
                                        <td><?php echo $duration; ?> day(s)</td>
                                        <td><?php echo formatCurrency($rental['rate']); ?></td>
                                        <td><?php echo formatCurrency($rental['additional_fees']); ?></td>
                                        <td><?php echo formatCurrency($rental['discount']); ?></td>
                                        <td class="fw-bold"><?php echo formatCurrency($rental['total_amount']); ?></td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                echo $rental['status'] == 'completed' ? 'success' : 
                                                     ($rental['status'] == 'in_progress' ? 'info' : 
                                                     ($rental['status'] == 'confirmed' ? 'primary' : 
                                                     ($rental['status'] == 'pending' ? 'warning' : 'danger')));
                                            ?>">
                                                <?php echo ucfirst($rental['status']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo date('M d, Y', strtotime($rental['created_at'])); ?></td>
                                    </tr>
                                    <?php endwhile; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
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
    <!-- Custom JS -->
    <script src="../assets/js/main.js"></script>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Initialize DataTable
            $('#salesTable').DataTable({
                pageLength: 10,
                order: [[0, 'desc']],
                dom: 'Bfrtip',
                buttons: [
                    'copy', 'csv', 'excel', 'pdf', 'print'
                ]
            });
            
            // Revenue Chart
            const revenueCtx = document.getElementById('revenueChart').getContext('2d');
            const revenueChart = new Chart(revenueCtx, {
                type: 'bar',
                data: {
                    labels: <?php echo json_encode(array_map(function($month) {
                        return date('M Y', strtotime($month . '-01'));
                    }, array_keys($monthly_data))); ?>,
                    datasets: [{
                        label: 'Revenue (₱)',
                        data: <?php echo json_encode(array_values($monthly_data)); ?>,
                        backgroundColor: 'rgba(59, 130, 246, 0.7)',
                        borderColor: 'rgba(59, 130, 246, 1)',
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            position: 'top',
                        }
                    },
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
            
            // Car Type Chart
            const carTypeCtx = document.getElementById('carTypeChart').getContext('2d');
            const carTypeChart = new Chart(carTypeCtx, {
                type: 'doughnut',
                data: {
                    labels: <?php
                        $labels = [];
                        $data = [];
                        while ($row = $revenue_by_car->fetch_assoc()) {
                            $labels[] = $row['brand'];
                            $data[] = $row['revenue'];
                        }
                        echo json_encode($labels);
                    ?>,
                    datasets: [{
                        data: <?php echo json_encode($data); ?>,
                        backgroundColor: [
                            '#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6',
                            '#06b6d4', '#84cc16', '#f97316', '#ec4899', '#64748b'
                        ]
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            position: 'right',
                        }
                    }
                }
            });
        });
        
        function exportToExcel() {
            // Get table data
            const table = document.getElementById('salesTable');
            const html = table.outerHTML;
            
            // Create download link
            const blob = new Blob([html], { type: 'application/vnd.ms-excel' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = `sales-report-${new Date().toISOString().split('T')[0]}.xls`;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);
        }
        
        function exportToPDF() {
            // Use window.print for PDF generation
            window.print();
        }
        
        function printReport() {
            // Create print-friendly version
            const printContent = document.querySelector('main').innerHTML;
            const originalContent = document.body.innerHTML;
            
            document.body.innerHTML = `
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Sales Report - <?php echo SITE_NAME; ?></title>
                    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
                    <style>
                        @media print {
                            body { padding: 20px; }
                            .no-print, .btn, .filter-buttons, .export-buttons { display: none !important; }
                            .card { border: 1px solid #dee2e6 !important; box-shadow: none !important; }
                            .sales-card { color: black !important; background: white !important; border: 1px solid #dee2e6 !important; }
                        }
                        .print-header {
                            text-align: center;
                            margin-bottom: 30px;
                            border-bottom: 2px solid #000;
                            padding-bottom: 20px;
                        }
                        .print-date {
                            text-align: right;
                            margin-bottom: 20px;
                        }
                    </style>
                </head>
                <body>
                    <div class="print-header">
                        <h2><?php echo SITE_NAME; ?></h2>
                        <h4>Sales Report</h4>
                        <p>
                            Period: <?php echo date('M d, Y', strtotime($start_date)); ?> - 
                            <?php echo date('M d, Y', strtotime($end_date)); ?>
                        </p>
                    </div>
                    <div class="print-date">
                        Generated: <?php echo date('F d, Y H:i:s'); ?>
                    </div>
                    ${printContent}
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
            location.reload();
        }
    </script>
</body>
</html>