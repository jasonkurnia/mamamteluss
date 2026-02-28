<?php
session_start();
include 'database.php';

if (!isset($_GET['id'])) {
    header("Location: indexsupplier.php");
    exit;
}

$id = intval($_GET['id']);
$errors = [];

$q = $conn->prepare("SELECT * FROM supplier WHERE id_supplier = ? LIMIT 1");
$q->bind_param("i", $id);
$q->execute();
$res = $q->get_result();
if ($res->num_rows === 0) {
    header("Location: indexsupplier.php");
    exit;
}
$supplier = $res->fetch_assoc();
$q->close();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama = trim($_POST['nama_supplier'] ?? '');
    $kontak = trim($_POST['kontak'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');

    if ($nama === '') $errors[] = "Nama supplier wajib diisi.";
    if ($kontak === '') $errors[] = "Kontak wajib diisi.";

    if (empty($errors)) {
        $upd = $conn->prepare("UPDATE supplier SET nama_supplier = ?, kontak = ?, alamat = ? WHERE id_supplier = ?");
        $upd->bind_param("sssi", $nama, $kontak, $alamat, $id);
        if ($upd->execute()) {
            $upd->close();
            header("Location: indexsupplier.php");
            exit;
        } else {
            $errors[] = "Database error: " . $conn->error;
        }
    }
}
include 'admin_header.php';
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Edit Supplier - Mamamteluss</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
  body{background:#fff8f9}
  .container-card{max-width:720px;margin:28px auto;padding:16px}
  .card{background:#fff;border-radius:12px;padding:18px;box-shadow:0 8px 26px rgba(0,0,0,0.06)}
  .btn-pink{background:#ff99bb;color:#fff;border:none}
  .back{margin-bottom:14px}
</style>
</head>
<body>

<div class="container-card">
  <a href="indexsupplier.php" class="btn btn-outline-secondary back">&larr; Back</a>

  <div class="card">
    <h5 class="mb-3">Edit Supplier</h5>

    <?php if (!empty($errors)): ?>
      <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e) echo "<li>" . htmlspecialchars($e) . "</li>"; ?></ul></div>
    <?php endif; ?>

    <form method="POST">
      <div class="mb-3">
        <label class="form-label">Nama Supplier</label>
        <input type="text" name="nama_supplier" class="form-control" required value="<?= htmlspecialchars($_POST['nama_supplier'] ?? $supplier['nama_supplier']) ?>">
      </div>

      <div class="mb-3">
        <label class="form-label">Kontak</label>
        <input type="text" name="kontak" class="form-control" required value="<?= htmlspecialchars($_POST['kontak'] ?? $supplier['kontak']) ?>">
      </div>

      <div class="mb-3">
        <label class="form-label">Alamat</label>
        <textarea name="alamat" class="form-control" rows="3"><?= htmlspecialchars($_POST['alamat'] ?? $supplier['alamat']) ?></textarea>
      </div>

      <div class="d-flex gap-2">
        <button type="submit" class="btn btn-pink">Simpan Perubahan</button>
        <a href="indexsupplier.php" class="btn btn-outline-secondary">Batal</a>
      </div>
    </form>
  </div>
</div>

</body>
</html>
<?php include 'admin_footer.php'; ?>