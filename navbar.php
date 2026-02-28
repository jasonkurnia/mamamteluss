<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// attempt to include database connection if available (silently ignore if not)
$db_available = false;
if (file_exists(__DIR__ . '/database.php')) {
    require_once __DIR__ . '/database.php';
    if (isset($conn) && $conn instanceof mysqli) $db_available = true;
}

// Hitung item cart
$cartCount = 0;
if (isset($_SESSION['cart']) && is_array($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $c) {
        $cartCount += (int)($c['qty'] ?? 0);
    }
}

// Default avatar (relative path)
$avatarSmall = 'assets/img/default-avatar.png';
$displayName = isset($_SESSION['nama']) ? htmlspecialchars($_SESSION['nama']) : '';

if (isset($_SESSION['id_user']) && $db_available) {
    $userId = intval($_SESSION['id_user']);
    $stmt = mysqli_prepare($conn, "SELECT IFNULL(avatar,'') AS avatar, nama FROM user WHERE id_user = ? LIMIT 1");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
        if ($row) {
            // prefer DB-stored name (keamanan: jangan override session jika empty)
            if (!empty($row['nama'])) $displayName = htmlspecialchars($row['nama']);

            $candidate = trim($row['avatar'] ?? '');
            if ($candidate !== '') {
                // jika URL penuh
                if (filter_var($candidate, FILTER_VALIDATE_URL)) {
                    $avatarSmall = $candidate;
                } else {
                    // kemungkinan path relatif: coba beberapa lokasi
                    $c1 = __DIR__ . '/' . $candidate; // e.g. "/var/www/.../uploads/avatars/..."
                    $c2 = __DIR__ . '/uploads/avatars/' . basename($candidate);
                    $c3 = $candidate; // maybe already web path like "uploads/avatars/x.jpg"

                    if (file_exists($c2) && is_file($c2)) {
                        $avatarSmall = 'uploads/avatars/' . basename($candidate);
                    } elseif (file_exists($c1) && is_file($c1)) {
                        // convert server path to web path if under document root
                        if (strpos($c1, $_SERVER['DOCUMENT_ROOT']) === 0) {
                            $web = str_replace($_SERVER['DOCUMENT_ROOT'], '', $c1);
                            $avatarSmall = ltrim($web, '/\\');
                        } else {
                            // fallback to candidate as-is (may not load if path not web-accessible)
                            $avatarSmall = $candidate;
                        }
                    } elseif (file_exists($c3) && is_file($c3)) {
                        $avatarSmall = $c3;
                    } else {
                        // keep default
                    }
                }
            }
        }
    }
}

// sanitize avatar url for output
function esc_attr($s) { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
?>
<nav class="navbar navbar-expand-lg shadow-sm"
     style="position: sticky; top: 0; z-index: 1050; background-color: #ffffff;">
    <div class="container">
        <!-- LOGO -->
        <a class="navbar-brand d-flex align-items-center" href="index.php">
            <img src="assets/img/logo.png" alt="Mamamteluss Logo" style="height: 70px;">
        </a>

        <!-- TOGGLER MOBILE -->
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>

        <!-- NAV MENU -->
        <div class="collapse navbar-collapse" id="navbarNav">
            <!-- MENU TENGAH -->
            <ul class="navbar-nav mx-auto">
                <li class="nav-item"><a class="nav-link fw-semibold" href="dashboardpelanggan.php">Menu</a></li>
                <li class="nav-item"><a class="nav-link fw-semibold" href="social.php">Social</a></li>
                <li class="nav-item"><a class="nav-link fw-semibold" href="aboutus.php">About Us</a></li>
            </ul>

            <!-- MENU KANAN (CART + USER) -->
            <div class="d-flex align-items-center">

                <!-- CART -->
                <a href="cart.php" class="btn btn-outline-secondary me-2 position-relative" title="Keranjang">
                    <i class="bi bi-cart3 fs-5"></i>
                    <?php if ($cartCount > 0): ?>
                        <span class="badge bg-danger position-absolute top-0 start-100 translate-middle rounded-pill">
                            <?= (int)$cartCount ?>
                        </span>
                    <?php endif; ?>
                </a>

                <!-- USER LOGIN DROPDOWN -->
                <?php if (isset($_SESSION['id_user'])): ?>
                    <div class="dropdown">
                        <button class="btn btn-dark dropdown-toggle d-flex align-items-center gap-2"
                                type="button" id="userMenuBtn" data-bs-toggle="dropdown" aria-expanded="false">
                            <img src="<?= esc_attr($avatarSmall) ?>" alt="avatar" style="width:32px;height:32px;object-fit:cover;border-radius:50%;border:1px solid rgba(255,255,255,0.15)">
                            <span><?= $displayName ?></span>
                        </button>

                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userMenuBtn">
                            <li><a class="dropdown-item" href="profile.php"><i class="bi bi-person-circle me-2"></i> Profile</a></li>
                            <li><a class="dropdown-item" href="ongoingpesanan.php"><i class="bi bi-clock-history me-2"></i> On Going Transaction</a></li>
                            <li><a class="dropdown-item" href="historypesanan.php"><i class="bi bi-list-check me-2"></i> History Transaction</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i> Logout</a></li>
                        </ul>
                    </div>
                <?php else: ?>
                    <a href="login.php" class="btn btn-dark" title="Login"><i class="bi bi-person"></i></a>
                <?php endif; ?>

            </div>
        </div>
    </div>
</nav>
