<?php
// tambahaddress.php (Leaflet + Nominatim via nominatim_proxy.php - search control on map removed)
session_start();
include 'database.php';
if (!isset($_SESSION['id_user'])) {
    header("Location: login.php"); exit;
}
$userId = intval($_SESSION['id_user']);
$msg = '';

// proses POST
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

    if ($nama === '' || $jalan === '') {
        $msg = "Nama dan alamat (jalan) wajib diisi.";
    } else {
        mysqli_begin_transaction($conn);
        try {
            if ($is_primary) {
                $stmt0 = mysqli_prepare($conn, "UPDATE alamat SET is_primary = 0 WHERE user_id = ?");
                mysqli_stmt_bind_param($stmt0, 'i', $userId);
                mysqli_stmt_execute($stmt0);
                mysqli_stmt_close($stmt0);
            }
            $ins = mysqli_prepare($conn, "INSERT INTO alamat (user_id, nama_penerima, no_hp, provinsi, kota, kecamatan, kode_pos, jalan, detail, lat, lng, is_primary, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
            if (!$ins) throw new Exception("Prepare failed: " . mysqli_error($conn));
            mysqli_stmt_bind_param($ins, 'issssssssddi',
                $userId,
                $nama,
                $nohp,
                $prov,
                $kota,
                $kec,
                $kodepos,
                $jalan,
                $detail,
                $lat,
                $lng,
                $is_primary
            );
            mysqli_stmt_execute($ins);
            mysqli_stmt_close($ins);
            mysqli_commit($conn);
            header("Location: indexaddress.php?msg=" . urlencode("Alamat berhasil ditambahkan."));
            exit;
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $msg = "Gagal menyimpan alamat: " . $e->getMessage();
        }
    }
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8"><title>Tambah Alamat</title>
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
    <h4 class="mb-0">Tambah Alamat Baru</h4>
    <a href="indexaddress.php" class="btn btn-outline-secondary">Kembali</a>
  </div>

  <?php if ($msg): ?><div class="alert alert-danger"><?= htmlspecialchars($msg) ?></div><?php endif; ?>

  <div class="card p-3 card-custom">
    <form method="post">
      <div class="mb-2">
        <label class="form-label">Nama Penerima</label>
        <input name="nama_penerima" class="form-control" required>
      </div>

      <div class="mb-2">
        <label class="form-label">No. HP</label>
        <input name="no_hp" class="form-control">
      </div>

      <div class="mb-2">
        <label class="form-label">Alamat (cari / klik peta)</label>
        <div class="autocomplete-list">
          <input id="search" name="jalan" class="form-control" placeholder="Ketik alamat..." autocomplete="off" required>
          <div id="results" class="ac-results" style="display:none"></div>
        </div>
        <small class="form-text text-muted">Pilih suggestion atau cari langsung di peta. Klik peta untuk menandai lokasi.</small>
      </div>

      <div id="map" class="mb-3"></div>

      <div class="row g-2 mb-2">
        <div class="col-md-6">
          <label class="form-label">Provinsi</label>
          <input name="provinsi" id="provinsi" class="form-control">
        </div>
        <div class="col-md-6">
          <label class="form-label">Kota</label>
          <input name="kota" id="kota" class="form-control">
        </div>
        <div class="col-md-6">
          <label class="form-label">Kecamatan</label>
          <input name="kecamatan" id="kecamatan" class="form-control">
        </div>
        <div class="col-md-6">
          <label class="form-label">Kode Pos</label>
          <input name="kode_pos" id="kode_pos" class="form-control">
        </div>
      </div>

      <div class="mb-2">
        <label class="form-label">Detail Lainnya (blok/unit/patok)</label>
        <input name="detail" class="form-control">
      </div>

      <div class="form-check mb-3">
        <input type="checkbox" class="form-check-input" id="is_primary" name="is_primary" value="1">
        <label class="form-check-label" for="is_primary">Atur sebagai Alamat Utama</label>
      </div>

      <input type="hidden" name="lat" id="lat" value="">
      <input type="hidden" name="lng" id="lng" value="">

      <div class="d-flex gap-2">
        <button class="btn btn-pink">Simpan Alamat</button>
        <a href="indexaddress.php" class="btn btn-outline-secondary">Batal</a>
      </div>
    </form>
  </div>
</div>

<!-- Leaflet -->
<script src="https://unpkg.com/leaflet/dist/leaflet.js"></script>

<script>
function debounce(fn, wait){ let t; return function(...args){ clearTimeout(t); t = setTimeout(()=>fn.apply(this,args), wait); } }

/* Proxy: selalu ke nominatim_proxy.php di folder yang sama */
async function tryProxyFetch(url, opts = {}) {
  const controller = opts.controller || new AbortController();
  let base = window.location.origin + window.location.pathname.replace(/\/[^\/]*$/, "");
  let proxyUrl = base + "/nominatim_proxy.php";
  const fullUrl = proxyUrl + (url.startsWith("?") ? url : "?" + url.replace(/^\?/, ""));

  const resp = await fetch(fullUrl, {
    credentials: "same-origin",
    signal: controller.signal
  });

  const text = await resp.text();
  let json;
  try {
    json = JSON.parse(text);
  } catch(e) {
    json = { raw: text };
  }

  if (!resp.ok) {
    console.error("Proxy returned error status", resp.status, json);
    // lempar error berisi status supaya bisa dibedakan di luar
    const err = new Error("Proxy error " + resp.status);
    err.status = resp.status;
    err.payload = json;
    throw err;
  }

  return json;
}

/* Default coords (Surabaya) */
const defaultLat = -7.2575, defaultLng = 112.7521;
const map = L.map('map').setView([defaultLat, defaultLng], 13);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
  attribution: '&copy; OpenStreetMap contributors'
}).addTo(map);

const marker = L.marker([defaultLat, defaultLng], { draggable:true }).addTo(map);

function setLatLng(lat,lng){
  document.getElementById('lat').value = lat;
  document.getElementById('lng').value = lng;
}

/* Reverse geocode: kalau 503, diam saja (jangan ganggu user) */
async function reverseGeocodeAndFill(lat,lng){
  try {
    const q = `reverse=1&lat=${encodeURIComponent(lat)}&lon=${encodeURIComponent(lng)}&format=jsonv2&addressdetails=1`;
    const data = await tryProxyFetch(q);
    if (!data || data.error) {
      console.warn("reverse geocode failed", data);
      return;
    }
    document.getElementById('search').value = data.display_name || "";
    const comp = data.address || {};
    document.getElementById('provinsi').value =
      comp.state || "";
    document.getElementById('kota').value =
      comp.city || comp.town || comp.village || "";
    document.getElementById('kecamatan').value =
      comp.suburb || comp.neighbourhood || comp.county || "";
    document.getElementById('kode_pos').value =
      comp.postcode || "";
  } catch (e) {
    console.warn("reverseGeocodeAndFill error", e);
    // tidak perlu alert, cukup diam (user masih bisa input manual)
  }
}

/* Map events */
map.on("click", function(e){
  marker.setLatLng(e.latlng);
  setLatLng(e.latlng.lat, e.latlng.lng);
  reverseGeocodeAndFill(e.latlng.lat, e.latlng.lng);
});

marker.on("dragend", function(e){
  const p = e.target.getLatLng();
  setLatLng(p.lat, p.lng);
  reverseGeocodeAndFill(p.lat, p.lng);
});

/* Autocomplete Search */
const searchInput = document.getElementById("search");
const results = document.getElementById("results");

async function nominatimSearch(q){
  if (!q || q.length < 3) {
    results.style.display="none";
    results.innerHTML="";
    return;
  }

  results.style.display = "block";
  results.innerHTML = `<div class="ac-item">Mencari...</div>`;

  const controller = new AbortController();
  setTimeout(()=>controller.abort(), 10000);

  try {
    const urlParams = `q=${encodeURIComponent(q)}&format=jsonv2&addressdetails=1&limit=8&countrycodes=id`;
    const data = await tryProxyFetch(urlParams, {controller});

    if (!Array.isArray(data) || data.length === 0) {
      results.innerHTML = `<div class="ac-item">Tidak ditemukan</div>`;
      return;
    }

    results.innerHTML = "";
    data.forEach(item=>{
      const div = document.createElement("div");
      div.className = "ac-item";
      div.textContent = item.display_name;
      div.onclick = function(){
        const lat = parseFloat(item.lat);
        const lon = parseFloat(item.lon);

        marker.setLatLng([lat, lon]);
        map.panTo([lat, lon]);
        setLatLng(lat, lon);

        const comp = item.address || {};
        document.getElementById('provinsi').value =
          comp.state || "";
        document.getElementById('kota').value =
          comp.city || comp.town || comp.village || "";
        document.getElementById('kecamatan').value =
          comp.suburb || comp.neighbourhood || comp.county || "";
        document.getElementById('kode_pos').value =
          comp.postcode || "";
        searchInput.value = item.display_name;
        results.style.display = "none";
      };
      results.appendChild(div);
    });

  } catch(err){
    console.warn("nominatimSearch error", err);

    // khusus kalau 503 dari Nominatim, kasih message jelas
    if (err.status === 503) {
      results.innerHTML = `<div class="ac-item">
        Layanan pencarian alamat sedang tidak tersedia (503).<br>
        Kamu masih bisa klik peta & isi alamat manual.
      </div>`;
    } else {
      results.innerHTML = `<div class="ac-item">Network error / proxy bermasalah</div>`;
    }
  }
}

/* event listeners */
searchInput.addEventListener("input", debounce(function(){
  nominatimSearch(this.value);
}, 350));

document.addEventListener("click", function(e){
  const ac = document.querySelector(".autocomplete-list");
  if (ac && !ac.contains(e.target)) {
    results.style.display="none";
  }
});

/* init default state */
setLatLng(defaultLat, defaultLng);
// PENTING: jangan auto reverse geocode di awal, karena ini yang langsung kena 503
// reverseGeocodeAndFill(defaultLat, defaultLng);
</script>


</body>
</html>
