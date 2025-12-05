<?php
$current_page = basename($_SERVER['PHP_SELF']);
if (isset($_GET['module'])) {
    $current_page = $_GET['module'];
}
?>
<nav id="sidebar" class="col-md-3 col-lg-2 d-md-block bg-light sidebar">
    <div class="position-sticky pt-3">
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link <?php echo ($page == 'dashboard') ? 'active' : ''; ?>" href="dashboard.php">
                    <i class="fas fa-tachometer-alt"></i>
                    Dashboard
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo ($page == 'admin-profile') ? 'active' : ''; ?>" href="modules/admin-profile.php">
                    <i class="fas fa-user-cog"></i>
                    Admin Profile
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo ($page == 'car-list') ? 'active' : ''; ?>" href="modules/car-list.php">
                    <i class="fas fa-car"></i>
                    Car List
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo ($page == 'calendar') ? 'active' : ''; ?>" href="modules/calendar.php">
                    <i class="fas fa-calendar-alt"></i>
                    Calendar
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo ($page == 'rent-list') ? 'active' : ''; ?>" href="modules/rent-list.php">
                    <i class="fas fa-list"></i>
                    Rent List
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo ($page == 'sales') ? 'active' : ''; ?>" href="modules/sales.php">
                    <i class="fas fa-chart-line"></i>
                    Total Rent (Sales)
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo ($page == 'reports') ? 'active' : ''; ?>" href="modules/reports.php">
                    <i class="fas fa-file-alt"></i>
                    Summary Reports
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link <?php echo ($page == 'trail') ? 'active' : ''; ?>" href="modules/trail.php">
                    <i class="fas fa-history"></i>
                    Action Trail
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link text-danger" href="logout.php">
                    <i class="fas fa-sign-out-alt"></i>
                    Logout
                </a>
            </li>
        </ul>
        
        <hr>
        
        <div class="px-3 py-2">
            <small class="text-muted">Quick Actions</small>
            <div class="d-grid gap-2 mt-2">
                <a href="modules/car-list.php?action=add" class="btn btn-sm btn-primary">
                    <i class="fas fa-plus"></i> Add New Car
                </a>
                <a href="modules/rent-list.php?action=new" class="btn btn-sm btn-success">
                    <i class="fas fa-plus"></i> New Rental
                </a>
                <a href="modules/calendar.php" class="btn btn-sm btn-info">
                    <i class="fas fa-calendar-check"></i> View Calendar
                </a>
            </div>
        </div>
    </div>
</nav>