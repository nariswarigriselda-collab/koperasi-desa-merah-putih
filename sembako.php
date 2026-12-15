<?php
require_once __DIR__ . '/koneksi.php';

$galat = [];
$old   = [];

/* ==========================================================================
   PROSES FORM (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    /* ---------- Tambah transaksi belanja ---------- */
    if ($aksi === 'tambah') {
        $old         = $_POST;
        $idAnggota   = (int) ($_POST['id_anggota'] ?? 0);
        $idPengurus  = (int) ($_POST['id_pengurus'] ?? 0);
        $tglBelanja  = trim((string) ($_POST['tgl_belanja'] ?? ''));
        $namaBarang  = trim((string) ($_POST['nama_barang'] ?? ''));
        $jumlahBrg   = (string) ($_POST['jumlah_barang'] ?? '');
        $totalHarga  = $_POST['total_harga'] ?? '';

        try {
            $anggota = $idAnggota > 0
                ? db_satu("SELECT id_anggota, nama_anggota FROM Anggota_Desa WHERE id_anggota = ? AND status_aktif = 'Aktif'", 'i', [$idAnggota])
                : null;
            if (!$anggota) {
                $galat[] = 'Pilih anggota yang berstatus Aktif.';
            }
            if ($idPengurus < 1 || !db_satu("SELECT id_pengurus FROM Pengurus WHERE id_pengurus = ?", 'i', [$idPengurus])) {
                $galat[] = 'Pilih pengurus atau kasir yang melayani.';
            }
            if (!tanggal_valid($tglBelanja)) {
                $galat[] = 'Tanggal belanja tidak valid.';
            }
            if ($namaBarang === '' || mb_strlen($namaBarang) > 100) {
                $galat[] = 'Nama barang wajib diisi (maksimal 100 karakter).';
            }
            if (!ctype_digit($jumlahBrg) || (int) $jumlahBrg < 1 || (int) $jumlahBrg > 100000) {
                $galat[] = 'Jumlah barang harus berupa bilangan bulat minimal 1.';
            }
            if (!is_numeric($totalHarga) || (float) $totalHarga <= 0 || (float) $totalHarga > 9999999999.99) {
                $galat[] = 'Total harga harus lebih dari 0.';
            }

            if (!$galat) {
                $jumlahBrg  = (int) $jumlahBrg;
                $totalHarga = (float) $totalHarga;

                db_eksekusi(
                    "INSERT INTO Unit_Usaha_Sembako (id_anggota, id_pengurus, tgl_belanja, nama_barang, jumlah_barang, total_harga)
                     VALUES (?, ?, ?, ?, ?, ?)",
                    'iissid',
                    [$idAnggota, $idPengurus, $tglBelanja, $namaBarang, $jumlahBrg, $totalHarga]
                );
                flash_set('success', 'Belanja ' . $jumlahBrg . ' ' . $namaBarang . ' senilai ' . rp($totalHarga) . ' atas nama ' . $anggota['nama_anggota'] . ' berhasil dicatat.');
                redirect('sembako.php');
            }
        } catch (mysqli_sql_exception $ex) {
            $galat[] = 'Transaksi gagal disimpan: ' . $ex->getMessage();
        }
    }

    /* ---------- Batal / hapus transaksi ---------- */
    elseif ($aksi === 'hapus') {
        $id = (int) ($_POST['id_transaksi_sembako'] ?? 0);
        try {
            $terhapus = $id > 0
                ? db_eksekusi("DELETE FROM Unit_Usaha_Sembako WHERE id_transaksi_sembako = ?", 'i', [$id])
                : 0;
            if ($terhapus > 0) {
                flash_set('success', 'Transaksi sembako #' . $id . ' berhasil dibatalkan dan dihapus.');
            } else {
                flash_set('warning', 'Transaksi tidak ditemukan atau sudah dihapus.');
            }
        } catch (mysqli_sql_exception $ex) {
            flash_set('danger', 'Transaksi gagal dihapus: ' . $ex->getMessage());
        }
        redirect('sembako.php');
    }
}

/* ==========================================================================
   DATA TAMPILAN
   ========================================================================== */
$daftarAnggota  = db_semua("SELECT id_anggota, nama_anggota, dusun, rw FROM Anggota_Desa WHERE status_aktif = 'Aktif' ORDER BY nama_anggota");
$daftarPengurus = db_semua("SELECT id_pengurus, nama_pengurus, jabatan FROM Pengurus ORDER BY nama_pengurus");
$saranBarang    = db_semua("SELECT DISTINCT nama_barang FROM Unit_Usaha_Sembako ORDER BY nama_barang LIMIT 50");

$riwayat = db_semua(
    "SELECT u.id_transaksi_sembako, u.tgl_belanja, u.nama_barang, u.jumlah_barang, u.total_harga,
            a.nama_anggota, a.dusun, a.rw,
            p.nama_pengurus
     FROM Unit_Usaha_Sembako u
     INNER JOIN Anggota_Desa a ON u.id_anggota = a.id_anggota
     INNER JOIN Pengurus p     ON u.id_pengurus = p.id_pengurus
     ORDER BY u.tgl_belanja DESC, u.id_transaksi_sembako DESC"
);
$totalOmzet = array_sum(array_column($riwayat, 'total_harga'));

render_head('Unit Usaha Sembako', 'sembako');
page_header('bi-basket3-fill', 'Unit Usaha Sembako', 'Catat belanja sembako anggota dan pantau omzet unit usaha koperasi.');

if ($galat) {
    echo alert_html('danger', $galat);
}
if (!$daftarAnggota || !$daftarPengurus) {
    echo alert_html('warning', 'Transaksi belum bisa dicatat karena belum ada anggota Aktif atau data Pengurus masih kosong.');
}
?>

<div class="row g-4">
    <!-- Form belanja -->
    <div class="col-lg-4">
        <div class="panel">
            <div class="panel-head">
                <h2 class="panel-title"><i class="bi bi-cart-plus-fill text-crimson me-2"></i>Input belanja sembako</h2>
            </div>
            <div class="panel-body">
                <form method="post" autocomplete="off">
                    <input type="hidden" name="aksi" value="tambah">

                    <div class="mb-3">
                        <label for="id_anggota" class="form-label">Anggota (aktif)</label>
                        <select class="form-select" id="id_anggota" name="id_anggota" required>
                            <option value="" disabled <?= empty($old['id_anggota']) ? 'selected' : '' ?>>Pilih anggota</option>
                            <?php foreach ($daftarAnggota as $a): ?>
                                <option value="<?= (int) $a['id_anggota'] ?>" <?= terpilih($old, 'id_anggota', $a['id_anggota']) ?>>
                                    <?= e($a['nama_anggota']) ?> (<?= e($a['dusun']) ?>, RW <?= e($a['rw']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="id_pengurus" class="form-label">Pengurus atau kasir</label>
                        <select class="form-select" id="id_pengurus" name="id_pengurus" required>
                            <option value="" disabled <?= empty($old['id_pengurus']) ? 'selected' : '' ?>>Pilih pengurus</option>
                            <?php foreach ($daftarPengurus as $p): ?>
                                <option value="<?= (int) $p['id_pengurus'] ?>" <?= terpilih($old, 'id_pengurus', $p['id_pengurus']) ?>>
                                    <?= e($p['nama_pengurus']) ?> (<?= e($p['jabatan']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="nama_barang" class="form-label">Nama barang</label>
                        <input type="text" class="form-control" id="nama_barang" name="nama_barang" maxlength="100" list="saranBarang" placeholder="Contoh: Beras 5 kg" value="<?= nilai_lama($old, 'nama_barang') ?>" required>
                        <datalist id="saranBarang">
                            <?php foreach ($saranBarang as $s): ?>
                                <option value="<?= e($s['nama_barang']) ?>"></option>
                            <?php endforeach; ?>
                        </datalist>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-5">
                            <label for="jumlah_barang" class="form-label">Jumlah</label>
                            <input type="number" class="form-control" id="jumlah_barang" name="jumlah_barang" min="1" step="1" value="<?= nilai_lama($old, 'jumlah_barang', '1') ?>" required>
                        </div>
                        <div class="col-7">
                            <label for="total_harga" class="form-label">Total harga (Rp)</label>
                            <input type="number" class="form-control" id="total_harga" name="total_harga" min="1" step="1" value="<?= nilai_lama($old, 'total_harga') ?>" required>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="tgl_belanja" class="form-label">Tanggal belanja</label>
                        <input type="date" class="form-control" id="tgl_belanja" name="tgl_belanja" value="<?= nilai_lama($old, 'tgl_belanja', date('Y-m-d')) ?>" required>
                    </div>

                    <button type="submit" class="btn btn-crimson w-100"><i class="bi bi-bag-check-fill me-2"></i>Simpan transaksi</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Riwayat -->
    <div class="col-lg-8">
        <div class="panel">
            <div class="panel-head">
                <div>
                    <h2 class="panel-title">Riwayat belanja</h2>
                    <p class="panel-sub"><?= count($riwayat) ?> transaksi dengan omzet <?= e(rp($totalOmzet)) ?></p>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-clean align-middle">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Tanggal</th>
                            <th>Anggota</th>
                            <th>Barang</th>
                            <th class="text-end">Jumlah</th>
                            <th class="text-end">Total harga</th>
                            <th>Kasir</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$riwayat): ?>
                            <?= baris_kosong(8, 'Belum ada transaksi belanja sembako.', 'bi-basket3') ?>
                        <?php else: foreach ($riwayat as $i => $r): ?>
                            <tr>
                                <td><?= $i + 1 ?></td>
                                <td class="text-nowrap"><?= tgl_indo($r['tgl_belanja']) ?></td>
                                <td>
                                    <span class="fw-semibold"><?= e($r['nama_anggota']) ?></span>
                                    <span class="cell-sub">Dusun <?= e($r['dusun']) ?>, RW <?= e($r['rw']) ?></span>
                                </td>
                                <td><?= e($r['nama_barang']) ?></td>
                                <td class="num"><?= (int) $r['jumlah_barang'] ?></td>
                                <td class="num fw-semibold"><?= e(rp($r['total_harga'])) ?></td>
                                <td><?= e($r['nama_pengurus']) ?></td>
                                <td class="text-end">
                                    <form method="post" class="d-inline" onsubmit="return confirm('Batalkan dan hapus transaksi sembako #<?= (int) $r['id_transaksi_sembako'] ?>? Tindakan ini tidak dapat dikembalikan.');">
                                        <input type="hidden" name="aksi" value="hapus">
                                        <input type="hidden" name="id_transaksi_sembako" value="<?= (int) $r['id_transaksi_sembako'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash3"></i> Batal</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                    <?php if ($riwayat): ?>
                    <tfoot>
                        <tr>
                            <td colspan="5">Total omzet</td>
                            <td class="num"><?= e(rp($totalOmzet)) ?></td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </div>
</div>

<?php render_foot(); ?>
