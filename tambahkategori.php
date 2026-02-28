<?php
session_start();
include 'database.php';

$errors = [];
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama = trim($_POST['nama_kategori'] ?? '');

    if ($nama === '') {
        $errors[] = "Nama kategori wajib diisi.";
    }

    $uploadedFileName = null;

    if (empty($_FILES['gambar']['name'])) {
    $errors[] = "Gambar kategori wajib diupload.";
}
    if (!empty($_FILES['gambar']['name'])) {
        // cek error upload dasar
        if (!isset($_FILES['gambar']['error']) || is_array($_FILES['gambar']['error'])) {
            $errors[] = "Upload file gagal (invalid parameters).";
        } else {
            if ($_FILES['gambar']['error'] !== UPLOAD_ERR_OK) {
                $errors[] = "Upload file gagal (error code: " . $_FILES['gambar']['error'] . ").";
            } else {
                // validasi tipe MIME dan extension
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = finfo_file($finfo, $_FILES['gambar']['tmp_name']);
                finfo_close($finfo);

                $allowedMimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                if (!array_key_exists($mime, $allowedMimes)) {
                    $errors[] = "Format gambar tidak didukung. Gunakan JPG/PNG/WEBP.";
                } else {
                    // siapkan direktori upload
                    $uploadDir = __DIR__ . '/uploads/category/';
                    if (!is_dir($uploadDir)) {
                        if (!mkdir($uploadDir, 0755, true)) {
                            $errors[] = "Gagal membuat folder upload.";
                        }
                    }

                    if (empty($errors)) {
                        // buat nama file unik
                        $ext = $allowedMimes[$mime];
                        try {
                            $random = bin2hex(random_bytes(6));
                        } catch (Exception $e) {
                            $random = time() . rand(1000,9999);
                        }
                        $uploadedFileName = $random . '.' . $ext;
                        $dest = $uploadDir . $uploadedFileName;

                        if (!move_uploaded_file($_FILES['gambar']['tmp_name'], $dest)) {
                            $errors[] = "Gagal memindahkan file upload.";
                            $uploadedFileName = null;
                        } else {
                            // set permission aman
                            @chmod($dest, 0644);
                        }
                    }
                }
            }
        }
    }

    // jika tidak ada error, simpan ke db
    if (empty($errors)) {
        if ($uploadedFileName !== null) {
            // simpan nama file
            $stmt = $conn->prepare("INSERT INTO kategori (nama_kategori, gambar_kategori) VALUES (?, ?)");
            if ($stmt === false) {
                $errors[] = "Prepare statement error: " . $conn->error;
            } else {
                $stmt->bind_param("ss", $nama, $uploadedFileName);
                if ($stmt->execute()) {
                    $stmt->close();
                    header("Location: indexkategori.php");
                    exit;
                } else {
                    $errors[] = "Database error saat menyimpan kategori: " . $stmt->error;
                    // hapus file jika sudah terupload tapi DB gagal
                    $maybePath = __DIR__ . '/uploads/category/' . $uploadedFileName;
                    if (file_exists($maybePath)) @unlink($maybePath);
                    $stmt->close();
                }
            }
        } else {
            // simpan tanpa gambar (NULL)
            $stmt = $conn->prepare("INSERT INTO kategori (nama_kategori, gambar_kategori) VALUES (?, NULL)");
            if ($stmt === false) {
                $errors[] = "Prepare statement error: " . $conn->error;
            } else {
                $stmt->bind_param("s", $nama);
                if ($stmt->execute()) {
                    $stmt->close();
                    header("Location: indexkategori.php");
                    exit;
                } else {
                    $errors[] = "Database error saat menyimpan kategori: " . $stmt->error;
                    $stmt->close();
                }
            }
        }
    }
}
include 'admin_header.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Tambah Kategori - Mamamteluss</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{background:#fff8f9}
.container-card{max-width:700px;margin:30px auto}
.card{border-radius:12px; box-shadow:0 8px 26px rgba(0,0,0,0.06)}
.btn-pink{background:#ff99bb;color:#fff;border:none}
.back{margin-bottom:14px}
</style>
</head>
<body>

<div class="container-card">
    <a href="indexkategori.php" class="btn btn-outline-secondary back">&larr; Back</a>

    <div class="card p-4">
        <h5>Tambah Kategori</h5>

        <?php if(!empty($errors)): ?>
            <div class="alert alert-danger"><ul class="mb-0"><?php foreach($errors as $e) echo "<li>".htmlspecialchars($e)."</li>"; ?></ul></div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data" novalidate>
            <div class="mb-3">
                <label class="form-label">Nama Kategori</label>
                <input type="text" name="nama_kategori" class="form-control" required value="<?= htmlspecialchars($_POST['nama_kategori'] ?? '') ?>">
            </div>

            <div class="mb-3">
                <label class="form-label">Gambar Kategori (opsional) </label>
                <input type="file" name="gambar" accept="image/jpeg,image/png,image/webp" class="form-control">
                <div class="form-text">Format: JPG / PNG / WEBP. Maksimal ukuran tergantung konfigurasi server.</div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-pink">Simpan</button>
                <a href="indexkategori.php" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>

</body>
</html>
<?php include 'admin_footer.php'; ?>