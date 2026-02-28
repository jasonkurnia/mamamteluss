<?php
session_start();
require_once "database.php";

$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {

    $nama = trim($_POST['nama'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password_raw = trim($_POST['password'] ?? '');
    $no_hp = trim($_POST['no_hp'] ?? '');

    // Validasi input
    if ($nama === '' || $email === '' || $password_raw === '' || $no_hp === '') {
        $error = "Semua field wajib diisi.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Format email tidak valid.";
    } elseif (strlen($password_raw) < 6) {
        $error = "Password minimal 6 karakter.";
    } else {

        // Cek email sudah terdaftar
        $stmt = mysqli_prepare($conn, "SELECT id_user FROM user WHERE email = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 's', $email);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $exists = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        if ($exists) {
            $error = "Email sudah terdaftar!";
        } else {

            // Set id_role otomatis sebagai 2 (pelanggan)
            $id_role = 2;
            $password_hash = password_hash($password_raw, PASSWORD_DEFAULT);

            $ins = mysqli_prepare($conn,
                "INSERT INTO user (nama, email, password, no_hp, id_role)
                 VALUES (?, ?, ?, ?, ?)"
            );

            mysqli_stmt_bind_param($ins, 'ssssi',
                $nama,
                $email,
                $password_hash,
                $no_hp,
                $id_role
            );

            if (mysqli_stmt_execute($ins)) {
                mysqli_stmt_close($ins);

                // Redirect ke login dengan pesan sukses
                header("Location: login.php?msg=" . urlencode("Registrasi berhasil. Silakan login."));
                exit;

            } else {
                $error = "Terjadi kesalahan saat registrasi.";
            }
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Register - Mamamteluss Bakery</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

  <style>
    body{background:#fff5f7}
    .card{border-radius:12px}
  </style>
</head>
<body>

<?php if (file_exists('navbar.php')) include 'navbar.php'; ?>

<div class="container d-flex justify-content-center mt-5">
  <div class="card p-4 shadow" style="width:420px;">
    <h3 class="text-center fw-bold mb-3">Register</h3>

    <?php if ($error !== ''): ?>
      <div class="alert alert-danger py-2"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post" novalidate>

      <div class="mb-3">
        <label class="form-label">Nama Lengkap</label>
        <input type="text" name="nama" class="form-control" required>
      </div>

      <div class="mb-3">
        <label class="form-label">Email</label>
        <input type="email" name="email" class="form-control" required>
      </div>

      <div class="mb-3">
        <label class="form-label">Password</label>
        <input type="password" name="password" class="form-control" required placeholder="Minimal 6 karakter">
      </div>

      <div class="mb-3">
        <label class="form-label">No HP</label>
        <input type="text" name="no_hp" class="form-control" required>
      </div>

      <button type="submit" name="register" class="btn btn-success w-100">Register</button>

      <p class="text-center mt-3 mb-0">
        Sudah punya akun? <a href="login.php">Login disini</a>
      </p>
    </form>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
