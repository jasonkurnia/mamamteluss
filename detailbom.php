<?php
include 'database.php';
include 'admin_header.php';


if (!isset($_GET['id'])) { header("Location: indexbom.php"); exit; }
$id = intval($_GET['id']);

// helper fmt qty tanpa pemisah ribuan, trim trailing zeros
function fmt_qty($v) {
    if ($v === null) return '-';
    $v = floatval($v);
    if (abs($v - round($v)) < 0.0000001) return (string) intval(round($v));
    $s = rtrim(rtrim(number_format($v, 8, '.', ''), '0'), '.');
    return $s;
}

// Ambil bom & produk
$stmt = $conn->prepare("SELECT b.*, p.nama_produk FROM bom b LEFT JOIN produk p ON p.id_produk = b.id_produk WHERE b.id_bom = ? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
if ($res->num_rows === 0) { $stmt->close(); header("Location: indexbom.php"); exit; }
$bom = $res->fetch_assoc();
$stmt->close();

// Ambil detail bahan bom (qty = per 1 unit produk)
$detStmt = $conn->prepare("SELECT bd.*, bb.nama_bahan, s.nama_satuan, s.konversi_to_base AS konv_bom_unit
                           FROM bom_detail bd
                           LEFT JOIN bahan_baku bb ON bb.id_bahan = bd.id_bahan
                           LEFT JOIN satuan s ON s.id_satuan = bd.satuan_id
                           WHERE bd.id_bom = ?
                           ORDER BY bd.id_detail ASC");
$detStmt->bind_param("i", $id);
$detStmt->execute();
$detRes = $detStmt->get_result();
$details = $detRes->fetch_all(MYSQLI_ASSOC);
$detStmt->close();

// cari harga terbaru per bahan (cari di inventory_lot dulu, lalu fallback ke detail_pembelian)
function find_latest_price_for_bahan($conn, $id_bahan) {
    // 1) inventory_lot (most recent with non-null price_per_unit)
    $sql1 = "SELECT price_per_unit, lot_unit_id FROM inventory_lot WHERE id_bahan = ? AND price_per_unit IS NOT NULL AND price_per_unit != '' ORDER BY COALESCE(tanggal_diterima, created_at) DESC LIMIT 1";
    $st1 = $conn->prepare($sql1);
    if ($st1) {
        $st1->bind_param("i", $id_bahan);
        $st1->execute();
        $r1 = $st1->get_result()->fetch_assoc();
        $st1->close();
        if ($r1 && $r1['price_per_unit'] !== null && $r1['price_per_unit'] !== '') {
            return ['price'=>floatval($r1['price_per_unit']), 'price_unit_id'=>intval($r1['lot_unit_id'])];
        }
    }
    // 2) fallback: detail_pembelian terakhir untuk bahan ini
    $sql2 = "SELECT dp.harga_satuan, dp.satuan_id FROM detail_pembelian dp JOIN pembelian_bahan_baku pb ON pb.id_pembelian = dp.id_pembelian WHERE dp.id_bahan = ? ORDER BY pb.tanggal_pembelian DESC, dp.id_detail_pembelian DESC LIMIT 1";
    $st2 = $conn->prepare($sql2);
    if ($st2) {
        $st2->bind_param("i", $id_bahan);
        $st2->execute();
        $r2 = $st2->get_result()->fetch_assoc();
        $st2->close();
        if ($r2 && $r2['harga_satuan'] !== null) {
            return ['price'=>floatval($r2['harga_satuan']), 'price_unit_id'=>intval($r2['satuan_id'])];
        }
    }
    return ['price'=>null,'price_unit_id'=>null];
}


function get_konversi_for_satuan($conn, $satuan_id) {
    if (!$satuan_id) return 1.0;
    $st = $conn->prepare("SELECT konversi_to_base FROM satuan WHERE id_satuan = ? LIMIT 1");
    if (!$st) return 1.0;
    $st->bind_param("i", $satuan_id);
    $st->execute();
    $r = $st->get_result()->fetch_assoc();
    $st->close();
    if ($r && isset($r['konversi_to_base']) && floatval($r['konversi_to_base']) > 0) return floatval($r['konversi_to_base']);
    return 1.0;
}

// Hitung total biaya per unit produk dan per batch
$total_cost_per_unit = 0.0;
$line_costs = []; // per bahan

foreach ($details as $d) {
    $id_bahan = intval($d['id_bahan']);
    $qty_per_unit = floatval($d['qty']); 
    $bom_unit_id = intval($d['satuan_id']);
    $bom_konv = get_konversi_for_satuan($conn, $bom_unit_id); 


    $price_info = find_latest_price_for_bahan($conn, $id_bahan);
    $price = $price_info['price'];
    $price_unit_id = $price_info['price_unit_id'];

    $cost_per_unit_line = null;
    if ($price !== null) {
        // convert price unit -> base
        $price_konv = get_konversi_for_satuan($conn, $price_unit_id);
        $price_per_unit_base = ($price_konv > 0) ? ($price / $price_konv) : $price;
        // qty_per_unit_base = qty_per_unit * bom_konv
        $qty_per_unit_base = $qty_per_unit * $bom_konv;
        // cost contribution per 1 unit product for this line
        $cost_per_unit_line = $qty_per_unit_base * $price_per_unit_base;
        $total_cost_per_unit += $cost_per_unit_line;
    }

    $line_costs[] = [
        'id_bahan' => $id_bahan,
        'nama_bahan' => $d['nama_bahan'] ?? '(terhapus)',
        'qty_per_unit' => $qty_per_unit,
        'satuan' => $d['nama_satuan'] ?? '-',
        'price' => $price,
        'price_unit_id' => $price_unit_id,
        'cost_per_unit_line' => $cost_per_unit_line
    ];
}

// total per batch = cost_per_unit * jumlah_per_batch
$jumlah_per_batch = floatval($bom['jumlah_per_batch'] ?? 1);
$total_cost_per_batch = $total_cost_per_unit * $jumlah_per_batch;
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Detail BoM - <?= htmlspecialchars($bom['nama_produk'] ?? '- (Produk Dihapus)') ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{background:#fff8f9}
.container{max-width:1000px;margin:28px auto}
.card{border-radius:10px; box-shadow:0 8px 20px rgba(0,0,0,0.06)}
.lg-number{font-size:1.25rem;font-weight:700}
.small-muted{color:#666}
.table thead th{vertical-align:middle}
</style>
</head>
<body>
<div class="container">
    <a href="indexbom.php" class="btn btn-outline-secondary mb-3">&larr; Back</a>

    <div class="card p-3 mb-3">
        <h4>BoM: <?= htmlspecialchars($bom['nama_produk'] ?? '- (Produk Dihapus)') ?></h4>
        <p class="small-muted mb-1">Jumlah produksi per batch: <strong><?= htmlspecialchars($bom['jumlah_per_batch']) ?></strong></p>
        <p class="small-muted mb-1">Estimasi waktu (menit) per batch: <strong><?= htmlspecialchars($bom['estimasi_waktu_menit'] ?? '-') ?></strong></p>
        <p class="mb-0"><?= nl2br(htmlspecialchars($bom['catatan'] ?? '')) ?></p>
    </div>

    <div class="card p-3 mb-3">
        <h5>Daftar Bahan (qty = per 1 unit produk)</h5>
        <div class="table-responsive">
            <table class="table table-bordered">
                <thead class="table-light">
                    <tr><th>No</th><th>Bahan</th><th>Qty (per unit)</th><th>Qty (per batch)</th><th>Satuan</th><th>Harga beli terbaru</th><th>Biaya (per unit)</th></tr>
                </thead>
                <tbody>
                <?php $no=1; foreach ($line_costs as $ln): 
                    $qty_per_unit = $ln['qty_per_unit'];
                    $qty_per_batch = $qty_per_unit * $jumlah_per_batch;
                ?>
                    <tr>
                        <td><?= $no++ ?></td>
                        <td><?= htmlspecialchars($ln['nama_bahan']) ?></td>
                        <td><?= htmlspecialchars(fmt_qty($qty_per_unit)) ?></td>
                        <td><?= htmlspecialchars(fmt_qty($qty_per_batch)) ?></td>
                        <td><?= htmlspecialchars($ln['satuan']) ?></td>
                        <td>
                            <?php if ($ln['price'] !== null): ?>
                                <?= number_format($ln['price'], 2) ?>
                            <?php else: ?>
                                <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($ln['cost_per_unit_line'] !== null): ?>
                                Rp <?= number_format($ln['cost_per_unit_line'], 0, ',', '.') ?>
                            <?php else: ?>
                                <span class="text-muted">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                    <tr class="table-light">
                        <td colspan="6" class="text-end"><strong>Total biaya per unit produk</strong></td>
                        <td><strong>Rp <?= number_format($total_cost_per_unit, 0, ',', '.') ?></strong></td>
                    </tr>
                    <tr>
                        <td colspan="6" class="text-end"><strong>Total biaya per batch (x <?= htmlspecialchars($jumlah_per_batch) ?>)</strong></td>
                        <td><strong>Rp <?= number_format($total_cost_per_batch, 0, ',', '.') ?></strong></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="d-flex gap-2">
        <a href="editbom.php?id=<?= $id ?>" class="btn btn-outline-secondary">Edit BoM</a>
        <a href="indexbom.php" class="btn btn-outline-secondary">Kembali</a>
    </div>
</div>
</body>
</html>
<?php include 'admin_footer.php'; ?>