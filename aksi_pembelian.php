<?php
header('Content-Type: application/json; charset=utf-8');
include 'database.php';

function json_err($msg, $extra = []) {
    $r = array_merge(['status'=>'error','message'=>$msg], $extra);
    echo json_encode($r); exit;
}
function json_ok($msg, $extra = []) {
    $r = array_merge(['status'=>'ok','message'=>$msg], $extra);
    echo json_encode($r); exit;
}

$act = $_GET['act'] ?? null;
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if (!$act || !$id) json_err('Parameter tidak lengkap. (act / id)');

try {
    if ($act === 'bayar') {
        // upload bukti dan ubah status Pending -> Dalam Pengiriman
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_err('Metode harus POST.');
        if (!isset($_FILES['bukti'])) json_err('File bukti harus diunggah.');

        $file = $_FILES['bukti'];
        if ($file['error'] !== UPLOAD_ERR_OK) json_err('Upload error code: ' . $file['error']);

        $allowed = ['image/jpeg','image/png','image/webp'];
        if (!in_array($file['type'], $allowed)) json_err('Tipe file tidak didukung. Gunakan JPG/PNG/WEBP.');

        $maxBytes = 5 * 1024 * 1024;
        if ($file['size'] > $maxBytes) json_err('Ukuran file maksimal 5MB.');

        $uploadDir = __DIR__ . '/uploads/payments/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

        $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
        $filename = time() . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $dest = $uploadDir . $filename;
        if (!move_uploaded_file($file['tmp_name'], $dest)) json_err('Gagal menyimpan file.');

        $relPath = 'uploads/payments/' . $filename;
        $catatan = trim($_POST['catatan'] ?? '');

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare(
                "UPDATE pembelian_bahan_baku 
                 SET bukti_transfer = ?, status_pembelian = 'Dalam Pengiriman', catatan_admin = ?
                 WHERE id_pembelian = ? AND status_pembelian = 'Pending Pembayaran'"
            );
            if (!$stmt) throw new Exception('Prepare failed: ' . $conn->error);
            $stmt->bind_param("ssi", $relPath, $catatan, $id);
            $stmt->execute();
            $affected = $stmt->affected_rows;
            $stmt->close();

            if ($affected <= 0) {
                $conn->rollback();
                if (file_exists($dest)) @unlink($dest);
                json_err('Pembelian tidak ditemukan atau sudah diproses.');
            }

            $conn->commit();
            json_ok('Bukti berhasil diunggah dan status diubah menjadi Dalam Pengiriman', ['bukti'=>$relPath, 'new_status'=>'Dalam Pengiriman']);
        } catch (Exception $e) {
            $conn->rollback();
            if (file_exists($dest)) @unlink($dest);
            json_err('Gagal memproses data: ' . $e->getMessage());
        }
        exit;
    }

    if ($act === 'tiba') {
        // ubah status -> Dalam Pengecekkan
        $stmt = $conn->prepare(
            "UPDATE pembelian_bahan_baku 
             SET status_pembelian = 'Dalam Pengecekkan' 
             WHERE id_pembelian = ? AND status_pembelian = 'Dalam Pengiriman'"
        );
        if (!$stmt) json_err('Prepare failed: ' . $conn->error);
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();

        if ($affected > 0) {
            $redirect = "tambahbarang.php?id=" . urlencode($id);
            json_ok('Status diubah menjadi Dalam Pengecekkan. Silakan lakukan pemeriksaan barang.', ['new_status'=>'Dalam Pengecekkan', 'redirect'=>$redirect]);
        } else {
            json_err('Tidak dapat mengubah status (mungkin bukan "Dalam Pengiriman").');
        }
        exit;
    }

    if ($act === 'selesai') {
        $conn->begin_transaction();
        try {
            $stmtChk = $conn->prepare("SELECT status_pembelian FROM pembelian_bahan_baku WHERE id_pembelian = ? FOR UPDATE");
            if (!$stmtChk) throw new Exception('Prepare failed: ' . $conn->error);
            $stmtChk->bind_param("i", $id);
            $stmtChk->execute();
            $resChk = $stmtChk->get_result();
            $rowChk = $resChk->fetch_assoc();
            $stmtChk->close();
            if (!$rowChk) throw new Exception('Pembelian tidak ditemukan.');
            if (trim($rowChk['status_pembelian']) !== 'Dalam Pengecekkan') {
                throw new Exception('Status pembelian bukan "Dalam Pengecekkan".');
            }

            $sql = "SELECT pd.id_bahan, MIN(pd.tanggal_kadaluarsa) AS earliest_kadaluarsa
                    FROM penerimaan_detail pd
                    JOIN penerimaan p ON p.id_penerimaan = pd.id_penerimaan
                    WHERE p.pembelian_id = ? AND pd.tanggal_kadaluarsa IS NOT NULL
                    GROUP BY pd.id_bahan";
            $stmt = $conn->prepare($sql);
            if (!$stmt) throw new Exception('Prepare failed: ' . $conn->error);
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $res = $stmt->get_result();

            $updBahan = $conn->prepare("UPDATE bahan_baku SET tanggal_kadaluarsa = ? WHERE id_bahan = ?");
            if (!$updBahan) throw new Exception('Prepare failed (updBahan): ' . $conn->error);

            while ($r = $res->fetch_assoc()) {
                $id_bahan = intval($r['id_bahan']);
                $kadaluarsa = $r['earliest_kadaluarsa'];
                if ($kadaluarsa && $kadaluarsa !== '0000-00-00') {
                    $updBahan->bind_param("si", $kadaluarsa, $id_bahan);
                    if (!$updBahan->execute()) throw new Exception("Gagal update tanggal_kadaluarsa bahan_id $id_bahan: " . $updBahan->error);
                }
            }
            $stmt->close();
            $updBahan->close();

            // ubah status pembelian -> Selesai
            $stmt2 = $conn->prepare("UPDATE pembelian_bahan_baku SET status_pembelian = 'Selesai' WHERE id_pembelian = ? AND status_pembelian = 'Dalam Pengecekkan'");
            if (!$stmt2) throw new Exception('Prepare failed: ' . $conn->error);
            $stmt2->bind_param("i", $id);
            $stmt2->execute();
            $affected2 = $stmt2->affected_rows;
            $stmt2->close();

            if ($affected2 <= 0) throw new Exception('Gagal mengubah status menjadi Selesai.');

            $conn->commit();
            json_ok('Status diubah menjadi Selesai dan tanggal kadaluarsa bahan telah diperbarui (jika tersedia).', ['new_status'=>'Selesai']);
        } catch (Exception $e) {
            $conn->rollback();
            json_err('Gagal menandai selesai: ' . $e->getMessage());
        }
        exit;
    }

    if ($act === 'hapus') {
        $conn->begin_transaction();
        try {
            // Hapus detail_pembelian
            $stmt = $conn->prepare("DELETE FROM detail_pembelian WHERE id_pembelian = ?");
            if (!$stmt) throw new Exception('Prepare failed: ' . $conn->error);
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->close();

            // Hapus inventory_lot yang terkait id_pembelian
            $stmtLot = $conn->prepare("DELETE FROM inventory_lot WHERE id_pembelian = ?");
            if ($stmtLot) { $stmtLot->bind_param("i", $id); $stmtLot->execute(); $stmtLot->close(); }

            // Hapus penerimaan & penerimaan_detail terkait
            $stmtP = $conn->prepare("DELETE p FROM penerimaan p WHERE p.pembelian_id = ?");
            if ($stmtP) { $stmtP->bind_param("i", $id); $stmtP->execute(); $stmtP->close(); }

            // Hapus master
            $stmt2 = $conn->prepare("DELETE FROM pembelian_bahan_baku WHERE id_pembelian = ?");
            if (!$stmt2) throw new Exception('Prepare failed: ' . $conn->error);
            $stmt2->bind_param("i", $id);
            $stmt2->execute();
            $aff = $stmt2->affected_rows;
            $stmt2->close();

            $conn->commit();
            json_ok('Pembelian dihapus', ['deleted' => $aff > 0]);
        } catch (Exception $e) {
            $conn->rollback();
            json_err('Error hapus: ' . $e->getMessage());
        }
        exit;
    }

    json_err('Aksi tidak dikenali.');
} catch (Exception $e) {
    json_err('Unhandled error: ' . $e->getMessage());
}
