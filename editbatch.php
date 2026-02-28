<?php
session_start();
include 'database.php';
if (!isset($_SESSION['id_user']) || !isset($_SESSION['id_role']) || $_SESSION['id_role'] != 1) { header("Location: index.php"); exit; }

$id = intval($_GET['id'] ?? 0);
if ($id <= 0) { header("Location: indexbatch.php?msg=" . urlencode("Batch tidak valid")); exit; }

$st = $conn->prepare("SELECT bp.*, dbp.qty_produksi, dbp.biaya_per_produk, p.nama_produk FROM batch_production bp LEFT JOIN detail_batch_produk dbp ON bp.id_batch_production = dbp.id_batch_production LEFT JOIN produk p ON dbp.id_produk = p.id_produk WHERE bp.id_batch_production = ? LIMIT 1");
$st->bind_param('i',$id);
$st->execute();
$batch = $st->get_result()->fetch_assoc();
$st->close();
if (!$batch) { header("Location: indexbatch.php?msg=" . urlencode("Batch tidak ditemukan")); exit; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (strtolower(trim($batch['status_batch'])) === 'selesai') { header("Location: editbatch.php?id={$id}&msg=" . urlencode("Tidak bisa edit: batch sudah selesai")); exit; }
    $kode = trim($_POST['kode_batch'] ?? '');
    $keterangan = trim($_POST['keterangan'] ?? '');
    if ($kode === '') { header("Location: editbatch.php?id={$id}&msg=" . urlencode("Kode wajib diisi")); exit; }

    $u = $conn->prepare("UPDATE batch_production SET kode_batch = ?, keterangan = ? WHERE id_batch_production = ?");
    $u->bind_param('ssi', $kode, $keterangan, $id);
    if ($u->execute()) header("Location: indexbatch.php?msg=" . urlencode("Batch diperbarui"));
    else header("Location: editbatch.php?id={$id}&msg=" . urlencode("Gagal update: " . $u->error));
    exit;
}
?>
<!doctype html>
<html>
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Edit Batch</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body class="p-4">
<div class="container" style="max-width:900px">
  <h3>Edit Batch #<?= htmlspecialchars($batch['id_batch_production']) ?></h3>
  <a href="indexbatch.php" class="btn btn-outline-secondary mb-3">Kembali</a>

  <?php if (isset($_GET['msg'])): ?><div class="alert alert-info"><?= htmlspecialchars($_GET['msg']) ?></div><?php endif; ?>

  <form method="post" class="card p-3">
    <div class="mb-3">
      <label>Kode Batch</label>
      <input type="text" name="kode_batch" class="form-control" value="<?= htmlspecialchars($batch['kode_batch']) ?>" required>
    </div>
    <div class="mb-3">
      <label>Produk</label>
      <input type="text" class="form-control" value="<?= htmlspecialchars($batch['nama_produk'] ?? '-') ?>" readonly>
    </div>
    <div class="mb-3">
      <label>Jumlah produksi per batch (tidak dapat diubah)</label>
      <input type="text" class="form-control" value="<?= htmlspecialchars($batch['qty_produksi'] ?? '-') ?>" readonly>
    </div>
    <div class="mb-3">
      <label>Estimasi waktu (menit) (tidak dapat diubah)</label>
      <input type="text" class="form-control" value="<?= htmlspecialchars($batch['estimasi_menit'] ?? '-') ?>" readonly>
    </div>
    <div class="mb-3">
      <label>Keterangan</label>
      <textarea name="keterangan" class="form-control"><?= htmlspecialchars($batch['keterangan'] ?? '') ?></textarea>
    </div>
    <div class="d-flex gap-2">
      <button class="btn btn-primary">Simpan</button>
      <a href="indexbatch.php" class="btn btn-outline-secondary">Batal</a>
    </div>
  </form>
</div>
</body>
</html>
