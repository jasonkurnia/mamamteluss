<?php
include 'database.php';
if (!isset($_GET['id'])) { header("Location: indexbom.php"); exit; }
$id = intval($_GET['id']);

// Hapus bom (cascade akan hapus detail)
$stmt = $conn->prepare("DELETE FROM bom WHERE id_bom = ?");
$stmt->bind_param("i", $id);
if ($stmt->execute()) {
    $stmt->close();
    header("Location: indexbom.php");
    exit;
} else {
    echo "Gagal menghapus: " . htmlspecialchars($conn->error);
}
