<?php
if (session_status() === PHP_SESSION_NONE) session_start();
include 'database.php';

// Ambil data slideshow aktif
$slides = [];
$slideRes = mysqli_query(
    $conn,
    "SELECT * FROM homepage_slideshow 
     WHERE is_active = 1 
     ORDER BY urutan ASC, created_at DESC"
);
if ($slideRes && mysqli_num_rows($slideRes) > 0) {
    while ($row = mysqli_fetch_assoc($slideRes)) {
        $slides[] = $row;
    }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Mamamteluss Bakery</title>

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">

  <style>
    body { background:#fff; }

    /* Hero slideshow */
    .hero-wrapper {
      position: relative;
      width: 100%;
      height: 600px;
      overflow: hidden;
    }
    .hero-wrapper .carousel-item img {
      width: 100%;
      height: 600px;
      object-fit: cover;
      filter: brightness(0.6);
    }
    .hero-overlay {
      position: absolute;
      top: 50%;
      left: 50%;
      transform: translate(-50%, -50%);
      text-align: center;
      color: #fff;
      text-shadow: 0 2px 6px rgba(0,0,0,0.6);
      padding: 0 15px;
    }
    .hero-overlay h1 {
      font-weight: 700;
      margin-bottom: .5rem;
    }
    .hero-overlay p {
      font-size: 1.1rem;
    }

    @media (max-width: 576px) {
      .hero-wrapper,
      .hero-wrapper .carousel-item img {
        height: 260px;
      }
      .hero-overlay h1 {
        font-size: 1.6rem;
      }
      .hero-overlay p {
        font-size: .95rem;
      }
    }

    .category-card img {
      width:100%;
      height:200px;
      object-fit:cover;
      border-radius:8px;
      background:#f2f2f2;
    }
    .category-card:hover { transform:scale(1.03); transition:0.25s; }
    footer { background:#f8f9fa; padding:30px 0; margin-top:50px; }
  </style>
</head>
<body>

<?php
include 'navbar.php';
?>

<?php if (!empty($slides)): ?>
  <!-- HERO DENGAN SLIDESHOW -->
  <section class="hero-wrapper">
    <div id="heroCarousel" class="carousel slide" data-bs-ride="carousel">
      <div class="carousel-inner">
        <?php
        $isFirst = true;
        foreach ($slides as $s):
            $file = trim($s['gambar']);
            $imgSrc = 'assets/img/default-category.jpg';
            if ($file !== '') {
                // Jika kolom berisi URL penuh
                if (filter_var($file, FILTER_VALIDATE_URL)) {
                    $imgSrc = $file;
                } else {
                    $candidate = 'uploads/slideshow/' . $file;
                    if (file_exists($candidate) && is_file($candidate)) {
                        $imgSrc = $candidate;
                    } elseif (file_exists($file) && is_file($file)) {
                        $imgSrc = $file;
                    }
                }
            }
        ?>
          <div class="carousel-item <?= $isFirst ? 'active' : '' ?>">
            <img src="<?= htmlspecialchars($imgSrc) ?>" alt="Slide Mamamteluss">
          </div>
        <?php
          $isFirst = false;
        endforeach;
        ?>
      </div>

      <?php if (count($slides) > 1): ?>
        <button class="carousel-control-prev" type="button" data-bs-target="#heroCarousel" data-bs-slide="prev">
          <span class="carousel-control-prev-icon" aria-hidden="true"></span>
          <span class="visually-hidden">Previous</span>
        </button>
        <button class="carousel-control-next" type="button" data-bs-target="#heroCarousel" data-bs-slide="next">
          <span class="carousel-control-next-icon" aria-hidden="true"></span>
          <span class="visually-hidden">Next</span>
        </button>
      <?php endif; ?>
    </div>

    <!-- TEKS DI ATAS SLIDESHOW -->
    <div class="hero-overlay">
      <h1>Welcome to Mamamteluss Bakery</h1>
      <p>Freshly baked every day. Choose your favorite cake category.</p>
    </div>
  </section>
<?php else: ?>
  <!-- FALLBACK JIKA BELUM ADA SLIDESHOW -->
  <header class="py-5 text-center bg-light">
    <div class="container">
      <h1 class="fw-bold">Welcome to Mamamteluss Bakery</h1>
      <p class="text-muted">Freshly baked every day. Choose your favorite cake category.</p>
    </div>
  </header>
<?php endif; ?>

<section class="container my-5">
  <h2 class="text-center mb-4 fw-bold">Shop By Categories</h2>

  <div class="row g-4">
    <?php
    // Ambil kategori dari database
    $kategori = mysqli_query($conn, "SELECT id_kategori, nama_kategori, gambar_kategori FROM kategori ORDER BY nama_kategori ASC");
    if ($kategori && mysqli_num_rows($kategori) > 0) {
        while ($row = mysqli_fetch_assoc($kategori)) {
            $gambar_kolom = trim($row['gambar_kategori'] ?? '');
            $gambar = 'assets/img/default-category.jpg';
            if ($gambar_kolom !== '') {
                if (filter_var($gambar_kolom, FILTER_VALIDATE_URL)) {
                    $gambar = $gambar_kolom;
                } else {
                    $candidate = 'uploads/category/' . $gambar_kolom;
                    if (file_exists($candidate) && is_file($candidate)) $gambar = $candidate;
                    elseif (file_exists($gambar_kolom) && is_file($gambar_kolom)) $gambar = $gambar_kolom;
                }
            }
            $nama_kategori = htmlspecialchars($row['nama_kategori']);
            $id_kategori = intval($row['id_kategori']);
            ?>
            <div class="col-md-4">
              <a href="dashboardpelanggan.php?kategori=<?= $id_kategori; ?>" class="text-decoration-none text-dark">
                <div class="category-card shadow-sm p-2">
                  <img src="<?= htmlspecialchars($gambar) ?>" alt="<?= $nama_kategori ?>">
                  <h5 class="mt-3 text-center"><?= $nama_kategori ?></h5>
                </div>
              </a>
            </div>
            <?php
        }
    } else {
        echo "<p class='text-center text-muted'>Belum ada kategori.</p>";
    }
    ?>
  </div>
</section>

<?php
if (file_exists('footer.php')) include 'footer.php';
?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
