<?php
session_start();
include 'database.php';


$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id <= 0) { header("Location: indexkategori.php"); exit; }


$stmt = $conn->prepare("SELECT id_kategori, nama_kategori, gambar_kategori FROM kategori WHERE id_kategori = ? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
$kategori = $res->fetch_assoc();
$stmt->close();

if (!$kategori) { header("Location: indexkategori.php"); exit; }

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama = trim($_POST['nama_kategori'] ?? '');

    if ($nama === '') $errors[] = "Nama kategori wajib diisi.";

    $newImage = null;
    if (!empty($_FILES['gambar']['name'])) {
        $allowed = ['image/jpeg','image/png','image/webp'];
        if (!in_array($_FILES['gambar']['type'], $allowed)) {
            $errors[] = "Format gambar tidak didukung (JPG/PNG/WEBP).";
        } else {
            $uploadDir = __DIR__.'/uploads/category/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
            $ext = pathinfo($_FILES['gambar']['name'], PATHINFO_EXTENSION);
            $newImage = time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $dest = $uploadDir . $newImage;
            if (!move_uploaded_file($_FILES['gambar']['tmp_name'], $dest)) {
                $errors[] = "Gagal mengunggah gambar.";
                $newImage = null;
            }
        }
    }

    if (empty($errors)) {
        $gambarToSave = $newImage ? $newImage : $kategori['gambar_kategori'];
        $stmt = $conn->prepare("UPDATE kategori SET nama_kategori = ?, gambar_kategori = ? WHERE id_kategori = ?");
        $stmt->bind_param("ssi", $nama, $gambarToSave, $id);
        if ($stmt->execute()) {
            // hapus file lama jika diganti
            if ($newImage && !empty($kategori['gambar_kategori']) && file_exists('uploads/category/'.$kategori['gambar_kategori'])) {
                @unlink('uploads/category/'.$kategori['gambar_kategori']);
            }
            $stmt->close();
            header("Location: indexkategori.php");
            exit;
        } else {
            $errors[] = "Database error: " . $conn->error;
            if ($newImage && file_exists('uploads/category/'.$newImage)) unlink('uploads/category/'.$newImage);
        }
    }
}
include 'admin_header.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Edit Kategori</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{background:#fff8f9}
.container-card{max-width:700px;margin:30px auto}
.card{border-radius:12px; box-shadow:0 8px 26px rgba(0,0,0,0.06)}
.back{margin-bottom:14px}
.preview-img{width:150px; height:110px; object-fit:cover; border-radius:8px; display:block}
</style>
</head>
<body>

<div class="container-card">
    <a href="indexkategori.php" class="btn btn-outline-secondary back">&larr; Back</a>

    <div class="card p-4">
        <h5>Edit Kategori</h5>

        <?php if(!empty($errors)): ?>
            <div class="alert alert-danger"><ul class="mb-0"><?php foreach($errors as $e) echo "<li>".htmlspecialchars($e)."</li>"; ?></ul></div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">
            <div class="mb-3">
                <label class="form-label">Nama Kategori</label>
                <input type="text" name="nama_kategori" class="form-control" required value="<?= htmlspecialchars($_POST['nama_kategori'] ?? $kategori['nama_kategori']) ?>">
            </div>

            <div class="mb-3">
                <label class="form-label">Gambar Saat Ini</label><br>
                <?php if(!empty($kategori['gambar_kategori']) && file_exists('uploads/category/'.$kategori['gambar_kategori'])): ?>
                    <img src="uploads/category/<?= htmlspecialchars($kategori['gambar_kategori']) ?>" class="preview-img" alt="">
                <?php else: ?>
                    <div style="display:inline-block;padding:12px;background:#eee;border-radius:8px;color:#666;">No image</div>
                <?php endif; ?>
            </div>

            <div class="mb-3">
                <label class="form-label">Ganti Gambar (opsional)</label>
                <input type="file" name="gambar" accept="image/*" class="form-control">
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                <a href="indexkategori.php" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>

</body>
</html>
<?php include 'admin_footer.php'; ?>
