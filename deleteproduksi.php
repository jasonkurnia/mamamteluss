<?php
session_start();
include 'database.php';
if (!isset($_SESSION['id_user']) || !isset($_SESSION['id_role']) || $_SESSION['id_role'] != 1) {
    header("Location: index.php"); exit;
}

$id = intval($_GET['id'] ?? 0);
if ($id <= 0) {
    header("Location: indexproduksi.php?msg=" . urlencode("Produksi tidak valid")); exit;
}

$stmt = mysqli_prepare($conn, "SELECT * FROM produksi WHERE id_produksi = ?");
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$pr = mysqli_fetch_assoc($res);
mysqli_stmt_close($stmt);

if (!$pr) {
    header("Location: indexproduksi.php?msg=" . urlencode("Produksi tidak ditemukan")); exit;
}

// cek QC terkait
$q = mysqli_prepare($conn, "SELECT COUNT(*) cnt FROM quality_control WHERE produksi_id = ?");
mysqli_stmt_bind_param($q, 'i', $id);
mysqli_stmt_execute($q);
$r = mysqli_stmt_get_result($q);
$c = mysqli_fetch_assoc($r);
mysqli_stmt_close($q);
if ($c && intval($c['cnt']) > 0) {
    header("Location: indexproduksi.php?msg=" . urlencode("Tidak dapat menghapus produksi yang sudah memiliki QC. Hapus QC terlebih dahulu.")); exit;
}


$batch_id = intval($pr['batch_production_id']);
mysqli_begin_transaction($conn);
try {
    // set detail_produksi_bahan.id_produksi = NULL untuk baris terkait produksi ini
    $u = mysqli_prepare($conn, "UPDATE detail_produksi_bahan SET id_produksi = NULL WHERE id_produksi = ?");
    mysqli_stmt_bind_param($u, 'i', $id);
    mysqli_stmt_execute($u);
    mysqli_stmt_close($u);

    // hapus produksi
    $d = mysqli_prepare($conn, "DELETE FROM produksi WHERE id_produksi = ?");
    mysqli_stmt_bind_param($d, 'i', $id);
    mysqli_stmt_execute($d);
    mysqli_stmt_close($d);

    // set batch_production status kembali ke 'Sedang Diproduksi' dan kosongkan tanggal_selesai
    if ($batch_id > 0) {
        $upb = mysqli_prepare($conn, "UPDATE batch_production SET status_batch = 'Sedang Diproduksi', tanggal_selesai = NULL WHERE id_batch_production = ?");
        mysqli_stmt_bind_param($upb, 'i', $batch_id);
        mysqli_stmt_execute($upb);
        mysqli_stmt_close($upb);
    }

    mysqli_commit($conn);
    header("Location: indexproduksi.php?msg=" . urlencode("Produksi berhasil dihapus"));
    exit;
} catch (Exception $e) {
    mysqli_rollback($conn);
    header("Location: indexproduksi.php?msg=" . urlencode("Gagal menghapus produksi: " . $e->getMessage()));
    exit;
}
