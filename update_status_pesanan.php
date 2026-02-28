<?php
session_start();
require_once 'config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$input = json_decode(file_get_contents('php://input'), true);
$id_pesanan = isset($input['id_pesanan']) ? intval($input['id_pesanan']) : 0;
$progress_step = isset($input['progress_step']) ? intval($input['progress_step']) : 0;

if ($id_pesanan == 0 || $progress_step == 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
    exit();
}

$conn->begin_transaction();

try {
    // Step 1: Update from "Menunggu Verifikasi" to "Diproses"
    if ($progress_step == 1) {
        // Update pembayaran status
        $stmt = $conn->prepare("UPDATE pembayaran SET status_pembayaran = 'lunas' WHERE id_pesanan = ?");
        $stmt->bind_param("i", $id_pesanan);
        $stmt->execute();
        
        // Update pesanan status
        $stmt = $conn->prepare("UPDATE pesanan SET status_pesanan = 'diproses', progress_start = NOW() WHERE id_pesanan = ?");
        $stmt->bind_param("i", $id_pesanan);
        $stmt->execute();
    }
    // Step 2: Update from "Diproduksi" to "Diproses"
    elseif ($progress_step == 2) {
        $stmt = $conn->prepare("UPDATE pesanan SET status_pesanan = 'diproses', progress_start = NOW() WHERE id_pesanan = ?");
        $stmt->bind_param("i", $id_pesanan);
        $stmt->execute();
    }
    // Step 3: Update from "Diproses" to "Dikirim"
    elseif ($progress_step == 3) {
        // Update pesanan status
        $stmt = $conn->prepare("UPDATE pesanan SET status_pesanan = 'dikirim' WHERE id_pesanan = ?");
        $stmt->bind_param("i", $id_pesanan);
        $stmt->execute();
        
        // Update pengiriman status
        $stmt = $conn->prepare("UPDATE pengiriman SET status_pengiriman = 'dikirim', tanggal_kirim = NOW() WHERE id_pesanan = ?");
        $stmt->bind_param("i", $id_pesanan);
        $stmt->execute();
    }
    // Step 4: Update from "Dikirim" to "Selesai"
    elseif ($progress_step == 4) {
        // Update pengiriman status
        $stmt = $conn->prepare("UPDATE pengiriman SET status_pengiriman = 'selesai' WHERE id_pesanan = ?");
        $stmt->bind_param("i", $id_pesanan);
        $stmt->execute();
        
        // Update pesanan status
        $stmt = $conn->prepare("UPDATE pesanan SET status_pesanan = 'selesai', progress_end = NOW() WHERE id_pesanan = ?");
        $stmt->bind_param("i", $id_pesanan);
        $stmt->execute();
    }
    
    $conn->commit();
    echo json_encode(['success' => true, 'message' => 'Status updated successfully']);
    
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

$conn->close();
?>