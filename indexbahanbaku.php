<?php
include 'database.php';
include 'admin_header.php';

$sql = "SELECT b.*, s.nama_satuan
        FROM bahan_baku b
        LEFT JOIN satuan s ON s.id_satuan = b.satuan_id_satuan
        ORDER BY b.nama_bahan ASC";
$res = $conn->query($sql);
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Manajemen Bahan Baku - Mamamteluss</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>body{background:#fff8f9}.container-card{max-width:1100px;margin:28px auto}.card-item{border-radius:12px; overflow:hidden; box-shadow:0 8px 26px rgba(0,0,0,0.06)}.btn-pink{background:#ff99bb;color:#fff;border:none}.title-center{text-align:center;margin-bottom:18px}.feed-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:18px}.small-meta{font-size:0.9rem;color:#666}</style>
</head>
<body>
<div class="container-card">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h3 class="title-center w-100">Manajemen Bahan Baku</h3>
        <div class="ms-auto">
            <a href="tambahbahanbaku.php" class="btn btn-pink">+ Tambah Bahan Baku</a>
        </div>
    </div>

    <?php if (!$res): ?>
        <div class="alert alert-danger">Query error: <?= htmlspecialchars($conn->error) ?></div>
    <?php endif; ?>

    <div class="feed-grid">
        <?php while ($row = $res->fetch_assoc()): 
            // tampilkan stok convert ke satuan tampilan (stok base -> tampil sesuai satuan)
            $stok_display = $row['stok'];
            $nama_satuan = $row['nama_satuan'] ?? '-';
            // if konversi_to_base available,show base + satuan label
        ?>
            <div class="card p-3 card-item">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <h5 class="mb-1"><?= htmlspecialchars($row['nama_bahan']) ?></h5>
                        <div class="small-meta">
                            Stok (base): <strong><?= number_format($row['stok'], 2) ?></strong>
                            &nbsp;•&nbsp; Satuan default: <?= htmlspecialchars($nama_satuan) ?>
                        </div>
                        <div class="small-meta mt-2">
                            Stok Min (base): <?= number_format($row['stok_minimum'], 2) ?>
                        </div>
                        <div class="small-meta mt-2">
                            Kadaluarsa: <?= !empty($row['tanggal_kadaluarsa']) ? htmlspecialchars($row['tanggal_kadaluarsa']) : '-' ?>
                        </div>
                    </div>

                    <div class="text-end">
                        <a href="detailbahanbaku.php?id=<?= intval($row['id_bahan']) ?>" class="btn btn-outline-primary btn-sm mb-2">Detail</a>
                        <a href="editbahanbaku.php?id=<?= intval($row['id_bahan']) ?>" class="btn btn-outline-secondary btn-sm mb-2">Edit</a>
                        <a href="hapusbahanbaku.php?id=<?= intval($row['id_bahan']) ?>" class="btn btn-danger btn-sm" onclick="return confirm('Hapus bahan <?= htmlspecialchars($row['nama_bahan']) ?> ?')">Hapus</a>
                    </div>
                </div>
            </div>
        <?php endwhile; ?>
    </div>

    <div class="mt-4">
        <!-- <a href="dashboardadmin.php" class="btn btn-outline-secondary">&larr; Back to Dashboard</a> -->
    </div>
</div>
</body>
</html>
<?php include 'admin_footer.php'; ?>