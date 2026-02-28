<?php
include 'database.php';

if (!isset($_GET['id'])) {
    header("Location: indexbahanbaku.php");
    exit;
}
$id = intval($_GET['id']);

// (Opsional) cek relasi ke tabel lain sebelum hapus — di sini langsung hapus
$stmt = $conn->prepare("DELETE FROM bahan_baku WHERE id_bahan = ?");
$stmt->bind_param("i", $id);
if ($stmt->execute()) {
    $stmt->close();
    header("Location: indexbahanbaku.php");
    exit;
} else {
    echo "Gagal menghapus: " . htmlspecialchars($conn->error);
}
