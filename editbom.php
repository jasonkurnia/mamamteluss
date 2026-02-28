<?php
session_start();
include 'database.php';


if (!isset($_GET['id'])) { header("Location: indexbom.php"); exit; }
$id = intval($_GET['id']);

$errors = [];

// Ambil lists
$prodRes = $conn->query("SELECT id_produk, nama_produk FROM produk ORDER BY nama_produk ASC");
$produkList = $prodRes ? $prodRes->fetch_all(MYSQLI_ASSOC) : [];

$bhRes = $conn->query("SELECT id_bahan, nama_bahan FROM bahan_baku ORDER BY nama_bahan ASC");
$bahanList = $bhRes ? $bhRes->fetch_all(MYSQLI_ASSOC) : [];

$satRes = $conn->query("SELECT id_satuan, nama_satuan FROM satuan ORDER BY id_satuan ASC");
$satuanList = $satRes ? $satRes->fetch_all(MYSQLI_ASSOC) : [];

// Ambil data bom & detail
$stmt = $conn->prepare("SELECT * FROM bom WHERE id_bom = ? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
if ($res->num_rows === 0) { $stmt->close(); header("Location: indexbom.php"); exit; }
$bom = $res->fetch_assoc();
$stmt->close();

$details = [];
$dres = $conn->prepare("SELECT bd.*, bb.nama_bahan, s.nama_satuan FROM bom_detail bd LEFT JOIN bahan_baku bb ON bb.id_bahan = bd.id_bahan LEFT JOIN satuan s ON s.id_satuan = bd.satuan_id WHERE bd.id_bom = ? ORDER BY bd.id_detail ASC");
$dres->bind_param("i", $id);
$dres->execute();
$dr = $dres->get_result();
while ($r = $dr->fetch_assoc()) $details[] = $r;
$dres->close();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
        $qty = floatval(str_replace(',', '.', $qty_raw)); // qty per 1 unit produk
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
            $stmt = $conn->prepare("UPDATE bom SET id_produk=?, jumlah_per_batch=?, estimasi_waktu_menit=?, catatan=? WHERE id_bom=?");
            if (!$stmt) throw new Exception("Prepare update failed: " . $conn->error);
            $stmt->bind_param("idisi", $id_produk, $jumlah_per_batch, $estimasi_menit, $catatan, $id);
            if (!$stmt->execute()) throw new Exception("Execute update failed: " . $stmt->error);
            $stmt->close();

            $stmtDel = $conn->prepare("DELETE FROM bom_detail WHERE id_bom = ?");
            $stmtDel->bind_param("i", $id);
            if (!$stmtDel->execute()) throw new Exception("Delete old details failed: " . $stmtDel->error);
            $stmtDel->close();

            $stmtDetail = $conn->prepare("INSERT INTO bom_detail (id_bom, id_bahan, qty, satuan_id) VALUES (?, ?, ?, ?)");
            if (!$stmtDetail) throw new Exception("Prepare detail failed: " . $conn->error);

            foreach ($items as $it) {
                $stmtDetail->bind_param("iidi", $id, $it['id_bahan'], $it['qty'], $it['satuan_id']);
                if (!$stmtDetail->execute()) throw new Exception("Execute detail failed: " . $stmtDetail->error);
            }
            $stmtDetail->close();

            $conn->commit();
            header("Location: indexbom.php");
            exit;
        } catch (Exception $e) {
            $conn->rollback();
            $errors[] = "Gagal update: " . $e->getMessage();
        }
    }
}
include 'admin_header.php';
?>
<!doctype html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Edit BoM</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>body{background:#fff8f9}.container-card{max-width:1100px;margin:28px auto;padding:12px}.card{border-radius:12px;box-shadow:0 6px 18px rgba(0,0,0,0.06)}.btn-pink{background:#ff99bb;color:#fff;border:none}.input-sm{height:38px}</style>
</head>
<body>
<div class="container-card">
    <a href="indexbom.php" class="btn btn-outline-secondary mb-3">&larr; Back</a>

    <div class="card p-4">
        <h4>Edit BoM</h4>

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
                            <option value="<?= intval($p['id_produk']) ?>" <?= ($bom['id_produk']==$p['id_produk']) ? 'selected' : '' ?>><?= htmlspecialchars($p['nama_produk']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Jumlah produksi per batch</label>
                    <input type="number" step="any" name="jumlah_per_batch" class="form-control" value="<?= htmlspecialchars($bom['jumlah_per_batch']) ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Estimasi Waktu (menit) per batch</label>
                    <input type="number" name="estimasi_waktu_menit" class="form-control" value="<?= htmlspecialchars($bom['estimasi_waktu_menit'] ?? 0) ?>">
                </div>
            </div>

            <div class="mb-3">
                <table class="table table-bordered">
                    <thead class="table-light"><tr><th>Bahan</th><th width="140">Qty</th><th width="160">Satuan</th><th width="80"><button type="button" id="addRow" class="btn btn-sm btn-success">Tambah Bahan</button></th></tr></thead>
                    <tbody id="itemsBody"></tbody>
                </table>
            </div>

            <div class="mb-3">
                <label class="form-label">Catatan</label>
                <textarea name="catatan" class="form-control" rows="3"><?= htmlspecialchars($bom['catatan']) ?></textarea>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-pink">Update BoM</button>
                <a href="indexbom.php" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>

<script>
const bahanList = <?= json_encode($bahanList, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
const satuanList = <?= json_encode($satuanList, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;
const existingDetails = <?= json_encode($details, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;

const itemsBody = document.getElementById('itemsBody');
document.getElementById('addRow').addEventListener('click', ()=> addRow());

function addRow(pref = {}) {
    const tr = document.createElement('tr');
    const bahanSel = document.createElement('select');
    bahanSel.className = 'form-control'; bahanSel.name = 'bahan_id[]'; bahanSel.required = true;
    bahanSel.innerHTML = '<option value="">-- Pilih bahan --</option>';
    bahanList.forEach(b => bahanSel.appendChild(new Option(b.nama_bahan, b.id_bahan)));
    if (pref.id_bahan) bahanSel.value = pref.id_bahan;

    const qtyInput = document.createElement('input');
    qtyInput.type='number'; qtyInput.setAttribute('step','any'); qtyInput.min='0.0001';
    qtyInput.name='qty[]'; qtyInput.className='form-control';
    qtyInput.value = (typeof pref.qty !== 'undefined') ? pref.qty : 1;

    const satuanSel = document.createElement('select');
    satuanSel.className='form-control'; satuanSel.name='satuan_id[]'; satuanSel.required=true;
    satuanSel.innerHTML = '<option value="">-- Pilih satuan --</option>';
    satuanList.forEach(s => satuanSel.appendChild(new Option(s.nama_satuan, s.id_satuan)));
    if (pref.satuan_id) satuanSel.value = pref.satuan_id;

    const removeBtn = document.createElement('button'); removeBtn.type='button'; removeBtn.className='btn btn-sm btn-danger'; removeBtn.textContent='Hapus';
    removeBtn.addEventListener('click', ()=> tr.remove());

    tr.innerHTML = '<td></td><td></td><td></td><td></td>';
    tr.children[0].appendChild(bahanSel);
    tr.children[1].appendChild(qtyInput);
    tr.children[2].appendChild(satuanSel);
    tr.children[3].appendChild(removeBtn);
    itemsBody.appendChild(tr);
}

// populate existing
existingDetails.forEach(d => {
    addRow({id_bahan: d.id_bahan, qty: d.qty, satuan_id: d.satuan_id});
});
if (existingDetails.length === 0) addRow();
</script>
</body>
</html>
<?php include 'admin_footer.php'; ?>