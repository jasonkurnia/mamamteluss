<?php
session_start();
include 'database.php';
include 'admin_header.php';

if (!isset($_SESSION['id_user']) || $_SESSION['id_role'] != 1) {
    header("Location: index.php");
    exit;
}

// Ambil pembelian yang sudah selesai
$q = $conn->query("
    SELECT pb.*, s.nama_supplier 
    FROM pembelian_bahan_baku pb
    LEFT JOIN supplier s ON s.id_supplier = pb.id_supplier
    WHERE pb.status_pembelian = 'Selesai'
    ORDER BY pb.tanggal_pembelian DESC
");
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Pembayaran Supplier</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
<style>
body { background:#fff8fb; }
.btn-pink { background:#ff99bb;color:#fff;border:none; }
.btn-pink:hover { opacity:.9; }
.small-muted { font-size:0.85rem; color:#777; }
.table td, .table th { vertical-align: middle; }
</style>
</head>
<body>

<div class="container my-4">
    <h3 class="mb-3">Pembayaran Supplier</h3>
    <p class="text-muted">Daftar pembelian bahan baku yang telah selesai beserta bukti transfer.</p>

    <div class="table-responsive mt-3">
        <table class="table table-bordered align-middle">
            <thead class="table-light">
                <tr>
                    <th>Tanggal</th>
                    <th>Supplier</th>
                    <th>Total</th>
                    <th>Bukti Transfer</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($q && $q->num_rows > 0): while($row = $q->fetch_assoc()):
                $filename = trim((string)($row['bukti_transfer'] ?? ''));
                $webPath = null;
                $debugNote = '';

                if ($filename !== '') {
                    // Utamain folder uploads/payment/
                    $candidates = [
                        'uploads/payment/'.$filename,    // utama: uploads/payment/
                        'uploads/pembelian/'.$filename,
                        'uploads/'.$filename,
                        'upload_bukti/'.$filename,
                        $filename, // kalau sudah path relatif disimpan di DB
                    ];

                    foreach ($candidates as $cand) {
                        $serverPath = __DIR__ . '/' . $cand;
                        if (file_exists($serverPath) && is_file($serverPath)) {
                            $webPath = $cand;
                            break;
                        }
                    }

                    // jika belum ketemu, coba apakah kolom menyimpan URL lengkap
                    if (!$webPath && filter_var($filename, FILTER_VALIDATE_URL)) {
                        $webPath = $filename;
                    }

                    if (!$webPath) {
                        $debugNote = " (file '$filename' tidak ditemukan di folder uploads/payment/ atau lokasi kandidat lainnya)";
                    }
                }
            ?>
                <tr>
                    <td><?= htmlspecialchars($row['tanggal_pembelian']) ?></td>
                    <td><?= htmlspecialchars($row['nama_supplier'] ?? '-') ?></td>
                    <td>Rp <?= number_format($row['total_pembelian'] ?? 0,0,',','.') ?></td>

                    <td class="text-center" style="min-width:160px">
                        <?php if ($webPath): ?>
                            <!-- HANYA tampilkan tombol; gambar akan dimuat saat tombol diklik -->
                            <button class="btn btn-sm btn-info"
                                    data-bukti="<?= htmlspecialchars($webPath, ENT_QUOTES) ?>"
                                    onclick="openBuktiModal(this)">
                                Lihat Bukti
                            </button>
                        <?php elseif ($filename !== ''): ?>
                            <div class="small-muted">Nama file ada di DB<?= htmlspecialchars($debugNote) ?></div>
                            <div class="small-muted"><code><?= htmlspecialchars($filename) ?></code></div>
                        <?php else: ?>
                            <span class="text-muted">Belum Ada</span>
                        <?php endif; ?>
                    </td>

                    <td>
                        <a href="detailpembelian.php?id=<?= intval($row['id_pembelian']) ?>" 
                           class="btn btn-sm btn-primary">
                           Detail
                        </a>
                    </td>
                </tr>
            <?php endwhile; else: ?>
                <tr><td colspan="5" class="text-center text-muted">Tidak ada data.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Preview Bukti Transfer -->
<div class="modal fade" id="buktiModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Bukti Transfer</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center">
                <!-- img src hanya di-set saat modal dibuka -->
                <img id="buktiImg" src="" style="max-width:100%;border-radius:8px; display:block; margin: 0 auto;">
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// buka modal dan set src gambar hanya ketika tombol diklik
function openBuktiModal(btn) {
    const path = btn.getAttribute('data-bukti');
    if (!path) return alert('Path bukti tidak tersedia.');
    const img = document.getElementById('buktiImg');
    // set placeholder loading (opsional)
    img.src = '';
    // set src → browser akan load gambar saat itu juga
    img.src = path;
    const modalEl = document.getElementById('buktiModal');
    const modal = new bootstrap.Modal(modalEl);
    modal.show();
    // jika mau, ketika modal close kita bisa clear src untuk mengosongkan memory
    modalEl.addEventListener('hidden.bs.modal', function _clear() {
        img.src = '';
        modalEl.removeEventListener('hidden.bs.modal', _clear);
    });
}
</script>

</body>
</html>
