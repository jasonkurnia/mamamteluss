<?php
session_start();
include 'database.php';
if (!isset($_SESSION['id_user']) || !isset($_SESSION['id_role']) || $_SESSION['id_role'] !=  1) {
    header("Location: index.php"); exit;
}

$id = intval($_GET['id'] ?? 0);
if ($id <= 0) {
    header("Location: indexbatch.php?msg=" . urlencode("Batch tidak valid")); exit;
}

// cek batch
$stmt = mysqli_prepare($conn, "SELECT * FROM batch_production WHERE id_batch_production = ?");
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$batch = mysqli_fetch_assoc($res);
mysqli_stmt_close($stmt);

if (!$batch) {
    header("Location: indexbatch.php?msg=" . urlencode("Batch tidak ditemukan")); exit;
}

// cek jika ada produksi terkait -> tolak hapus
$q = mysqli_prepare($conn, "SELECT COUNT(*) cnt FROM produksi WHERE batch_production_id = ?");
mysqli_stmt_bind_param($q, 'i', $id);
mysqli_stmt_execute($q);
$r = mysqli_stmt_get_result($q);
$c = mysqli_fetch_assoc($r);
mysqli_stmt_close($q);

if ($c && intval($c['cnt']) > 0) {
    header("Location: indexbatch.php?msg=" . urlencode("Tidak dapat menghapus: ada produksi terkait. Hapus produksi terlebih dahulu.")); exit;
}

// bisa hapus jika status != 'Selesai'
if ($batch['status_batch'] === 'Selesai') {
    header("Location: indexbatch.php?msg=" . urlencode("Tidak dapat menghapus batch yang sudah selesai")); exit;
}

// mulai transaksi: kembalikan stok bahan, hapus histori bahan, hapus detail batch, hapus batch
mysqli_begin_transaction($conn);
try {
    // ambil semua detail_produksi_bahan untuk batch ini
    $s = mysqli_prepare($conn, "SELECT id_detail_produksi, id_bahan, qty_digunakan FROM detail_produksi_bahan WHERE batch_production_id = ?");
    mysqli_stmt_bind_param($s, 'i', $id);
    mysqli_stmt_execute($s);
    $res = mysqli_stmt_get_result($s);
    $details = [];
    while ($row = mysqli_fetch_assoc($res)) $details[] = $row;
    mysqli_stmt_close($s);

    // untuk tiap bahan: kembalikan stok
    $updB = mysqli_prepare($conn, "UPDATE bahan_baku SET stok = stok + ? WHERE id_bahan = ?");
    foreach ($details as $d) {
        $qty = floatval($d['qty_digunakan']);
        $id_bahan = intval($d['id_bahan']);
        mysqli_stmt_bind_param($updB, 'di', $qty, $id_bahan);
        if (!mysqli_stmt_execute($updB)) throw new Exception("Gagal mengembalikan stok bahan ID $id_bahan");
    }
    mysqli_stmt_close($updB);

    // hapus detail_produksi_bahan
    $del1 = mysqli_prepare($conn, "DELETE FROM detail_produksi_bahan WHERE batch_production_id = ?");
    mysqli_stmt_bind_param($del1, 'i', $id);
    mysqli_stmt_execute($del1);
    mysqli_stmt_close($del1);

    // hapus detail_batch_produk
    $del2 = mysqli_prepare($conn, "DELETE FROM detail_batch_produk WHERE id_batch_production = ?");
    mysqli_stmt_bind_param($del2, 'i', $id);
    mysqli_stmt_execute($del2);
    mysqli_stmt_close($del2);

    // hapus batch_production
    $del3 = mysqli_prepare($conn, "DELETE FROM batch_production WHERE id_batch_production = ?");
    mysqli_stmt_bind_param($del3, 'i', $id);
    mysqli_stmt_execute($del3);
    mysqli_stmt_close($del3);

    mysqli_commit($conn);
    header("Location: indexbatch.php?msg=" . urlencode("Batch berhasil dihapus dan stok bahan dikembalikan"));
    exit;
} catch (Exception $e) {
    mysqli_rollback($conn);
    header("Location: indexbatch.php?msg=" . urlencode("Gagal menghapus batch: " . $e->getMessage()));
    exit;
}
