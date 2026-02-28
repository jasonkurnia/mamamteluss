<?php
session_start();
include 'database.php';

// Cek apakah user sudah login (opsional)
$isLoggedIn = isset($_SESSION['id_user']);
$userName = $isLoggedIn ? $_SESSION['nama'] : 'Pengunjung';

include 'navbar.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Sosial Media - Mamamteluss</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
<style>
body {
    background: linear-gradient(135deg, #f33168ff 0%, #f476d9ff 100%);
    min-height: 100vh;
    display: flex;
    flex-direction: column;
}

.social-container {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px 20px;
}

.social-card {
    background: white;
    border-radius: 30px;
    padding: 60px 40px;
    box-shadow: 0 20px 60px rgba(0,0,0,0.3);
    text-align: center;
    max-width: 600px;
    width: 100%;
    animation: slideUp 0.6s ease-out;
}

@keyframes slideUp {
    from {
        opacity: 0;
        transform: translateY(30px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.social-title {
    font-size: 2.5rem;
    font-weight: 700;
    color: #333;
    margin-bottom: 15px;
}

.social-subtitle {
    color: #666;
    font-size: 1.2rem;
    margin-bottom: 40px;
}

.social-link-card {
    background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
    border-radius: 20px;
    padding: 30px;
    margin-bottom: 20px;
    transition: all 0.3s ease;
    text-decoration: none;
    display: block;
    color: white;
    position: relative;
    overflow: hidden;
}

.social-link-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: rgba(255, 255, 255, 0.2);
    transition: left 0.5s ease;
}

.social-link-card:hover::before {
    left: 100%;
}

.social-link-card:hover {
    transform: translateY(-5px) scale(1.02);
    box-shadow: 0 15px 40px rgba(245, 87, 108, 0.4);
    color: white;
}

.social-icon {
    font-size: 4rem;
    margin-bottom: 15px;
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0%, 100% {
        transform: scale(1);
    }
    50% {
        transform: scale(1.1);
    }
}

.social-name {
    font-size: 1.8rem;
    font-weight: 600;
    margin-bottom: 10px;
}

.social-handle {
    font-size: 1.3rem;
    opacity: 0.95;
    font-weight: 500;
}

.cta-text {
    margin-top: 30px;
    color: #888;
    font-size: 0.95rem;
}

.divider {
    height: 2px;
    background: linear-gradient(to right, transparent, #ddd, transparent);
    margin: 40px 0;
}

.other-links {
    margin-top: 30px;
}

.other-link-btn {
    display: inline-block;
    padding: 12px 30px;
    margin: 5px;
    border-radius: 25px;
    background: #f8f9fa;
    color: #333;
    text-decoration: none;
    font-weight: 500;
    transition: all 0.3s ease;
    border: 2px solid #e9ecef;
}

.other-link-btn:hover {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border-color: transparent;
    transform: translateY(-2px);
}

.back-home-btn {
    margin-top: 20px;
}

@media (max-width: 768px) {
    .social-card {
        padding: 40px 25px;
    }
    
    .social-title {
        font-size: 2rem;
    }
    
    .social-icon {
        font-size: 3rem;
    }
    
    .social-name {
        font-size: 1.5rem;
    }
    
    .social-handle {
        font-size: 1.1rem;
    }
}

/* Instagram gradient effect */
.instagram-gradient {
    background: linear-gradient(45deg, #f09433 0%, #e6683c 25%, #dc2743 50%, #cc2366 75%, #bc1888 100%);
}

/* WhatsApp green */
.whatsapp-gradient {
    background: linear-gradient(135deg, #25D366 0%, #128C7E 100%);
}


</style>
</head>
<body>

<div class="social-container">
    <div class="social-card">
        <div class="social-title">
            ✨ Find Us On
        </div>
        <div class="social-subtitle">
            Ikuti kami untuk update terbaru, promo spesial, dan konten menarik!
        </div>

        <!-- INSTAGRAM -->
        <a href="https://www.instagram.com/mamamteluss/" target="_blank" rel="noopener noreferrer" 
           class="social-link-card instagram-gradient">
            <div class="social-icon">
                <i class="bi bi-instagram"></i>
            </div>
            <div class="social-name">Instagram</div>
            <div class="social-handle">@mamamteluss</div>
            <small style="opacity: 0.9; display: block; margin-top: 10px;">
                <i class="bi bi-hand-thumbs-up"></i> Lihat foto produk terbaru & promo eksklusif
            </small>
        </a>

        <!-- WHATSAPP (Opsional) -->
        <a href="https://wa.me/628115461990" target="_blank" rel="noopener noreferrer" 
           class="social-link-card whatsapp-gradient">
            <div class="social-icon">
                <i class="bi bi-whatsapp"></i>
            </div>
            <div class="social-name">WhatsApp</div>
            <div class="social-handle">0811-5461-990</div>
            <small style="opacity: 0.9; display: block; margin-top: 10px;">
                <i class="bi bi-chat-dots"></i> Chat langsung untuk pesanan & pertanyaan
            </small>
        </a>

        

        <div class="divider"></div>

        <div class="cta-text">
            <i class="bi bi-heart-fill" style="color: #ff6b9d;"></i>
            Jangan lupa follow & tag kami di foto roti favoritmu!
            <i class="bi bi-heart-fill" style="color: #ff6b9d;"></i>
        </div>

        <div class="other-links">
            <a href="aboutus.php" class="other-link-btn">
                <i class="bi bi-info-circle"></i> Tentang Kami
            </a>
            <a href="dashboardpelanggan.php" class="other-link-btn">
                <i class="bi bi-basket"></i> Lihat Produk
            </a>
        </div>

        <?php if ($isLoggedIn): ?>
            <div class="back-home-btn">
                <a href="<?= $_SESSION['id_role'] == 1 ? 'dashboardadmin.php' : 'indexuser.php' ?>" 
                   class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left"></i> Kembali ke Dashboard
                </a>
            </div>
        <?php else: ?>
            <div class="back-home-btn">
                <a href="index.php" class="btn btn-outline-secondary">
                    <i class="bi bi-house"></i> Kembali ke Beranda
                </a>
            </div>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Optional: Track clicks for analytics
document.querySelectorAll('.social-link-card').forEach(card => {
    card.addEventListener('click', function(e) {
        const platform = this.querySelector('.social-name').textContent;
        console.log('User clicked: ' + platform);
        
        // Optional: Send to analytics
        // gtag('event', 'social_click', { 'platform': platform });
    });
});
</script>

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