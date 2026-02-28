<?php
session_start();
include 'database.php';
include 'admin_header.php';

if (!isset($_SESSION['id_user']) || $_SESSION['id_role'] != 1) {
    header("Location: index.php");
    exit;
}

$msg = '';
$res = mysqli_query($conn, "SELECT * FROM ongkir_setting LIMIT 1");
$ongkir = mysqli_fetch_assoc($res);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $biaya_awal    = intval($_POST['biaya_awal'] ?? 0);
    $jarak_awal_km = intval($_POST['jarak_awal_km'] ?? 0);
    $biaya_per_km  = intval($_POST['biaya_per_km'] ?? 0);

    if ($biaya_awal <= 0 || $jarak_awal_km <= 0 || $biaya_per_km <= 0) {
        $msg = "Semua nilai harus lebih dari 0.";
    } else {

        if ($ongkir) {
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE ongkir_setting 
                 SET biaya_awal=?, jarak_awal_km=?, biaya_per_km=? 
                 WHERE id=?"
            );
            mysqli_stmt_bind_param(
                $stmt,
                'iiii',
                $biaya_awal,
                $jarak_awal_km,
                $biaya_per_km,
                $ongkir['id']
            );
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        } else {
            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO ongkir_setting (biaya_awal, jarak_awal_km, biaya_per_km)
                 VALUES (?, ?, ?)"
            );
            mysqli_stmt_bind_param(
                $stmt,
                'iii',
                $biaya_awal,
                $jarak_awal_km,
                $biaya_per_km
            );
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }

        $msg = "Pengaturan ongkir berhasil diperbarui.";
        $res = mysqli_query($conn, "SELECT * FROM ongkir_setting LIMIT 1");
        $ongkir = mysqli_fetch_assoc($res);
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Customize Ongkir</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body style="background:#fff8f9">

<div class="container my-5" style="max-width:600px">
    <h3 class="mb-4">Customize Ongkir Pengiriman</h3>

    <?php if ($msg): ?>
        <div class="alert alert-info"><?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>

    <div class="card shadow-sm">
        <div class="card-body">

            <form method="post">

                <div class="mb-3">
                    <label class="form-label fw-bold">
                        Jarak Awal (km)
                    </label>
                    <input type="number" name="jarak_awal_km" class="form-control"
                           value="<?= htmlspecialchars($ongkir['jarak_awal_km'] ?? 3) ?>" required>
                    <small class="text-muted">
                        Contoh: 3 (artinya ≤ 3 km menggunakan biaya awal)
                    </small>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold">
                        Biaya Jarak Awal (Rp)
                    </label>
                    <input type="number" name="biaya_awal" class="form-control"
                           value="<?= htmlspecialchars($ongkir['biaya_awal'] ?? 10000) ?>" required>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold">
                        Biaya Tambahan per 1 km (Rp)
                    </label>
                    <input type="number" name="biaya_per_km" class="form-control"
                           value="<?= htmlspecialchars($ongkir['biaya_per_km'] ?? 2000) ?>" required>
                </div>

                <div class="d-flex justify-content-between">
                    <button class="btn btn-primary">
                        Simpan Pengaturan
                    </button>
                </div>

            </form>

        </div>
    </div>
</div>

</body>
</html>
<?php include 'admin_footer.php'; ?>