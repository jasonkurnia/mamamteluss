<?php
include 'database.php';
include 'admin_header.php';

$flash = '';
if (isset($_GET['msg'])) {
    $map = [
        'created' => ['type'=>'success','text'=>'Pembelian berhasil dibuat.'],
        'updated_to_intrans' => ['type'=>'success','text'=>'Status diubah ke Dalam Pengiriman.'],
        'updated_to_done' => ['type'=>'success','text'=>'Status diubah ke Selesai.'],
        'updated_to_check' => ['type'=>'success','text'=>'Pesanan diterima — masuk ke Dalam Pengecekkan. Silakan verifikasi stok.'],
        'deleted' => ['type'=>'success','text'=>'Data berhasil dihapus.'],
        'error' => ['type'=>'danger','text'=>'Terjadi kesalahan.']
    ];
    if (isset($map[$_GET['msg']])) $flash = $map[$_GET['msg']];
}

// counters
$pending = intval($conn->query("SELECT COUNT(*) cnt FROM pembelian_bahan_baku WHERE status_pembelian='Pending Pembayaran'")->fetch_assoc()['cnt']);
$intrans = intval($conn->query("SELECT COUNT(*) cnt FROM pembelian_bahan_baku WHERE status_pembelian='Dalam Pengiriman'")->fetch_assoc()['cnt']);
$check = intval($conn->query("SELECT COUNT(*) cnt FROM pembelian_bahan_baku WHERE status_pembelian='Dalam Pengecekkan'")->fetch_assoc()['cnt']);
$done = intval($conn->query("SELECT COUNT(*) cnt FROM pembelian_bahan_baku WHERE status_pembelian='Selesai'")->fetch_assoc()['cnt']);

// ambil semua pembelian
$res = $conn->query("SELECT pb.*, sup.nama_supplier FROM pembelian_bahan_baku pb LEFT JOIN supplier sup ON sup.id_supplier = pb.id_supplier ORDER BY pb.tanggal_pembelian DESC");
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Index Pembelian</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
<style>

body { background: #fff8f9; color: #222; }
.container-card{max-width:1100px;margin:28px auto;padding:0 12px}
.stat-grid{display:flex;gap:12px;margin-bottom:18px}
.stat-item{flex:1;padding:18px;background:#0dc2a7;color:#fff;border-radius:8px;text-align:center}
.btn-trash{background:#e74c3c;color:#fff;border:none}
.btn-pink{background:#ff99bb;color:#fff;border:none}
.btn-pink:hover{background:#ff7aa8;color:#fff}
@media (max-width:767px){
    .stat-grid{flex-direction:column}
}
.table-fixed td{vertical-align:middle}
</style>
</head>
<body>
<div class="container-card">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h3>Manajemen Pembelian</h3>
        <div><a href="tambahpembelian.php" class="btn btn-pink">+ Tambah Pembelian</a></div>
    </div>

    <?php if ($flash): ?>
        <div id="flashAlert" class="alert alert-<?=htmlspecialchars($flash['type'])?> alert-dismissible fade show" role="alert">
            <?=htmlspecialchars($flash['text'])?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="stat-grid mb-3">
        <div class="stat-item" style="background:#17a2b8">
            <div>Pending Pembayaran</div><div style="font-size:1.4rem;font-weight:700"><?= $pending ?></div>
        </div>
        <div class="stat-item" style="background:#ffc107;color:#000">
            <div>Dalam Pengiriman</div><div style="font-size:1.4rem;font-weight:700"><?= $intrans ?></div>
        </div>
        <div class="stat-item" style="background:#6f42c1">
            <div>Dalam Pengecekkan</div><div style="font-size:1.4rem;font-weight:700"><?= $check ?></div>
        </div>
        <div class="stat-item" style="background:#28a745">
            <div>Selesai</div><div style="font-size:1.4rem;font-weight:700"><?= $done ?></div>
        </div>
        
    </div>

    <!-- Form untuk bulk delete -->
    <form method="POST" action="hapuspembelian.php" onsubmit="return confirm('Hapus pembelian yang dipilih?');">
        <div class="mb-3 d-flex gap-2 align-items-center">
            <button type="submit" name="bulk_delete" class="btn btn-trash btn-sm me-2">
                <i class="bi bi-trash"></i> 
            </button>
        </div>

        <div class="table-responsive">
        <table class="table table-bordered align-middle">
            <thead class="table-light">
                <tr>
                    <th style="width:40px"><input id="checkAll" type="checkbox" /></th>
                    <th>Tanggal</th>
                    <th>Supplier</th>
                    <th>Total (Rp)</th>
                    <th>Status</th>
                    <th>Action</th>
                    
                </tr>
            </thead>
            <tbody>
            <?php if ($res): while ($row = $res->fetch_assoc()): $id = intval($row['id_pembelian']); $status=trim($row['status_pembelian']); ?>
                <tr id="row-<?=$id?>">
                    <td><input type="checkbox" name="ids[]" value="<?=$id?>"></td>
                    <td><?= htmlspecialchars($row['tanggal_pembelian']) ?></td>
                    <td><?= htmlspecialchars($row['nama_supplier'] ?? '-') ?></td>
                    <td><?= number_format($row['total_pembelian'] ?? 0,0,',','.') ?></td>
                    <td>
                        <span id="status-badge-<?=$id?>" class="badge bg-<?= $status=='Selesai'?'success':($status=='Dalam Pengiriman'?'warning':($status=='Dalam Pengecekkan'?'info':'secondary')) ?>">
                            <?= htmlspecialchars($status) ?>
                        </span>
                    </td>
                    <td id="action-cell-<?=$id?>">
                        <?php
                        if ($status == 'Pending Pembayaran'): ?>
                            <button type="button" class="btn btn-sm btn-primary btn-pay" data-id="<?=$id?>">Lakukan Pembayaran</button>
                            <a href="hapuspembelian.php?id=<?=$id?>" class="btn btn-sm btn-danger" onclick="return confirm('Hapus pembelian ini?')">Hapus</a>
                        <?php elseif ($status == 'Dalam Pengiriman'): ?>
                            <!-- Pesanan tiba: arahkan ke halaman penerimaan untuk verifikasi qty & tanggal kadaluarsa -->
                            <a href="tambahbarang.php?id=<?=$id?>" class="btn btn-sm btn-warning">Pesanan Tiba</a>
                            <a href="hapuspembelian.php?id=<?=$id?>" class="btn btn-sm btn-danger" onclick="return confirm('Hapus pembelian ini?')">Hapus</a>
                        <?php elseif ($status == 'Dalam Pengecekkan'): ?>
                            <!-- Setelah penerimaan, admin memeriksa data -> klik Selesai untuk menutup -->
                            <button type="button" class="btn btn-sm btn-success btn-mark-done" data-id="<?=$id?>">Selesai</button>
                            <a href="hapuspembelian.php?id=<?=$id?>" class="btn btn-sm btn-danger" onclick="return confirm('Hapus pembelian ini?')">Hapus</a>
                        <?php else: /* Selesai atau lainnya */ ?>
                            <a href="hapuspembelian.php?id=<?=$id?>" class="btn btn-sm btn-danger" onclick="return confirm('Hapus pembelian ini?')">Hapus</a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endwhile; else: ?>
                <tr><td colspan="6" class="text-center">Tidak ada data pembelian.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
        </div>
    </form>

    <div class="mt-3">
        <a href="dashboardadmin.php" class="btn btn-outline-secondary">&larr; Back to Dashboard</a>
    </div>
</div>

<!-- Modal Upload Bukti -->
<div class="modal fade" id="modalPay" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form id="formPay" enctype="multipart/form-data">
      <div class="modal-header">
        <h5 class="modal-title">Upload Bukti Transfer</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
          <input type="hidden" name="id_pembelian" id="modalPembelianId" value="">
          <div class="mb-3">
            <label class="form-label">Bukti Transfer (jpg/png/webp)</label>
            <input type="file" name="bukti" id="buktiFile" accept="image/*" class="form-control" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Catatan (opsional)</label>
            <textarea name="catatan" class="form-control" id="catatan"></textarea>
          </div>
          <div id="payAlert"></div>
      </div>
      <div class="modal-footer">
        <button type="button" id="btnUpload" class="btn btn-pink">Upload & Konfirmasi</button>
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
      </div>
      </form>
    </div>
  </div>
</div>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
// helper untuk menampilkan pesan kecil di modal
function showModalMessage(html, type='danger') {
    const el = document.getElementById('payAlert');
    el.innerHTML = `<div class="alert alert-${type}">${html}</div>`;
}

// buka modal saat tombol Lakukan Pembayaran diklik
document.querySelectorAll('.btn-pay').forEach(btn=>{
    btn.addEventListener('click', function(){
        const id = this.dataset.id;
        document.getElementById('modalPembelianId').value = id;
        document.getElementById('buktiFile').value = '';
        document.getElementById('catatan').value = '';
        showModalMessage('', ''); // clear
        const modal = new bootstrap.Modal(document.getElementById('modalPay'));
        modal.show();
    });
});

// tombol upload
document.getElementById('btnUpload').addEventListener('click', async function(){
    const id = document.getElementById('modalPembelianId').value;
    const fileInput = document.getElementById('buktiFile');
    if (!fileInput.files || fileInput.files.length === 0) {
        showModalMessage('Pilih file bukti terlebih dahulu.', 'danger');
        return;
    }

    const fd = new FormData();
    fd.append('bukti', fileInput.files[0]);
    fd.append('catatan', document.getElementById('catatan').value || '');

    // disable button saat upload
    const btn = this;
    btn.disabled = true;
    btn.textContent = 'Uploading...';

    try {
        // endpoint existing: aksi_pembelian.php?act=bayar&id=...
        const resp = await fetch(`aksi_pembelian.php?act=bayar&id=${encodeURIComponent(id)}`, {
            method: 'POST',
            body: fd
        });
        const data = await resp.json();
        if (data.status === 'ok') {
            // tutup modal dan update row
            const modalEl = document.getElementById('modalPay');
            const bsModal = bootstrap.Modal.getInstance(modalEl);
            bsModal.hide();

            // update badge & actions di tabel
            const badge = document.getElementById('status-badge-' + id);
            if (badge) {
                badge.className = 'badge bg-warning';
                badge.textContent = data.new_status || 'Dalam Pengiriman';
            }
            const actionCell = document.getElementById('action-cell-' + id);
            if (actionCell) {
                // replace with Pesanan Tiba (link) + Hapus
                actionCell.innerHTML = `
                    <a href="tambahbarang.php?id=${id}" class="btn btn-sm btn-warning">Pesanan Tiba</a>
                    <a href="hapuspembelian.php?id=${id}" class="btn btn-sm btn-danger" onclick="return confirm('Hapus pembelian ini?')">Hapus</a>
                `;
            }

            // show a brief toast (gunakan alert sementara)
            const flashArea = document.createElement('div');
            flashArea.className = 'position-fixed top-0 end-0 p-3';
            flashArea.innerHTML = `<div class="toast show align-items-center text-bg-success border-0"><div class="d-flex"><div class="toast-body">${data.message}</div><button type="button" class="btn-close btn-close-white me-2 m-auto" onclick="this.closest('.position-fixed').remove()"></button></div></div>`;
            document.body.appendChild(flashArea);
            setTimeout(()=>flashArea.remove(), 3500);

        } else {
            showModalMessage(data.message || 'Upload gagal', 'danger');
        }
    } catch (err) {
        showModalMessage('Terjadi error saat upload: ' + err.message, 'danger');
    } finally {
        btn.disabled = false;
        btn.textContent = 'Upload & Konfirmasi';
    }
});

// handler untuk tombol Selesai (delegated)
document.addEventListener('click', async function(e){
    if (e.target && e.target.classList.contains('btn-mark-done')) {
        const id = e.target.dataset.id;
        if (!confirm('Tandai pembelian ini sebagai Selesai?')) return;
        e.target.disabled = true;
        e.target.textContent = 'Processing...';
        try {
            const resp = await fetch(`aksi_pembelian.php?act=selesai&id=${encodeURIComponent(id)}`);
            const data = await resp.json();
            if (data.status === 'ok') {
                // update badge & remove tombol selesai
                const badge = document.getElementById('status-badge-' + id);
                if (badge) {
                    badge.className = 'badge bg-success';
                    badge.textContent = data.new_status || 'Selesai';
                }
                // replace action cell: hapus button only
                const actionCell = document.getElementById('action-cell-' + id);
                if (actionCell) {
                    actionCell.innerHTML = `
                        <a href="hapuspembelian.php?id=${id}" class="btn btn-sm btn-danger" onclick="return confirm('Hapus pembelian ini?')">Hapus</a>
                    `;
                }
            } else {
                alert(data.message || 'Gagal mengubah status.');
                e.target.disabled = false;
                e.target.textContent = 'Selesai';
            }
        } catch (err) {
            alert('Error: ' + err.message);
            e.target.disabled = false;
            e.target.textContent = 'Selesai';
        }
    }
});

// toggle check all
document.getElementById('checkAll').addEventListener('change', function(){
    const checked = this.checked;
    document.querySelectorAll('input[name="ids[]"]').forEach(cb => cb.checked = checked);
});

// auto-hide flash
document.addEventListener('DOMContentLoaded', function(){
    const flashEl = document.getElementById('flashAlert');
    if (flashEl) {
        setTimeout(() => {
            try { const bsAlert = bootstrap.Alert.getOrCreateInstance(flashEl); bsAlert.close(); } catch(e) { flashEl.style.display='none';}
        }, 4000);
    }
});
</script>
</body>
</html>
<?php include 'admin_footer.php'; ?>