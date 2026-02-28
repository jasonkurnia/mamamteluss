<?php
header('Content-Type: application/json; charset=utf-8');
include 'database.php';

function json_err($msg, $extra = []) { echo json_encode(array_merge(['status'=>'error','message'=>$msg], $extra)); exit; }
function json_ok($data = []) { echo json_encode(array_merge(['status'=>'ok'], $data)); exit; }

$raw = file_get_contents('php://input');
if (!$raw) json_err('No input');
$body = json_decode($raw, true);
if (!is_array($body)) json_err('Invalid JSON input');

$id_bom = isset($body['id_bom']) ? intval($body['id_bom']) : 0;
if ($id_bom <= 0) json_err('id_bom invalid');


// Ambil bom (jumlah_per_batch, estimasi_waktu_menit)
$st = $conn->prepare("SELECT id_bom, id_produk, jumlah_per_batch, estimasi_waktu_menit FROM bom WHERE id_bom = ? LIMIT 1");
if (!$st) json_err('DB prepare error (bom): ' . $conn->error);
$st->bind_param("i", $id_bom);
$st->execute();
$rb = $st->get_result()->fetch_assoc();
$st->close();
if (!$rb) json_err('BoM tidak ditemukan');

// Ambil bom_detail
$st2 = $conn->prepare("SELECT bd.id_detail, bd.id_bahan, bd.qty AS qty_per_unit, bd.satuan_id
                       FROM bom_detail bd
                       WHERE bd.id_bom = ?
                       ORDER BY bd.id_detail ASC");
if (!$st2) json_err('DB prepare error (bom_detail): ' . $conn->error);
$st2->bind_param("i", $id_bom);
$st2->execute();
$res = $st2->get_result();
$lines = [];
while ($r = $res->fetch_assoc()) {
    $lines[] = [
        'id_detail' => intval($r['id_detail'] ?? 0),
        'id_bahan' => intval($r['id_bahan'] ?? 0),
        'qty_per_unit' => floatval($r['qty_per_unit'] ?? 0),
        'satuan_id' => intval($r['satuan_id'] ?? 0)
    ];
}
$st2->close();

json_ok([
    'id_bom' => intval($rb['id_bom']),
    'id_produk' => intval($rb['id_produk']),
    'jumlah_per_batch' => floatval($rb['jumlah_per_batch']),
    'estimasi_waktu_menit' => isset($rb['estimasi_waktu_menit']) ? intval($rb['estimasi_waktu_menit']) : null,
    'lines' => $lines
]);
