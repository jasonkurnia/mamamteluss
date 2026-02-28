<?php
session_start();
include 'database.php';

if (!isset($_SESSION['id_user']) || $_SESSION['id_role'] != 1) {
    header("Location: index.php");
    exit;
}

$success = "";
$error   = "";

// ====== Handle update status_pembayaran -> 'lunas' ======
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['set_lunas_id'])) {
    $idPemb = intval($_POST['set_lunas_id']);

    // Hanya update jika sekarang masih 'menunggu verifikasi' ATAU 'belum bayar'
    $stmt = mysqli_prepare(
        $conn,
        "UPDATE pembayaran 
         SET status_pembayaran = 'lunas',
             verified_at = NOW()
         WHERE id_pembayaran = ?
           AND status_pembayaran IN ('menunggu verifikasi','belum bayar')"
    );
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $idPemb);
        mysqli_stmt_execute($stmt);
        $affected = mysqli_stmt_affected_rows($stmt);
        mysqli_stmt_close($stmt);

        if ($affected > 0) {
            $success = "Status pembayaran berhasil diubah menjadi lunas.";
        } else {
            $error = "Gagal mengubah status (mungkin sudah lunas / tidak ditemukan).";
        }
    } else {
        $error = "Gagal memproses permintaan: " . mysqli_error($conn);
    }

    // Hindari resubmit form
    header("Location: indexpembayaran.php?msg=" . urlencode($success ?: $error));
    exit;
}

// Tampilkan pesan dari redirect (opsional)
if (isset($_GET['msg']) && $_GET['msg'] !== '') {
    $success = $_GET['msg'];
}
include 'admin_header.php';
// ====== Ambil data pembayaran customer (metode transfer) ======
// Join ke pesanan & user untuk informasi tambahan
$wherePesanan = "";
if (isset($_GET['id_pesanan'])) {
    $idPesananFilter = (int)$_GET['id_pesanan'];
    $wherePesanan = " AND ps.id_pesanan = $idPesananFilter ";
}

$sql = "
SELECT 
    pb.*,
    ps.id_pesanan,
    ps.tanggal_pesan,
    u.nama AS nama_pelanggan
FROM pembayaran pb
JOIN pesanan ps ON ps.id_pesanan = pb.pesanan_id
JOIN user u ON u.id_user = ps.id_user
WHERE pb.metode = 'transfer'
$wherePesanan
ORDER BY pb.id_pembayaran DESC
";


$result = mysqli_query($conn, $sql);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Verifikasi Pembayaran Customer</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css">
<style>
body { background:#fff8fb; }
.btn-pink { background:#ff99bb;color:#fff;border:none; }
.btn-pink:hover { opacity:.9; }
.small-muted { font-size:0.85rem; color:#777; }
.table td, .table th { vertical-align: middle; }
.badge-status {
    font-size: 0.8rem;
    padding: 4px 8px;
    border-radius: 999px;
}
.badge-menunggu { background:#fff3cd; color:#856404; }
.badge-belum   { background:#f8d7da; color:#721c24; }
.badge-lunas   { background:#d4edda; color:#155724; }
</style>
</head>
<body>

<div class="container my-4">
    <h3 class="mb-3">Verifikasi Pembayaran Customer</h3>
    <p class="text-muted">
        Halaman ini digunakan admin untuk mengecek bukti transfer dan mengubah status pembayaran menjadi <strong>lunas</strong>.
    </p>

    <?php if ($success): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="table-responsive mt-3">
        <table class="table table-bordered align-middle">
            <thead class="table-light">
                <tr>
                    <th>No Pesanan</th>
                    <th>Tanggal Pesan</th>
                    <th>Customer</th>
                    <th>Metode</th>
                    <th>Jumlah Bayar</th>
                    <th>Status</th>
                    <th>Bukti Transfer</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
            <?php if ($result && mysqli_num_rows($result) > 0): ?>
                <?php while ($row = mysqli_fetch_assoc($result)): ?>
                    <?php
                        $idPembayaran = (int)$row['id_pembayaran'];
                        $idPesanan    = (int)$row['id_pesanan'];
                        $metode       = $row['metode'];
                        $jumlahBayar  = (float)$row['jumlah_bayar'];
                        $statusBayar  = $row['status_pembayaran'];
                        $bukti        = $row['bukti_transfer']; 

                        // Badge status
                        $badgeClass = 'badge-belum';
                        if ($statusBayar === 'menunggu verifikasi') {
                            $badgeClass = 'badge-menunggu';
                        } elseif ($statusBayar === 'lunas') {
                            $badgeClass = 'badge-lunas';
                        }
                    ?>
                    <tr>
                        <td>#<?= $idPesanan ?></td>
                        <td><?= htmlspecialchars($row['tanggal_pesan']) ?></td>
                        <td><?= htmlspecialchars($row['nama_pelanggan'] ?? '-') ?></td>
                        <td><?= htmlspecialchars(ucfirst($metode)) ?></td>
                        <td>Rp <?= number_format($jumlahBayar, 0, ',', '.') ?></td>
                        <td>
                            <span class="badge badge-status <?= $badgeClass ?>">
                                <?= htmlspecialchars($statusBayar) ?>
                            </span>
                        </td>
                        <td class="text-center" style="min-width:160px">
                            <?php if (!empty($bukti)): ?>
                                <button class="btn btn-sm btn-info"
                                        type="button"
                                        data-bukti="<?= htmlspecialchars($bukti, ENT_QUOTES) ?>"
                                        data-id="<?= $idPembayaran ?>"
                                        onclick="openBuktiModal(this)">
                                    Lihat Bukti
                                </button>

                            <?php else: ?>
                                <span class="text-muted small-muted">Belum ada bukti</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($statusBayar === 'menunggu verifikasi' || $statusBayar === 'belum bayar'): ?>
                                <form method="post" class="d-inline">
                                    <input type="hidden" name="set_lunas_id" value="<?= $idPembayaran ?>">
                                    <button type="submit" class="btn btn-sm btn-success">
                                        Set Lunas
                                    </button>
                                </form>
                            <?php else: ?>
                                <span class="small-muted">Sudah lunas</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="8" class="text-center text-muted">
                        Belum ada data pembayaran.
                    </td>
                </tr>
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
                <h5 class="modal-title">Bukti Transfer Customer</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center">
                <img id="buktiImg" src="" class="img-fluid mb-3">

                <form method="post">
                    <input type="hidden" name="set_lunas_id" id="modal_set_lunas_id">
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-check-circle"></i> Set Lunas
                    </button>
                </form>
            </div>

        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// buka modal dan set src gambar hanya ketika tombol diklik
function openBuktiModal(btn) {
    const path = btn.getAttribute('data-bukti');
    const idPemb = btn.getAttribute('data-id');

    const img = document.getElementById('buktiImg');
    img.src = path;

    document.getElementById('modal_set_lunas_id').value = idPemb;

    const modal = new bootstrap.Modal(document.getElementById('buktiModal'));
    modal.show();
}

</script>

<?php if (isset($_GET['open_modal'], $_GET['id_pesanan']) && mysqli_num_rows($result) === 1): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const btn = document.querySelector('[data-bukti]');
    if (btn) {
        openBuktiModal(btn);
    }
});
</script>
<?php endif; ?>


</body>
</html>
<?php include 'admin_footer.php'; ?>