<?php
session_start();
include 'database.php';
include 'admin_header.php';

$stmt = $conn->prepare("SELECT id_kategori, nama_kategori, gambar_kategori FROM kategori ORDER BY id_kategori DESC");
$stmt->execute();
$result = $stmt->get_result();
$kategories = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Daftar Kategori - Admin</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body { background:#fff8f9; }
.header {
  display:flex; align-items:center; justify-content:space-between;
  gap:10px; margin:20px auto; max-width:1100px;
}
.btn-back { text-decoration:none; }
.feed {
  max-width:1100px; margin:0 auto 50px; display:grid;
  grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
  gap:18px;
}
.card-feed {
  background:#fff; border-radius:12px; overflow:hidden;
  box-shadow:0 6px 18px rgba(0,0,0,0.06);
  transition: transform .18s ease, box-shadow .18s ease;
}
.card-feed:hover { transform: translateY(-6px); box-shadow:0 10px 30px rgba(0,0,0,0.09); }
.card-feed img { width:100%; height:200px; object-fit:cover; display:block; }
.card-body { padding:12px; }
.card-title { font-weight:600; font-size:1.05rem; margin-bottom:6px; }
.card-actions { display:flex; gap:8px; margin-top:8px; }
.small-muted { color:#777; font-size:0.9rem; }
.top-actions { display:flex; gap:10px; align-items:center; }
</style>
</head>
<body>

<div class="header">
    <div style="flex-grow:1; text-align:center;">
        <h4 style="margin:0;">Manajemen Kategori</h4>
    </div>
    <div>
        <a href="tambahkategori.php" class="btn btn-pink" 
           style="background:#ff99bb;color:#fff;border:none;border-radius:8px;">
           + Tambah Kategori
        </a>
    </div>

</div>


<div class="feed">
    <?php if(empty($kategories)): ?>
        <div style="grid-column:1/-1; text-align:center; padding:40px; color:#666;">
            Belum ada kategori. Klik "Tambah Kategori" untuk membuat baru.
        </div>
    <?php else: ?>
        <?php foreach($kategories as $k): 
            $img = (!empty($k['gambar_kategori']) && file_exists('uploads/category/'.$k['gambar_kategori'])) ? 'uploads/category/'.htmlspecialchars($k['gambar_kategori']) : 'assets/img/default-category.png';
        ?>
        <div class="card-feed">
            <img src="<?= $img ?>" alt="<?= htmlspecialchars($k['nama_kategori']) ?>">
            <div class="card-body">
                <div class="card-title"><?= htmlspecialchars($k['nama_kategori']) ?></div>

                <div class="card-actions">
                    <a href="editkategori.php?id=<?= $k['id_kategori'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                    <a href="hapuskategori.php?id=<?= $k['id_kategori'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Hapus kategori <?= htmlspecialchars($k['nama_kategori']) ?>?')">Hapus</a>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>


<div style="max-width:1100px; margin:0 auto 60px; text-align:center; color:#999; font-size:.9rem;">
    Mengelola kategori yang ditampilkan di halaman shop pelanggan.
</div>

</body>
</html>
<?php include 'admin_footer.php'; ?>
