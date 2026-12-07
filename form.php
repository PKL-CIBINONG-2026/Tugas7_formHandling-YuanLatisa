<?php
session_start();
date_default_timezone_set('Asia/Jakarta');

//inisialisasi data kasir di Session
if (!isset($_SESSION['daftar'])) {
    $_SESSION['daftar'] = [];
}
$daftar = &$_SESSION['daftar'];
$edit = null;
$pesan = "";
$error = "";

//tambah,edit data
if (isset($_POST['simpan'])) {
    $id = $_POST['id'];
    $nama = htmlspecialchars(trim($_POST['nama']));
    $jumlah = (int) $_POST['jumlah'];
    $harga = (int) $_POST['harga'];
    $total = $jumlah * $harga;

    if ($id !== "") {
        foreach ($daftar as &$item) {
            if ($item['id'] === $id) {
                $item['nama'] = $nama;
                $item['jumlah'] = $jumlah;
                $item['harga'] = $harga;
                $item['total'] = $total;
            }
        }
        unset($item);
        $_SESSION['notif'] = "Data berhasil diperbarui!";
    } else {
        $daftar[] = [
            'id' => uniqid(),
            'nama' => $nama,
            'jumlah' => $jumlah,
            'harga' => $harga,
            'total' => $total
        ];
        $_SESSION['notif'] = "Data berhasil ditambahkan!";
    }
    header("Location: form.php");
    exit;
}

//hapus
if (isset($_GET['hapus'])) {
    $daftar = array_values(array_filter($daftar, fn($item) => $item['id'] !== $_GET['hapus']));
    $_SESSION['notif'] = "Data berhasil dihapus!";
    header("Location: form.php");
    exit;
}

// ambil data
if (isset($_GET['edit'])) {
    foreach ($daftar as $item) {
        if ($item['id'] === $_GET['edit'])
            $edit = $item;
    }
}

//import dan validasi data kurang + validasi anti-duplikat
if (isset($_POST['import'])) {
    if (isset($_FILES['file_csv']) && $_FILES['file_csv']['error'] === 0) {
        $file = fopen($_FILES['file_csv']['tmp_name'], 'r');

        //ubah ke huruf kecil semua agar mudah dicek
        $header = fgetcsv($file);
        $header = $header ? array_map(fn($h) => strtolower(trim($h)), $header) : [];
        $kolom_wajib = ['nama produk', 'jumlah', 'harga'];
        $kolom_kurang = array_diff($kolom_wajib, $header);

        if (!empty($kolom_kurang)) {
            $error = "Import Ditolak! Header CSV kurang kolom: <b>" . implode(', ', $kolom_kurang) . "</b>";
        } else {
            $idx_nama = array_search('nama produk', $header);
            $idx_jumlah = array_search('jumlah', $header);
            $idx_harga = array_search('harga', $header);

            $data_baru = [];
            $baris_ke = 2;
            $ada_error_baris = false;
            $label_summary = ['--- summary ---', 'total jenis produk', 'total barang terjual', 'grand total pendapatan'];

            while (($row = fgetcsv($file)) !== false) {
                if (empty(array_filter($row, fn($v) => trim((string)$v) !== ''))) {
                    $baris_ke++;
                    continue;
                }

                $kolom_pertama = strtolower(trim($row[0] ?? ''));
                if (in_array($kolom_pertama, $label_summary, true) || str_contains($kolom_pertama, 'summary')) {
                    break;
                }

                $kekurangan = [];
                $nama = trim($row[$idx_nama] ?? '');
                $jumlah = trim($row[$idx_jumlah] ?? '');
                $harga = trim($row[$idx_harga] ?? '');

                if ($nama === '')
                    $kekurangan[] = "Nama Produk";
                if ($jumlah === '' || !is_numeric($jumlah))
                    $kekurangan[] = "Jumlah";
                if ($harga === '' || !is_numeric($harga))
                    $kekurangan[] = "Harga";

                if (!empty($kekurangan)) {
                    $error = "Import Ditolak! Pada <b>baris ke-$baris_ke</b> data belum lengkap. Yang kurang: <b>" . implode(', ', $kekurangan) . "</b>.";
                    $ada_error_baris = true;
                    break;
                }

                $nama_clean = htmlspecialchars($nama);
                $jumlah_int = (int) $jumlah;
                $harga_int = (int) $harga;
                $duplikat = false;
                foreach ($daftar as $lama) {
                    if (
                        strtolower($lama['nama']) === strtolower($nama_clean) &&
                        (int) $lama['jumlah'] === $jumlah_int &&
                        (int) $lama['harga'] === $harga_int
                    ) {
                        $duplikat = true;
                        break;
                    }
                }

                if (!$duplikat) {
                    foreach ($data_baru as $calon) {
                        if (
                            strtolower($calon['nama']) === strtolower($nama_clean) &&
                            $calon['jumlah'] === $jumlah_int &&
                            $calon['harga'] === $harga_int
                        ) {
                            $duplikat = true;
                            break;
                        }
                    }
                }

                if ($duplikat) {
                    $error = "Import Ditolak! Data pada <b>baris ke-$baris_ke</b> (<b>$nama_clean</b> - Jumlah: $jumlah_int, Harga: Rp " . number_format($harga_int, 0, ',', '.') . ") sudah ada (duplikat).";
                    $ada_error_baris = true;
                    break;
                }

                $data_baru[] = [
                    'id' => uniqid(),
                    'nama' => $nama_clean,
                    'jumlah' => $jumlah_int,
                    'harga' => $harga_int,
                    'total' => $jumlah_int * $harga_int
                ];
                $baris_ke++;
            }

            if (!$ada_error_baris) {
                $daftar = array_merge($daftar, $data_baru);
                $_SESSION['notif'] = count($data_baru) . " data berhasil di-import dari CSV!";
                header("Location: form.php");
                exit;
            }
        }
        fclose($file);
    }
}

//export csv/json
if (isset($_GET['download'])) {
    $format = $_GET['download'];
    $total_item = 0;
    $grand_total = 0;
    foreach ($daftar as $d) {
        $total_item += $d['jumlah'];
        $grand_total += $d['total'];
    }

    if ($format === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="laporan_kasir_' . date('Ymd_His') . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Nama Produk', 'Jumlah', 'Harga', 'Total Harga']);
        foreach ($daftar as $d) {
            fputcsv($out, [$d['nama'], $d['jumlah'], $d['harga'], $d['total']]);
        }
        fputcsv($out, []);
        fputcsv($out, ['--- SUMMARY ---']);
        fputcsv($out, ['Total Jenis Produk', count($daftar)]);
        fputcsv($out, ['Total Barang Terjual', $total_item]);
        fputcsv($out, ['Grand Total Pendapatan', $grand_total]);
        fclose($out);
        exit;
    }

    if ($format === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="laporan_kasir_' . date('Ymd_His') . '.json"');
        $items_bersih = array_map(fn($d) => [
            'nama_produk' => $d['nama'],
            'jumlah' => $d['jumlah'],
            'harga' => $d['harga'],
            'total_harga' => $d['total']
        ], $daftar);

        $output_json = [
            'summary' => [
                'tanggal_export' => date('Y-m-d H:i:s'),
                'total_jenis_produk' => count($daftar),
                'total_barang_terjual' => $total_item,
                'grand_total_pendapatan' => $grand_total
            ],
            'transaksi' => $items_bersih
        ];

        echo json_encode($output_json, JSON_PRETTY_PRINT);
        exit;
    }
}

//ambil pesan notifikasi klo ada
if (isset($_SESSION['notif'])) {
    $pesan = $_SESSION['notif'];
    unset($_SESSION['notif']);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Aplikasi Kasir Sederhana</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <h2>Aplikasi Kasir</h2>
    <!-- notif -->
    <?php if ($pesan): ?>
        <div class="alert-sukses"><?= $pesan ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert-error"><?= $error ?></div>
    <?php endif; ?>

    <!-- form tambah/edit -->
    <div class="card">
        <h3><?= $edit ? "Edit Produk" : "Tambah Produk Manual" ?></h3>
        <form method="POST">
            <input type="hidden" name="id" value="<?= $edit['id'] ?? '' ?>">
            <div class="form-group">
                <label>Nama Produk</label>
                <input type="text" name="nama" required value="<?= $edit['nama'] ?? '' ?>">
            </div>
            <div class="form-group">
                <label>Jumlah</label>
                <input type="number" name="jumlah" id="jml" required min="1" value="<?= $edit['jumlah'] ?? '1' ?>"
                    oninput="hitung()">
            </div>
            <div class="form-group">
                <label>Harga Satuan</label>
                <input type="number" name="harga" id="hrg" required min="0" value="<?= $edit['harga'] ?? '' ?>"
                    oninput="hitung()">
            </div>
            <div class="total-preview">
                <b>Total Harga: <span id="tot">Rp 0</span></b>
            </div>
            <button type="submit" name="simpan"><?= $edit ? "Update Data" : "Tambah ke Tabel" ?></button>
            <?php if ($edit): ?>
                <a href="form.php" class="btn-link btn-secondary">Batal Edit</a>
            <?php endif; ?>
        </form>
    </div>

    <!-- import csv -->
    <div class="card">
        <h3>Import Data dari File CSV</h3>
        <div class="form-group">
            <small>Format header wajib: <b>Nama Produk, Jumlah, Harga</b></small>
        </div>
        <form method="POST" enctype="multipart/form-data">
            <div class="form-group">
                <input type="file" name="file_csv" accept=".csv" required>
            </div>
            <button type="submit" name="import">Import ke Tabel</button>
        </form>
    </div>

    <!-- tombol export -->
    <div class="card">
        <h3>Export Laporan (Include Summary)</h3>
        <a href="?download=csv" class="btn-link btn-export">Download CSV</a>
        <a href="?download=json" class="btn-link btn-export">Download JSON</a>
    </div>

    <!-- tabel data -->
    <div class="card">
        <h3>Tabel Daftar Produk & Transaksi</h3>
        <table>
            <tr>
                <th>Nama Produk</th>
                <th>Jumlah</th>
                <th>Harga</th>
                <th>Total Harga</th>
                <th>Aksi</th>
            </tr>
            <?php
            $grand = 0;
            if (empty($daftar)):
                ?>
                <tr>
                    <td colspan="5" class="text-center">Belum ada data transaksi.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($daftar as $i):
                    $grand += $i['total'];
                    ?>
                    <tr>
                        <td><?= $i['nama'] ?></td>
                        <td><?= $i['jumlah'] ?></td>
                        <td>Rp <?= number_format($i['harga'], 0, ',', '.') ?></td>
                        <td>Rp <?= number_format($i['total'], 0, ',', '.') ?></td>
                        <td>
                            <a href="?edit=<?= $i['id'] ?>" class="btn-link btn-edit">Edit</a>
                            <a href="?hapus=<?= $i['id'] ?>" class="btn-link btn-delete"
                                onclick="return confirm('Yakin ingin menghapus?')">Hapus</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            <tr class="grand-row">
                <td colspan="3" class="text-right">Grand Total:</td>
                <td colspan="2">Rp <?= number_format($grand, 0, ',', '.') ?></td>
            </tr>
        </table>
    </div>

    <script>
        function hitung() {
            let jml = document.getElementById('jml').value;
            let hrg = document.getElementById('hrg').value;
            let total = (jml && hrg) ? (jml * hrg) : 0;
            document.getElementById('tot').innerText = "Rp " + total.toLocaleString('id-ID');
        }
        window.onload = hitung;
    </script>

</body>

</html>