<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'database.php';

if (!isset($_SESSION['id_user'])) {
    header('Location: login.php'); exit;
}
$userId = intval($_SESSION['id_user']);

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = $_POST['current_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if ($current === '' || $new === '' || $confirm === '') {
        $error = "Semua field wajib diisi.";
    } elseif ($new !== $confirm) {
        $error = "Password baru dan konfirmasi tidak cocok.";
    } elseif (strlen($new) < 6) {
        $error = "Password baru minimal 6 karakter.";
    } else {
        // ambil hashed password
        $stmt = mysqli_prepare($conn, "SELECT password FROM user WHERE id_user = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
        if (!$row) { $error = "User tidak ditemukan."; }
        else {
            if (!password_verify($current, $row['password'])) {
                $error = "Password saat ini salah.";
            } else {
                $hash = password_hash($new, PASSWORD_DEFAULT);
                $upd = mysqli_prepare($conn, "UPDATE user SET password = ? WHERE id_user = ?");
                mysqli_stmt_bind_param($upd, 'si', $hash, $userId);
                $ok = mysqli_stmt_execute($upd);
                mysqli_stmt_close($upd);
                if ($ok) {
                    $success = "Password berhasil diubah.";
                    // optionally redirect to profile
                    header("Location: profile.php?msg=" . urlencode("Password berhasil diubah."));
                    exit;
                } else $error = "Gagal menyimpan password baru.";
            }
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Change Password - Mamamteluss</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<?php if (file_exists('navbar.php')) include 'navbar.php'; ?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

<div class="container my-5">
  <div class="row justify-content-center">
    <div class="col-md-6">
      <div class="card p-4 shadow-sm">
        <h4 class="mb-3">Change Password</h4>
        <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <?php if ($success): ?><div class="alert alert-success"><?= htmlspecialchars($success) ?></div><?php endif; ?>

        <form method="post" novalidate>
          <div class="mb-3">
            <label class="form-label">Password Saat Ini</label>
            <input type="password" name="current_password" class="form-control" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Password Baru</label>
            <input type="password" name="new_password" class="form-control" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Konfirmasi Password Baru</label>
            <input type="password" name="confirm_password" class="form-control" required>
          </div>

          <div class="d-flex gap-2">
            <a href="profile.php" class="btn btn-outline-secondary">Batal</a>
            <button class="btn btn-success" type="submit">Ganti Password</button>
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
