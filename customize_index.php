<?php
session_start();
include 'database.php';
include 'admin_header.php';

if (
    !isset($_SESSION['id_user']) ||
    !isset($_SESSION['id_role']) ||
    $_SESSION['id_role'] != 1
) {
    header("Location: index.php");
    exit;
}

$success = '';
$error   = '';

function safeStr($s) {
    return trim((string)$s);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // Tambah slide baru
    if ($action === 'add') {
        $judul     = safeStr($_POST['judul'] ?? '');
        $deskripsi = safeStr($_POST['deskripsi'] ?? '');
        $urutan    = (int)($_POST['urutan'] ?? 0);

        if (!isset($_FILES['gambar']) || $_FILES['gambar']['error'] === UPLOAD_ERR_NO_FILE) {
            $error = 'Silakan pilih file gambar.';
        } else {
            $f = $_FILES['gambar'];
            if ($f['error'] !== UPLOAD_ERR_OK) {
                $error = 'Terjadi error saat upload gambar (kode: '.$f['error'].').';
            } elseif ($f['size'] > 3 * 1024 * 1024) {
                $error = 'Ukuran gambar maksimal 3MB.';
            } else {
                // cek mime
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime  = finfo_file($finfo, $f['tmp_name']);
                finfo_close($finfo);

                $allowed = [
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/jpg'  => 'jpg'
                ];
                if (!isset($allowed[$mime])) {
                    $error = 'Tipe file harus JPG/PNG.';
                } else {
                    $ext  = $allowed[$mime];
                    $dir  = __DIR__ . '/uploads/slideshow';
                    if (!is_dir($dir)) {
                        mkdir($dir, 0755, true);
                    }
                    $newName = 'slide_'.time().'_'.bin2hex(random_bytes(4)).'.'.$ext;
                    $dest    = $dir.'/'.$newName;

                    if (!move_uploaded_file($f['tmp_name'], $dest)) {
                        $error = 'Gagal menyimpan file gambar.';
                    } else {
                        $stmt = mysqli_prepare(
                            $conn,
                            "INSERT INTO homepage_slideshow (judul, deskripsi, gambar, urutan, is_active)
                             VALUES (?, ?, ?, ?, 1)"
                        );
                        mysqli_stmt_bind_param($stmt, 'sssi', $judul, $deskripsi, $newName, $urutan);
                        if (mysqli_stmt_execute($stmt)) {
                            $success = 'Slide baru berhasil ditambahkan.';
                        } else {
                            $error = 'Gagal menyimpan ke database: '.mysqli_error($conn);
                            @unlink($dest);
                        }
                        mysqli_stmt_close($stmt);
                    }
                }
            }
        }
    }


    if ($action === 'update') {
        $id_slide  = (int)($_POST['id_slide'] ?? 0);
        $judul     = safeStr($_POST['judul'] ?? '');
        $deskripsi = safeStr($_POST['deskripsi'] ?? '');
        $urutan    = (int)($_POST['urutan'] ?? 0);
        $is_active = isset($_POST['is_active']) ? 1 : 0;

        if ($id_slide > 0) {
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE homepage_slideshow
                 SET judul = ?, deskripsi = ?, urutan = ?, is_active = ?
                 WHERE id_slide = ?"
            );
            mysqli_stmt_bind_param($stmt, 'ssiii', $judul, $deskripsi, $urutan, $is_active, $id_slide);
            if (mysqli_stmt_execute($stmt)) {
                $success = 'Slide berhasil diperbarui.';
            } else {
                $error = 'Gagal memperbarui slide: '.mysqli_error($conn);
            }
            mysqli_stmt_close($stmt);
        }
    }


    if ($action === 'delete') {
        $id_slide = (int)($_POST['id_slide'] ?? 0);
        if ($id_slide > 0) {
            $res = mysqli_query($conn, "SELECT gambar FROM homepage_slideshow WHERE id_slide = ".$id_slide." LIMIT 1");
            $row = $res ? mysqli_fetch_assoc($res) : null;
            $filename = $row ? trim($row['gambar']) : '';

            $stmt = mysqli_prepare($conn, "DELETE FROM homepage_slideshow WHERE id_slide = ?");
            mysqli_stmt_bind_param($stmt, 'i', $id_slide);
            if (mysqli_stmt_execute($stmt)) {
                $success = 'Slide berhasil dihapus.';
                if ($filename !== '') {
                    $paths = [
                        __DIR__.'/uploads/slideshow/'.$filename,
                        __DIR__.'/'.$filename
                    ];
                    foreach ($paths as $p) {
                        if (file_exists($p) && is_file($p)) {
                            @unlink($p);
                            break;
                        }
                    }
                }
            } else {
                $error = 'Gagal menghapus slide: '.mysqli_error($conn);
            }
            mysqli_stmt_close($stmt);
        }
    }
}


$slides = mysqli_query(
    $conn,
    "SELECT * FROM homepage_slideshow
     ORDER BY urutan ASC, created_at DESC"
);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Customize Index - Mamamteluss</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
<style>
    body { background:#fff8fb; }
    .table img { max-height:70px; border-radius:6px; }
</style>
</head>
<body>

<div class="container my-4">
    <h3 class="mb-3">Customize Index (Slideshow Beranda)</h3>
    <p class="text-muted">
        Atur foto slideshow yang muncul di belakang teks
        <em>"Welcome to Mamamteluss Bakery, Freshly baked every day. Choose your favorite cake category."</em>
    </p>

    <?php if ($success): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>


    <div class="card mb-4">
        <div class="card-header fw-bold">Tambah Slide Baru</div>
        <div class="card-body">
            <form method="post" enctype="multipart/form-data">
                <input type="hidden" name="action" value="add">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Judul (opsional)</label>
                        <input type="text" name="judul" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Urutan</label>
                        <input type="number" name="urutan" class="form-control" value="0">
                        <small class="text-muted">Semakin kecil angka, semakin atas posisinya.</small>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Gambar Slide</label>
                        <input type="file" name="gambar" class="form-control" accept="image/*" required>
                        <small class="text-muted d-block">JPG/PNG, maksimal 3MB. Disarankan ukuran landscape.</small>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Deskripsi Singkat (opsional)</label>
                        <textarea name="deskripsi" class="form-control" rows="2"></textarea>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary mt-3">
                    <i class="bi bi-plus-circle"></i> Tambah Slide
                </button>
            </form>
        </div>
    </div>

   
    <div class="card">
        <div class="card-header fw-bold">Daftar Slide</div>
        <div class="card-body table-responsive">
            <table class="table table-bordered align-middle">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Preview</th>
                        <th>Judul</th>
                        <th>Deskripsi</th>
                        <th>Urutan</th>
                        <th>Aktif?</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($slides && mysqli_num_rows($slides) > 0): ?>
                    <?php while ($row = mysqli_fetch_assoc($slides)): ?>
                        <?php
                            $id_slide = (int)$row['id_slide'];
                            $file = trim($row['gambar']);
                            $imgSrc = 'assets/img/default-category.jpg';
                            if ($file !== '') {
                                if (filter_var($file, FILTER_VALIDATE_URL)) {
                                    $imgSrc = $file;
                                } else {
                                    $candidate = 'uploads/slideshow/'.$file;
                                    if (file_exists($candidate) && is_file($candidate)) $imgSrc = $candidate;
                                    elseif (file_exists($file) && is_file($file)) $imgSrc = $file;
                                }
                            }
                        ?>
                        <tr>
                            <td><?= $id_slide ?></td>
                            <td>
                                <img src="<?= htmlspecialchars($imgSrc) ?>" alt="slide">
                            </td>
                            <td>
                                <form method="post" class="d-flex flex-column gap-2">
                                    <input type="hidden" name="action" value="update">
                                    <input type="hidden" name="id_slide" value="<?= $id_slide ?>">
                                    <input type="text" name="judul" class="form-control form-control-sm"
                                           value="<?= htmlspecialchars($row['judul'] ?? '') ?>">
                            </td>
                            <td>
                                    <textarea name="deskripsi" class="form-control form-control-sm" rows="2"><?= htmlspecialchars($row['deskripsi'] ?? '') ?></textarea>
                            </td>
                            <td style="width:100px;">
                                    <input type="number" name="urutan" class="form-control form-control-sm"
                                           value="<?= (int)$row['urutan'] ?>">
                            </td>
                            <td class="text-center" style="width:70px;">
                                    <input type="checkbox" name="is_active" value="1" <?= $row['is_active'] ? 'checked' : '' ?>>
                            </td>
                            <td style="width:180px;">
                                    <button type="submit" class="btn btn-sm btn-success mb-1 w-100">
                                        <i class="bi bi-save"></i> Update
                                    </button>
                                </form>
                                <form method="post" onsubmit="return confirm('Yakin hapus slide ini?');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id_slide" value="<?= $id_slide ?>">
                                    <button type="submit" class="btn btn-sm btn-danger w-100">
                                        <i class="bi bi-trash"></i> Hapus
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7" class="text-center text-muted">
                            Belum ada slide. Tambahkan slide baru di formulir di atas.
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php include 'admin_footer.php'; ?>
