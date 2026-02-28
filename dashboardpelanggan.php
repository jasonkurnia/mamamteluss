<?php
if (session_status() === PHP_SESSION_NONE) session_start();
include 'database.php';

$preOrderStatus = 'open';
$qConfig = mysqli_query($conn, "SELECT config_value FROM sistem_config WHERE config_key = 'pre_order_status'");
if ($qConfig && $row = mysqli_fetch_assoc($qConfig)) {
    $preOrderStatus = $row['config_value'];
}


$cartCount = 0;
if (isset($_SESSION['cart']) && is_array($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $ci) {
        $cartCount += (int)($ci['qty'] ?? 0);
    }
}


$selectedKategori = isset($_GET['kategori']) ? intval($_GET['kategori']) : 0;
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Dashboard Pelanggan - Mamamteluss Bakery</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

<style>
    .navbar { position: sticky; top: 0; z-index: 1050; background-color: #fff !important; }
    .product-card img {
        width: 100%;
        height: 180px;
        object-fit: cover;
        border-radius: 6px;
        background: #f2f2f2;
    }
    .product-card { transition: 0.3s; }
    .product-card:hover { transform: scale(1.03); }
    .cart-badge {
        position: absolute;
        top: -6px;
        right: -6px;
        background: #e83e8c;
        color: #fff;
        font-size: 11px;
        padding: 3px 7px;
        border-radius: 50%;
    }
</style>
</head>
<body>

<?php include 'navbar.php'; ?>

<header class="py-4 text-center bg-light">
    <div class="container">
        <h2 class="fw-bold">
            <?= $selectedKategori ? "Category Products" : "What We Serve" ?>
        </h2>
        <p class="text-muted">
            <?= $selectedKategori
                ? "Products filtered by selected category"
                : "Choose Your Favorite Cakes" ?>
        </p>
    </div>
</header>


<div class="container mt-3">
    <?php if ($preOrderStatus === 'closed'): ?>
    <div class="alert alert-warning alert-dismissible fade show" role="alert">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <strong>Pemberitahuan:</strong> Pre-Order sedang ditutup. 
        Anda hanya bisa memesan produk yang tersedia (ready stock).
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <?php if (isset($_SESSION['success_message'])): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle-fill"></i>
        <?= htmlspecialchars($_SESSION['success_message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php 
        unset($_SESSION['success_message']);
    endif; 
    ?>

    <?php if (isset($_SESSION['error_message'])): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="bi bi-x-circle-fill"></i>
        <?= htmlspecialchars($_SESSION['error_message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php 
        unset($_SESSION['error_message']);
    endif; 
    ?>
</div>

<div class="container my-4">
<div class="row">

<!-- CATEGORY LIST -->
<div class="col-md-3">
    <div class="shadow-sm p-3 bg-light rounded">
        <h5 class="fw-bold mb-3">Categories</h5>

        <ul class="list-group">
        <?php
        $kategoriQuery = mysqli_query($conn, "
            SELECT id_kategori, nama_kategori
            FROM kategori
            ORDER BY nama_kategori ASC
        ");

        if ($kategoriQuery && mysqli_num_rows($kategoriQuery) > 0) {
            while ($kat = mysqli_fetch_assoc($kategoriQuery)) {
                $idKat = (int)$kat['id_kategori'];
                $active = ($idKat === $selectedKategori) ? 'active' : '';
                echo "
                <a href='dashboardpelanggan.php?kategori={$idKat}'
                   class='list-group-item list-group-item-action {$active}'>
                   " . htmlspecialchars($kat['nama_kategori']) . "
                </a>";
            }
        } else {
            echo "<li class='list-group-item text-muted'>Belum ada kategori</li>";
        }
        ?>
        </ul>

        <a href="dashboardpelanggan.php"
           class="btn btn-secondary btn-sm mt-3 w-100">
            Show All Products
        </a>
    </div>
</div>

<!-- PRODUCT LIST -->
<div class="col-md-9">
<div class="row g-4">
<?php


$productQuery = mysqli_query($conn, "
    SELECT
        p.id_produk,
        p.nama_produk,
        p.harga,
        p.stok_jadi,
        p.keterangan,
        p.kategori_id,
        p.gambar,
        b.estimasi_waktu_menit
    FROM produk p
    LEFT JOIN bom b ON b.id_produk = p.id_produk
    " . ($selectedKategori > 0 ? "WHERE p.kategori_id = $selectedKategori" : "") . "
    ORDER BY p.nama_produk ASC
");

if ($productQuery && mysqli_num_rows($productQuery) > 0):
    while ($p = mysqli_fetch_assoc($productQuery)):

        $id_produk   = (int)$p['id_produk'];
        $nama_produk = htmlspecialchars($p['nama_produk']);
        $harga       = (float)$p['harga'];
        $stok        = (int)$p['stok_jadi'];
        $estimasi    = (int)($p['estimasi_waktu_menit'] ?? 0);

        // RESOLVE GAMBAR
        $gambar = 'assets/img/default-product.jpg';
        if (!empty($p['gambar'])) {
            if (filter_var($p['gambar'], FILTER_VALIDATE_URL)) {
                $gambar = $p['gambar'];
            } else {
                $candidate = 'uploads/product/' . $p['gambar'];
                if (file_exists($candidate)) {
                    $gambar = $candidate;
                }
            }
        }
?>
<div class="col-md-4">
    <div class="product-card shadow-sm p-2 h-100">
        <a href="detailproduk.php?id=<?= $id_produk ?>"
           class="text-decoration-none text-dark">
            <img src="<?= htmlspecialchars($gambar) ?>"
                 alt="<?= $nama_produk ?>">
            <h5 class="mt-2"><?= $nama_produk ?></h5>
        </a>

        <p class="text-muted mb-1">
            Rp <?= number_format($harga, 0, ',', '.') ?>
        </p>

        <!-- STATUS STOK / PRE ORDER -->
        <?php if ($stok > 0): ?>
            <!-- READY STOCK -->
            <span class="badge bg-success mb-2">
                <i class="bi bi-check-circle"></i> Stok tersedia: <?= $stok ?>
            </span>
            <a href="add_to_cart.php?id=<?= $id_produk ?>"
               class="btn w-100 mt-2"
               style="background:#ff99bb;color:white;">
                <i class="bi bi-cart-plus"></i> Add to Cart
            </a>
            
        <?php else: ?>
            <span class="badge bg-warning text-dark mb-2">
                <i class="bi bi-clock-history"></i> Pre Order • Estimasi <?= $estimasi ?> menit
            </span>
            
            <?php if ($preOrderStatus === 'closed'): ?>
                <button class="btn btn-secondary w-100 mt-2" disabled>
                    <i class="bi bi-lock-fill"></i> Pre-Order Ditutup
                </button>
            <?php else: ?>
                <a href="add_to_cart.php?id=<?= $id_produk ?>"
                   class="btn w-100 mt-2"
                   style="background:#ff99bb;color:white;">
                    <i class="bi bi-cart-plus"></i> Pre-Order Now
                </a>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
<?php
    endwhile;
else:
    echo "<div class='col-12 text-center text-muted'>No products found.</div>";
endif;
?>
</div>
</div>

</div>
</div>

<?php include 'footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>