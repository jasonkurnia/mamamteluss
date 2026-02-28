<?php
include 'database.php';
include 'admin_header.php';

$sql = "SELECT b.id_bom, b.jumlah_per_batch, b.catatan, b.created_at, b.estimasi_waktu_menit,
               p.id_produk, p.nama_produk, p.gambar as produk_gambar
        FROM bom b
        LEFT JOIN produk p ON p.id_produk = b.id_produk
        ORDER BY b.created_at DESC";
$res = $conn->query($sql);
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Manajemen BoM - Mamamteluss</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{background:#fff8f9}
.container-card{max-width:1100px;margin:28px auto;padding:0 12px}
.card-feed{border-radius:12px; box-shadow:0 8px 26px rgba(0,0,0,0.06); overflow:hidden}
.feed-grid{display:grid; grid-template-columns:repeat(auto-fill,minmax(300px,1fr)); gap:18px}
.btn-pink{background:#ff99bb;color:#fff;border:none}
.product-thumb { width:100%; height:180px; object-fit:cover; background:#f2f2f2; display:block; border-bottom:1px solid rgba(0,0,0,0.04); }
.card-content { padding:16px; }
@media (max-width:575px){ .feed-grid{grid-template-columns:1fr} }
</style>
</head>
<body>
<div class="container-card">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h3>Bill of Materials (BoM)</h3>
        <div>
            <a href="tambahbom.php" class="btn btn-pink">+ Tambah BoM</a>
        </div>
    </div>

    <?php if (!$res): ?>
        <div class="alert alert-danger">Query error: <?= htmlspecialchars($conn->error) ?></div>
    <?php endif; ?>

    <div class="feed-grid">
        <?php while ($row = $res->fetch_assoc()):
            $gambar_kolom = trim((string)($row['produk_gambar'] ?? ''));
            $gambar = 'assets/img/default-product.jpg';
            if ($gambar_kolom !== '') {
                if (filter_var($gambar_kolom, FILTER_VALIDATE_URL)) $gambar = $gambar_kolom;
                else {
                    $candidate = 'uploads/product/' . $gambar_kolom;
                    if (file_exists($candidate) && is_file($candidate)) $gambar = $candidate;
                    elseif (file_exists($gambar_kolom) && is_file($gambar_kolom)) $gambar = $gambar_kolom;
                }
            }
            $produk_nama = htmlspecialchars($row['nama_produk'] ?: '- (Produk Terhapus)');
            $jumlah = htmlspecialchars($row['jumlah_per_batch']);
            $catatan = htmlspecialchars($row['catatan'] ?? '');
            $created = htmlspecialchars($row['created_at'] ?? '');
            $estimasi = htmlspecialchars($row['estimasi_waktu_menit'] ?? '-');
            $id_bom = intval($row['id_bom']);
        ?>
            <div class="card card-feed">
                <img src="<?= htmlspecialchars($gambar) ?>" alt="<?= $produk_nama ?>" class="product-thumb">
                <div class="card-content">
                    <h5 class="mb-1"><?= $produk_nama ?></h5>
                    <div class="mb-2" style="color:#666;">
                        Jumlah produksi per batch: <strong><?= $jumlah ?></strong>
                        &nbsp;•&nbsp; Estimasi waktu/batch: <?= $estimasi ?> menit
                        &nbsp;•&nbsp; Dibuat: <?= $created ?>
                    </div>
                    <?php if ($catatan !== ''): ?>
                        <p class="text-muted mb-3"><?= nl2br($catatan) ?></p>
                    <?php else: ?>
                        <p class="text-muted mb-3">&nbsp;</p>
                    <?php endif; ?>
                    <div class="d-flex gap-2">
                        <a href="detailbom.php?id=<?= $id_bom ?>" class="btn btn-sm btn-outline-primary">Detail</a>
                        <a href="editbom.php?id=<?= $id_bom ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                        <a href="hapusbom.php?id=<?= $id_bom ?>" class="btn btn-sm btn-danger" onclick="return confirm('Hapus BoM ini?')">Hapus</a>
                    </div>
                </div>
            </div>
        <?php endwhile; ?>
    </div>

    <div class="mt-4">

    </div>
</div>
</body>
</html>
<?php include 'admin_footer.php'; ?>