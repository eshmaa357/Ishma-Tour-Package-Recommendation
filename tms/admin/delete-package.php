<?php
session_start();
// error_reporting(0); // Commented out for debugging purposes.
ini_set('display_errors', 1);
error_reporting(E_ALL);

include('includes/config.php');

// Check if admin is logged in
if(strlen($_SESSION['alogin'])==0) {
    header('location:index.php');
    exit();
}

$msg = '';
$error = '';

if(isset($_GET['pid']) && $_GET['pid'] > 0) {
    $packageId = intval($_GET['pid']); // Sanitize input
    try {
        // Fetch package name before deletion
        $stmt = $dbh->prepare("SELECT PackageName FROM tbltourpackages WHERE PackageId = :pid");
        $stmt->bindParam(':pid', $packageId, PDO::PARAM_INT);
        $stmt->execute();
        $packageName = $stmt->fetchColumn();

        if($packageName) {
            $sql = "DELETE FROM tbltourpackages WHERE PackageId = :pid";
            $query = $dbh->prepare($sql);
            $query->bindParam(':pid', $packageId, PDO::PARAM_INT);
            $query->execute();

            if($query->rowCount() > 0) {
                $msg = "Package '$packageName' deleted successfully.";
            } else {
                $error = "No package deleted. It may have already been removed or the ID is incorrect.";
            }
        } else {
            $error = "Package with ID $packageId not found.";
        }
    } catch(PDOException $e) {
        if ($e->getCode() == '23000') {
            // This is a common error code for foreign key constraints
            $error = "Cannot delete package '$packageName'. There are existing bookings or other data linked to this package.";
        } else {
            $error = "Error deleting package: " . $e->getMessage();
        }
    }
} else {
    $error = "Invalid or missing package ID.";
}

// Redirect with only the relevant message
$redirectUrl = 'managepackages.php';
if ($msg) {
    $redirectUrl .= '?msg=' . urlencode($msg);
} elseif ($error) {
    $redirectUrl .= '?error=' . urlencode($error);
}

header("Location: " . $redirectUrl);
exit();
?>