<?php
session_start();
include 'database.php';
if (!isset($_SESSION['id_user'])) { header("Location: login.php"); exit; }
$userId = intval($_SESSION['id_user']);
$id = intval($_GET['id'] ?? 0);
if ($id <= 0) { header("Location: indexaddress.php"); exit; }

// ambil alamat & pastikan milik user
$stmt = mysqli_prepare($conn, "SELECT * FROM alamat WHERE id_alamat = ? AND user_id = ?");
mysqli_stmt_bind_param($stmt, 'ii', $id, $userId);
mysqli_stmt_execute($stmt);
$res = mysqli_stmt_get_result($stmt);
$al = mysqli_fetch_assoc($res);
mysqli_stmt_close($stmt);
if (!$al) { header("Location: indexaddress.php?msg=" . urlencode("Alamat tidak ditemukan.")); exit; }

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama = trim($_POST['nama_penerima'] ?? '');
    $nohp = trim($_POST['no_hp'] ?? '');
    $prov = trim($_POST['provinsi'] ?? '');
    $kota = trim($_POST['kota'] ?? '');
    $kec = trim($_POST['kecamatan'] ?? '');
    $kodepos = trim($_POST['kode_pos'] ?? '');
    $jalan = trim($_POST['jalan'] ?? '');
    $detail = trim($_POST['detail'] ?? '');
    $lat = isset($_POST['lat']) && $_POST['lat'] !== '' ? floatval($_POST['lat']) : 0.0;
    $lng = isset($_POST['lng']) && $_POST['lng'] !== '' ? floatval($_POST['lng']) : 0.0;
    $is_primary = isset($_POST['is_primary']) ? 1 : 0;

    if ($nama === '' || $jalan === '') { $msg = "Nama & alamat wajib diisi."; }
    else {
        mysqli_begin_transaction($conn);
        try {
            if ($is_primary) {
                $stmt0 = mysqli_prepare($conn, "UPDATE alamat SET is_primary = 0 WHERE user_id = ?");
                mysqli_stmt_bind_param($stmt0, 'i', $userId);
                mysqli_stmt_execute($stmt0);
                mysqli_stmt_close($stmt0);
            }
            $upd = mysqli_prepare($conn, "UPDATE alamat SET nama_penerima=?, no_hp=?, provinsi=?, kota=?, kecamatan=?, kode_pos=?, jalan=?, detail=?, lat=?, lng=?, is_primary=? WHERE id_alamat=? AND user_id=?");
            if (!$upd) throw new Exception("Prepare failed: " . mysqli_error($conn));
            mysqli_stmt_bind_param($upd, 'ssssssssddiii',
                $nama, $nohp, $prov, $kota, $kec, $kodepos, $jalan, $detail,
                $lat, $lng,
                $is_primary,
                $id,
                $userId
            );
            mysqli_stmt_execute($upd);
            mysqli_stmt_close($upd);
            mysqli_commit($conn);
            header("Location: indexaddress.php?msg=" . urlencode("Alamat berhasil diupdate."));
            exit;
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $msg = "Gagal update: " . $e->getMessage();
        }
    }
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8"><title>Edit Alamat</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://unpkg.com/leaflet/dist/leaflet.css"/>
  <style>
    body{background:#fff8f9;color:#222}
    .btn-pink{background:#ff99bb;color:#fff;border:none}
    .btn-pink:hover{background:#ff7aa8}
    .card-custom{box-shadow:0 6px 18px rgba(0,0,0,0.04);border-radius:10px}
    .container{max-width:900px}
    #map{height:360px;border-radius:8px}
    .autocomplete-list { position:relative; }
    .ac-results { position:absolute; z-index:1200; background:#fff; border:1px solid #ddd; width:100%; max-height:260px; overflow:auto; }
    .ac-item{ padding:8px; border-bottom:1px solid #eee; cursor:pointer }
    .ac-item:hover{ background:#f1f1f1 }
  </style>
</head>
<body class="p-3">
<div class="container">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0">Edit Alamat</h4>
    <a href="indexaddress.php" class="btn btn-outline-secondary">Kembali</a>
  </div>

  <?php if ($msg): ?><div class="alert alert-danger"><?= htmlspecialchars($msg) ?></div><?php endif; ?>

  <div class="card p-3 card-custom">
    <form method="post">
      <div class="mb-2">
        <label class="form-label">Nama Penerima</label>
        <input name="nama_penerima" class="form-control" value="<?= htmlspecialchars($al['nama_penerima'] ?? '') ?>" required>
      </div>

      <div class="mb-2">
        <label class="form-label">No. HP</label>
        <input name="no_hp" class="form-control" value="<?= htmlspecialchars($al['no_hp'] ?? '') ?>">
      </div>

      <div class="mb-2">
        <label class="form-label">Alamat (cari / klik peta)</label>
        <div class="autocomplete-list">
          <input id="search" name="jalan" class="form-control" value="<?= htmlspecialchars($al['jalan'] ?? '') ?>" required>
          <div id="results" class="ac-results" style="display:none"></div>
        </div>
        <small class="form-text text-muted">Pilih suggestion atau cari langsung di peta. Klik peta untuk menandai lokasi.</small>
      </div>

      <div id="map" class="mb-3"></div>

      <div class="row g-2 mb-2">
        <div class="col-md-6">
          <label class="form-label">Provinsi</label>
          <input name="provinsi" id="provinsi" class="form-control" value="<?= htmlspecialchars($al['provinsi'] ?? '') ?>">
        </div>
        <div class="col-md-6">
          <label class="form-label">Kota</label>
          <input name="kota" id="kota" class="form-control" value="<?= htmlspecialchars($al['kota'] ?? '') ?>">
        </div>
        <div class="col-md-6">
          <label class="form-label">Kecamatan</label>
          <input name="kecamatan" id="kecamatan" class="form-control" value="<?= htmlspecialchars($al['kecamatan'] ?? '') ?>">
        </div>
        <div class="col-md-6">
          <label class="form-label">Kode Pos</label>
          <input name="kode_pos" id="kode_pos" class="form-control" value="<?= htmlspecialchars($al['kode_pos'] ?? '') ?>">
        </div>
      </div>

      <div class="mb-2">
        <label class="form-label">Detail Lainnya (blok/unit/patok)</label>
        <input name="detail" class="form-control" value="<?= htmlspecialchars($al['detail'] ?? '') ?>">
      </div>

      <div class="form-check mb-3">
        <input type="checkbox" class="form-check-input" id="is_primary" name="is_primary" value="1" <?= $al['is_primary'] ? 'checked' : '' ?>>
        <label class="form-check-label" for="is_primary">Atur sebagai Alamat Utama</label>
      </div>

      <input type="hidden" name="lat" id="lat" value="<?= htmlspecialchars($al['lat'] ?? '') ?>">
      <input type="hidden" name="lng" id="lng" value="<?= htmlspecialchars($al['lng'] ?? '') ?>">

      <div class="d-flex gap-2">
        <button class="btn btn-pink">Simpan Perubahan</button>
        <a href="indexaddress.php" class="btn btn-outline-secondary">Batal</a>
      </div>
    </form>
  </div>
</div>

<!-- Leaflet (search control removed) -->
<script src="https://unpkg.com/leaflet/dist/leaflet.js"></script>

<script>
function debounce(fn, wait){ let t; return function(...args){ clearTimeout(t); t = setTimeout(()=>fn.apply(this,args), wait); } }

// Candidate proxy logic (same as tambahaddress)
const origin = window.location.origin;
const basePath = window.location.pathname.replace(/\/[^\/]*$/, '');
const proxyCandidates = [
  'nominatim_proxy.php',
  '/nominatim_proxy.php',
  origin + basePath + '/nominatim_proxy.php',
  origin + '/nominatim_proxy.php'
];

let workingProxy = null;

async function tryProxyFetch(url, opts = {}) {
  for (let c of proxyCandidates) {
    let proxyUrl;
    if (/^https?:\/\//.test(c)) proxyUrl = c;
    else if (c.startsWith('/')) proxyUrl = origin + c;
    else proxyUrl = window.location.pathname.replace(/\/[^\/]*$/, '') + '/' + c;

    if (!/^https?:\/\//.test(proxyUrl)) {
      proxyUrl = origin + (proxyUrl.startsWith('/') ? proxyUrl : '/' + proxyUrl);
    }

    const fullUrl = proxyUrl + (url.startsWith('?') ? url : '?' + url.replace(/^\?/, ''));
    try {
      const controller = opts.controller || new AbortController();
      const resp = await fetch(fullUrl, { signal: controller.signal, credentials: 'same-origin' });
      if (!resp.ok) {
        console.warn('proxy candidate not ok', proxyUrl, resp.status);
        continue;
      }
      const text = await resp.text();
      try {
        const data = JSON.parse(text);
        workingProxy = proxyUrl;
        return data;
      } catch (e) {
        console.warn('proxy candidate non-JSON', proxyUrl, text.slice(0,200));
        continue;
      }
    } catch (err) {
      console.warn('proxy fetch error for', proxyUrl, err && err.message ? err.message : err);
      continue;
    }
  }
  throw new Error('None of proxy candidates responded with valid JSON');
}

/* initial coords from PHP */
const latField = document.getElementById('lat');
const lngField = document.getElementById('lng');
const initLat = (latField && latField.value) ? parseFloat(latField.value) : -7.2575;
const initLng = (lngField && lngField.value) ? parseFloat(lngField.value) : 112.7521;

const map = L.map('map').setView([initLat, initLng], 15);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
  attribution: '&copy; OpenStreetMap contributors'
}).addTo(map);

const marker = L.marker([initLat, initLng], {draggable:true}).addTo(map);

function setLatLng(lat,lng){
  if (latField) latField.value = lat;
  if (lngField) lngField.value = lng;
}

async function reverseGeocodeAndFill(lat,lng){
  try {
    const q = `reverse=1&lat=${encodeURIComponent(lat)}&lon=${encodeURIComponent(lng)}&format=jsonv2&addressdetails=1`;
    const data = await tryProxyFetch(q);
    if (!data) return;
    if (document.getElementById('search')) document.getElementById('search').value = data.display_name || '';
    const comp = data.address || {};
    if (comp.state) document.getElementById('provinsi').value = comp.state;
    if (comp.city || comp.town || comp.village) document.getElementById('kota').value = comp.city || comp.town || comp.village;
    if (comp.suburb || comp.neighbourhood || comp.county) document.getElementById('kecamatan').value = comp.suburb || comp.neighbourhood || comp.county;
    if (comp.postcode) document.getElementById('kode_pos').value = comp.postcode;
  } catch (e) {
    console.warn('reverseGeocodeAndFill err', e);
  }
}

/* map interactions */
map.on('click', function(e){
  marker.setLatLng(e.latlng);
  setLatLng(e.latlng.lat, e.latlng.lng);
  reverseGeocodeAndFill(e.latlng.lat, e.latlng.lng);
});
marker.on('dragend', function(e){
  const p = e.target.getLatLng();
  setLatLng(p.lat, p.lng);
  reverseGeocodeAndFill(p.lat, p.lng);
});

/* autocomplete input */
const searchInput = document.getElementById('search');
const results = document.getElementById('results');

async function nominatimSearch(q){
  if (!q || q.length < 3) { results.style.display='none'; results.innerHTML=''; return; }
  results.innerHTML = '<div class="ac-item">Searching…</div>'; results.style.display='block';
  const urlParams = `q=${encodeURIComponent(q)}&format=jsonv2&addressdetails=1&limit=8&countrycodes=id`;
  const controller = new AbortController();
  const TIMEOUT = 10000;
  const to = setTimeout(()=>controller.abort(), TIMEOUT);

  try {
    const data = await tryProxyFetch(urlParams, { controller });
    clearTimeout(to);
    if (!Array.isArray(data) || data.length === 0) {
      results.innerHTML = `<div class="ac-item">Tidak ditemukan</div>`;
      return;
    }
    results.innerHTML = '';
    data.forEach(item => {
      const div = document.createElement('div');
      div.className = 'ac-item';
      div.textContent = item.display_name;
      div.dataset.lat = item.lat;
      div.dataset.lon = item.lon;
      div.dataset.raw = JSON.stringify(item);
      div.onclick = function(){
        const lat = parseFloat(this.dataset.lat);
        const lon = parseFloat(this.dataset.lon);
        marker.setLatLng([lat, lon]);
        map.panTo([lat, lon]);
        setLatLng(lat, lon);
        try {
          const it = JSON.parse(this.dataset.raw);
          const comp = it.address || {};
          document.getElementById('provinsi').value = comp.state || '';
          document.getElementById('kota').value = comp.city || comp.town || comp.village || '';
          document.getElementById('kecamatan').value = comp.suburb || comp.neighbourhood || comp.county || '';
          document.getElementById('kode_pos').value = comp.postcode || '';
          searchInput.value = it.display_name || '';
        } catch(e){}
        results.style.display = 'none';
      };
      results.appendChild(div);
    });
    results.style.display = 'block';
  } catch (err) {
    clearTimeout(to);
    console.warn('fetch err', err);
    if (err.name === 'AbortError') results.innerHTML = `<div class="ac-item">Request timeout (try again)</div>`;
    else results.innerHTML = `<div class="ac-item">Network error / proxy unreachable</div>`;
  }
}

searchInput.addEventListener('input', debounce(function(){ nominatimSearch(this.value); }, 300));
document.addEventListener('click', function(e){
  if (!document.querySelector('.autocomplete-list').contains(e.target)) {
    results.style.display = 'none';
  }
});

/* init */
setLatLng(initLat, initLng);
if (initLat && initLng) reverseGeocodeAndFill(initLat, initLng);
</script>
</body>
</html>
