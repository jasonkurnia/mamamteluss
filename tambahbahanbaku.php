<?php
// tambahbahanbaku.php (revisi: stok awal & tanggal kadaluarsa disabled di UI; hidden inputs mengirim default)
session_start();
include 'database.php';


$errors = [];

// Ambil daftar satuan & supplier
$satuanRes = $conn->query("SELECT id_satuan, nama_satuan, konversi_to_base FROM satuan ORDER BY nama_satuan");
$supRes = $conn->query("SELECT id_supplier, nama_supplier FROM supplier ORDER BY nama_supplier");

// Default values (dipakai untuk repopulate jika validasi error)
$default_stok = 0;
$default_tgl_kadaluarsa = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama = trim($_POST['nama_bahan'] ?? '');
    // stok di-set 0 by default — form disabled sehingga nilai dikirim lewat hidden input (atau tetap 0)
    $stok_input = isset($_POST['stok']) ? floatval($_POST['stok']) : 0;
    $satuan_id = isset($_POST['satuan_id_satuan']) ? intval($_POST['satuan_id_satuan']) : 0;
    $stok_min = isset($_POST['stok_minimum']) ? floatval($_POST['stok_minimum']) : 0;
    $supplier = isset($_POST['supplier_id_supplier']) ? intval($_POST['supplier_id_supplier']) : 0;
    $tgl_kadaluarsa = trim($_POST['tanggal_kadaluarsa'] ?? '');

    // simpan default untuk repopulate jika ada error
    $default_stok = $stok_input;
    $default_tgl_kadaluarsa = $tgl_kadaluarsa;

    if ($nama === '') $errors[] = "Nama bahan wajib diisi.";
    if ($satuan_id <= 0) $errors[] = "Pilih satuan bahan.";
    if ($supplier <= 0) $errors[] = "Pilih supplier.";

    if ($tgl_kadaluarsa !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_kadaluarsa)) {
        $errors[] = "Format tanggal kadaluarsa tidak valid (YYYY-MM-DD).";
    }

    if (empty($errors)) {
        // convert stok_input ke base unit sebelum simpan,
        // cari konversi_to_base
        $konv = 1;
        $sres = $conn->prepare("SELECT konversi_to_base FROM satuan WHERE id_satuan = ? LIMIT 1");
        $sres->bind_param("i", $satuan_id);
        $sres->execute();
        $sr = $sres->get_result()->fetch_assoc();
        $sres->close();
        if ($sr) $konv = floatval($sr['konversi_to_base']);

        $stok_base = $stok_input * $konv; // stok stored in base unit (e.g., gr)

        // insert — keep supplier_id_supplier for backward compatibility (initial migration)
        $stmt = $conn->prepare("INSERT INTO bahan_baku (nama_bahan, stok, stok_minimum, tanggal_kadaluarsa, satuan_id_satuan, supplier_id_supplier) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("sddsii", $nama, $stok_base, $stok_min, $tgl_kadaluarsa, $satuan_id, $supplier);
        if ($stmt->execute()) {
            // also insert into bahan_supplier table to record supplier relationship (price empty for now)
            $bahan_id = $conn->insert_id;
            $stmt->close();
            $ins = $conn->prepare("INSERT INTO bahan_supplier (id_bahan, id_supplier, satuan_id, harga_per_unit) VALUES (?, ?, ?, NULL)");
            $ins->bind_param("iii", $bahan_id, $supplier, $satuan_id);
            $ins->execute();
            $ins->close();

            header("Location: indexbahanbaku.php");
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
<title>Tambah Bahan Baku - Mamamteluss</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{background:#fff8f9}
.container-card{max-width:900px;margin:18px auto;padding:12px}
.card{border-radius:12px;box-shadow:0 8px 26px rgba(0,0,0,0.06)}
.btn-pink{background:#ff99bb;color:#fff;border:none}
.back{margin-bottom:12px}
.form-text-small{font-size:0.85rem;color:#666}
</style>
</head>
<body>
<div class="container-card">
    <a href="indexbahanbaku.php" class="btn btn-outline-secondary back">&larr; Back</a>
    <div class="card p-3">
        <h5 class="mb-3">Tambah Bahan Baku</h5>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger">
                <ul class="mb-0">
                    <?php foreach($errors as $e): ?>
                        <li><?= htmlspecialchars($e) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" class="row g-3" novalidate>
            <div class="col-12">
                <label class="form-label">Nama Bahan <span class="text-danger">*</span></label>
                <input type="text" name="nama_bahan" class="form-control" required value="<?= htmlspecialchars($_POST['nama_bahan'] ?? '') ?>">
            </div>

            <div class="col-md-6">
                <label class="form-label">Satuan (penting untuk konversi)</label>
                <select name="satuan_id_satuan" class="form-select" required>
                    <option value="">-- Pilih satuan --</option>
                    <?php
                    if ($satuanRes) {
                        // Reset pointer if iterated previously
                        $satuanRes->data_seek(0);
                        while($s = $satuanRes->fetch_assoc()):
                    ?>
                            <option value="<?= intval($s['id_satuan']) ?>"
                                <?= (isset($_POST['satuan_id_satuan']) && $_POST['satuan_id_satuan']==$s['id_satuan']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($s['nama_satuan']) ?> (1 = <?= htmlspecialchars($s['konversi_to_base']) ?> base)
                            </option>
                    <?php
                        endwhile;
                    }
                    ?>
                </select>
            </div>

            <div class="col-md-6">
                <label class="form-label">Supplier Utama</label>
                <select name="supplier_id_supplier" class="form-select" required>
                    <option value="">-- Pilih supplier --</option>
                    <?php
                    if ($supRes) {
                        $supRes->data_seek(0);
                        while($sp = $supRes->fetch_assoc()):
                    ?>
                            <option value="<?= intval($sp['id_supplier']) ?>" <?= (isset($_POST['supplier_id_supplier']) && $_POST['supplier_id_supplier']==$sp['id_supplier']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($sp['nama_supplier']) ?>
                            </option>
                    <?php
                        endwhile;
                    }
                    ?>
                </select>
            </div>

            <!-- Stok Awal: tampil disabled, tapi ada hidden input untuk mengirim nilai default 0 -->
            <div class="col-md-4">
                <label class="form-label">Stok Awal (disabled)</label>
                <input type="number" step="any" class="form-control" value="<?= htmlspecialchars($default_stok) ?>" disabled>
                <!-- Hidden input mengirim nilai ke server karena disabled tidak akan dikirim -->
                <input type="hidden" name="stok" value="0">
                <div class="form-text-small">Stok awal diset 0 secara default. Untuk menambah stok, gunakan menu Pembelian / Penerimaan bahan.</div>
            </div>

            <div class="col-md-4">
                <label class="form-label">Stok Minimum</label>
                <input type="number" step="any" name="stok_minimum" class="form-control" value="<?= htmlspecialchars($_POST['stok_minimum'] ?? 0) ?>">
            </div>

            <!-- Tanggal Kadaluarsa: tampil disabled, hidden input mengirim nilai kosong -->
            <div class="col-md-4">
                <label class="form-label">Tanggal Kadaluarsa (disabled)</label>
                <input type="date" class="form-control" value="<?= htmlspecialchars($default_tgl_kadaluarsa) ?>" disabled>
                <input type="hidden" name="tanggal_kadaluarsa" value="">
                <div class="form-text-small">Tanggal kadaluarsa dinonaktifkan pada create. Catat tanggal kadaluarsa saat penerimaan barang per lot.</div>
            </div>

            <div class="col-12 d-flex gap-2">
                <button type="submit" class="btn btn-pink">Simpan</button>
                <a href="indexbahanbaku.php" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>

<?php include 'admin_footer.php'; ?>