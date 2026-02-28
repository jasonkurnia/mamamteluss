<?php
session_start();
include 'database.php';

if (!isset($_SESSION['id_user']) || !isset($_SESSION['id_role']) || $_SESSION['id_role'] != 1) {
    header("Location: index.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: indexqc.php?msg=" . urlencode("Invalid request method."));
    exit;
}

$id = intval($_POST['id'] ?? 0);
if ($id <= 0) {
    header("Location: indexqc.php?msg=" . urlencode("ID QC tidak valid."));
    exit;
}

// Ambil record QC
$q = mysqli_prepare($conn, "SELECT produksi_id, qty_lolos FROM quality_control WHERE id_quality_control = ?");
mysqli_stmt_bind_param($q, 'i', $id);
mysqli_stmt_execute($q);
$res = mysqli_stmt_get_result($q);
$qc = mysqli_fetch_assoc($res);
mysqli_stmt_close($q);

if (!$qc) {
    header("Location: indexqc.php?msg=" . urlencode("QC tidak ditemukan."));
    exit;
}

$produksi_id = intval($qc['produksi_id']);
$qty_lolos = floatval($qc['qty_lolos']);

// Ambil id_produk dari produksi
$s1 = mysqli_prepare($conn, "SELECT produk_id FROM produksi WHERE id_produksi = ?");
mysqli_stmt_bind_param($s1, 'i', $produksi_id);
mysqli_stmt_execute($s1);
$r1 = mysqli_stmt_get_result($s1);
$prodRow = mysqli_fetch_assoc($r1);
mysqli_stmt_close($s1);

if (!$prodRow) {
    header("Location: indexqc.php?msg=" . urlencode("Data produksi tidak ditemukan untuk QC ini."));
    exit;
}

$id_produk = intval($prodRow['produk_id']);

mysqli_begin_transaction($conn);

try {
    // kunci row produk (SELECT FOR UPDATE)
    $sProd = mysqli_prepare($conn, "SELECT stok_jadi FROM produk WHERE id_produk = ? FOR UPDATE");
    if (!$sProd) throw new Exception("DB error: " . mysqli_error($conn));
    mysqli_stmt_bind_param($sProd, 'i', $id_produk);
    mysqli_stmt_execute($sProd);
    $rProd = mysqli_stmt_get_result($sProd);
    $prodData = mysqli_fetch_assoc($rProd);
    mysqli_stmt_close($sProd);

    if (!$prodData) {
        throw new Exception("Produk terkait tidak ditemukan.");
    }

    $stokSekarang = floatval($prodData['stok_jadi'] ?? 0);

    // cek kecukupan stok untuk dikurangi
    if ($stokSekarang < $qty_lolos - 0.000001) { // toleransi float kecil
        throw new Exception("Stok produk jadi tidak cukup (tersedia: $stokSekarang, diperlukan: $qty_lolos). Cancel QC dibatalkan.");
    }

    // kurangi stok_jadi
    $upd = mysqli_prepare($conn, "UPDATE produk SET stok_jadi = stok_jadi - ? WHERE id_produk = ?");
    if (!$upd) throw new Exception("DB error: " . mysqli_error($conn));
    mysqli_stmt_bind_param($upd, 'di', $qty_lolos, $id_produk);
    if (!mysqli_stmt_execute($upd)) {
        $err = mysqli_error($conn);
        mysqli_stmt_close($upd);
        throw new Exception("Gagal mengurangi stok produk: $err");
    }
    mysqli_stmt_close($upd);

    // hapus record QC
    $del = mysqli_prepare($conn, "DELETE FROM quality_control WHERE id_quality_control = ?");
    if (!$del) throw new Exception("DB error: " . mysqli_error($conn));
    mysqli_stmt_bind_param($del, 'i', $id);
    if (!mysqli_stmt_execute($del)) {
        $err = mysqli_error($conn);
        mysqli_stmt_close($del);
        throw new Exception("Gagal menghapus QC: $err");
    }
    mysqli_stmt_close($del);

    mysqli_commit($conn);
    header("Location: indexqc.php?msg=" . urlencode("QC berhasil dibatalkan dan stok produk dikurangi ($qty_lolos unit)."));
    exit;
} catch (Exception $e) {
    mysqli_rollback($conn);
    $err = $e->getMessage();
    header("Location: indexqc.php?msg=" . urlencode("Gagal cancel QC: " . $err));
    exit;
}
