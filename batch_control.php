<?php
session_start();
include 'database.php';

if (!isset($_SESSION['id_user']) || $_SESSION['id_role'] != 1) {
    header("Location: index.php"); exit;
}

$id = intval($_POST['batch_id']);
$action = $_POST['action'];

if ($action === 'start') {
    $conn->query("
        UPDATE batch_production 
        SET status_batch='Sedang Diproduksi',
            tanggal_mulai = CASE 
                WHEN tanggal_mulai IS NULL THEN NOW() 
                ELSE tanggal_mulai 
            END
        WHERE id_batch_production=$id
    ");
}

if ($action === 'pause') {
    $conn->query("UPDATE batch_production SET status_batch='Pause' WHERE id_batch_production=$id");
}

if ($action === 'stop') {
    $conn->query("UPDATE batch_production SET status_batch='Dibatalkan' WHERE id_batch_production=$id");
}

header("Location: indexbatch.php");