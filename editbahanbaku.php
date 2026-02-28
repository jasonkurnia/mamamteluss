<?php
session_start();
include 'database.php';


if (!isset($_GET['id'])) {
    header("Location: indexbahanbaku.php");
    exit;
}
$id = intval($_GET['id']);

$errors = [];

$stmt = $conn->prepare("SELECT * FROM bahan_baku WHERE id_bahan = ? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
if ($res->num_rows === 0) {
    echo "Bahan tidak ditemukan.";
    exit;
}
$data = $res->fetch_assoc();
$stmt->close();

// Ambil options
$satuanRes = $conn->query("SELECT id_satuan, nama_satuan FROM satuan ORDER BY nama_satuan");
$supRes = $conn->query("SELECT id_supplier, nama_supplier FROM supplier ORDER BY nama_supplier");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama = trim($_POST['nama_bahan'] ?? '');
    $stok = isset($_POST['stok']) ? intval($_POST['stok']) : 0;
    $stok_min = isset($_POST['stok_minimum']) ? intval($_POST['stok_minimum']) : 0;
    $tgl_kadaluarsa = trim($_POST['tanggal_kadaluarsa'] ?? '');
    $satuan = isset($_POST['satuan_id_satuan']) ? intval($_POST['satuan_id_satuan']) : 0;
    $supplier = isset($_POST['supplier_id_supplier']) ? intval($_POST['supplier_id_supplier']) : 0;

    if ($nama === '') $errors[] = "Nama bahan wajib diisi.";
    if ($stok < 0) $errors[] = "Stok tidak boleh negatif.";
    if ($stok_min < 0) $errors[] = "Stok minimum tidak boleh negatif.";
    if ($tgl_kadaluarsa !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_kadaluarsa)) {
        $errors[] = "Format tanggal kadaluarsa tidak valid (YYYY-MM-DD).";
    }

    if (empty($errors)) {
        $stmt = $conn->prepare("UPDATE bahan_baku SET nama_bahan=?, stok=?, stok_minimum=?, tanggal_kadaluarsa=?, satuan_id_satuan=?, supplier_id_supplier=? WHERE id_bahan=?");
        $stmt->bind_param("siisiii", $nama, $stok, $stok_min, $tgl_kadaluarsa, $satuan, $supplier, $id);
        if ($stmt->execute()) {
            $stmt->close();
            header("Location: indexbahanbaku.php");
            exit;
        } else {
            $errors[] = "Database error: ".$conn->error;
        }
    }
}

// helper old value
$old = function($key, $fallback=null) use ($data) {
    return htmlspecialchars($_POST[$key] ?? $data[$key] ?? $fallback);
};
include 'admin_header.php';
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Edit Bahan Baku - Mamamteluss</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{background:#fff8f9}
.container-card{max-width:900px;margin:18px auto;padding:12px}
.card{border-radius:12px;box-shadow:0 8px 26px rgba(0,0,0,0.06)}
.btn-pink{background:#ff99bb;color:#fff;border:none}
.back{margin-bottom:12px}
</style>
</head>
<body>
<div class="container-card">
    <a href="indexbahanbaku.php" class="btn btn-outline-secondary back">&larr; Back</a>

    <div class="card p-3">
        <h5 class="mb-3">Edit Bahan Baku</h5>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger"><ul class="mb-0"><?php foreach($errors as $e) echo '<li>'.htmlspecialchars($e).'</li>'; ?></ul></div>
        <?php endif; ?>

        <form method="POST" class="row g-3">
            <div class="col-12">
                <label class="form-label">Nama Bahan <span class="text-danger">*</span></label>
                <input type="text" name="nama_bahan" class="form-control" required value="<?= $old('nama_bahan') ?>">
            </div>

            <div class="col-md-4">
                <label class="form-label">Stok</label>
                <input type="number" name="stok" class="form-control" min="0" value="<?= $old('stok',0) ?>">
            </div>

            <div class="col-md-4">
                <label class="form-label">Stok Minimum</label>
                <input type="number" name="stok_minimum" class="form-control" min="0" value="<?= $old('stok_minimum',0) ?>">
            </div>

            <div class="col-md-4">
                <label class="form-label">Tanggal Kadaluarsa</label>
                <input type="date" name="tanggal_kadaluarsa" class="form-control" value="<?= $old('tanggal_kadaluarsa','') ?>">
            </div>

            <div class="col-md-6">
                <label class="form-label">Satuan</label>
                <select name="satuan_id_satuan" class="form-select">
                    <option value="0">-- Pilih satuan --</option>
                    <?php if ($satuanRes) while($s = $satuanRes->fetch_assoc()): ?>
                        <option value="<?= intval($s['id_satuan']) ?>" <?= ($old('satuan_id_satuan') == $s['id_satuan']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($s['nama_satuan']) ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>

            <div class="col-md-6">
                <label class="form-label">Supplier</label>
                <select name="supplier_id_supplier" class="form-select">
                    <option value="0">-- Pilih supplier --</option>
                    <?php if ($supRes) while($sp = $supRes->fetch_assoc()): ?>
                        <option value="<?= intval($sp['id_supplier']) ?>" <?= ($old('supplier_id_supplier') == $sp['id_supplier']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($sp['nama_supplier']) ?>
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>

            <div class="col-12 d-flex gap-2">
                <button type="submit" class="btn btn-pink">Simpan Perubahan</button>
                <a href="indexbahanbaku.php" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

<?php include 'admin_footer.php'; ?>