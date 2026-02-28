<?php
session_start();
include 'database.php';
include 'admin_header.php';

if (
    !isset($_SESSION['id_user']) ||
    !isset($_SESSION['id_role']) ||
    $_SESSION['id_role'] != 1
) {
    header("Location: index.php");
    exit;
}

$adminName = isset($_SESSION['nama']) ? htmlspecialchars($_SESSION['nama']) : 'Admin';

//  AMBIL ITEM PESANAN + STOK JADI 
function getOrderItemsWithStock($conn, $id_pesanan)
{
    $items = [];
    $stmt = mysqli_prepare(
        $conn,
        "SELECT dp.*, pr.nama_produk, pr.stok_jadi
         FROM detail_pesanan dp
         JOIN produk pr ON pr.id_produk = dp.id_produk
         WHERE dp.id_pesanan = ?"
    );
    mysqli_stmt_bind_param($stmt, 'i', $id_pesanan);
    mysqli_stmt_execute($stmt);
    $r = mysqli_stmt_get_result($stmt);
    while ($row = mysqli_fetch_assoc($r)) {
        $items[] = $row;
    }
    mysqli_stmt_close($stmt);
    return $items;
}


$flashMessage = '';
$flashType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi'], $_POST['id_pesanan'])) {
    $aksi = $_POST['aksi'];
    $id_pesanan = (int) $_POST['id_pesanan'];

    if ($id_pesanan > 0) {

        if ($aksi === 'proses') {
            mysqli_begin_transaction($conn);
            try {
                // Ambil item pesanan + stok
                $items = getOrderItemsWithStock($conn, $id_pesanan);
                if (empty($items)) {
                    throw new Exception("Tidak ada item di pesanan #$id_pesanan.");
                }

                // Cek stok cukup?
                $shortages = [];
                foreach ($items as $it) {
                    $qty  = (int)$it['jumlah'];
                    $stok = (int)$it['stok_jadi'];
                    if ($stok < $qty) {
                        $shortages[] = [
                            'nama_produk' => $it['nama_produk'],
                            'butuh'       => $qty,
                            'stok'        => $stok
                        ];
                    }
                }

                if (!empty($shortages)) {
                    $msg = "Tidak dapat memproses pesanan #$id_pesanan karena stok kurang untuk: ";
                    $list = [];
                    foreach ($shortages as $s) {
                        $list[] = $s['nama_produk'] . " (butuh {$s['butuh']}, stok {$s['stok']})";
                    }
                    $msg .= implode(', ', $list);
                    throw new Exception($msg);
                }

                // Stok cukup → kurangi stok_jadi per item
                $stmtUpdate = mysqli_prepare(
                    $conn,
                    "UPDATE produk SET stok_jadi = stok_jadi - ? WHERE id_produk = ?"
                );
                foreach ($items as $it) {
                    $qty       = (int)$it['jumlah'];
                    $id_produk = (int)$it['id_produk'];
                    mysqli_stmt_bind_param($stmtUpdate, 'ii', $qty, $id_produk);
                    mysqli_stmt_execute($stmtUpdate);
                }
                mysqli_stmt_close($stmtUpdate);

                // Ubah status pesanan -> diproses
                $stmtPes = mysqli_prepare(
                    $conn,
                    "UPDATE pesanan SET status_pesanan = 'diproses' WHERE id_pesanan = ?"
                );
                mysqli_stmt_bind_param($stmtPes, 'i', $id_pesanan);
                mysqli_stmt_execute($stmtPes);
                mysqli_stmt_close($stmtPes);

                mysqli_commit($conn);
                $flashMessage = "Pesanan #$id_pesanan berhasil diproses dan stok produk jadi telah dikurangi.";
                $flashType = 'success';

            } catch (Exception $e) {
                mysqli_rollback($conn);
                $flashMessage = "Gagal memproses pesanan #$id_pesanan: " . $e->getMessage();
                $flashType = 'danger';
            }

        } elseif ($aksi === 'kirim') {
            // Ubah status_pesanan -> dikirim & pengiriman -> Dikirim
            mysqli_begin_transaction($conn);
            try {
                $now = date('Y-m-d H:i:s');
                $stmt1 = mysqli_prepare($conn, "UPDATE pesanan SET status_pesanan = 'dikirim' WHERE id_pesanan = ?");
                mysqli_stmt_bind_param($stmt1, 'i', $id_pesanan);
                mysqli_stmt_execute($stmt1);
                mysqli_stmt_close($stmt1);

                $stmt2 = mysqli_prepare(
                    $conn,
                    "UPDATE pengiriman 
                    SET status_pengiriman = 'Dikirim',
                        tanggal_kirim = ?,
                        estimasi_antar_menit = 30
                    WHERE id_pesanan = ?"
                );
                mysqli_stmt_bind_param($stmt2, 'si', $now, $id_pesanan);
                mysqli_stmt_execute($stmt2);
                mysqli_stmt_close($stmt2);

                mysqli_commit($conn);
                $flashMessage = "Pesanan #$id_pesanan berhasil diubah menjadi 'dikirim'.";
            } catch (Exception $e) {
                mysqli_rollback($conn);
                $flashMessage = "Gagal mengirim pesanan #$id_pesanan.";
                $flashType = 'danger';
            }

        } elseif ($aksi === 'selesai') {
            // Ubah pengiriman -> Selesai
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE pengiriman SET status_pengiriman = 'Selesai' WHERE id_pesanan = ?"
            );
            mysqli_stmt_bind_param($stmt, 'i', $id_pesanan);
            if (mysqli_stmt_execute($stmt)) {
                $flashMessage = "Pengiriman untuk pesanan #$id_pesanan ditandai 'Selesai'.";
            } else {
                $flashMessage = "Gagal menyelesaikan pengiriman pesanan #$id_pesanan.";
                $flashType    = 'danger';
            }
            mysqli_stmt_close($stmt);
        }
    }
}

// AMBIL DATA PESANAN ONGOING
$sqlPesananOngoing = "
    SELECT 
        p.*,
        u.nama AS nama_pelanggan,
        pay.metode AS metode_bayar,
        pay.status_pembayaran,
        pay.jumlah_bayar,
        peng.status_pengiriman,

        -- DATA PRODUKSI
        bp.id_batch_production,
        bp.tanggal_mulai AS produksi_mulai,
        bp.estimasi_waktu_menit,

        UNIX_TIMESTAMP(bp.tanggal_mulai) AS start_ts,
        UNIX_TIMESTAMP(bp.tanggal_mulai) + (bp.estimasi_waktu_menit * 60) AS end_ts,
        UNIX_TIMESTAMP() AS now_ts

    FROM pesanan p
    JOIN user u ON u.id_user = p.id_user
    LEFT JOIN pembayaran pay ON pay.pesanan_id = p.id_pesanan
    LEFT JOIN pengiriman peng ON peng.id_pesanan = p.id_pesanan

    
    LEFT JOIN batch_production bp 
        ON bp.pesanan_id = p.id_pesanan
       AND bp.status_batch = 'Sedang Diproduksi'

    WHERE p.status_pesanan IN ('diterima','diproses','dikirim')
      AND (peng.status_pengiriman IS NULL OR peng.status_pengiriman <> 'Selesai')
    ORDER BY p.tanggal_pesan DESC
";

$resPesananOngoing = mysqli_query($conn, $sqlPesananOngoing);

// AMBIL DATA HISTORY PESANAN (SUDAH SELESAI)
$sqlPesananHistory = "
    SELECT 
        p.*,
        u.nama AS nama_pelanggan,
        pay.metode AS metode_bayar,
        pay.status_pembayaran,
        pay.jumlah_bayar,
        peng.status_pengiriman
    FROM pesanan p
    JOIN user u ON u.id_user = p.id_user
    LEFT JOIN pembayaran pay ON pay.pesanan_id = p.id_pesanan
    LEFT JOIN pengiriman peng ON peng.id_pesanan = p.id_pesanan
    WHERE peng.status_pengiriman = 'Selesai'
    ORDER BY p.tanggal_pesan DESC
";
$resPesananHistory = mysqli_query($conn, $sqlPesananHistory);

// DATA UNTUK SUMMARY & GRAFIK
$today = date('Y-m-d');

// Bahan baku hampir kadaluarsa (30 hari ke depan)
$limitDate = date('Y-m-d', strtotime('+30 days'));
$qKad = mysqli_query(
    $conn,
    "SELECT COUNT(*) AS cnt 
     FROM bahan_baku 
     WHERE tanggal_kadaluarsa IS NOT NULL
       AND tanggal_kadaluarsa >= '$today'
       AND tanggal_kadaluarsa <= '$limitDate'"
);
$rKad = mysqli_fetch_assoc($qKad);
$nearExpiredCount = $rKad ? (int)$rKad['cnt'] : 0;

// Data penjualan 7 hari terakhir (pakai pesanan + pembayaran lunas)
$startDate = date('Y-m-d', strtotime('-6 days')); // 6 hari lalu + hari ini = 7 hari
$sqlSales = "
    SELECT DATE(p.tanggal_pesan) AS tgl, SUM(pb.jumlah_bayar) AS total
    FROM pesanan p
    JOIN pembayaran pb ON pb.pesanan_id = p.id_pesanan
    WHERE pb.status_pembayaran = 'lunas'
      AND DATE(p.tanggal_pesan) BETWEEN '$startDate' AND '$today'
    GROUP BY DATE(p.tanggal_pesan)
    ORDER BY tgl
";
$resSales = mysqli_query($conn, $sqlSales);
$salesMap = [];
if ($resSales) {
    while ($row = mysqli_fetch_assoc($resSales)) {
        $salesMap[$row['tgl']] = (float)$row['total'];
    }
}

// Susun label & data harian (pastikan 7 hari penuh ada, kalau kosong = 0)
$chartLabels = [];
$chartData   = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $label = date('d M', strtotime($d)); // contoh: 04 Dec
    $chartLabels[] = $label;
    $chartData[]   = isset($salesMap[$d]) ? (float)$salesMap[$d] : 0;
}

// REKOMENDASI PRODUKSI (MA 5 HARI)
// Load dari file terpisah
include 'rekomendasi_produksi.php';
// CEK STATUS PRE ORDER
$preOrderStatus = 'open'; // default
$qConfig = mysqli_query($conn, "SELECT config_value FROM sistem_config WHERE config_key = 'pre_order_status'");
if ($qConfig && $row = mysqli_fetch_assoc($qConfig)) {
    $preOrderStatus = $row['config_value'];
}

// Flash message dari toggle_preorder.php
if (isset($_SESSION['flash_message'])) {
    $flashMessage = $_SESSION['flash_message'];
    $flashType = $_SESSION['flash_type'] ?? 'success';
    unset($_SESSION['flash_message'], $_SESSION['flash_type']);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard Admin - Mamamteluss</title>


<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

<style>
    body { 
    background: #fff8fb; 
    margin: 0;
    overflow-x: hidden;
}

Sidebar Styles
.sidebar {
    position: fixed;
    top: 0;
    left: 0;
    height: 100vh;
    width: 260px;
    background: linear-gradient(180deg, #ff99bb 0%, #ff6b9d 100%);
    padding: 20px 0;
    overflow-y: auto;
    box-shadow: 2px 0 10px rgba(0,0,0,0.1);
    z-index: 1000;
    transition: transform 0.3s ease;
}

.sidebar::-webkit-scrollbar {
    width: 6px;
}

.sidebar::-webkit-scrollbar-thumb {
    background: rgba(255,255,255,0.3);
    border-radius: 3px;
}

.sidebar-header {
    padding: 0 20px 20px;
    border-bottom: 1px solid rgba(255,255,255,0.2);
    margin-bottom: 20px;
}

.sidebar-header h4 {
    color: white;
    margin: 0;
    font-size: 1.3rem;
    font-weight: 600;
}

.sidebar-header .admin-name {
    color: rgba(255,255,255,0.9);
    font-size: 0.85rem;
    margin-top: 5px;
}

.sidebar-menu {
    list-style: none;
    padding: 0;
    margin: 0;
}

.sidebar-menu li {
    margin-bottom: 2px;
}

.sidebar-menu a {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 20px;
    color: white;
    text-decoration: none;
    transition: all 0.3s ease;
    font-size: 0.95rem;
}

.sidebar-menu a:hover {
    background: rgba(255,255,255,0.15);
    padding-left: 25px;
}

.sidebar-menu a i {
    font-size: 1.2rem;
    width: 24px;
}

/* Main Content */
.main-content {
    margin-left: 150px;
    min-height: 100vh;
    padding: 20px;
}

/* Top Header */
.top-header {
    background: white;
    padding: 15px 20px;
    border-radius: 10px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    margin-bottom: 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.top-header h3 {
    margin: 0;
    color: #6b3b3b;
}
.clock-widget {
    display: flex;
    align-items: center;
    gap: 15px;
}

.clock-display {
    text-align: right;
    padding: 8px 15px;
    background: linear-gradient(135deg, #ff99bb 0%, #ff6b9d 100%);
    border-radius: 8px;
    box-shadow: 0 2px 8px rgba(255, 107, 157, 0.3);
}

.clock-time {
    font-size: 1.1rem;
    font-weight: 600;
    color: white;
    margin: 0;
    line-height: 1.2;
}

.clock-date {
    font-size: 0.75rem;
    color: rgba(255, 255, 255, 0.9);
    margin: 0;
    line-height: 1.2;
}

/* Responsive */
@media (max-width: 768px) {
    .sidebar {
        transform: translateX(-100%);
    }
    
    .sidebar.active {
        transform: translateX(0);
    }
    
    .main-content {
        margin-left: 0;
    }
    
    .toggle-sidebar {
        display: block !important;
    }
}

.toggle-sidebar {
    display: none;
    position: fixed;
    bottom: 20px;
    right: 20px;
    width: 50px;
    height: 50px;
    border-radius: 50%;
    background: #ff99bb;
    color: white;
    border: none;
    box-shadow: 0 4px 12px rgba(0,0,0,0.2);
    z-index: 999;
    font-size: 1.5rem;
}

.card-summary { min-height: 120px; }
.badge-status { font-size: 0.8rem; }
</style>
</head>
<body>

<button class="toggle-sidebar" onclick="toggleSidebar()">
    <i class="bi bi-list"></i>
</button>

<div class="main-content">
    <div class="top-header">
        <div>
            <h3>Dashboard Admin</h3>
            <small class="text-muted">Selamat datang, <strong><?= $adminName ?></strong></small>
        </div>
        <div class="clock-widget">
            <!-- Widget Jam -->
            <div class="clock-display">
                <div class="clock-time" id="clock-time">00:00:00</div>
                <div class="clock-date" id="clock-date">Loading...</div>
            </div>
            
            <!-- Toggle Pre-Order Button -->
            <form method="post" action="toggle_preorder.php" class="d-inline">
                <?php if ($preOrderStatus === 'open'): ?>
                    <input type="hidden" name="action" value="close">
                    <button type="submit" class="btn btn-warning btn-sm" 
                            onclick="return confirm('Tutup Pre-Order? Customer hanya bisa order produk ready stock.')">
                        <i class="bi bi-lock-fill"></i> Close Pre-Order
                    </button>
                <?php else: ?>
                    <input type="hidden" name="action" value="open">
                    <button type="submit" class="btn btn-success btn-sm"
                            onclick="return confirm('Buka Pre-Order? Customer bisa order normal dan pre-order.')">
                        <i class="bi bi-unlock-fill"></i> Open Pre-Order
                    </button>
                <?php endif; ?>
            </form>
            
            <a href="profile.php" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-gear"></i> Pengaturan
            </a>
            <a href="logout.php" class="btn btn-danger btn-sm">Logout</a>
            
        </div>
    </div>

    <?php if ($flashMessage !== ''): ?>
        <div class="alert alert-<?= $flashType ?> mt-2">
            <?= htmlspecialchars($flashMessage) ?>
        </div>
    <?php endif; ?>

    <!-- REKOMENDASI PRODUKSI (MA 5 HARI) -->
    <div class="row mt-4">
        <div class="col-md-12">
            <div class="card shadow-sm p-3">
                <h5 class="mb-3">
                    <i class="bi bi-lightbulb"></i>
                    Rekomendasi Produksi (MA 5 Hari)
                </h5>

                <?php if (!empty($recommendations)): ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>Produk</th>
                                    <th class="text-end">Rata-rata Terjual</th>
                                    <th class="text-end">Stok Saat Ini</th>
                                    <th class="text-end">Disarankan Produksi</th>
                                    <th></th>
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
                                        <td class="text-end">
                                            <a href="batchnextday.php?id_produk=<?= $rec['id_produk'] ?>&qty=<?= $rec['kurang'] ?>"
                                               class="btn btn-sm btn-primary">
                                                Rencanakan Batch
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <small class="text-muted">
                        Berdasarkan Moving Average penjualan 5 hari terakhir.
                    </small>

                <?php else: ?>
                    <p class="text-muted mb-0">
                        Tidak ada rekomendasi produksi saat ini.
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- TAB PESANAN (OnGoing & History) -->
    <div class="mt-4">
        <ul class="nav nav-tabs">
            <li class="nav-item">
                <button class="nav-link active" id="ongoing-tab" data-bs-toggle="tab" data-bs-target="#ongoing-pane" type="button">
                    Pesanan OnGoing
                </button>
            </li>
            <li class="nav-item">
                <button class="nav-link" id="history-tab" data-bs-toggle="tab" data-bs-target="#history-pane" type="button">
                    History Pesanan
                </button>
            </li>
            
        </ul>

        <div class="tab-content border border-top-0 p-3 bg-white shadow-sm">
            <!-- TAB 1: PESANAN ONGOING -->
            <div class="tab-pane fade show active" id="ongoing-pane" aria-labelledby="ongoing-tab">
                <h5 class="mb-3">Monitoring Pesanan Customer (OnGoing)</h5>
                <p class="text-muted mb-3">
                    Menampilkan pesanan dengan status <strong>diterima / diproses / dikirim</strong>
                    yang <strong>belum selesai pengirimannya</strong>.
                    Sistem mengecek ketersediaan stok produk jadi untuk setiap pesanan.
                </p>

                <?php if ($resPesananOngoing && mysqli_num_rows($resPesananOngoing) > 0): ?>
                    <?php while ($p = mysqli_fetch_assoc($resPesananOngoing)): ?>
                        <?php if (!empty($p['tanggal_mulai'])): ?>
                            <div class="alert alert-info py-2">
                                <strong>Produksi sedang berjalan</strong><br>
                                Sisa waktu:
                                <span class="timer"
                                data-start="<?= $p['start_ts'] ?>"
                                data-end="<?= $p['end_ts'] ?>"
                                data-now="<?= $p['now_ts'] ?>">
                                --:--:--
                                </span>
                            </div>
                            <?php endif; ?>

                        <?php
                            $id_pesanan = (int)$p['id_pesanan'];
                            $items = getOrderItemsWithStock($conn, $id_pesanan);

                            $allStockSufficient = true;
                            $shortages = [];

                            foreach ($items as $it) {
                                $qty  = (int)$it['jumlah'];
                                $stok = (int)$it['stok_jadi'];
                                if ($stok < $qty) {
                                    $allStockSufficient = false;
                                    $shortages[] = [
                                        'nama_produk' => $it['nama_produk'],
                                        'id_produk'   => $it['id_produk'],
                                        'butuh'       => $qty,
                                        'stok'        => $stok,
                                        'kurang'      => $qty - $stok
                                    ];
                                }
                            }

                            $statusPesanan = $p['status_pesanan'];           
                            $isProcessed = in_array($statusPesanan, ['diproses', 'dikirim']);

                            $statusBayar   = $p['status_pembayaran'];       
                            $statusKirim   = $p['status_pengiriman'];        
                        ?>

                        <div class="card mb-3">
                            <div class="card-body">

                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <h6 class="mb-1">
                                            Pesanan #<?= $id_pesanan ?> -
                                            <span class="text-muted">Tanggal: <?= htmlspecialchars($p['tanggal_pesan']) ?></span>
                                        </h6>
                                        <div class="small text-muted">
                                            Customer: <strong><?= htmlspecialchars($p['nama_pelanggan']) ?></strong>
                                            <?php if (!empty($p['catatan'])): ?>
                                                <br>Catatan: <?= htmlspecialchars($p['catatan']) ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="text-end">
                                        <span class="badge bg-secondary badge-status">
                                            Status Pesanan: <?= htmlspecialchars($statusPesanan ?: '-') ?>
                                        </span><br>
                                        <span class="badge bg-info text-dark badge-status mt-1">
                                            Pembayaran: <?= htmlspecialchars($statusBayar ?: 'belum bayar') ?>
                                        </span><br>
                                        <span class="badge bg-warning text-dark badge-status mt-1">
                                            Pengiriman: <?= htmlspecialchars($statusKirim ?: 'Menunggu') ?>
                                        </span>
                                    </div>
                                </div>

             
                                <div class="mt-2">
                                    <strong>Produk Dipesan:</strong>
                                    <table class="table table-sm mt-2 mb-2 align-middle">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Produk</th>
                                                <th class="text-center">Qty Pesan</th>
                                                <th class="text-center">Stok Jadi Saat Ini</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($items as $it): ?>
                                                <tr>
                                                    <td><?= htmlspecialchars($it['nama_produk']) ?></td>
                                                    <td class="text-center"><?= (int)$it['jumlah'] ?></td>
                                                    <td class="text-center"><?= (int)$it['stok_jadi'] ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>

                              
                                    <?php if ($statusPesanan === 'diterima'): ?>

                                        <?php if ($allStockSufficient): ?>
                                            <div class="alert alert-success mb-2 py-2">
                                                <i class="bi bi-check-circle"></i>
                                                Stok produk jadi <strong>cukup</strong> untuk pesanan ini.
                                            </div>
                                        <?php else: ?>
                                            <div class="alert alert-warning mb-2 py-2">
                                                <i class="bi bi-exclamation-triangle"></i>
                                                Stok produk jadi <strong>tidak cukup</strong> untuk pesanan ini. Item yang kurang:
                                                <ul class="mb-0">
                                                    <?php foreach ($shortages as $sh): ?>
                                                        <li>
                                                            <?= htmlspecialchars($sh['nama_produk']) ?>:
                                                            butuh <?= $sh['butuh'] ?>,
                                                            stok tersedia <?= $sh['stok'] ?>,
                                                            <strong>kurang <?= $sh['kurang'] ?></strong>
                                                            (perlu diproduksi).
                                                        </li>
                                                    <?php endforeach; ?>
                                                </ul>
                                            </div>
                                        <?php endif; ?>

                                    <?php endif; ?>

                                </div>

                                <div class="mt-3 d-flex flex-wrap gap-2">
                                    <?php if ($statusBayar !== 'lunas'): ?>
                                        <a href="indexpembayaran.php?open_modal=1&id_pesanan=<?= $id_pesanan ?>"
                                            class="btn btn-outline-primary btn-sm">
                                            <i class="bi bi-credit-card"></i>
                                            Verifikasi Pembayaran
                                        </a>

                                    <?php endif; ?>

                                    <?php if ($statusBayar === 'lunas'): ?>

                                        <?php if ($statusPesanan === 'diterima'): ?>
                                            <!-- Tombol Produksi Pesanan (jika stok tidak cukup) -->
                                            <?php if (!$allStockSufficient): ?>
                                                <?php
                                                // Buat parameter untuk batch_create.php
                                                $produkParams = [];
                                                foreach ($shortages as $sh) {
                                                    $produkParams[] = $sh['id_produk'] . ':' . $sh['kurang'];
                                                }
                                                $produkParamString = implode(',', $produkParams);
                                                ?>
                                                <a href="batch_create.php
                                                    ?from_pesanan=<?= $id_pesanan ?>
                                                    &id_produk=<?= $shortages[0]['id_produk'] ?>"
                                                class="btn btn-sm btn-warning">

                                                    <i class="bi bi-gear-fill"></i>
                                                    Produksi Pesanan
                                                </a>
                                                <span class="text-muted small">
                                                    (Stok belum cukup, klik untuk produksi)
                                                </span>
                                            <?php endif; ?>
                                            
                                            <!-- Proses Pesanan -->
                                            <form method="post" class="d-inline">
                                                <input type="hidden" name="id_pesanan" value="<?= $id_pesanan ?>">
                                                <input type="hidden" name="aksi" value="proses">
                                                <button type="submit"
                                                    class="btn btn-sm btn-success"
                                                    <?= $allStockSufficient ? '' : 'disabled' ?>
                                                >
                                                    <i class="bi bi-play-circle"></i>
                                                    Proses Pesanan
                                                </button>
                                            </form>
                                            <?php if (!$allStockSufficient): ?>
                                                <span class="text-muted small">
                                                    (Stok belum cukup, lakukan produksi dulu)
                                                </span>
                                            <?php endif; ?>
                                        <?php endif; ?>

                                        <?php if ($statusPesanan === 'diproses'): ?>
                                            <!-- Kirim Pesanan -->
                                            <form method="post" class="d-inline">
                                                <input type="hidden" name="id_pesanan" value="<?= $id_pesanan ?>">
                                                <input type="hidden" name="aksi" value="kirim">
                                                <button type="submit" class="btn btn-sm btn-warning">
                                                    <i class="bi bi-box-arrow-up"></i>
                                                    Kirim Pesanan
                                                </button>
                                            </form>
                                        <?php endif; ?>

                                        <?php if ($statusPesanan === 'dikirim' && $statusKirim === 'Dikirim'): ?>
                                            <!-- Pesanan Selesai -->
                                            <form method="post" class="d-inline">
                                                <input type="hidden" name="id_pesanan" value="<?= $id_pesanan ?>">
                                                <input type="hidden" name="aksi" value="selesai">
                                                <button type="submit" class="btn btn-sm btn-primary">
                                                    <i class="bi bi-check2-circle"></i>
                                                    Pesanan Selesai
                                                </button>
                                            </form>
                                        <?php endif; ?>

                                    <?php endif; ?>
                                </div>

                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="alert alert-info mb-0">
                        Belum ada pesanan OnGoing (status <strong>diterima / diproses / dikirim</strong> yang belum selesai).
                    </div>
                <?php endif; ?>
            </div>

            <!--  TAB 2: HISTORY PESANAN  -->
            <div class="tab-pane fade" id="history-pane" aria-labelledby="history-tab">
                <h5 class="mb-3">History Pesanan Customer</h5>
                <p class="text-muted mb-3">
                    Menampilkan pesanan yang <strong>pengirimannya sudah selesai</strong> (status_pengiriman = 'Selesai').
                </p>

                <?php if ($resPesananHistory && mysqli_num_rows($resPesananHistory) > 0): ?>
                    <?php while ($p = mysqli_fetch_assoc($resPesananHistory)): ?>
                        <?php
                            $id_pesanan = (int)$p['id_pesanan'];
                            $items = getOrderItemsWithStock($conn, $id_pesanan);

                            $statusPesanan = $p['status_pesanan'];
                            $statusBayar   = $p['status_pembayaran'];
                            $statusKirim   = $p['status_pengiriman'];
                        ?>
                        <div class="card mb-3">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <h6 class="mb-1">
                                            Pesanan #<?= $id_pesanan ?> -
                                            <span class="text-muted">Tanggal: <?= htmlspecialchars($p['tanggal_pesan']) ?></span>
                                        </h6>
                                        <div class="small text-muted">
                                            Customer: <strong><?= htmlspecialchars($p['nama_pelanggan']) ?></strong>
                                            <?php if (!empty($p['catatan'])): ?>
                                                <br>Catatan: <?= htmlspecialchars($p['catatan']) ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="text-end">
                                        <span class="badge bg-secondary badge-status">
                                            Status Pesanan: <?= htmlspecialchars($statusPesanan ?: '-') ?>
                                        </span><br>
                                        <span class="badge bg-success badge-status mt-1">
                                            Pembayaran: <?= htmlspecialchars($statusBayar ?: 'lunas') ?>
                                        </span><br>
                                        <span class="badge bg-success badge-status mt-1">
                                            Pengiriman: <?= htmlspecialchars($statusKirim ?: 'Selesai') ?>
                                        </span>
                                    </div>
                                </div>

                                <div class="mt-2">
                                    <strong>Produk Dipesan:</strong>
                                    <table class="table table-sm mt-2 mb-2 align-middle">
                                        <thead class="table-light">
                                            <tr>
                                                <th>Produk</th>
                                                <th class="text-center">Qty Pesan</th>
                                                
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($items as $it): ?>
                                                <tr>
                                                    <td><?= htmlspecialchars($it['nama_produk']) ?></td>
                                                    <td class="text-center"><?= (int)$it['jumlah'] ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>

                                    <div class="alert alert-success mb-0 py-2">
                                        <i class="bi bi-check-circle-fill"></i>
                                        Pesanan ini sudah <strong>selesai dikirim</strong> ke customer.
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="alert alert-info mb-0">
                        Belum ada history pesanan yang selesai.
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!--  RINGKASAN  -->
    <div class="row mt-4 g-3">
        <div class="col-md-4">
            <div class="card card-summary shadow-sm p-3">
                <h6 class="mb-2">Ringkasan Pesanan</h6>
                <p class="text-muted mb-1">
                    Pesanan Diterima: <strong>
                    <?php
                    $q = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM pesanan WHERE status_pesanan = 'diterima'");
                    $r = mysqli_fetch_assoc($q);
                    echo $r ? $r['cnt'] : 0;
                    ?>
                </strong></p>
                <p class="text-muted mb-0">
                    Pesanan Diproses: <strong>
                    <?php
                    $q = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM pesanan WHERE status_pesanan = 'diproses'");
                    $r = mysqli_fetch_assoc($q);
                    echo $r ? $r['cnt'] : 0;
                    ?>
                </strong></p>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card card-summary shadow-sm p-3">
                <h6 class="mb-2">Stok & Pembelian</h6>
                <p class="text-muted mb-1">
                    Bahan baku hampir habis: <strong>
                    <?php
                    $q = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM bahan_baku WHERE stok <= stok_minimum");
                    $r = mysqli_fetch_assoc($q);
                    echo $r ? $r['cnt'] : 0;
                    ?>
                </strong></p>
                <p class="text-muted mb-0">
                    Bahan baku hampir kadaluarsa (≤ 30 hari): <strong><?= $nearExpiredCount ?></strong>
                </p>
            </div>
        </div>

        

        <div class="col-md-4">
            <div class="card card-summary shadow-sm p-3">
                <h6 class="mb-2">Produksi</h6>
                <p class="text-muted mb-1">
                    Batch Aktif: <strong>
                    <?php
                    $q = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM batch_production WHERE status_batch = 'Sedang Diproduksi'");
                    $r = mysqli_fetch_assoc($q);
                    echo $r ? $r['cnt'] : 0;
                    ?>
                </strong></p>
                <p class="text-muted mb-1">
                    Produksi batch hari ini: <strong>
                    <?php
                    $q = mysqli_query($conn, "SELECT COUNT(*) AS cnt FROM batch_production WHERE DATE(tanggal_mulai) = '$today'");
                    $r = mysqli_fetch_assoc($q);
                    echo $r ? $r['cnt'] : 0;
                    ?>
                </strong></p>
                
                <?php
                include_once 'check_kapasitas_produksi.php';
                $kap = checkKapasitasProduksi($conn, $today, 0);
                $persen = $kap['persentase_used'];
                
                $badgeColor = 'success';
                if ($persen >= 90) $badgeColor = 'danger';
                elseif ($persen >= 70) $badgeColor = 'warning';
                ?>
                
                <hr class="my-2">
                <small class="text-muted">Kapasitas Hari Ini:</small>
                <div class="progress mt-1" style="height: 6px;">
                    <div class="progress-bar bg-<?= $badgeColor ?>" 
                        style="width: <?= $persen ?>%"
                        title="<?= $persen ?>%">
                    </div>
                </div>
                <small class="text-muted">
                    <?= formatMinutToJam($kap['used_menit']) ?> / <?= formatMinutToJam($kap['max_menit']) ?>
                    <span class="badge bg-<?= $badgeColor ?>"><?= $persen ?>%</span>
                </small>
            </div>
        </div>
    </div>

    <!--  GRAFIK PENJUALAN 7 HARI TERAKHIR  -->
    <div class="mt-4">
        <div class="card shadow-sm p-3">
            <h5 class="mb-3">Grafik Penjualan 7 Hari Terakhir</h5>
            <p class="text-muted">
                Menggunakan total pembayaran yang berstatus <strong>lunas</strong> berdasarkan tanggal pesanan.
            </p>
            <canvas id="salesChart" height="120"></canvas>
        </div>
    </div>

    <!-- Keterangan tambahan -->
    <div class="mt-4">
        <div class="card shadow-sm p-3">
            <h5>Quick Links</h5>
            <p class="text-muted mb-0">
                Gunakan tombol di atas untuk mengelola data. Tab <strong>Pesanan OnGoing</strong> membantu monitoring pesanan aktif,
                sedangkan <strong>History Pesanan</strong> menampilkan pesanan yang sudah selesai dikirim.
            </p>
        </div>
    </div>

</div>

<?php include 'footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const salesLabels = <?= json_encode($chartLabels) ?>;
const salesData   = <?= json_encode($chartData) ?>;

const ctx = document.getElementById('salesChart').getContext('2d');
new Chart(ctx, {
    type: 'line',
    data: {
        labels: salesLabels,
        datasets: [{
            label: 'Total Penjualan (Rp)',
            data: salesData,
            fill: false,
            tension: 0.2
        }]
    },
    options: {
        responsive: true,
        scales: {
            y: {
                beginAtZero: true
            }
        }
    }
});

document.querySelectorAll('.timer').forEach(timer => {
  let now = parseInt(timer.dataset.now);
  const start = parseInt(timer.dataset.start);
  const end = parseInt(timer.dataset.end);

  function tick(){
    const diff = end - now;
    if(diff <= 0){
      timer.textContent = '00:00:00';
      return;
    }
    const h = Math.floor(diff/3600);
    const m = Math.floor((diff%3600)/60);
    const s = diff%60;
    timer.textContent =
      String(h).padStart(2,'0')+':' +
      String(m).padStart(2,'0')+':' +
      String(s).padStart(2,'0');
    now++;
  }
  tick();
  setInterval(tick,1000);
});

function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('active');
}

function updateClock() {
    const now = new Date();
    
    const hours = String(now.getHours()).padStart(2, '0');
    const minutes = String(now.getMinutes()).padStart(2, '0');
    const seconds = String(now.getSeconds()).padStart(2, '0');
    const timeString = `${hours}:${minutes}:${seconds}`;
    
    const days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 
                    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    
    const dayName = days[now.getDay()];
    const date = now.getDate();
    const monthName = months[now.getMonth()];
    const year = now.getFullYear();
    const dateString = `${dayName}, ${date} ${monthName} ${year}`;
    
    document.getElementById('clock-time').textContent = timeString;
    document.getElementById('clock-date').textContent = dateString;
}

updateClock();
setInterval(updateClock, 1000);
</script>

</body>
</html