<?php
session_start();
include 'database.php';

if (!isset($_SESSION['id_user']) || !isset($_SESSION['id_role']) || $_SESSION['id_role'] != 1) {
    header("Location: index.php");
    exit;
}

$flashMessage = '';
$flashType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action']; 
    
    if ($action === 'close') {
        $newStatus = 'closed';
        $msg = "Pre-Order telah DITUTUP. Customer hanya bisa order produk ready stock.";
    } else {
        $newStatus = 'open';
        $msg = "Pre-Order telah DIBUKA. Customer bisa order normal dan pre-order.";
    }
    
    $stmt = mysqli_prepare($conn, "
        INSERT INTO sistem_config (config_key, config_value) 
        VALUES ('pre_order_status', ?)
        ON DUPLICATE KEY UPDATE config_value = ?
    ");
    mysqli_stmt_bind_param($stmt, 'ss', $newStatus, $newStatus);
    
    if (mysqli_stmt_execute($stmt)) {
        $_SESSION['flash_message'] = $msg;
        $_SESSION['flash_type'] = 'success';
    } else {
        $_SESSION['flash_message'] = "Gagal mengubah status pre-order.";
        $_SESSION['flash_type'] = 'danger';
    }
    mysqli_stmt_close($stmt);
}

header("Location: dashboardadmin.php");
exit;