<?php
session_start();
include 'database.php';

if (!isset($_SESSION['id_user'])) {
    header("Location: login.php");
    exit;
}
$userId = intval($_SESSION['id_user']);

// SET PRIMARY HANDLER: harus diproses sebelum ada output HTML
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['set_primary'])) {
    $aid = intval($_POST['set_primary']);
    // pastikan alamat milik user
    $s = mysqli_prepare($conn, "SELECT id_alamat FROM alamat WHERE id_alamat = ? AND user_id = ?");
    mysqli_stmt_bind_param($s, 'ii', $aid, $userId);
    mysqli_stmt_execute($s);
    $resS = mysqli_stmt_get_result($s);
    $rowS = mysqli_fetch_assoc($resS);
    mysqli_stmt_close($s);
    if ($rowS) {
        mysqli_begin_transaction($conn);
        // set semua alamat user jadi bukan utama
        $safeUserId = intval($userId);
        mysqli_query($conn, "UPDATE alamat SET is_primary = 0 WHERE user_id = $safeUserId");
        $upd = mysqli_prepare($conn, "UPDATE alamat SET is_primary = 1 WHERE id_alamat = ? AND user_id = ?");
        mysqli_stmt_bind_param($upd, 'ii', $aid, $userId);
        mysqli_stmt_execute($upd);
        mysqli_stmt_close($upd);
        mysqli_commit($conn);
        header("Location: indexaddress.php?msg=" . urlencode("Alamat utama diperbarui."));
        exit;
    } else {
        header("Location: indexaddress.php?msg=" . urlencode("Alamat tidak ditemukan."));
        exit;
    }
}
// END handler 

$msg = isset($_GET['msg']) ? htmlspecialchars($_GET['msg']) : '';

// ambil alamat user
$stmt = mysqli_prepare($conn, "SELECT * FROM alamat WHERE user_id = ? ORDER BY is_primary DESC, created_at DESC");
mysqli_stmt_bind_param($stmt, 'i', $userId);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$addresses = [];
while ($r = mysqli_fetch_assoc($res)) $addresses[] = $r;
mysqli_stmt_close($stmt);

// buat array js untuk maps (hanya id + lat + lng)
$mapData = [];
foreach ($addresses as $a) {
    $lat = isset($a['lat']) ? trim($a['lat']) : '';
    $lng = isset($a['lng']) ? trim($a['lng']) : '';
    if ($lat !== '' && $lng !== '' && is_numeric($lat) && is_numeric($lng)) {
        $mapData[] = [
            'id' => $a['id_alamat'],
            'lat' => (float)$lat,
            'lng' => (float)$lng,
        ];
    }
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Alamat Saya</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://unpkg.com/leaflet/dist/leaflet.css"/>
  <style>
    :root{
      --pink:#ff99bb;
      --pink-strong:#ff7aa8;
      --bg:#fff8f9;
      --muted:#6b3b3b;
    }
    body{background:var(--bg);color:#222;font-family:system-ui,Segoe UI,Roboto,Helvetica,Arial;}
    .container{max-width:980px}
    .card-custom{box-shadow:0 6px 18px rgba(0,0,0,0.04);border-radius:12px}
    .addr-item{padding:16px;border-bottom:1px solid #f0e6eb;display:flex;gap:12px;align-items:flex-start}
    .addr-left{flex:1;min-width:0}
    /* tombol area sekarang flex agar tombol sejajar */
    .addr-right{
      display:flex;
      flex-direction:row;
      gap:8px;
      align-items:center;
      justify-content:flex-end;
      white-space:nowrap;
    }
    /* pastikan form & link di dalam .addr-right tidak menjadi block */
    .addr-right > form,
    .addr-right > a,
    .addr-right > button {
      display:inline-flex;
      align-items:center;
      gap:6px;
      margin:0;
      padding:0;
      border:none;
      background:none;
    }
    /* atur tombol supaya rapi */
    .addr-right .btn {
      display:inline-flex;
      align-items:center;
      justify-content:center;
    }

    .btn-pink{background:var(--pink);color:#fff;border:none}
    .btn-pink:hover{background:var(--pink-strong);color:#fff}
    .map-thumb{width:220px;height:140px;border-radius:8px;overflow:hidden;border:1px solid #eee}
    .meta-small{font-size:0.9rem;color:#555}
    h4.title-centered{text-align:center;margin-bottom:8px;color:var(--muted)}
    .top-left-back{position:fixed;left:16px;top:12px;z-index:1100}
    /* Floating central add button */
    .floating-add{
      position:fixed;
      left:50%;
      transform:translateX(-50%);
      bottom:18px;
      z-index:1200;
      box-shadow:0 8px 20px rgba(0,0,0,0.12);
      border-radius:28px;
      padding:10px 18px;
      display:flex;
      gap:8px;
      align-items:center;
      background:var(--pink);
      color:#fff;
      text-decoration:none;
      font-weight:600;
    }
    .floating-add i{font-size:1.1rem}
    .badge-utama{background:#e83e8c;color:#fff;padding:6px 8px;border-radius:6px;font-size:0.8rem}
    @media (max-width:767px){
      .addr-item{flex-direction:column;gap:10px}
      .map-thumb{width:100%;height:180px}
      .addr-right{text-align:left;justify-content:flex-start;flex-wrap:wrap}
    }
  </style>
</head>
<body class="p-3">
  <!-- Back button top-left -->
  <div class="top-left-back">
    <a href="profile.php" class="btn btn-outline-secondary">&larr; Back</a>
  </div>

  <div class="container">
    <h4 class="title-centered">Alamat Saya</h4>

    <?php if ($msg): ?>
      <div class="alert alert-info"><?= $msg ?></div>
    <?php endif; ?>

    <div class="card card-custom">
      <?php if (empty($addresses)): ?>
        <div class="p-4 text-center text-muted">Belum ada alamat. Tambah alamat baru untuk memudahkan pengiriman.</div>
      <?php else: ?>
        <?php foreach($addresses as $a): 
            $id = intval($a['id_alamat']);
            $nama = htmlspecialchars($a['nama_penerima'] ?? $_SESSION['nama'] ?? '');
            $nohp = htmlspecialchars($a['no_hp'] ?? '');
            $jalan = nl2br(htmlspecialchars($a['jalan'] ?? ''));
            $detail = htmlspecialchars($a['detail'] ?? '');
            $kecamatan = htmlspecialchars($a['kecamatan'] ?? '');
            $kota = htmlspecialchars($a['kota'] ?? '');
            $prov = htmlspecialchars($a['provinsi'] ?? '');
            $kodepos = htmlspecialchars($a['kode_pos'] ?? '');
            $is_primary = (bool)$a['is_primary'];
            $lat = isset($a['lat']) ? trim($a['lat']) : '';
            $lng = isset($a['lng']) ? trim($a['lng']) : '';
            $hasCoords = ($lat !== '' && $lng !== '' && is_numeric($lat) && is_numeric($lng));
        ?>
          <div class="addr-item">
            <div class="addr-left">
              <div style="display:flex;gap:12px;align-items:flex-start">
                <?php if ($hasCoords): ?>
                  <div class="map-thumb" id="map-thumb-<?= $id ?>"></div>
                <?php endif; ?>

                <div style="min-width:0">
                  <div style="display:flex;gap:8px;align-items:center">
                    <strong style="font-size:1rem"><?= $nama ?></strong>
                    <?php if ($is_primary): ?><span class="badge-utama">Utama</span><?php endif; ?>
                  </div>
                  <div class="meta-small"><?= $nohp ?></div>
                  <div class="mt-2 text-muted" style="font-size:0.95rem">
                    <?= $jalan ?>
                    <?php if ($detail): ?><br><small>(<?= $detail ?>)</small><?php endif; ?>
                    <br>
                    <?= strtoupper(trim($kecamatan . ($kota? ', '.$kota:'') . ($prov? ', '.$prov:'') . ($kodepos? ' — '.$kodepos:''))) ?>
                  </div>
                  <?php if ($hasCoords): ?>
                    <div class="mt-2 meta-small text-muted">Lat: <?= htmlspecialchars($lat) ?>, Lng: <?= htmlspecialchars($lng) ?></div>
                  <?php endif; ?>
                </div>
              </div>
            </div>

            <div class="addr-right">
              <a href="editaddress.php?id=<?= $id ?>" class="btn btn-sm btn-outline-secondary">Edit</a>

              <form method="post" action="deleteaddress.php" style="display:inline;" onsubmit="return confirm('Hapus alamat ini?');">
                <input type="hidden" name="id" value="<?= $id ?>">
                <button class="btn btn-sm btn-danger">Hapus</button>
              </form>

              <?php if (!$is_primary): ?>
                <form method="post" action="indexaddress.php" style="display:inline;">
                  <input type="hidden" name="set_primary" value="<?= $id ?>">
                  <button class="btn btn-sm btn-pink">Set Utama</button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

  <!-- Floating add button center-bottom -->
  <a href="tambahaddress.php" class="floating-add" title="Tambah Alamat Baru">
    <i style="font-weight:700">+</i> <span style="margin-left:6px;">Tambah Alamat Baru</span>
  </a>

  <!-- include Leaflet -->
  <script src="https://unpkg.com/leaflet/dist/leaflet.js"></script>

  <script>
    // Data dari PHP untuk inisialisasi peta mini
    const mapData = <?= json_encode($mapData, JSON_NUMERIC_CHECK) ?>;

    // Fungsi buat peta mini setiap alamat
    (function(){
      if (!mapData || !Array.isArray(mapData) || mapData.length === 0) return;

      mapData.forEach(item => {
        try {
          const id = item.id;
          const lat = parseFloat(item.lat);
          const lng = parseFloat(item.lng);
          const elId = 'map-thumb-' + id;
          const el = document.getElementById(elId);
          if (!el) return;
          // create leaflet map
          const m = L.map(elId, {
            center: [lat, lng],
            zoom: 15,
            dragging: false,
            scrollWheelZoom: false,
            doubleClickZoom: false,
            boxZoom: false,
            keyboard: false,
            zoomControl: false,
            attributionControl: false
          });
          L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19
          }).addTo(m);
          L.marker([lat, lng]).addTo(m);
          // prevent interaction on mobile as well
          el.style.pointerEvents = 'none';
        } catch(e){
          console.warn('map init error', e);
        }
      });
    })();
  </script>

</body>
</html>
