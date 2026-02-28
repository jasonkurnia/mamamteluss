<?php
session_start();
include 'database.php';
if (!isset($_SESSION['id_user']) || !isset($_SESSION['id_role']) || $_SESSION['id_role'] != 1) {
    header("Location: index.php"); exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header("Location: indexqc.php"); exit; }

$produksi_id = intval($_POST['produksi_id'] ?? 0);
$qty_lolos = intval($_POST['qty_lolos'] ?? 0);
$qty_gagal = intval($_POST['qty_gagal'] ?? 0);
$catatan = trim($_POST['catatan'] ?? '');

if ($produksi_id <= 0) { header("Location: indexqc.php?msg=" . urlencode("Produksi tidak valid")); exit; }

$q = mysqli_query($conn, "SELECT * FROM produksi WHERE id_produksi = $produksi_id");
$pr = mysqli_fetch_assoc($q);
if (!$pr) { header("Location: indexqc.php?msg=" . urlencode("Produksi tidak ditemukan")); exit; }

if (($qty_lolos + $qty_gagal) != intval($pr['qty_produksi'])) {
    header("Location: qc_create.php?produksi_id=$produksi_id&msg=" . urlencode("Qty Lolos + Gagal harus sama dengan qty produksi")); exit;
}

$id_produk = intval($pr['produk_id']);
$batch_id = intval($pr['batch_production_id']);

mysqli_begin_transaction($conn);
try {
    $ins = mysqli_prepare($conn, "INSERT INTO quality_control (produksi_id, qty_lolos, qty_gagal, catatan) VALUES (?, ?, ?, ?)");
    mysqli_stmt_bind_param($ins, 'iiis', $produksi_id, $qty_lolos, $qty_gagal, $catatan);
    if (!mysqli_stmt_execute($ins)) throw new Exception("Gagal menyimpan QC");

    $u = mysqli_prepare($conn, "UPDATE produk SET stok_jadi = stok_jadi + ? WHERE id_produk = ?");
    mysqli_stmt_bind_param($u, 'ii', $qty_lolos, $id_produk);
    if (!mysqli_stmt_execute($u)) throw new Exception("Gagal update stok produk");

    $u2 = mysqli_prepare($conn, "UPDATE batch_production SET status_batch = 'Selesai' WHERE id_batch_production = ?");
    mysqli_stmt_bind_param($u2, 'i', $batch_id);
    mysqli_stmt_execute($u2);

    mysqli_commit($conn);
    header("Location: indexqc.php?msg=" . urlencode("QC tersimpan. Qty lolos: $qty_lolos"));
    exit;
} catch (Exception $e) {
    mysqli_rollback($conn);
    header("Location: qc_create.php?produksi_id=$produksi_id&msg=" . urlencode("Gagal menyimpan QC: " . $e->getMessage()));
    exit;
}
