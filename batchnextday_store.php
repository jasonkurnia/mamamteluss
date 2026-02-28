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

$besok = date('Y-m-d', strtotime('tomorrow')) . ' 00:00:00';

$conn->begin_transaction();

try {
    $q = $conn->query("SELECT id_produk, estimasi_waktu_menit FROM bom WHERE id_bom=$id_bom");
    $bom = $q->fetch_assoc();
    
    if (!$bom) {
        throw new Exception("BOM tidak ditemukan.");
    }
    
    $estimasi_waktu = (int)$bom['estimasi_waktu_menit'];
    
    $kapasitas = checkKapasitasProduksi($conn, $besok, $estimasi_waktu);
    
    if (!$kapasitas['cukup']) {
        $tgl_besok = date('d F Y', strtotime($besok));
        
        $msg = "⚠️ KAPASITAS PRODUKSI BESOK TIDAK CUKUP!\n\n";
        $msg .= "📅 Tanggal: {$tgl_besok}\n\n";
        $msg .= "📊 Detail Kapasitas:\n";
        $msg .= "• Kapasitas maksimal: " . formatMinutToJam($kapasitas['max_menit']) . "\n";
        $msg .= "• Sudah dijadwalkan: " . formatMinutToJam($kapasitas['used_menit']) . " ({$kapasitas['persentase_used']}%)\n";
        $msg .= "• Sisa kapasitas: " . formatMinutToJam($kapasitas['sisa_menit']) . "\n";
        $msg .= "• Batch ini butuh: " . formatMinutToJam($estimasi_waktu) . "\n\n";
        $msg .= "❌ Kurang: " . formatMinutToJam($estimasi_waktu - $kapasitas['sisa_menit']) . "\n\n";
        $msg .= "💡 Solusi:\n";
        $msg .= "1. Jadwalkan untuk hari lain\n";
        $msg .= "2. Atau batalkan batch lain yang sudah dijadwalkan untuk besok";
        
        throw new Exception($msg);
    }
    
    $stmt = $conn->prepare("
        INSERT INTO batch_production
        (kode_batch, tanggal_mulai, status_batch, estimasi_waktu_menit, keterangan, pesanan_id)
        VALUES (?, ?, 'Dijadwalkan', ?, ?, ?)
    ");
    
    $stmt->bind_param("ssisi", 
        $kode_batch, 
        $besok, 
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
    
    $conn->commit();
    
    $tgl_besok = date('d F Y', strtotime($besok));
    $_SESSION['flash_message'] = "✓ Batch berhasil dijadwalkan untuk {$tgl_besok}! Kapasitas besok: {$kapasitas['persentase_used']}%";
    $_SESSION['flash_type'] = 'success';
    
    header("Location: indexbatch.php");
    exit;

} catch(Exception $e) {
    $conn->rollback();
    
    $_SESSION['flash_message'] = $e->getMessage();
    $_SESSION['flash_type'] = 'danger';
    
    header("Location: batchnextday.php?id_bom=$id_bom");
    exit;
}