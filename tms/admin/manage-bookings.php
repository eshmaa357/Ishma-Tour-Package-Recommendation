<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);
include('includes/config.php');
date_default_timezone_set('Asia/Kathmandu');

require_once __DIR__ . '/../vendor/autoload.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

if (strlen($_SESSION['alogin']) == 0) { 
    header('location:index.php');
    exit;
}

// Initialize variables
$error = '';
$msg = '';

function sendEmailNotification($to, $subject, $message, $isHtml = true) {
    error_log("SIMULATED EMAIL SEND for College Project:");
    error_log("  To: " . $to);
    error_log("  Subject: " . $subject);
    error_log("  Message (plain text preview): " . strip_tags($message));
    error_log("--------------------------------------------------");
    return true;
}

function getBookedSlots($dbh, $packageId, $fromDate, $toDate, $excludeBookingId = null) {
    $sql = "SELECT COUNT(*) FROM tblbooking 
            WHERE PackageId = :pid 
            AND status = 1 
            AND (
                (FromDate BETWEEN :fromDate AND :toDate)
                OR (ToDate BETWEEN :fromDate AND :toDate)
                OR (:fromDate BETWEEN FromDate AND ToDate)
                OR (:toDate BETWEEN FromDate AND ToDate)
            )";
    if ($excludeBookingId !== null) {
        $sql .= " AND BookingId != :excludeId";
    }

    $query = $dbh->prepare($sql);
    $query->bindParam(':pid', $packageId, PDO::PARAM_INT);
    $query->bindParam(':fromDate', $fromDate, PDO::PARAM_STR);
    $query->bindParam(':toDate', $toDate, PDO::PARAM_STR);
    if ($excludeBookingId !== null) {
        $query->bindParam(':excludeId', $excludeBookingId, PDO::PARAM_INT);
    }

    $query->execute();
    return $query->fetchColumn();
}

// Cancel booking
if (isset($_REQUEST['bkid'])) {
    $bid = intval($_GET['bkid']);
    $status = 2;
    $cancelby = 'admin';
    $new_payment_status = 'Cancelled';
    $cancelReason = isset($_GET['cancelreason']) && $_GET['cancelreason'] !== '' ? urldecode($_GET['cancelreason']) : 'No reason provided';

    $stmtBookingDetails = $dbh->prepare("SELECT PaymentMethod, PaymentStatus, UserEmail, PackageId, FromDate, ToDate FROM tblbooking WHERE BookingId = :bid");
    $stmtBookingDetails->bindParam(':bid', $bid, PDO::PARAM_INT);
    $stmtBookingDetails->execute();
    $booking = $stmtBookingDetails->fetch(PDO::FETCH_OBJ);

    if ($booking) {
        $sql = "UPDATE tblbooking SET status=:status, CancelledBy=:cancelby, PaymentStatus=:payment_status, CancellationReason=:cancelreason, UpdationDate=CURRENT_TIMESTAMP WHERE BookingId=:bid";
        $query = $dbh->prepare($sql);
        $query->bindParam(':status', $status, PDO::PARAM_INT);
        $query->bindParam(':cancelby', $cancelby, PDO::PARAM_STR);
        $query->bindParam(':payment_status', $new_payment_status, PDO::PARAM_STR);
        $query->bindParam(':cancelreason', $cancelReason, PDO::PARAM_STR);
        $query->bindParam(':bid', $bid, PDO::PARAM_INT);
        
        if ($query->execute()) {
            $msg = "Booking Cancelled successfully.";
            error_log("manage-bookings.php: Booking ID $bid cancelled by admin, PaymentStatus set to $new_payment_status, Reason: $cancelReason");

            // Fetch package name for the email
            $packageName = 'N/A';
            if ($booking->PackageId) {
                $sqlPackage = "SELECT PackageName FROM tbltourpackages WHERE PackageId = :pid";
                $queryPackage = $dbh->prepare($sqlPackage);
                $queryPackage->bindParam(':pid', $booking->PackageId, PDO::PARAM_INT);
                $queryPackage->execute();
                $packageName = $queryPackage->fetchColumn() ?: 'N/A';
            }

            // Send Email Notification to User
            if ($booking->UserEmail) {
                $subject = "Your Booking Cancellation - Booking ID: #BK$bid";
                $body = "Dear User,<br><br>";
                $body .= "We regret to inform you that your booking (ID: <strong>#BK$bid</strong>) for the ";
                $body .= "<strong>$packageName</strong> package from <strong>" . htmlentities($booking->FromDate) . "</strong> to <strong>" . htmlentities($booking->ToDate) . "</strong> has been cancelled by the administrator.<br><br>";
                $body .= "<strong>Reason for cancellation:</strong> " . htmlentities($cancelReason) . "<br><br>";
                $body .= "The payment status for this booking has been updated to <strong>Cancelled</strong>.<br><br>";
                if ($booking->PaymentMethod == 'Online' && $booking->PaymentStatus == 'Paid') {
                    $body .= "Since this was an online paid booking, a refund will be processed according to our refund policy.<br><br>";
                }
                $body .= "If you have any questions, please contact us.<br><br>";
                $body .= "Sincerely,<br>Your Tour & Travel Team";

                sendEmailNotification($booking->UserEmail, $subject, $body, true);
            }
        } else {
            $error = "Failed to cancel booking.";
            error_log("manage-bookings.php: Failed to cancel Booking ID $bid");
        }
    } else {
        $error = "Booking not found for cancellation.";
        error_log("manage-bookings.php: Booking ID $bid not found");
    }
}

// Confirm booking
if (isset($_REQUEST['bckid'])) {
    $bcid = intval($_GET['bckid']);

    $sqlBooking = "SELECT PackageId, FromDate, ToDate, UserEmail, PaymentMethod, PaymentStatus FROM tblbooking WHERE BookingId = :bcid";
    $queryBooking = $dbh->prepare($sqlBooking);
    $queryBooking->bindParam(':bcid', $bcid, PDO::PARAM_INT);
    $queryBooking->execute();
    $booking = $queryBooking->fetch(PDO::FETCH_OBJ);

    if ($booking) {
        if ($booking->PaymentMethod == 'Cash' && $booking->PaymentStatus != 'Paid') {
            $error = "Cannot confirm booking: Cash payment has not been marked as paid. Please mark payment as paid first.";
            error_log("manage-bookings.php: Cannot confirm Booking ID $bcid: Cash payment not marked as paid");
        } else {
            $statusConfirm = 1;
            $sqlUpdate = "UPDATE tblbooking SET status=:status, UpdationDate=CURRENT_TIMESTAMP WHERE BookingId=:bcid";
            $queryUpdate = $dbh->prepare($sqlUpdate);
            $queryUpdate->bindParam(':status', $statusConfirm, PDO::PARAM_INT);
            $queryUpdate->bindParam(':bcid', $bcid, PDO::PARAM_INT);

            if ($queryUpdate->execute()) {
                $msg = "Booking confirmed successfully.";
                error_log("manage-bookings.php: Booking ID $bcid confirmed successfully");

                $packageName = 'N/A';
                if ($booking->PackageId) {
                    $sqlPackage = "SELECT PackageName FROM tbltourpackages WHERE PackageId = :pid";
                    $queryPackage = $dbh->prepare($sqlPackage);
                    $queryPackage->bindParam(':pid', $booking->PackageId, PDO::PARAM_INT);
                    $queryPackage->execute();
                    $packageName = $queryPackage->fetchColumn() ?: 'N/A';
                }

                if ($booking->UserEmail) {
                    $subject = "Booking Confirmed - Booking ID: #BK$bcid";
                    $body = "Dear User,<br><br>";
                    $body .= "Your booking (ID: <strong>#BK$bcid</strong>) for the <strong>$packageName</strong> package from <strong>" . htmlentities($booking->FromDate) . "</strong> to <strong>" . htmlentities($booking->ToDate) . "</strong> has been confirmed.<br><br>";
                    $body .= "Thank you for choosing our services.<br><br>";
                    $body .= "Best regards,<br>Your Tour & Travel Team";

                    sendEmailNotification($booking->UserEmail, $subject, $body, true);
                }
            } else {
                $error = "Failed to confirm booking.";
                error_log("manage-bookings.php: Failed to confirm Booking ID $bcid");
            }
        }
    } else {
        $error = "Booking not found.";
        error_log("manage-bookings.php: Booking ID $bcid not found");
    }
}

// Mark payment as paid
if (isset($_REQUEST['payid'])) {
    $payid = intval($_GET['payid']);
    $payment_status = 'Paid';

    $sqlCheck = "SELECT PaymentMethod, PaymentStatus, UserEmail, PackageId, FromDate, ToDate FROM tblbooking WHERE BookingId = :payid";
    $queryCheck = $dbh->prepare($sqlCheck);
    $queryCheck->bindParam(':payid', $payid, PDO::PARAM_INT);
    $queryCheck->execute();
    $booking = $queryCheck->fetch(PDO::FETCH_OBJ);

    if ($booking) {
        if ($booking->PaymentMethod == 'Online' && $booking->PaymentStatus == 'Paid') {
            $error = "Cannot mark as paid: Online payments are typically updated automatically via payment gateway.";
            error_log("manage-bookings.php: Cannot mark Booking ID $payid as paid: Already paid online");
        } else if ($booking->PaymentMethod == 'Online' && $booking->PaymentStatus != 'Paid') {
            $error = "Cannot manually mark as paid: Online payments must be processed through the payment gateway.";
            error_log("manage-bookings.php: Cannot manually mark Booking ID $payid as paid: Online payment pending");
        } else {
            $sql = "UPDATE tblbooking SET PaymentStatus=:payment_status, PaymentDate=CURRENT_TIMESTAMP, UpdationDate=CURRENT_TIMESTAMP WHERE BookingId=:payid";
            $query = $dbh->prepare($sql);
            $query->bindParam(':payment_status', $payment_status, PDO::PARAM_STR);
            $query->bindParam(':payid', $payid, PDO::PARAM_INT);
            
            if ($query->execute()) {
                $msg = "Payment status updated to Paid.";
                error_log("manage-bookings.php: Booking ID $payid payment status updated to Paid");

                $packageName = 'N/A';
                if ($booking->PackageId) {
                    $sqlPackage = "SELECT PackageName FROM tbltourpackages WHERE PackageId = :pid";
                    $queryPackage = $dbh->prepare($sqlPackage);
                    $queryPackage->bindParam(':pid', $booking->PackageId, PDO::PARAM_INT);
                    $queryPackage->execute();
                    $packageName = $queryPackage->fetchColumn() ?: 'N/A';
                }

                if ($booking->UserEmail) {
                    $subject = "Payment Confirmed for Your Booking - ID: #BK$payid";
                    $messageBody = "Dear User,<br><br>";
                    $messageBody .= "This is to confirm that we have received your payment for booking (ID: <strong>#BK$payid</strong>) for the <strong>$packageName</strong> package from <strong>" . htmlentities($booking->FromDate) . "</strong> to <strong>" . htmlentities($booking->ToDate) . "</strong>.<br><br>";
                    $messageBody .= "Your payment method was <strong>" . htmlentities($booking->PaymentMethod) . "</strong> and is now marked as <strong>Paid</strong>.<br><br>";
                    $messageBody .= "We look forward to your tour!<br><br>";
                    $messageBody .= "Best Regards,<br>Tour & Travel Team";
                    
                    sendEmailNotification($booking->UserEmail, $subject, $messageBody, true);
                }
            } else {
                $error = "Failed to update payment status.";
                error_log("manage-bookings.php: Failed to update payment status for Booking ID $payid");
            }
        }
    } else {
        $error = "Booking not found.";
        error_log("manage-bookings.php: Booking ID $payid not found");
    }
}

// Initialize filter dates
$filterFromDate = '';
$filterToDate = '';
$queryParams = [];

if (isset($_GET['fromDateFilter']) && $_GET['fromDateFilter'] != '') {
    $filterFromDate = $_GET['fromDateFilter'];
}
if (isset($_GET['toDateFilter']) && $_GET['toDateFilter'] != '') {
    $filterToDate = $_GET['toDateFilter'];
}
?>
<!DOCTYPE HTML>
<html>
<head>
<title>TTA | Admin Manage Bookings</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<link href="css/bootstrap.min.css" rel='stylesheet' type='text/css' />
<link href="css/style.css" rel='stylesheet' type='text/css' />
<link rel="stylesheet" href="css/morris.css" type="text/css"/>
<link href="css/font-awesome.css" rel="stylesheet"> 
<script src="js/jquery-2.1.4.min.js"></script>
<link rel="stylesheet" type="text/css" href="css/table-style.css" />
<link rel="stylesheet" type="text/css" href="css/basictable.css" />
<script src="js/jquery.basictable.min.js"></script>
<link rel="stylesheet" href="//code.jquery.com/ui/1.13.2/themes/base/jquery-ui.css">
<script src="//code.jquery.com/ui/1.13.2/jquery-ui.js"></script>
<script>
    $(document).ready(function() {
        $('#table').basictable();
        $("#fromDateFilter").datepicker({
            dateFormat: "yy-mm-dd",
            onSelect: function(selectedDate) {
                $("#toDateFilter").datepicker("option", "minDate", selectedDate);
            }
        });
        $("#toDateFilter").datepicker({
            dateFormat: "yy-mm-dd",
            onSelect: function(selectedDate) {
                $("#fromDateFilter").datepicker("option", "maxDate", selectedDate);
            }
        });
        $(document).on('click', '.cancel-booking-btn', function(e) {
            e.preventDefault();
            var bookId = $(this).data('bookid');
            var paymentMethod = $(this).data('paymentmethod');
            var paymentStatus = $(this).data('paymentstatus');
            var reasons = [
                "User requested cancellation",
                "Payment not received",
                "Booking error/duplicate",
                "Package slots overbooked",
                "Unforeseen circumstances",
                "Other (please specify)"
            ];
            var promptMessage = "Select a cancellation reason (type number or text):\n\n";
            reasons.forEach((reason, index) => {
                promptMessage += (index + 1) + ". " + reason + "\n";
            });
            promptMessage += "\nOr type your own reason.";
            var selectedInput = prompt(promptMessage, reasons[0]);
            if (selectedInput === null) return false;
            selectedInput = selectedInput.trim();
            let matched = false;
            let reasonText = '';
            for (let i = 0; i < reasons.length; i++) {
                if (selectedInput === (i + 1).toString() || selectedInput.toLowerCase() === reasons[i].toLowerCase()) {
                    if (reasons[i] === "Other (please specify)") {
                        reasonText = prompt("Please specify the 'Other' reason for cancellation:");
                        if (reasonText === null || reasonText.trim() === '') {
                            alert("Cancellation aborted: 'Other' reason not specified.");
                            return false;
                        }
                    } else {
                        reasonText = reasons[i];
                    }
                    matched = true;
                    break;
                }
            }
            if (!matched) reasonText = selectedInput;
            if (reasonText === null || reasonText.trim() === '') {
                alert("Cancellation aborted: A reason must be provided.");
                return false;
            }
            let confirmationMessage = 'Are you sure you want to cancel booking ID ' + bookId + ' for the following reason?\n\nReason: ' + reasonText;
            if (paymentMethod === 'Online' && paymentStatus === 'Paid') {
                confirmationMessage += '\n\nWARNING: This is an online PAID booking. Ensure manual refund processing is handled.';
            }
            if (confirm(confirmationMessage)) {
                window.location.href = 'manage-bookings.php?bkid=' + bookId + '&cancelreason=' + encodeURIComponent(reasonText);
            }
        });
    });
</script>
<style>
.errorWrap { padding: 10px; background: #fff; border-left: 4px solid #dd3d36; box-shadow: 0 1px 1px 0 rgba(0,0,0,.1); }
.succWrap { padding: 10px; background: #fff; border-left: 4px solid #5cb85c; box-shadow: 0 1px 1px 0 rgba(0,0,0,.1); }
</style>
</head> 
<body>
<div class="page-container">
<div class="left-content">
<div class="mother-grid-inner">
<?php include('includes/header.php');?>
<div class="clearfix"></div>      
</div>
<ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="dashboard.php">Home</a><i class="fa fa-angle-right"></i>Manage Bookings</li>
</ol>
<div class="agile-grids">      
<?php if ($error) { ?>
    <div class="errorWrap"><strong>ERROR</strong>: <?php echo htmlentities($error); ?></div>
<?php } elseif ($msg) { ?>
    <div class="succWrap"><strong>SUCCESS</strong>: <?php echo htmlentities($msg); ?></div>
<?php } ?>

    <div class="date-filter-form" style="margin-bottom: 20px; padding: 15px; border: 1px solid #eee; background: #f9f9f9;">
        <h3>Filter Bookings by Date</h3>
        <form method="GET" action="manage-bookings.php">
            <div style="display: flex; gap: 15px; align-items: flex-end;">
                <div class="form-group">
                    <label for="fromDateFilter">From Date:</label>
                    <input type="text" class="form-control" id="fromDateFilter" name="fromDateFilter" value="<?php echo htmlentities($filterFromDate); ?>" placeholder="YYYY-MM-DD" autocomplete="off">
                </div>
                <div class="form-group">
                    <label for="toDateFilter">To Date:</label>
                    <input type="text" class="form-control" id="toDateFilter" name="toDateFilter" value="<?php echo htmlentities($filterToDate); ?>" placeholder="YYYY-MM-DD" autocomplete="off">
                </div>
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="manage-bookings.php" class="btn btn-default">Clear Filter</a>
            </div>
        </form>
    </div>
    <div class="agile-tables">
    <div class="w3l-table-info">
        <h2>Manage Bookings</h2>
        <table id="table">
        <thead>
<tr>
    <th>Booking ID</th>
    <th>Name</th>
    <th>Mobile No.</th>
    <th>Email ID</th>
    <th>Package</th>
    <th>From / To</th>
    <th>Comment</th>
    <th>Status</th>
    <th>Payment Method</th>
    <th>Payment Status</th>
    <th>Slots Used / Max</th>
    <th>Action</th>
</tr>
</thead>
<tbody>
<?php
$sql = "SELECT tblbooking.BookingId as bookid, 
tblbooking.PaymentStatus as paymentstatus, 
tblbooking.PaymentMethod as paymentmethod, 
tblbooking.CancellationReason as cancelreason_db,
tblusers.FullName as fname, 
tblusers.MobileNumber as mnumber, 
tblusers.EmailId as email, 
tbltourpackages.PackageName as pckname, 
tbltourpackages.MaxSlots as maxslots,
tblbooking.PackageId as pid, 
tblbooking.FromDate as fdate, 
tblbooking.ToDate as tdate, 
tblbooking.Comment as comment, 
tblbooking.status as status, 
tblbooking.CancelledBy as cancelby, 
tblbooking.UpdationDate as upddate 
FROM tblbooking 
LEFT JOIN tblusers ON tblbooking.UserEmail = tblusers.EmailId 
LEFT JOIN tbltourpackages ON tblbooking.PackageId = tbltourpackages.PackageId
WHERE 1";

if ($filterFromDate != '') {
    $sql .= " AND tblbooking.FromDate >= :fromDateFilter";
    $queryParams[':fromDateFilter'] = $filterFromDate;
}
if ($filterToDate != '') {
    $sql .= " AND tblbooking.ToDate <= :toDateFilter";
    $queryParams[':toDateFilter'] = $filterToDate;
}

$sql .= " ORDER BY tblbooking.BookingId DESC";

$query = $dbh->prepare($sql);
foreach ($queryParams as $param => $value) {
    $query->bindValue($param, $value);
}
$query->execute();
$results = $query->fetchAll(PDO::FETCH_OBJ);

if ($query->rowCount() > 0) {
    foreach ($results as $result) {
        $bookedSlots = getBookedSlots($dbh, $result->pid, $result->fdate, $result->tdate, null);
        $maxSlots = $result->maxslots ?: 0;
        $slotsAfterConfirming = ($result->status == 1) ? $bookedSlots : ($bookedSlots + 1);
?>
<tr<?php if ($result->status == 0 && $result->fdate <= date('Y-m-d', strtotime('+1 day'))) { echo ' style="background-color: #ffe4e1;"'; } ?>>
    <td>#BK<?php echo htmlentities($result->bookid); ?></td>
    <td><?php echo htmlentities($result->fname ?? 'N/A'); ?></td>
    <td><?php echo htmlentities($result->mnumber ?? 'N/A'); ?></td>
    <td><?php echo htmlentities($result->email ?? 'N/A'); ?></td>
    <td><?php echo htmlentities($result->pckname ?? 'N/A'); ?></td>
    <td><?php echo htmlentities($result->fdate ?? 'N/A'); ?> / <?php echo htmlentities($result->tdate ?? 'N/A'); ?></td>
    <td><?php echo htmlentities($result->comment ?? 'N/A'); ?></td>
    <td>
        <?php 
        if ($result->status == 0) {
            echo "Pending";
        } elseif ($result->status == 1) {
            echo "Confirmed";
        } elseif ($result->status == 2) {
            echo "Cancelled by " . htmlentities($result->cancelby ?? 'Unknown');
            if (!empty($result->cancelreason_db)) {
                echo "<br>Reason: " . htmlentities($result->cancelreason_db);
            }
        }
        ?>
    </td>
    <td><?php echo htmlentities($result->paymentmethod ?? 'N/A'); ?></td>
    <td><?php echo htmlentities($result->paymentstatus ?? 'N/A'); ?></td>
    <td>
        <?php 
        echo htmlentities($bookedSlots) . " / " . htmlentities($maxSlots);
        if ($result->status == 0 && $slotsAfterConfirming > $maxSlots) {
            echo "<br><span style='color:red;'>Confirming would exceed slots!</span>";
        }
        ?>
    </td>
   <td>
    <?php
    if ($result->status == 0) {
        if ($result->paymentmethod == 'Cash' && $result->paymentstatus != 'Paid') {
            echo '<a href="manage-bookings.php?payid='.htmlentities($result->bookid).'" onclick="return confirm(\'Mark payment as paid?\')">Mark Paid</a>';
            echo ' | <span style="color:gray;cursor:help" title="You must mark payment as paid before confirming">Confirm</span>';
        } 
        elseif (($result->paymentstatus == 'Paid' || $result->paymentmethod == 'Online') && ($bookedSlots + 1) <= $maxSlots) {
            echo '<a href="manage-bookings.php?bckid='.htmlentities($result->bookid).'" onclick="return confirm(\'Do you really want to confirm this booking?\')">Confirm</a>';
        } 
        elseif (($result->paymentstatus == 'Paid' || $result->paymentmethod == 'Online') && ($bookedSlots + 1) > $maxSlots) {
            echo '<span style="color:red;">Slots Full</span>';
        }
        echo ' | <a href="javascript:void(0);" class="cancel-booking-btn" 
            data-bookid="'.htmlentities($result->bookid).'" 
            data-paymentmethod="'.htmlentities($result->paymentmethod).'" 
            data-paymentstatus="'.htmlentities($result->paymentstatus).'">Cancel</a>';
    } 
    elseif ($result->status == 1) {
        echo '<a href="javascript:void(0);" class="cancel-booking-btn" 
            data-bookid="'.htmlentities($result->bookid).'" 
            data-paymentmethod="'.htmlentities($result->paymentmethod).'" 
            data-paymentstatus="'.htmlentities($result->paymentstatus).'">Cancel</a>';
    } 
    else {
        echo 'Cancelled';
    }
    ?>
</td>
</tr>
<?php } } else { ?>
<tr>
    <td colspan="12">No Bookings Found</td>
</tr>
<?php } ?>
</tbody>
</table>
    </div>
</div>
</div>
</div>
</div>
<?php include('includes/sidebarmenu.php');?>
<div class="clearfix"></div>        
</div>
<script>
var toggle = true;
$(".sidebar-icon").click(function() {             
    if (toggle) {
        $(".page-container").addClass("sidebar-collapsed").removeClass("sidebar-collapsed-back");
        $("#menu span").css({"position":"absolute"});
    } else {
        $(".page-container").removeClass("sidebar-collapsed").addClass("sidebar-collapsed-back");
        setTimeout(function() {
            $("#menu span").css({"position":"relative"});
        }, 400);
    }             
    toggle = !toggle;
});
</script>
<?php include('includes/footer.php');?>
<script src="js/bootstrap.min.js"></script>
</body>
</html>