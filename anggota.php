<?php
require_once __DIR__ . '/koneksi.php';

$galat = [];
$old   = [];

/* ==========================================================================
   PROSES FORM (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    /* ---------- Tambah anggota ---------- */
    if ($aksi === 'tambah') {
        $old     = $_POST;
        $nik     = trim((string) ($_POST['nik'] ?? ''));
        $nama    = trim((string) ($_POST['nama_anggota'] ?? ''));
        $dusun   = (string) ($_POST['dusun'] ?? '');
        $rw      = trim((string) ($_POST['rw'] ?? ''));
        $noHp    = trim((string) ($_POST['no_hp'] ?? ''));
        $tglDaft = trim((string) ($_POST['tgl_daftar'] ?? ''));

        if (!preg_match('/^[0-9]{16}$/', $nik)) {
            $galat[] = 'NIK harus terdiri dari tepat 16 digit angka.';
        }
        if ($nama === '' || mb_strlen($nama) > 100) {
            $galat[] = 'Nama anggota wajib diisi (maksimal 100 karakter).';
        }
        if (!in_array($dusun, DAFTAR_DUSUN, true)) {
            $galat[] = 'Pilih dusun yang tersedia pada daftar.';
        }
        if (!preg_match('/^[0-9]{1,5}$/', $rw)) {
            $galat[] = 'RW harus berupa angka (maksimal 5 digit).';
        }
        if (!preg_match('/^[0-9]{9,15}$/', $noHp)) {
            $galat[] = 'Nomor HP harus berupa angka 9 sampai 15 digit.';
        }
        if (!tanggal_valid($tglDaft)) {
            $galat[] = 'Tanggal daftar tidak valid.';
        }

        if (!$galat) {
            try {
                db_eksekusi(
                    "INSERT INTO Anggota_Desa (nik, nama_anggota, dusun, rw, no_hp, tgl_daftar, status_aktif)
                     VALUES (?, ?, ?, ?, ?, ?, 'Aktif')",
                    'ssssss',
                    [$nik, $nama, $dusun, $rw, $noHp, $tglDaft]
                );
                flash_set('success', 'Anggota ' . $nama . ' berhasil didaftarkan.');
                redirect('anggota.php');
            } catch (mysqli_sql_exception $ex) {
                if ((int) $ex->getCode() === 1062) {
                    $pesanDb = strtolower($ex->getMessage());
                    if (str_contains($pesanDb, 'no_hp')) {
                        $galat[] = 'Nomor HP sudah dipakai anggota lain.';
                    } elseif (str_contains($pesanDb, 'nik')) {
                        $galat[] = 'NIK sudah terdaftar sebagai anggota.';
                    } else {
                        $galat[] = 'NIK atau nomor HP sudah terdaftar.';
                    }
                } else {
                    $galat[] = 'Data gagal disimpan: ' . $ex->getMessage();
                }
            }
        }
    }

    /* ---------- Ubah status Aktif / Nonaktif ---------- */
    elseif ($aksi === 'ubah_status') {
        $id         = (int) ($_POST['id_anggota'] ?? 0);
        $statusBaru = (string) ($_POST['status_baru'] ?? '');

        if ($id > 0 && in_array($statusBaru, ['Aktif', 'Nonaktif'], true)) {
            try {
                db_eksekusi(
                    "UPDATE Anggota_Desa SET status_aktif = ? WHERE id_anggota = ?",
                    'si',
                    [$statusBaru, $id]
                );
                flash_set('success', 'Status anggota berhasil diubah menjadi ' . $statusBaru . '.');
            } catch (mysqli_sql_exception $ex) {
                flash_set('danger', 'Status gagal diubah: ' . $ex->getMessage());
            }
        } else {
            flash_set('danger', 'Permintaan ubah status tidak valid.');
        }
        redirect('anggota.php');
    }

    /* ---------- Edit domisili (dusun dan RW) ---------- */
    elseif ($aksi === 'edit_domisili') {
        $id    = (int) ($_POST['id_anggota'] ?? 0);
        $dusun = (string) ($_POST['dusun'] ?? '');
        $rw    = trim((string) ($_POST['rw'] ?? ''));

        if ($id > 0 && in_array($dusun, DAFTAR_DUSUN, true) && preg_match('/^[0-9]{1,5}$/', $rw)) {
            try {
                db_eksekusi(
                    "UPDATE Anggota_Desa SET dusun = ?, rw = ? WHERE id_anggota = ?",
                    'ssi',
                    [$dusun, $rw, $id]
                );
                flash_set('success', 'Domisili anggota diperbarui menjadi Dusun ' . $dusun . ', RW ' . $rw . '.');
            } catch (mysqli_sql_exception $ex) {
                flash_set('danger', 'Domisili gagal diperbarui: ' . $ex->getMessage());
            }
        } else {
            flash_set('danger', 'Data domisili tidak valid. Pilih dusun dan isi RW dengan angka.');
        }
        redirect('anggota.php');
    }
}

/* ==========================================================================
   DATA TAMPILAN
   ========================================================================== */
$cari = trim((string) ($_GET['cari'] ?? ''));

if ($cari !== '') {
    $like = '%' . $cari . '%';
    $daftarAnggota = db_semua(
        "SELECT id_anggota, nik, nama_anggota, dusun, rw, no_hp, tgl_daftar, status_aktif
         FROM Anggota_Desa
         WHERE nama_anggota LIKE ? OR nik LIKE ? OR dusun LIKE ? OR no_hp LIKE ?
         ORDER BY id_anggota DESC",
        'ssss',
        [$like, $like, $like, $like]
    );
} else {
    $daftarAnggota = db_semua(
        "SELECT id_anggota, nik, nama_anggota, dusun, rw, no_hp, tgl_daftar, status_aktif
         FROM Anggota_Desa
         ORDER BY id_anggota DESC"
    );
}

$jmlAktif    = (int) db_nilai("SELECT COUNT(*) FROM Anggota_Desa WHERE status_aktif = 'Aktif'");
$jmlNonaktif = (int) db_nilai("SELECT COUNT(*) FROM Anggota_Desa WHERE status_aktif = 'Nonaktif'");

render_head('Data Anggota', 'anggota');
page_header('bi-people-fill', 'Data Anggota', 'Daftarkan anggota baru, ubah status keanggotaan, dan perbarui domisili.');

if ($galat) {
    echo alert_html('danger', $galat);
}
?>

<div class="row g-4">
    <!-- Form tambah anggota -->
    <div class="col-lg-4">
        <div class="panel">
            <div class="panel-head">
                <h2 class="panel-title"><i class="bi bi-person-plus-fill text-crimson me-2"></i>Tambah anggota</h2>
            </div>
            <div class="panel-body">
                <form method="post" autocomplete="off">
                    <input type="hidden" name="aksi" value="tambah">

                    <div class="mb-3">
                        <label for="nik" class="form-label">NIK</label>
                        <input type="text" class="form-control" id="nik" name="nik" inputmode="numeric" maxlength="16" pattern="[0-9]{16}" placeholder="16 digit angka" value="<?= nilai_lama($old, 'nik') ?>" required>
                    </div>

                    <div class="mb-3">
                        <label for="nama_anggota" class="form-label">Nama lengkap</label>
                        <input type="text" class="form-control" id="nama_anggota" name="nama_anggota" maxlength="100" value="<?= nilai_lama($old, 'nama_anggota') ?>" required>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-7">
                            <label for="dusun" class="form-label">Dusun</label>
                            <select class="form-select" id="dusun" name="dusun" required>
                                <option value="" disabled <?= empty($old['dusun']) ? 'selected' : '' ?>>Pilih dusun</option>
                                <?php foreach (DAFTAR_DUSUN as $d): ?>
                                    <option value="<?= e($d) ?>" <?= terpilih($old, 'dusun', $d) ?>><?= e($d) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-5">
                            <label for="rw" class="form-label">RW</label>
                            <input type="text" class="form-control" id="rw" name="rw" inputmode="numeric" maxlength="5" pattern="[0-9]{1,5}" placeholder="Contoh: 2" value="<?= nilai_lama($old, 'rw') ?>" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="no_hp" class="form-label">Nomor HP</label>
                        <input type="text" class="form-control" id="no_hp" name="no_hp" inputmode="numeric" maxlength="15" pattern="[0-9]{9,15}" placeholder="Contoh: 081234567890" value="<?= nilai_lama($old, 'no_hp') ?>" required>
                    </div>

                    <div class="mb-4">
                        <label for="tgl_daftar" class="form-label">Tanggal daftar</label>
                        <input type="date" class="form-control" id="tgl_daftar" name="tgl_daftar" value="<?= nilai_lama($old, 'tgl_daftar', date('Y-m-d')) ?>" required>
                        <div class="form-text">Anggota baru otomatis berstatus Aktif.</div>
                    </div>

                    <button type="submit" class="btn btn-crimson w-100"><i class="bi bi-person-check-fill me-2"></i>Simpan anggota</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Tabel anggota -->
    <div class="col-lg-8">
        <div class="panel">
            <div class="panel-head">
                <div>
                    <h2 class="panel-title">Daftar anggota</h2>
                    <p class="panel-sub"><?= $jmlAktif ?> aktif, <?= $jmlNonaktif ?> nonaktif</p>
                </div>
                <form method="get" class="d-flex gap-2" role="search">
                    <input type="search" name="cari" class="form-control form-control-sm" placeholder="Cari nama, NIK, dusun" value="<?= e($cari) ?>" aria-label="Cari anggota">
                    <button class="btn btn-sm btn-slate" type="submit"><i class="bi bi-search"></i></button>
                    <?php if ($cari !== ''): ?>
                        <a href="anggota.php" class="btn btn-sm btn-outline-slate">Reset</a>
                    <?php endif; ?>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-clean align-middle">
                    <thead>
                        <tr>
                            <th>Anggota</th>
                            <th>Domisili</th>
                            <th>Kontak</th>
                            <th>Terdaftar</th>
                            <th>Status</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$daftarAnggota): ?>
                            <?= baris_kosong(6, $cari !== '' ? 'Tidak ada anggota yang cocok dengan pencarian.' : 'Belum ada anggota terdaftar.', 'bi-people') ?>
                        <?php else: foreach ($daftarAnggota as $a): ?>
                            <?php $targetStatus = $a['status_aktif'] === 'Aktif' ? 'Nonaktif' : 'Aktif'; ?>
                            <tr>
                                <td>
                                    <span class="fw-semibold"><?= e($a['nama_anggota']) ?></span>
                                    <span class="cell-sub">NIK <?= e($a['nik']) ?></span>
                                </td>
                                <td>Dusun <?= e($a['dusun']) ?><span class="cell-sub">RW <?= e($a['rw']) ?></span></td>
                                <td><?= e($a['no_hp']) ?></td>
                                <td><?= tgl_indo($a['tgl_daftar']) ?></td>
                                <td><?= badge_status($a['status_aktif']) ?></td>
                                <td class="text-end text-nowrap">
                                    <button type="button" class="btn btn-sm btn-outline-slate btn-edit-domisili"
                                            data-bs-toggle="modal" data-bs-target="#modalDomisili"
                                            data-id="<?= (int) $a['id_anggota'] ?>"
                                            data-nama="<?= e($a['nama_anggota']) ?>"
                                            data-dusun="<?= e($a['dusun']) ?>"
                                            data-rw="<?= e($a['rw']) ?>">
                                        <i class="bi bi-geo-alt"></i> Domisili
                                    </button>
                                    <form method="post" class="d-inline" onsubmit="return confirm('Ubah status anggota ini menjadi <?= e($targetStatus) ?>?');">
                                        <input type="hidden" name="aksi" value="ubah_status">
                                        <input type="hidden" name="id_anggota" value="<?= (int) $a['id_anggota'] ?>">
                                        <input type="hidden" name="status_baru" value="<?= e($targetStatus) ?>">
                                        <button type="submit" class="btn btn-sm <?= $targetStatus === 'Nonaktif' ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                                            <i class="bi <?= $targetStatus === 'Nonaktif' ? 'bi-person-dash' : 'bi-person-check' ?>"></i>
                                            <?= $targetStatus === 'Nonaktif' ? 'Nonaktifkan' : 'Aktifkan' ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Modal edit domisili -->
<div class="modal fade" id="modalDomisili" tabindex="-1" aria-labelledby="judulModalDomisili" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" class="modal-content" style="border-radius:18px">
            <div class="modal-header">
                <h2 class="modal-title fs-5 fw-bold" id="judulModalDomisili">Edit domisili anggota</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="aksi" value="edit_domisili">
                <input type="hidden" name="id_anggota" id="edit_id">
                <p class="mb-3">Anggota: <strong id="edit_nama"></strong></p>
                <div class="row g-3">
                    <div class="col-7">
                        <label for="edit_dusun" class="form-label">Dusun</label>
                        <select class="form-select" id="edit_dusun" name="dusun" required>
                            <?php foreach (DAFTAR_DUSUN as $d): ?>
                                <option value="<?= e($d) ?>"><?= e($d) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-5">
                        <label for="edit_rw" class="form-label">RW</label>
                        <input type="text" class="form-control" id="edit_rw" name="rw" inputmode="numeric" maxlength="5" pattern="[0-9]{1,5}" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-slate" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-crimson"><i class="bi bi-check2-circle me-1"></i>Simpan domisili</button>
            </div>
        </form>
    </div>
</div>

<?php
$skrip = <<<'JS'
<script>
document.querySelectorAll('.btn-edit-domisili').forEach(function (tombol) {
    tombol.addEventListener('click', function () {
        document.getElementById('edit_id').value = tombol.dataset.id;
        document.getElementById('edit_nama').textContent = tombol.dataset.nama;
        document.getElementById('edit_dusun').value = tombol.dataset.dusun;
        document.getElementById('edit_rw').value = tombol.dataset.rw;
    });
});
</script>
JS;
render_foot($skrip);
