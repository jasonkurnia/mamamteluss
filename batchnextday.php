<?php
session_start();
include 'database.php';
include 'admin_header.php';

if (!isset($_SESSION['id_user']) || !isset($_SESSION['id_role']) || $_SESSION['id_role'] != 1) {
    header("Location: index.php");
    exit;
}

$fromPesanan  = intval($_GET['from_pesanan'] ?? 0);
$autoProdukId = intval($_GET['id_produk'] ?? 0);


$sql = "
SELECT 
    b.id_bom,
    b.id_produk,
    b.jumlah_per_batch,
    b.estimasi_waktu_menit,
    p.nama_produk
FROM bom b
JOIN produk p ON b.id_produk = p.id_produk
ORDER BY p.nama_produk ASC
";
$res = mysqli_query($conn, $sql);
$boms = [];
while ($r = mysqli_fetch_assoc($res)) {
    $boms[] = $r;
}

$todayYmd = date('Ymd');
$prefix   = 'BATCH-' . $todayYmd . '-';

$lastCode = null;
$stmt = mysqli_prepare(
    $conn,
    "SELECT kode_batch 
     FROM batch_production 
     WHERE kode_batch LIKE CONCAT(?, '%') 
     ORDER BY id_batch_production DESC 
     LIMIT 1"
);
mysqli_stmt_bind_param($stmt, 's', $prefix);
mysqli_stmt_execute($stmt);
$resStmt = mysqli_stmt_get_result($stmt);
$row = mysqli_fetch_assoc($resStmt);
if ($row && !empty($row['kode_batch'])) {
    $lastCode = $row['kode_batch'];
}
mysqli_stmt_close($stmt);

$nextNum = 1;
if ($lastCode) {
    $parts = explode('-', $lastCode);
    $lastInt = intval(end($parts));
    $nextNum = $lastInt + 1;
}
$generatedKode = $prefix . str_pad($nextNum, 3, '0', STR_PAD_LEFT);
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Buat Batch Production - Mamamteluss</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{background:#fff8f9}
.card-custom{box-shadow:0 6px 18px rgba(0,0,0,.05);border-radius:12px}
.btn-pink{background:#ff99bb;color:#fff;border:none}
.btn-pink:hover{opacity:.9}
.small-muted{color:#666;font-size:.95rem}
</style>
</head>

<body class="p-4">
<div class="container" style="max-width:900px">

<h3 class="mb-3">Buat Batch Production</h3>
<a href="indexbatch.php" class="btn btn-outline-secondary mb-3">← Back</a>
<?php
// Cek kapasitas produksi besok
include 'check_kapasitas_produksi.php';
$besok = date('Y-m-d', strtotime('tomorrow'));
$kapasitasBesok = checkKapasitasProduksi($conn, $besok, 0);
$persenKapasitas = $kapasitasBesok['persentase_used'];

$alertClass = 'info';
$alertIcon = 'calendar-check';
if ($persenKapasitas >= 90) {
    $alertClass = 'danger';
    $alertIcon = 'exclamation-triangle';
} elseif ($persenKapasitas >= 70) {
    $alertClass = 'warning';
    $alertIcon = 'exclamation-circle';
} elseif ($persenKapasitas >= 50) {
    $alertClass = 'primary';
    $alertIcon = 'clock';
}
?>


<div class="alert alert-<?= $alertClass ?> mb-3">
    <div class="d-flex justify-content-between align-items-center">
        <div>
            <i class="bi bi-<?= $alertIcon ?>"></i>
            <strong>Kapasitas Produksi Besok (<?= date('d M Y', strtotime($besok)) ?>):</strong>
            <?= formatMinutToJam($kapasitasBesok['used_menit']) ?> / <?= formatMinutToJam($kapasitasBesok['max_menit']) ?>
            (<?= $persenKapasitas ?>%)
        </div>
        <div class="text-end">
            <small class="text-muted d-block">Sisa: <?= formatMinutToJam($kapasitasBesok['sisa_menit']) ?></small>
        </div>
    </div>
    

    <div class="progress mt-2" style="height: 8px;">
        <div class="progress-bar bg-<?= $alertClass ?>" 
             role="progressbar" 
             style="width: <?= $persenKapasitas ?>%">
        </div>
    </div>
</div>


<?php if (isset($_SESSION['flash_message'])): ?>
<div class="alert alert-<?= $_SESSION['flash_type'] ?? 'info' ?> alert-dismissible fade show">
    <pre style="white-space: pre-wrap; margin: 0;"><?= htmlspecialchars($_SESSION['flash_message']) ?></pre>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php 
    unset($_SESSION['flash_message'], $_SESSION['flash_type']);
endif; 
?>



<div class="card card-custom p-4">

<?php if (empty($boms)): ?>
    <div class="alert alert-warning">
        Belum ada BoM. Silakan buat BoM terlebih dahulu.
    </div>
<?php else: ?>

<form method="post" action="batchnextday_store.php" id="formBatch">



<input type="hidden" name="pesanan_id" value="<?= $fromPesanan ?>">

<div class="mb-3">
    <label class="form-label">Produk (BoM)</label>
    <select name="id_bom" id="id_bom" class="form-control" required>
        <option value="">-- Pilih BoM --</option>
        <?php foreach ($boms as $b): ?>
            <option value="<?= $b['id_bom'] ?>"
                <?= ($autoProdukId === intval($b['id_produk'])) ? 'selected' : '' ?>
                data-jumlah="<?= $b['jumlah_per_batch'] ?>"
                data-estimasi="<?= $b['estimasi_waktu_menit'] ?>">
                <?= htmlspecialchars($b['nama_produk']) ?>
                — <?= $b['jumlah_per_batch'] ?> unit/batch
            </option>
        <?php endforeach; ?>
    </select>
</div>

<div class="row g-3">
    <div class="col-md-4">
        <label class="form-label">Kode Batch</label>
        <input type="text" class="form-control" name="kode_batch"
               value="<?= htmlspecialchars($generatedKode) ?>" readonly>
    </div>

    <div class="col-md-4">
        <label class="form-label">Jumlah Produksi</label>
        <input type="text" id="display_qty" class="form-control" readonly>
    </div>

    <div class="col-md-4">
        <label class="form-label">Estimasi Waktu</label>
        <input type="text" id="display_estimasi" class="form-control" readonly>
    </div>
</div>

<div class="mt-3">
    <label class="form-label">Estimasi Biaya Produksi</label>
    <div id="display_biaya" class="p-2 border bg-white small-muted">
        Pilih BoM untuk melihat estimasi biaya.
    </div>
</div>

<div class="mt-3">
    <label class="form-label">Keterangan (opsional)</label>
    <textarea name="keterangan" class="form-control"></textarea>
</div>

<input type="hidden" name="qty_produksi" id="qty_produksi">

<button class="btn btn-primary mt-4 w-100">
    <i class="bi bi-calendar-plus"></i>
    Tambahkan ke Perencanaan Batch Production
</button>


</form>
<?php endif; ?>
</div>
</div>

<script>
const selectBom = document.getElementById('id_bom');
const qtyView   = document.getElementById('display_qty');
const estView   = document.getElementById('display_estimasi');
const biayaView = document.getElementById('display_biaya');
const qtyHidden = document.getElementById('qty_produksi');

function clearUI(){
    qtyView.value = '';
    estView.value = '';
    biayaView.textContent = 'Pilih BoM untuk melihat estimasi biaya.';
    qtyHidden.value = '';
}

selectBom.addEventListener('change', () => {
    const opt = selectBom.selectedOptions[0];
    if (!opt || !opt.value) {
        clearUI(); return;
    }

    const jumlah   = opt.dataset.jumlah || 0;
    const estimasi = opt.dataset.estimasi || 0;

    qtyView.value   = jumlah;
    estView.value   = estimasi + ' menit';
    qtyHidden.value = jumlah;

    biayaView.textContent = 'Menghitung biaya...';

    fetch('ajax_get_bom_detail.php', {
        method: 'POST',
        headers: {'Content-Type':'application/json'},
        body: JSON.stringify({ id_bom: opt.value })
    })
    .then(r => r.json())
    .then(j => {
        if (!j || j.status !== 'ok') {
            biayaView.textContent = 'Gagal menghitung biaya.';
            return;
        }
        const fd = new FormData();
        fd.append('jumlah_per_batch', j.jumlah_per_batch);
        j.lines.forEach(l => {
            fd.append('bahan_id[]', l.id_bahan);
            fd.append('qty[]', l.qty_per_unit);
            fd.append('satuan_id[]', l.satuan_id || '');
        });
        return fetch('calc_bom_cost.php', { method:'POST', body: fd });
    })
    .then(r => r.json())
    .then(j2 => {
        if (!j2 || j2.status !== 'ok') {
            biayaView.textContent = 'Perhitungan biaya gagal.';
            return;
        }
        const rupiah = new Intl.NumberFormat('id-ID',{
            style:'currency',currency:'IDR',maximumFractionDigits:0
        });
        biayaView.innerHTML =
            `<strong>${rupiah.format(j2.total_cost_per_batch)}</strong>
             per batch • per unit:
             <strong>${rupiah.format(j2.total_cost_per_unit)}</strong>`;
    })
    .catch(() => biayaView.textContent = 'Gagal menghitung biaya.');
});

if (selectBom.value) {
    selectBom.dispatchEvent(new Event('change'));
}
</script>

</body>
</html>
<?php include 'admin_footer.php'; ?>