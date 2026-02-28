<?php
function getMaxMinutPerDay($conn) {
    $q = mysqli_query($conn, "SELECT max_menit_per_hari FROM produksi_setting WHERE id = 1");
    if ($q && $row = mysqli_fetch_assoc($q)) {
        return (int)$row['max_menit_per_hari'];
    }
    return 480; 
}

function getTotalMinutUsed($conn, $tanggal) {
    $tgl = date('Y-m-d', strtotime($tanggal));
    
    $stmt = mysqli_prepare($conn, "
        SELECT COALESCE(SUM(estimasi_waktu_menit), 0) AS total_menit
        FROM batch_production
        WHERE DATE(tanggal_mulai) = ?
          AND status_batch IN ('Dijadwalkan','Sedang Diproduksi')
    ");
    mysqli_stmt_bind_param($stmt, 's', $tgl);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    
    return (int)$row['total_menit'];
}

function checkKapasitasProduksi($conn, $tanggal, $estimasi_baru) {
    $maxMenit = getMaxMinutPerDay($conn);
    $usedMenit = getTotalMinutUsed($conn, $tanggal);
    $sisaMenit = $maxMenit - $usedMenit;
    
    return [
        'max_menit' => $maxMenit,
        'used_menit' => $usedMenit,
        'sisa_menit' => $sisaMenit,
        'estimasi_baru' => (int)$estimasi_baru,
        'cukup' => ($sisaMenit >= $estimasi_baru),
        'persentase_used' => $maxMenit > 0 ? round(($usedMenit / $maxMenit) * 100, 1) : 0
    ];
}

function formatMinutToJam($menit) {
    $jam = floor($menit / 60);
    $sisa = $menit % 60;
    if ($sisa > 0) {
        return "{$jam} jam {$sisa} menit";
    }
    return "{$jam} jam";
}