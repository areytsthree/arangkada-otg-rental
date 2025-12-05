// Dashboard specific JavaScript

document.addEventListener('DOMContentLoaded', function() {
    // Initialize dashboard charts
    initDashboardCharts();
    
    // Initialize calendar
    initDashboardCalendar();
    
    // Initialize notifications
    initNotifications();
    
    // Update dashboard stats in real-time
    updateRealTimeStats();
});

function initDashboardCharts() {
    // Revenue by month chart
    const revenueCtx = document.getElementById('revenueChart');
    if (revenueCtx) {
        new Chart(revenueCtx, {
            type: 'line',
            data: {
                labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
                datasets: [{
                    label: 'Revenue (₱)',
                    data: [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
                    borderColor: '#3b82f6',
                    backgroundColor: 'rgba(59, 130, 246, 0.1)',
                    borderWidth: 2,
                    fill: true,
                    tension: 0.4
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
    }
    
    // Car status chart
    const carStatusCtx = document.getElementById('carStatusChart');
    if (carStatusCtx) {
        new Chart(carStatusCtx, {
            type: 'doughnut',
            data: {
                labels: ['Available', 'Rented', 'Maintenance'],
                datasets: [{
                    data: [0, 0, 0],
                    backgroundColor: [
                        '#10b981',
                        '#f59e0b',
                        '#ef4444'
                    ],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        position: 'bottom',
                    }
                }
            }
        });
    }
}

function initDashboardCalendar() {
    const calendarEl = document.getElementById('dashboardCalendar');
    if (calendarEl) {
        const calendar = new FullCalendar.Calendar(calendarEl, {
            initialView: 'dayGridMonth',
            headerToolbar: {
                left: 'prev,next today',
                center: 'title',
                right: 'dayGridMonth,timeGridWeek,timeGridDay'
            },
            events: '/ajax/get-calendar-events.php',
            eventColor: '#3b82f6',
            eventTextColor: '#ffffff',
            height: 'auto'
        });
        calendar.render();
    }
}

function initNotifications() {
    // Check for new notifications every minute
    setInterval(checkNotifications, 60000);
    
    // Initial check
    checkNotifications();
}

function checkNotifications() {
    fetch('/ajax/check-notifications.php')
        .then(response => response.json())
        .then(data => {
            if (data.new_notifications > 0) {
                updateNotificationBadge(data.new_notifications);
                showNotificationAlert(data.notifications);
            }
        });
}

function updateNotificationBadge(count) {
    const badge = document.getElementById('notificationBadge');
    if (badge) {
        badge.textContent = count;
        badge.classList.remove('d-none');
    }
}

function showNotificationAlert(notifications) {
    // Show notification dropdown or alert
    const notificationList = document.getElementById('notificationList');
    if (notificationList) {
        notificationList.innerHTML = '';
        notifications.forEach(notification => {
            const item = document.createElement('a');
            item.className = 'dropdown-item';
            item.href = notification.link;
            item.innerHTML = `
                <div class="d-flex w-100 justify-content-between">
                    <strong>${notification.title}</strong>
                    <small>${notification.time}</small>
                </div>
                <p class="mb-0">${notification.message}</p>
            `;
            notificationList.appendChild(item);
        });
    }
}

function updateRealTimeStats() {
    // Update stats every 30 seconds
    setInterval(() => {
        fetch('/ajax/get-stats.php')
            .then(response => response.json())
            .then(data => {
                // Update counters with animation
                animateCounter('totalCars', data.total_cars);
                animateCounter('activeRentals', data.active_rentals);
                animateCounter('pendingBookings', data.pending_bookings);
                animateCounter('revenueMonth', data.revenue_month, true);
            });
    }, 30000);
}

function animateCounter(elementId, targetValue, isCurrency = false) {
    const element = document.getElementById(elementId);
    if (!element) return;
    
    const currentValue = parseFloat(element.textContent.replace(/[^0-9.-]+/g, ''));
    const increment = (targetValue - currentValue) / 30;
    let current = currentValue;
    
    const timer = setInterval(() => {
        current += increment;
        if ((increment > 0 && current >= targetValue) || (increment < 0 && current <= targetValue)) {
            current = targetValue;
            clearInterval(timer);
        }
        
        element.textContent = isCurrency 
            ? '₱' + Math.round(current).toLocaleString()
            : Math.round(current).toLocaleString();
    }, 50);
}

// Quick actions
function quickAddRental() {
    const modal = new bootstrap.Modal(document.getElementById('quickRentalModal'));
    modal.show();
}

function quickAddCar() {
    const modal = new bootstrap.Modal(document.getElementById('quickCarModal'));
    modal.show();
}

// Export dashboard data
function exportDashboardData() {
    const data = {
        date: new Date().toISOString(),
        stats: {},
        charts: {}
    };
    
    // Collect data
    document.querySelectorAll('.stat-card').forEach(card => {
        const title = card.querySelector('.card-title').textContent;
        const value = card.querySelector('.card-value').textContent;
        data.stats[title] = value;
    });
    
    // Create and download JSON file
    const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = `dashboard-export-${new Date().toISOString().split('T')[0]}.json`;
    link.click();
}