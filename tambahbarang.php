<?php
// tambahbarang.php
session_start();
include 'database.php';

// cek admin
if (!isset($_SESSION['id_user']) || !isset($_SESSION['id_role']) || $_SESSION['id_role'] != 1) {
    header("Location: index.php"); exit;
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id <= 0) { header("Location: indexpembelian.php?msg=error"); exit; }

// ambil header pembelian
$stmt = $conn->prepare("SELECT pb.*, sup.nama_supplier FROM pembelian_bahan_baku pb LEFT JOIN supplier sup ON sup.id_supplier = pb.id_supplier WHERE pb.id_pembelian = ? LIMIT 1");
$stmt->bind_param('i', $id);
$stmt->execute();
$res = $stmt->get_result();
$pembelian = $res->fetch_assoc();
$stmt->close();
if (!$pembelian) { header("Location: indexpembelian.php?msg=error"); exit; }

$currentStatus = trim($pembelian['status_pembelian'] ?? '');
$statusWarning = ($currentStatus !== 'Dalam Pengiriman');

// ambil detail pembelian
$details = [];
$q = $conn->prepare("
    SELECT dp.id_detail_pembelian, dp.id_bahan, dp.qty AS qty_order, dp.satuan_id AS satuan_id_order, dp.harga_satuan,
           bb.nama_bahan, s.nama_satuan, s.konversi_to_base
    FROM detail_pembelian dp
    LEFT JOIN bahan_baku bb ON bb.id_bahan = dp.id_bahan
    LEFT JOIN satuan s ON s.id_satuan = dp.satuan_id
    WHERE dp.id_pembelian = ?
");
if ($q) {
    $q->bind_param('i', $id);
    $q->execute();
    $r = $q->get_result();
    while ($row = $r->fetch_assoc()) {
        $row['qty_order'] = floatval($row['qty_order'] ?? 0);
        $row['konversi_to_base'] = floatval($row['konversi_to_base'] ?? 1);
        $row['harga_satuan'] = isset($row['harga_satuan']) ? floatval($row['harga_satuan']) : 0;
        $details[] = $row;
    }
    $q->close();
}

// helper format qty tanpa pemisah ribuan & trimming trailing zeros
function fmt_qty($v) {
    // if integer-ish -> show as integer
    if (abs($v - round($v)) < 0.0000001) return (string) intval(round($v));
    // else trim trailing zeros
    $s = rtrim(rtrim(number_format($v, 8, '.', ''), '0'), '.');
    return $s;
}

$errors = []; $success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ids = $_POST['id_detail'] ?? [];
    $qtys = $_POST['qty_diterima'] ?? [];
    $tgls = $_POST['tanggal_kadaluarsa'] ?? [];
    $catatan_umum = trim($_POST['catatan_umum'] ?? '');

    if (empty($ids)) {
        $errors[] = "Tidak ada item untuk diproses.";
    } else {
        mysqli_begin_transaction($conn);
        try {
            // insert penerimaan master
            $created_by = intval($_SESSION['id_user']);
            $now = date('Y-m-d H:i:s');
            $ins = $conn->prepare("INSERT INTO penerimaan (pembelian_id, tanggal_terima, created_by, catatan, created_at) VALUES (?, NOW(), ?, ?, ?)");
            if (!$ins) throw new Exception("Prepare penerimaan gagal: " . $conn->error);
            $ins->bind_param('iiss', $id, $created_by, $catatan_umum, $now);
            if (!$ins->execute()) throw new Exception("Insert penerimaan gagal: " . $ins->error);
            $penerimaan_id = $conn->insert_id;
            $ins->close();

            // statements
            $getDetailStmt = $conn->prepare("SELECT dp.*, s.konversi_to_base, bb.nama_bahan 
                                            FROM detail_pembelian dp 
                                            LEFT JOIN satuan s ON s.id_satuan = dp.satuan_id 
                                            LEFT JOIN bahan_baku bb ON bb.id_bahan = dp.id_bahan 
                                            WHERE dp.id_detail_pembelian = ? LIMIT 1");
            if (!$getDetailStmt) throw new Exception("Prepare getDetailStmt failed: " . $conn->error);

            $insPenerimaanDetail = $conn->prepare("INSERT INTO penerimaan_detail (id_penerimaan, id_bahan, qty_diterima_base, qty_diterima_display, satuan_id, tanggal_kadaluarsa, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)");
            if (!$insPenerimaanDetail) throw new Exception("Prepare insPenerimaanDetail failed: " . $conn->error);

            $insInventoryLot = $conn->prepare("INSERT INTO inventory_lot (id_bahan, qty, lot_unit_id, price_per_unit, price_per_unit_base, id_pembelian, tanggal_diterima, tanggal_kadaluarsa, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), ?, ?)");
            if (!$insInventoryLot) throw new Exception("Prepare insInventoryLot failed: " . $conn->error);

            for ($i = 0; $i < count($ids); $i++) {
                $did = intval($ids[$i]);
                $qty_input_raw = $qtys[$i] ?? '0';
                $qty_input = floatval(str_replace(',', '.', $qty_input_raw));
                $tgl_kad = trim($tgls[$i] ?? '');

                $getDetailStmt->bind_param('i', $did);
                $getDetailStmt->execute();
                $dres = $getDetailStmt->get_result();
                $row = $dres->fetch_assoc();
                if (!$row) throw new Exception("Detail pembelian (ID detail $did) tidak ditemukan.");

                $qty_order = floatval($row['qty'] ?? 0);
                $satuan_id_order = isset($row['satuan_id']) ? intval($row['satuan_id']) : null;
                $konv = isset($row['konversi_to_base']) && floatval($row['konversi_to_base']) > 0 ? floatval($row['konversi_to_base']) : 1;
                $id_bahan = intval($row['id_bahan']);
                $nama_bahan = $row['nama_bahan'] ?? '(bahan)';
                $harga_satuan = isset($row['harga_satuan']) ? floatval($row['harga_satuan']) : 0;

                if ($qty_input < 0) throw new Exception("Qty diterima tidak boleh negatif untuk bahan: $nama_bahan");
                if ($qty_input > $qty_order + 0.000001) throw new Exception("Qty diterima ($qty_input) lebih besar dari qty dipesan ($qty_order) untuk bahan: $nama_bahan");

                $base_qty = $qty_input * $konv;

                // insert penerimaan_detail (simpan base & display)
                $now2 = date('Y-m-d H:i:s');
                $tgl_kad_val = ($tgl_kad === '') ? null : $tgl_kad;
                $insPenerimaanDetail->bind_param('iiddiss', $penerimaan_id, $id_bahan, $base_qty, $qty_input, $satuan_id_order, $tgl_kad_val, $now2);
                if (!$insPenerimaanDetail->execute()) throw new Exception("Gagal menyimpan penerimaan_detail: " . $insPenerimaanDetail->error);

                // insert inventory_lot (qty mengikuti satuan lot/display)
                $price_per_unit = $harga_satuan;
                $price_per_unit_base = ($konv > 0) ? ($price_per_unit / $konv) : $price_per_unit;
                $created_at_lot = date('Y-m-d H:i:s');
                $insInventoryLot->bind_param('ididdiss', $id_bahan, $qty_input, $satuan_id_order, $price_per_unit, $price_per_unit_base, $id, $tgl_kad_val, $created_at_lot);
                if (!$insInventoryLot->execute()) throw new Exception("Gagal menyimpan inventory_lot: " . $insInventoryLot->error);
            }

            // close prepared
            $insPenerimaanDetail->close();
            $insInventoryLot->close();
            $getDetailStmt->close();


            // ubah status pembelian -> Dalam Pengecekkan
            $upd = $conn->prepare("UPDATE pembelian_bahan_baku SET status_pembelian = 'Dalam Pengecekkan' WHERE id_pembelian = ?");
            if (!$upd) throw new Exception("Prepare update pembelian status failed: " . $conn->error);
            $upd->bind_param('i', $id);
            if (!$upd->execute()) throw new Exception("Gagal update status pembelian: " . $upd->error);
            $upd->close();

            mysqli_commit($conn);
            header("Location: indexpembelian.php?msg=updated_to_check");
            exit;

        } catch (Exception $e) {
            mysqli_rollback($conn);
            $errors[] = "Gagal memproses penerimaan: " . $e->getMessage();
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Terima Barang - Pembelian #<?= htmlspecialchars($id) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{background:#fff8f9}
.container{max-width:1100px;margin:24px auto}
.card{border-radius:10px;box-shadow:0 8px 24px rgba(0,0,0,0.06)}
.btn-pink{background:#ff99bb;color:#fff;border:none}
.small-muted{color:#666;font-size:0.95rem}
.table thead th{vertical-align:middle}
</style>
</head>
<body>
<div class="container">
    <a href="indexpembelian.php" class="btn btn-outline-secondary mb-3">&larr; Back to Pembelian</a>
    <div class="card p-3">
        <h4>Terima Barang - Pembelian #<?= htmlspecialchars($id) ?></h4>
        <div class="small-muted mb-2">Supplier: <?= htmlspecialchars($pembelian['nama_supplier'] ?? '-') ?> | Tgl Pesan: <?= htmlspecialchars($pembelian['tanggal_pembelian'] ?? '-') ?> | Status saat ini: <strong><?= htmlspecialchars($currentStatus) ?></strong></div>
        <?php if ($statusWarning): ?>
            <div class="alert alert-warning">Status pembelian saat ini bukan "Dalam Pengiriman". Lanjutkan jika memang ingin memproses penerimaan.</div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger"><ul class="mb-0"><?php foreach($errors as $err) echo "<li>" . htmlspecialchars($err) . "</li>"; ?></ul></div>
        <?php endif; ?>

        <?php if (empty($details)): ?>
            <div class="alert alert-info">Tidak ditemukan detail pembelian (tabel <code>detail_pembelian</code> kosong untuk pembelian ini).</div>
        <?php else: ?>
            <form method="POST">
                <table class="table table-bordered align-middle">
                    <thead class="table-light"><tr><th>#</th><th>Bahan</th><th class="text-end">Qty Dipesan</th><th>Satuan</th><th class="text-end">Qty Diterima</th><th>Tgl Kadaluarsa (opsional)</th></tr></thead>
                    <tbody>
                        <?php foreach ($details as $i => $d):
                            $idx = $i+1;
                            $id_detail = intval($d['id_detail_pembelian'] ?? 0);
                            $nama_bahan = htmlspecialchars($d['nama_bahan'] ?? '(nama bahan hilang)');
                            $qty_order = fmt_qty($d['qty_order'] ?? 0);
                            $satuan_name = htmlspecialchars($d['nama_satuan'] ?? '—');
                            $default_qty = isset($_POST['qty_diterima'][$i]) ? htmlspecialchars($_POST['qty_diterima'][$i]) : ($d['qty_order'] ?? 0);
                        ?>
                        <tr>
                            <td><?= $idx ?></td>
                            <td><?= $nama_bahan ?><input type="hidden" name="id_detail[]" value="<?= $id_detail ?>"></td>
                            <td class="text-end"><?= $qty_order ?></td>
                            <td><?= $satuan_name ?></td>
                            <td class="text-end" style="width:180px">
                                <input type="number" step="any" min="0" name="qty_diterima[]" class="form-control text-end" value="<?= $default_qty ?>" required>
                                <div class="small text-muted">Satuan: <?= $satuan_name ?></div>
                            </td>
                            <td style="width:200px"><input type="date" name="tanggal_kadaluarsa[]" class="form-control" value="<?= htmlspecialchars($_POST['tanggal_kadaluarsa'][$i] ?? '') ?>"></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="mb-3"><label class="form-label">Catatan Penerimaan (opsional)</label><textarea name="catatan_umum" class="form-control" rows="3"><?= htmlspecialchars($_POST['catatan_umum'] ?? '') ?></textarea></div>
                <div class="d-flex gap-2"><button type="submit" class="btn btn-pink">Simpan Penerimaan & Update Stok</button><a href="indexpembelian.php" class="btn btn-outline-secondary">Batal</a></div>
            </form>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
