<?php
session_start();
include 'database.php';

if (!isset($_GET['id'])) {
    header("Location: dashboardpelanggan.php");
    exit;
}
$id = intval($_GET['id']);


$sql = "
    SELECT 
        p.*,
        k.nama_kategori,
        b.estimasi_waktu_menit
    FROM produk p
    LEFT JOIN kategori k ON k.id_kategori = p.kategori_id
    LEFT JOIN bom b ON b.id_produk = p.id_produk
    WHERE p.id_produk = $id
    LIMIT 1
";

$query = mysqli_query($conn, $sql);
if (!$query) {
    echo "Query error: " . htmlspecialchars(mysqli_error($conn));
    exit;
}

if (mysqli_num_rows($query) === 0) {
    echo "Produk tidak ditemukan!";
    exit;
}

$p = mysqli_fetch_assoc($query);


$gambar_kolom = trim((string)($p['gambar'] ?? ''));
$img = 'assets/img/default-product.jpg';

if ($gambar_kolom !== '') {
    if (filter_var($gambar_kolom, FILTER_VALIDATE_URL)) {
        $img = $gambar_kolom;
    } else {
        $candidate = 'uploads/product/' . $gambar_kolom;
        if (file_exists($candidate) && is_file($candidate)) {
            $img = $candidate;
        } elseif (file_exists($gambar_kolom) && is_file($gambar_kolom)) {
            $img = $gambar_kolom;
        }
    }
}


$nama_produk   = htmlspecialchars($p['nama_produk']);
$kategori_nama = htmlspecialchars($p['nama_kategori'] ?? '-');
$keterangan    = $p['keterangan'] ?? '';
$harga         = number_format((float)$p['harga'], 0, ',', '.');
$stok_jadi     = (int)($p['stok_jadi'] ?? 0);
$estimasi      = (int)($p['estimasi_waktu_menit'] ?? 0);
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $nama_produk ?> - Mamamteluss Bakery</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

<style>
    body { background:#fff; }
    .product-image {
        width:100%;
        max-height:480px;
        object-fit:cover;
        border-radius:8px;
        background:#f2f2f2;
    }
    .btn-pink {
        background:#ff99bb !important;
        color:#fff !important;
        border:none !important;
        padding:10px 18px !important;
        border-radius:8px !important;
    }
    .btn-pink:hover {
        background:#ff7aa8 !important;
        color:#fff !important;
    }
    .product-card {
        box-shadow:0 6px 20px rgba(0,0,0,0.06);
        border-radius:12px;
    }
</style>
</head>
<body>

<?php include 'navbar.php'; ?>

<div class="container my-5">
<div class="row g-4">

<!-- GAMBAR PRODUK -->
<div class="col-md-5">
    <div class="product-card p-3 h-100">
        <img src="<?= htmlspecialchars($img) ?>"
             alt="<?= $nama_produk ?>"
             class="img-fluid product-image shadow">
    </div>
</div>

<!-- DETAIL PRODUK -->
<div class="col-md-7">
    <h2 class="fw-bold"><?= $nama_produk ?></h2>

    <p class="mb-2 text-muted">
        Kategori: <strong><?= $kategori_nama ?></strong>
    </p>

    <h4 class="text-success mb-3">Rp <?= $harga ?></h4>

    <!-- INFO STOK / PRE ORDER -->
    <?php if ($stok_jadi > 0): ?>
        <div class="alert alert-success py-2">
            Stok tersedia:
            <strong><?= $stok_jadi ?></strong>
        </div>
    <?php else: ?>
        <div class="alert alert-warning py-2">
            Produk ini <strong>Pre Order</strong><br>
            Estimasi waktu produksi:
            <strong><?= $estimasi ?> menit</strong>
        </div>
    <?php endif; ?>

    <p><?= nl2br(htmlspecialchars($keterangan)) ?></p>

    <!-- ADD TO CART -->
    <form method="GET"
          action="add_to_cart.php"
          class="d-flex align-items-center gap-2 mt-3">
        <input type="hidden" name="id" value="<?= $id ?>">
        <label class="me-2 mb-0">Qty</label>
        <input type="number"
               name="qty"
               value="1"
               min="1"
               class="form-control"
               style="width:100px;">
        <button type="submit" class="btn-pink btn-lg">
            <i class="bi bi-cart-plus"></i> Add to Cart
        </button>
    </form>

    <div class="mt-4">
        <a href="dashboardpelanggan.php" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Kembali
        </a>
    </div>
</div>

</div>
</div>

<?php include 'footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
