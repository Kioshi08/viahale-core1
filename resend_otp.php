<?php
session_start();
require 'vendor/autoload.php';
require 'includes/db.php'; // your DB connection
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Check if the session has the user
if (!isset($_SESSION['user_id']) || !isset($_SESSION['username']) || !isset($_SESSION['email']) || !isset($_SESSION['otp_token'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$username = $_SESSION['username'];
$email = $_SESSION['email'];
$session_token = $_SESSION['otp_token'];
$otp = rand(100000, 999999);
$otp_expiration = date("Y-m-d H:i:s", strtotime("+5 minutes"));

// Update or insert OTP in otp_sessions table
$stmt = $conn->prepare("SELECT id FROM otp_sessions WHERE user_id = ? AND session_token = ?");
$stmt->bind_param("is", $user_id, $session_token);
$stmt->execute();
$stmt->store_result();

if ($stmt->num_rows > 0) {
    // Update existing session
    $stmt->close();
    $update = $conn->prepare("UPDATE otp_sessions SET otp = ?, otp_expiry = ? WHERE user_id = ? AND session_token = ?");
    $update->bind_param("ssis", $otp, $otp_expiration, $user_id, $session_token);
    $update->execute();
    $update->close();
} else {
    // Insert new session
    $stmt->close();
    $insert = $conn->prepare("INSERT INTO otp_sessions (user_id, session_token, otp, otp_expiry) VALUES (?, ?, ?, ?)");
    $insert->bind_param("isis", $user_id, $session_token, $otp, $otp_expiration);
    $insert->execute();
    $insert->close();
}

// Send OTP email
$mail = new PHPMailer(true);

try {
    $mail->isSMTP();
    $mail->Host       = 'smtp.gmail.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = 'pyketyson42@gmail.com';
    $mail->Password   = 'wbcv upuz dlqf umgu'; // app password
    $mail->SMTPSecure = 'tls';
    $mail->Port       = 587;

    $mail->setFrom('pyketyson42@gmail.com', 'OTP System');
    $mail->addAddress($email);

    $mail->isHTML(true);
    $mail->Subject = 'Your New OTP Code';
    $mail->Body    = "Hello $username,<br><br>Your new OTP code is: <strong>$otp</strong><br>This code will expire in 5 minutes.";

    $mail->send();

    echo "<script>alert('A new OTP has been sent to your email.'); window.location.href='verify_otp.php';</script>";
} catch (Exception $e) {
    echo "OTP could not be sent. Mailer Error: {$mail->ErrorInfo}";
}
?>
