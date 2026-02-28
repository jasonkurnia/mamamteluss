<?php
header('Content-Type: application/json; charset=utf-8');
include 'database.php';

$id_supplier = isset($_GET['id_supplier']) ? intval($_GET['id_supplier']) : 0;
if ($id_supplier <= 0) {
    echo json_encode(['status'=>'error','message'=>'missing supplier']);
    exit;
}

$stmt = $conn->prepare("SELECT id_bahan, nama_bahan FROM bahan_baku WHERE supplier_id_supplier = ? ORDER BY nama_bahan ASC");
$stmt->bind_param("i", $id_supplier);
$stmt->execute();
$res = $stmt->get_result();
$list = [];
while ($row = $res->fetch_assoc()) {
    $list[] = $row;
}
$stmt->close();

echo json_encode(['status'=>'ok','data'=>$list]);
exit;
