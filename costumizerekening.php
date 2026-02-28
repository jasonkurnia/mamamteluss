<?php
session_start();
include 'database.php';
include 'admin_header.php';

if (!isset($_SESSION['id_user']) || $_SESSION['id_role'] != 1) {
    header("Location: index.php");
    exit;
}

$msg = '';
$res = mysqli_query($conn, "SELECT * FROM rekening_toko LIMIT 1");
$rekening = mysqli_fetch_assoc($res);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nama_bank     = trim($_POST['nama_bank'] ?? '');
    $no_rekening   = trim($_POST['no_rekening'] ?? '');
    $nama_rekening = trim($_POST['nama_rekening'] ?? '');

    if ($nama_bank === '' || $no_rekening === '' || $nama_rekening === '') {
        $msg = "Semua field wajib diisi.";
    } else {
  
        if ($rekening) {
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE rekening_toko 
                 SET nama_bank=?, no_rekening=?, nama_rekening=? 
                 WHERE id=?"
            );
            mysqli_stmt_bind_param(
                $stmt,
                'sssi',
                $nama_bank,
                $no_rekening,
                $nama_rekening,
                $rekening['id']
            );
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        } else {
            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO rekening_toko (nama_bank, no_rekening, nama_rekening)
                 VALUES (?, ?, ?)"
            );
            mysqli_stmt_bind_param(
                $stmt,
                'sss',
                $nama_bank,
                $no_rekening,
                $nama_rekening
            );
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }

        $msg = "Data rekening berhasil diperbarui.";
        $res = mysqli_query($conn, "SELECT * FROM rekening_toko LIMIT 1");
        $rekening = mysqli_fetch_assoc($res);
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Customize Rekening Toko</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body style="background:#fff8f9">

<div class="container my-5" style="max-width:600px">
    <h3 class="mb-4">Customize Rekening Pembayaran</h3>

    <?php if ($msg): ?>
        <div class="alert alert-info"><?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>

    <div class="card shadow-sm">
        <div class="card-body">

            <form method="post">

                <div class="mb-3">
                    <label class="form-label fw-bold">Nama Bank</label>
                    <input type="text" name="nama_bank" class="form-control"
                           value="<?= htmlspecialchars($rekening['nama_bank'] ?? '') ?>" required>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold">No Rekening</label>
                    <input type="text" name="no_rekening" class="form-control"
                           value="<?= htmlspecialchars($rekening['no_rekening'] ?? '') ?>" required>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold">Nama Pemilik Rekening</label>
                    <input type="text" name="nama_rekening" class="form-control"
                           value="<?= htmlspecialchars($rekening['nama_rekening'] ?? '') ?>" required>
                </div>

                <div class="d-flex justify-content-between">
        
                    <button class="btn btn-primary">
                        Simpan Perubahan
                    </button>
                </div>

            </form>

        </div>
    </div>
</div>

</body>
</html>
<?php include 'admin_footer.php'; ?>