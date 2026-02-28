<?php
session_start();
include 'database.php';

/* Helper */
function is_ajax() {
    return isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
           strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
}

function json_ok($data = []) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(array_merge(['status'=>'ok'], $data));
    exit;
}

function json_err($msg) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['status'=>'error','message'=>$msg]);
    exit;
}

function redirect_err($msg, $batch_id = null) {
    $url = $batch_id
        ? "batch_detail.php?id=$batch_id&msg=" . urlencode($msg)
        : "indexbatch.php?msg=" . urlencode($msg);
    header("Location: $url");
    exit;
}

/* Auth */
if (!isset($_SESSION['id_user']) || ($_SESSION['id_role'] ?? null) != 1) {
    if (is_ajax()) json_err('Unauthorized');
    redirect_err('Unauthorized');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if (is_ajax()) json_err('Invalid method');
    redirect_err('Invalid method');
}

/* Input */
$batch_id          = intval($_POST['batch_id'] ?? 0);
$biaya_operasional = floatval($_POST['biaya_operasional'] ?? 0);
$keteranganoperasional = $_POST['keteranganoperasional'] ?? '';
$auto              = isset($_POST['auto']) && $_POST['auto'] == '1';

if ($batch_id <= 0) {
    if (is_ajax()) json_err('Batch ID tidak valid');
    redirect_err('Batch ID tidak valid');
}

/* Ambil batch, produk, bom */
$stmt = $conn->prepare("
    SELECT 
        bp.status_batch,
        dbp.id_produk,
        dbp.qty_produksi,
        b.id_bom,
        b.jumlah_per_batch
    FROM batch_production bp
    JOIN detail_batch_produk dbp
      ON bp.id_batch_production = dbp.id_batch_production
    LEFT JOIN bom b 
      ON b.id_produk = dbp.id_produk
    WHERE bp.id_batch_production = ?
    LIMIT 1
");
$stmt->bind_param("i", $batch_id);
$stmt->execute();
$data = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$data) {
    if (is_ajax()) json_err('Batch tidak ditemukan');
    redirect_err('Batch tidak ditemukan', $batch_id);
}

if (($data['status_batch'] ?? '') === 'Selesai') {
    if (is_ajax() || $auto) json_ok(['message'=>'Batch sudah selesai']);
    header("Location: batch_detail.php?id=$batch_id");
    exit;
}

$id_produk        = intval($data['id_produk']);
$qty_produksi     = intval($data['qty_produksi']);
$id_bom           = intval($data['id_bom'] ?? 0);
$jumlah_per_batch = floatval($data['jumlah_per_batch'] ?? 0);

if ($qty_produksi <= 0) {
    if (is_ajax()) json_err('Qty produksi tidak valid');
    redirect_err('Qty produksi tidak valid', $batch_id);
}
if ($id_bom <= 0) {
    if (is_ajax()) json_err('BoM tidak ditemukan untuk produk batch ini');
    redirect_err('BoM tidak ditemukan untuk produk batch ini', $batch_id);
}
// fallback aman
if ($jumlah_per_batch <= 0) $jumlah_per_batch = $qty_produksi;

/* Kalkulasi cost: COPY LOGIC dari calc_bom_cost.php */

// helper konversi
function get_konv($conn, $satuan_id) {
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

// helper harga terakhir
function find_latest_price($conn, $id_bahan) {
    $sql1 = "SELECT price_per_unit, lot_unit_id
             FROM inventory_lot
             WHERE id_bahan = ?
               AND price_per_unit IS NOT NULL
               AND price_per_unit != ''
             ORDER BY COALESCE(tanggal_diterima, created_at) DESC
             LIMIT 1";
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

    $sql2 = "SELECT dp.harga_satuan, dp.satuan_id
             FROM detail_pembelian dp
             JOIN pembelian_bahan_baku pb ON pb.id_pembelian = dp.id_pembelian
             WHERE dp.id_bahan = ?
             ORDER BY pb.tanggal_pembelian DESC, dp.id_detail_pembelian DESC
             LIMIT 1";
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

/* Ambil lines dari bom_detail 
   qty pada bom_detail = qty per 1 unit produk (sesuai ajax_get_bom_detail.php) */
$lines = [];
$st = $conn->prepare("
    SELECT id_bahan, qty AS qty_per_unit, satuan_id
    FROM bom_detail
    WHERE id_bom = ?
    ORDER BY id_detail ASC
");
$st->bind_param("i", $id_bom);
$st->execute();
$rs = $st->get_result();
while ($r = $rs->fetch_assoc()) {
    $lines[] = [
        'id_bahan'     => intval($r['id_bahan']),
        'qty_per_unit' => floatval($r['qty_per_unit']),
        'satuan_id'    => intval($r['satuan_id'] ?? 0),
    ];
}
$st->close();

if (count($lines) === 0) {
    if (is_ajax()) json_err('Detail BoM kosong, tidak bisa hitung biaya');
    redirect_err('Detail BoM kosong, tidak bisa hitung biaya', $batch_id);
}

/* Hitung total_cost_per_unit & per_batch  */
$total_cost_per_unit = 0.0;

foreach ($lines as $ln) {
    $id_bahan     = $ln['id_bahan'];
    $qty_per_unit = floatval($ln['qty_per_unit']);
    $satuan_id    = intval($ln['satuan_id']);

    $price_info    = find_latest_price($conn, $id_bahan);
    $price         = $price_info['price'];
    $price_unit_id = $price_info['price_unit_id'];

    if ($price === null) {
        // sama seperti UI: cost_per_unit_line null -> tidak menambah total
        continue;
    }

    $bom_konv   = get_konv($conn, $satuan_id);
    $price_konv = get_konv($conn, $price_unit_id);

    $price_per_unit_base = ($price_konv > 0) ? ($price / $price_konv) : $price;
    $qty_per_unit_base   = $qty_per_unit * $bom_konv;

    $cost_per_unit_line  = $qty_per_unit_base * $price_per_unit_base;
    $total_cost_per_unit += $cost_per_unit_line;
}

$total_cost_per_unit  = round($total_cost_per_unit, 2);
$total_cost_per_batch = round($total_cost_per_unit * floatval($jumlah_per_batch), 2);

/* Rumus FINAL  */
$biaya_per_produk     = $total_cost_per_unit;                     // per unit, tanpa operasional
$total_biaya_produksi = round($total_cost_per_batch + $biaya_operasional, 2); // batch + operasional

/* TRANSAKSI */
$conn->begin_transaction();

try {

    /* Insert produksi */
    $stmt = $conn->prepare("
        INSERT INTO produksi
        (produk_id, qty_produksi, biaya_operasional, total_biaya_produksi,
         tanggal_produksi, batch_production_id, keteranganoperasional)
        VALUES (?, ?, ?, ?, NOW(), ?, ?)
    ");
    $stmt->bind_param("iiddis", $id_produk, $qty_produksi, $biaya_operasional, $total_biaya_produksi, $batch_id, $keteranganoperasional);
    $stmt->execute();
    $id_produksi = $conn->insert_id;
    $stmt->close();

    /* Update detail_batch_produk.biaya_per_produk = per unit (tanpa operasional) */
    $stmt = $conn->prepare("
        UPDATE detail_batch_produk
        SET biaya_per_produk = ?
        WHERE id_batch_production = ?
          AND id_produk = ?
        LIMIT 1
    ");
    $stmt->bind_param("dii", $biaya_per_produk, $batch_id, $id_produk);
    $stmt->execute();
    $stmt->close();

    /* Update batch status */
    $stmt = $conn->prepare("
        UPDATE batch_production
        SET status_batch='Selesai',
            tanggal_selesai=NOW()
        WHERE id_batch_production=?
    ");
    $stmt->bind_param("i", $batch_id);
    $stmt->execute();
    $stmt->close();

    /* Kaitkan histori bahan */
    $stmt = $conn->prepare("
        UPDATE detail_produksi_bahan
        SET id_produksi=?
        WHERE batch_production_id=?
    ");
    $stmt->bind_param("ii", $id_produksi, $batch_id);
    $stmt->execute();
    $stmt->close();

    $conn->commit();

    if ($auto || is_ajax()) {
        json_ok([
            'id_produksi'          => $id_produksi,
            'total_cost_per_unit'  => $total_cost_per_unit,
            'total_cost_per_batch' => $total_cost_per_batch,
            'biaya_operasional'    => $biaya_operasional,
            'total_biaya_produksi' => $total_biaya_produksi,
            'biaya_per_produk'     => $biaya_per_produk
        ]);
    } else {
        header(
            "Location: batch_detail.php?id=$batch_id&msg=" .
            urlencode("Produksi selesai. Total biaya produksi: Rp " . number_format($total_biaya_produksi, 0, ',', '.'))
        );
        exit;
    }

} catch (Exception $e) {
    $conn->rollback();
    if ($auto || is_ajax()) json_err("Gagal finish produksi: " . $e->getMessage());
    redirect_err("Gagal finish produksi: " . $e->getMessage(), $batch_id);
}
