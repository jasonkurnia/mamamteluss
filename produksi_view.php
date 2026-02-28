<?php
session_start();
include 'database.php';
include 'admin_header.php';

if (!isset($_SESSION['id_user']) || !isset($_SESSION['id_role']) || $_SESSION['id_role'] != 1) {
    header("Location: index.php"); exit;
}
$id = intval($_GET['id'] ?? 0);
if ($id <= 0) { header("Location: indexproduksi.php"); exit; }

$sql = "SELECT pr.*, p.nama_produk, bp.kode_batch 
        FROM produksi pr
        LEFT JOIN produk p ON pr.produk_id = p.id_produk
        LEFT JOIN batch_production bp ON pr.batch_production_id = bp.id_batch_production
        WHERE pr.id_produksi = ?";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$pr = mysqli_fetch_assoc($res);
if (!$pr) { header("Location: indexproduksi.php"); exit; }

$q = mysqli_query($conn, "SELECT * FROM quality_control WHERE produksi_id = $id");
$qc = mysqli_fetch_assoc($q);
?>
<!doctype html>
<html>
<head><meta charset="utf-8"><title>Detail Produksi</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
  body { background:#fff8f9; color:#222; }
  .btn-pink{background:#ff99bb;color:#fff;border:none}
  .btn-pink:hover{background:#ff7aa8;color:#fff}
  .card-custom{box-shadow:0 6px 18px rgba(0,0,0,0.04);border-radius:10px}
  .container{max-width:900px}
</style>
</head>
<body class="p-4">
<div class="container">
  <h3>Produksi #<?= $pr['id_produksi'] ?></h3>
  <a href="indexproduksi.php" class="btn btn-outline-secondary mb-3">Kembali</a>

  <div class="card card-custom p-3 mb-3">
    <p>Produk: <strong><?= htmlspecialchars($pr['nama_produk']) ?></strong></p>
    <p>Batch: <?= htmlspecialchars($pr['kode_batch']) ?> (ID <?= $pr['batch_production_id'] ?>)</p>
    <p>Qty Produksi: <?= $pr['qty_produksi'] ?></p>
    <p>Biaya Operasional: <?= $pr['biaya_operasional'] ?></p>
    <p>Tanggal Produksi: <?= $pr['tanggal_produksi'] ?></p>
  </div>

  <div class="card card-custom p-3">
    <h5>Quality Control</h5>
    <?php if(!$qc): ?>
      <div class="alert alert-warning">Belum ada QC. <a href="qc_create.php?produksi_id=<?= $pr['id_produksi'] ?>" class="btn btn-sm btn-pink">Buat QC</a></div>
    <?php else: ?>
      <p>Qty Lolos: <?= htmlspecialchars($qc['qty_lolos']) ?> | Qty Gagal: <?= htmlspecialchars($qc['qty_gagal']) ?></p>
      <p>Catatan QC: <?= nl2br(htmlspecialchars($qc['catatan'])) ?></p>
    <?php endif; ?>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php include 'admin_footer.php'; ?>