<?php
require_once __DIR__ . '/koneksi.php';

$galat = [];
$old   = [];

/* ==========================================================================
   PROSES FORM (POST)
   ========================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['aksi'] ?? '') === 'setor') {
    $old        = $_POST;
    $idAnggota  = (int) ($_POST['id_anggota'] ?? 0);
    $idJenis    = (int) ($_POST['id_jenis_simpanan'] ?? 0);
    $idPengurus = (int) ($_POST['id_pengurus'] ?? 0);
    $tglSimpan  = trim((string) ($_POST['tgl_simpan'] ?? ''));
    $nominal    = $_POST['nominal_simpan'] ?? '';

    try {
        // Hanya anggota berstatus Aktif yang boleh menyetor.
        $anggota = $idAnggota > 0
            ? db_satu("SELECT id_anggota, nama_anggota FROM Anggota_Desa WHERE id_anggota = ? AND status_aktif = 'Aktif'", 'i', [$idAnggota])
            : null;
        if (!$anggota) {
            $galat[] = 'Pilih anggota yang berstatus Aktif.';
        }

        $jenis = $idJenis > 0
            ? db_satu("SELECT id_jenis_simpanan, nama_jenis, nominal_wajib_setor FROM Jenis_Simpanan WHERE id_jenis_simpanan = ?", 'i', [$idJenis])
            : null;
        if (!$jenis) {
            $galat[] = 'Pilih jenis simpanan.';
        }

        $pengurus = $idPengurus > 0
            ? db_satu("SELECT id_pengurus FROM Pengurus WHERE id_pengurus = ?", 'i', [$idPengurus])
            : null;
        if (!$pengurus) {
            $galat[] = 'Pilih pengurus pencatat.';
        }

        if (!tanggal_valid($tglSimpan)) {
            $galat[] = 'Tanggal setoran tidak valid.';
        }

        if (!is_numeric($nominal) || (float) $nominal <= 0 || (float) $nominal > 9999999999.99) {
            $galat[] = 'Nominal setoran harus lebih dari 0 dan tidak melebihi Rp 9.999.999.999.';
        }

        if (!$galat) {
            $nominal = (float) $nominal;
            db_eksekusi(
                "INSERT INTO Transaksi_Simpanan (id_anggota, id_jenis_simpanan, id_pengurus, tgl_simpan, nominal_simpan)
                 VALUES (?, ?, ?, ?, ?)",
                'iiisd',
                [$idAnggota, $idJenis, $idPengurus, $tglSimpan, $nominal]
            );

            $wajib = (float) $jenis['nominal_wajib_setor'];
            if ($jenis['nama_jenis'] !== 'Sukarela' && $wajib > 0 && $nominal < $wajib) {
                flash_set(
                    'warning',
                    'Setoran ' . $jenis['nama_jenis'] . ' ' . $anggota['nama_anggota'] . ' sebesar ' . rp($nominal)
                    . ' tersimpan, tetapi masih di bawah nominal wajib setor ' . rp($wajib) . '.'
                );
            } else {
                flash_set('success', 'Setoran ' . $jenis['nama_jenis'] . ' sebesar ' . rp($nominal) . ' atas nama ' . $anggota['nama_anggota'] . ' berhasil dicatat.');
            }
            redirect('simpanan.php');
        }
    } catch (mysqli_sql_exception $ex) {
        $galat[] = 'Setoran gagal disimpan: ' . $ex->getMessage();
    }
}

/* ==========================================================================
   DATA TAMPILAN
   ========================================================================== */
$daftarAnggota = db_semua("SELECT id_anggota, nama_anggota, dusun, rw FROM Anggota_Desa WHERE status_aktif = 'Aktif' ORDER BY nama_anggota");
$daftarJenis   = db_semua("SELECT id_jenis_simpanan, nama_jenis, nominal_wajib_setor, keterangan FROM Jenis_Simpanan ORDER BY FIELD(nama_jenis, 'Pokok', 'Wajib', 'Sukarela')");
$daftarPengurus = db_semua("SELECT id_pengurus, nama_pengurus, jabatan FROM Pengurus ORDER BY nama_pengurus");

// Riwayat: INNER JOIN 4 tabel
$riwayat = db_semua(
    "SELECT t.id_simpanan, t.tgl_simpan, t.nominal_simpan,
            a.nama_anggota, a.dusun, a.rw,
            j.nama_jenis,
            p.nama_pengurus
     FROM Transaksi_Simpanan t
     INNER JOIN Anggota_Desa a   ON t.id_anggota = a.id_anggota
     INNER JOIN Jenis_Simpanan j ON t.id_jenis_simpanan = j.id_jenis_simpanan
     INNER JOIN Pengurus p       ON t.id_pengurus = p.id_pengurus
     ORDER BY t.tgl_simpan DESC, t.id_simpanan DESC"
);
$totalRiwayat = array_sum(array_column($riwayat, 'nominal_simpan'));

render_head('Simpanan', 'simpanan');
page_header('bi-piggy-bank-fill', 'Simpanan Anggota', 'Catat setoran simpanan pokok, wajib, dan sukarela oleh anggota aktif.');

if ($galat) {
    echo alert_html('danger', $galat);
}
if (!$daftarAnggota) {
    echo alert_html('warning', 'Belum ada anggota berstatus Aktif. Aktifkan atau daftarkan anggota di halaman Anggota terlebih dahulu.');
}
if (!$daftarJenis || !$daftarPengurus) {
    echo alert_html('warning', 'Data Jenis Simpanan atau Pengurus masih kosong. Isi kedua tabel tersebut agar setoran dapat dicatat.');
}
?>

<div class="row g-4">
    <!-- Form setoran -->
    <div class="col-lg-4">
        <div class="panel">
            <div class="panel-head">
                <h2 class="panel-title"><i class="bi bi-plus-circle-fill text-crimson me-2"></i>Input setoran</h2>
            </div>
            <div class="panel-body">
                <form method="post" autocomplete="off">
                    <input type="hidden" name="aksi" value="setor">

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
                        <label for="id_jenis_simpanan" class="form-label">Jenis simpanan</label>
                        <select class="form-select" id="id_jenis_simpanan" name="id_jenis_simpanan" required>
                            <option value="" disabled <?= empty($old['id_jenis_simpanan']) ? 'selected' : '' ?>>Pilih jenis simpanan</option>
                            <?php foreach ($daftarJenis as $j): ?>
                                <option value="<?= (int) $j['id_jenis_simpanan'] ?>"
                                        data-nominal="<?= e((float) $j['nominal_wajib_setor']) ?>"
                                        data-ket="<?= e($j['keterangan']) ?>"
                                        <?= terpilih($old, 'id_jenis_simpanan', $j['id_jenis_simpanan']) ?>>
                                    <?= e($j['nama_jenis']) ?> (wajib setor <?= e(rp($j['nominal_wajib_setor'])) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="info-box mb-3" id="infoJenis" aria-live="polite">
                        Pilih jenis simpanan untuk melihat nominal wajib setor.
                    </div>

                    <div class="mb-3">
                        <label for="nominal_simpan" class="form-label">Nominal setoran (Rp)</label>
                        <input type="number" class="form-control" id="nominal_simpan" name="nominal_simpan" min="1" step="1" placeholder="Contoh: 50000" value="<?= nilai_lama($old, 'nominal_simpan') ?>" required>
                    </div>

                    <div class="mb-3">
                        <label for="id_pengurus" class="form-label">Pengurus pencatat</label>
                        <select class="form-select" id="id_pengurus" name="id_pengurus" required>
                            <option value="" disabled <?= empty($old['id_pengurus']) ? 'selected' : '' ?>>Pilih pengurus</option>
                            <?php foreach ($daftarPengurus as $p): ?>
                                <option value="<?= (int) $p['id_pengurus'] ?>" <?= terpilih($old, 'id_pengurus', $p['id_pengurus']) ?>>
                                    <?= e($p['nama_pengurus']) ?> (<?= e($p['jabatan']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-4">
                        <label for="tgl_simpan" class="form-label">Tanggal setoran</label>
                        <input type="date" class="form-control" id="tgl_simpan" name="tgl_simpan" value="<?= nilai_lama($old, 'tgl_simpan', date('Y-m-d')) ?>" required>
                    </div>

                    <button type="submit" class="btn btn-crimson w-100"><i class="bi bi-save2-fill me-2"></i>Simpan setoran</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Riwayat -->
    <div class="col-lg-8">
        <div class="panel">
            <div class="panel-head">
                <div>
                    <h2 class="panel-title">Riwayat setoran</h2>
                    <p class="panel-sub"><?= count($riwayat) ?> transaksi dengan total <?= e(rp($totalRiwayat)) ?></p>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-clean align-middle">
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Tanggal</th>
                            <th>Anggota</th>
                            <th>Jenis</th>
                            <th class="text-end">Nominal</th>
                            <th>Dicatat oleh</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$riwayat): ?>
                            <?= baris_kosong(6, 'Belum ada setoran yang tercatat.', 'bi-piggy-bank') ?>
                        <?php else: foreach ($riwayat as $i => $r): ?>
                            <tr>
                                <td><?= $i + 1 ?></td>
                                <td class="text-nowrap"><?= tgl_indo($r['tgl_simpan']) ?></td>
                                <td>
                                    <span class="fw-semibold"><?= e($r['nama_anggota']) ?></span>
                                    <span class="cell-sub">Dusun <?= e($r['dusun']) ?>, RW <?= e($r['rw']) ?></span>
                                </td>
                                <td><?= badge_jenis($r['nama_jenis']) ?></td>
                                <td class="num fw-semibold"><?= e(rp($r['nominal_simpan'])) ?></td>
                                <td><?= e($r['nama_pengurus']) ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php
$skrip = <<<'JS'
<script>
(function () {
    var selJenis = document.getElementById('id_jenis_simpanan');
    var inpNominal = document.getElementById('nominal_simpan');
    var info = document.getElementById('infoJenis');
    var fmt = new Intl.NumberFormat('id-ID');

    function perbarui(isiOtomatis) {
        var opsi = selJenis.options[selJenis.selectedIndex];
        if (!opsi || !opsi.dataset || opsi.value === '') {
            return;
        }
        var nominal = parseFloat(opsi.dataset.nominal) || 0;
        var ket = opsi.dataset.ket || '';

        var html = '<div class="info-row"><span>Nominal wajib setor</span><span>Rp ' + fmt.format(Math.round(nominal)) + '</span></div>';
        if (ket) {
            var teks = document.createElement('div');
            teks.textContent = ket;
            html += '<div class="mt-1">' + teks.innerHTML + '</div>';
        }
        info.innerHTML = html;

        if (isiOtomatis && nominal > 0) {
            inpNominal.value = Math.round(nominal);
        }
    }

    selJenis.addEventListener('change', function () { perbarui(true); });
    perbarui(false);
})();
</script>
JS;
render_foot($skrip);
