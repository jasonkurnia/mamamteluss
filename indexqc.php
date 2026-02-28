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
  <title>Quality Control - Mamamteluss</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
  <style>
    body { background:#fff8f9; color:#222; }
    .btn-pink{background:#ff99bb;color:#fff;border:none}
    .btn-pink:hover{background:#ff7aa8;color:#fff}
    .card-custom{box-shadow:0 6px 18px rgba(0,0,0,0.04);border-radius:10px}
    .container{max-width:1100px}
    table.table td, table.table th{vertical-align:middle}
    .tab-btn { margin-right:6px; }
    .btn-cancel { background:#e74c3c; color:#fff; border:none; }
    .btn-cancel:hover { background:#c0392b; color:#fff; }
  </style>
</head>
<body class="p-4">
<div class="container">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h3 class="mb-0">Quality Control (QC)</h3>
    <div>
    </div>
  </div>

  <?php if ($msg): ?>
    <div class="alert alert-info"><?= $msg ?></div>
  <?php endif; ?>

  <div class="card card-custom p-3 mb-3">
    <!-- Nav tabs -->
    <ul class="nav nav-tabs" id="qcTabs" role="tablist">
      <li class="nav-item" role="presentation">
        <button class="nav-link active" id="pending-tab" data-bs-toggle="tab" data-bs-target="#pending" type="button" role="tab" aria-controls="pending" aria-selected="true">
          Pending QC
        </button>
      </li>
      <li class="nav-item" role="presentation">
        <button class="nav-link" id="history-tab" data-bs-toggle="tab" data-bs-target="#history" type="button" role="tab" aria-controls="history" aria-selected="false">
          QC History
        </button>
      </li>
    </ul>

    <div class="tab-content mt-3">
      <!-- Pending QC Tab -->
      <div class="tab-pane fade show active" id="pending" role="tabpanel" aria-labelledby="pending-tab">
        <div class="table-responsive">
          <table class="table table-striped">
            <thead>
              <tr>
                <th>ID Produksi</th>
                <th>Produk</th>
                <th>Qty Produksi</th>
                <th>Tanggal Produksi</th>
                <th>Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php
              $sqlPending = "SELECT pr.*, p.nama_produk
                             FROM produksi pr
                             JOIN produk p ON pr.produk_id = p.id_produk
                             WHERE pr.id_produksi NOT IN (SELECT produksi_id FROM quality_control)
                             ORDER BY pr.id_produksi DESC";
              $resPending = mysqli_query($conn, $sqlPending);
              if ($resPending && mysqli_num_rows($resPending) > 0):
                while ($row = mysqli_fetch_assoc($resPending)):
              ?>
              <tr>
                <td><?= htmlspecialchars($row['id_produksi']) ?></td>
                <td><?= htmlspecialchars($row['nama_produk']) ?></td>
                <td><?= htmlspecialchars($row['qty_produksi']) ?></td>
                <td><?= htmlspecialchars($row['tanggal_produksi']) ?></td>
                <td>
                  <a href="qc_create.php?produksi_id=<?= urlencode($row['id_produksi']) ?>"
                     class="btn btn-sm btn-pink"
                     data-bs-toggle="tooltip" data-bs-placement="top"
                     title="Lakukan QC untuk produksi #<?= htmlspecialchars($row['id_produksi']) ?>">
                     <i class="bi bi-clipboard-check"></i> Lakukan QC
                  </a>
                </td>
              </tr>
              <?php
                endwhile;
              else:
              ?>
              <tr><td colspan="5" class="text-center text-muted">Tidak ada produksi yang menunggu QC.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <!-- History QC Tab -->
      <div class="tab-pane fade" id="history" role="tabpanel" aria-labelledby="history-tab">
        <div class="table-responsive">
          <table class="table table-striped">
            <thead>
              <tr>
                <th>#</th>
                <th>ID Produksi</th>
                <th>Produk</th>
                <th>Qty Produksi</th>
                <th>Qty Lolos</th>
                <th>Qty Gagal</th>
                <th>Catatan</th>
                <th>Tanggal QC</th>
                <th>Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php
              // Ambil semua history QC bergabung dengan produksi & produk
              $sqlHistory = "SELECT qc.*, pr.qty_produksi AS produksi_qty, pr.tanggal_produksi, p.nama_produk
                             FROM quality_control qc
                             JOIN produksi pr ON qc.produksi_id = pr.id_produksi
                             LEFT JOIN produk p ON pr.produk_id = p.id_produk
                             ORDER BY qc.id_quality_control DESC";
              $resHistory = mysqli_query($conn, $sqlHistory);
              if ($resHistory && mysqli_num_rows($resHistory) > 0):
                while ($h = mysqli_fetch_assoc($resHistory)):
              ?>
              <tr>
                <td><?= htmlspecialchars($h['id_quality_control']) ?></td>
                <td><?= htmlspecialchars($h['produksi_id']) ?></td>
                <td><?= htmlspecialchars($h['nama_produk'] ?? '-') ?></td>
                <td><?= htmlspecialchars($h['produksi_qty'] ?? '-') ?></td>
                <td><?= htmlspecialchars($h['qty_lolos']) ?></td>
                <td><?= htmlspecialchars($h['qty_gagal']) ?></td>
                <td style="max-width:220px;white-space:pre-wrap;"><?= nl2br(htmlspecialchars($h['catatan'] ?? '')) ?></td>
                <td><?= htmlspecialchars($h['created_at'] ?? $h['tanggal_qc'] ?? '-') ?></td>
                <td>
                  <div class="d-flex gap-1">
                    <!-- Removed "View" button per request -->

                    <form method="post" action="deleteqc.php" onsubmit="return confirm('Cancel QC #<?= htmlspecialchars($h['id_quality_control']) ?>? Ini hanya akan menghapus catatan QC.');" style="display:inline;">
                      <input type="hidden" name="id" value="<?= htmlspecialchars($h['id_quality_control']) ?>">
                      <button type="submit" class="btn btn-sm btn-cancel"
                              data-bs-toggle="tooltip" data-bs-placement="top"
                              title="Cancel QC #<?= htmlspecialchars($h['id_quality_control']) ?>">
                        Cancel
                      </button>
                    </form>

                  </div>
                </td>
              </tr>
              <?php
                endwhile;
              else:
              ?>
              <tr><td colspan="9" class="text-center text-muted">Belum ada history QC.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
  tooltipTriggerList.forEach(function (el) { new bootstrap.Tooltip(el); });

  // Activate the first tab (pending) by default (Bootstrap handles, but ensure)
  var firstTabEl = document.querySelector('#qcTabs button.nav-link.active');
  if (firstTabEl) new bootstrap.Tab(firstTabEl).show();
});
</script>
</body>
</html>
<?php include 'admin_footer.php'; ?>