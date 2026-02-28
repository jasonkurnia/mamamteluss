<?php
session_start();
include 'database.php'; 


$errors = [];
$success = null;

// Ambil list supplier & satuan (dropdown)
$supRes = $conn->query("SELECT id_supplier, nama_supplier FROM supplier ORDER BY nama_supplier ASC");
$supplierList = $supRes ? $supRes->fetch_all(MYSQLI_ASSOC) : [];

$satuanRes = $conn->query("SELECT id_satuan, nama_satuan FROM satuan ORDER BY id_satuan ASC");
$satuanList = $satuanRes ? $satuanRes->fetch_all(MYSQLI_ASSOC) : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_supplier = intval($_POST['id_supplier'] ?? 0);
    // input datetime-local => convert to MySQL DATETIME (if provided)
    $tanggal_raw = $_POST['tanggal_pembelian'] ?? null;
    $tanggal = $tanggal_raw ? date('Y-m-d H:i:s', strtotime($tanggal_raw)) : date('Y-m-d H:i:s');
    $status = trim($_POST['status_pembelian'] ?? 'Pending Pembayaran');
    

    $bahan_ids = $_POST['bahan_id'] ?? [];
    $qtys = $_POST['qty'] ?? [];
    $harga_satuan = $_POST['harga_satuan'] ?? [];
    $satuan_ids = $_POST['satuan_id'] ?? [];

    // Basic validation
    if ($id_supplier <= 0) $errors[] = "Pilih supplier.";
    if (empty($bahan_ids)) $errors[] = "Tambahkan minimal 1 item bahan.";


    $items = [];
    $total = 0.0;
    for ($i=0; $i<count($bahan_ids); $i++) {
        $bid = intval($bahan_ids[$i]);
        // qty & harga mungkin dikirim sebagai string dengan koma atau titik
        $q = floatval(str_replace(',', '.', $qtys[$i] ?? 0));
        $h = floatval(str_replace(',', '.', $harga_satuan[$i] ?? 0));
        $sid = intval($satuan_ids[$i] ?? 0);

        if ($bid <= 0) continue;
        if ($q <= 0) { $errors[] = "Qty harus > 0 untuk setiap bahan."; break; }
        if ($h < 0) { $errors[] = "Harga tidak boleh negatif."; break; }
        if ($sid <= 0) { $errors[] = "Pilih satuan untuk setiap item."; break; }

        // OPTIONAL SERVER-SIDE: cek bahan ada di DB
        $chk = $conn->prepare("SELECT id_bahan FROM bahan_baku WHERE id_bahan = ? LIMIT 1");
        if (!$chk) {
            $errors[] = "DB error saat pengecekan bahan: " . $conn->error;
            break;
        }
        $chk->bind_param("i", $bid);
        $chk->execute();
        $cres = $chk->get_result();
        $crow = $cres->fetch_assoc();
        $chk->close();
        if (!$crow) {
            $errors[] = "Bahan (id={$bid}) tidak ditemukan di sistem.";
            break;
        }

        $sub = $q * $h;
        $items[] = [
            'id_bahan' => $bid,
            'qty' => $q,
            'harga' => $h,
            'satuan_id' => $sid,
            'subtotal' => $sub
        ];
        $total += $sub;
    }

    if (empty($errors) && empty($items)) $errors[] = "Tidak ada item valid.";

    if (empty($errors)) {
        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("INSERT INTO pembelian_bahan_baku (id_supplier, tanggal_pembelian, total_pembelian, status_pembelian) VALUES (?, ?, ?, ?)");
            if (!$stmt) throw new Exception("Prepare failed (master): " . $conn->error);
            $stmt->bind_param("isds", $id_supplier, $tanggal, $total, $status, $catatanadmin);
            if (!$stmt->execute()) throw new Exception("Execute failed (master): " . $stmt->error);
            $id_pembelian = $conn->insert_id;
            $stmt->close();


            $stmtDetail = $conn->prepare("INSERT INTO detail_pembelian (id_pembelian, id_bahan, harga_satuan, qty, subtotal, satuan_id) VALUES (?, ?, ?, ?, ?, ?)");
            if (!$stmtDetail) throw new Exception("Prepare failed (detail): " . $conn->error);

            foreach ($items as $it) {
                $idPemb = $id_pembelian;
                $idBahan = $it['id_bahan'];
                $hargaParam = $it['harga'];
                $qtyParam = $it['qty'];
                $subtotalParam = $it['subtotal'];
                $satuanParam = $it['satuan_id'];

                $stmtDetail->bind_param("iidddi", $idPemb, $idBahan, $hargaParam, $qtyParam, $subtotalParam, $satuanParam);
                if (!$stmtDetail->execute()) throw new Exception("Execute failed (detail): " . $stmtDetail->error);
            }

            $stmtDetail->close();

            $conn->commit();
            $success = "Pembelian berhasil dicatat.";

            header("Location: indexpembelian.php?msg=created");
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
<meta charset="utf-8">
<title>Tambah Pembelian</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
body{background:#fff8f9}
.container-card{max-width:1100px;margin:28px auto;padding:0 12px}
.card{border-radius:12px;box-shadow:0 6px 18px rgba(0,0,0,0.06)}
.btn-pink{background:#ff99bb;color:#fff;border:none}
.btn-pink:hover{background:#ff7aa8;color:#fff}
.input-sm{height:38px}
.table-fixed td{vertical-align:middle}
@media (max-width:575px){
    .table-fixed thead {display:none}
    .table-fixed tbody td{display:block; width:100%}
    .table-fixed tbody tr{margin-bottom:12px; display:block; border:1px solid #eee; padding:10px; border-radius:8px}
}
</style>
</head>
<body>
<div class="container-card">
    <a href="indexpembelian.php" class="btn btn-outline-secondary mb-3">&larr; Back</a>

    <div class="card p-4">
        <h4>Tambah Pembelian Bahan Baku</h4>

        <?php if ($errors): ?>
            <div class="alert alert-danger"><ul class="mb-0"><?php foreach($errors as $e) echo "<li>".htmlspecialchars($e)."</li>"; ?></ul></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <form method="POST" id="formPembelian">
            <div class="row g-3 mb-3">
                <div class="col-md-4 col-12">
                    <label class="form-label">Supplier</label>
                    <select name="id_supplier" class="form-control" required>
                        <option value="">-- Pilih supplier --</option>
                        <?php foreach($supplierList as $s): ?>
                            <option value="<?= intval($s['id_supplier']) ?>" <?= (isset($_POST['id_supplier']) && $_POST['id_supplier']==$s['id_supplier']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($s['nama_supplier']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4 col-12">
                    <label class="form-label">Tanggal</label>
                    <input type="datetime-local" name="tanggal_pembelian" class="form-control" value="<?= isset($_POST['tanggal_pembelian']) ? htmlspecialchars($_POST['tanggal_pembelian']) : date('Y-m-d\TH:i') ?>">
                </div>
                <div class="col-md-4 col-12">
                    <label class="form-label">Status</label>
                    <select name="status_pembelian" class="form-control">
                        <option value="Pending Pembayaran" <?= (isset($_POST['status_pembelian']) && $_POST['status_pembelian']=='Pending Pembayaran') ? 'selected' : '' ?>>Pending Pembayaran</option>
                        <option value="Dalam Pengiriman" <?= (isset($_POST['status_pembelian']) && $_POST['status_pembelian']=='Dalam Pengiriman') ? 'selected' : '' ?>>Dalam Pengiriman</option>
                        <option value="Selesai" <?= (isset($_POST['status_pembelian']) && $_POST['status_pembelian']=='Selesai') ? 'selected' : '' ?>>Selesai</option>
                    </select>
                </div>

            </div>

            <h6>Item Pembelian</h6>
            <div class="table-responsive">
                <table class="table table-bordered table-fixed">
                    <thead class="table-light">
                        <tr>
                            <th width="35%">Bahan</th>
                            <th width="15%">Qty</th>
                            <th width="15%">Satuan</th>
                            <th width="20%">Harga Satuan (Rp)</th>
                            <th width="10%">Subtotal</th>
                            <th width="5%"><button type="button" id="addRow" class="btn btn-sm btn-success">+</button></th>
                        </tr>
                    </thead>
                    <tbody id="itemsBody"></tbody>
                </table>
            </div>

            <div class="d-flex justify-content-end mb-3">
                <div class="me-3"><strong>Total:</strong></div>
                <div id="totalView">Rp 0</div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-pink">Simpan Pembelian</button>
                <a href="indexpembelian.php" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>

<script>
// satuanList diisi dari server-side PHP
const satuanList = <?= json_encode($satuanList, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT) ?>;

// currentBahanList akan diambil via AJAX dari get_bahan_by_supplier.php
let currentBahanList = [];

// default satuan id ('gr')
let defaultSatuanId = null;
satuanList.forEach(s => { if (String(s.nama_satuan).toLowerCase() === 'gr') defaultSatuanId = s.id_satuan; });

const addBtn = document.getElementById('addRow');
const itemsBody = document.getElementById('itemsBody');
const supplierSelect = document.querySelector('select[name="id_supplier"]');
const totalView = document.getElementById('totalView');

// disable add button until supplier chosen
addBtn.disabled = true;

function createRowElement() {
    const tr = document.createElement('tr');

    // bahan select (populated from currentBahanList)
    const bahanSel = document.createElement('select');
    bahanSel.className = 'form-control';
    bahanSel.name = 'bahan_id[]';
    bahanSel.required = true;
    bahanSel.innerHTML = '<option value="">-- Pilih bahan --</option>';
    currentBahanList.forEach(b => {
        const opt = document.createElement('option');
        opt.value = b.id_bahan;
        opt.text = b.nama_bahan;
        bahanSel.appendChild(opt);
    });

    // satuan select
    const satuanSel = document.createElement('select');
    satuanSel.className = 'form-control';
    satuanSel.name = 'satuan_id[]';
    satuanSel.required = true;
    satuanSel.innerHTML = '<option value="">-- Pilih satuan --</option>';
    satuanList.forEach(s => {
        const opt = document.createElement('option');
        opt.value = s.id_satuan;
        opt.text = s.nama_satuan;
        if (defaultSatuanId !== null && s.id_satuan == defaultSatuanId) opt.selected = true;
        satuanSel.appendChild(opt);
    });

    tr.innerHTML = `
        <td></td>
        <td><input type="number" step="0.01" min="0.01" name="qty[]" class="form-control input-sm" value="1" required></td>
        <td></td>
        <td><input type="number" step="0.01" min="0" name="harga_satuan[]" class="form-control input-sm" value="0" required></td>
        <td class="text-end subtotalCell">Rp 0</td>
        <td class="text-center"><button type="button" class="btn btn-sm btn-danger removeRow">-</button></td>
    `;
    tr.querySelector('td:first-child').appendChild(bahanSel);
    tr.querySelector('td:nth-child(3)').appendChild(satuanSel);

    return tr;
}

function createAndAppendRow() {
    const tr = createRowElement();
    itemsBody.appendChild(tr);
    updateTotals();
}

function updateTotals() {
    let total = 0;
    document.querySelectorAll('#itemsBody tr').forEach(tr => {
        const qty = parseFloat(tr.querySelector('input[name="qty[]"]').value) || 0;
        const harga = parseFloat(tr.querySelector('input[name="harga_satuan[]"]').value) || 0;
        const sub = qty * harga;
        tr.querySelector('.subtotalCell').textContent = 'Rp ' + sub.toLocaleString('id-ID');
        total += sub;
    });
    totalView.textContent = 'Rp ' + total.toLocaleString('id-ID');
}

// when supplier changes -> fetch bahan list
supplierSelect.addEventListener('change', function(){
    const supId = parseInt(this.value) || 0;
    itemsBody.innerHTML = ''; // reset rows when supplier change
    updateTotals();

    if (supId <= 0) {
        currentBahanList = [];
        addBtn.disabled = true;
        return;
    }

    // fetch bahan for this supplier (endpoint harus disediakan: get_bahan_by_supplier.php?id_supplier=...)
    fetch(`get_bahan_by_supplier.php?id_supplier=${supId}`)
    .then(r => r.json())
    .then(data => {
        if (!data || data.status !== 'ok') {
            currentBahanList = [];
            addBtn.disabled = true;
            alert('Gagal mengambil bahan untuk supplier.');
            return;
        }
        currentBahanList = data.data || [];
        if (currentBahanList.length === 0) {
            addBtn.disabled = true;
            alert('Supplier ini belum memiliki bahan terdaftar.');
        } else {
            addBtn.disabled = false;
            // auto tambah baris
            if (itemsBody.children.length === 0) createAndAppendRow();
        }
    })
    .catch(err => {
        console.error(err);
        alert('Kesalahan saat mengambil data bahan.');
        currentBahanList = [];
        addBtn.disabled = true;
    });
});

// add row click
addBtn.addEventListener('click', function(){
    if (currentBahanList.length === 0) {
        alert('Supplier belum dipilih atau tidak memiliki bahan.');
        return;
    }
    createAndAppendRow();
});

// remove row
itemsBody.addEventListener('click', function(e){
    if (e.target && e.target.classList.contains('removeRow')) {
        e.target.closest('tr').remove();
        updateTotals();
    }
});

// update totals when qty/harga changed
itemsBody.addEventListener('input', function(e){
    if (e.target && (e.target.name === 'qty[]' || e.target.name === 'harga_satuan[]')) {
        updateTotals();
    }
});

// initial: if supplier already selected (e.g. after form submit with errors), fetch bahan
document.addEventListener('DOMContentLoaded', function(){
    const supVal = parseInt(supplierSelect.value) || 0;
    if (supVal > 0) {
        const evt = new Event('change');
        supplierSelect.dispatchEvent(evt);
    }
});
</script>

</body>
</html>
<?php include 'admin_footer.php'; ?>