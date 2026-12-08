<?php
session_start();
date_default_timezone_set('Asia/Jakarta');

$file_penyimpanan = __DIR__ . '/data_kasir.csv';
$header_simpan = ['ID', 'Nama Produk', 'Jumlah', 'Harga', 'Total Harga'];

function muatDataCsv(string $path, array $header): array
{
    if (!file_exists($path)) {
        $fp = fopen($path, 'w');
        if ($fp !== false) {
            fputcsv($fp, $header);
            fclose($fp);
        }
        return [];
    }

    $fp = fopen($path, 'r');
    if ($fp === false) {
        return [];
    }

    $baris_pertama = fgetcsv($fp);
    if ($baris_pertama === false) {
        fclose($fp);
        return [];
    }

    $data = [];
    while (($row = fgetcsv($fp)) !== false) {
        if (empty(array_filter($row, fn($v) => trim((string) $v) !== ''))) {
            continue;
        }

        $id = trim((string) ($row[0] ?? ''));
        $nama = trim((string) ($row[1] ?? ''));
        $jumlah = (int) ($row[2] ?? 0);
        $harga = (int) ($row[3] ?? 0);
        $total = isset($row[4]) && is_numeric(trim((string) $row[4]))
            ? (int) $row[4]
            : ($jumlah * $harga);
        if ($id === '') {
            $id = uniqid();
        }

        $data[] = [
            'id' => $id,
            'nama' => $nama,
            'jumlah' => $jumlah,
            'harga' => $harga,
            'total' => $total
        ];
    }

    fclose($fp);
    return $data;
}

function simpanDataCsv(string $path, array $header, array $data): bool
{
    $fp = fopen($path, 'w');
    if ($fp === false) {
        return false;
    }

    if (flock($fp, LOCK_EX)) {
        fputcsv($fp, $header);
        foreach ($data as $item) {
            fputcsv($fp, [
                $item['id'],
                $item['nama'],
                $item['jumlah'],
                $item['harga'],
                $item['total']
            ]);
        }
        flock($fp, LOCK_UN);
    }

    fclose($fp);
    return true;
}

$daftar = muatDataCsv($file_penyimpanan, $header_simpan);
$edit = null;
$pesan = "";
$error = "";

//tambah,edit data
if (isset($_POST['simpan'])) {
    $id = trim((string) ($_POST['id'] ?? ''));
    $nama = trim((string) ($_POST['nama'] ?? ''));
    $jumlah = (int) ($_POST['jumlah'] ?? 0);
    $harga = (int) ($_POST['harga'] ?? 0);
    $total = $jumlah * $harga;

    if ($nama === '' || $jumlah < 1 || $harga < 0) {
        $error = "Input tidak valid! Pastikan Nama Produk terisi, Jumlah minimal 1, dan Harga tidak negatif.";
    } else {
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
            $_SESSION['notif'] = simpanDataCsv($file_penyimpanan, $header_simpan, $daftar)
                ? "Data berhasil diperbarui di CSV!"
                : "Gagal menyimpan perubahan ke CSV.";
        } else {
            $daftar[] = [
                'id' => uniqid(),
                'nama' => $nama,
                'jumlah' => $jumlah,
                'harga' => $harga,
                'total' => $total
            ];
            $_SESSION['notif'] = simpanDataCsv($file_penyimpanan, $header_simpan, $daftar)
                ? "Data berhasil ditambahkan ke CSV!"
                : "Gagal menambahkan data ke CSV.";
        }
        header("Location: form.php");
        exit;
    }
}

//hapus
if (isset($_GET['hapus'])) {
    $daftar = array_values(array_filter($daftar, fn($item) => $item['id'] !== $_GET['hapus']));
    $_SESSION['notif'] = simpanDataCsv($file_penyimpanan, $header_simpan, $daftar)
        ? "Data berhasil dihapus dari CSV!"
        : "Gagal menghapus data dari CSV.";
    header("Location: form.php");
    exit;
}

// ambil data
if (isset($_GET['edit'])) {
    foreach ($daftar as $item) {
        if ($item['id'] === $_GET['edit']) {
            $edit = $item;
            break;
        }
    }
}

//import dan validasi data kurang + validasi anti-duplikat
if (isset($_POST['import'])) {
    if (isset($_FILES['file_csv']) && $_FILES['file_csv']['error'] === 0) {
        $file = fopen($_FILES['file_csv']['tmp_name'], 'r');

        //ubah ke huruf kecil semua agar mudah dicek
        $header_csv = fgetcsv($file);
        $header_csv = $header_csv ? array_map(fn($h) => strtolower(trim(ltrim((string) $h, "\xEF\xBB\xBF"))), $header_csv) : [];
        $kolom_wajib = ['nama produk', 'jumlah', 'harga'];
        $kolom_kurang = array_diff($kolom_wajib, $header_csv);

        if (!empty($kolom_kurang)) {
            $error = "Import Ditolak! Header CSV kurang kolom: <b>" . implode(', ', $kolom_kurang) . "</b>";
        } else {
            $idx_nama = array_search('nama produk', $header_csv);
            $idx_jumlah = array_search('jumlah', $header_csv);
            $idx_harga = array_search('harga', $header_csv);

            $data_baru = [];
            $baris_ke = 2;
            $ada_error_baris = false;
            $label_summary = ['--- summary ---', 'total jenis produk', 'total barang terjual', 'grand total pendapatan'];

            while (($row = fgetcsv($file)) !== false) {
                if (empty(array_filter($row, fn($v) => trim((string) $v) !== ''))) {
                    $baris_ke++;
                    continue;
                }

                $kolom_pertama = strtolower(trim(ltrim((string) ($row[0] ?? ''), "\xEF\xBB\xBF")));
                if (in_array($kolom_pertama, $label_summary, true) || str_contains($kolom_pertama, 'summary')) {
                    break;
                }

                $kekurangan = [];
                $nama = trim((string) ($row[$idx_nama] ?? ''));
                $jumlah = trim((string) ($row[$idx_jumlah] ?? ''));
                $harga = trim((string) ($row[$idx_harga] ?? ''));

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

                $jumlah_int = (int) $jumlah;
                $harga_int = (int) $harga;
                $duplikat = false;

                foreach ($daftar as $lama) {
                    if (
                        strtolower($lama['nama']) === strtolower($nama) &&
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
                            strtolower($calon['nama']) === strtolower($nama) &&
                            $calon['jumlah'] === $jumlah_int &&
                            $calon['harga'] === $harga_int
                        ) {
                            $duplikat = true;
                            break;
                        }
                    }
                }

                if ($duplikat) {
                    $nama_aman = htmlspecialchars($nama);
                    $error = "Import Ditolak! Data pada <b>baris ke-$baris_ke</b> (<b>$nama_aman</b> - Jumlah: $jumlah_int, Harga: Rp " . number_format($harga_int, 0, ',', '.') . ") sudah ada (duplikat).";
                    $ada_error_baris = true;
                    break;
                }

                $data_baru[] = [
                    'id' => uniqid(),
                    'nama' => $nama,
                    'jumlah' => $jumlah_int,
                    'harga' => $harga_int,
                    'total' => $jumlah_int * $harga_int
                ];
                $baris_ke++;
            }

            if (!$ada_error_baris) {
                $daftar = array_merge($daftar, $data_baru);
                $_SESSION['notif'] = simpanDataCsv($file_penyimpanan, $header_simpan, $daftar)
                    ? count($data_baru) . " data berhasil di-import dan disimpan ke CSV!"
                    : "Data berhasil di-import, tapi gagal menyimpan ke CSV.";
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
        <div class="alert-sukses"><?= htmlspecialchars($pesan) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert-error"><?= $error ?></div>
    <?php endif; ?>

    <!-- form tambah/edit -->
    <div class="card">
        <h3><?= $edit ? "Edit Produk" : "Tambah Produk Manual" ?></h3>
        <form method="POST">
            <input type="hidden" name="id" value="<?= htmlspecialchars($edit['id'] ?? '') ?>">
            <div class="form-group">
                <label>Nama Produk</label>
                <input type="text" name="nama" required value="<?= htmlspecialchars($edit['nama'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label>Jumlah</label>
                <input type="number" name="jumlah" id="jml" required min="1"
                    value="<?= htmlspecialchars((string) ($edit['jumlah'] ?? '1')) ?>" oninput="hitung()">
            </div>
            <div class="form-group">
                <label>Harga Satuan</label>
                <input type="number" name="harga" id="hrg" required min="0"
                    value="<?= htmlspecialchars((string) ($edit['harga'] ?? '')) ?>" oninput="hitung()">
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
                        <td><?= htmlspecialchars($i['nama']) ?></td>
                        <td><?= (int) $i['jumlah'] ?></td>
                        <td>Rp <?= number_format((int) $i['harga'], 0, ',', '.') ?></td>
                        <td>Rp <?= number_format((int) $i['total'], 0, ',', '.') ?></td>
                        <td>
                            <a href="?edit=<?= urlencode($i['id']) ?>" class="btn-link btn-edit">Edit</a>
                            <a href="?hapus=<?= urlencode($i['id']) ?>" class="btn-link btn-delete"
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