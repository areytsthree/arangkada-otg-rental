<?php
// Only include footer if it's a full page (not AJAX request)
if (!isset($_SERVER['HTTP_X_REQUESTED_WITH']) || strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) != 'xmlhttprequest'):
?>
<footer class="footer mt-auto py-3 bg-light border-top">
    <div class="container-fluid">
        <div class="row">
            <div class="col-md-6">
                <span class="text-muted">
                    &copy; <?php echo date('Y'); ?> <?php echo SITE_NAME; ?>. All rights reserved.
                </span>
            </div>
            <div class="col-md-6 text-end">
                <span class="text-muted">
                    Version 1.0.0 | 
                    <a href="#" class="text-decoration-none" data-bs-toggle="modal" data-bs-target="#systemInfoModal">
                        <i class="fas fa-info-circle"></i> System Info
                    </a>
                </span>
            </div>
        </div>
    </div>
</footer>

<!-- System Info Modal -->
<div class="modal fade" id="systemInfoModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-info-circle"></i> System Information</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <table class="table table-sm">
                    <tr>
                        <th>System Name:</th>
                        <td><?php echo SITE_NAME; ?></td>
                    </tr>
                    <tr>
                        <th>Version:</th>
                        <td>1.0.0</td>
                    </tr>
                    <tr>
                        <th>PHP Version:</th>
                        <td><?php echo phpversion(); ?></td>
                    </tr>
                    <tr>
                        <th>Database:</th>
                        <td>MySQL</td>
                    </tr>
                    <tr>
                        <th>Server Time:</th>
                        <td><?php echo date('Y-m-d H:i:s'); ?></td>
                    </tr>
                    <tr>
                        <th>User Timezone:</th>
                        <td>Asia/Manila (UTC+8)</td>
                    </tr>
                </table>
                <div class="alert alert-info mt-3">
                    <i class="fas fa-shield-alt"></i>
                    <strong>Security Status:</strong> All systems operational
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" onclick="window.location.href='modules/trail.php'">
                    <i class="fas fa-history"></i> View Activity Log
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Session Timeout Warning Modal -->
<div class="modal fade" id="sessionTimeoutModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-warning">
                <h5 class="modal-title"><i class="fas fa-clock"></i> Session Timeout Warning</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Your session will expire in <span id="timeoutCountdown">5:00</span> minutes due to inactivity.</p>
                <p>Would you like to stay logged in?</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" onclick="logout()">Logout</button>
                <button type="button" class="btn btn-primary" onclick="extendSession()">Stay Logged In</button>
            </div>
        </div>
    </div>
</div>

<!-- Loading Overlay -->
<div id="loadingOverlay" class="position-fixed top-0 start-0 w-100 h-100 bg-dark bg-opacity-50 d-none" style="z-index: 9999;">
    <div class="position-absolute top-50 start-50 translate-middle text-center">
        <div class="spinner-border text-primary" style="width: 3rem; height: 3rem;" role="status">
            <span class="visually-hidden">Loading...</span>
        </div>
        <p class="text-white mt-3" id="loadingMessage">Loading...</p>
    </div>
</div>

<script>
    // Global functions
    function showLoading(message = 'Loading...') {
        document.getElementById('loadingMessage').textContent = message;
        document.getElementById('loadingOverlay').classList.remove('d-none');
    }
    
    function hideLoading() {
        document.getElementById('loadingOverlay').classList.add('d-none');
    }
    
    function logout() {
        window.location.href = 'logout.php';
    }
    
    function extendSession() {
        fetch('ajax/extend-session.php')
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const modal = bootstrap.Modal.getInstance(document.getElementById('sessionTimeoutModal'));
                    modal.hide();
                }
            });
    }
    
    // Session timeout management
    let timeoutWarning;
    let timeoutLogout;
    
    function startSessionTimer() {
        // Clear existing timers
        clearTimeout(timeoutWarning);
        clearTimeout(timeoutLogout);
        
        // Set warning timer (25 minutes)
        timeoutWarning = setTimeout(() => {
            showSessionWarning();
        }, 25 * 60 * 1000);
        
        // Set logout timer (30 minutes)
        timeoutLogout = setTimeout(() => {
            window.location.href = 'logout.php?timeout=1';
        }, 30 * 60 * 1000);
    }
    
    function showSessionWarning() {
        let timeLeft = 5 * 60; // 5 minutes in seconds
        const countdownElement = document.getElementById('timeoutCountdown');
        
        // Update countdown every second
        const countdownInterval = setInterval(() => {
            const minutes = Math.floor(timeLeft / 60);
            const seconds = timeLeft % 60;
            countdownElement.textContent = `${minutes}:${seconds.toString().padStart(2, '0')}`;
            timeLeft--;
            
            if (timeLeft < 0) {
                clearInterval(countdownInterval);
            }
        }, 1000);
        
        // Show modal
        const modal = new bootstrap.Modal(document.getElementById('sessionTimeoutModal'));
        modal.show();
    }
    
    // Reset timer on user activity
    document.addEventListener('mousemove', startSessionTimer);
    document.addEventListener('keypress', startSessionTimer);
    document.addEventListener('click', startSessionTimer);
    
    // Start timer on page load
    startSessionTimer();
    
    // Handle browser tab visibility
    document.addEventListener('visibilitychange', function() {
        if (document.visibilityState === 'visible') {
            startSessionTimer();
        }
    });
    
    // Handle beforeunload
    window.addEventListener('beforeunload', function() {
        clearTimeout(timeoutWarning);
        clearTimeout(timeoutLogout);
    });
    
    // Initialize tooltips
    document.addEventListener('DOMContentLoaded', function() {
        const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
        tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl);
        });
    });
</script>
<?php endif; ?>