<?php
include 'database.php';
include 'admin_header.php';

$sql = "SELECT * FROM supplier ORDER BY nama_supplier ASC";
$res = $conn->query($sql);
$js = mysqli_query($conn, "SELECT COUNT(*) AS total_supplier FROM supplier");
$jumlahsupplier = mysqli_fetch_assoc($js);


?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Manajemen Supplier - Mamamteluss</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
  :root{ --pink:#ff99bb; }
  body{background:#fff8f9; font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial;}
  .container-card{max-width:1100px;margin:20px auto;padding:16px;}
  .header-row{display:flex;gap:12px;align-items:center;justify-content:space-between;margin-bottom:16px;}
  .title-center{flex:1;text-align:center;font-weight:600;font-size:1.25rem;}
  .btn-pink{background:var(--pink);color:#fff;border:none;}
  .feed-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:16px;}
  .card-item{background:#fff;border-radius:12px;padding:14px;box-shadow:0 8px 26px rgba(0,0,0,0.06);display:flex;flex-direction:column;justify-content:space-between;min-height:120px;}
  .small-meta{font-size:0.95rem;color:#6c757d;margin-top:6px;}
  .actions{display:flex;gap:8px;margin-top:10px;justify-content:flex-end;}
  @media (max-width:767.98px){
    .header-row{flex-direction:column;align-items:stretch;gap:10px;}
    .title-center{order:2;text-align:left;}
    .header-row .header-actions{order:1;display:flex;gap:8px;justify-content:flex-end;}
    .feed-grid{grid-template-columns:1fr;}
    .actions{flex-direction:column;align-items:stretch;}
    .actions a{width:100%;}
  }
</style>
</head>
<body>

<div class="container-card">
  <div class="header-row">
    <div style="width:1px;visibility:hidden;"></div>
    <div class="title-center">Manajemen Supplier</div>
    <div class="header-actions">
      <a href="tambahsupplier.php" class="btn btn-pink btn-sm">+ Tambah Supplier</a>
    </div>
  </div>

  <?php if ($res === false): ?>
      <div class="alert alert-danger">Query error: <?= htmlspecialchars($conn->error) ?></div>
  <?php endif; ?>

  <div class="feed-grid">
    <?php while ($row = $res->fetch_assoc()): ?>
      <div class="card-item">
        <div>
          <h5 class="mb-1"><?= htmlspecialchars($row['nama_supplier']) ?></h5>
          <div class="small-meta">Kontak: <?= htmlspecialchars($row['kontak'] ?? '-') ?></div>
          <div class="small-meta mt-2">Alamat: <?= nl2br(htmlspecialchars($row['alamat'] ?? '-')) ?></div>
        </div>

        <div class="actions">
          <a href="editsupplier.php?id=<?= intval($row['id_supplier']) ?>" class="btn btn-outline-secondary btn-sm">Edit</a>
          <a href="hapussupplier.php?id=<?= intval($row['id_supplier']) ?>"
             class="btn btn-danger btn-sm"
             onclick="return confirm('Hapus supplier <?= htmlspecialchars(addslashes($row['nama_supplier'])) ?> ?');">
             Hapus
          </a>
        </div>
      </div>
    <?php endwhile; ?>
  </div>


  <div class="mt-3 text-muted text-center small">
    Jumlah supplier: <?= $jumlahsupplier['total_supplier']; ?>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

<?php include 'admin_footer.php'; ?>
