<?php
session_start();
include 'database.php';

/* FUNGSI BANTU JARAK & ONGKIR */

function haversineDistanceKm($lat1, $lon1, $lat2, $lon2)
{
    $earthRadius = 6371;
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);

    $a = sin($dLat / 2) * sin($dLat / 2) +
         cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
         sin($dLon / 2) * sin($dLon / 2);

    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    return $earthRadius * $c;
}

function hitungOngkirDariJarak($jarakKm)
{
    if ($jarakKm <= 0) return 10000;
    if ($jarakKm <= 3) return 10000;
    return 10000 + (ceil($jarakKm - 3) * 2000);
}


if (!isset($_SESSION['id_user'])) {
    header("Location: login.php");
    exit;
}

$id_user = (int)$_SESSION['id_user'];

/* CART */
$cart = $_SESSION['cart'] ?? [];
if (empty($cart)) {
    header("Location: cart.php");
    exit;
}

/* HITUNG TOTAL PRODUK & ESTIMASI PREORDER */
$total_produk = 0;
$total_estimasi_preorder = 0;

foreach ($cart as $c) {
    $subtotal = isset($c['subtotal'])
        ? (float)$c['subtotal']
        : ((float)$c['harga'] * (int)$c['qty']);

    $total_produk += $subtotal;
    $total_estimasi_preorder += (int)($c['estimasi_preorder'] ?? 0);
}

/* DATA TOKO */
$tokoLat = $tokoLng = null;
$tokoRes = mysqli_query($conn, "SELECT lat, lng FROM toko LIMIT 1");
if ($tokoRes && mysqli_num_rows($tokoRes) > 0) {
    $t = mysqli_fetch_assoc($tokoRes);
    $tokoLat = (float)$t['lat'];
    $tokoLng = (float)$t['lng'];
}

/*  ALAMAT USER */
$addresses = [];
$addrQ = mysqli_prepare($conn, "SELECT * FROM alamat WHERE user_id=? ORDER BY is_primary DESC");
mysqli_stmt_bind_param($addrQ, 'i', $id_user);
mysqli_stmt_execute($addrQ);
$r = mysqli_stmt_get_result($addrQ);
while ($row = mysqli_fetch_assoc($r)) {
    $addresses[] = $row;
}
mysqli_stmt_close($addrQ);

$defaultAlamatId = $addresses[0]['id_alamat'] ?? 0;

/* ONGKIR AWAL*/
$ongkir = 10000;
if (!empty($addresses) && $tokoLat && $tokoLng) {
    $a = $addresses[0];
    if (!empty($a['lat']) && !empty($a['lng'])) {
        $jarak = haversineDistanceKm($tokoLat, $tokoLng, $a['lat'], $a['lng']);
        $ongkir = hitungOngkirDariJarak($jarak);
    }
}

$total_all = $total_produk + $ongkir;
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Pre Order - Mamamteluss</title>
<meta name="viewport" content="width=device-width, initial-scale=1">

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
</head>
<body>

<?php include 'navbar.php'; ?>

<div class="container my-4">
<h3 class="fw-bold mb-4">Pre Order</h3>

<form method="POST" action="pembayaran.php">

<!--  LIST PRODUK  -->
<div class="card mb-4">
<div class="card-body">
<h5 class="fw-bold mb-3">Produk yang Dipesan</h5>

<?php foreach ($cart as $item): 
    $preorder_qty = (int)($item['preorder_qty'] ?? 0);
    $estimasi     = (int)($item['estimasi_preorder'] ?? 0);
    $subtotal     = isset($item['subtotal'])
        ? (float)$item['subtotal']
        : ((float)$item['harga'] * (int)$item['qty']);
?>

<div class="d-flex justify-content-between border-bottom pb-2 mb-2">
    <div>
        <strong><?= htmlspecialchars($item['nama_produk']); ?></strong><br>
        Qty: <?= (int)$item['qty']; ?>

        <?php if ($preorder_qty > 0): ?>
        <div class="text-warning small mt-1">
            Pre Order <?= $preorder_qty ?> item
            • Estimasi produksi <?= $estimasi ?> menit
        </div>
        <?php endif; ?>
    </div>
    <div>
        Rp <?= number_format($subtotal, 0, ',', '.'); ?>
    </div>
</div>

<?php endforeach; ?>

</div>
</div>

<!--  RINGKASAN  -->
<div class="card mb-4">
<div class="card-body">
<h5 class="fw-bold">Ringkasan Pembayaran</h5>

<div class="d-flex justify-content-between mt-2">
    <span>Total Produk</span>
    <strong>Rp <?= number_format($total_produk, 0, ',', '.'); ?></strong>
</div>

<div class="d-flex justify-content-between mt-2">
    <span>Ongkir</span>
    <strong>Rp <?= number_format($ongkir, 0, ',', '.'); ?></strong>
</div>

<?php if ($total_estimasi_preorder > 0): ?>
<div class="d-flex justify-content-between mt-2">
    <span>Estimasi Produksi</span>
    <strong class="text-warning">
        ± <?= $total_estimasi_preorder ?> menit
    </strong>
</div>
<?php endif; ?>

<hr>

<div class="d-flex justify-content-between">
    <span class="fw-bold">TOTAL</span>
    <strong class="text-danger">
        Rp <?= number_format($total_all, 0, ',', '.'); ?>
    </strong>
</div>

</div>
</div>

<button type="submit" class="btn btn-success w-100 py-3">
    Lanjut ke Pembayaran
</button>

</form>
</div>

</body>
</html>
