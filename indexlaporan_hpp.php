<?php
// indexlaporan_hpp.php
session_start();
include 'database.php';
include 'hpp_helper.php';

// Auth Admin
if (!isset($_SESSION['id_user']) || $_SESSION['id_role'] != 1) {
    header("Location: index.php");
    exit;
}

$adminName = isset($_SESSION['nama']) ? htmlspecialchars($_SESSION['nama']) : 'Admin';

// ================== FILTER ==================
$produk_id  = isset($_GET['produk_id']) ? (int)$_GET['produk_id'] : 0;
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : '';
$end_date   = isset($_GET['end_date']) ? $_GET['end_date'] : '';
$export     = isset($_GET['export']) ? $_GET['export'] : '';

// Default: 30 hari terakhir
if ($start_date === '' || $end_date === '') {
    $end_date   = date('Y-m-d');
    $start_date = date('Y-m-d', strtotime('-29 days'));
}

// ================== DROPDOWN PRODUK ==================
$produkList = [];
$resPro = mysqli_query($conn, "SELECT id_produk, nama_produk FROM produk ORDER BY nama_produk ASC");
while ($row = mysqli_fetch_assoc($resPro)) {
    $produkList[] = $row;
}

// ================== AMBIL DATA HPP ==================
$hppData = getHPPProduk($conn, $produk_id, $start_date, $end_date);
$batchData = getHPPPerBatch($conn, $produk_id, $start_date, $end_date);
$labaData = hitungLabaKotor($conn, $produk_id, $start_date, $end_date);

// ================== RINGKASAN ==================
$total_produksi = 0;
$total_biaya_produksi = 0;
$total_penjualan = 0;
$total_laba = 0;

foreach ($hppData as $h) {
    $total_produksi += $h['total_qty_produksi'];
    $total_biaya_produksi += $h['total_biaya_produksi'];
}

foreach ($labaData as $l) {
    $total_penjualan += $l['total_penjualan'];
    $total_laba += $l['laba_kotor'];
}

// ================== EXPORT EXCEL ==================
if ($export === 'excel') {
    header("Content-Type: application/vnd.ms-excel");
    header("Content-Disposition: attachment; filename=laporan_hpp_" . date('Ymd_His') . ".xls");
    header("Pragma: no-cache");
    header("Expires: 0");

    echo "LAPORAN HPP (Harga Pokok Produksi)\n";
    echo "Periode: $start_date s/d $end_date\n\n";
    
    echo "Produk\tQty Produksi\tTotal Biaya\tHPP/Unit\tHarga Jual\tMargin\tMargin %\n";
    foreach ($hppData as $h) {
        echo $h['nama_produk'] . "\t" .
             $h['total_qty_produksi'] . "\t" .
             $h['total_biaya_produksi'] . "\t" .
             $h['hpp_per_unit'] . "\t" .
             $h['harga_jual'] . "\t" .
             $h['margin'] . "\t" .
             $h['margin_persen'] . "%\n";
    }
    exit;
}

include 'admin_header.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Laporan HPP - Mamamteluss</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
<style>
body { background:#fff8fb; }
.card-summary { min-height:110px; }
.admin-welcome { font-size:1rem; color:#6b3b3b; }
.table td, .table th { vertical-align:middle; }
.badge-margin { font-size:0.9rem; padding:0.4rem 0.6rem; }
.profit-positive { color: #198754; font-weight:600; }
.profit-negative { color: #dc3545; font-weight:600; }
</style>
</head>
<body>

<div class="container my-4">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h3 class="mb-0">📊 Laporan HPP (Harga Pokok Produksi)</h3>
            <div class="admin-welcome">
                Selamat datang, <strong><?= $adminName ?></strong>
            </div>
        </div>
        <div>
            <a href="indexlaporan.php" class="btn btn-outline-secondary me-2">
                <i class="bi bi-arrow-left"></i> Kembali ke Laporan Penjualan
            </a>
            <button type="button" class="btn btn-outline-primary me-2" onclick="window.print()">
                <i class="bi bi-printer"></i> Cetak
            </button>
            <a href="?<?= http_build_query([
                    'produk_id'  => $produk_id,
                    'start_date' => $start_date,
                    'end_date'   => $end_date,
                    'export'     => 'excel'
                ]) ?>"
               class="btn btn-success">
                <i class="bi bi-file-earmark-spreadsheet"></i> Export Excel
            </a>
        </div>
    </div>

    <!-- FILTER -->
    <div class="card mb-4 shadow-sm">
        <div class="card-body">
            <form class="row g-3 align-items-end" method="get">
                <div class="col-md-4">
                    <label class="form-label">Periode</label>
                    <div class="d-flex gap-2">
                        <input type="date" name="start_date" class="form-control" 
                               value="<?= htmlspecialchars($start_date) ?>">
                        <span class="align-self-center">s/d</span>
                        <input type="date" name="end_date" class="form-control" 
                               value="<?= htmlspecialchars($end_date) ?>">
                    </div>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Produk</label>
                    <select name="produk_id" class="form-select">
                        <option value="0">Semua Produk</option>
                        <?php foreach ($produkList as $p): ?>
                            <option value="<?= (int)$p['id_produk'] ?>" 
                                <?= $produk_id == $p['id_produk'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($p['nama_produk']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4 text-end">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-search"></i> Tampilkan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- RINGKASAN -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card card-summary shadow-sm p-3">
                <h6 class="mb-1 text-muted">Total Produksi</h6>
                <h4 class="mb-0"><?= number_format($total_produksi) ?> pcs</h4>
                <small class="text-muted">Batch selesai</small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card card-summary shadow-sm p-3">
                <h6 class="mb-1 text-muted">Total Biaya Produksi</h6>
                <h4 class="mb-0">Rp <?= number_format($total_biaya_produksi, 0, ',', '.') ?></h4>
                <small class="text-muted">Bahan + Operasional</small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card card-summary shadow-sm p-3">
                <h6 class="mb-1 text-muted">Total Penjualan</h6>
                <h4 class="mb-0">Rp <?= number_format($total_penjualan, 0, ',', '.') ?></h4>
                <small class="text-muted">Lunas & terproses</small>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card card-summary shadow-sm p-3">
                <h6 class="mb-1 text-muted">Laba Kotor</h6>
                <h4 class="mb-0 <?= $total_laba >= 0 ? 'profit-positive' : 'profit-negative' ?>">
                    Rp <?= number_format($total_laba, 0, ',', '.') ?>
                </h4>
                <small class="text-muted">
                    <?php 
                    $margin_total = $total_penjualan > 0 
                        ? (($total_laba / $total_penjualan) * 100) 
                        : 0;
                    ?>
                    Margin: <?= number_format($margin_total, 1) ?>%
                </small>
            </div>
        </div>
    </div>

    <!-- TABEL HPP PER PRODUK -->
    <div class="card mb-4 shadow-sm">
        <div class="card-body">
            <h5 class="mb-3">📦 HPP per Produk</h5>
            <div class="table-responsive">
                <table class="table table-bordered table-striped align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Produk</th>
                            <th class="text-end">Qty Produksi</th>
                            <th class="text-end">Total Biaya</th>
                            <th class="text-end">HPP / Unit</th>
                            <th class="text-end">Harga Jual</th>
                            <th class="text-end">Margin</th>
                            <th class="text-center">Margin %</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!empty($hppData)): ?>
                        <?php foreach ($hppData as $h): ?>
                            <tr>
                                <td><?= htmlspecialchars($h['nama_produk']) ?></td>
                                <td class="text-end"><?= number_format($h['total_qty_produksi']) ?> pcs</td>
                                <td class="text-end">Rp <?= number_format($h['total_biaya_produksi'], 0, ',', '.') ?></td>
                                <td class="text-end">Rp <?= number_format($h['hpp_per_unit'], 0, ',', '.') ?></td>
                                <td class="text-end">Rp <?= number_format($h['harga_jual'], 0, ',', '.') ?></td>
                                <td class="text-end <?= $h['margin'] >= 0 ? 'profit-positive' : 'profit-negative' ?>">
                                    Rp <?= number_format($h['margin'], 0, ',', '.') ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge badge-margin <?= $h['margin_persen'] >= 0 ? 'bg-success' : 'bg-danger' ?>">
                                        <?= number_format($h['margin_persen'], 1) ?>%
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted">
                                Tidak ada data produksi pada periode yang dipilih
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="alert alert-info mt-3">
                <strong>📌 Catatan:</strong>
                <ul class="mb-0 mt-2">
                    <li><strong>HPP / Unit</strong> = Total Biaya Produksi ÷ Qty Produksi</li>
                    <li><strong>Margin</strong> = Harga Jual - HPP per Unit</li>
                    <li><strong>Margin %</strong> = (Margin ÷ Harga Jual) × 100%</li>
                </ul>
            </div>
        </div>
    </div>

    <!-- TABEL LABA KOTOR -->
    <div class="card mb-4 shadow-sm">
        <div class="card-body">
            <h5 class="mb-3">💰 Analisis Laba Kotor (Penjualan vs HPP)</h5>
            <div class="table-responsive">
                <table class="table table-bordered table-striped align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Produk</th>
                            <th class="text-end">Qty Terjual</th>
                            <th class="text-end">Total Penjualan</th>
                            <th class="text-end">HPP / Unit</th>
                            <th class="text-end">Total HPP</th>
                            <th class="text-end">Laba Kotor</th>
                            <th class="text-center">Margin %</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!empty($labaData)): ?>
                        <?php foreach ($labaData as $l): ?>
                            <tr>
                                <td><?= htmlspecialchars($l['nama_produk']) ?></td>
                                <td class="text-end"><?= number_format($l['qty_terjual']) ?> pcs</td>
                                <td class="text-end">Rp <?= number_format($l['total_penjualan'], 0, ',', '.') ?></td>
                                <td class="text-end">Rp <?= number_format($l['hpp_per_unit'], 0, ',', '.') ?></td>
                                <td class="text-end">Rp <?= number_format($l['hpp_total'], 0, ',', '.') ?></td>
                                <td class="text-end <?= $l['laba_kotor'] >= 0 ? 'profit-positive' : 'profit-negative' ?>">
                                    Rp <?= number_format($l['laba_kotor'], 0, ',', '.') ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge badge-margin <?= $l['margin_persen'] >= 0 ? 'bg-success' : 'bg-danger' ?>">
                                        <?= number_format($l['margin_persen'], 1) ?>%
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted">
                                Tidak ada data penjualan pada periode yang dipilih
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="alert alert-success mt-3">
                <strong>💡 Insight:</strong>
                <ul class="mb-0 mt-2">
                    <li><strong>Laba Kotor</strong> = Total Penjualan - Total HPP</li>
                    <li>Data ini menunjukkan profitabilitas produk sebelum dikurangi biaya operasional lainnya</li>
                    <li>Margin positif menunjukkan produk menguntungkan</li>
                </ul>
            </div>
        </div>
    </div>

    <!-- TABEL HPP PER BATCH (DETAIL) -->
    <div class="card mb-4 shadow-sm">
        <div class="card-body">
            <h5 class="mb-3">🗂️ HPP per Batch Production</h5>
            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle table-sm">
                    <thead class="table-light">
                        <tr>
                            <th>Kode Batch</th>
                            <th>Produk</th>
                            <th class="text-end">Qty</th>
                            <th class="text-end">Total Biaya</th>
                            <th class="text-end">HPP / Unit</th>
                            <th class="text-center">Tanggal Selesai</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!empty($batchData)): ?>
                        <?php foreach ($batchData as $b): ?>
                            <tr>
                                <td><code><?= htmlspecialchars($b['kode_batch']) ?></code></td>
                                <td><?= htmlspecialchars($b['nama_produk']) ?></td>
                                <td class="text-end"><?= number_format($b['qty_produksi']) ?></td>
                                <td class="text-end">Rp <?= number_format($b['total_biaya'], 0, ',', '.') ?></td>
                                <td class="text-end">Rp <?= number_format($b['hpp_per_unit'], 0, ',', '.') ?></td>
                                <td class="text-center">
                                    <?= date('d/m/Y', strtotime($b['tanggal_selesai'])) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted">
                                Tidak ada batch selesai pada periode yang dipilih
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php include 'admin_footer.php'; ?>