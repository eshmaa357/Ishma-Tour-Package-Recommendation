<?php
session_start();
include('includes/config.php');
error_reporting(E_ALL); 

file_put_contents('debug.log', "Form submitted at " . date('Y-m-d H:i:s') . "\n", FILE_APPEND);
file_put_contents('debug.log', "POST data: " . print_r($_POST, true) . "\n", FILE_APPEND);

if (isset($_POST['submit'])) {
    $fname = trim($_POST['fname'] ?? '');
    $mnumber = trim($_POST['mobilenumber'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($fname)) {
        $_SESSION['msg'] = "Full name is required.";
        file_put_contents('debug.log', "Empty name\n", FILE_APPEND);
        header('location:thankyou.php');
        exit;
    }
    if (empty($email)) {
        $_SESSION['msg'] = "Email address is required.";
        file_put_contents('debug.log', "Empty email\n", FILE_APPEND);
        header('location:thankyou.php');
        exit;
    }
    if (empty($mnumber)) {
        $_SESSION['msg'] = "Mobile number is required.";
        file_put_contents('debug.log', "Empty mobile number\n", FILE_APPEND);
        header('location:thankyou.php');
        exit;
    }
    if (empty($password)) {
        $_SESSION['msg'] = "Password is required.";
        file_put_contents('debug.log', "Empty password\n", FILE_APPEND);
        header('location:thankyou.php');
        exit;
    }

    if (!preg_match("/^[a-zA-Z\s]{2,50}$/", $fname)) {
        $_SESSION['msg'] = "Please enter a valid name (2-50 characters, letters and spaces only).";
        file_put_contents('debug.log', "Name validation failed: $fname\n", FILE_APPEND);
        header('location:thankyou.php');
        exit;
    }

    if (!preg_match("/^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]{2,}\.[a-zA-Z]{2,}$/", $email)) {
        $_SESSION['msg'] = "Please enter a valid email address (e.g., user@gmail.com or user@yahoo.com).";
        file_put_contents('debug.log', "Email validation failed: $email\n", FILE_APPEND);
        header('location:thankyou.php');
        exit;
    }

    // Mobile validation: Exactly 10 digits starting with 9 or +977 followed by 10 digits starting with 9
    if (!preg_match("/^(?:\+977)?[9][0-9]{9}$/", $mnumber)) {
        $_SESSION['msg'] = "Please enter a valid 10-digit mobile number starting with 9 (with or without +977).";
        file_put_contents('debug.log', "Mobile validation failed: $mnumber\n", FILE_APPEND);
        header('location:thankyou.php');
        exit;
    }

    // Password validation: Minimum 6 characters
    if (strlen($password) < 6) {
        $_SESSION['msg'] = "Password must be at least 6 characters long.";
        file_put_contents('debug.log', "Password validation failed: too short\n", FILE_APPEND);
        header('location:thankyou.php');
        exit;
    }

    // Check if email already exists
    $sql = "SELECT EmailId FROM tblusers WHERE EmailId = :email";
    $query = $dbh->prepare($sql);
    $query->bindParam(':email', $email, PDO::PARAM_STR);
    $query->execute();

    if ($query->rowCount() > 0) {
        $_SESSION['msg'] = "This email is already registered.";
        file_put_contents('debug.log', "Email already registered: $email\n", FILE_APPEND);
        header('location:thankyou.php');
        exit;
    }

    // Insert new user
    $password = md5($password); // Hash password after validation
    $sql = "INSERT INTO tblusers(FullName,MobileNumber,EmailId,Password) VALUES(:fname,:mnumber,:email,:password)";
    $query = $dbh->prepare($sql);
    $query->bindParam(':fname', $fname, PDO::PARAM_STR);
    $query->bindParam(':mnumber', $mnumber, PDO::PARAM_STR);
    $query->bindParam(':email', $email, PDO::PARAM_STR);
    $query->bindParam(':password', $password, PDO::PARAM_STR);
    $query->execute();

    $lastInsertId = $dbh->lastInsertId();
    if ($lastInsertId) {
        $_SESSION['msg'] = "You are successfully registered. Now you can login.";
        file_put_contents('debug.log', "User registered successfully: $email\n", FILE_APPEND);
        header('location:thankyou.php');
        exit;
    } else {
        $_SESSION['msg'] = "Something went wrong. Please try again.";
        file_put_contents('debug.log', "Database insertion failed\n", FILE_APPEND);
        header('location:thankyou.php');
        exit;
    }
}
?>