<?php
session_start();
include 'database.php';
include 'check_kapasitas_produksi.php'; 

if (!isset($_SESSION['id_user']) || $_SESSION['id_role'] != 1) {
    header("Location: index.php"); 
    exit;
}

$id_bom       = intval($_POST['id_bom']);
$kode_batch   = trim($_POST['kode_batch']);
$qty          = intval($_POST['qty_produksi']);
$keterangan   = trim($_POST['keterangan'] ?? '');
$pesanan_id   = intval($_POST['pesanan_id'] ?? 0);


date_default_timezone_set('Asia/Jakarta');


$tanggal_mulai = date('Y-m-d H:i:s');

$conn->begin_transaction();

try {
    $q = $conn->query("SELECT id_produk, estimasi_waktu_menit FROM bom WHERE id_bom=$id_bom");
    $bom = $q->fetch_assoc();
    
    if (!$bom) {
        throw new Exception("BOM tidak ditemukan.");
    }
    
    $estimasi_waktu = (int)$bom['estimasi_waktu_menit'];
    

    $kapasitas = checkKapasitasProduksi($conn, $tanggal_mulai, $estimasi_waktu);
    
    if (!$kapasitas['cukup']) {
        $msg = "⚠️ KAPASITAS PRODUKSI TIDAK CUKUP!\n\n";
        $msg .= "📊 Detail Kapasitas Hari Ini:\n";
        $msg .= "• Kapasitas maksimal: " . formatMinutToJam($kapasitas['max_menit']) . "\n";
        $msg .= "• Sudah digunakan: " . formatMinutToJam($kapasitas['used_menit']) . " ({$kapasitas['persentase_used']}%)\n";
        $msg .= "• Sisa kapasitas: " . formatMinutToJam($kapasitas['sisa_menit']) . "\n";
        $msg .= "• Batch ini butuh: " . formatMinutToJam($estimasi_waktu) . "\n\n";
        $msg .= "❌ Kurang: " . formatMinutToJam($estimasi_waktu - $kapasitas['sisa_menit']) . "\n\n";
        $msg .= "💡 Solusi:\n";
        $msg .= "1. Jadwalkan untuk besok menggunakan 'Rencanakan Batch'\n";
        $msg .= "2. Atau batalkan batch lain yang sudah dijadwalkan";
        
        throw new Exception($msg);
    }
    
    $qDetail = $conn->query("
        SELECT id_bahan, qty as qty_per_unit 
        FROM bom_detail 
        WHERE id_bom = $id_bom
    ");
    
    $bahanList = [];
    while ($bd = $qDetail->fetch_assoc()) {
        $bahanList[] = [
            'id_bahan' => (int)$bd['id_bahan'],
            'qty_needed' => (float)$bd['qty_per_unit'] * $qty
        ];
    }
    

    $shortages = [];
    foreach ($bahanList as $bahan) {
        $id_bahan = $bahan['id_bahan'];
        $qty_needed = $bahan['qty_needed'];
        
  
        $qBahan = $conn->query("SELECT nama_bahan FROM bahan_baku WHERE id_bahan = $id_bahan");
        $bahanData = $qBahan->fetch_assoc();
        
        if (!$bahanData) continue;
        
 
        $qTotalStok = $conn->query("
            SELECT COALESCE(SUM(qty_base), 0) as total_stok 
            FROM inventory_lot 
            WHERE id_bahan = $id_bahan AND qty_base > 0
        ");
        $totalStokData = $qTotalStok->fetch_assoc();
        $stok_tersedia = (float)$totalStokData['total_stok'];
        
        if ($stok_tersedia < $qty_needed) {
            $shortages[] = [
                'nama' => $bahanData['nama_bahan'],
                'butuh' => $qty_needed,
                'tersedia' => $stok_tersedia,
                'kurang' => $qty_needed - $stok_tersedia
            ];
        }
    }
    
    if (!empty($shortages)) {
        $msg = "❌ Stok bahan baku tidak cukup:\n\n";
        foreach ($shortages as $s) {
            $msg .= "• {$s['nama']}:\n";
            $msg .= "  - Dibutuhkan: {$s['butuh']}\n";
            $msg .= "  - Tersedia: {$s['tersedia']}\n";
            $msg .= "  - Kurang: {$s['kurang']}\n\n";
        }
        throw new Exception($msg);
    }
    
 
    $stmt = $conn->prepare("
        INSERT INTO batch_production
        (kode_batch, tanggal_mulai, status_batch, estimasi_waktu_menit, keterangan, pesanan_id)
        VALUES (?, ?, 'Sedang Diproduksi', ?, ?, ?)
    ");
    
    $stmt->bind_param("ssisi", 
        $kode_batch, 
        $tanggal_mulai, 
        $estimasi_waktu, 
        $keterangan,
        $pesanan_id
    );
    
    $stmt->execute();
    $batchId = $stmt->insert_id;
    

    $stmt2 = $conn->prepare("
        INSERT INTO detail_batch_produk
        (id_batch_production, id_produk, qty_produksi)
        VALUES (?, ?, ?)
    ");
    $stmt2->bind_param("iii", $batchId, $bom['id_produk'], $qty);
    $stmt2->execute();
    
    // KURANGI STOK DARI INVENTORY LOT (FEFO - First Expired First Out)
    foreach ($bahanList as $bahan) {
        $id_bahan = $bahan['id_bahan'];
        $qty_needed = $bahan['qty_needed'];
        
        $qLots = $conn->query("
            SELECT id_lot, qty_base, tanggal_kadaluarsa
            FROM inventory_lot
            WHERE id_bahan = $id_bahan 
            AND qty_base > 0
            ORDER BY tanggal_kadaluarsa ASC, created_at ASC
        ");
        
        $remaining_qty = $qty_needed;
        
        while ($lot = $qLots->fetch_assoc()) {
            if ($remaining_qty <= 0) break;
            
            $lot_id = $lot['id_lot'];
            $lot_qty_base = (float)$lot['qty_base'];
            
            if ($lot_qty_base >= $remaining_qty) {
                $qty_to_deduct = $remaining_qty;
                
                $stmtUpdate = $conn->prepare("
                    UPDATE inventory_lot 
                    SET qty_base = qty_base - ? 
                    WHERE id_lot = ?
                ");
                $stmtUpdate->bind_param("di", $qty_to_deduct, $lot_id);
                $stmtUpdate->execute();
                
                $remaining_qty = 0;
            } else {
                $qty_to_deduct = $lot_qty_base;
                
                $stmtUpdate = $conn->prepare("
                    UPDATE inventory_lot 
                    SET qty_base = 0 
                    WHERE id_lot = ?
                ");
                $stmtUpdate->bind_param("i", $lot_id);
                $stmtUpdate->execute();
                
                $remaining_qty -= $qty_to_deduct;
            }
        }
        
        // Update stok di tabel bahan_baku 
        $stmtUpdateBahan = $conn->prepare("
            UPDATE bahan_baku 
            SET stok = stok - ? 
            WHERE id_bahan = ?
        ");
        $stmtUpdateBahan->bind_param("di", $qty_needed, $id_bahan);
        $stmtUpdateBahan->execute();
    }
    
    $conn->commit();
    
    $_SESSION['flash_message'] = "✓ Batch produksi berhasil dimulai! Kapasitas terpakai: {$kapasitas['persentase_used']}%";
    $_SESSION['flash_type'] = 'success';
    
    header("Location: indexbatch.php");
    exit;

} catch(Exception $e) {
    $conn->rollback();
    
    $_SESSION['flash_message'] = $e->getMessage();
    $_SESSION['flash_type'] = 'danger';
    
    header("Location: batch_create.php?id_bom=$id_bom");
    exit;
}