<?php
session_start();
include 'database.php';
if (!isset($_SESSION['id_user'])) { header("Location: login.php"); exit; }
$userId = intval($_SESSION['id_user']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: indexaddress.php"); exit;
}
$id = intval($_POST['id'] ?? 0);
if ($id <= 0) { header("Location: indexaddress.php?msg=" . urlencode("Invalid ID")); exit; }


$stmt = mysqli_prepare($conn, "SELECT is_primary FROM alamat WHERE id_alamat = ? AND user_id = ?");
mysqli_stmt_bind_param($stmt, 'ii', $id, $userId);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$row = mysqli_fetch_assoc($res);
mysqli_stmt_close($stmt);
if (!$row) {
    header("Location: indexaddress.php?msg=" . urlencode("Alamat tidak ditemukan")); exit;
}

$is_primary = intval($row['is_primary']);


$del = mysqli_prepare($conn, "DELETE FROM alamat WHERE id_alamat = ? AND user_id = ?");
mysqli_stmt_bind_param($del, 'ii', $id, $userId);
$ok = mysqli_stmt_execute($del);
mysqli_stmt_close($del);

if ($ok) {
    if ($is_primary) {
        $q = mysqli_prepare($conn, "SELECT id_alamat FROM alamat WHERE user_id = ? ORDER BY created_at DESC LIMIT 1");
        mysqli_stmt_bind_param($q, 'i', $userId);
        mysqli_stmt_execute($q);
        $r = mysqli_stmt_get_result($q);
        $next = mysqli_fetch_assoc($r);
        mysqli_stmt_close($q);
        if ($next) {
            $upd = mysqli_prepare($conn, "UPDATE alamat SET is_primary = 1 WHERE id_alamat = ?");
            mysqli_stmt_bind_param($upd, 'i', $next['id_alamat']);
            mysqli_stmt_execute($upd);
            mysqli_stmt_close($upd);
        }
    }

    header("Location: indexaddress.php?msg=" . urlencode("Alamat dihapus."));
    exit;
} else {
    header("Location: indexaddress.php?msg=" . urlencode("Gagal menghapus alamat."));
    exit;
}
