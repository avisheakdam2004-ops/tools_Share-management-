<?php
require_once 'db_connect.php';
if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {
    header('Location: ' . dashboard_url($_SESSION['role']));
    exit;
}
header('Location: login.php');
exit;
?>
