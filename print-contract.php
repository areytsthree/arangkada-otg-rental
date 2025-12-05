<?php
require_once 'config/constants.php';
require_once 'config/functions.php';

if (!isLoggedIn() || !isAdmin()) {
    redirect('login.php');
}

if (!isset($_GET['id'])) {
    redirect('rent-list.php');
}

$rental_id = intval($_GET['id']);

// Get rental details for contract
$query = "
    SELECT r.*, 
           cust.first_name as customer_first_name,
           cust.last_name as customer_last_name,
           cust.email as customer_email,
           cust.mobile_number as customer_mobile,
           cust.address as customer_address,
           cust.valid_id_path,
           c.brand, c.model, c.plate_number, c.year, c.rfid_tags,
           CONCAT(u.first_name, ' ', u.last_name) as created_by_name
    FROM rentals r
    LEFT JOIN customers cust ON r.customer_id = cust.id
    LEFT JOIN cars c ON r.car_id = c.id
    LEFT JOIN users u ON r.created_by = u.id
    WHERE r.id = $rental_id
";

$rental_result = $db->query($query);

if ($rental_result->num_rows === 0) {
    echo "<script>alert('Rental not found'); window.location.href = 'rent-list.php';</script>";
    exit();
}

$rental = $rental_result->fetch_assoc();

// Calculate duration
$start_date = new DateTime($rental['start_date']);
$end_date = new DateTime($rental['end_date']);
$duration = $start_date->diff($end_date)->days;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rental Contract | <?php echo SITE_NAME; ?></title>
    <style>
        @page {
            size: A4;
            margin: 20mm;
        }
        
        body {
            font-family: 'Times New Roman', Times, serif;
            line-height: 1.6;
            color: #333;
            background: white;
        }
        
        .contract-container {
            max-width: 210mm;
            margin: 0 auto;
            padding: 20px;
        }
        
        .header {
            text-align: center;
            margin-bottom: 30px;
            border-bottom: 3px double #000;
            padding-bottom: 20px;
        }
        
        .header h1 {
            font-size: 24px;
            margin: 0;
            color: #1e3a8a;
        }
        
        .header h2 {
            font-size: 18px;
            margin: 5px 0;
            color: #666;
        }
        
        .contract-id {
            font-size: 14px;
            color: #666;
            margin-top: 10px;
        }
        
        .section {
            margin-bottom: 20px;
        }
        
        .section-title {
            font-size: 16px;
            font-weight: bold;
            color: #1e3a8a;
            border-bottom: 1px solid #ccc;
            padding-bottom: 5px;
            margin-bottom: 10px;
        }
        
        .info-table {
            width: 100%;
            border-collapse: collapse;
            margin: 10px 0;
        }
        
        .info-table td {
            padding: 8px;
            border: 1px solid #ddd;
            vertical-align: top;
        }
        
        .info-table .label {
            font-weight: bold;
            width: 30%;
            background: #f5f5f5;
        }
        
        .terms-list {
            padding-left: 20px;
            margin: 10px 0;
        }
        
        .terms-list li {
            margin-bottom: 8px;
        }
        
        .signature-section {
            margin-top: 50px;
        }
        
        .signature-line {
            border-top: 1px solid #000;
            margin-top: 40px;
            padding-top: 5px;
        }
        
        .signature-label {
            text-align: center;
            font-size: 12px;
        }
        
        .footer {
            margin-top: 50px;
            font-size: 11px;
            color: #666;
            text-align: center;
            border-top: 1px solid #ccc;
            padding-top: 10px;
        }
        
        .stamp {
            position: absolute;
            right: 50px;
            bottom: 100px;
            width: 150px;
            height: 150px;
            border: 2px dashed #dc3545;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transform: rotate(-15deg);
            opacity: 0.7;
        }
        
        .stamp-text {
            text-align: center;
            font-weight: bold;
            color: #dc3545;
        }
        
        .total-amount {
            font-size: 18px;
            font-weight: bold;
            color: #198754;
        }
        
        @media print {
            body {
                margin: 0;
                padding: 0;
            }
            
            .no-print {
                display: none;
            }
            
            .print-button {
                display: none;
            }
        }
    </style>
</head>
<body>
    <div class="contract-container">
        <!-- Print Button -->
        <div class="no-print text-center mb-4" style="font-family: Arial, sans-serif;">
            <button onclick="window.print()" class="print-button" style="
                padding: 10px 20px;
                background: #1e3a8a;
                color: white;
                border: none;
                border-radius: 5px;
                cursor: pointer;
                font-size: 16px;
            ">
                <i class="fas fa-print"></i> Print Contract
            </button>
            <button onclick="window.close()" class="print-button" style="
                padding: 10px 20px;
                background: #6c757d;
                color: white;
                border: none;
                border-radius: 5px;
                cursor: pointer;
                font-size: 16px;
                margin-left: 10px;
            ">
                <i class="fas fa-times"></i> Close
            </button>
        </div>
        
        <!-- Contract Header -->
        <div class="header">
            <h1>CAR RENTAL AGREEMENT</h1>
            <h2><?php echo SITE_NAME; ?></h2>
            <p>Official Car Rental Service Provider</p>
            <div class="contract-id">
                Contract No: RENT-<?php echo str_pad($rental_id, 5, '0', STR_PAD_LEFT); ?>
            </div>
        </div>
        
        <!-- Parties Information -->
        <div class="section">
            <div class="section-title">PARTIES TO THIS AGREEMENT</div>
            <table class="info-table">
                <tr>
                    <td class="label">LESSOR:</td>
                    <td>
                        <strong><?php echo SITE_NAME; ?></strong><br>
                        Address: [Your Business Address Here]<br>
                        Contact: [Your Contact Number]<br>
                        Email: [Your Business Email]
                    </td>
                </tr>
                <tr>
                    <td class="label">LESSEE:</td>
                    <td>
                        <strong><?php echo $rental['customer_first_name'] . ' ' . $rental['customer_last_name']; ?></strong><br>
                        Address: <?php echo nl2br($rental['customer_address']); ?><br>
                        Contact: <?php echo $rental['customer_mobile']; ?><br>
                        Email: <?php echo $rental['customer_email']; ?>
                    </td>
                </tr>
            </table>
        </div>
        
        <!-- Vehicle Information -->
        <div class="section">
            <div class="section-title">VEHICLE INFORMATION</div>
            <table class="info-table">
                <tr>
                    <td class="label">Vehicle:</td>
                    <td><?php echo $rental['brand'] . ' ' . $rental['model'] . ' (' . $rental['year'] . ')'; ?></td>
                </tr>
                <tr>
                    <td class="label">Plate Number:</td>
                    <td><strong><?php echo $rental['plate_number']; ?></strong></td>
                </tr>
                <tr>
                    <td class="label">RFID Tags:</td>
                    <td><?php echo str_replace(',', ', ', $rental['rfid_tags']); ?></td>
                </tr>
                <tr>
                    <td class="label">Vehicle Condition:</td>
                    <td>Good working condition, properly maintained, and roadworthy</td>
                </tr>
            </table>
        </div>
        
        <!-- Rental Terms -->
        <div class="section">
            <div class="section-title">RENTAL TERMS AND CONDITIONS</div>
            <table class="info-table">
                <tr>
                    <td class="label">Rental Period:</td>
                    <td>
                        From: <?php echo date('F d, Y', strtotime($rental['start_date'])); ?><br>
                        To: <?php echo date('F d, Y', strtotime($rental['end_date'])); ?><br>
                        Duration: <?php echo $duration; ?> day(s) × <?php echo $rental['hours']; ?> hours/day
                    </td>
                </tr>
                <tr>
                    <td class="label">Pick-up Location:</td>
                    <td>[Specify Pick-up Location]</td>
                </tr>
                <tr>
                    <td class="label">Return Location:</td>
                    <td>[Specify Return Location]</td>
                </tr>
                <tr>
                    <td class="label">Destination:</td>
                    <td><?php echo $rental['destination'] ?: 'Not specified'; ?></td>
                </tr>
                <tr>
                    <td class="label">Renter:</td>
                    <td><?php echo $rental['renter']; ?></td>
                </tr>
            </table>
        </div>
        
        <!-- Financial Terms -->
        <div class="section">
            <div class="section-title">FINANCIAL TERMS</div>
            <table class="info-table">
                <tr>
                    <td class="label">Daily Rate:</td>
                    <td><?php echo formatCurrency($rental['rate']); ?></td>
                </tr>
                <tr>
                    <td class="label">Rate Total:</td>
                    <td><?php echo formatCurrency($rental['per_rate_total']); ?></td>
                </tr>
                <tr>
                    <td class="label">Reservation Fee:</td>
                    <td><?php echo formatCurrency($rental['reservation_fee']); ?></td>
                </tr>
                <tr>
                    <td class="label">Additional Fees:</td>
                    <td><?php echo formatCurrency($rental['additional_fees']); ?></td>
                </tr>
                <tr>
                    <td class="label">Discount:</td>
                    <td><?php echo formatCurrency($rental['discount']); ?></td>
                </tr>
                <tr>
                    <td class="label">Commission:</td>
                    <td><?php echo formatCurrency($rental['commission']); ?></td>
                </tr>
                <tr>
                    <td class="label">Total Amount:</td>
                    <td class="total-amount"><?php echo formatCurrency($rental['total_amount']); ?></td>
                </tr>
                <tr>
                    <td class="label">Payment Terms:</td>
                    <td>
                        30% upon reservation, balance upon vehicle pick-up<br>
                        Mode of Payment: Cash/Bank Transfer/GCash
                    </td>
                </tr>
            </table>
        </div>
        
        <!-- Terms and Conditions -->
        <div class="section">
            <div class="section-title">GENERAL TERMS AND CONDITIONS</div>
            <ol class="terms-list">
                <li>The Lessee shall use the vehicle for personal/business purposes only and not for any illegal activities.</li>
                <li>The Lessee shall bear all costs for fuel, toll fees, parking fees, and traffic violations during the rental period.</li>
                <li>The vehicle shall be returned in the same condition as when it was rented, except for normal wear and tear.</li>
                <li>Late returns will incur additional charges of 50% of the daily rate for every hour of delay.</li>
                <li>Smoking and transporting pets are strictly prohibited inside the vehicle.</li>
                <li>The Lessee is responsible for any damage to the vehicle during the rental period.</li>
                <li>A security deposit of ₱5,000 shall be required and refundable upon safe return of the vehicle.</li>
                <li>The Lessor shall not be liable for any loss or damage to personal belongings left in the vehicle.</li>
                <li>In case of accident, the Lessee must immediately notify the Lessor and proper authorities.</li>
                <li>This agreement may be terminated by either party with 24 hours written notice.</li>
            </ol>
        </div>
        
        <!-- Signatures -->
        <div class="signature-section">
            <div style="display: flex; justify-content: space-between;">
                <div style="width: 45%;">
                    <div class="signature-line"></div>
                    <div class="signature-label">
                        <strong>LESSEE'S SIGNATURE</strong><br>
                        <?php echo $rental['customer_first_name'] . ' ' . $rental['customer_last_name']; ?>
                    </div>
                    <div style="margin-top: 20px;">
                        Date: ____________________
                    </div>
                </div>
                
                <div style="width: 45%;">
                    <div class="signature-line"></div>
                    <div class="signature-label">
                        <strong>AUTHORIZED REPRESENTATIVE</strong><br>
                        <?php echo $rental['created_by_name']; ?><br>
                        <?php echo SITE_NAME; ?>
                    </div>
                    <div style="margin-top: 20px;">
                        Date: <?php echo date('F d, Y'); ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Stamp -->
        <div class="stamp no-print">
            <div class="stamp-text">
                ORIGINAL<br>
                CONTRACT<br>
                <?php echo date('M d, Y'); ?>
            </div>
        </div>
        
        <!-- Footer -->
        <div class="footer">
            <p>
                This contract is generated electronically by <?php echo SITE_NAME; ?> Rental System.<br>
                For inquiries, please contact: [Your Contact Information]<br>
                Generated on: <?php echo date('F d, Y H:i:s'); ?>
            </p>
        </div>
    </div>
    
    <script>
        // Auto print if requested
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('print') === 'true') {
            window.print();
        }
        
        // Close window after print
        window.onafterprint = function() {
            setTimeout(function() {
                window.close();
            }, 500);
        };
    </script>
</body>
</html>