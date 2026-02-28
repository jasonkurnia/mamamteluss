<?php
session_start();
include 'database.php';
include 'admin_header.php';

$sql = "SELECT p.id_produk, p.nama_produk, p.harga, p.stok_jadi, p.keterangan, p.gambar, k.nama_kategori
        FROM produk p
        LEFT JOIN kategori k ON p.kategori_id = k.id_kategori
        ORDER BY p.id_produk DESC";
$res = $conn->query($sql);
$products = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Manajemen Produk - Admin</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{background:#fff8f9}
.header{display:flex;align-items:center;justify-content:space-between;gap:10px;margin:20px auto;max-width:1100px}
.feed{max-width:1100px;margin:0 auto 50px;display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:18px}
.card-feed{background:#fff;border-radius:12px;overflow:hidden;box-shadow:0 6px 18px rgba(0,0,0,0.06);transition:transform .18s,box-shadow .18s}
.card-feed:hover{transform:translateY(-6px);box-shadow:0 10px 30px rgba(0,0,0,0.09)}
.card-feed img{width:100%;height:180px;object-fit:cover}
.card-body{padding:12px}
.card-title{font-weight:600;font-size:1.05rem;margin-bottom:6px}
.small-muted{color:#777;font-size:0.9rem}
.top-actions{display:flex;gap:10px;align-items:center}
.btn-pink{background:#ff99bb;color:#fff;border:none;border-radius:8px}
</style>
</head>
<body>

<div class="header">
    <div style="flex-grow:1; text-align:center;"><h4 style="margin:0;">Manajemen Produk</h4></div>
    <div><a href="tambahproduk.php" class="btn btn-pink">+ Tambah Produk</a></div>
</div>

<div class="feed">
    <?php if(empty($products)): ?>
        <div style="grid-column:1/-1;text-align:center;padding:40px;color:#666;">Belum ada produk. Klik "Tambah Produk".</div>
    <?php else: foreach($products as $p):
        $img = (!empty($p['gambar']) && file_exists('uploads/product/'.$p['gambar'])) ? 'uploads/product/'.$p['gambar'] : 'assets/img/default-product.jpg';
    ?>
    <div class="card-feed">
        <img src="<?= $img ?>" alt="<?= htmlspecialchars($p['nama_produk']) ?>">
        <div class="card-body">
            <div class="card-title"><?= htmlspecialchars($p['nama_produk']) ?></div>
            <div class="small-muted">Kategori: <?= htmlspecialchars($p['nama_kategori'] ?? '—') ?></div>
            <div class="small-muted">Stok: <?= (int)$p['stok_jadi'] ?> • Harga: Rp <?= number_format($p['harga'],0,',','.') ?></div>
            <p style="margin-top:8px;color:#444;"><?= nl2br(htmlspecialchars(substr($p['keterangan'],0,120))) ?><?= (strlen($p['keterangan'])>120?'...':'') ?></p>
            <div style="margin-top:10px;display:flex;gap:8px">
                <a href="editproduk.php?id=<?= $p['id_produk'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                <a href="hapusproduk.php?id=<?= $p['id_produk'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Hapus produk <?= htmlspecialchars($p['nama_produk']) ?>?')">Hapus</a>
            </div>
        </div>
    </div>
    <?php endforeach; endif; ?>
</div>

</body>
</html>
<?php include 'admin_footer.php'; ?>