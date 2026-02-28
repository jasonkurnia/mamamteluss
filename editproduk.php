<?php
session_start();
include 'database.php';

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id <= 0) { header("Location: indexproduk.php"); exit; }

$stmt = $conn->prepare("SELECT * FROM produk WHERE id_produk = ? LIMIT 1");
$stmt->bind_param("i",$id);
$stmt->execute();
$res = $stmt->get_result();
$product = $res->fetch_assoc();
$stmt->close();
if (!$product) { header("Location: indexproduk.php"); exit; }


$katRes = $conn->query("SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori ASC");
$kategories = $katRes ? $katRes->fetch_all(MYSQLI_ASSOC) : [];

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama = trim($_POST['nama_produk'] ?? '');
    $harga = floatval($_POST['harga'] ?? 0);
    $stok = intval($_POST['stok_jadi'] ?? 0);
    $keterangan = trim($_POST['keterangan'] ?? '');
    $kategori_id = intval($_POST['kategori_id'] ?? 0);

    if ($nama === '') $errors[] = "Nama produk wajib diisi.";
    if ($harga <= 0) $errors[] = "Harga harus lebih dari 0.";
    if ($kategori_id <= 0) $errors[] = "Pilih kategori.";

    $newImage = null;
    if (!empty($_FILES['gambar']['name'])) {
        $allowed = ['image/jpeg','image/png','image/webp'];
        if (!in_array($_FILES['gambar']['type'], $allowed)) $errors[] = "Format gambar tidak didukung.";
        else {
            $uploadDir = __DIR__.'/uploads/product/';
            if (!is_dir($uploadDir)) mkdir($uploadDir,0755,true);
            $ext = pathinfo($_FILES['gambar']['name'], PATHINFO_EXTENSION);
            $newImage = time().'_'.bin2hex(random_bytes(5)).'.'.$ext;
            if (!move_uploaded_file($_FILES['gambar']['tmp_name'], $uploadDir.$newImage)) {
                $errors[] = "Gagal mengunggah gambar.";
                $newImage = null;
            }
        }
    }

    if (empty($errors)) {
    $gambarToSave = $newImage ? $newImage : $product['gambar'];

    $stmt = $conn->prepare("UPDATE produk SET nama_produk = ?, harga = ?, stok_jadi = ?, keterangan = ?, kategori_id = ?, gambar = ? WHERE id_produk = ?");

    if (!$stmt) {
        $errors[] = "Prepare gagal: " . $conn->error;
    } else {
        $stmt->bind_param("sdisssi",$nama,$harga,$stok,$keterangan,$kategori_id,$gambarToSave,$id);

        if ($stmt->execute()) {
            if ($newImage && !empty($product['gambar']) && file_exists('uploads/product/' . $product['gambar'])) {
                unlink('uploads/product/' . $product['gambar']);
            }
            $stmt->close();
            header("Location: indexproduk.php");
            exit;
        } 

        $stmt->close();
    }
}

}
include 'admin_header.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Edit Produk</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{background:#fff8f9}
.container-card{max-width:820px;margin:30px auto}
.card{border-radius:12px;box-shadow:0 8px 26px rgba(0,0,0,0.06)}
.back{margin-bottom:14px}
.preview-img{width:160px;height:120px;object-fit:cover;border-radius:8px}
</style>
</head>
<body>

<div class="container-card">
    <a href="indexproduk.php" class="btn btn-outline-secondary back">&larr; Back</a>

    <div class="card p-4">
        <h5>Edit Produk</h5>

        <?php if(!empty($errors)): ?>
            <div class="alert alert-danger"><ul class="mb-0"><?php foreach($errors as $e) echo "<li>".htmlspecialchars($e)."</li>"; ?></ul></div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">
            <div class="row gx-3">
                <div class="col-md-6 mb-3">
                    <label class="form-label">Nama Produk</label>
                    <input type="text" name="nama_produk" class="form-control" required value="<?= htmlspecialchars($_POST['nama_produk'] ?? $product['nama_produk']) ?>">
                </div>
                <div class="col-md-3 mb-3">
                    <label class="form-label">Harga (Rp)</label>
                    <input type="number" step="0.01" name="harga" class="form-control" required value="<?= htmlspecialchars($_POST['harga'] ?? $product['harga']) ?>">
                </div>
                <div class="col-md-3 mb-3">
                    <label class="form-label">Stok Jadi</label>
                    <input type="number" name="stok_jadi" class="form-control" required value="<?= htmlspecialchars($_POST['stok_jadi'] ?? $product['stok_jadi']) ?>" disabled>
                </div>

                <div class="col-12 mb-3">
                    <label class="form-label">Kategori</label>
                    <select name="kategori_id" class="form-control" required>
                        <option value="">-- Pilih kategori --</option>
                        <?php foreach($kategories as $k): 
                            $sel = (isset($_POST['kategori_id']) ? $_POST['kategori_id'] : $product['kategori_id']) == $k['id_kategori'];
                        ?>
                            <option value="<?= $k['id_kategori'] ?>" <?= $sel ? 'selected':''; ?>><?= htmlspecialchars($k['nama_kategori']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12 mb-3">
                    <label class="form-label">Keterangan</label>
                    <textarea name="keterangan" class="form-control" rows="4"><?= htmlspecialchars($_POST['keterangan'] ?? $product['keterangan']) ?></textarea>
                </div>

                <div class="col-12 mb-3">
                    <label class="form-label">Gambar Saat Ini</label><br>
                    <?php if(!empty($product['gambar']) && file_exists('uploads/product/'.$product['gambar'])): ?>
                        <img src="uploads/product/<?= htmlspecialchars($product['gambar']) ?>" class="preview-img" alt="">
                    <?php else: ?>
                        <div style="display:inline-block;padding:12px;background:#eee;border-radius:8px;color:#666;">No image</div>
                    <?php endif; ?>
                </div>

                <div class="col-12 mb-3">
                    <label class="form-label">Ganti Gambar (opsional)</label>
                    <input type="file" name="gambar" accept="image/*" class="form-control">
                </div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                <a href="indexproduk.php" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>

</body>
</html>
<?php include 'admin_footer.php'; ?>
