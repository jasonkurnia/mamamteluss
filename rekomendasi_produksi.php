<?php
$windowProduk = 5;

// Ambil 5 hari terakhir (termasuk hari ini)
$datesMA = [];
for ($i = $windowProduk - 1; $i >= 0; $i--) {
    $datesMA[] = date('Y-m-d', strtotime("-$i days"));
}

// Ambil semua produk
$resProduk = mysqli_query(
    $conn,
    "SELECT id_produk, nama_produk, stok_jadi FROM produk"
);

$recommendations = [];

while ($p = mysqli_fetch_assoc($resProduk)) {
    $pid  = (int)$p['id_produk'];
    $nama = $p['nama_produk'];
    $stok = (int)$p['stok_jadi'];

    $qtyPerDay = [];

    foreach ($datesMA as $d) {
        $q = mysqli_query($conn, "
            SELECT COALESCE(SUM(dp.jumlah),0) AS total
            FROM pesanan ps
            JOIN detail_pesanan dp ON dp.id_pesanan = ps.id_pesanan
            JOIN pembayaran pb ON pb.pesanan_id = ps.id_pesanan
            WHERE pb.status_pembayaran = 'lunas'
              AND dp.id_produk = $pid
              AND DATE(ps.tanggal_pesan) = '$d'
        ");
        $r = mysqli_fetch_assoc($q);
        $qtyPerDay[] = (int)$r['total'];
    }

    $avg = array_sum($qtyPerDay) / $windowProduk;

    if ($avg > $stok) {
        $recommendations[] = [
            'id_produk' => $pid,
            'nama'      => $nama,
            'avg'       => round($avg, 2),
            'stok'      => $stok,
            'kurang'    => ceil($avg - $stok)
        ];
    }
}