<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$servername = "localhost";
$username   = "root";
$password   = "";
$dbname     = "toolshare_db";

mysqli_report(MYSQLI_REPORT_OFF);
$conn = new mysqli($servername, $username, $password, $dbname);

if ($conn->connect_error) {
    die("
    <div style='font-family:Segoe UI,sans-serif;max-width:600px;margin:40px auto;padding:24px;border:1px solid #fecdd3;background:#fff1f2;color:#9f1239;border-radius:10px;'>
        <h3 style='margin-top:0;'>Database Connection Failed</h3>
        <p><b>Error:</b> " . htmlspecialchars($conn->connect_error) . "</p>
        <p>Make sure XAMPP MySQL is running and you have imported <b>database.sql</b> into phpMyAdmin.</p>
    </div>");
}

$conn->set_charset("utf8mb4");

function esc($str) {
    return htmlspecialchars((string)$str, ENT_QUOTES, 'UTF-8');
}

function set_flash($type, $message) {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function show_flash() {
    if (!empty($_SESSION['flash'])) {
        $type = $_SESSION['flash']['type'] === 'success' ? 'alert-success' : 'alert-error';
        $msg  = esc($_SESSION['flash']['message']);
        unset($_SESSION['flash']);
        echo "<div class='alert {$type}'>{$msg}</div>";
    }
}

function require_role($allowed_roles) {
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
        set_flash('error', 'Please log in first to access that page.');
        header('Location: login.php');
        exit;
    }
    if (!in_array($_SESSION['role'], (array)$allowed_roles, true)) {
        set_flash('error', 'Access denied for your current role.');
        header('Location: ' . dashboard_url($_SESSION['role']));
        exit;
    }
}

function dashboard_url($role) {
    if ($role === 'admin') return 'admin.php';
    if ($role === 'owner') return 'owner.php';
    return 'renter.php';
}

function badge_class($status) {
    $map = [
        'Available'      => 'badge-success',
        'Approved'       => 'badge-success',
        'Verified'       => 'badge-success',
        'Completed'      => 'badge-success',
        'Paid'           => 'badge-success',
        'Pending'        => 'badge-warning',
        'Pending Review' => 'badge-warning',
        'Rented Out'     => 'badge-warning',
        'Ongoing'        => 'badge-info',
        'Rejected'       => 'badge-danger',
        'Cancelled'      => 'badge-danger',
        'Suspended'      => 'badge-danger',
        'Unavailable'    => 'badge-danger',
        'Flagged'        => 'badge-danger',
        'Failed'         => 'badge-danger',
    ];
    return $map[$status] ?? 'badge-info';
}

function verify_user_password($input_password, $stored_password) {
    if (password_verify($input_password, $stored_password)) {
        return true;
    }
    // Supports plain demo passwords seeded in database.sql
    return hash_equals($stored_password, $input_password);
}
?>
