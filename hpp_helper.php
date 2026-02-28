<?php
/**
 * Hitung biaya bahan baku dari BoM untuk satu batch
 * @param mysqli $conn
 * @param int $id_bom
 * @return float Total biaya bahan baku
 */
function hitungBiayaBahanBaku($conn, $id_bom) {
    // Ambil detail BOM
    $stmt = $conn->prepare("
        SELECT 
            bd.id_bahan,
            bd.qty,
            bd.satuan_id,
            b.jumlah_per_batch
        FROM bom_detail bd
        JOIN bom b ON b.id_bom = bd.id_bom
        WHERE bd.id_bom = ?
    ");
    $stmt->bind_param("i", $id_bom);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $total_biaya = 0.0;
    
    while ($row = $result->fetch_assoc()) {
        $id_bahan = (int)$row['id_bahan'];
        $qty = (float)$row['qty'];
        $satuan_id = (int)$row['satuan_id'];
        
        // Cari harga bahan (dari inventory_lot atau detail_pembelian)
        $harga_info = findLatestPrice($conn, $id_bahan);
        
        if ($harga_info['price'] !== null) {
            $price = $harga_info['price'];
            $price_unit_id = $harga_info['price_unit_id'];
            
            // Konversi satuan jika berbeda
            $bom_konv = getKonversiSatuan($conn, $satuan_id);
            $price_konv = getKonversiSatuan($conn, $price_unit_id);
            
            $price_per_unit_base = ($price_konv > 0) ? ($price / $price_konv) : $price;
            $qty_base = $qty * $bom_konv;
            
            $biaya_bahan = $qty_base * $price_per_unit_base;
            $total_biaya += $biaya_bahan;
        }
    }
    
    $stmt->close();
    return $total_biaya;
}

/** Cari harga terakhir bahan baku */
function findLatestPrice($conn, $id_bahan) {
    // Cek inventory_lot dulu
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
        if ($r1 && $r1['price_per_unit'] !== null) {
            return [
                'price' => (float)$r1['price_per_unit'],
                'price_unit_id' => (int)$r1['lot_unit_id']
            ];
        }
    }
    
    // Kalau tidak ada, cek detail_pembelian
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
            return [
                'price' => (float)$r2['harga_satuan'],
                'price_unit_id' => (int)$r2['satuan_id']
            ];
        }
    }
    
    return ['price' => null, 'price_unit_id' => null];
}

/** Get konversi satuan ke base */
function getKonversiSatuan($conn, $satuan_id) {
    if (!$satuan_id) return 1.0;
    
    $st = $conn->prepare("SELECT konversi_to_base FROM satuan WHERE id_satuan = ? LIMIT 1");
    if (!$st) return 1.0;
    
    $st->bind_param("i", $satuan_id);
    $st->execute();
    $r = $st->get_result()->fetch_assoc();
    $st->close();
    
    if ($r && isset($r['konversi_to_base']) && (float)$r['konversi_to_base'] > 0) {
        return (float)$r['konversi_to_base'];
    }
    return 1.0;
}

/**
 * Hitung HPP per batch production
 * @param mysqli $conn
 * @param int $id_batch_production
 * @return array ['hpp_per_unit', 'total_biaya', 'qty_produksi', 'biaya_bahan', 'biaya_operasional']
 */
function hitungHPPBatch($conn, $id_batch_production) {
    // Ambil data batch & produksi
    $stmt = $conn->prepare("
        SELECT 
            dbp.id_produk,
            dbp.qty_produksi,
            dbp.biaya_per_produk,
            p.biaya_operasional,
            p.total_biaya_produksi,
            pr.id_bom
        FROM batch_production bp
        JOIN detail_batch_produk dbp ON dbp.id_batch_production = bp.id_batch_production
        LEFT JOIN produksi p ON p.batch_production_id = bp.id_batch_production
        LEFT JOIN produk pr ON pr.id_produk = dbp.id_produk
        WHERE bp.id_batch_production = ?
        LIMIT 1
    ");
    $stmt->bind_param("i", $id_batch_production);
    $stmt->execute();
    $data = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    
    if (!$data) {
        return null;
    }
    
    $qty_produksi = (int)$data['qty_produksi'];
    $biaya_operasional = (float)($data['biaya_operasional'] ?? 0);
    $id_bom = (int)($data['id_bom'] ?? 0);
    
    // Hitung biaya bahan baku dari BoM
    $biaya_bahan = 0.0;
    if ($id_bom > 0) {
        $biaya_bahan = hitungBiayaBahanBaku($conn, $id_bom);
    } else {
        // Fallback: gunakan biaya_per_produk jika ada
        $biaya_bahan = (float)($data['biaya_per_produk'] ?? 0);
    }
    
    // Total biaya produksi
    $total_biaya = $biaya_bahan + $biaya_operasional;
    
    // HPP per unit
    $hpp_per_unit = $qty_produksi > 0 ? ($total_biaya / $qty_produksi) : 0;
    
    return [
        'hpp_per_unit' => round($hpp_per_unit, 2),
        'total_biaya' => round($total_biaya, 2),
        'qty_produksi' => $qty_produksi,
        'biaya_bahan' => round($biaya_bahan, 2),
        'biaya_operasional' => round($biaya_operasional, 2)
    ];
}

/**
 * Hitung HPP per produk dalam periode tertentu
 * @param mysqli $conn
 * @param int $id_produk (0 = semua produk)
 * @param string $start_date
 * @param string $end_date
 * @return array Data HPP per produk
 */
function getHPPProduk($conn, $id_produk, $start_date, $end_date) {
    $where = ["bp.status_batch = 'Selesai'"];
    $where[] = "DATE(bp.tanggal_selesai) BETWEEN ? AND ?";
    
    if ($id_produk > 0) {
        $where[] = "dbp.id_produk = " . (int)$id_produk;
    }
    
    $whereSQL = implode(' AND ', $where);
    
    $stmt = $conn->prepare("
        SELECT 
            pr.id_produk,
            pr.nama_produk,
            pr.harga AS harga_jual,
            SUM(dbp.qty_produksi) AS total_qty_produksi,
            SUM(p.total_biaya_produksi) AS total_biaya_produksi,
            SUM(p.biaya_operasional) AS total_biaya_operasional,
            COUNT(DISTINCT bp.id_batch_production) AS jumlah_batch
        FROM batch_production bp
        JOIN detail_batch_produk dbp ON dbp.id_batch_production = bp.id_batch_production
        JOIN produk pr ON pr.id_produk = dbp.id_produk
        LEFT JOIN produksi p ON p.batch_production_id = bp.id_batch_production
        WHERE $whereSQL
        GROUP BY pr.id_produk, pr.nama_produk, pr.harga
        ORDER BY pr.nama_produk ASC
    ");
    
    $stmt->bind_param("ss", $start_date, $end_date);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $hppData = [];
    while ($row = $result->fetch_assoc()) {
        $total_qty = (int)$row['total_qty_produksi'];
        $total_biaya = (float)$row['total_biaya_produksi'];
        $harga_jual = (float)$row['harga_jual'];
        
        $hpp_per_unit = $total_qty > 0 ? ($total_biaya / $total_qty) : 0;
        $margin = $harga_jual - $hpp_per_unit;
        $margin_persen = $harga_jual > 0 ? (($margin / $harga_jual) * 100) : 0;
        
        $hppData[] = [
            'id_produk' => (int)$row['id_produk'],
            'nama_produk' => $row['nama_produk'],
            'total_qty_produksi' => $total_qty,
            'total_biaya_produksi' => round($total_biaya, 2),
            'hpp_per_unit' => round($hpp_per_unit, 2),
            'harga_jual' => $harga_jual,
            'margin' => round($margin, 2),
            'margin_persen' => round($margin_persen, 1),
            'jumlah_batch' => (int)$row['jumlah_batch'],
            'biaya_operasional' => round((float)$row['total_biaya_operasional'], 2)
        ];
    }
    
    $stmt->close();
    return $hppData;
}

// Hitung HPP per batch dalam periode tertentu
function getHPPPerBatch($conn, $id_produk, $start_date, $end_date) {
    $where = ["bp.status_batch = 'Selesai'"];
    $where[] = "DATE(bp.tanggal_selesai) BETWEEN ? AND ?";
    
    if ($id_produk > 0) {
        $where[] = "dbp.id_produk = " . (int)$id_produk;
    }
    
    $whereSQL = implode(' AND ', $where);
    
    $stmt = $conn->prepare("
        SELECT 
            bp.id_batch_production,
            bp.kode_batch,
            bp.tanggal_selesai,
            pr.nama_produk,
            dbp.qty_produksi,
            p.total_biaya_produksi,
            p.biaya_operasional
        FROM batch_production bp
        JOIN detail_batch_produk dbp ON dbp.id_batch_production = bp.id_batch_production
        JOIN produk pr ON pr.id_produk = dbp.id_produk
        LEFT JOIN produksi p ON p.batch_production_id = bp.id_batch_production
        WHERE $whereSQL
        ORDER BY bp.tanggal_selesai DESC
    ");
    
    $stmt->bind_param("ss", $start_date, $end_date);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $batchData = [];
    while ($row = $result->fetch_assoc()) {
        $qty = (int)$row['qty_produksi'];
        $total_biaya = (float)($row['total_biaya_produksi'] ?? 0);
        $hpp = $qty > 0 ? ($total_biaya / $qty) : 0;
        
        $batchData[] = [
            'kode_batch' => $row['kode_batch'],
            'nama_produk' => $row['nama_produk'],
            'tanggal_selesai' => $row['tanggal_selesai'],
            'qty_produksi' => $qty,
            'total_biaya' => round($total_biaya, 2),
            'hpp_per_unit' => round($hpp, 2),
            'biaya_operasional' => round((float)($row['biaya_operasional'] ?? 0), 2)
        ];
    }
    
    $stmt->close();
    return $batchData;
}

// Hitung laba kotor dari penjualan vs HPP

function hitungLabaKotor($conn, $id_produk, $start_date, $end_date) {
    // Ambil penjualan
    $where = [];
    $where[] = "pay.status_pembayaran = 'lunas'";
    $where[] = "p.status_pesanan IN ('diproses','dikirim')";
    $where[] = "DATE(p.tanggal_pesan) BETWEEN ? AND ?";
    
    if ($id_produk > 0) {
        $where[] = "dp.id_produk = " . (int)$id_produk;
    }
    
    $whereSQL = implode(' AND ', $where);
    
    $stmt = $conn->prepare("
        SELECT 
            pr.id_produk,
            pr.nama_produk,
            SUM(dp.jumlah) AS qty_terjual,
            SUM(dp.subtotal) AS total_penjualan
        FROM pesanan p
        JOIN detail_pesanan dp ON dp.id_pesanan = p.id_pesanan
        JOIN produk pr ON pr.id_produk = dp.id_produk
        LEFT JOIN pembayaran pay ON pay.pesanan_id = p.id_pesanan
        WHERE $whereSQL
        GROUP BY pr.id_produk, pr.nama_produk
    ");
    
    $stmt->bind_param("ss", $start_date, $end_date);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $labaData = [];
    while ($row = $result->fetch_assoc()) {
        $id_prod = (int)$row['id_produk'];
        $qty_terjual = (int)$row['qty_terjual'];
        $total_penjualan = (float)$row['total_penjualan'];
        
        // Ambil HPP produk ini
        $hppInfo = getHPPProduk($conn, $id_prod, $start_date, $end_date);
        $hpp_per_unit = !empty($hppInfo) ? $hppInfo[0]['hpp_per_unit'] : 0;
        
        $hpp_total = $hpp_per_unit * $qty_terjual;
        $laba_kotor = $total_penjualan - $hpp_total;
        $margin_persen = $total_penjualan > 0 ? (($laba_kotor / $total_penjualan) * 100) : 0;
        
        $labaData[] = [
            'nama_produk' => $row['nama_produk'],
            'qty_terjual' => $qty_terjual,
            'total_penjualan' => round($total_penjualan, 2),
            'hpp_per_unit' => round($hpp_per_unit, 2),
            'hpp_total' => round($hpp_total, 2),
            'laba_kotor' => round($laba_kotor, 2),
            'margin_persen' => round($margin_persen, 1)
        ];
    }
    
    $stmt->close();
    return $labaData;
}