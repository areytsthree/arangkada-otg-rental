<?php
require_once '../config/constants.php';
require_once '../config/functions.php';

if (!isLoggedIn() || !isAdmin()) {
    redirect('../login.php');
}

$page = 'calendar';

// Get bookings for calendar
$bookings_query = "
    SELECT r.*, c.brand, c.model, c.plate_number, 
           CONCAT(cust.first_name, ' ', cust.last_name) as customer_name,
           TIMESTAMPDIFF(HOUR, r.start_date, r.end_date) as duration_hours
    FROM rentals r
    LEFT JOIN cars c ON r.car_id = c.id
    LEFT JOIN customers cust ON r.customer_id = cust.id
    WHERE r.status IN ('confirmed', 'in_progress', 'pending')
    ORDER BY r.start_date
";
$bookings_result = $db->query($bookings_query);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Calendar | <?php echo SITE_NAME; ?></title>
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- FullCalendar -->
    <link href='https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.css' rel='stylesheet' />
    <!-- Custom CSS -->
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .calendar-container {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }
        
        @media (min-width: 992px) {
            .calendar-container {
                flex-direction: row;
            }
            .calendar-col {
                flex: 1;
            }
            .bookings-col {
                flex: 0 0 400px;
            }
        }
        
        .fc {
            background: white;
            border-radius: 10px;
            padding: 15px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .fc-daygrid-day.fc-day-today {
            background-color: rgba(59, 130, 246, 0.1) !important;
        }
        
        .fc-event {
            border: none;
            padding: 2px 5px;
            border-radius: 3px;
            font-size: 12px;
            cursor: pointer;
        }
        
        .booking-event {
            background-color: #dc3545;
            border-left: 3px solid #b02a37;
        }
        
        .booking-event.pending {
            background-color: #ffc107;
            border-left-color: #e0a800;
        }
        
        .booking-event.confirmed {
            background-color: #198754;
            border-left-color: #146c43;
        }
        
        .booking-event.in_progress {
            background-color: #0dcaf0;
            border-left-color: #0aa2c0;
        }
        
        .bookings-list {
            max-height: 600px;
            overflow-y: auto;
        }
        
        .booking-item {
            border-left: 4px solid #3b82f6;
            margin-bottom: 10px;
            transition: transform 0.2s;
        }
        
        .booking-item:hover {
            transform: translateX(5px);
        }
        
        .booking-item.pending {
            border-left-color: #ffc107;
        }
        
        .booking-item.confirmed {
            border-left-color: #198754;
        }
        
        .booking-item.in_progress {
            border-left-color: #0dcaf0;
        }
        
        .booking-duration {
            font-size: 12px;
            color: #6c757d;
        }
        
        .date-header {
            background: linear-gradient(135deg, #1e3a8a, #3b82f6);
            color: white;
            padding: 15px;
            border-radius: 10px 10px 0 0;
            margin-bottom: 15px;
        }
        
        .available-cars {
            background: #e8f4fd;
            border-radius: 8px;
            padding: 15px;
            margin-top: 20px;
        }
        
        .car-availability {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px;
            border-bottom: 1px solid #dee2e6;
        }
        
        .car-availability:last-child {
            border-bottom: none;
        }
        
        .availability-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            display: inline-block;
            margin-right: 5px;
        }
        
        .available {
            background-color: #198754;
        }
        
        .booked {
            background-color: #dc3545;
        }
        
        .maintenance {
            background-color: #6c757d;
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
                    <h1 class="h2"><i class="fas fa-calendar-alt"></i> Calendar</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <a href="rent-list.php?action=new" class="btn btn-primary">
                            <i class="fas fa-plus"></i> New Booking
                        </a>
                    </div>
                </div>
                
                <div class="calendar-container">
                    <div class="calendar-col">
                        <div class="card shadow">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0"><i class="fas fa-calendar"></i> Booking Calendar</h5>
                            </div>
                            <div class="card-body">
                                <div id="calendar"></div>
                            </div>
                        </div>
                        
                        <div class="available-cars mt-4">
                            <h6><i class="fas fa-car"></i> Available Cars (Today)</h6>
                            <?php
                            $today = date('Y-m-d');
                            $available_cars = getAvailableCars($today, $today);
                            
                            if (count($available_cars) > 0) {
                                foreach ($available_cars as $car) {
                                    echo '<div class="car-availability">';
                                    echo '<span class="availability-dot available"></span>';
                                    echo '<span>' . $car['brand'] . ' ' . $car['model'] . '</span>';
                                    echo '<span class="badge bg-secondary ms-auto">' . $car['plate_number'] . '</span>';
                                    echo '</div>';
                                }
                            } else {
                                echo '<p class="text-muted">No available cars for today</p>';
                            }
                            ?>
                        </div>
                    </div>
                    
                    <div class="bookings-col">
                        <div class="card shadow">
                            <div class="date-header">
                                <h5 id="selectedDate" class="mb-0">
                                    <i class="far fa-calendar"></i> 
                                    <?php echo date('F d, Y'); ?>
                                </h5>
                                <small id="selectedDay"><?php echo date('l'); ?></small>
                            </div>
                            <div class="card-body">
                                <div id="bookingsForDate">
                                    <p class="text-muted">Select a date from the calendar to view bookings</p>
                                </div>
                            </div>
                        </div>
                        
                        <div class="card shadow mt-4">
                            <div class="card-header bg-info text-white">
                                <h6 class="mb-0"><i class="fas fa-info-circle"></i> Legend</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-6">
                                        <div class="d-flex align-items-center mb-2">
                                            <span class="availability-dot" style="background-color: #dc3545;"></span>
                                            <span class="ms-2">Pending</span>
                                        </div>
                                        <div class="d-flex align-items-center mb-2">
                                            <span class="availability-dot" style="background-color: #198754;"></span>
                                            <span class="ms-2">Confirmed</span>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <div class="d-flex align-items-center mb-2">
                                            <span class="availability-dot" style="background-color: #0dcaf0;"></span>
                                            <span class="ms-2">In Progress</span>
                                        </div>
                                        <div class="d-flex align-items-center mb-2">
                                            <span class="availability-dot" style="background-color: #6c757d;"></span>
                                            <span class="ms-2">Maintenance</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Booking Details Modal -->
    <div class="modal fade" id="bookingDetailsModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Booking Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="bookingDetailsContent">
                    Loading...
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <a href="#" id="viewRentalBtn" class="btn btn-primary">
                        <i class="fas fa-external-link-alt"></i> View Rental
                    </a>
                    <a href="#" id="printContractBtn" class="btn btn-success">
                        <i class="fas fa-print"></i> Print Contract
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
    <!-- FullCalendar -->
    <script src='https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.js'></script>
    <!-- Custom JS -->
    <script src="../assets/js/main.js"></script>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Prepare events data for calendar
            const bookings = <?php
                $events = [];
                while ($booking = $bookings_result->fetch_assoc()) {
                    $event = [
                        'id' => $booking['id'],
                        'title' => $booking['brand'] . ' ' . $booking['model'] . ' - ' . $booking['customer_name'],
                        'start' => $booking['start_date'],
                        'end' => $booking['end_date'],
                        'color' => $booking['status'] == 'pending' ? '#ffc107' : 
                                  ($booking['status'] == 'confirmed' ? '#198754' : '#0dcaf0'),
                        'extendedProps' => $booking
                    ];
                    $events[] = $event;
                }
                echo json_encode($events);
            ?>;
            
            // Initialize calendar
            const calendarEl = document.getElementById('calendar');
            const calendar = new FullCalendar.Calendar(calendarEl, {
                initialView: 'dayGridMonth',
                headerToolbar: {
                    left: 'prev,next today',
                    center: 'title',
                    right: 'dayGridMonth,timeGridWeek,timeGridDay'
                },
                events: bookings,
                eventClick: function(info) {
                    const rentalId = info.event.id;
                    window.location.href = 'modules/view-rental.php?id=' + rentalId;
                    // showBookingDetails(info.event);
                },
                dateClick: function(info) {
                    updateSelectedDate(info.dateStr);
                    loadBookingsForDate(info.dateStr);
                },
                eventDisplay: 'block',
                eventTimeFormat: {
                    hour: '2-digit',
                    minute: '2-digit',
                    hour12: true
                }
            });
            
            calendar.render();
            
            // Load today's bookings initially
            loadBookingsForDate('<?php echo date('Y-m-d'); ?>');
            
            function showBookingDetails(event) {
                const booking = event.extendedProps;
                const modal = new bootstrap.Modal(document.getElementById('bookingDetailsModal'));
                
                // Format date
                const startDate = new Date(booking.start_date).toLocaleDateString('en-PH', {
                    year: 'numeric',
                    month: 'long',
                    day: 'numeric'
                });
                
                const endDate = new Date(booking.end_date).toLocaleDateString('en-PH', {
                    year: 'numeric',
                    month: 'long',
                    day: 'numeric'
                });
                
                // Calculate duration
                const start = new Date(booking.start_date);
                const end = new Date(booking.end_date);
                const durationDays = Math.ceil((end - start) / (1000 * 60 * 60 * 24));
                
                // Prepare content
                const content = `
                    <div class="row">
                        <div class="col-md-6">
                            <h6>Car Information</h6>
                            <table class="table table-sm">
                                <tr><th>Car:</th><td>${booking.brand} ${booking.model}</td></tr>
                                <tr><th>Plate No:</th><td>${booking.plate_number}</td></tr>
                                <tr><th>Duration:</th><td>${durationDays} day(s)</td></tr>
                                <tr><th>Hours:</th><td>${booking.hours} hrs/day</td></tr>
                            </table>
                        </div>
                        <div class="col-md-6">
                            <h6>Customer Information</h6>
                            <table class="table table-sm">
                                <tr><th>Customer:</th><td>${booking.customer_name}</td></tr>
                                <tr><th>Status:</th><td><span class="badge bg-${booking.status === 'pending' ? 'warning' : (booking.status === 'confirmed' ? 'success' : 'info')}">${booking.status.replace('_', ' ')}</span></td></tr>
                                <tr><th>Dates:</th><td>${startDate} to ${endDate}</td></tr>
                                <tr><th>Total:</th><td>₱${parseFloat(booking.total_amount).toLocaleString('en-PH', {minimumFractionDigits: 2})}</td></tr>
                            </table>
                        </div>
                    </div>
                    <div class="mt-3">
                        <h6>Additional Information</h6>
                        <p class="mb-1"><strong>Destination:</strong> ${booking.destination || 'Not specified'}</p>
                        <p class="mb-1"><strong>Renter:</strong> ${booking.renter}</p>
                        <p class="mb-0"><strong>Notes:</strong> ${booking.notes || 'No notes'}</p>
                    </div>
                `;
                
                document.getElementById('bookingDetailsContent').innerHTML = content;
                document.getElementById('viewRentalBtn').href = `rent-list.php?action=view&id=${booking.id}`;
                document.getElementById('printContractBtn').href = `print-contract.php?id=${booking.id}`;
                
                modal.show();
            }
            
            function updateSelectedDate(dateStr) {
                const date = new Date(dateStr);
                const options = { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' };
                const formattedDate = date.toLocaleDateString('en-PH', options);
                
                document.getElementById('selectedDate').innerHTML = 
                    `<i class="far fa-calendar"></i> ${formattedDate}`;
                
                const dayOptions = { weekday: 'long' };
                document.getElementById('selectedDay').textContent = 
                    date.toLocaleDateString('en-PH', dayOptions);
            }
            
            function loadBookingsForDate(dateStr) {
                fetch(`ajax/get-bookings-for-date.php?date=${dateStr}`)
                    .then(response => response.json())
                    .then(data => {
                        const container = document.getElementById('bookingsForDate');
                        
                        if (data.length === 0) {
                            container.innerHTML = `
                                <div class="text-center py-4">
                                    <i class="far fa-calendar-times fa-3x text-muted mb-3"></i>
                                    <h6>No bookings for this date</h6>
                                    <p class="text-muted">All cars are available</p>
                                    <a href="rent-list.php?action=new&date=${dateStr}" class="btn btn-sm btn-primary">
                                        <i class="fas fa-plus"></i> Create Booking
                                    </a>
                                </div>
                            `;
                        } else {
                            let html = '<div class="bookings-list">';
                            
                            data.forEach(booking => {
                                const startTime = new Date(booking.start_date).toLocaleTimeString('en-PH', {
                                    hour: '2-digit',
                                    minute: '2-digit'
                                });
                                
                                const endTime = new Date(booking.end_date).toLocaleTimeString('en-PH', {
                                    hour: '2-digit',
                                    minute: '2-digit'
                                });
                                
                                html += `
                                    <div class="card booking-item ${booking.status}" onclick="viewBooking(${booking.id})" style="cursor: pointer;">
                                        <div class="card-body p-3">
                                            <div class="d-flex justify-content-between align-items-start">
                                                <div>
                                                    <h6 class="mb-1">${booking.brand} ${booking.model}</h6>
                                                    <p class="mb-1">${booking.customer_name}</p>
                                                    <p class="mb-0 booking-duration">
                                                        <i class="far fa-clock"></i> ${startTime} - ${endTime}
                                                    </p>
                                                </div>
                                                <div class="text-end">
                                                    <span class="badge bg-${booking.status === 'pending' ? 'warning' : (booking.status === 'confirmed' ? 'success' : 'info')}">
                                                        ${booking.status.replace('_', ' ')}
                                                    </span>
                                                    <div class="mt-2">
                                                        <small class="text-muted">${booking.plate_number}</small>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                `;
                            });
                            
                            html += '</div>';
                            container.innerHTML = html;
                        }
                    })
                    .catch(error => {
                        console.error('Error loading bookings:', error);
                    });
            }
            
            window.viewBooking = function(bookingId) {
                fetch(`ajax/get-booking-details.php?id=${bookingId}`)
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            showBookingDetails({
                                extendedProps: data.booking
                            });
                        }
                    });
            };
        });
    </script>
</body>
</html>