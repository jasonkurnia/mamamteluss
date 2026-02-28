<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'database.php';

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}


if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    unset($_SESSION['cart'][$id]);

    $count = 0;
    foreach ($_SESSION['cart'] as $it) $count += (int)($it['qty'] ?? 0);
    $_SESSION['cart_count'] = $count;

    header("Location: cart.php");
    exit;
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_qty'])) {
    $id  = intval($_POST['product_id']);
    $qty = max(1, intval($_POST['qty']));

    if (isset($_SESSION['cart'][$id])) {
        $_SESSION['cart'][$id]['qty'] = $qty;
        $harga = (float)($_SESSION['cart'][$id]['harga'] ?? 0);
        $_SESSION['cart'][$id]['subtotal'] = $qty * $harga;
    }

    $count = 0;
    foreach ($_SESSION['cart'] as $it) $count += (int)($it['qty'] ?? 0);
    $_SESSION['cart_count'] = $count;

    header("Location: cart.php");
    exit;
}


function resolve_image_webpath($gambar_col) {
    $default = 'assets/img/default-product.jpg';
    $g = trim((string)$gambar_col);
    if ($g === '') return $default;
    if (filter_var($g, FILTER_VALIDATE_URL)) return $g;

    $paths = [
        'uploads/product/' . $g,
        'uploads/' . $g,
        'assets/img/' . $g,
        $g
    ];
    foreach ($paths as $p) {
        if (file_exists(__DIR__ . '/' . $p)) return $p;
    }
    return $default;
}


$totalHarga = 0;
foreach ($_SESSION['cart'] as $id => $item) {
    $harga = (float)($item['harga'] ?? 0);
    $qty = (int)($item['qty'] ?? 0);
    $subtotal = $item['subtotal'] ?? ($harga * $qty);
    $_SESSION['cart'][$id]['subtotal'] = $subtotal;
    $totalHarga += $subtotal;
}
?>

<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Keranjang - Mamamteluss Bakery</title>
<meta name="viewport" content="width=device-width,initial-scale=1">

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

<style>
body { background:#fff; }
.img-thumb { width:100px; height:80px; object-fit:cover; border-radius:6px; }
.btn-pink { background:#ff99bb; color:#fff; border:none; }
.qty-input { width:90px; }
</style>
</head>
<body>

<?php include 'navbar.php'; ?>

<div class="container my-5">
<h2 class="fw-bold mb-4">Keranjang Belanja</h2>

<?php if (empty($_SESSION['cart'])): ?>
    <div class="alert alert-warning text-center">Keranjang Anda kosong.</div>
    <a href="dashboardpelanggan.php" class="btn btn-pink">Kembali Belanja</a>
<?php else: ?>

<form method="POST" id="checkoutForm">

<div class="table-responsive">
<table class="table table-bordered align-middle">
<thead class="table-light">
<tr>
    <th style="width:40px"></th>
    <th style="width:120px">Gambar</th>
    <th>Produk</th>
    <th style="width:140px">Harga</th>
    <th style="width:160px">Qty</th>
    <th style="width:160px">Subtotal</th>
    <th style="width:90px">Aksi</th>
</tr>
</thead>
<tbody>

<?php foreach ($_SESSION['cart'] as $id => $item):
    $stok_jadi = 0;
    $jumlah_per_batch = 0;
    $estimasi_waktu_menit = 0;

    $qstok = mysqli_query($conn, "
        SELECT 
            p.stok_jadi,
            b.jumlah_per_batch,
            b.estimasi_waktu_menit
        FROM produk p
        LEFT JOIN bom b ON b.id_produk = p.id_produk
        WHERE p.id_produk = ".(int)$id."
        LIMIT 1
    ");

    if ($qstok && mysqli_num_rows($qstok) > 0) {
        $row = mysqli_fetch_assoc($qstok);
        $stok_jadi = (int)($row['stok_jadi'] ?? 0);
        $jumlah_per_batch = (int)($row['jumlah_per_batch'] ?? 0);
        $estimasi_waktu_menit = (int)($row['estimasi_waktu_menit'] ?? 0);
    }

    $qty = (int)$item['qty'];
    $ready_qty = min($stok_jadi, $qty);
    $preorder_qty = max(0, $qty - $stok_jadi);

    $estimasi_preorder = 0;
    if ($preorder_qty > 0 && $jumlah_per_batch > 0) {
        $jumlah_batch = ceil($preorder_qty / $jumlah_per_batch);
        $estimasi_preorder = $jumlah_batch * $estimasi_waktu_menit;
    }

    $_SESSION['cart'][$id]['preorder_qty']      = $preorder_qty;
    $_SESSION['cart'][$id]['estimasi_preorder'] = $estimasi_preorder;

    $img = resolve_image_webpath($item['gambar'] ?? '');
    $nama = htmlspecialchars($item['nama_produk']);
    $harga = (float)$item['harga'];
    $subtotal = (float)$item['subtotal'];
?>
<tr>
<td class="text-center">
    <input type="checkbox"
           class="cart-check"
           data-preorder="<?= $preorder_qty > 0 ? '1' : '0' ?>"
           name="checkout_items[]"
           value="<?= intval($id) ?>">
</td>

<td class="text-center">
    <img src="<?= htmlspecialchars($img) ?>" class="img-thumb">
</td>

<td>
    <strong><?= $nama ?></strong><br>

    <?php if ($preorder_qty > 0): ?>
        <span class="badge bg-success">
            Ready: <?= $ready_qty ?>
        </span>
        <span class="badge bg-warning text-dark">
            Pre Order: <?= $preorder_qty ?> (<?= $estimasi_preorder ?> menit)
        </span>
    <?php else: ?>
        <span class="badge bg-success">Ready Stock</span>
    <?php endif; ?>
</td>

<td>Rp <?= number_format($harga,0,',','.') ?></td>

<td>
    <form method="POST" class="d-flex">
        <input type="hidden" name="product_id" value="<?= $id ?>">
        <input type="number" name="qty" value="<?= $qty ?>" min="1"
               class="form-control qty-input">
        <button name="update_qty" class="btn btn-success btn-sm ms-2">
            Update
        </button>
    </form>
</td>

<td>Rp <?= number_format($subtotal,0,',','.') ?></td>

<td>
    <a href="cart.php?delete=<?= $id ?>"
       class="btn btn-danger btn-sm"
       onclick="return confirm('Hapus produk?')">
       Delete
    </a>
</td>
</tr>
<?php endforeach; ?>

</tbody>
</table>
</div>

<div class="text-end mt-3">
    <h4>Total: <strong>Rp <?= number_format($totalHarga,0,',','.') ?></strong></h4>
</div>

<div class="d-flex justify-content-between mt-4 flex-wrap gap-2">
    <a href="dashboardpelanggan.php" class="btn btn-outline-secondary">
        Go to Shop
    </a>

    <button type="submit"
            id="checkoutBtn"
            name="purchase_now"
            class="btn btn-secondary"
            disabled>
        Pilih produk terlebih dahulu
    </button>
</div>

</form>
<?php endif; ?>
</div>

<?php include 'footer.php'; ?>

<script>
const checkboxes = document.querySelectorAll('.cart-check');
const btn = document.getElementById('checkoutBtn');
const form = document.getElementById('checkoutForm');

function updateButton(){
    let hasChecked = false;
    let hasPreorder = false;

    checkboxes.forEach(cb => {
        if (cb.checked) {
            hasChecked = true;
            if (cb.dataset.preorder === '1') hasPreorder = true;
        }
    });

    if (!hasChecked) {
        btn.disabled = true;
        btn.textContent = 'Pilih produk terlebih dahulu';
        btn.className = 'btn btn-secondary';
        return;
    }

    btn.disabled = false;

    if (hasPreorder) {
        btn.textContent = 'Pre Order Now';
        btn.className = 'btn btn-warning';
        form.action = 'preorder.php';
    } else {
        btn.textContent = 'Purchase Now';
        btn.className = 'btn btn-success';
        form.action = 'pembayaran.php';
    }
}

checkboxes.forEach(cb => cb.addEventListener('change', updateButton));
updateButton();
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
