<?php
session_start();
require_once "database.php";

$error = "";
$info = isset($_GET['msg']) ? htmlspecialchars($_GET['msg']) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = "Email dan password wajib diisi.";
    } else {
        // prepared statement untuk keamanan
        $stmt = mysqli_prepare($conn, "SELECT id_user, nama, password, id_role FROM user WHERE email = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 's', $email);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        if ($user) {
            if (password_verify($password, $user['password'])) {
                // set session
                $_SESSION['id_user'] = $user['id_user'];
                $_SESSION['nama'] = $user['nama'];
                $_SESSION['id_role'] = $user['id_role'];

                // redirect berdasarkan role
                if ((int)$user['id_role'] === 1) {
                    header("Location: dashboardadmin.php");
                    exit;
                } else {
                    header("Location: dashboardpelanggan.php");
                    exit;
                }
            } else {
                $error = "Password salah.";
            }
        } else {
            $error = "Email tidak ditemukan.";
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Login - Mamamteluss Bakery</title>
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
  <div class="card p-4 shadow" style="width:380px;">
    <h3 class="text-center fw-bold mb-3">Login</h3>

    <?php if ($info): ?>
      <div class="alert alert-success py-2"><?= $info ?></div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
      <div class="alert alert-danger py-2"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <form method="post" novalidate>
      <div class="mb-3">
        <label class="form-label">Email</label>
        <input type="email" name="email" class="form-control" required placeholder="Masukkan email" value="<?= isset($_POST['email']) ? htmlspecialchars($_POST['email']) : '' ?>">
      </div>

      <div class="mb-3">
        <label class="form-label">Password</label>
        <input type="password" name="password" class="form-control" required placeholder="Masukkan password">
      </div>

      <button type="submit" name="login" class="btn btn-primary w-100">Login</button>

      <p class="text-center mt-3 mb-0">
        Belum punya akun? <a href="register.php">Daftar disini</a>
      </p>
    </form>
  </div>
</div>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
