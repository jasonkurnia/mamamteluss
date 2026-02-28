<?php
include 'database.php';

// CREATE & UPDATE
if (isset($_POST['simpan'])) {
    $nama  = $_POST['nama_satuan'];

    if ($_POST['id_satuan'] == "") {
        // CREATE
        $sql = "INSERT INTO satuan (nama_satuan)
                VALUES ('$nama')";
    } else {
        // UPDATE
        $id = $_POST['id_satuan'];
        $sql = "UPDATE satuan SET
                nama_satuan='$nama',
                WHERE id_satuan='$id'";
    }

    mysqli_query($conn, $sql);
    header("Location: tambahsatuan.php");
}

// DELETE
if (isset($_GET['hapus'])) {
    $id = $_GET['hapus'];
    mysqli_query($conn, "DELETE FROM satuan WHERE id_satuan='$id'");
    header("Location: tambahsatuan.php");
}

// EDIT (ambil data)
$edit = null;
if (isset($_GET['edit'])) {
    $id = $_GET['edit'];
    $result = mysqli_query($conn, "SELECT * FROM satuan WHERE id_satuan='$id'");
    $edit = mysqli_fetch_assoc($result);
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Master Satuan</title>
    <style>
        body { font-family: Arial; padding: 20px; }
        table { border-collapse: collapse; width: 100%; margin-top: 20px; }
        th, td { border: 1px solid #ccc; padding: 8px; text-align: center; }
        form { margin-bottom: 20px; }
    </style>
</head>
<body>

<h2>Master Satuan</h2>

<!-- FORM -->
<form method="post">
    <input type="hidden" name="id_satuan" value="<?= $edit['id_satuan'] ?? '' ?>">

    <input type="text" name="nama_satuan" placeholder="Nama Satuan"
           value="<?= $edit['nama_satuan'] ?? '' ?>" required>

    <button type="submit" name="simpan">
        <?= isset($edit) ? 'Update' : 'Tambah Satuan' ?>
    </button>

    <a href="tambahsatuan.php">
        <button type="button">Back</button>
    </a>

</form>

<!-- TABEL -->
<table>
    <tr>
        <th>No</th>
        <th>Nama Barang</th>
        <th>Aksi</th>
    </tr>

    <?php
    $no = 1;
    $data = mysqli_query($conn, "SELECT * FROM satuan");
    while ($row = mysqli_fetch_assoc($data)) {
    ?>
    <tr>
        <td><?= $no++ ?></td>
        <td><?= $row['nama_satuan'] ?></td>
        <td>
            <a href="?edit=<?= $row['id_satuan'] ?>">Edit</a> |
            <a href="?hapus=<?= $row['id_satuan'] ?>"
               onclick="return confirm('Hapus data?')">Hapus</a>
        </td>
    </tr>
    <?php } ?>
</table>



</body>
</html>