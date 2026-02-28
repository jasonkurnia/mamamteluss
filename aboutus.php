<?php
session_start();
include 'database.php';
include 'navbar.php';

$isLoggedIn = isset($_SESSION['id_user']);
$userName = $isLoggedIn ? $_SESSION['nama'] : 'Pengunjung';


?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Tentang Kami - Mamamteluss</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
<style>
body {
    background: #fff8f9;
    font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
}

.hero-section {
    background: linear-gradient(135deg, #ff6b9d 0%, #c44569 100%);
    color: white;
    padding: 80px 0;
    text-align: center;
    position: relative;
    overflow: hidden;
}

.hero-section::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1440 320"><path fill="%23ffffff" fill-opacity="0.1" d="M0,96L48,112C96,128,192,160,288,160C384,160,480,128,576,122.7C672,117,768,139,864,149.3C960,160,1056,160,1152,138.7C1248,117,1344,75,1392,53.3L1440,32L1440,320L1392,320C1344,320,1248,320,1152,320C1056,320,960,320,864,320C768,320,672,320,576,320C480,320,384,320,288,320C192,320,96,320,48,320L0,320Z"></path></svg>') no-repeat bottom;
    background-size: cover;
    opacity: 0.3;
}

.hero-section h1 {
    font-size: 3rem;
    font-weight: 700;
    margin-bottom: 20px;
    position: relative;
    z-index: 1;
}

.hero-section p {
    font-size: 1.3rem;
    opacity: 0.95;
    position: relative;
    z-index: 1;
}

.timeline {
    position: relative;
    padding: 50px 0;
}

.timeline::before {
    content: '';
    position: absolute;
    left: 50%;
    top: 0;
    bottom: 0;
    width: 4px;
    background: linear-gradient(to bottom, #ff6b9d, #c44569);
    transform: translateX(-50%);
}

.timeline-item {
    margin-bottom: 50px;
    position: relative;
}

.timeline-item:nth-child(odd) .timeline-content {
    margin-left: auto;
    text-align: left;
}

.timeline-item:nth-child(even) .timeline-content {
    margin-right: auto;
    text-align: right;
}

.timeline-content {
    width: 45%;
    padding: 30px;
    background: white;
    border-radius: 15px;
    box-shadow: 0 5px 20px rgba(0,0,0,0.1);
    position: relative;
}

.timeline-year {
    position: absolute;
    left: 50%;
    transform: translateX(-50%);
    background: linear-gradient(135deg, #ff6b9d 0%, #c44569 100%);
    color: white;
    width: 80px;
    height: 80px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 1.2rem;
    box-shadow: 0 5px 15px rgba(255, 107, 157, 0.4);
    z-index: 2;
}

.timeline-item:nth-child(odd) .timeline-year {
    top: 30px;
}

.timeline-item:nth-child(even) .timeline-year {
    top: 30px;
}

.timeline-icon {
    font-size: 2.5rem;
    color: #ff6b9d;
    margin-bottom: 15px;
}

.values-card {
    background: white;
    border-radius: 15px;
    padding: 30px;
    text-align: center;
    box-shadow: 0 5px 20px rgba(0,0,0,0.1);
    transition: transform 0.3s ease, box-shadow 0.3s ease;
    height: 100%;
}

.values-card:hover {
    transform: translateY(-10px);
    box-shadow: 0 8px 30px rgba(255, 107, 157, 0.3);
}

.values-icon {
    font-size: 3rem;
    color: #ff6b9d;
    margin-bottom: 20px;
}

.stats-section {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 60px 0;
    margin: 60px 0;
}

.stat-item {
    text-align: center;
    padding: 20px;
}

.stat-number {
    font-size: 3rem;
    font-weight: 700;
    display: block;
    margin-bottom: 10px;
}

.stat-label {
    font-size: 1.1rem;
    opacity: 0.9;
}

.contact-section {
    background: white;
    border-radius: 15px;
    padding: 50px;
    box-shadow: 0 5px 20px rgba(0,0,0,0.1);
}

.contact-info {
    display: flex;
    align-items: center;
    margin-bottom: 20px;
}

.contact-icon {
    font-size: 2rem;
    color: #ff6b9d;
    margin-right: 20px;
    width: 50px;
    text-align: center;
}

@media (max-width: 768px) {
    .hero-section h1 {
        font-size: 2rem;
    }
    
    .timeline::before {
        left: 30px;
    }
    
    .timeline-content {
        width: calc(100% - 100px);
        margin-left: 80px !important;
        text-align: left !important;
    }
    
    .timeline-year {
        left: 30px;
        transform: translateX(-50%);
    }
    
    .stat-number {
        font-size: 2rem;
    }
}
</style>
</head>
<body>

<!-- HERO SECTION -->
<div class="hero-section">
    <div class="container">
        <h1>🍞 Tentang Mamamteluss</h1>
        <p>Dari Dapur Rumahan Menuju Toko Roti Impian</p>
    </div>
</div>

<!-- STORY SECTION -->
<div class="container my-5">
    <div class="row justify-content-center mb-5">
        <div class="col-lg-8 text-center">
            <h2 class="mb-4">Cerita Kami</h2>
            <p class="lead text-muted">
                Mamamteluss adalah bukti bahwa mimpi besar dimulai dari langkah kecil. 
                Dari dapur rumahan di tahun 2018 hingga memiliki ruko sendiri di 2024, 
                perjalanan kami adalah cerita tentang ketekunan, kualitas, dan cinta pada roti.
            </p>
        </div>
    </div>

    <!-- TIMELINE -->
    <div class="timeline">
        <div class="timeline-item">
            <div class="timeline-year">2018</div>
            <div class="timeline-content">
                <div class="timeline-icon">
                    <i class="bi bi-house-heart"></i>
                </div>
                <h4>Awal Mula - Dapur Rumahan</h4>
                <p>
                    Mamamteluss lahir dari dapur sederhana rumah kami. Dimulai dengan resep 
                    tradisional turun temurun dan tekad untuk berbagi kelezatan dengan tetangga. 
                    Setiap roti dibuat dengan tangan, penuh cinta dan kehangatan.
                </p>
            </div>
        </div>

        <div class="timeline-item">
            <div class="timeline-year">2019</div>
            <div class="timeline-content">
                <div class="timeline-icon">
                    <i class="bi bi-people"></i>
                </div>
                <h4>Berkembang Lewat Kepercayaan</h4>
                <p>
                    Dari mulut ke mulut, roti kami mulai dikenal di lingkungan sekitar. 
                    Tetangga yang puas membawa teman dan keluarga. Pesanan mulai berdatangan 
                    setiap hari, dan kami tahu ini baru permulaan.
                </p>
            </div>
        </div>

        <div class="timeline-item">
            <div class="timeline-year">2021</div>
            <div class="timeline-content">
                <div class="timeline-icon">
                    <i class="bi bi-cart-check"></i>
                </div>
                <h4>Ekspansi Online</h4>
                <p>
                    Kami mulai menerima pesanan online dan melayani pengiriman. 
                    Jangkauan kami meluas ke berbagai wilayah. Sistem produksi ditingkatkan 
                    untuk memenuhi permintaan yang terus bertambah tanpa mengorbankan kualitas.
                </p>
            </div>
        </div>

        <div class="timeline-item">
            <div class="timeline-year">2024</div>
            <div class="timeline-content">
                <div class="timeline-icon">
                    <i class="bi bi-shop"></i>
                </div>
                <h4>Ruko Sendiri - Mimpi Jadi Nyata</h4>
                <p>
                    Puji Tuhan, kami akhirnya memiliki ruko kecil sendiri! 
                    Tempat khusus untuk memproduksi dan menjual roti kami. 
                    Dengan peralatan modern namun tetap mempertahankan resep dan kehangatan 
                    yang menjadi ciri khas kami sejak awal.
                </p>
            </div>
        </div>
    </div>
</div>

<!-- STATS SECTION -->
<div class="stats-section">
    <div class="container">
        <div class="row">
            <div class="col-md-3">
                <div class="stat-item">
                    <span class="stat-number">7+</span>
                    <span class="stat-label">Tahun Berpengalaman</span>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-item">
                    <span class="stat-number">50+</span>
                    <span class="stat-label">Varian Roti</span>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-item">
                    <span class="stat-number">100+</span>
                    <span class="stat-label">Pelanggan Setia</span>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-item">
                    <span class="stat-number">100%</span>
                    <span class="stat-label">Bahan Halal & Berkualitas</span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- VALUES SECTION -->
<div class="container my-5">
    <div class="text-center mb-5">
        <h2>Nilai-Nilai Kami</h2>
        <p class="text-muted">Prinsip yang kami pegang dalam setiap roti yang kami buat</p>
    </div>
    
    <div class="row g-4">
        <div class="col-md-4">
            <div class="values-card">
                <div class="values-icon">
                    <i class="bi bi-heart-fill"></i>
                </div>
                <h4>Dibuat dengan Cinta</h4>
                <p class="text-muted">
                    Setiap roti dibuat dengan perhatian penuh dan dedikasi. 
                    Kami percaya bahwa cinta dalam proses pembuatan akan terasa dalam setiap gigitan.
                </p>
            </div>
        </div>
        <div class="col-md-4">
            <div class="values-card">
                <div class="values-icon">
                    <i class="bi bi-shield-check"></i>
                </div>
                <h4>Kualitas Terjamin</h4>
                <p class="text-muted">
                    Hanya bahan baku terbaik dan halal yang kami gunakan. 
                    Standar kebersihan dan kualitas adalah prioritas utama kami.
                </p>
            </div>
        </div>
        <div class="col-md-4">
            <div class="values-card">
                <div class="values-icon">
                    <i class="bi bi-people-fill"></i>
                </div>
                <h4>Mengutamakan Pelanggan</h4>
                <p class="text-muted">
                    Kepuasan pelanggan adalah kesuksesan kami. 
                    Kami mendengarkan feedback dan terus berinovasi untuk melayani lebih baik.
                </p>
            </div>
        </div>
    </div>
</div>

<!-- CONTACT SECTION -->
<div class="container my-5">
    <div class="contact-section">
        <div class="text-center mb-4">
            <h2>Hubungi Kami</h2>
            <p class="text-muted">Kami senang mendengar dari Anda!</p>
        </div>
        
        <div class="row">
            <div class="col-md-6">
                <div class="contact-info">
                    <div class="contact-icon">
                        <i class="bi bi-geo-alt-fill"></i>
                    </div>
                    <div>
                        <h5>Alamat Toko</h5>
                        <p class="text-muted mb-0">
                            Jl. Balikpapan Baru Cluster Ontario F3/20 <br>
                            Balikpapan Utara, Kota Balikpapan, Kalimantan TImur
            
                        </p>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="contact-info">
                    <div class="contact-icon">
                        <i class="bi bi-telephone-fill"></i>
                    </div>
                    <div>
                        <h5>Telepon / WhatsApp</h5>
                        <p class="text-muted mb-0">0811-5461-990</p>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="contact-info">
                    <div class="contact-icon">
                        <i class="bi bi-envelope-fill"></i>
                    </div>
                    <div>
                        <h5>Email</h5>
                        <p class="text-muted mb-0">mamamteluss@gmail.com</p>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="contact-info">
                    <div class="contact-icon">
                        <i class="bi bi-clock-fill"></i>
                    </div>
                    <div>
                        <h5>Jam Operasional</h5>
                        <p class="text-muted mb-0">
                            Senin - Sabtu: 08.00 - 17.00<br>
                            Minggu: 09.00 - 15.00
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <div class="text-center mt-4">
            <a href="indexproduk.php" class="btn btn-lg" 
               style="background: linear-gradient(135deg, #ff6b9d 0%, #c44569 100%); 
                      color: white; border: none;">
                <i class="bi bi-basket"></i> Lihat Produk Kami
            </a>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php
if ($isLoggedIn) {
    if ($_SESSION['id_role'] == 1) {
        include 'admin_footer.php';
    } else {
        include 'footer.php';
    }
} else {
    include 'footer.php';
}
?>