// Main JavaScript file for Arangkada OTG Rental System

document.addEventListener('DOMContentLoaded', function() {
    // Initialize tooltips
    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });

    // Initialize popovers
    const popoverTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="popover"]'));
    popoverTriggerList.map(function (popoverTriggerEl) {
        return new bootstrap.Popover(popoverTriggerEl);
    });

    // Auto-dismiss alerts after 5 seconds
    setTimeout(() => {
        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(alert => {
            const bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        });
    }, 5000);

    // Form validation
    const forms = document.querySelectorAll('.needs-validation');
    Array.from(forms).forEach(form => {
        form.addEventListener('submit', event => {
            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
            }
            form.classList.add('was-validated');
        }, false);
    });

    // Mobile number validation
    const mobileInputs = document.querySelectorAll('input[type="tel"]');
    mobileInputs.forEach(input => {
        input.addEventListener('input', function() {
            this.value = this.value.replace(/\D/g, '').slice(0, 11);
        });
    });

    // Currency formatting
    const currencyInputs = document.querySelectorAll('.currency-input');
    currencyInputs.forEach(input => {
        input.addEventListener('blur', function() {
            const value = parseFloat(this.value.replace(/[^\d.]/g, ''));
            if (!isNaN(value)) {
                this.value = value.toLocaleString('en-PH', {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                });
            }
        });

        input.addEventListener('focus', function() {
            this.value = this.value.replace(/[^\d.]/g, '');
        });
    });

    // Calculate rental total
    function calculateRentalTotal() {
        const rate = parseFloat(document.getElementById('rate')?.value) || 0;
        const days = parseInt(document.getElementById('days')?.value) || 0;
        const hours = parseInt(document.getElementById('hours')?.value) || 24;
        const additionalFees = parseFloat(document.getElementById('additional_fees')?.value) || 0;
        const discount = parseFloat(document.getElementById('discount')?.value) || 0;
        const commission = parseFloat(document.getElementById('commission')?.value) || 0;
        const reservationFee = parseFloat(document.getElementById('reservation_fee')?.value) || 0;

        let total = 0;
        if (hours === 24) {
            total = rate * days;
        } else {
            total = rate * (hours / 24) * days;
        }

        const perRateTotal = total;
        total = total + reservationFee + additionalFees - discount + commission;

        if (document.getElementById('per_rate_total')) {
            document.getElementById('per_rate_total').value = perRateTotal.toFixed(2);
        }
        if (document.getElementById('total_amount')) {
            document.getElementById('total_amount').value = total.toFixed(2);
        }
        if (document.getElementById('total_display')) {
            document.getElementById('total_display').textContent = '₱' + total.toFixed(2);
        }
    }

    // Attach calculation events
    const calculationInputs = ['rate', 'days', 'hours', 'additional_fees', 'discount', 'commission', 'reservation_fee'];
    calculationInputs.forEach(id => {
        const input = document.getElementById(id);
        if (input) {
            input.addEventListener('input', calculateRentalTotal);
        }
    });

    // Image preview for multiple uploads
    const imageUploads = document.querySelectorAll('input[type="file"][multiple]');
    imageUploads.forEach(input => {
        input.addEventListener('change', function() {
            const previewContainer = document.getElementById(this.id + '_preview');
            if (previewContainer) {
                previewContainer.innerHTML = '';
                Array.from(this.files).forEach(file => {
                    if (file.type.match('image.*')) {
                        const reader = new FileReader();
                        reader.onload = function(e) {
                            const img = document.createElement('img');
                            img.src = e.target.result;
                            img.className = 'img-thumbnail m-1';
                            img.style.width = '100px';
                            img.style.height = '80px';
                            img.style.objectFit = 'cover';
                            previewContainer.appendChild(img);
                        }
                        reader.readAsDataURL(file);
                    }
                });
            }
        });
    });

    // Date range validation
    const startDateInputs = document.querySelectorAll('input[type="date"][name*="start"]');
    const endDateInputs = document.querySelectorAll('input[type="date"][name*="end"]');

    startDateInputs.forEach(startInput => {
        const endInput = startInput.closest('form')?.querySelector('input[type="date"][name*="end"]');
        if (endInput) {
            startInput.addEventListener('change', function() {
                endInput.min = this.value;
                if (endInput.value && endInput.value < this.value) {
                    endInput.value = this.value;
                }
            });
        }
    });

    // Auto-complete customer information
    const customerSelects = document.querySelectorAll('select[name="customer_id"]');
    customerSelects.forEach(select => {
        select.addEventListener('change', function() {
            const customerId = this.value;
            if (customerId) {
                fetch(`ajax/get-customer.php?id=${customerId}`)
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            document.getElementById('customer_first_name').value = data.first_name;
                            document.getElementById('customer_last_name').value = data.last_name;
                            document.getElementById('customer_email').value = data.email;
                            document.getElementById('customer_mobile').value = data.mobile_number;
                            document.getElementById('customer_address').value = data.address;
                        }
                    });
            }
        });
    });

    // Print functionality
    const printButtons = document.querySelectorAll('.print-btn');
    printButtons.forEach(button => {
        button.addEventListener('click', function() {
            const content = document.getElementById(this.dataset.target).innerHTML;
            const printWindow = window.open('', '_blank');
            printWindow.document.write(`
                <!DOCTYPE html>
                <html>
                <head>
                    <title>Print Document</title>
                    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
                    <style>
                        @media print {
                            body { padding: 20px; }
                            .no-print { display: none; }
                        }
                    </style>
                </head>
                <body>
                    ${content}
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
            `);
        });
    });

    // Export to Excel
    const exportButtons = document.querySelectorAll('.export-btn');
    exportButtons.forEach(button => {
        button.addEventListener('click', function() {
            const tableId = this.dataset.table;
            const table = document.getElementById(tableId);
            let csv = [];
            
            // Get headers
            const headers = [];
            table.querySelectorAll('thead th').forEach(th => {
                headers.push(th.innerText);
            });
            csv.push(headers.join(','));
            
            // Get rows
            table.querySelectorAll('tbody tr').forEach(tr => {
                const row = [];
                tr.querySelectorAll('td').forEach(td => {
                    row.push(`"${td.innerText}"`);
                });
                csv.push(row.join(','));
            });
            
            // Download CSV
            const csvContent = csv.join('\n');
            const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
            const link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = `export-${new Date().toISOString().split('T')[0]}.csv`;
            link.click();
        });
    });

    // Session timeout warning
    let timeoutWarning;
    function startSessionTimer() {
        const timeout = 30 * 60 * 1000; // 30 minutes
        const warningTime = 5 * 60 * 1000; // 5 minutes warning
        
        timeoutWarning = setTimeout(() => {
            const modal = new bootstrap.Modal(document.getElementById('sessionWarningModal'));
            modal.show();
            
            // Auto logout after warning
            setTimeout(() => {
                window.location.href = 'logout.php?timeout=1';
            }, warningTime);
        }, timeout - warningTime);
    }
    
    // Reset timer on user activity
    document.addEventListener('mousemove', resetSessionTimer);
    document.addEventListener('keypress', resetSessionTimer);
    
    function resetSessionTimer() {
        clearTimeout(timeoutWarning);
        startSessionTimer();
    }
    
    // Start timer on page load
    startSessionTimer();
});

// Helper function to format date
function formatDate(date) {
    return new Date(date).toLocaleDateString('en-PH', {
        year: 'numeric',
        month: 'long',
        day: 'numeric'
    });
}

// Helper function to format currency
function formatCurrency(amount) {
    return '₱' + parseFloat(amount).toLocaleString('en-PH', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
    });
}

// Add this to your main.js
function showRentalDetails(rentalId) {
    fetch(`ajax/get-rental-details.php?id=${rentalId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Populate modal with data
                populateRentalModal(data.rental);
                
                // Show modal
                const modal = new bootstrap.Modal(document.getElementById('rentalDetailsModal'));
                modal.show();
            }
        });
}

function populateRentalModal(rental) {
    // Format dates
    const startDate = new Date(rental.start_date).toLocaleDateString('en-PH', {
        year: 'numeric',
        month: 'long',
        day: 'numeric'
    });
    
    const endDate = new Date(rental.end_date).toLocaleDateString('en-PH', {
        year: 'numeric',
        month: 'long',
        day: 'numeric'
    });
    
    // Calculate duration
    const start = new Date(rental.start_date);
    const end = new Date(rental.end_date);
    const durationDays = Math.ceil((end - start) / (1000 * 60 * 60 * 24));
    
    // Populate modal content
    document.getElementById('modalRentalId').textContent = `#${rental.id.toString().padStart(5, '0')}`;
    document.getElementById('modalCustomerName').textContent = rental.customer_name;
    document.getElementById('modalCarInfo').textContent = `${rental.brand} ${rental.model} (${rental.plate_number})`;
    document.getElementById('modalDates').textContent = `${startDate} to ${endDate}`;
    document.getElementById('modalDuration').textContent = `${durationDays} day(s)`;
    document.getElementById('modalTotal').textContent = `₱${parseFloat(rental.total_amount).toLocaleString('en-PH', {minimumFractionDigits: 2})}`;
    document.getElementById('modalStatus').innerHTML = `
        <span class="badge bg-${getStatusColor(rental.status)}">
            ${rental.status.replace('_', ' ')}
        </span>
    `;
    
    // Set view full details link
    document.getElementById('viewFullDetails').href = `modules/view-rental.php?id=${rental.id}`;
}