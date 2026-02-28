<?php
session_start();
include 'database.php';
include 'admin_header.php';

if (!isset($_SESSION['id_user']) || $_SESSION['id_role'] != 1) {
    header("Location: index.php");
    exit;
}

$msg = $_GET['msg'] ?? '';

$sql = "
SELECT
    bp.id_batch_production,
    bp.kode_batch,
    bp.status_batch,
    bp.tanggal_dijadwalkan,
    bp.tanggal_mulai,
    bp.tanggal_selesai,
    bp.estimasi_waktu_menit,
    bp.priority_order,

    UNIX_TIMESTAMP(bp.tanggal_mulai) AS start_ts,
    UNIX_TIMESTAMP(bp.tanggal_mulai) + (bp.estimasi_waktu_menit * 60) AS end_ts,
    UNIX_TIMESTAMP() AS now_ts,

    dbp.qty_produksi,
    p.nama_produk
FROM batch_production bp
LEFT JOIN detail_batch_produk dbp ON bp.id_batch_production = dbp.id_batch_production
LEFT JOIN produk p ON dbp.id_produk = p.id_produk
ORDER BY 
    DATE(COALESCE(bp.tanggal_dijadwalkan, bp.tanggal_mulai)) DESC, 
    bp.priority_order DESC, 
    bp.id_batch_production ASC
";
$res = $conn->query($sql);

// GROUP BY TANGGAL (prioritas tanggal_dijadwalkan)
$groups = [];
while ($r = $res->fetch_assoc()) {
    // Gunakan tanggal_dijadwalkan dulu, kalau NULL baru tanggal_mulai
    if ($r['tanggal_dijadwalkan']) {
        $tgl = date('Y-m-d', strtotime($r['tanggal_dijadwalkan']));
    } elseif ($r['tanggal_mulai']) {
        $tgl = date('Y-m-d', strtotime($r['tanggal_mulai']));
    } else {
        // Fallback jika kedua-duanya NULL (edge case)
        $tgl = date('Y-m-d');
    }
    
    $groups[$tgl][] = $r;
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Batch Production - Mamamteluss</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">

<style>
body{background:#fff8f9}
.btn-pink{background:#ff99bb;color:#fff;border:none}
.btn-pink:hover{background:#ff7aa8}
.timer{font-family:monospace;font-weight:600}
.progress{height:8px}
.table td,.table th{vertical-align:middle}
.btn{white-space:nowrap}
.date-section{
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 12px 20px;
    border-radius: 8px;
    margin-top: 20px;
    margin-bottom: 10px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
}
.priority-btn:disabled {
    opacity: 0.3;
    cursor: not-allowed;
}
tr.moving {
    opacity: 0.5;
    transition: all 0.3s ease;
}
</style>
</head>

<body class="p-4">
<div class="container" style="max-width:1200px">

<h3 class="mb-3">Batch Production</h3>

<?php if ($msg): ?>
<div class="alert alert-info"><?= htmlspecialchars($msg) ?></div>
<?php endif; ?>

<div class="mb-3 d-flex gap-2">
    <a href="batch_create.php" class="btn btn-pink">
        <i class="bi bi-plus-circle"></i> Buat Batch Baru (Hari Ini)
    </a>
    
    <a href="batchnextday.php" class="btn btn-outline-primary">
        <i class="bi bi-calendar-plus"></i> Buat Perencanaan Batch Production (Besok)
    </a>
</div>

<?php if (empty($groups)): ?>
    <div class="alert alert-warning">Belum ada batch production.</div>
<?php else: ?>

    <?php foreach ($groups as $tgl => $rows): ?>
    
    <div class="date-section">
        <h5 class="mb-0">
            <i class="bi bi-calendar-event"></i> 
            <?= date('d M Y', strtotime($tgl)) ?>
            <small class="ms-2">(<?= count($rows) ?> batch)</small>
        </h5>
    </div>

    <div class="card p-3 mb-4">
    <div class="table-responsive">
    <table class="table table-striped align-middle" data-date="<?= $tgl ?>">
    <thead>
    <tr>
        <th>Prioritas</th>
        <th>Kode</th>
        <th>Produk</th>
        <th>Qty</th>
        <th>Status</th>
        <th>Sisa Waktu</th>
        <th>Progress</th>
        <th>Mulai</th>
        <th>Selesai</th>
        <th style="width:240px">Aksi</th>
    </tr>
    </thead>
    <tbody>

    <?php 
    $rowCount = count($rows);
    foreach ($rows as $idx => $r):
    $isRunning = ($r['status_batch'] === 'Sedang Diproduksi');
    $batchId = $r['id_batch_production'];
    $isFirst = ($idx === 0);
    $isLast = ($idx === $rowCount - 1);
    ?>
    <tr data-batch-id="<?= $batchId ?>">
    <td class="text-center">
        <div class="d-flex flex-column gap-1">
            <button 
               onclick="movePriority(<?= $batchId ?>, 'up')" 
               class="btn btn-sm btn-outline-secondary py-0 px-2 priority-btn"
               title="Naikkan Prioritas"
               <?= $isFirst ? 'disabled' : '' ?>>
               <i class="bi bi-arrow-up"></i>
            </button>
            <button 
               onclick="movePriority(<?= $batchId ?>, 'down')" 
               class="btn btn-sm btn-outline-secondary py-0 px-2 priority-btn"
               title="Turunkan Prioritas"
               <?= $isLast ? 'disabled' : '' ?>>
               <i class="bi bi-arrow-down"></i>
            </button>
        </div>
    </td>
    
    <td><?= htmlspecialchars($r['kode_batch']) ?></td>
    <td><?= htmlspecialchars($r['nama_produk'] ?? '-') ?></td>
    <td><?= htmlspecialchars($r['qty_produksi'] ?? '-') ?></td>
    
    <td>
        <?php
        $badgeClass = 'secondary';
        if ($r['status_batch'] === 'Sedang Diproduksi') $badgeClass = 'success';
        elseif ($r['status_batch'] === 'Dijadwalkan') $badgeClass = 'info';
        elseif ($r['status_batch'] === 'Selesai') $badgeClass = 'primary';
        elseif ($r['status_batch'] === 'Pause') $badgeClass = 'warning';
        elseif ($r['status_batch'] === 'Dibatalkan') $badgeClass = 'danger';
        ?>
        <span class="badge bg-<?= $badgeClass ?>">
            <?= htmlspecialchars($r['status_batch']) ?>
        </span>
    </td>

    <td>
    <?php if ($isRunning): ?>
    <span class="timer"
     data-batch="<?= $batchId ?>"
     data-start="<?= $r['start_ts'] ?>"
     data-end="<?= $r['end_ts'] ?>"
     data-now="<?= $r['now_ts'] ?>">
    --:--:--
    </span>
    <?php else: ?>-<?php endif; ?>
    </td>

    <td style="min-width:140px">
    <?php if ($isRunning): ?>
    <div class="progress">
      <div class="progress-bar bg-success"
           id="bar-<?= $batchId ?>" style="width:0%"></div>
    </div>
    <?php else: ?>-<?php endif; ?>
    </td>

    <td>
        <?php 
        echo $r['tanggal_mulai'] 
            ? htmlspecialchars($r['tanggal_mulai']) 
            : '<span class="text-muted">-</span>'; 
        ?>
    </td>
    <td><?= htmlspecialchars($r['tanggal_selesai'] ?? '-') ?></td>

    <td>
    <div class="d-flex gap-1 flex-wrap justify-content-center">
        <!-- MANUAL CONTROL -->
        <?php if ($r['status_batch'] === 'Dijadwalkan' || $r['status_batch'] === 'Pause'): ?>
        <form method="post" action="batch_control.php" class="d-inline">
            <input type="hidden" name="batch_id" value="<?= $batchId ?>">
            <button name="action" value="start" 
                    class="btn btn-success btn-sm" 
                    title="Start">
                <i class="bi bi-play-fill"></i>
            </button>
        </form>
        <?php endif; ?>

        <?php if ($r['status_batch'] === 'Sedang Diproduksi'): ?>
        <form method="post" action="batch_control.php" class="d-inline">
            <input type="hidden" name="batch_id" value="<?= $batchId ?>">
            <button name="action" value="pause" 
                    class="btn btn-warning btn-sm" 
                    title="Pause">
                <i class="bi bi-pause-fill"></i>
            </button>
        </form>
        <?php endif; ?>

        <?php if (in_array($r['status_batch'], ['Dijadwalkan', 'Sedang Diproduksi', 'Pause'])): ?>
        <form method="post" action="batch_control.php" class="d-inline">
            <input type="hidden" name="batch_id" value="<?= $batchId ?>">
            <button name="action" value="stop" 
                    class="btn btn-danger btn-sm" 
                    title="Stop/Batalkan"
                    onclick="return confirm('Yakin batalkan batch ini?')">
                <i class="bi bi-stop-fill"></i>
            </button>
        </form>
        <?php endif; ?>

        <!-- DETAIL -->
        <a href="batch_detail.php?id=<?= $batchId ?>"
           class="btn btn-sm btn-secondary">
           <i class="bi bi-eye"></i> Detail
        </a>
        

        <!-- FINISH -->
        <button
          class="btn btn-sm btn-pink d-none"
          id="finishBtn-<?= $batchId ?>"
          onclick="openFinishModal(<?= $batchId ?>)">
          <i class="bi bi-check-circle"></i> Selesai
        </button>
    </div>
    </td>
    </tr>
    <?php endforeach; ?>

    </tbody>
    </table>
    </div>
    </div>

    <?php endforeach; ?>

<?php endif; ?>

</div>

<!-- MODAL FINISH -->
<div class="modal fade" id="finishModal" tabindex="-1">
<div class="modal-dialog">
<form method="post" action="produksi_finish.php" class="modal-content">
<div class="modal-header">
<h5 class="modal-title">Produksi Selesai</h5>
<button type="button" class="btn-close" data-bs-dismiss="modal"></button>
</div>
<div class="modal-body">
<input type="hidden" name="batch_id" id="modalBatchId">
<label class="form-label">Biaya Operasional</label>
<input type="number" step="0.01" name="biaya_operasional" class="form-control" required>
<label class="form-label"> Keterangan :</label>
<input type="text" step="0.01" name="keteranganoperasional" class="form-control" required>
<div class="modal-footer">
<button class="btn btn-pink">Simpan & Finish</button>
</div>
</form>
</div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
// ===============================
// PRIORITY MANAGEMENT (AJAX)
// ===============================
function movePriority(batchId, direction) {
    const row = document.querySelector(`tr[data-batch-id="${batchId}"]`);
    const tbody = row.parentElement;
    
    // Animasi visual
    row.classList.add('moving');
    
    // Kirim ke server
    fetch('batch_priority_ajax.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: `id=${batchId}&dir=${direction}`
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            // SWAP posisi row secara visual
            if (direction === 'up') {
                const prevRow = row.previousElementSibling;
                if (prevRow) {
                    tbody.insertBefore(row, prevRow);
                }
            } else {
                const nextRow = row.nextElementSibling;
                if (nextRow) {
                    tbody.insertBefore(nextRow, row);
                }
            }
            
            // Update tombol disabled
            updatePriorityButtons(tbody);
            
            // Hilangkan animasi
            setTimeout(() => row.classList.remove('moving'), 300);
        } else {
            alert('Gagal mengubah prioritas');
            row.classList.remove('moving');
        }
    })
    .catch(err => {
        console.error(err);
        alert('Terjadi kesalahan');
        row.classList.remove('moving');
    });
}

function updatePriorityButtons(tbody) {
    const rows = tbody.querySelectorAll('tr[data-batch-id]');
    rows.forEach((row, idx) => {
        const upBtn = row.querySelector('.priority-btn:first-child');
        const downBtn = row.querySelector('.priority-btn:last-child');
        
        // Disable button UP untuk baris pertama
        upBtn.disabled = (idx === 0);
        
        // Disable button DOWN untuk baris terakhir
        downBtn.disabled = (idx === rows.length - 1);
    });
}

// ===============================
// COUNTDOWN + PROGRESS (NO AUTO FINISH)
// ===============================
document.querySelectorAll('.timer').forEach(timer => {

    const batchId = timer.dataset.batch;
    const startTs = parseInt(timer.dataset.start);
    const endTs   = parseInt(timer.dataset.end);
    let nowTs     = parseInt(timer.dataset.now);

    const bar = document.getElementById('bar-' + batchId);
    const btn = document.getElementById('finishBtn-' + batchId);
    const total = endTs - startTs;

    function tick() {
        const diff = endTs - nowTs;

        if (diff <= 0) {
            timer.textContent = '00:00:00';
            if (bar) bar.style.width = '100%';
            if (btn) btn.classList.remove('d-none');
            return;
        }

        const h = Math.floor(diff / 3600);
        const m = Math.floor((diff % 3600) / 60);
        const s = diff % 60;

        timer.textContent =
            String(h).padStart(2,'0') + ':' +
            String(m).padStart(2,'0') + ':' +
            String(s).padStart(2,'0');

        if (bar) {
            const percent = Math.min(100, ((nowTs - startTs) / total) * 100);
            bar.style.width = percent.toFixed(1) + '%';
        }

        nowTs++;
    }

    tick();
    setInterval(tick, 1000);
});

function openFinishModal(batchId){
    document.getElementById('modalBatchId').value = batchId;
    new bootstrap.Modal(document.getElementById('finishModal')).show();
}
</script>

</body>
</html>
<?php include 'admin_footer.php'; ?>