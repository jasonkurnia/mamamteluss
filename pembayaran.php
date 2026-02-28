<?php
session_start();
include 'database.php';

$rekeningRes = mysqli_query($conn, "SELECT * FROM rekening_toko LIMIT 1");
$rekening = mysqli_fetch_assoc($rekeningRes);

$ongkirRes = mysqli_query($conn, "SELECT * FROM ongkir_setting LIMIT 1");
$ongkirSetting = mysqli_fetch_assoc($ongkirRes);


$ONGKIR_JARAK_AWAL = isset($ongkirSetting['jarak_awal_km'])
    ? (int)$ongkirSetting['jarak_awal_km']
    : 3;

$ONGKIR_BIAYA_AWAL = isset($ongkirSetting['biaya_awal'])
    ? (int)$ongkirSetting['biaya_awal']
    : 10000;

$ONGKIR_PER_KM = isset($ongkirSetting['biaya_per_km'])
    ? (int)$ongkirSetting['biaya_per_km']
    : 2000;



//  FUNGSI BANTU JARAK & ONGKIR  

/** Haversine distance: menghitung jarak (km) antara 2 titik lat/lng */
function haversineDistanceKm($lat1, $lon1, $lat2, $lon2)
{
    $earthRadius = 6371; // km

    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);

    $a = sin($dLat / 2) * sin($dLat / 2) +
         cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
         sin($dLon / 2) * sin($dLon / 2);

    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    $distance = $earthRadius * $c;

    return $distance; // km
}

/** Hitung ongkir dari jarak (km) */
function hitungOngkirDariJarak($jarakKm, $jarakAwal, $biayaAwal, $biayaPerKm)
{
    if ($jarakKm === null || $jarakKm <= 0) {
        return $biayaAwal;
    }

    if ($jarakKm <= $jarakAwal) {
        return $biayaAwal;
    }

    $extraKm = ceil($jarakKm - $jarakAwal);
    return $biayaAwal + ($extraKm * $biayaPerKm);
}


// Wajib login 

if (!isset($_SESSION['id_user'])) {
    header("Location: login.php?return=pembayaran.php");
    exit;
}

$id_user = intval($_SESSION['id_user']);

// Ambil data user
$userRes = mysqli_query($conn, "SELECT * FROM user WHERE id_user = $id_user LIMIT 1");
$user    = mysqli_fetch_assoc($userRes);

// Ambil cart dari session
$cart = isset($_SESSION['cart']) && is_array($_SESSION['cart']) ? $_SESSION['cart'] : [];

// Kalau keranjang kosong, langsung balik
if (empty($cart)) {
    header("Location: cart.php");
    exit;
}

// Hitung total harga produk
$total_produk = 0;
foreach ($cart as $c) {
    $subtotal = isset($c['subtotal'])
        ? (float)$c['subtotal']
        : ((float)$c['harga'] * (int)$c['qty']);
    $total_produk += $subtotal;
}

//  Ambil titik toko (Mamamteluss) 
$tokoLat = null;
$tokoLng = null;
$tokoRes = mysqli_query($conn, "SELECT lat, lng FROM toko LIMIT 1");
if ($tokoRes && mysqli_num_rows($tokoRes) > 0) {
    $tokoRow = mysqli_fetch_assoc($tokoRes);
    $tokoLat = isset($tokoRow['lat']) ? (float)$tokoRow['lat'] : null;
    $tokoLng = isset($tokoRow['lng']) ? (float)$tokoRow['lng'] : null;
}

//  Ambil semua alamat user (untuk dropdown "Pesan Antar") 
$addresses = [];
$defaultAlamatId = 0;
$addrStmt = mysqli_prepare($conn, "SELECT * FROM alamat WHERE user_id = ? ORDER BY is_primary DESC, created_at ASC");
mysqli_stmt_bind_param($addrStmt, 'i', $id_user);
mysqli_stmt_execute($addrStmt);
$addrRes = mysqli_stmt_get_result($addrStmt);
while ($row = mysqli_fetch_assoc($addrRes)) {
    $addresses[] = $row;
}
mysqli_stmt_close($addrStmt);

// Tentukan default alamat (utama dulu, kalau nggak ada pakai yang pertama)
if (!empty($addresses)) {
    $defaultAlamatId = (int)$addresses[0]['id_alamat'];
}

//  SLOT JAM AMBIL (untuk pickup terjadwal) 
date_default_timezone_set('Asia/Jakarta');
$currentTime = date('H:i'); // contoh: "12:34"

$timeSlots = [];
$startHour = 8;   // misal mulai jam 08.00
$endHour   = 21;  // sampai slot terakhir 20:00-21:00

for ($h = $startHour; $h < $endHour; $h++) {
    $start = sprintf('%02d:00', $h);
    $end   = sprintf('%02d:00', $h + 1);
    // hanya slot dengan jam mulai > jam sekarang
    if ($start > $currentTime) {
        $timeSlots[] = "$start-$end";
    }
}

// Hitung ongkir awal untuk tampilan (pakai alamat utama) 
$ongkir = 10000; // default fallback

if (!empty($addresses) && $defaultAlamatId > 0 && $tokoLat !== null && $tokoLng !== null) {
    $alamatDefault = null;
    foreach ($addresses as $a) {
        if ((int)$a['id_alamat'] === $defaultAlamatId) {
            $alamatDefault = $a;
            break;
        }
    }
    if ($alamatDefault && !empty($alamatDefault['lat']) && !empty($alamatDefault['lng'])) {
        $destLat = (float)$alamatDefault['lat'];
        $destLng = (float)$alamatDefault['lng'];
        $jarakDefault = haversineDistanceKm($tokoLat, $tokoLng, $destLat, $destLng);
        $ongkir = hitungOngkirDariJarak(
            $jarakDefault,
            $ONGKIR_JARAK_AWAL,
            $ONGKIR_BIAYA_AWAL,
            $ONGKIR_PER_KM
        );
    }
}

$total_all  = $total_produk + $ongkir;

// Handler submit pesanan 
$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['buat_pesanan'])) {

    // Ambil input form
    $metode_pengiriman_form = $_POST['metode_pengiriman'] ?? 'antar'; // antar / pickup
    $metode_pengiriman_form = ($metode_pengiriman_form === 'pickup') ? 'pickup' : 'antar';

    $alamat_id = isset($_POST['alamat_id']) ? intval($_POST['alamat_id']) : 0;

    $waktu_ambil = $_POST['waktu_ambil'] ?? 'sekarang'; // sekarang / terjadwal
    $jam_ambil   = $_POST['jam_ambil']   ?? '';

    $metode_pembayaran = $_POST['metode_pembayaran'] ?? 'transfer';
    $metode_pembayaran = ($metode_pembayaran === 'COD') ? 'COD' : 'transfer'; // enum('transfer','COD')

    $catatan = trim($_POST['catatan'] ?? '');

    // Tambahkan info jadwal pickup ke catatan (kalau ada)
    if ($metode_pengiriman_form === 'pickup' && $waktu_ambil === 'terjadwal' && $jam_ambil !== '') {
        $extra = "Pickup terjadwal: $jam_ambil";
        $catatan = $catatan === '' ? $extra : ($catatan . " | " . $extra);
    }

    //  Tentukan alamat_tujuan dan metode_pengiriman DB + ongkir 
    $alamat_tujuan       = "Pickup di toko";
    $metode_pengirimanDB = "Diambil"; // enum('Diambil','Dikirim')
    $ongkirOrder         = 0;         // ongkir final di pesanan

    if ($metode_pengiriman_form === 'antar') {
        $metode_pengirimanDB = "Dikirim";

        // Pastikan user punya alamat
        if (empty($addresses)) {
            $error = "Anda belum memiliki alamat pengiriman. Silakan tambah alamat terlebih dahulu.";
        } else {

            // Jika alamat_id tidak dikirim, pakai default
            if ($alamat_id <= 0) {
                $alamat_id = $defaultAlamatId;
            }

            // Cari alamat terpilih di array / DB
            $alamatRow = null;
            foreach ($addresses as $a) {
                if ((int)$a['id_alamat'] === $alamat_id) {
                    $alamatRow = $a;
                    break;
                }
            }

            // Kalau belum ketemu (misalnya dihapus), ambil satu lagi dari DB
            if (!$alamatRow) {
                $stmtAl = mysqli_prepare($conn, "SELECT * FROM alamat WHERE id_alamat = ? AND user_id = ? LIMIT 1");
                mysqli_stmt_bind_param($stmtAl, 'ii', $alamat_id, $id_user);
                mysqli_stmt_execute($stmtAl);
                $rA = mysqli_stmt_get_result($stmtAl);
                $alamatRow = mysqli_fetch_assoc($rA);
                mysqli_stmt_close($stmtAl);
            }

            if ($alamatRow) {
                // Susun string alamat_tujuan
                $parts = [];
                if (!empty($alamatRow['nama_penerima'])) $parts[] = $alamatRow['nama_penerima'];
                if (!empty($alamatRow['jalan']))         $parts[] = $alamatRow['jalan'];
                if (!empty($alamatRow['detail']))        $parts[] = '(' . $alamatRow['detail'] . ')';

                $lokasiParts = [];
                if (!empty($alamatRow['kecamatan'])) $lokasiParts[] = $alamatRow['kecamatan'];
                if (!empty($alamatRow['kota']))      $lokasiParts[] = $alamatRow['kota'];
                if (!empty($alamatRow['provinsi']))  $lokasiParts[] = $alamatRow['provinsi'];
                if (!empty($alamatRow['kode_pos']))  $lokasiParts[] = $alamatRow['kode_pos'];

                if (!empty($lokasiParts)) $parts[] = implode(', ', $lokasiParts);

                $alamat_tujuan = implode("\n", $parts);

                // ===== Hitung ongkir berdasarkan jarak (toko <-> alamat) =====
                if ($tokoLat !== null && $tokoLng !== null && !empty($alamatRow['lat']) && !empty($alamatRow['lng'])) {
                    $destLat  = (float)$alamatRow['lat'];
                    $destLng  = (float)$alamatRow['lng'];
                    $jarakKm  = haversineDistanceKm($tokoLat, $tokoLng, $destLat, $destLng);
                    $ongkirOrder = hitungOngkirDariJarak(
                        $jarakKm,
                        $ONGKIR_JARAK_AWAL,
                        $ONGKIR_BIAYA_AWAL,
                        $ONGKIR_PER_KM
                    );
                } else {
                    // Jika tidak ada koordinat lengkap, fallback 10.000
                    $ongkirOrder = 10000;
                }

            } else {
                $error = "Alamat pengiriman tidak ditemukan.";
            }
        }
    } else {
        // pickup: ongkir 0
        $ongkirOrder = 0;
    }

    // set ongkir & total_all untuk tampilan (kalau ada error di bawah)
    $ongkir    = $ongkirOrder;
    $total_all = $total_produk + $ongkir;

    //  Upload bukti transfer (jika transfer) 
    $bukti_transfer_path = null;

    if ($error === '' && $metode_pembayaran === 'transfer') {
        if (isset($_FILES['bukti_transfer']) && $_FILES['bukti_transfer']['error'] !== UPLOAD_ERR_NO_FILE) {
            $f = $_FILES['bukti_transfer'];

            if ($f['error'] !== UPLOAD_ERR_OK) {
                $error = "Terjadi error saat upload bukti transfer (kode: {$f['error']}).";
            } else {
                // validasi ukuran (max 3MB)
                if ($f['size'] > 3 * 1024 * 1024) {
                    $error = "Ukuran file bukti transfer maksimal 3MB.";
                } else {
                    // validasi tipe file (gambar)
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    $mime  = finfo_file($finfo, $f['tmp_name']);
                    finfo_close($finfo);

                    $allowed = [
                        'image/jpeg' => 'jpg',
                        'image/png'  => 'png',
                        'image/jpg'  => 'jpg'
                    ];
                    if (!isset($allowed[$mime])) {
                        $error = "Tipe file tidak diizinkan. Hanya JPG/PNG.";
                    } else {
                        // siap simpan
                        $ext      = $allowed[$mime];
                        $dir      = __DIR__ . '/uploads/paymentscustomer';
                        if (!is_dir($dir)) {
                            mkdir($dir, 0755, true);
                        }
                        $newName  = time() . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
                        $destPath = $dir . '/' . $newName;
                        if (!move_uploaded_file($f['tmp_name'], $destPath)) {
                            $error = "Gagal menyimpan file bukti transfer.";
                        } else {
                            // path relatif yang disimpan di DB
                            $bukti_transfer_path = 'uploads/paymentscustomer/' . $newName;
                        }
                    }
                }
            }
        }
    }

    // Simpan ke DB (kalau tidak ada error) 
    if ($error === '') {

        // status awal pesanan & pembayaran
        $status_pesanan  = 'diterima'; 
        $status_bayar    = ($metode_pembayaran === 'transfer') ? 'menunggu verifikasi' : 'belum bayar';

        mysqli_begin_transaction($conn);

        try {
            // 1. Insert ke pesanan (SEKARANG + catatan)
            $stmtPes = mysqli_prepare($conn, "INSERT INTO pesanan (id_user, status_pesanan, catatan) VALUES (?, ?, ?)");
            mysqli_stmt_bind_param($stmtPes, 'iss', $id_user, $status_pesanan, $catatan);
            mysqli_stmt_execute($stmtPes);
            $id_pesanan = mysqli_insert_id($conn);
            mysqli_stmt_close($stmtPes);

            if ($id_pesanan <= 0) {
                throw new Exception("Gagal membuat pesanan.");
            }

            // 2. Insert detail_pesanan untuk tiap item di cart
            $stmtDet = mysqli_prepare($conn, "INSERT INTO detail_pesanan (id_pesanan, id_produk, jumlah, subtotal) VALUES (?, ?, ?, ?)");
            foreach ($cart as $c) {
                $id_produk = intval($c['id_produk']);
                $qty       = intval($c['qty']);
                $sub       = isset($c['subtotal'])
                                ? (float)$c['subtotal']
                                : ((float)$c['harga'] * $qty);

                mysqli_stmt_bind_param($stmtDet, 'iiid', $id_pesanan, $id_produk, $qty, $sub);
                mysqli_stmt_execute($stmtDet);
            }
            mysqli_stmt_close($stmtDet);

            // 3. Insert ke pengiriman
            $status_pengiriman = 'Menunggu'; 
            $tanggal_kirim     = date('Y-m-d');

            $stmtShip = mysqli_prepare($conn, "INSERT INTO pengiriman (id_pesanan, metode_pengiriman, alamat_tujuan, status_pengiriman, tanggal_kirim) VALUES (?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($stmtShip, 'issss', $id_pesanan, $metode_pengirimanDB, $alamat_tujuan, $status_pengiriman, $tanggal_kirim);
            mysqli_stmt_execute($stmtShip);
            mysqli_stmt_close($stmtShip);

            // 4. Insert ke pembayaran 
            $stmtPay = mysqli_prepare($conn, "INSERT INTO pembayaran (metode, jumlah_bayar, bukti_transfer, status_pembayaran, pesanan_id) VALUES (?, ?, ?, ?, ?)");
            $jumlah_bayar = (float)$total_all; 
            mysqli_stmt_bind_param($stmtPay, 'sdssi', $metode_pembayaran, $jumlah_bayar, $bukti_transfer_path, $status_bayar, $id_pesanan);
            mysqli_stmt_execute($stmtPay);
            mysqli_stmt_close($stmtPay);

            // Commit transaksi
            mysqli_commit($conn);

            // Hapus cart setelah checkout
            unset($_SESSION['cart']);
            $_SESSION['cart_count'] = 0;

            header("Location: pesanan.php?id=$id_pesanan");
            exit;

        } catch (Exception $e) {
            mysqli_rollback($conn);
            $error = "Terjadi kesalahan saat menyimpan pesanan: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Pembayaran - Mamamteluss</title>
<meta name="viewport" content="width=device-width,initial-scale=1">

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

</head>
<body>

<?php include 'navbar.php'; ?>

<div class="container my-4">

    <h3 class="fw-bold mb-4">Pembayaran</h3>

    <?php if ($error !== ""): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <!-- Form utama -->
    <form method="POST" enctype="multipart/form-data">

        <!--  METODE PENGIRIMAN  -->
        <div class="card mb-4">
            <div class="card-body">

                <h5 class="fw-bold mb-3">Pilih Metode Pengiriman</h5>

                <!-- Radio Antar -->
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="metode_pengiriman" value="antar" id="radioAntar"
                           checked onclick="showAntar()">
                    <label class="form-check-label" for="radioAntar">Pesan Antar</label>
                </div>

                <!-- Box Antar: dropdown alamat -->
                <div class="mt-3 p-3 border rounded" id="antar_box">
                    <?php if (!empty($addresses)): ?>
                        <label class="fw-bold mb-2">Alamat Pengiriman:</label>
                        <select name="alamat_id" id="alamat_id" class="form-select mb-2">
                            <?php foreach ($addresses as $al):
                                $optionLabel = trim(($al['nama_penerima'] ?: 'Tanpa Nama') . ' - ' . ($al['jalan'] ?: ''));
                                ?>
                                <option
                                    value="<?= (int)$al['id_alamat']; ?>"
                                    data-lat="<?= htmlspecialchars($al['lat']); ?>"
                                    data-lng="<?= htmlspecialchars($al['lng']); ?>"
                                    <?= ((int)$al['is_primary'] === 1) ? 'selected' : ''; ?>>
                                    <?= htmlspecialchars($optionLabel); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <a href="tambahaddress.php" class="btn btn-outline-primary btn-sm mt-2">
                            Tambah Alamat Baru
                        </a>
                    <?php else: ?>
                        <div class="text-muted">
                            Anda belum memiliki alamat. Silakan tambah alamat terlebih dahulu.
                        </div>
                        <a href="tambahaddress.php" class="btn btn-outline-primary btn-sm mt-2">
                            Tambah Alamat Baru
                        </a>
                    <?php endif; ?>
                </div>

                <!-- Radio Pickup -->
                <div class="form-check mt-3">
                    <input class="form-check-input" type="radio" name="metode_pengiriman" value="pickup" id="radioPickup"
                           onclick="showPickup()">
                    <label class="form-check-label" for="radioPickup">Pickup</label>
                </div>

                <!-- Box Pickup -->
                <div class="mt-3 p-3 border rounded d-none" id="pickup_box">
                    <strong>Alamat Toko:</strong><br>
                    Jl. Contoh Alamat No.123 Balikpapan (isi nanti)

                    <hr>
                    <label class="fw-bold">Waktu Pengambilan:</label>
                    <select name="waktu_ambil" id="waktu_ambil" class="form-select mt-2" onchange="handleWaktuAmbilChange()">
                        <option value="sekarang">Ambil Sekarang</option>
                        <option value="terjadwal">Terjadwal</option>
                    </select>

                    <!-- Pilihan jam ambil (muncul hanya jika terjadwal) -->
                    <div id="jam_ambil_container" class="mt-3 d-none">
                        <label class="fw-bold">Pilih Jam:</label>
                        <select name="jam_ambil" class="form-select mt-2">
                            <?php if (!empty($timeSlots)): ?>
                                <?php foreach ($timeSlots as $slot): ?>
                                    <option value="<?= htmlspecialchars($slot) ?>"><?= htmlspecialchars($slot) ?></option>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <option value="" disabled>Tidak ada jam tersedia hari ini</option>
                            <?php endif; ?>
                        </select>
                    </div>
                </div>

            </div>
        </div>

        <!--  LIST PRODUK  -->
        <div class="card mb-4">
            <div class="card-body">

                <h5 class="fw-bold mb-3">Produk yang Dipesan</h5>

                <?php foreach ($cart as $item): ?>
                    <div class="d-flex justify-content-between border-bottom pb-2 mb-2">
                        <div>
                            <strong><?= htmlspecialchars($item['nama_produk']); ?></strong><br>
                            Qty: <?= (int)$item['qty']; ?>
                        </div>
                        <div>
                            <?php
                                $subtotal = isset($item['subtotal'])
                                    ? (float)$item['subtotal']
                                    : ((float)$item['harga'] * (int)$item['qty']);
                            ?>
                            Rp <?= number_format($subtotal, 0, ',', '.'); ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <a href="dashboardpelanggan.php" class="btn btn-outline-primary mt-3">
                    Tambah Pesanan
                </a>
            </div>
        </div>

        <!--  CATATAN  -->
        <div class="card mb-4">
            <div class="card-body">
                <label class="fw-bold">Catatan Tambahan:</label>
                <textarea name="catatan" class="form-control mt-2" rows="3"></textarea>
            </div>
        </div>

        <!--  PEMBAYARAN  -->
        <div class="card mb-4">
            <div class="card-body">

                <h5 class="fw-bold">Metode Pembayaran</h5>

                <select name="metode_pembayaran" id="metode_pembayaran" class="form-select mt-3" onchange="handleMetodePembayaran()">
                    <option value="transfer">Transfer Bank</option>
                    <option value="COD">COD (Cash on Delivery)</option>
                </select>

                <!-- Modal Instruksi Transfer Bank + input bukti_transfer DI DALAM FORM -->
                <div class="modal fade" id="transferModal" tabindex="-1" aria-labelledby="transferModalLabel" aria-hidden="true">
                  <div class="modal-dialog">
                    <div class="modal-content">
                      <div class="modal-header">
                        <h1 class="modal-title fs-5" id="transferModalLabel">Instruksi Transfer Bank</h1>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                      </div>
                      <div class="modal-body">
                        <p>Silakan lakukan transfer ke rekening berikut:</p>
                        <ul>
                            <li><strong>Bank:</strong> <?= htmlspecialchars($rekening['nama_bank'] ?? '-') ?></li>
                            <li><strong>No. Rekening:</strong> <?= htmlspecialchars($rekening['no_rekening'] ?? '-') ?></li>
                            <li><strong>Nama:</strong> <?= htmlspecialchars($rekening['nama_rekening'] ?? '-') ?></li>
                            <li><strong>Jumlah:</strong>
                                <span id="transfer_amount_text">
                                    Rp <?= number_format($total_all, 0, ',', '.'); ?>
                                </span>
                            </li>
                        </ul>

                        <hr>
                        <p>Upload bukti transfer (foto / screenshot) di bawah ini:</p>
  
                        <input type="file" name="bukti_transfer" id="bukti_transfer" class="form-control" accept="image/*">
                        <small class="text-muted d-block mt-1">Format JPG/PNG, maksimal 3MB.</small>
                      </div>
                      <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                        <button type="button" class="btn btn-primary" onclick="closeTransferModal()">OK</button>
                      </div>
                    </div>
                  </div>
                </div>

            </div>
        </div>

        <!--  TOTAL  -->
        <div class="card mb-4">
            <div class="card-body">

                <h5 class="fw-bold">Ringkasan Pembayaran</h5>

                <div class="d-flex justify-content-between mt-3">
                    <span>Total Produk</span>
                    <strong id="total_produk_text">Rp <?= number_format($total_produk, 0, ',', '.'); ?></strong>
                </div>

                <div class="d-flex justify-content-between mt-2">
                    <span>Biaya Pengiriman</span>
                    <strong id="ongkir_text">Rp <?= number_format($ongkir, 0, ',', '.'); ?></strong>
                </div>

                <hr>

                <div class="d-flex justify-content-between">
                    <span class="fw-bold">TOTAL</span>
                    <strong class="text-danger" id="total_all_text">Rp <?= number_format($total_all, 0, ',', '.'); ?></strong>
                </div>

            </div>
        </div>

        <!--  BUTTON SUBMIT  -->
        <button type="submit" name="buat_pesanan" class="btn btn-success w-100 py-3">
            Buat Pesanan Sekarang
        </button>

    </form>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
//  DATA DARI PHP KE JS 
const tokoLat  = <?= $tokoLat !== null ? json_encode($tokoLat) : 'null' ?>;
const tokoLng  = <?= $tokoLng !== null ? json_encode($tokoLng) : 'null' ?>;
const totalProduk = <?= json_encode((float)$total_produk) ?>;

// CASTING JS 
const ONGKIR_JARAK_AWAL = Number(<?= json_encode($ONGKIR_JARAK_AWAL) ?>);
const ONGKIR_BIAYA_AWAL = Number(<?= json_encode($ONGKIR_BIAYA_AWAL) ?>);
const ONGKIR_PER_KM     = Number(<?= json_encode($ONGKIR_PER_KM) ?>);


// Format rupiah sederhana
function formatRupiah(num) {
    num = Math.round(num);
    return 'Rp ' + num.toLocaleString('id-ID');
}

// Haversine di JS
function haversineDistanceKmJS(lat1, lon1, lat2, lon2) {
    const R = 6371; // km
    const dLat = (lat2 - lat1) * Math.PI / 180;
    const dLon = (lon2 - lon1) * Math.PI / 180;
    const a =
        Math.sin(dLat / 2) * Math.sin(dLat / 2) +
        Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
        Math.sin(dLon / 2) * Math.sin(dLon / 2);

    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    return R * c;
}



// Rumus ongkir di JS 

function hitungOngkirJs(jarakKm) {

    jarakKm = Number(jarakKm);

    // validasi dasar
    if (isNaN(jarakKm) || jarakKm <= 0) {
        return ONGKIR_BIAYA_AWAL;
    }

    // BATAS JARAK MASUK AKAL 
    if (jarakKm > 50) {
        console.error("Jarak tidak masuk akal:", jarakKm);
        return ONGKIR_BIAYA_AWAL;
    }

    // 3 km pertama
    if (jarakKm <= ONGKIR_JARAK_AWAL) {
        return ONGKIR_BIAYA_AWAL;
    }

    // jarak tambahan
    const sisaJarak = jarakKm - ONGKIR_JARAK_AWAL;

    // pembulatan ke atas per 1 km
    const tambahanKm = Math.ceil(sisaJarak);

    const ongkir = ONGKIR_BIAYA_AWAL + (tambahanKm * ONGKIR_PER_KM);

    return ongkir;
}




// Update tampilan ongkir + total
function updateRingkasan() {
    const metodePengirimanChecked = document.querySelector('input[name="metode_pengiriman"]:checked');
    const metodePengiriman = metodePengirimanChecked ? metodePengirimanChecked.value : 'antar';

    let ongkir = 0;

    if (metodePengiriman === 'pickup') {
        ongkir = 0;
    } else {
        const alamatSelect = document.getElementById('alamat_id');
        if (alamatSelect && alamatSelect.options.length > 0) {
            const opt = alamatSelect.options[alamatSelect.selectedIndex];
            const lat = parseFloat(opt.getAttribute('data-lat'));
            const lng = parseFloat(opt.getAttribute('data-lng'));

            if (!isNaN(lat) && !isNaN(lng) && tokoLat !== null && tokoLng !== null) {
                const jarak = haversineDistanceKmJS(tokoLat, tokoLng, lat, lng);
                ongkir = hitungOngkirJs(jarak);
            } else {
                ongkir = ONGKIR_BIAYA_AWAL;
            }
        } else {
            ongkir = ONGKIR_BIAYA_AWAL;
        }
    }

    // 🔥 HITUNG TOTAL DARI ANGKA MURNI
    const totalAll = Number(totalProduk) + Number(ongkir);

    // 🔒 PAKSA NUMBER (ANTI BUG)
    if (isNaN(totalAll)) {
        console.error("Total invalid:", totalProduk, ongkir);
        return;
    }

    // UPDATE UI
    document.getElementById('ongkir_text').textContent     = formatRupiah(ongkir);
    document.getElementById('total_all_text').textContent  = formatRupiah(totalAll);

    const transferAmountEl = document.getElementById('transfer_amount_text');
    if (transferAmountEl) {
        transferAmountEl.textContent = formatRupiah(totalAll);
    }
}



// Fungsi show/hide box antar/pickup
function showAntar() {
    document.getElementById("antar_box").classList.remove("d-none");
    document.getElementById("pickup_box").classList.add("d-none");
    updateRingkasan();
}

function showPickup() {
    document.getElementById("pickup_box").classList.remove("d-none");
    document.getElementById("antar_box").classList.add("d-none");
    updateRingkasan();
}

function handleWaktuAmbilChange() {
    const select = document.getElementById('waktu_ambil');
    const container = document.getElementById('jam_ambil_container');
    if (!select || !container) return;

    if (select.value === 'terjadwal') {
        container.classList.remove('d-none');
    } else {
        container.classList.add('d-none');
    }
}

function handleMetodePembayaran() {
    const metode = document.getElementById('metode_pembayaran').value;
    if (metode === 'transfer') {
        updateRingkasan(); // 🔥 WAJIB
        new bootstrap.Modal(document.getElementById('transferModal')).show();
    }
}


function closeTransferModal() {
    const modalEl = document.getElementById('transferModal');
    const modal = bootstrap.Modal.getInstance(modalEl);
    if (modal) modal.hide();
}

// Event listener untuk alamat & metode pengiriman
document.addEventListener('DOMContentLoaded', function() {
    const alamatSelect = document.getElementById('alamat_id');
    if (alamatSelect) {
        alamatSelect.addEventListener('change', updateRingkasan);
    }

    const radioAntar = document.getElementById('radioAntar');
    const radioPickup = document.getElementById('radioPickup');

    if (radioAntar) radioAntar.addEventListener('change', updateRingkasan);
    if (radioPickup) radioPickup.addEventListener('change', updateRingkasan);

    // Hitung sekali saat awal load
    updateRingkasan();
});
</script>
</body>
</html>
