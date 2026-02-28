<?php
session_start();
include 'database.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id <= 0) {
    header("Location: indexkategori.php"); exit;
}

// ambil nama/gambar untuk dihapus file-nya
$stmt = $conn->prepare("SELECT gambar_kategori FROM kategori WHERE id_kategori = ? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
$row = $res->fetch_assoc();
$stmt->close();

// hapus record
$stmt = $conn->prepare("DELETE FROM kategori WHERE id_kategori = ?");
$stmt->bind_param("i", $id);
if ($stmt->execute()) {
    // hapus file gambar jika ada
    if (!empty($row['gambar_kategori']) && file_exists('uploads/category/'.$row['gambar_kategori'])) {
        @unlink('uploads/category/'.$row['gambar_kategori']);
    }
    $_SESSION['msg'] = "Kategori berhasil dihapus.";
    $_SESSION['msg_type'] = "success";
} else {
    $_SESSION['msg'] = "Gagal menghapus kategori: " . $conn->error;
    $_SESSION['msg_type'] = "danger";
}
$stmt->close();

header("Location: indexkategori.php");
exit;
