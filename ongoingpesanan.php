<?php
session_start();
require_once 'database.php';

if (!isset($_SESSION['id_user'])) {
    header("Location: login.php");
    exit;
}

$id_user = intval($_SESSION['id_user']);

// Ambil pesanan yang masih berjalan
$sql = "SELECT 
            p.id_pesanan,
            p.tanggal_pesan,
            p.status_pesanan,
            COALESCE(py.jumlah_bayar, SUM(d.subtotal)) AS total_bayar,
            COALESCE(py.status_pembayaran, 'belum bayar') AS status_pembayaran,
            pg.status_pengiriman
        FROM pesanan p
        LEFT JOIN detail_pesanan d ON d.id_pesanan = p.id_pesanan
        LEFT JOIN pembayaran py ON py.pesanan_id = p.id_pesanan
        LEFT JOIN pengiriman pg ON pg.id_pesanan = p.id_pesanan
        WHERE p.id_user = ?
          AND (pg.status_pengiriman IS NULL OR pg.status_pengiriman <> 'Selesai')
        GROUP BY p.id_pesanan, p.tanggal_pesan, p.status_pesanan, py.jumlah_bayar, py.status_pembayaran, pg.status_pengiriman
        ORDER BY p.tanggal_pesan DESC";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'i', $id_user);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);

$orders = [];
while ($row = mysqli_fetch_assoc($res)) {
    $orders[] = $row;
}
mysqli_stmt_close($stmt);

function badgePayClass($status) {
    switch ($status) {
        case 'lunas': return 'bg-success';
        case 'menunggu verifikasi': return 'bg-warning text-dark';
        default: return 'bg-secondary';
    }
}

function labelStatusShort($statusPengiriman, $statusPesanan) {
    if ($statusPengiriman === 'Selesai') return 'Selesai';
    if ($statusPengiriman === 'Dikirim') return 'Dikirim';
    if ($statusPesanan === 'diproses')   return 'Diproses';
    return 'Diterima';
}
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Pesanan Berjalan - Mamamteluss</title>
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
    .btn-pink{
        background:#ff99bb;
        border-color:#ff99bb;
        color:#fff;
    }
    .btn-pink:hover{
        background:#ff7aa3;
        border-color:#ff7aa3;
        color:#fff;
    }
    .btn-pink-outline{
        background:#fff;
        border-color:#ff99bb;
        color:#ff99bb;
    }
    .btn-pink-outline:hover{
        background:#ff99bb;
        border-color:#ff99bb;
        color:#fff;
    }
</style>
</head>
<body>

<?php if (file_exists('navbar.php')) include 'navbar.php'; ?>

<div class="container my-4">
    <h3 class="fw-bold mb-4">Pesanan Berjalan</h3>

    <?php if (empty($orders)): ?>
        <div class="alert alert-info">
            Belum ada pesanan yang sedang berjalan.
        </div>
        <a href="dashboardpelanggan.php" class="btn btn-primary">Mulai Belanja</a>
    <?php else: ?>

        <div class="list-group">
            <?php foreach ($orders as $o): 
                $statusText = labelStatusShort($o['status_pengiriman'], $o['status_pesanan']);
                $payClass   = badgePayClass($o['status_pembayaran']);
            ?>
                <a href="pesanan.php?id=<?= (int)$o['id_pesanan'] ?>"
                   class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                    <div>
                        <div class="fw-semibold">
                            Pesanan #<?= (int)$o['id_pesanan'] ?>
                        </div>
                        <div class="small text-muted">
                            <?= date('d M Y H:i', strtotime($o['tanggal_pesan'])) ?>
                        </div>
                        <div class="small">
                            Status pesanan: <strong><?= htmlspecialchars($statusText) ?></strong>
                        </div>
                    </div>
                    <div class="text-end">
                        <div class="fw-semibold text-danger">
                            Rp <?= number_format((float)$o['total_bayar'], 0, ',', '.') ?>
                        </div>
                        <span class="badge mt-1 <?= $payClass ?>">
                            <?= htmlspecialchars(ucwords($o['status_pembayaran'])) ?>
                        </span>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>

    <?php endif; ?>

    <div class="mt-4">
        <a href="historypesanan.php" class="btn btn-pink-outline">Lihat History Pesanan</a>
        <a href="dashboardpelanggan.php" class="btn btn-pink ms-2">Kembali ke Dashboard</a>
    </div>

</div>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
