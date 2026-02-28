<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'database.php';

if (!isset($_SESSION['id_user'])) {
    header('Location: login.php'); exit;
}
$userId = intval($_SESSION['id_user']);

// ensure uploads folder exists
$uploadDir = __DIR__ . '/uploads/avatars';
if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);


// ambil data user
$stmt = mysqli_prepare($conn, "SELECT id_user, nama, email, no_hp, IFNULL(avatar,'') AS avatar FROM user WHERE id_user = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $userId);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$user = mysqli_fetch_assoc($res);
mysqli_stmt_close($stmt);

if (!$user) { echo "User tidak ditemukan"; exit; }

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama = trim($_POST['nama'] ?? '');

    if ($nama === '') $error = "Nama tidak boleh kosong.";
    else {
        // handle upload jika ada
        $avatarFilename = $user['avatar']; // keep existing by default
        if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] !== UPLOAD_ERR_NO_FILE) {
            $f = $_FILES['avatar'];
            if ($f['error'] !== UPLOAD_ERR_OK) {
                $error = "Upload error code: " . $f['error'];
            } else {
                // validate size (2MB)
                if ($f['size'] > 2 * 1024 * 1024) { $error = "Ukuran file maksimal 2MB."; }
                // validate type
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $m = finfo_file($finfo, $f['tmp_name']);
                finfo_close($finfo);
                $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png'];
                if (!isset($allowed[$m])) $error = "Tipe file tidak diizinkan. Hanya JPG/PNG.";
                if ($error === '') {
                    // buat nama file unik
                    $ext = $allowed[$m];
                    $newName = time() . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
                    $dest = $uploadDir . '/' . $newName;
                    if (!move_uploaded_file($f['tmp_name'], $dest)) {
                        $error = "Gagal menyimpan file.";
                    } else {
                        // optionally remove old avatar file (if exists and not default)
                        if (!empty($user['avatar'])) {
                            $old = __DIR__ . '/' . $user['avatar'];
                            $altOld = $uploadDir . '/' . basename($user['avatar']);
                            if (file_exists($old) && is_file($old)) @unlink($old);
                            elseif (file_exists($altOld) && is_file($altOld)) @unlink($altOld);
                        }
                        // simpan relative path 'uploads/avatars/filename'
                        $avatarFilename = 'uploads/avatars/' . $newName;
                    }
                }
            }
        }

        if ($error === '') {
            $upd = mysqli_prepare($conn, "UPDATE user SET nama = ?, avatar = ? WHERE id_user = ?");
            mysqli_stmt_bind_param($upd, 'ssi', $nama, $avatarFilename, $userId);
            $ok = mysqli_stmt_execute($upd);
            mysqli_stmt_close($upd);
            if ($ok) {
                $success = "Profil berhasil diperbarui.";
                $_SESSION['nama'] = $nama;
                // reload data
                header("Location: profile.php");
                exit;
            } else {
                $error = "Gagal menyimpan perubahan.";
            }
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Edit Profile - Mamamteluss</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>.avatar { width:120px;height:120px;object-fit:cover;border-radius:999px; }</style>
</head>
<body>
<?php if (file_exists('navbar.php')) include 'navbar.php'; ?>

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

<div class="container my-5">
  <div class="row justify-content-center">
    <div class="col-md-6">
      <div class="card p-4 shadow-sm">
        <h4 class="mb-3">Edit Profile</h4>

        <?php if ($error): ?>
          <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
          <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <form method="post" enctype="multipart/form-data">
          <div class="mb-3 text-center">
            <?php
              $avatarUrl = 'assets/img/default-avatar.png';
              if (!empty($user['avatar'])) {
                $candidate = $user['avatar'];
                if (strpos($candidate, $_SERVER['DOCUMENT_ROOT']) === 0) {
                    $candidate = str_replace($_SERVER['DOCUMENT_ROOT'], '', $candidate);
                    $candidate = ltrim($candidate, '/\\');
                }
                if (file_exists($candidate)) $avatarUrl = $candidate;
                elseif (file_exists(__DIR__ . '/' . $candidate)) $avatarUrl = $candidate;
                elseif (file_exists(__DIR__ . '/uploads/avatars/' . basename($candidate))) $avatarUrl = 'uploads/avatars/' . basename($candidate);
                else if (filter_var($candidate, FILTER_VALIDATE_URL)) $avatarUrl = $candidate;
              }
            ?>
            <img src="<?= htmlspecialchars($avatarUrl) ?>" alt="avatar" class="avatar mb-2">
            <div><small class="text-muted">JPG/PNG, maksimal 2MB</small></div>
          </div>

          <div class="mb-3">
            <label class="form-label">Nama</label>
            <input type="text" name="nama" class="form-control" required value="<?= htmlspecialchars($user['nama']) ?>">
          </div>

          <div class="mb-3">
            <label class="form-label">Foto Profil (opsional)</label>
            <input type="file" name="avatar" accept="image/png,image/jpeg" class="form-control">
          </div>

          <div class="d-flex gap-2">
            <a href="profile.php" class="btn btn-outline-secondary">Batal</a>
            <button class="btn btn-primary" type="submit">Simpan</button>
          </div>
        </form>

      </div>
    </div>
  </div>
</div>

<?php if (file_exists('footer.php')) include 'footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
