<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'database.php';

if (!isset($_SESSION['id_user'])) {
    header('Location: login.php');
    exit;
}
$userId = intval($_SESSION['id_user']);

//  REMOVE AVATAR 
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_avatar'])) {
    // Ambil avatar saat ini
    $stmtA = mysqli_prepare($conn, "SELECT avatar FROM user WHERE id_user = ? LIMIT 1");
    mysqli_stmt_bind_param($stmtA, 'i', $userId);
    mysqli_stmt_execute($stmtA);
    $resA = mysqli_stmt_get_result($stmtA);
    $rowA = mysqli_fetch_assoc($resA);
    mysqli_stmt_close($stmtA);

    if ($rowA && !empty($rowA['avatar'])) {
        $avatarDb = trim($rowA['avatar']);

        // Kalau bukan URL, coba hapus file lokal
        if (!filter_var($avatarDb, FILTER_VALIDATE_URL)) {
            $candidates = [
                __DIR__ . '/' . $avatarDb,
                __DIR__ . '/uploads/avatars/' . basename($avatarDb),
            ];
            foreach ($candidates as $p) {
                if (file_exists($p) && is_file($p)) {
                    @unlink($p);
                }
            }
        }

        // Kosongkan avatar di DB
        $upd = mysqli_prepare($conn, "UPDATE user SET avatar = NULL WHERE id_user = ?");
        mysqli_stmt_bind_param($upd, 'i', $userId);
        mysqli_stmt_execute($upd);
        mysqli_stmt_close($upd);
    }

    // Redirect supaya tidak resubmit form
    header("Location: profile.php?msg=" . urlencode("Avatar berhasil dihapus."));
    exit;
}

// AMBIL DATA USER 
$stmt = mysqli_prepare($conn, "SELECT id_user, nama, email, no_hp, id_role, IFNULL(avatar,'') AS avatar FROM user WHERE id_user = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $userId);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$user = mysqli_fetch_assoc($res);
mysqli_stmt_close($stmt);

if (!$user) {
    echo "User tidak ditemukan."; 
    exit;
}

// Ambil alamat utama dari tabel alamat
$stmt2 = mysqli_prepare($conn, "SELECT * FROM alamat WHERE user_id = ? AND is_primary = 1 LIMIT 1");
mysqli_stmt_bind_param($stmt2, 'i', $userId);
mysqli_stmt_execute($stmt2);
$res2 = mysqli_stmt_get_result($stmt2);
$alamatUtama = mysqli_fetch_assoc($res2);
mysqli_stmt_close($stmt2);

//  HANDLE AVATAR (DEFAULT + CUSTOM) 
$avatarUrl = "assets/img/default-avatar.png"; 
$avatarDb  = trim($user['avatar'] ?? '');

if ($avatarDb !== "") {

    // Jika avatar adalah URL
    if (filter_var($avatarDb, FILTER_VALIDATE_URL)) {
        $avatarUrl = $avatarDb;
    } else {
        $paths = [
            $avatarDb,
            "uploads/avatars/" . basename($avatarDb),
            __DIR__ . "/uploads/avatars/" . basename($avatarDb),
            __DIR__ . "/" . $avatarDb
        ];

        foreach ($paths as $p) {
            if (file_exists($p) && is_file($p)) {
                // Jika absolute path server, ubah ke web path
                if (strpos($p, $_SERVER['DOCUMENT_ROOT']) === 0) {
                    $webPath = str_replace($_SERVER['DOCUMENT_ROOT'], '', $p);
                    $avatarUrl = ltrim($webPath, '/\\');
                } else {
                    $avatarUrl = $p; // relative path
                }
                break;
            }
        }
    }
}


$infoMsg = isset($_GET['msg']) ? trim($_GET['msg']) : '';
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Profile Saya - Mamamteluss</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

  <style>
    body{background:#fff;}
    .avatar { 
        width:120px; 
        height:120px; 
        object-fit:cover; 
        border-radius:999px; 
        border:4px solid #fff; 
        box-shadow:0 6px 20px rgba(0,0,0,0.08); 
    }
    .btn-pink { background:#ff99bb; color:#fff; border:none; }
  </style>
</head>
<body>

<?php if (file_exists('navbar.php')) include 'navbar.php'; ?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

<div class="container my-5">
  <div class="row justify-content-center">
    <div class="col-md-8">

      <?php if ($infoMsg !== ''): ?>
        <div class="alert alert-info"><?= htmlspecialchars($infoMsg) ?></div>
      <?php endif; ?>

      <div class="card p-4 shadow-sm">
        <div class="d-flex gap-4 flex-wrap">
          <div class="text-center">
            <img src="<?= htmlspecialchars($avatarUrl) ?>" alt="Avatar" class="avatar mb-2"><br>

            <?php if ($avatarDb !== ""): ?>
              <form method="post" onsubmit="return confirm('Yakin ingin menghapus foto profil?');">
                <button type="submit" name="rem+ove_avatar" class="btn btn-sm btn-outline-danger mt-2">
                  Remove Avatar
                </button>
              </form>
            <?php endif; ?>
          </div>

          <div style="flex:1; min-width:220px;">
            <h4 class="mb-1"><?= htmlspecialchars($user['nama']) ?></h4>
            <div class="text-muted mb-2"><?= htmlspecialchars($user['email']) ?></div>
            <div class="mb-2"><strong>No. HP:</strong> <?= htmlspecialchars($user['no_hp'] ?? '-') ?></div>

            <div class="mb-2">
              <strong>Alamat Utama:</strong><br>
              <?php if ($alamatUtama): ?>
                <?= nl2br(htmlspecialchars($alamatUtama['jalan'] ?? '')) ?>
                <?php if (!empty($alamatUtama['detail'])): ?>
                  <br><small>(<?= htmlspecialchars($alamatUtama['detail']) ?>)</small>
                <?php endif; ?>
              <?php else: ?>
                <span class="text-muted">Belum ada alamat utama</span>
              <?php endif; ?>
            </div>

            <div class="mt-3 d-flex flex-wrap gap-2">
              <a href="editprofile.php" class="btn btn-outline-secondary">Edit Profile</a>
              <a href="passwordprofile.php" class="btn btn-outline-warning">Change Password</a>
              <a href="indexaddress.php" class="btn btn-pink">Address List</a>
            </div>

          </div>
        </div>
      </div>

    </div>
  </div>
</div>

<?php if (file_exists('footer.php')) include 'footer.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
