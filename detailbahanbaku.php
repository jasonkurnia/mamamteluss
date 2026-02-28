<?php
include 'database.php';
include 'admin_header.php'; 

if (!isset($_GET['id'])) { header("Location: indexbahanbaku.php"); exit; }
$id = intval($_GET['id']);

// helper format qty (tanpa pemisah ribuan, trim trailing zeros)
function fmt_qty($v) {
    if ($v === null) return '-';
    $v = floatval($v);
    // jika integer tampil tanpa desimal
    if (abs($v - round($v)) < 0.0000001) return (string) intval(round($v));
    // else tampilkan trim trailing zeros (maks 8 desimal yang relevan)
    $s = rtrim(rtrim(number_format($v, 8, '.', ''), '0'), '.');
    return $s;
}

// Ambil data bahan (note: tidak menampilkan tanggal_kadaluarsa utama)
$stmt = $conn->prepare("SELECT b.*, s.nama_satuan FROM bahan_baku b LEFT JOIN satuan s ON s.id_satuan = b.satuan_id_satuan WHERE b.id_bahan = ? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
if ($res->num_rows === 0) { $stmt->close(); header("Location: indexbahanbaku.php"); exit; }
$b = $res->fetch_assoc();
$stmt->close();

// Ambil supplier terkait dari bahan_supplier (tetap, tanpa harga di tampilan)
$q = $conn->prepare("SELECT bs.*, sup.nama_supplier, sat.nama_satuan AS satuan_harga FROM bahan_supplier bs LEFT JOIN supplier sup ON sup.id_supplier = bs.id_supplier LEFT JOIN satuan sat ON sat.id_satuan = bs.satuan_id WHERE bs.id_bahan = ?");
$q->bind_param("i", $id);
$q->execute();
$sres = $q->get_result();
$suppliers = $sres->fetch_all(MYSQLI_ASSOC);
$q->close();

// Ambil inventory lots untuk bahan tersebut
$lots = [];
$lotStmt = $conn->prepare("
    SELECT il.*, u.nama_satuan AS lot_unit_name
    FROM inventory_lot il
    LEFT JOIN satuan u ON u.id_satuan = il.lot_unit_id
    WHERE il.id_bahan = ?
    ORDER BY (il.tanggal_kadaluarsa IS NULL), il.tanggal_kadaluarsa ASC, il.tanggal_diterima DESC
");
if ($lotStmt) {
    $lotStmt->bind_param("i", $id);
    $lotStmt->execute();
    $lres = $lotStmt->get_result();
    while ($r = $lres->fetch_assoc()) {
        $lots[] = $r;
    }
    $lotStmt->close();
}

// helper days until (mengembalikan integer hari sisa; positive = di masa depan, negative = lewat)
function days_until($date) {
    if (!$date || $date === '0000-00-00') return null;
    try {
        $now = new DateTimeImmutable((new DateTime())->format('Y-m-d'));
        $d = new DateTimeImmutable($date);
        $diff = $d->diff($now);
        $invert = $diff->invert; 
        $days = (int)$diff->days;
        if ($invert) return $days;
        return -$days;
    } catch (Exception $e) {
        return null;
    }
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Detail Bahan - <?= htmlspecialchars($b['nama_bahan']) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{background:#fff8f9}
.container{max-width:1000px;margin:28px auto}
.card{border-radius:10px; box-shadow:0 8px 20px rgba(0,0,0,0.06)}
.btn-pink{background:#ff99bb;color:#fff;border:none}
.small-muted{color:#666;font-size:0.95rem}
.badge-exp{background:#dc3545;color:#fff}
.badge-warning-custom{background:#ffc107;color:#000}
.badge-ok{background:#28a745;color:#fff}
.table thead th{vertical-align:middle}
.lot-qty{font-weight:700}
</style>
</head>
<body>
<div class="container">
    <a href="indexbahanbaku.php" class="btn btn-outline-secondary mb-3">&larr; Back</a>

    <div class="card p-3 mb-3">
        <h4><?= htmlspecialchars($b['nama_bahan']) ?></h4>
        <p class="mb-1">Stok (base unit): <strong><?= fmt_qty($b['stok']) ?></strong> — Satuan default: <?= htmlspecialchars($b['nama_satuan'] ?? '-') ?></p>
        <p class="mb-1">Stok minimum (base): <?= fmt_qty($b['stok_minimum']) ?></p>
    </div>

    <div class="card p-3 mb-3">
        <h5>Supplier</h5>
        <?php if (empty($suppliers)): ?>
            <div class="text-muted">Belum ada supplier terdaftar untuk bahan ini.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-bordered">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Supplier</th>
                            <th>Satuan</th>
                            <th>Created at</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php $i=1; foreach($suppliers as $s): ?>
                        <tr>
                            <td><?= $i++ ?></td>
                            <td><?= htmlspecialchars($s['nama_supplier'] ?? '-') ?></td>
                            <td><?= htmlspecialchars($s['satuan_harga'] ?? '-') ?></td>
                            <td><?= htmlspecialchars($s['created_at'] ?? '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="card p-3 mb-3">
        <h5>Inventory Lots (per-lot)</h5>
        <?php if (empty($lots)): ?>
            <div class="text-muted">Belum ada lot inventory untuk bahan ini.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-bordered align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th class="text-end">Qty</th>
                            <th>Satuan Lot</th>
                            <th>Tgl Diterima</th>
                            <th>Tgl Kadaluarsa</th>
                            <th>Status</th>
                            <th>Harga / unit</th> 
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($lots as $i => $lot):
                            $idx = $i + 1;
                            $qty = isset($lot['qty']) ? $lot['qty'] + 0 : 0;
                            $unit = htmlspecialchars($lot['lot_unit_name'] ?? '-');
                            $tgl_terima = htmlspecialchars($lot['tanggal_diterima'] ?? '');
                            $tgl_kad = (!empty($lot['tanggal_kadaluarsa']) && $lot['tanggal_kadaluarsa'] !== '0000-00-00') ? $lot['tanggal_kadaluarsa'] : null;
                            $days = days_until($tgl_kad);

                            // status badge
                            $status_label = '-'; $status_badge = 'secondary';
                            if ($tgl_kad === null) { $status_label = 'No Expiry'; $status_badge = 'secondary'; }
                            else {
                                if ($days === null) { $status_label = htmlspecialchars($tgl_kad); $status_badge='secondary'; }
                                else {
                                    if ($days < 0) { $status_label = 'Expired (' . abs($days) . ' hari lalu)'; $status_badge='danger'; }
                                    elseif ($days <= 30) { $status_label = "Kadaluarsa dekat ($days hari)"; $status_badge='warning'; }
                                    else { $status_label = "OK ($days hari)"; $status_badge='success'; }
                                }
                            }

                            // harga per unit: pakai inventory_lot.price_per_unit 
                            $price_display = '-';
                            if (isset($lot['price_per_unit']) && $lot['price_per_unit'] !== null && $lot['price_per_unit'] !== '') {
                                $price_display = number_format(floatval($lot['price_per_unit']), 2);
                            } else {
                                if (!empty($lot['id_pembelian']) && !empty($lot['id_bahan'])) {
                                    $stmtPrice = $conn->prepare("SELECT harga_satuan FROM detail_pembelian WHERE id_pembelian = ? AND id_bahan = ? LIMIT 1");
                                    if ($stmtPrice) {
                                        $stmtPrice->bind_param("ii", $lot['id_pembelian'], $lot['id_bahan']);
                                        $stmtPrice->execute();
                                        $rp = $stmtPrice->get_result()->fetch_assoc();
                                        if ($rp && isset($rp['harga_satuan'])) $price_display = number_format(floatval($rp['harga_satuan']), 2);
                                        $stmtPrice->close();
                                    }
                                }
                            }
                        ?>
                        <tr>
                            <td><?= $idx ?></td>
                            <td class="text-end lot-qty"><?= htmlspecialchars(fmt_qty($qty)) ?></td>
                            <td><?= $unit ?></td>
                            <td><?= $tgl_terima ?></td>
                            <td><?= $tgl_kad ?? '-' ?></td>
                            <td>
                                <?php if ($status_badge === 'danger'): ?>
                                    <span class="badge badge-exp"><?= htmlspecialchars($status_label) ?></span>
                                <?php elseif ($status_badge === 'warning'): ?>
                                    <span class="badge badge-warning-custom"><?= htmlspecialchars($status_label) ?></span>
                                <?php elseif ($status_badge === 'success'): ?>
                                    <span class="badge badge-ok"><?= htmlspecialchars($status_label) ?></span>
                                <?php else: ?>
                                    <span class="badge bg-secondary"><?= htmlspecialchars($status_label) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= $price_display ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="mt-2 d-flex gap-2">
        <a href="editbahanbaku.php?id=<?= $id ?>" class="btn btn-outline-secondary">Edit Bahan</a>
        <a href="indexbahanbaku.php" class="btn btn-outline-secondary">Kembali</a>
    </div>
</div>
</body>
</html>
<?php include 'admin_footer.php'; ?>