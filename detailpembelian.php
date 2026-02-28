<?php
include 'database.php';
include 'admin_header.php';

if (!isset($_GET['id'])) {
    header("Location: indexpembelian.php");
    exit;
}
$id = intval($_GET['id']);

$hdr = $conn->query("
    SELECT pb.*, s.nama_supplier
    FROM pembelian_bahan_baku pb
    LEFT JOIN supplier s ON s.id_supplier = pb.id_supplier
    WHERE pb.id_pembelian = $id
    LIMIT 1
")->fetch_assoc();

if (!$hdr) {
    echo "Pembelian tidak ditemukan";
    exit;
}

$items = $conn->query("
    SELECT dp.*, b.nama_bahan
    FROM detail_pembelian dp
    LEFT JOIN bahan_baku b ON b.id_bahan = dp.id_bahan
    WHERE dp.id_pembelian = $id
");

?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Detail Pembelian #<?= $id ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>.container-card{max-width:900px;margin:28px auto}</style>
</head>
<body>
<div class="container-card">
    <a href="pembayaransupplier.php" class="btn btn-outline-secondary mb-3">&larr; Back</a>

    <div class="card p-4 mb-3">
        <h4>Detail Pembelian</h4>
        <div class="row">
            <div class="col-md-6">
                <p><strong>Supplier:</strong> <?= htmlspecialchars($hdr['nama_supplier'] ?? '-') ?></p>
                <p><strong>Tanggal:</strong> <?= htmlspecialchars($hdr['tanggal_pembelian']) ?></p>
            </div>
            <div class="col-md-6 text-end">
                <p><strong>Status:</strong> <?= htmlspecialchars($hdr['status_pembelian']) ?></p>
                <p><strong>Total:</strong> Rp <?= number_format($hdr['total_pembelian'] ?? 0,0,',','.') ?></p>
            </div>
        </div>
    </div>

    <div class="card p-4">
        <h5>Item</h5>
        <div class="table-responsive">
            <table class="table table-bordered">
                <thead class="table-light">
                    <tr><th>#</th><th>Bahan</th><th>Qty</th><th>Harga Satuan</th><th>Subtotal</th></tr>
                </thead>
                <tbody>
                    <?php $no=1; while($row = $items->fetch_assoc()): ?>
                        <tr>
                            <td><?= $no++ ?></td>
                            <td><?= htmlspecialchars($row['nama_bahan'] ?? '-') ?></td>
                            <td><?= $row['qty'] ?></td>
                            <td>Rp <?= number_format($row['harga_satuan'],0,',','.') ?></td>
                            <td>Rp <?= number_format($row['subtotal'],0,',','.') ?></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>
</body>
</html>
<?php include 'admin_footer.php'; ?>