<?php
include 'database.php';

// Jika POST bulk delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_delete'])) {
    $ids = $_POST['ids'] ?? [];
    if (!is_array($ids) || count($ids) === 0) {
        header("Location: indexpembelian.php?msg=no_change");
        exit;
    }

    // sanitize integers
    $ids_clean = array_map('intval', $ids);
    $placeholders = implode(',', array_fill(0, count($ids_clean), '?'));

    // 1) hapus detail_pembelian
    $types = str_repeat('i', count($ids_clean));
    $sql1 = "DELETE FROM detail_pembelian WHERE id_pembelian IN ($placeholders)";
    $stmt1 = $conn->prepare($sql1);
    $stmt1->bind_param($types, ...$ids_clean);
    $stmt1->execute();
    $stmt1->close();

    // 2) hapus pembelian_bahan_baku
    $sql2 = "DELETE FROM pembelian_bahan_baku WHERE id_pembelian IN ($placeholders)";
    $stmt2 = $conn->prepare($sql2);
    $stmt2->bind_param($types, ...$ids_clean);
    $stmt2->execute();
    $affected = $stmt2->affected_rows;
    $stmt2->close();

    $msg = ($affected>0)?'deleted':'no_change';
    header("Location: indexpembelian.php?msg=$msg");
    exit;
}

// Jika GET single delete ?id=...
if (isset($_GET['id'])) {
    $id = intval($_GET['id']);

    // hapus detail terlebih dahulu
    $stmt = $conn->prepare("DELETE FROM detail_pembelian WHERE id_pembelian = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();

    $stmt2 = $conn->prepare("DELETE FROM pembelian_bahan_baku WHERE id_pembelian = ?");
    $stmt2->bind_param("i", $id);
    $stmt2->execute();
    $affected = $stmt2->affected_rows;
    $stmt2->close();

    $msg = ($affected>0)?'deleted':'no_change';
    header("Location: indexpembelian.php?msg=$msg");
    exit;
}

// fallback
header("Location: indexpembelian.php");
exit;
