<?php
session_start();
include "database.php";

// CEK STATUS PRE ORDER 
$preOrderStatus = 'open'; 
$qConfig = mysqli_query($conn, "SELECT config_value FROM sistem_config WHERE config_key = 'pre_order_status'");
if ($qConfig && $row = mysqli_fetch_assoc($qConfig)) {
    $preOrderStatus = $row['config_value'];
}

// terima id lewat GET atau POST
$id = null;
if (isset($_REQUEST['id'])) $id = intval($_REQUEST['id']);
if (!$id || $id <= 0) {
    header("Location: dashboardpelanggan.php");
    exit;
}

// terima qty (boleh dari GET atau POST). default 1
$qty = 1;
if (isset($_REQUEST['qty'])) {
    $qtemp = intval($_REQUEST['qty']);
    if ($qtemp > 0) $qty = $qtemp;
}

// AMBIL DATA PRODUK + STOK
// Tambahkan stok_jadi untuk validasi
$stmt = $conn->prepare("
    SELECT id_produk, nama_produk, harga, gambar, stok_jadi 
    FROM produk 
    WHERE id_produk = ? 
    LIMIT 1
");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
$product = $res->fetch_assoc();
$stmt->close();

if (!$product) {
    $_SESSION['error_message'] = "Produk tidak ditemukan.";
    header("Location: dashboardpelanggan.php");
    exit;
}

// VALIDASI PRE-ORDER
$stok_jadi = (int)$product['stok_jadi'];

// Jika stok habis dan pre-order ditutup, tolak
if ($stok_jadi <= 0 && $preOrderStatus === 'closed') {
    $_SESSION['error_message'] = "Maaf, Pre-Order sedang ditutup. Produk \"" . htmlspecialchars($product['nama_produk']) . "\" tidak tersedia saat ini.";
    
    // redirect kembali
    $redirect = 'dashboardpelanggan.php';
    if (!empty($_SERVER['HTTP_REFERER'])) {
        $ref = $_SERVER['HTTP_REFERER'];
        if (stripos($ref, basename(__FILE__)) === false) {
            $redirect = $ref;
        }
    }
    header("Location: $redirect");
    exit;
}

// TAMBAHKAN KE CART
if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// jika item sudah ada di cart -> tambah qty, jika belum -> insert
if (isset($_SESSION['cart'][$id])) {
    $_SESSION['cart'][$id]['qty'] += $qty;
} else {
    $_SESSION['cart'][$id] = [
        'id_produk'   => (int)$product['id_produk'],
        'nama_produk' => $product['nama_produk'],
        'harga'       => (float)$product['harga'],
        'gambar'      => $product['gambar'],
        'qty'         => (int)$qty,
        'stok_jadi'   => $stok_jadi 
    ];
}

// update subtotal untuk item tersebut
$_SESSION['cart'][$id]['subtotal'] = $_SESSION['cart'][$id]['qty'] * $_SESSION['cart'][$id]['harga'];

// update badge total item count (jumlah unit, bukan jenis)
$totalUnits = 0;
foreach ($_SESSION['cart'] as $it) {
    $totalUnits += (int)$it['qty'];
}
$_SESSION['cart_count'] = $totalUnits;

$productName = htmlspecialchars($product['nama_produk']);
if ($stok_jadi > 0) {
    $_SESSION['success_message'] = "✓ {$productName} berhasil ditambahkan ke keranjang!";
} else {
    $_SESSION['success_message'] = "✓ {$productName} (Pre-Order) berhasil ditambahkan ke keranjang!";
}

$redirect = 'dashboardpelanggan.php';
if (!empty($_SERVER['HTTP_REFERER'])) {
    $ref = $_SERVER['HTTP_REFERER'];
    if (stripos($ref, basename(__FILE__)) === false) {
        $redirect = $ref;
    }
}

header("Location: $redirect");
exit;