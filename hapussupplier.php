<?php
include 'database.php';

if (!isset($_GET['id'])) {
    header("Location: indexsupplier.php");
    exit;
}

$id = intval($_GET['id']);

$check = $conn->prepare("SELECT COUNT(*) AS cnt FROM pembelian_bahan_baku WHERE id_supplier = ?");
$check->bind_param("i", $id);
$check->execute();

$res = $check->get_result();
$row = $res->fetch_assoc();
$check->close();

if ($row && intval($row['cnt']) > 0) {
    $_SESSION['flash_error'] = "Supplier tidak dapat dihapus karena masih memiliki data pembelian terkait.";
    header("Location: indexsupplier.php");
    exit;
}

$del = $conn->prepare("DELETE FROM supplier WHERE id_supplier = ? LIMIT 1");
$del->bind_param("i", $id);
if ($del->execute()) {
    $del->close();
    header("Location: indexsupplier.php");
    exit;
} else {
    $del->close();
    die("Gagal menghapus supplier: " . htmlspecialchars($conn->error));
}
