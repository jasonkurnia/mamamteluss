<?php
session_start();
require_once 'database.php';

if (!isset($_SESSION['id_user'])) {
    header("Location: login.php");
    exit;
}

$id_user = intval($_SESSION['id_user']);

// Ambil ID pesanan dari GET; jika tidak ada ambil pesanan terakhir
$id_pesanan = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($id_pesanan <= 0) {
    $stmtLast = mysqli_prepare($conn,
        "SELECT id_pesanan 
         FROM pesanan 
         WHERE id_user = ? 
         ORDER BY tanggal_pesan DESC 
         LIMIT 1"
    );
    mysqli_stmt_bind_param($stmtLast, 'i', $id_user);
    mysqli_stmt_execute($stmtLast);
    $resLast = mysqli_stmt_get_result($stmtLast);
    $rowLast = mysqli_fetch_assoc($resLast);
    mysqli_stmt_close($stmtLast);

    if ($rowLast) {
        $id_pesanan = intval($rowLast['id_pesanan']);
    } else {
        header("Location: dashboardpelanggan.php");
        exit;
    }
}

// QUERY DATA 

$sql = "SELECT 
            p.id_pesanan,
            p.tanggal_pesan,
            p.status_pesanan,
            p.catatan,
            
            pg.id_pengiriman,
            pg.metode_pengiriman,
            pg.alamat_tujuan,
            pg.status_pengiriman,
            pg.tanggal_kirim,
            pg.estimasi_antar_menit,
            
            py.id_pembayaran,
            py.metode AS metode_pembayaran,
            py.jumlah_bayar,
            py.status_pembayaran,
            py.verified_at,
            py.bukti_transfer,
            
            bp.id_batch_production,
            bp.tanggal_mulai AS produksi_mulai,
            bp.estimasi_waktu_menit AS produksi_estimasi_menit,
            bp.tanggal_selesai AS produksi_selesai,
            
            t.nama_toko,
            t.alamat AS alamat_toko,
            t.lat AS toko_lat,
            t.lng AS toko_lng
        FROM pesanan p
        LEFT JOIN pengiriman pg ON pg.id_pesanan = p.id_pesanan
        LEFT JOIN pembayaran py ON py.pesanan_id = p.id_pesanan
        LEFT JOIN batch_production bp ON bp.pesanan_id = p.id_pesanan 
            AND bp.status_batch IN ('Sedang Diproduksi', 'Selesai')
        LEFT JOIN toko t ON t.id_toko = 1
        WHERE p.id_pesanan = ? AND p.id_user = ?
        LIMIT 1";

$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'ii', $id_pesanan, $id_user);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$order = mysqli_fetch_assoc($res);
mysqli_stmt_close($stmt);

if (!$order) {
    echo "Pesanan tidak ditemukan atau bukan milik Anda.";
    exit;
}

// Ambil detail produk
$sqlDetail = "SELECT 
                d.id_detail,
                d.id_produk,
                d.jumlah,
                d.subtotal,
                pr.nama_produk,
                pr.harga,
                pr.gambar
              FROM detail_pesanan d
              JOIN produk pr ON pr.id_produk = d.id_produk
              WHERE d.id_pesanan = ?";
$stmtDet = mysqli_prepare($conn, $sqlDetail);
mysqli_stmt_bind_param($stmtDet, 'i', $id_pesanan);
mysqli_stmt_execute($stmtDet);
$resDet = mysqli_stmt_get_result($stmtDet);

$items = [];
$total_produk = 0;
while ($row = mysqli_fetch_assoc($resDet)) {
    $items[] = $row;
    $total_produk += (float)$row['subtotal'];
}
mysqli_stmt_close($stmtDet);

// Hitung ongkir
$jumlah_bayar = isset($order['jumlah_bayar']) ? (float)$order['jumlah_bayar'] : $total_produk;
$ongkir = max(0, $jumlah_bayar - $total_produk);

// LOGIKA PROGRESS (4 STEP: Verifikasi -> Produksi -> Pengiriman -> Sampai)
$progressStep = 1; 
$progressText = '';
$progressIcon = '🔍';
$estimateText = '';

$statusBayar = $order['status_pembayaran'] ?? 'belum bayar';
$verifiedAt = $order['verified_at'] ?? null;

$produksiMulai = $order['produksi_mulai'] ?? null;
$produksiSelesai = $order['produksi_selesai'] ?? null;

$statusPengiriman = $order['status_pengiriman'] ?? null;
$tanggalKirim = $order['tanggal_kirim'] ?? null;

// Default text main
$progressText = 'Menunggu Pembayaran';
$progressIcon = '💳';
$estimateText = 'Silakan lakukan pembayaran untuk melanjutkan pesanan';

// STEP 4: Sampai (Selesai)
if ($statusPengiriman === 'Selesai') {
    $progressStep = 4;
    $progressText = 'Pesanan Sampai';
    $progressIcon = '🎉';
    $estimateText = 'Terima kasih telah berbelanja!';
}
// STEP 3: Pengiriman (BUG FIX: tidak perlu produksi_selesai)
elseif ($statusBayar === 'lunas' && $statusPengiriman === 'Dikirim') {
    $progressStep = 3;
    $progressText = 'Pesanan Dalam Perjalanan';
    $progressIcon = '🏍️';
    $estimateText = 'Pesanan dalam Perjalanan, Estimasi Waktu : 30 menit';
}
// STEP 2: Produksi (jika sudah lunas dan ada produksi berjalan)
elseif ($statusBayar === 'lunas' && !empty($produksiMulai) && empty($produksiSelesai)) {
    $progressStep = 2;
    $progressText = 'Pesanan Sedang Diproduksi';
    $progressIcon = '🧑‍🍳';
    $estimateText = 'Pesanan sedang diproduksi, Estimasi waktu : 40-60 menit';
}
// STEP 1: Verifikasi (menunggu verifikasi)
elseif ($statusBayar === 'menunggu verifikasi' && empty($verifiedAt)) {
    $progressStep = 1;
    $progressText = 'Verifikasi Pembayaran';
    $progressIcon = '🔍';
    $estimateText = 'Menunggu Verifikasi Pembayaran, Estimasi waktu : 3 menit.';
}
// Kalau lunas tapi belum ada produksi & belum dikirim (misal ready stock diproses)
elseif ($statusBayar === 'lunas') {
    // anggap sedang menuju produksi / diproses
    $progressStep = 2;
    $progressText = 'Pesanan Sedang Diproses';
    $progressIcon = '🧑‍🍳';
    $estimateText = 'Pesanan sedang diproduksi, Estimasi waktu : 40-60 menit';
}

// Helper UI progress-line (4 step -> 0%, 33.33%, 66.66%, 100%)
$progressFill = 0;
if ($progressStep <= 1) $progressFill = 0;
elseif ($progressStep == 2) $progressFill = 33.33;
elseif ($progressStep == 3) $progressFill = 66.66;
else $progressFill = 100;

?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Pesanan #<?= $id_pesanan ?> - Mamamteluss</title>
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
    <style>
        body{background:#f8f9fa;}
        .section-card{border-radius:16px;}

        .progress-tracker {
            background: white;
            border-radius: 20px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: 0 2px 15px rgba(0,0,0,0.08);
        }

        .progress-main {
            display: flex;
            align-items: flex-start;
            gap: 20px;
            margin-bottom: 20px;
        }

        .progress-icon-big {
            width: 70px;
            height: 70px;
            font-size: 36px;
            background: linear-gradient(135deg, #ff6b9d 0%, #ff99bb 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 15px rgba(255, 107, 157, 0.3);
            flex-shrink: 0;
        }

        .progress-info { flex: 1; }

        .progress-info h4 {
            margin: 0 0 8px 0;
            font-size: 22px;
            font-weight: 700;
            color: #2c3e50;
        }

        .progress-info .estimate {
            color: #7f8c8d;
            font-size: 14px;
        }

        /* Steps Container (Horizontal) */
        .steps-container {
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: relative;
            padding: 0 10px;
        }

        .step {
            flex: 1;
            text-align: center;
            position: relative;
            z-index: 2;
        }

        .step-circle {
            width: 50px;
            height: 50px;
            margin: 0 auto 10px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            transition: all 0.3s ease;
            position: relative;
        }

        .step.completed .step-circle {
            background: #10b981;
            color: white;
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
        }

        .step.active .step-circle {
            background: linear-gradient(135deg, #ff6b9d 0%, #ff99bb 100%);
            color: white;
            box-shadow: 0 4px 15px rgba(255, 107, 157, 0.4);
            animation: pulse 2s infinite;
        }

        .step.pending .step-circle {
            background: #e5e7eb;
            color: #9ca3af;
        }

        .step-label {
            font-size: 12px;
            color: #6b7280;
            font-weight: 500;
        }

        .step.active .step-label {
            color: #ff5a1f;
            font-weight: 700;
        }

        .step.completed .step-label {
            color: #10b981;
            font-weight: 600;
        }

        /* Progress Line */
        .progress-line {
            position: absolute;
            top: 25px;
            left: 0;
            right: 0;
            height: 4px;
            background: #e5e7eb;
            z-index: 1;
        }

        .progress-line-fill {
            height: 100%;
            background: linear-gradient(90deg, #10b981 0%, #ff6b9d 100%);
            transition: width 0.5s ease;
        }

        @keyframes pulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.05); }
        }

        @media (max-width: 768px) {
            .step-label { font-size: 10px; }
        }
    </style>
</head>
<body>
<?php if (file_exists('navbar.php')) include 'navbar.php'; ?>

<div class="container my-4">

<!-- PROGRESS TRACKER -->
<div class="progress-tracker">
    <div class="progress-main">
        <div class="progress-icon-big">
            <?= $progressIcon ?>
        </div>
        <div class="progress-info">
            <h4><?= htmlspecialchars($progressText) ?></h4>
            <?php if ($estimateText): ?>
                <div class="estimate"><?= htmlspecialchars($estimateText) ?></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="steps-container">
        <div class="progress-line">
            <div class="progress-line-fill" style="width: <?= $progressFill ?>%;"></div>
        </div>

        <!-- STEP 1: Verifikasi -->
        <div class="step <?= $progressStep > 1 ? 'completed' : ($progressStep == 1 ? 'active' : 'pending') ?>">
            <div class="step-circle">
                <?= $progressStep > 1 ? '✓' : '🔍' ?>
            </div>
            <div class="step-label">Verifikasi</div>
        </div>

        <!-- STEP 2: Produksi -->
        <div class="step <?= $progressStep > 2 ? 'completed' : ($progressStep == 2 ? 'active' : 'pending') ?>">
            <div class="step-circle">
                <?= $progressStep > 2 ? '✓' : '🧑‍🍳' ?>
            </div>
            <div class="step-label">Produksi</div>
        </div>

        <!-- STEP 3: Pengiriman -->
        <div class="step <?= $progressStep > 3 ? 'completed' : ($progressStep == 3 ? 'active' : 'pending') ?>">
            <div class="step-circle">
                <?= $progressStep > 3 ? '✓' : '🏍️' ?>
            </div>
            <div class="step-label">Pengiriman</div>
        </div>

        <!-- STEP 4: Sampai -->
        <div class="step <?= $progressStep == 4 ? 'completed' : 'pending' ?>">
            <div class="step-circle">
                <?= $progressStep == 4 ? '✓' : '🏠' ?>
            </div>
            <div class="step-label">Sampai</div>
        </div>
        

        
    </div>
</div>

<!-- HEADER STATUS -->
<div class="card section-card shadow-sm mb-4">
    <div class="card-body">
        <div class="d-flex justify-content-between align-items-start mb-3">
            <div>
                <h5 class="mb-1">Pesanan #<?= $id_pesanan ?></h5>
                <small class="text-muted">
                    <?= date('d M Y H:i', strtotime($order['tanggal_pesan'])) ?>
                </small>
            </div>
            <div class="text-end">
                <span class="badge <?= $statusBayar === 'lunas' ? 'bg-success' : 'bg-warning text-dark' ?>">
                    <?= htmlspecialchars(ucwords($statusBayar)) ?>
                </span>
            </div>
        </div>

        <?php if (!empty($order['catatan'])): ?>
            <div class="alert alert-info py-2 mb-0">
                <i class="bi bi-chat-left-text"></i>
                <strong>Catatan:</strong> <?= htmlspecialchars($order['catatan']) ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ALAMAT PENGIRIMAN -->
<div class="card section-card shadow-sm mb-4">
    <div class="card-body">
        <h6 class="fw-bold mb-3">
            <i class="bi bi-geo-alt-fill text-danger"></i>
            Informasi Pengiriman
        </h6>

        <div class="mb-3">
            <small class="text-muted">Dari:</small>
            <div class="fw-semibold"><?= htmlspecialchars($order['nama_toko'] ?? 'Mamamteluss Bakery') ?></div>
            <div class="small text-muted">
                <?= nl2br(htmlspecialchars($order['alamat_toko'] ?? '-')) ?>
            </div>
        </div>

        <hr>

        <div>
            <small class="text-muted">Tujuan:</small>
            <div class="small">
                <?= nl2br(htmlspecialchars($order['alamat_tujuan'] ?? '-')) ?>
            </div>
        </div>
    </div>
</div>

<!-- DETAIL PRODUK -->
<div class="card section-card shadow-sm mb-4">
    <div class="card-body">
        <h6 class="fw-bold mb-3">Detail Pesanan</h6>
        <?php foreach ($items as $it): ?>
            <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-2">
                <div>
                    <div class="fw-semibold"><?= htmlspecialchars($it['nama_produk']) ?></div>
                    <div class="small text-muted">
                        <?= (int)$it['jumlah'] ?> × Rp <?= number_format((float)$it['harga'], 0, ',', '.') ?>
                    </div>
                </div>
                <div class="fw-semibold">
                    Rp <?= number_format((float)$it['subtotal'], 0, ',', '.') ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- RINGKASAN PEMBAYARAN -->
<div class="card section-card shadow-sm mb-4">
    <div class="card-body">
        <h6 class="fw-bold mb-3">Ringkasan Pembayaran</h6>
        <div class="d-flex justify-content-between mb-2">
            <span>Total Produk</span>
            <span>Rp <?= number_format($total_produk, 0, ',', '.') ?></span>
        </div>
        <div class="d-flex justify-content-between mb-2">
            <span>Biaya Pengiriman</span>
            <span>Rp <?= number_format($ongkir, 0, ',', '.') ?></span>
        </div>
        <hr>
        <div class="d-flex justify-content-between">
            <span class="fw-bold">Total Bayar</span>
            <span class="fw-bold text-danger fs-5">
                Rp <?= number_format($jumlah_bayar, 0, ',', '.') ?>
            </span>
        </div>
    </div>
</div>

<!-- BUTTON AKSI -->
<div class="d-flex justify-content-between mb-5">
    <a href="dashboardpelanggan.php" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> Kembali
    </a>
    <a href="ongoingpesanan.php" class="btn btn-primary">
        Pesanan Lain <i class="bi bi-arrow-right"></i>
    </a>
</div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
