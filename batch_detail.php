<?php
session_start();
include 'database.php';
include 'admin_header.php';

if (!isset($_SESSION['id_user']) || !isset($_SESSION['id_role']) || $_SESSION['id_role'] != 1) {
    header("Location: index.php"); exit;
}
$id = intval($_GET['id'] ?? 0);
if ($id <= 0) { header("Location: indexbatch.php"); exit; }


// ambil batch + detail
$st = $conn->prepare("SELECT bp.*, dbp.qty_produksi, dbp.id_produk, dbp.biaya_per_produk, p.nama_produk FROM batch_production bp LEFT JOIN detail_batch_produk dbp ON bp.id_batch_production = dbp.id_batch_production LEFT JOIN produk p ON dbp.id_produk = p.id_produk WHERE bp.id_batch_production = ? LIMIT 1");
$st->bind_param('i',$id);
$st->execute();
$batch = $st->get_result()->fetch_assoc();
$st->close();
if (!$batch) { header("Location: indexbatch.php?msg=" . urlencode("Batch tidak ditemukan")); exit; }

// ambil detail pemakaian bahan untuk batch
$st2 = $conn->prepare("SELECT dpb.id_detail_produksi, dpb.qty_digunakan, bb.nama_bahan, COALESCE(s.nama_satuan,'-') AS nama_satuan FROM detail_produksi_bahan dpb JOIN bahan_baku bb ON dpb.id_bahan = bb.id_bahan LEFT JOIN satuan s ON bb.satuan_id_satuan = s.id_satuan WHERE dpb.batch_production_id = ? ORDER BY dpb.id_detail_produksi ASC");
$st2->bind_param('i',$id);
$st2->execute();
$details = $st2->get_result()->fetch_all(MYSQLI_ASSOC);
$st2->close();


$serverNow = date('Y-m-d H:i:s');
$estimasi = intval($batch['estimasi_menit'] ?? 0);
$tgl_mulai = $batch['tanggal_mulai'];
$scheduled_end = null;
if ($tgl_mulai && $estimasi>0) $scheduled_end = date('Y-m-d H:i:s', strtotime($tgl_mulai . " +{$estimasi} minutes"));
?>
<!doctype html>
<html>
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Detail Batch</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"></head>
<body class="p-4">
<div class="container" style="max-width:900px">
  <h3>Detail Batch #<?= htmlspecialchars($batch['id_batch_production']) ?> (<?= htmlspecialchars($batch['kode_batch']) ?>)</h3>
  <a href="indexbatch.php" class="btn btn-outline-secondary mb-3">Kembali</a>

  <div class="card p-3 mb-3">
    <h5>Informasi Batch</h5>
    <p>Produk: <strong><?= htmlspecialchars($batch['nama_produk'] ?? '-') ?></strong></p>
    <p>Qty Produksi: <strong><?= htmlspecialchars($batch['qty_produksi'] ?? '-') ?></strong></p>
    <p>Status: <strong id="batchStatus"><?= htmlspecialchars($batch['status_batch'] ?? '-') ?></strong></p>
    <p>Tgl Mulai: <?= htmlspecialchars($tgl_mulai ?? '-') ?></p>
    <p>Tgl Selesai: <span id="tanggalSelesai"><?= htmlspecialchars($batch['tanggal_selesai'] ?? '-') ?></span></p>
    <?php if (!$batch['tanggal_selesai'] && $scheduled_end): ?>
      <p>Sisa waktu: <strong id="countdown" data-start="<?= htmlspecialchars($tgl_mulai) ?>" data-estimasi="<?= $estimasi ?>" data-servernow="<?= $serverNow ?>"><?= 'menghitung...' ?></strong></p>
    <?php endif; ?>
  </div>


  <div class="card p-3 mb-3">
    <h5>Bahan yang Dipakai</h5>
    <?php if (empty($details)): ?>
      <div class="text-muted">Belum ada catatan pemakaian bahan untuk batch ini.</div>
    <?php else: ?>
      <div class="table-responsive"><table class="table table-bordered"><thead><tr><th>#</th><th>Bahan</th><th>Qty Digunakan</th><th>Satuan</th></tr></thead><tbody>
      <?php $i=1; foreach($details as $d): ?>
        <tr><td><?= $i++ ?></td><td><?= htmlspecialchars($d['nama_bahan']) ?></td><td><?= htmlspecialchars($d['qty_digunakan']) ?></td><td><?= htmlspecialchars($d['nama_satuan']) ?></td></tr>
      <?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
  </div>


  <div class="card p-3">
    <h5>Aksi</h5>
    <?php if (strtolower(trim($batch['status_batch'] ?? '')) !== 'selesai'): ?>
      <form id="finishForm" method="post" action="produksi_finish.php">
        <input type="hidden" name="batch_id" value="<?= $id ?>">
        <div class="mb-2"><label>Qty Produksi (konfirmasi)</label><input type="number" name="qty_produksi" class="form-control" value="<?= htmlspecialchars($batch['qty_produksi'] ?? 0) ?>" required readonly></div>
        <div class="mb-2"><label>Biaya Operasional (total)</label><input type="number" name="biaya_operasional" class="form-control" value="0" step="0.01"></div>
        <div class="mb-2"><label>Keterangan</label><textarea name="keteranganoperasional" class="form-control"></textarea></div>
        <button type="submit" class="btn btn-pink">Finish Sekarang</button>
      </form>
    <?php else: ?>
      <div class="alert alert-info">Batch sudah selesai.</div>
    <?php endif; ?>
  </div>
</div>

<script>
(function(){
  const cd = document.getElementById('countdown');
  if (!cd) return;
  function parseTS(s){ return new Date(s.replace(' ', 'T')); }
  const start = cd.dataset.start;
  const estimasi = parseInt(cd.dataset.estimasi||'0',10);
  let serverNow = new Date(cd.dataset.servernow.replace(' ', 'T'));
  function tick(){
    const clientNow = new Date();
    const offset = clientNow.getTime() - serverNow.getTime();
    const effServerNow = new Date(clientNow.getTime() - offset);
    const startDt = parseTS(start);
    const scheduled = new Date(startDt.getTime() + estimasi*60*1000);
    let diff = scheduled.getTime() - effServerNow.getTime();
    if (diff <= 0) {
      cd.textContent = '00:00:00';
      if (!window._autoFinishTriggered) {
        window._autoFinishTriggered = true;
        fetch('produksi_finish.php', {
          method:'POST',
          headers:{'Content-Type':'application/x-www-form-urlencoded'},
          body:'auto=1&batch_id=' + encodeURIComponent(<?= $id ?>)
        }).then(r=>r.json()).then(j=>{
          if (j && j.status === 'ok') {
            document.getElementById('batchStatus').textContent = 'Selesai';
            document.getElementById('tanggalSelesai').textContent = j.tanggal_selesai || new Date().toISOString().slice(0,19).replace('T',' ');
            // reload page after short delay to refresh UI
            setTimeout(()=> location.reload(), 900);
          } else {
            console.warn('Auto finish failed', j);
          }
        }).catch(e=>console.error(e));
      }
      return;
    }
    const h = Math.floor(diff / 3600000); diff -= h*3600000;
    const m = Math.floor(diff / 60000); diff -= m*60000;
    const s = Math.floor(diff / 1000);
    cd.textContent = `${String(h).padStart(2,'0')}:${String(m).padStart(2,'0')}:${String(s).padStart(2,'0')}`;
  
    serverNow = new Date(serverNow.getTime() + 1000);
  }
  tick();
  setInterval(tick,1000);
})();
</script>
</body>
</html>
<?php include 'admin_footer.php'; ?>