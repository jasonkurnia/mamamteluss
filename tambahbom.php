<?php
session_start();
include 'database.php';

$errors = [];
$success = null;

// Ambil daftar produk, bahan, satuan
$prodRes = $conn->query("SELECT id_produk, nama_produk FROM produk ORDER BY nama_produk ASC");
$produkList = $prodRes ? $prodRes->fetch_all(MYSQLI_ASSOC) : [];

$bhRes = $conn->query("SELECT id_bahan, nama_bahan FROM bahan_baku ORDER BY nama_bahan ASC");
$bahanList = $bhRes ? $bhRes->fetch_all(MYSQLI_ASSOC) : [];

$satRes = $conn->query("SELECT id_satuan, nama_satuan, konversi_to_base FROM satuan ORDER BY id_satuan ASC");
$satuanList = $satRes ? $satRes->fetch_all(MYSQLI_ASSOC) : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_bom'])) {
    // Simpan BoM 
    $id_produk = intval($_POST['id_produk'] ?? 0);
    $jumlah_per_batch_raw = $_POST['jumlah_per_batch'] ?? '1';
    $jumlah_per_batch = floatval(str_replace(',', '.', $jumlah_per_batch_raw));
    $estimasi_menit = intval($_POST['estimasi_waktu_menit'] ?? 0);
    $catatan = trim($_POST['catatan'] ?? '');

    $bahan_ids = $_POST['bahan_id'] ?? [];
    $qtys = $_POST['qty'] ?? [];
    $satuan_ids = $_POST['satuan_id'] ?? [];

    if ($id_produk <= 0) $errors[] = "Pilih produk.";
    if ($jumlah_per_batch <= 0) $errors[] = "Jumlah produksi per batch harus > 0.";

    $items = [];
    for ($i=0; $i<count($bahan_ids); $i++) {
        $bid = intval($bahan_ids[$i]);
        $qty_raw = $qtys[$i] ?? '0';
        $qty = floatval(str_replace(',', '.', $qty_raw)); // qty = per 1 unit produk
        $sid = intval($satuan_ids[$i] ?? 0);
        if ($bid <= 0) continue;
        if ($qty <= 0) { $errors[] = "Qty bahan harus > 0."; break; }
        if ($sid <= 0) { $errors[] = "Pilih satuan untuk setiap item."; break; }
        $items[] = ['id_bahan'=>$bid,'qty'=>$qty,'satuan_id'=>$sid];
    }
    if (empty($items)) $errors[] = "Tambahkan minimal 1 bahan untuk BoM.";

    if (empty($errors)) {
        $conn->begin_transaction();
        try {
            $now = date('Y-m-d H:i:s');
            $stmt = $conn->prepare("INSERT INTO bom (id_produk, jumlah_per_batch, estimasi_waktu_menit, catatan, created_at) VALUES (?, ?, ?, ?, ?)");
            if (!$stmt) throw new Exception("Prepare master failed: " . $conn->error);
            $stmt->bind_param("idiss", $id_produk, $jumlah_per_batch, $estimasi_menit, $catatan, $now);
            if (!$stmt->execute()) throw new Exception("Execute master failed: " . $stmt->error);
            $id_bom = $conn->insert_id;
            $stmt->close();

            $stmtDetail = $conn->prepare("INSERT INTO bom_detail (id_bom, id_bahan, qty, satuan_id) VALUES (?, ?, ?, ?)");
            if (!$stmtDetail) throw new Exception("Prepare detail failed: " . $conn->error);

            foreach ($items as $it) {
                // qty di sini adalah qty per 1 unit produk
                $stmtDetail->bind_param("iidi", $id_bom, $it['id_bahan'], $it['qty'], $it['satuan_id']);
                if (!$stmtDetail->execute()) throw new Exception("Execute detail failed: " . $stmtDetail->error);
            }
            $stmtDetail->close();

            $conn->commit();
            header("Location: indexbom.php");
            exit;
        } catch (Exception $e) {
            $conn->rollback();
            $errors[] = "Gagal menyimpan: " . $e->getMessage();
        }
    }
}
include 'admin_header.php';
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Tambah BoM</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{background:#fff8f9}
.container-card{max-width:1100px;margin:28px auto;padding:12px}
.card{border-radius:12px;box-shadow:0 6px 18px rgba(0,0,0,0.06)}
.btn-pink{background:#ff99bb;color:#fff;border:none}
.small-muted{color:#666}
#costArea{min-height:70px}
</style>
</head>
<body>
<div class="container-card">
    <a href="indexbom.php" class="btn btn-outline-secondary mb-3">&larr; Back</a>

    <div class="card p-4">
        <h4>Tambah BoM</h4>

        <?php if ($errors): ?>
            <div class="alert alert-danger"><ul class="mb-0"><?php foreach($errors as $e) echo "<li>".htmlspecialchars($e)."</li>"; ?></ul></div>
        <?php endif; ?>

        <form method="POST" id="formBom" novalidate>
            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label">Produk</label>
                    <select name="id_produk" class="form-control" required>
                        <option value="">-- Pilih produk --</option>
                        <?php foreach($produkList as $p): ?>
                            <option value="<?= intval($p['id_produk']) ?>" <?= (isset($_POST['id_produk']) && $_POST['id_produk']==$p['id_produk']) ? 'selected' : '' ?>><?= htmlspecialchars($p['nama_produk']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Jumlah produksi per batch</label>
                    <input type="number" step="any" name="jumlah_per_batch" id="jumlah_per_batch" class="form-control" value="<?= htmlspecialchars($_POST['jumlah_per_batch'] ?? '1') ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Estimasi Waktu (menit) per batch</label>
                    <input type="number" name="estimasi_waktu_menit" class="form-control" value="<?= htmlspecialchars($_POST['estimasi_waktu_menit'] ?? '0') ?>">
                </div>
            </div>

            <div class="mb-3">
                <table class="table table-bordered">
                    <thead class="table-light">
                        <tr>
                            <th>Bahan</th>
                            <th width="140">Qty (per unit)</th>
                            <th width="160">Satuan</th>
                            <th width="80"><button type="button" id="addRow" class="btn btn-sm btn-success">Tambah Bahan</button></th>
                        </tr>
                    </thead>
                    <tbody id="itemsBody"></tbody>
                </table>
            </div>

            <div class="mb-3">
                <label class="form-label">Catatan (opsional)</label>
                <textarea name="catatan" class="form-control" rows="3"><?= htmlspecialchars($_POST['catatan'] ?? '') ?></textarea>
            </div>

            <div class="mb-3">
                <h6>Estimasi Biaya Produksi</h6>
                <div id="costArea" class="p-2 bg-white border">
                    <small class="text-muted">Tekan <strong>Hitung biaya sebelum simpan</strong> untuk melihat estimasi biaya per unit & per batch (mengambil harga beli terbaru dari database).</small>
                </div>
                <div class="mt-2 d-flex gap-2">
                    <button type="button" id="calcCostBtn" class="btn btn-outline-primary">Hitung biaya sebelum simpan</button>
                    <button type="submit" name="save_bom" class="btn btn-pink">Simpan BoM</button>
                </div>
            </div>

        </form>
    </div>
</div>

<script>
// Data dari server
const bahanList = <?= json_encode($bahanList, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
const satuanList = <?= json_encode($satuanList, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;

const itemsBody = document.getElementById('itemsBody');
const addRowBtn = document.getElementById('addRow');
const calcBtn = document.getElementById('calcCostBtn');
const costArea = document.getElementById('costArea');
const jumlahPerBatchInput = document.getElementById('jumlah_per_batch');

addRowBtn.addEventListener('click', ()=> addRow());
function addRow(pref = {}) {
    const tr = document.createElement('tr');

    const bahanSel = document.createElement('select');
    bahanSel.className = 'form-control';
    bahanSel.name = 'bahan_id[]';
    bahanSel.required = true;
    bahanSel.innerHTML = '<option value="">-- Pilih bahan --</option>';
    bahanList.forEach(b => {
        const opt = document.createElement('option');
        opt.value = b.id_bahan;
        opt.text = b.nama_bahan;
        bahanSel.appendChild(opt);
    });
    if (pref.id_bahan) bahanSel.value = pref.id_bahan;

    const qtyInput = document.createElement('input');
    qtyInput.type = 'number';
    qtyInput.setAttribute('step','any');
    qtyInput.min = '0.0001';
    qtyInput.name = 'qty[]';
    qtyInput.className = 'form-control';
    qtyInput.value = (typeof pref.qty !== 'undefined') ? pref.qty : 0;

    const satuanSel = document.createElement('select');
    satuanSel.className = 'form-control';
    satuanSel.name = 'satuan_id[]';
    satuanSel.required = true;
    satuanSel.innerHTML = '<option value="">-- Pilih satuan --</option>';
    satuanList.forEach(s => {
        const opt = document.createElement('option');
        opt.value = s.id_satuan;
        opt.text = s.nama_satuan;
        satuanSel.appendChild(opt);
    });
    if (pref.satuan_id) satuanSel.value = pref.satuan_id;

    const removeBtn = document.createElement('button');
    removeBtn.type = 'button';
    removeBtn.className = 'btn btn-sm btn-danger';
    removeBtn.textContent = 'Hapus';
    removeBtn.addEventListener('click', ()=> tr.remove());

    tr.innerHTML = '<td></td><td></td><td></td><td></td>';
    tr.children[0].appendChild(bahanSel);
    tr.children[1].appendChild(qtyInput);
    tr.children[2].appendChild(satuanSel);
    tr.children[3].appendChild(removeBtn);

    itemsBody.appendChild(tr);
}

// auto add one row
addRow();

// GATHER form lines and send to calc endpoint
async function gatherAndCalc() {
    const rows = Array.from(document.querySelectorAll('#itemsBody tr'));
    const bahan_ids = [], qtys = [], satuan_ids = [];
    for (const r of rows) {
        const bid = r.querySelector('select[name="bahan_id[]"]').value;
        const qty = r.querySelector('input[name="qty[]"]').value;
        const sid = r.querySelector('select[name="satuan_id[]"]').value;
        if (!bid) continue;
        bahan_ids.push(bid);
        qtys.push(qty);
        satuan_ids.push(sid);
    }
    if (bahan_ids.length === 0) {
        costArea.innerHTML = '<div class="text-danger">Tambahkan minimal 1 bahan untuk dihitung.</div>';
        return;
    }
    const jumlah_per_batch = jumlahPerBatchInput.value || 1;

    costArea.innerHTML = '<div class="text-muted">Menghitung... harap tunggu.</div>';

    try {
        const form = new FormData();
        form.append('jumlah_per_batch', jumlah_per_batch);
        bahan_ids.forEach(v => form.append('bahan_id[]', v));
        qtys.forEach(v => form.append('qty[]', v));
        satuan_ids.forEach(v => form.append('satuan_id[]', v));

        const resp = await fetch('calc_bom_cost.php', { method: 'POST', body: form });
        if (!resp.ok) throw new Error('HTTP error ' + resp.status);
        const data = await resp.json();
        if (data.status !== 'ok') {
            costArea.innerHTML = '<div class="text-danger">Error: ' + (data.message || 'Unknown') + '</div>';
            return;
        }

        // render result
        const out = [];
        out.push('<div><strong>Estimasi biaya per unit:</strong> Rp ' + numberWithSep(data.total_cost_per_unit) + '</div>');
        out.push('<div><strong>Estimasi biaya per batch (x ' + data.jumlah_per_batch + '):</strong> Rp ' + numberWithSep(data.total_cost_per_batch) + '</div>');
        out.push('<hr>');
        out.push('<div style="max-height:260px; overflow:auto">');
        out.push('<table class="table table-sm"><thead><tr><th>Bahan</th><th>Qty/unit</th><th>Satuan</th><th>Harga unit</th><th>Biaya/unit</th></tr></thead><tbody>');
        data.lines.forEach((ln) => {
            out.push('<tr><td>'+escapeHtml(ln.nama_bahan)+'</td><td>'+ln.qty_per_unit+'</td><td>'+escapeHtml(ln.satuan)+'</td><td>'+ (ln.price!==null ? numberWithSep(ln.price,2) : '-') +'</td><td>'+(ln.cost_per_unit_line!==null ? 'Rp '+numberWithSep(ln.cost_per_unit_line) : '-') +'</td></tr>');
        });
        out.push('</tbody></table></div>');
        costArea.innerHTML = out.join('');
    } catch (err) {
        console.error(err);
        costArea.innerHTML = '<div class="text-danger">Gagal menghitung: ' + escapeHtml(err.message) + '</div>';
    }
}

calcBtn.addEventListener('click', function(){ gatherAndCalc(); });

// helper formatting
function numberWithSep(n, decimals = 0) {
    if (n === null || n === undefined || isNaN(n)) return '-';
    return Number(n).toLocaleString('id-ID', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
}
function escapeHtml(s){ return String(s).replace(/[&<>"']/g, function(m){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m];}); }
</script>
</body>
</html>
<?php include 'admin_footer.php'; ?>