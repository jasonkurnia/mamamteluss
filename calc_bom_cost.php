<?php
header('Content-Type: application/json; charset=utf-8');
include 'database.php';

function json_err($msg, $extra = []) { echo json_encode(array_merge(['status'=>'error','message'=>$msg], $extra)); exit; }
function json_ok($data = []) { echo json_encode(array_merge(['status'=>'ok'], $data)); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_err('Method harus POST.');

$bahan_ids = $_POST['bahan_id'] ?? [];
$qtys = $_POST['qty'] ?? [];
$satuan_ids = $_POST['satuan_id'] ?? [];
$jumlah_per_batch = isset($_POST['jumlah_per_batch']) ? floatval($_POST['jumlah_per_batch']) : 1.0;

if (!is_array($bahan_ids) || count($bahan_ids) === 0) json_err('Tidak ada bahan untuk dihitung.');

$lines_input = [];
for ($i=0; $i<count($bahan_ids); $i++) {
    $bid = intval($bahan_ids[$i]);
    $qty = isset($qtys[$i]) ? floatval(str_replace(',', '.', $qtys[$i])) : 0.0;
    $sid = isset($satuan_ids[$i]) ? intval($satuan_ids[$i]) : 0;
    if ($bid <= 0) continue;
    $lines_input[] = ['id_bahan'=>$bid,'qty_per_unit'=>$qty,'satuan_id'=>$sid];
}
if (count($lines_input) === 0) json_err('Tidak ada baris bahan valid.');

// get konversi
function get_konv($conn, $satuan_id) {
    if (!$satuan_id) return 1.0;
    $st = $conn->prepare("SELECT konversi_to_base FROM satuan WHERE id_satuan = ? LIMIT 1");
    if (!$st) return 1.0;
    $st->bind_param("i", $satuan_id);
    $st->execute();
    $r = $st->get_result()->fetch_assoc();
    $st->close();
    if ($r && isset($r['konversi_to_base']) && floatval($r['konversi_to_base'])>0) return floatval($r['konversi_to_base']);
    return 1.0;
}

// cek harga terakhir
function find_latest_price($conn, $id_bahan) {
    $sql1 = "SELECT price_per_unit, lot_unit_id FROM inventory_lot WHERE id_bahan = ? AND price_per_unit IS NOT NULL AND price_per_unit != '' ORDER BY COALESCE(tanggal_diterima, created_at) DESC LIMIT 1";
    $st1 = $conn->prepare($sql1);
    if ($st1) {
        $st1->bind_param("i", $id_bahan);
        $st1->execute();
        $r1 = $st1->get_result()->fetch_assoc();
        $st1->close();
        if ($r1 && $r1['price_per_unit'] !== null && $r1['price_per_unit'] !== '') return ['price'=>floatval($r1['price_per_unit']),'price_unit_id'=>intval($r1['lot_unit_id'])];
    }
    $sql2 = "SELECT dp.harga_satuan, dp.satuan_id FROM detail_pembelian dp JOIN pembelian_bahan_baku pb ON pb.id_pembelian = dp.id_pembelian WHERE dp.id_bahan = ? ORDER BY pb.tanggal_pembelian DESC, dp.id_detail_pembelian DESC LIMIT 1";
    $st2 = $conn->prepare($sql2);
    if ($st2) {
        $st2->bind_param("i", $id_bahan);
        $st2->execute();
        $r2 = $st2->get_result()->fetch_assoc();
        $st2->close();
        if ($r2 && $r2['harga_satuan'] !== null) return ['price'=>floatval($r2['harga_satuan']),'price_unit_id'=>intval($r2['satuan_id'])];
    }
    return ['price'=>null,'price_unit_id'=>null];
}

$total_cost_per_unit = 0.0;
$lines_out = [];

foreach ($lines_input as $ln) {
    $id_bahan = $ln['id_bahan'];
    $qty_per_unit = floatval($ln['qty_per_unit']);
    $satuan_id = intval($ln['satuan_id']);

    $nameB = '(unknown)'; $satuanName = '-';
    $st = $conn->prepare("SELECT nama_bahan, satuan_id_satuan FROM bahan_baku WHERE id_bahan = ? LIMIT 1");
    if ($st) {
        $st->bind_param("i", $id_bahan);
        $st->execute();
        $rr = $st->get_result()->fetch_assoc();
        $st->close();
        if ($rr) { $nameB = $rr['nama_bahan']; $satuanName = $rr['satuan_id_satuan']; }
    }

    if ($satuan_id) {
        $st2 = $conn->prepare("SELECT nama_satuan FROM satuan WHERE id_satuan = ? LIMIT 1");
        if ($st2) {
            $st2->bind_param("i", $satuan_id);
            $st2->execute();
            $r2 = $st2->get_result()->fetch_assoc();
            $st2->close();
            if ($r2) $satuanName = $r2['nama_satuan'];
        }
    }

    $price_info = find_latest_price($conn, $id_bahan);
    $price = $price_info['price'];
    $price_unit_id = $price_info['price_unit_id'];
    $cost_per_unit_line = null;

    if ($price !== null) {
        $bom_konv = get_konv($conn, $satuan_id);
        $price_konv = get_konv($conn, $price_unit_id); 

        $price_per_unit_base = ($price_konv > 0) ? ($price / $price_konv) : $price;
        $qty_per_unit_base = $qty_per_unit * $bom_konv;
        $cost_per_unit_line = $qty_per_unit_base * $price_per_unit_base;
        $total_cost_per_unit += $cost_per_unit_line;
    }

    $lines_out[] = [
        'id_bahan' => $id_bahan,
        'nama_bahan' => $nameB,
        'qty_per_unit' => $qty_per_unit,
        'satuan' => $satuanName,
        'price' => $price !== null ? $price : null,
        'price_unit_id' => $price_unit_id,
        'cost_per_unit_line' => $cost_per_unit_line
    ];
}

$total_cost_per_batch = $total_cost_per_unit * floatval($jumlah_per_batch);

json_ok([
    'jumlah_per_batch' => $jumlah_per_batch,
    'total_cost_per_unit' => round($total_cost_per_unit, 2),
    'total_cost_per_batch' => round($total_cost_per_batch, 2),
    'lines' => array_map(function($l){ 
        if ($l['price'] !== null) $l['price'] = round($l['price'], 2);
        if ($l['cost_per_unit_line'] !== null) $l['cost_per_unit_line'] = round($l['cost_per_unit_line'], 2);
        return $l;
    }, $lines_out)
]);
