<?php
session_start();
include 'database.php';

if (!isset($_SESSION['id_user']) || !isset($_SESSION['id_role']) || $_SESSION['id_role'] != 1) {
    header("Location: index.php");
    exit;
}

$adminName = isset($_SESSION['nama']) ? htmlspecialchars($_SESSION['nama']) : 'Admin';

// filter tanggal
$produk_id     = isset($_GET['produk_id']) ? (int)$_GET['produk_id'] : 0;
$pelanggan_id  = isset($_GET['pelanggan_id']) ? (int)$_GET['pelanggan_id'] : 0;
$metode        = isset($_GET['metode']) ? trim($_GET['metode']) : '';
$start_date    = isset($_GET['start_date']) ? $_GET['start_date'] : '';
$end_date      = isset($_GET['end_date']) ? $_GET['end_date'] : '';
$export        = isset($_GET['export']) ? $_GET['export'] : ''; // 'excel'

// default date range: 7 hari terakhir
if ($start_date === '' || $end_date === '') {
    $end_date   = date('Y-m-d');
    $start_date = date('Y-m-d', strtotime('-6 days')); // 7 hari (termasuk hari ini)
}

// DROPDOWN DATA (produk & pelanggan)
$produkList = [];
$resPro = mysqli_query($conn, "SELECT id_produk, nama_produk FROM produk ORDER BY nama_produk ASC");
while ($row = mysqli_fetch_assoc($resPro)) {
    $produkList[] = $row;
}

$pelangganList = [];
$resUser = mysqli_query($conn, "SELECT id_user, nama FROM user ORDER BY nama ASC");
while ($row = mysqli_fetch_assoc($resUser)) {
    $pelangganList[] = $row;
}

// QUERY LAPORAN 
$where = [];
$where[] = "pay.status_pembayaran = 'lunas'";
$where[] = "p.status_pesanan IN ('diproses','dikirim')";

$sd_esc = mysqli_real_escape_string($conn, $start_date);
$ed_esc = mysqli_real_escape_string($conn, $end_date);
$where[] = "DATE(p.tanggal_pesan) BETWEEN '{$sd_esc}' AND '{$ed_esc}'";

if ($produk_id > 0) {
    $where[] = "dp.id_produk = " . (int)$produk_id;
}
if ($pelanggan_id > 0) {
    $where[] = "p.id_user = " . (int)$pelanggan_id;
}
if ($metode !== '' && $metode !== 'semua') {
    $metode_esc = mysqli_real_escape_string($conn, $metode);
    $where[] = "pay.metode = '{$metode_esc}'";
}

$whereSQL = implode(' AND ', $where);

// detail per item
$sqlReport = "
    SELECT 
        p.id_pesanan,
        DATE(p.tanggal_pesan) AS tgl,
        p.tanggal_pesan,
        u.nama AS nama_pelanggan,
        pr.id_produk,
        pr.nama_produk,
        dp.jumlah,
        dp.subtotal,
        pay.metode AS metode_bayar,
        pay.status_pembayaran
    FROM pesanan p
    JOIN detail_pesanan dp ON dp.id_pesanan = p.id_pesanan
    JOIN produk pr ON pr.id_produk = dp.id_produk
    JOIN user u   ON u.id_user = p.id_user
    LEFT JOIN pembayaran pay ON pay.pesanan_id = p.id_pesanan
    WHERE {$whereSQL}
    ORDER BY p.tanggal_pesan ASC, p.id_pesanan ASC, pr.nama_produk ASC
";

$resReport = mysqli_query($conn, $sqlReport);

// tampung semua baris untuk dipakai table + grafik + export + forecasting
$reportRows = [];
$dailySales = [];     
$productFreq = [];    

if ($resReport) {
    while ($row = mysqli_fetch_assoc($resReport)) {
        $reportRows[] = $row;

        $tglKey = $row['tgl'];
        $subtotal = (float)$row['subtotal'];
        $qty = (int)$row['jumlah'];
        $pid = (int)$row['id_produk'];

        if (!isset($dailySales[$tglKey])) {
            $dailySales[$tglKey] = 0;
        }
        $dailySales[$tglKey] += $subtotal;

        if (!isset($productFreq[$pid])) {
            $productFreq[$pid] = [
                'nama' => $row['nama_produk'],
                'qty'  => 0
            ];
        }
        $productFreq[$pid]['qty'] += $qty;
    }
}

// sort dailySales by date ascending
ksort($dailySales);

// sort produk terlaris (descending qty)
usort($productFreq, function($a, $b){
    return $b['qty'] <=> $a['qty'];
});

// EXPORT EXCEL
if ($export === 'excel') {
    header("Content-Type: application/vnd.ms-excel");
    header("Content-Disposition: attachment; filename=laporan_penjualan_" . date('Ymd_His') . ".xls");
    header("Pragma: no-cache");
    header("Expires: 0");

    echo "Tanggal\tNo Pesanan\tPelanggan\tProduk\tQty\tSubtotal\tMetode Pembayaran\n";
    foreach ($reportRows as $r) {
        echo $r['tgl'] . "\t" .
             $r['id_pesanan'] . "\t" .
             $r['nama_pelanggan'] . "\t" .
             $r['nama_produk'] . "\t" .
             $r['jumlah'] . "\t" .
             $r['subtotal'] . "\t" .
             $r['metode_bayar'] . "\n";
    }
    exit;
}


// REKOMENDASI PRODUKSI (MA 5 HARI)
include 'rekomendasi_produksi.php';

// RINGKASAN CEPAT
$totalQty = 0;
$totalOmzet = 0;
foreach ($reportRows as $r) {
    $totalQty   += (int)$r['jumlah'];
    $totalOmzet += (float)$r['subtotal'];
}
include 'admin_header.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Laporan Penjualan - Mamamteluss</title>
<meta name="viewport" content="width=device-width,initial-scale=1">

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

<style>
body { background:#fff8fb; }
.menu-btn { min-width:180px; }
.card-summary { min-height:120px; }
.admin-welcome { font-size:1rem; color:#6b3b3b; }
.table td, .table th { vertical-align:middle; }
</style>
</head>
<body>

<div class="container my-4">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h3 class="mb-0">Laporan Penjualan</h3>
            <div class="admin-welcome">
                Selamat datang, <strong><?= $adminName ?></strong>
            </div>
        </div>
        <div>
            <button type="button" class="btn btn-outline-primary me-2" onclick="window.print()">
                <i class="bi bi-file-earmark-pdf"></i> Export PDF / Cetak
            </button>
            <a href="?<?= http_build_query([
                    'produk_id'    => $produk_id,
                    'pelanggan_id' => $pelanggan_id,
                    'metode'       => $metode,
                    'start_date'   => $start_date,
                    'end_date'     => $end_date,
                    'export'       => 'excel'
                ]) ?>"
               class="btn btn-success">
                <i class="bi bi-file-earmark-spreadsheet"></i> Export Excel
            </a>
        </div>
    </div>

    <!-- FILTER -->
    <div class="card mb-4 shadow-sm">
        <div class="card-body">
            <form class="row g-3" method="get">
                <!-- Baris 1: Periode -->
                <div class="col-12">
                    <label class="form-label fw-bold">Periode</label>
                    <div class="row g-2">
                        <div class="col-md-5">
                            <input type="date" name="start_date" class="form-control" 
                                value="<?= htmlspecialchars($start_date) ?>" 
                                placeholder="Tanggal Mulai">
                        </div>
                        <div class="col-md-2 text-center d-flex align-items-center justify-content-center">
                            <span>s/d</span>
                        </div>
                        <div class="col-md-5">
                            <input type="date" name="end_date" class="form-control" 
                                value="<?= htmlspecialchars($end_date) ?>" 
                                placeholder="Tanggal Akhir">
                        </div>
                    </div>
                </div>

                <!-- Baris 2: Filter lainnya -->
                <div class="col-md-4">
                    <label class="form-label">Produk</label>
                    <select name="produk_id" class="form-select">
                        <option value="0">Semua Produk</option>
                        <?php foreach ($produkList as $p): ?>
                            <option value="<?= (int)$p['id_produk'] ?>" <?= $produk_id == $p['id_produk'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($p['nama_produk']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="col-md-4">
                    <label class="form-label">Pelanggan</label>
                    <select name="pelanggan_id" class="form-select">
                        <option value="0">Semua Pelanggan</option>
                        <?php foreach ($pelangganList as $u): ?>
                            <option value="<?= (int)$u['id_user'] ?>" <?= $pelanggan_id == $u['id_user'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($u['nama']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="col-md-3">
                    <label class="form-label">Metode Bayar</label>
                    <select name="metode" class="form-select">
                        <option value="semua" <?= ($metode==='' || $metode==='semua')?'selected':'' ?>>Semua</option>
                        <option value="transfer" <?= $metode==='transfer'?'selected':'' ?>>Transfer</option>
                        <option value="COD" <?= $metode==='COD'?'selected':'' ?>>COD</option>
                    </select>
                </div>
                
                <div class="col-md-1">
                    <label class="form-label">&nbsp;</label>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-search"></i> Filter
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- RINGKASAN CEPAT -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card card-summary shadow-sm p-3">
                <h6 class="mb-1">Total Kuantitas Terjual</h6>
                <h4 class="mb-0"><?= (int)$totalQty ?> pcs</h4>
                <small class="text-muted">Periode: <?= htmlspecialchars($start_date) ?> s/d <?= htmlspecialchars($end_date) ?></small>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card card-summary shadow-sm p-3">
                <h6 class="mb-1">Total Omzet</h6>
                <h4 class="mb-0">Rp <?= number_format($totalOmzet, 0, ',', '.') ?></h4>
                <small class="text-muted">Pesanan lunas & diproses/dikirim</small>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card card-summary shadow-sm p-3">
                <h6 class="mb-2">Rekomendasi Produksi (MA 5 Hari)</h6>
                <?php if (!empty($recommendations)): ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Produk</th>
                                    <th class="text-end">Rata-rata Terjual</th>
                                    <th class="text-end">Stok Saat Ini</th>
                                    <th class="text-end">Disarankan Produksi</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($recommendations as $rec): ?>
                                <tr>
                                    <td><?= htmlspecialchars($rec['nama']) ?></td>
                                    <td class="text-end"><?= $rec['avg'] ?> pcs</td>
                                    <td class="text-end"><?= $rec['stok'] ?> pcs</td>
                                    <td class="text-end">
                                        <span class="badge bg-warning text-dark">
                                            <?= $rec['kurang'] ?> pcs
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <small class="text-muted d-block mt-2">
                        Berdasarkan rata-rata penjualan 5 hari terakhir (Moving Average).
                    </small>
                <?php else: ?>
                    <p class="text-muted mb-0">
                        Tidak ada produk yang perlu direkomendasikan untuk produksi saat ini.
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- CARD HPP RINGKASAN -->
    <div class="row g-3 mb-4">
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="mb-0">💰 HPP (Harga Pokok Produksi)</h5>
                        <a href="indexlaporan_hpp.php?start_date=<?= $start_date ?>&end_date=<?= $end_date ?>" 
                        class="btn btn-sm btn-primary">
                            <i class="bi bi-graph-up"></i> Lihat Detail HPP
                        </a>
                    </div>
                    <?php
                    include_once 'hpp_helper.php';
                    $hppRingkasan = getHPPProduk($conn, 0, $start_date, $end_date);
                    $labaRingkasan = hitungLabaKotor($conn, 0, $start_date, $end_date);
                    
                    $total_biaya_hpp = array_sum(array_column($hppRingkasan, 'total_biaya_produksi'));
                    $total_laba_kotor = array_sum(array_column($labaRingkasan, 'laba_kotor'));
                    ?>
                    <div class="row">
                        <div class="col-md-4">
                            <small class="text-muted d-block">Total Biaya Produksi</small>
                            <h5>Rp <?= number_format($total_biaya_hpp, 0, ',', '.') ?></h5>
                        </div>
                        <div class="col-md-4">
                            <small class="text-muted d-block">Laba Kotor</small>
                            <h5 class="<?= $total_laba_kotor >= 0 ? 'text-success' : 'text-danger' ?>">
                                Rp <?= number_format($total_laba_kotor, 0, ',', '.') ?>
                            </h5>
                        </div>
                        <div class="col-md-4">
                            <small class="text-muted d-block">Margin Laba</small>
                            <h5>
                                <?php
                                $margin = $totalOmzet > 0 ? (($total_laba_kotor / $totalOmzet) * 100) : 0;
                                ?>
                                <?= number_format($margin, 1) ?>%
                            </h5>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>



    <!-- GRAFIK PENJUALAN -->
    <div class="card mb-4 shadow-sm">
        <div class="card-body">
            <h5 class="mb-3">Grafik Penjualan Per Hari</h5>
            <canvas id="salesChart" height="80"></canvas>
        </div>
    </div>

    <!-- TABEL LAPORAN -->
    <div class="card mb-4 shadow-sm">
        <div class="card-body">
            <h5 class="mb-3">Tabel Laporan Penjualan</h5>
            <div class="table-responsive">
                <table class="table table-bordered table-striped align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Tanggal</th>
                            <th>No Pesanan</th>
                            <th>Pelanggan</th>
                            <th>Produk</th>
                            <th class="text-end">Qty</th>
                            <th class="text-end">Subtotal</th>
                            <th>Metode</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (!empty($reportRows)): ?>
                        <?php foreach ($reportRows as $r): ?>
                            <tr>
                                <td><?= htmlspecialchars($r['tgl']) ?></td>
                                <td>#<?= (int)$r['id_pesanan'] ?></td>
                                <td><?= htmlspecialchars($r['nama_pelanggan']) ?></td>
                                <td><?= htmlspecialchars($r['nama_produk']) ?></td>
                                <td class="text-end"><?= (int)$r['jumlah'] ?></td>
                                <td class="text-end">Rp <?= number_format($r['subtotal'], 0, ',', '.') ?></td>
                                <td><?= htmlspecialchars($r['metode_bayar']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted">
                                Tidak ada data penjualan pada periode & filter yang dipilih.
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- PRODUK TERLARIS -->
    <div class="card mb-4 shadow-sm">
        <div class="card-body">
            <h5 class="mb-3">Produk Terlaris (berdasarkan kuantitas)</h5>
            <?php if (!empty($productFreq)): ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Produk</th>
                                <th class="text-end">Total Qty</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $rank = 1;
                            foreach ($productFreq as $pf):
                                if ($rank > 10) break; // tampilkan top 10
                            ?>
                                <tr>
                                    <td><?= $rank ?></td>
                                    <td><?= htmlspecialchars($pf['nama']) ?></td>
                                    <td class="text-end"><?= (int)$pf['qty'] ?></td>
                                </tr>
                            <?php
                                $rank++;
                            endforeach;
                            ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted mb-0">Belum ada data penjualan untuk menghitung produk terlaris.</p>
            <?php endif; ?>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
// Data grafik dari PHP
const dailyLabels = <?= json_encode(array_keys($dailySales)) ?>;
const dailyValues = <?= json_encode(array_values($dailySales)) ?>;

const ctx = document.getElementById('salesChart').getContext('2d');
new Chart(ctx, {
    type: 'line',
    data: {
        labels: dailyLabels,
        datasets: [
            {
                label: 'Penjualan Harian (Rp)',
                data: dailyValues,
                borderColor: '#ff99bb',
                backgroundColor: 'rgba(255, 153, 187, 0.1)',
                borderWidth: 3,
                tension: 0.3,
                fill: true,
                pointRadius: 5,
                pointHoverRadius: 7
            }
        ]
    },
    options: {
        responsive: true,
        plugins: {
            legend: {
                display: true,
                position: 'top'
            },
            tooltip: {
                callbacks: {
                    label: function(context) {
                        return 'Penjualan: Rp ' + context.parsed.y.toLocaleString('id-ID');
                    }
                }
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    callback: function(value) {
                        return 'Rp ' + value.toLocaleString('id-ID');
                    }
                }
            }
        }
    }
});
</script>
</body>
</html>
<?php include 'admin_footer.php'; ?>