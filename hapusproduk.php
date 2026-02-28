<?php
session_start();
include 'database.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id <= 0) { header("Location: indexproduk.php"); exit; }

$res = $conn->query("SELECT gambar FROM produk WHERE id_produk = $id LIMIT 1");
$row = $res ? $res->fetch_assoc() : null;

if ($conn->query("DELETE FROM produk WHERE id_produk = $id")) {
    if ($row && !empty($row['gambar']) && file_exists('uploads/product/'.$row['gambar'])) {
        @unlink('uploads/product/'.$row['gambar']);
    }
}

header("Location: indexproduk.php");
exit;
