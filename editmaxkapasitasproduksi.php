<?php
session_start();
include 'database.php';
include 'admin_header.php';

// ================== AUTH ADMIN ==================
if (!isset($_SESSION['id_user']) || $_SESSION['id_role'] != 1) {
    header("Location: index.php");
    exit;
}

$msg = '';

// ================== AMBIL DATA SETTING ==================
$res = mysqli_query($conn, "SELECT * FROM produksi_setting WHERE id = 1");
$setting = mysqli_fetch_assoc($res);

// ================== HANDLE SIMPAN ==================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $max_menit = isset($_POST['max_menit']) ? (int)$_POST['max_menit'] : 0;
    $keterangan = trim($_POST['keterangan'] ?? '');

    // Validasi input
    if ($max_menit <= 0) {
        $msg = "Maksimal menit per hari harus lebih dari 0.";
    } elseif ($max_menit > 1440) {
        $msg = "Maksimal menit per hari tidak boleh lebih dari 1440 menit (24 jam).";
    } else {

        if ($setting) {
            // UPDATE
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE produksi_setting 
                 SET max_menit_per_hari=?, keterangan=?, updated_at=NOW() 
                 WHERE id=1"
            );
            mysqli_stmt_bind_param($stmt, 'is', $max_menit, $keterangan);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        } else {
            // INSERT (jika belum ada)
            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO produksi_setting (id, max_menit_per_hari, keterangan, updated_at)
                 VALUES (1, ?, ?, NOW())"
            );
            mysqli_stmt_bind_param($stmt, 'is', $max_menit, $keterangan);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }

        $msg = "Pengaturan kapasitas produksi berhasil diperbarui.";
        $res = mysqli_query($conn, "SELECT * FROM produksi_setting WHERE id = 1");
        $setting = mysqli_fetch_assoc($res);
    }
}

// Konversi menit ke jam untuk ditampilkan
$jam = 0;
$menit = 0;
if ($setting) {
    $jam = floor($setting['max_menit_per_hari'] / 60);
    $menit = $setting['max_menit_per_hari'] % 60;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Edit Kapasitas Produksi</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
    body {
        background: #fff8f9;
    }
    .time-converter {
        background: #f8f9fa;
        padding: 12px 15px;
        border-radius: 6px;
        margin-top: 10px;
        border-left: 4px solid #0d6efd;
    }
    .time-converter p {
        margin: 0;
        font-size: 14px;
        color: #495057;
    }
    .time-converter strong {
        color: #0d6efd;
    }
    .info-box {
        background: #e7f3ff;
        border-left: 4px solid #0d6efd;
        padding: 15px;
        margin-bottom: 20px;
        border-radius: 6px;
    }
    .info-box h6 {
        color: #084298;
        margin-bottom: 8px;
        font-weight: 600;
    }
    .info-box p {
        margin: 0;
        font-size: 14px;
        color: #495057;
    }
    .current-value {
        font-weight: 600;
        color: #0d6efd;
    }
</style>
</head>
<body>

<div class="container my-5" style="max-width:650px">
    <h3 class="mb-4">⚙️ Pengaturan Kapasitas Produksi</h3>

    <?php if ($msg): ?>
        <div class="alert <?= strpos($msg, 'berhasil') !== false ? 'alert-success' : 'alert-danger' ?>">
            <?= htmlspecialchars($msg) ?>
        </div>
    <?php endif; ?>

    <?php if ($setting): ?>
        <div class="info-box">
            <h6>📊 Kapasitas Saat Ini</h6>
            <p>
                Maksimal kapasitas: 
                <span class="current-value">
                    <?= number_format($setting['max_menit_per_hari']) ?> menit 
                    (<?= $jam ?> jam <?= $menit > 0 ? $menit . ' menit' : '' ?>)
                </span>
            </p>
            <?php if ($setting['keterangan']): ?>
                <p style="margin-top: 5px;">
                    Keterangan: <?= htmlspecialchars($setting['keterangan']) ?>
                </p>
            <?php endif; ?>
            <p style="margin-top: 5px; font-size: 12px; color: #6c757d;">
                Terakhir diperbarui: <?= date('d/m/Y H:i', strtotime($setting['updated_at'])) ?>
            </p>
        </div>
    <?php endif; ?>

    <div class="card shadow-sm">
        <div class="card-body">

            <form method="post">

                <div class="mb-3">
                    <label class="form-label fw-bold">
                        Maksimal Menit Per Hari <span class="text-danger">*</span>
                    </label>
                    <input 
                        type="number" 
                        name="max_menit" 
                        id="max_menit"
                        class="form-control"
                        min="1" 
                        max="1440"
                        value="<?= $setting ? $setting['max_menit_per_hari'] : 480 ?>"
                        required
                        onchange="updateTimeConverter()"
                    >
                    <small class="text-muted">
                        Masukkan dalam menit (Maks: 1440 menit = 24 jam)
                    </small>
                    
                    <div class="time-converter" id="timeConverter">
                        <p><strong>Konversi:</strong> <span id="convertedTime">
                            <?= $jam ?> jam <?= $menit > 0 ? $menit . ' menit' : '' ?>
                        </span></p>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold">Keterangan</label>
                    <textarea 
                        name="keterangan" 
                        class="form-control" 
                        rows="3"
                        placeholder="Contoh: Kapasitas untuk 2 shift kerja @ 4 jam"
                    ><?= $setting ? htmlspecialchars($setting['keterangan']) : '' ?></textarea>
                    <small class="text-muted">
                        Catatan tambahan tentang pengaturan kapasitas (opsional)
                    </small>
                </div>

                <div class="d-flex justify-content-between">
                    <button class="btn btn-primary">
                        💾 Simpan Perubahan
                    </button>
                </div>

            </form>

        </div>
    </div>
</div>

<script>
function updateTimeConverter() {
    const menitInput = document.getElementById('max_menit');
    const convertedTimeEl = document.getElementById('convertedTime');
    
    const totalMenit = parseInt(menitInput.value) || 0;
    const jam = Math.floor(totalMenit / 60);
    const menit = totalMenit % 60;
    
    let timeText = '';
    if (jam > 0) {
        timeText = jam + ' jam';
        if (menit > 0) {
            timeText += ' ' + menit + ' menit';
        }
    } else {
        timeText = menit + ' menit';
    }
    
    convertedTimeEl.textContent = timeText;
}

// Update converter saat halaman dimuat
document.addEventListener('DOMContentLoaded', function() {
    updateTimeConverter();
});
</script>

</body>
</html>
<?php include 'admin_footer.php'; ?>