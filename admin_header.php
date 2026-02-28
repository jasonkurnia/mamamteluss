<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (
    !isset($_SESSION['id_user']) ||
    !isset($_SESSION['id_role']) ||
    $_SESSION['id_role'] != 1
) {
    header("Location: index.php");
    exit;
}

$adminName = isset($_SESSION['nama']) ? htmlspecialchars($_SESSION['nama']) : 'Admin';

$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin Panel - Mamamteluss</title>


<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

<style>
body {
    background: #fff8fb;
    margin: 0;
    overflow-x: hidden;
}

.sidebar {
    position: fixed;
    top: 0;
    left: 0;
    height: 100vh;
    width: 260px;
    background: linear-gradient(180deg, #ff99bb 0%, #ff6b9d 100%);
    padding: 20px 0;
    overflow-y: auto;
    box-shadow: 2px 0 10px rgba(0,0,0,0.1);
    z-index: 1000;
}

.sidebar::-webkit-scrollbar {
    width: 6px;
}

.sidebar::-webkit-scrollbar-thumb {
    background: rgba(255,255,255,0.3);
    border-radius: 3px;
}

.sidebar-header {
    padding: 0 20px 20px;
    border-bottom: 1px solid rgba(255,255,255,0.2);
    margin-bottom: 20px;
}

.sidebar-header h4 {
    color: white;
    margin: 0;
    font-weight: 600;
}

.sidebar-header .admin-name {
    color: rgba(255,255,255,0.9);
    font-size: 0.85rem;
}

.sidebar-menu {
    list-style: none;
    padding: 0;
    margin: 0;
}

.sidebar-menu a {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 20px;
    color: white;
    text-decoration: none;
    transition: all .2s;
}

.sidebar-menu a:hover,
.sidebar-menu a.active {
    background: rgba(255,255,255,0.18);
    padding-left: 26px;
}

.sidebar-menu i {
    font-size: 1.2rem;
    width: 24px;
}


.main-content {
    margin-left: 260px;
    min-height: 100vh;
    padding: 20px;
}



.top-header {
    background: #fff;
    padding: 15px 20px;
    border-radius: 10px;
    box-shadow: 0 2px 10px rgba(0,0,0,.05);
    margin-bottom: 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.clock-display {
    background: linear-gradient(135deg, #ff99bb, #ff6b9d);
    padding: 8px 15px;
    border-radius: 8px;
    color: white;
    text-align: right;
}

.clock-time {
    font-weight: 600;
}

.clock-date {
    font-size: .75rem;
}
</style>
</head>

<body>

<div class="sidebar">
    <div class="sidebar-header">
        <h4>Mamamteluss</h4>
        <div class="admin-name">Admin Panel</div>
    </div>

    <ul class="sidebar-menu">
        <li>
            <a href="dashboardadmin.php" class="<?= $currentPage=='dashboardadmin.php'?'active':'' ?>">
                <i class="bi bi-house-door-fill"></i> Dashboard
            </a>
        </li>
        <li>
            <a href="indexkategori.php" class="<?= $currentPage=='indexkategori.php'?'active':'' ?>">
                <i class="bi bi-tags"></i> Kategori
            </a>
        </li>
        <li>
            <a href="indexproduk.php" class="<?= $currentPage=='indexproduk.php'?'active':'' ?>">
                <i class="bi bi-basket2-fill"></i> Produk
            </a>
        </li>
        <li>
            <a href="indexbahanbaku.php" class="<?= $currentPage=='indexbahanbaku.php'?'active':'' ?>">
                <i class="bi bi-box-seam"></i> Bahan Baku
            </a>
        </li>
        <li>
            <a href="indexsupplier.php" class="<?= $currentPage=='indexsupplier.php'?'active':'' ?>">
                <i class="bi bi-truck"></i> Supplier
            </a>
        </li>
        <li>
            <a href="indexpembelian.php" class="<?= $currentPage=='indexpembelian.php'?'active':'' ?>">
                <i class="bi bi-receipt"></i> Pembelian Bahan
            </a>
        </li>
        <li>
            <a href="indexbom.php" class="<?= $currentPage=='indexbom.php'?'active':'' ?>">
                <i class="bi bi-list-check"></i> BoM
            </a>
        </li>
        <li>
            <a href="indexproduksi.php" class="<?= $currentPage=='indexproduksi.php'?'active':'' ?>">
                <i class="bi bi-hammer"></i> Produksi
            </a>
        </li>
        <li>
            <a href="indexqc.php" class="<?= $currentPage=='indexqc.php'?'active':'' ?>">
                <i class="bi bi-check2-square"></i> Quality Control
            </a>
        </li>
        <li>
            <a href="indexbatch.php" class="<?= $currentPage=='indexbatch.php'?'active':'' ?>">
                <i class="bi bi-grid-3x3-gap"></i> Batch Production
            </a>
        </li>
        <li>
            <a href="indexpembayaran.php" class="<?= $currentPage=='indexpembayaran.php'?'active':'' ?>">
                <i class="bi bi-wallet2"></i> Pembayaran
            </a>
        </li>
        <li>
            <a href="indexlaporan.php" class="<?= $currentPage=='indexlaporan.php'?'active':'' ?>">
                <i class="bi bi-bar-chart-line"></i> Laporan
            </a>
        </li>
        <li>
            <a href="pembayaransupplier.php" class="<?= $currentPage=='pembayaransupplier.php'?'active':'' ?>">
                <i class="bi bi-cash-stack"></i> Pembayaran Supplier
            </a>
        </li>
        <li>
            <a href="customize_index.php" class="<?= $currentPage=='customize_index.php'?'active':'' ?>">
                <i class="bi bi-images"></i> Costumize Index
            </a>
        </li>
        <li>
            <a href="costumizerekening.php" class="<?= $currentPage=='costumizerekening.php'?'active':'' ?>">
                <i class="bi bi-bank"></i> Costumize Rekening
            </a>
        </li>
        <li>
            <a href="costumizeongkir.php" class="<?= $currentPage=='costumizeongkir.php'?'active':'' ?>">
                <i class="bi bi-bicycle"></i> Customize Ongkir
            </a>
        </li>
        <li>
            <a href="editmaxkapasitasproduksi.php" class="<?= $currentPage=='editmaxkapasitasproduksi.php'?'active':'' ?>">
                <i class="bi bi-clock-history"></i> Customize Max Kapasitas Produksi
            </a>
        </li>
        <li>
            <a href="tambahsatuan.php" class="<?= $currentPage=='tambahsatuan.php'?'active':'' ?>">
                <i class="bi bi-clock-history"></i> Master Satuan
            </a>
        </li>
    </ul>
</div>


<div class="main-content">


<script>
function updateClock() {
    const now = new Date();
    const h = String(now.getHours()).padStart(2,'0');
    const m = String(now.getMinutes()).padStart(2,'0');
    const s = String(now.getSeconds()).padStart(2,'0');
    document.getElementById('clock-time').textContent = `${h}:${m}:${s}`;

    const days = ['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'];
    const months = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
    document.getElementById('clock-date').textContent =
        `${days[now.getDay()]}, ${now.getDate()} ${months[now.getMonth()]} ${now.getFullYear()}`;
}
updateClock();
setInterval(updateClock,1000);
</script>
