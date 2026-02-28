<?php
session_start();
include 'database.php';
include 'admin_header.php';

if (!isset($_SESSION['id_user']) || !isset($_SESSION['id_role']) || $_SESSION['id_role'] != 1) {
    header("Location: index.php"); exit;
}
$msg = isset($_GET['msg']) ? htmlspecialchars($_GET['msg']) : '';
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Produksi</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
  <style>
    body { background:#fff8f9; color:#222; }
    .btn-pink{background:#ff99bb;color:#fff;border:none}
    .btn-pink:hover{background:#ff7aa8;color:#fff}
    .card-custom{box-shadow:0 6px 18px rgba(0,0,0,0.04);border-radius:10px}
    .container{max-width:1000px}
    table.table td, table.table th{vertical-align:middle}
    .small-note { font-size:0.85rem; color:#666; }
  </style>
</head>
<body class="p-4">
<div class="container">
  <h3>Produksi</h3>
  <?php if($msg): ?><div class="alert alert-info"><?= $msg ?></div><?php endif; ?>

  <div class="card card-custom p-3">
    <div class="table-responsive">
      <table class="table table-striped">
        <thead>
          <tr>
            <th>ID</th>
            <th>Produk</th>
            <th>Qty</th>
            <th>Tgl Produksi</th>
            <th>Batch ID</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
        <?php
        // Ambil produksi beserta jumlah QC terkait (jika ada)
        $sql = "SELECT pr.*, p.nama_produk, COUNT(qc.produksi_id) AS qc_count
                FROM produksi pr
                JOIN produk p ON pr.produk_id = p.id_produk
                LEFT JOIN quality_control qc ON qc.produksi_id = pr.id_produksi
                GROUP BY pr.id_produksi
                ORDER BY pr.id_produksi DESC";
        $res = mysqli_query($conn, $sql);
        while ($r = mysqli_fetch_assoc($res)):
            $qc_count = intval($r['qc_count'] ?? 0);
            $hasQC = $qc_count > 0;
        ?>
          <tr>
            <td><?= htmlspecialchars($r['id_produksi']) ?></td>
            <td><?= htmlspecialchars($r['nama_produk']) ?></td>
            <td><?= htmlspecialchars($r['qty_produksi']) ?></td>
            <td><?= htmlspecialchars($r['tanggal_produksi']) ?></td>
            <td><?= htmlspecialchars($r['batch_production_id']) ?></td>
            <td>
              <div class="d-flex gap-1 align-items-center">
                <!-- View -->
                <a href="produksi_view.php?id=<?= $r['id_produksi'] ?>"
                   class="btn btn-sm btn-pink"
                   data-bs-toggle="tooltip" data-bs-placement="top"
                   title="Lihat detail produksi #<?= htmlspecialchars($r['id_produksi']) ?>">
                  <i class="bi bi-eye"></i>
                </a>

                <?php if ($hasQC): ?>
                  <!-- Jika sudah ada QC: tampilkan badge & tooltip (tidak ada tombol delete) -->
                  <span class="badge bg-secondary"
                        data-bs-toggle="tooltip" data-bs-placement="top"
                        title="Tidak dapat dihapus: sudah ada hasil Quality Control (<?= $qc_count ?>)">
                    QC ✓
                  </span>
                <?php else: ?>
                  <!-- Jika belum ada QC: tampilkan tombol Delete -->
                  <a href="deleteproduksi.php?id=<?= $r['id_produksi'] ?>"
                     class="btn btn-sm btn-danger"
                     data-bs-toggle="tooltip" data-bs-placement="top"
                     title="Hapus produksi #<?= htmlspecialchars($r['id_produksi']) ?> (hanya jika belum ada QC)"
                     onclick="return confirm('Hapus produksi #<?= htmlspecialchars($r['id_produksi']) ?> ? (hanya bisa jika belum ada QC)');">
                    <i class="bi bi-trash"></i>
                  </a>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endwhile; ?>
        </tbody>
      </table>
    </div>
    <div class="small-note mt-2">Keterangan: Tombol <span class="badge bg-secondary">QC ✓</span> menunjukkan produksi sudah menjalani Quality Control dan tidak dapat dihapus.</div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Activate all Bootstrap tooltips on the page
document.addEventListener('DOMContentLoaded', function () {
  var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
  tooltipTriggerList.forEach(function (el) {
    new bootstrap.Tooltip(el);
  });
});
</script>
</body>
</html>
<?php include 'admin_footer.php'; ?>