<?php
session_start();
include 'database.php';
include 'admin_header.php';

if (!isset($_SESSION['id_user']) || !isset($_SESSION['id_role']) || $_SESSION['id_role'] != 1) {
    header("Location: index.php"); exit;
}
$produksi_id = intval($_GET['produksi_id'] ?? 0);
if ($produksi_id <= 0) { header("Location: indexqc.php"); exit; }

$q = mysqli_query($conn, "SELECT pr.*, p.nama_produk FROM produksi pr JOIN produk p ON pr.produk_id = p.id_produk WHERE pr.id_produksi = $produksi_id");
$pr = mysqli_fetch_assoc($q);
if (!$pr) { header("Location: indexqc.php"); exit; }
?>
<!doctype html>
<html>
<head><meta charset="utf-8"><title>QC - Produksi <?= $produksi_id ?></title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
  body { background:#fff8f9; color:#222; }
  .btn-pink{background:#ff99bb;color:#fff;border:none}
  .btn-pink:hover{background:#ff7aa8;color:#fff}
  .card-custom{box-shadow:0 6px 18px rgba(0,0,0,0.04);border-radius:10px}
  .container{max-width:800px}
</style>
</head>
<body class="p-4">
<div class="container">
  <h3>Quality Control — Produksi #<?= $produksi_id ?></h3>
  <a href="indexqc.php" class="btn btn-outline-secondary mb-3">Kembali</a>

  <div class="card card-custom p-3 mb-3">
    <p>Produk: <strong><?= htmlspecialchars($pr['nama_produk']) ?></strong></p>
    <p>Qty Produksi: <strong><?= $pr['qty_produksi'] ?></strong></p>
  </div>

  <form method="post" action="qc_store.php">
    <input type="hidden" name="produksi_id" value="<?= $produksi_id ?>">
    <div class="mb-3">
      <label>Qty Lolos</label>
      <input type="number" name="qty_lolos" class="form-control" min="0" max="<?= $pr['qty_produksi'] ?>" required>
    </div>
    <div class="mb-3">
      <label>Qty Gagal</label>
      <input type="number" name="qty_gagal" class="form-control" min="0" max="<?= $pr['qty_produksi'] ?>" required>
    </div>
    <div class="mb-3">
      <label>Catatan QC</label>
      <textarea name="catatan" class="form-control"></textarea>
    </div>
    <button class="btn btn-pink">Simpan QC & Masukkan Produk ke Stok</button>
  </form>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php include 'admin_footer.php'; ?>