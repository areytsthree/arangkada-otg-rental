<?php
require_once '../config/constants.php';
require_once '../config/functions.php';

if (!isLoggedIn() || !isAdmin()) {
    redirect('../login.php');
}

$page = 'trail';

// Filters
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-d', strtotime('-30 days'));
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
$user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : '';
$module = isset($_GET['module']) ? $_GET['module'] : '';
$action = isset($_GET['action']) ? $_GET['action'] : '';
$ip_address = isset($_GET['ip_address']) ? $_GET['ip_address'] : '';

// Build query
$where = "1=1";
if ($start_date) $where .= " AND DATE(a.created_at) >= '$start_date'";
if ($end_date) $where .= " AND DATE(a.created_at) <= '$end_date'";
if ($user_id) $where .= " AND a.user_id = $user_id";
if ($module) $where .= " AND a.module = '$module'";
if ($action) $where .= " AND a.action LIKE '%$action%'";
if ($ip_address) $where .= " AND a.ip_address LIKE '%$ip_address%'";

// Get total count
$count_query = "SELECT COUNT(*) as total FROM action_trail a WHERE $where";
$count_result = $db->query($count_query);
$total_count = $count_result->fetch_assoc()['total'];

// Pagination
$per_page = 50;
$page_num = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$offset = ($page_num - 1) * $per_page;
$total_pages = ceil($total_count / $per_page);

// Get trail data
$query = "
    SELECT a.*, 
           CONCAT(u.first_name, ' ', u.last_name) as user_name,
           u.email as user_email
    FROM action_trail a
    LEFT JOIN users u ON a.user_id = u.id
    WHERE $where
    ORDER BY a.created_at DESC
    LIMIT $offset, $per_page
";

$trail_result = $db->query($query);

// Get unique modules for filter
$modules_query = "SELECT DISTINCT module FROM action_trail WHERE module IS NOT NULL ORDER BY module";
$modules_result = $db->query($modules_query);

// Get users for filter
$users_query = "SELECT id, CONCAT(first_name, ' ', last_name) as name FROM users ORDER BY first_name";
$users_result = $db->query($users_query);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Action Trail | <?php echo SITE_NAME; ?></title>
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- DataTables -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/custom.css">
    <style>
        .trail-container {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .trail-item {
            border-left: 3px solid #3b82f6;
            margin-bottom: 15px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 0 5px 5px 0;
            transition: all 0.3s;
        }
        
        .trail-item:hover {
            background: #e9ecef;
            transform: translateX(5px);
        }
        
        .trail-time {
            font-size: 12px;
            color: #6c757d;
        }
        
        .trail-action {
            font-weight: 500;
            margin-bottom: 5px;
        }
        
        .trail-user {
            color: #1e3a8a;
            font-weight: 500;
        }
        
        .trail-module {
            display: inline-block;
            padding: 2px 8px;
            background: #3b82f6;
            color: white;
            border-radius: 3px;
            font-size: 12px;
            margin-right: 5px;
        }
        
        .filter-section {
            background: white;
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        
        .stats-card {
            text-align: center;
            padding: 20px;
            border-radius: 8px;
            color: white;
            margin-bottom: 20px;
        }
        
        .stats-value {
            font-size: 24px;
            font-weight: bold;
            margin-bottom: 5px;
        }
        
        .stats-label {
            font-size: 14px;
            opacity: 0.9;
        }
        
        .export-buttons {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        
        .pagination-container {
            display: flex;
            justify-content: center;
            margin-top: 20px;
        }
        
        .activity-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #3b82f6;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
        }
        
        .search-highlight {
            background-color: #fff3cd;
            padding: 2px 4px;
            border-radius: 3px;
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
                    <h1 class="h2"><i class="fas fa-history"></i> Action Trail</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <div class="export-buttons">
                            <button class="btn btn-success" onclick="exportTrail('csv')">
                                <i class="fas fa-file-csv"></i> CSV
                            </button>
                            <button class="btn btn-danger" onclick="exportTrail('pdf')">
                                <i class="fas fa-file-pdf"></i> PDF
                            </button>
                            <button class="btn btn-warning" onclick="clearOldLogs()">
                                <i class="fas fa-trash"></i> Clear Old Logs
                            </button>
                        </div>
                    </div>
                </div>
                
                <!-- Statistics -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="stats-card" style="background: linear-gradient(135deg, #3b82f6, #1e40af);">
                            <div class="stats-value"><?php echo $total_count; ?></div>
                            <div class="stats-label">Total Actions</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stats-card" style="background: linear-gradient(135deg, #10b981, #059669);">
                            <div class="stats-value">
                                <?php 
                                $today_count = $db->query("SELECT COUNT(*) as count FROM action_trail WHERE DATE(created_at) = CURDATE()")->fetch_assoc()['count'];
                                echo $today_count;
                                ?>
                            </div>
                            <div class="stats-label">Today's Actions</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stats-card" style="background: linear-gradient(135deg, #f59e0b, #d97706);">
                            <div class="stats-value">
                                <?php 
                                $users_count = $db->query("SELECT COUNT(DISTINCT user_id) as count FROM action_trail WHERE user_id IS NOT NULL")->fetch_assoc()['count'];
                                echo $users_count;
                                ?>
                            </div>
                            <div class="stats-label">Active Users</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stats-card" style="background: linear-gradient(135deg, #8b5cf6, #7c3aed);">
                            <div class="stats-value">
                                <?php 
                                $modules_count = $db->query("SELECT COUNT(DISTINCT module) as count FROM action_trail WHERE module IS NOT NULL")->fetch_assoc()['count'];
                                echo $modules_count;
                                ?>
                            </div>
                            <div class="stats-label">Modules</div>
                        </div>
                    </div>
                </div>
                
                <!-- Filters -->
                <div class="filter-section">
                    <form method="GET" action="" id="trailFilterForm">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label for="start_date" class="form-label">Start Date</label>
                                <input type="date" class="form-control" id="start_date" name="start_date" 
                                       value="<?php echo $start_date; ?>">
                            </div>
                            <div class="col-md-3">
                                <label for="end_date" class="form-label">End Date</label>
                                <input type="date" class="form-control" id="end_date" name="end_date" 
                                       value="<?php echo $end_date; ?>">
                            </div>
                            <div class="col-md-3">
                                <label for="user_id" class="form-label">User</label>
                                <select class="form-select" id="user_id" name="user_id">
                                    <option value="">All Users</option>
                                    <?php while ($user = $users_result->fetch_assoc()): ?>
                                    <option value="<?php echo $user['id']; ?>" <?php echo $user_id == $user['id'] ? 'selected' : ''; ?>>
                                        <?php echo $user['name']; ?>
                                    </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label for="module" class="form-label">Module</label>
                                <select class="form-select" id="module" name="module">
                                    <option value="">All Modules</option>
                                    <?php while ($module_row = $modules_result->fetch_assoc()): ?>
                                    <option value="<?php echo $module_row['module']; ?>" <?php echo $module == $module_row['module'] ? 'selected' : ''; ?>>
                                        <?php echo $module_row['module']; ?>
                                    </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label for="action" class="form-label">Action Contains</label>
                                <input type="text" class="form-control" id="action" name="action" 
                                       value="<?php echo htmlspecialchars($action); ?>" 
                                       placeholder="Search in actions...">
                            </div>
                            <div class="col-md-4">
                                <label for="ip_address" class="form-label">IP Address</label>
                                <input type="text" class="form-control" id="ip_address" name="ip_address" 
                                       value="<?php echo htmlspecialchars($ip_address); ?>" 
                                       placeholder="Filter by IP...">
                            </div>
                            <div class="col-md-4 d-flex align-items-end">
                                <div class="btn-group w-100">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-filter"></i> Filter
                                    </button>
                                    <button type="button" class="btn btn-secondary" onclick="resetFilters()">
                                        <i class="fas fa-redo"></i> Reset
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
                
                <!-- Action Trail -->
                <div class="trail-container">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <h4 class="mb-0">Activity Log</h4>
                        <div class="text-muted">
                            Showing <?php echo $offset + 1; ?> - <?php echo min($offset + $per_page, $total_count); ?> of <?php echo $total_count; ?> actions
                        </div>
                    </div>
                    
                    <?php if ($trail_result->num_rows > 0): ?>
                    <div class="trail-list">
                        <?php while ($log = $trail_result->fetch_assoc()): ?>
                        <div class="trail-item">
                            <div class="d-flex">
                                <div class="activity-icon">
                                    <?php
                                    $icon = 'fa-history';
                                    if (strpos($log['action'], 'login') !== false) $icon = 'fa-sign-in-alt';
                                    elseif (strpos($log['action'], 'logout') !== false) $icon = 'fa-sign-out-alt';
                                    elseif (strpos($log['action'], 'add') !== false || strpos($log['action'], 'create') !== false) $icon = 'fa-plus-circle';
                                    elseif (strpos($log['action'], 'edit') !== false || strpos($log['action'], 'update') !== false) $icon = 'fa-edit';
                                    elseif (strpos($log['action'], 'delete') !== false || strpos($log['action'], 'remove') !== false) $icon = 'fa-trash';
                                    elseif (strpos($log['action'], 'view') !== false) $icon = 'fa-eye';
                                    elseif (strpos($log['action'], 'print') !== false) $icon = 'fa-print';
                                    elseif (strpos($log['action'], 'export') !== false) $icon = 'fa-download';
                                    elseif (strpos($log['action'], 'payment') !== false) $icon = 'fa-money-bill-wave';
                                    elseif (strpos($log['action'], 'rental') !== false) $icon = 'fa-car';
                                    ?>
                                    <i class="fas <?php echo $icon; ?>"></i>
                                </div>
                                <div class="flex-grow-1">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <div class="trail-action">
                                                <?php echo highlightSearch($log['action'], $action); ?>
                                            </div>
                                            <?php if ($log['module']): ?>
                                            <span class="trail-module"><?php echo $log['module']; ?></span>
                                            <?php endif; ?>
                                            <?php if ($log['record_id']): ?>
                                            <span class="badge bg-secondary">ID: <?php echo $log['record_id']; ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="text-end">
                                            <div class="trail-time">
                                                <?php echo date('M d, Y H:i:s', strtotime($log['created_at'])); ?>
                                            </div>
                                            <?php if ($log['ip_address']): ?>
                                            <small class="text-muted"><?php echo $log['ip_address']; ?></small>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="mt-2">
                                        <?php if ($log['user_name']): ?>
                                        <span class="trail-user">
                                            <i class="fas fa-user"></i> <?php echo $log['user_name']; ?>
                                        </span>
                                        <?php else: ?>
                                        <span class="text-muted">System</span>
                                        <?php endif; ?>
                                        
                                        <?php if ($log['user_agent']): ?>
                                        <span class="text-muted ms-3">
                                            <i class="fas fa-desktop"></i> 
                                            <?php echo getBrowserInfo($log['user_agent']); ?>
                                        </span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endwhile; ?>
                    </div>
                    
                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                    <div class="pagination-container">
                        <nav>
                            <ul class="pagination">
                                <?php if ($page_num > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?<?php echo buildQueryString(['page' => $page_num - 1]); ?>">
                                        <i class="fas fa-chevron-left"></i>
                                    </a>
                                </li>
                                <?php endif; ?>
                                
                                <?php for ($i = max(1, $page_num - 2); $i <= min($total_pages, $page_num + 2); $i++): ?>
                                <li class="page-item <?php echo $i == $page_num ? 'active' : ''; ?>">
                                    <a class="page-link" href="?<?php echo buildQueryString(['page' => $i]); ?>">
                                        <?php echo $i; ?>
                                    </a>
                                </li>
                                <?php endfor; ?>
                                
                                <?php if ($page_num < $total_pages): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?<?php echo buildQueryString(['page' => $page_num + 1]); ?>">
                                        <i class="fas fa-chevron-right"></i>
                                    </a>
                                </li>
                                <?php endif; ?>
                            </ul>
                        </nav>
                    </div>
                    <?php endif; ?>
                    
                    <?php else: ?>
                    <div class="text-center py-5">
                        <i class="fas fa-history fa-3x text-muted mb-3"></i>
                        <h4>No activity found</h4>
                        <p class="text-muted">Try adjusting your filters</p>
                    </div>
                    <?php endif; ?>
                </div>
                
                <!-- Module Statistics -->
                <div class="card mt-4">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-chart-pie"></i> Module Statistics</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-8">
                                <canvas id="moduleChart" height="200"></canvas>
                            </div>
                            <div class="col-md-4">
                                <div class="table-responsive">
                                    <table class="table table-sm">
                                        <thead>
                                            <tr>
                                                <th>Module</th>
                                                <th class="text-end">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php
                                            $module_stats = $db->query("
                                                SELECT module, COUNT(*) as count 
                                                FROM action_trail 
                                                WHERE module IS NOT NULL 
                                                AND DATE(created_at) BETWEEN '$start_date' AND '$end_date'
                                                GROUP BY module 
                                                ORDER BY count DESC
                                            ");
                                            while ($stat = $module_stats->fetch_assoc()):
                                            ?>
                                            <tr>
                                                <td><?php echo $stat['module']; ?></td>
                                                <td class="text-end"><?php echo $stat['count']; ?></td>
                                            </tr>
                                            <?php endwhile; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Clear Logs Modal -->
    <div class="modal fade" id="clearLogsModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-warning">
                    <h5 class="modal-title"><i class="fas fa-trash"></i> Clear Old Logs</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle"></i>
                        This action will permanently delete old activity logs.
                    </div>
                    <p>Select how many days of logs to keep:</p>
                    <select class="form-select" id="keepDays">
                        <option value="30">Keep last 30 days</option>
                        <option value="60">Keep last 60 days</option>
                        <option value="90">Keep last 90 days</option>
                        <option value="180">Keep last 180 days</option>
                        <option value="365">Keep last 365 days</option>
                        <option value="0">Delete all logs</option>
                    </select>
                    <div class="mt-3">
                        <p class="text-muted" id="deleteCount">Approximately 0 logs will be deleted.</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-warning" id="confirmClearLogs">
                        <i class="fas fa-trash"></i> Clear Logs
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <!-- Custom JS -->
    <script src="../assets/js/main.js"></script>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Initialize module chart
            initializeModuleChart();
            
            // Update delete count
            updateDeleteCount(30);
            
            // Watch keep days select
            document.getElementById('keepDays').addEventListener('change', function() {
                updateDeleteCount(this.value);
            });
        });
        
        function initializeModuleChart() {
            const ctx = document.getElementById('moduleChart').getContext('2d');
            
            // Get module data from table
            const modules = [];
            const counts = [];
            const colors = [
                '#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6',
                '#06b6d4', '#84cc16', '#f97316', '#ec4899', '#64748b'
            ];
            
            document.querySelectorAll('table tbody tr').forEach((row, index) => {
                const cells = row.querySelectorAll('td');
                if (cells.length >= 2) {
                    modules.push(cells[0].textContent);
                    counts.push(parseInt(cells[1].textContent));
                }
            });
            
            if (modules.length > 0) {
                new Chart(ctx, {
                    type: 'doughnut',
                    data: {
                        labels: modules,
                        datasets: [{
                            data: counts,
                            backgroundColor: colors.slice(0, modules.length)
                        }]
                    },
                    options: {
                        responsive: true,
                        plugins: {
                            legend: {
                                position: 'bottom',
                                labels: {
                                    boxWidth: 12,
                                    padding: 20
                                }
                            }
                        }
                    }
                });
            }
        }
        
        function exportTrail(format) {
            const params = new URLSearchParams(window.location.search);
            params.set('export', format);
            
            window.location.href = `ajax/export-trail.php?${params.toString()}`;
        }
        
        function clearOldLogs() {
            const modal = new bootstrap.Modal(document.getElementById('clearLogsModal'));
            modal.show();
        }
        
        function updateDeleteCount(days) {
            // This would typically be an AJAX call to get actual count
            // For now, we'll estimate
            const estimate = days == 0 ? 'All' : 'Old';
            document.getElementById('deleteCount').textContent = 
                `Approximately ${estimate} logs older than ${days} days will be deleted.`;
        }
        
        function resetFilters() {
            window.location.href = 'trail.php';
        }
        
        // Handle clear logs confirmation
        document.getElementById('confirmClearLogs').addEventListener('click', function() {
            const days = document.getElementById('keepDays').value;
            
            if (confirm(`Are you sure you want to delete logs older than ${days} days? This cannot be undone.`)) {
                fetch('ajax/clear-logs.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({ days: days })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert(`Successfully deleted ${data.deleted} logs.`);
                        window.location.reload();
                    } else {
                        alert('Error: ' + data.message);
                    }
                })
                .catch(error => {
                    alert('Error clearing logs');
                    console.error(error);
                });
            }
        });
    </script>
</body>
</html>

<?php
function highlightSearch($text, $search) {
    if (empty($search)) return htmlspecialchars($text);
    
    $pattern = '/' . preg_quote($search, '/') . '/i';
    return preg_replace($pattern, '<span class="search-highlight">$0</span>', htmlspecialchars($text));
}

function getBrowserInfo($user_agent) {
    if (strpos($user_agent, 'Firefox') !== false) return 'Firefox';
    if (strpos($user_agent, 'Chrome') !== false) return 'Chrome';
    if (strpos($user_agent, 'Safari') !== false) return 'Safari';
    if (strpos($user_agent, 'Edge') !== false) return 'Edge';
    if (strpos($user_agent, 'MSIE') !== false || strpos($user_agent, 'Trident') !== false) return 'Internet Explorer';
    if (strpos($user_agent, 'Opera') !== false) return 'Opera';
    return 'Unknown';
}

function buildQueryString($updates = []) {
    $params = $_GET;
    foreach ($updates as $key => $value) {
        $params[$key] = $value;
    }
    return http_build_query($params);
}
?>