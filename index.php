<?php
require_once __DIR__ . '/koneksi.php';

/* ---------- Statistik ringkas ---------- */
$jmlAnggotaAktif  = (int) db_nilai("SELECT COUNT(*) FROM Anggota_Desa WHERE status_aktif = 'Aktif'");
$jmlAnggotaSemua  = (int) db_nilai("SELECT COUNT(*) FROM Anggota_Desa");
$totalSimpanan    = (float) db_nilai("SELECT COALESCE(SUM(nominal_simpan), 0) FROM Transaksi_Simpanan");
$jmlTransSimpanan = (int) db_nilai("SELECT COUNT(*) FROM Transaksi_Simpanan");
$pinjamanAktif    = db_satu("SELECT COUNT(*) AS jml, COALESCE(SUM(jumlah_pinjaman), 0) AS total
                             FROM Pengajuan_Pinjaman
                             WHERE status_pinjaman = 'Aktif'") ?? ['jml' => 0, 'total' => 0];
$sembako          = db_satu("SELECT COUNT(*) AS jml, COALESCE(SUM(total_harga), 0) AS total
                             FROM Unit_Usaha_Sembako") ?? ['jml' => 0, 'total' => 0];
$rataPinjaman     = (float) db_nilai("SELECT COALESCE(AVG(jumlah_pinjaman), 0) FROM Pengajuan_Pinjaman");

/* ---------- Laporan 1: INNER JOIN + GROUP BY + SUM/COUNT ---------- */
$sqlRekap = <<<'SQL'
SELECT a.dusun,
       a.rw,
       COUNT(DISTINCT a.id_anggota) AS jml_anggota,
       COUNT(t.id_simpanan)         AS jml_transaksi,
       SUM(t.nominal_simpan)        AS total_simpanan
FROM Anggota_Desa a
INNER JOIN Transaksi_Simpanan t ON a.id_anggota = t.id_anggota
GROUP BY a.dusun, a.rw
ORDER BY a.dusun, a.rw
SQL;
$rekapDusun = db_semua($sqlRekap);

/* ---------- Laporan 2: Single-Row Subquery ---------- */
$sqlDiAtasRata = <<<'SQL'
SELECT p.id_pinjaman,
       a.nama_anggota,
       p.tgl_pinjam,
       p.jumlah_pinjaman,
       p.bunga_persen,
       p.tenor_bulan,
       p.status_pinjaman
FROM Pengajuan_Pinjaman p
INNER JOIN Anggota_Desa a ON p.id_anggota = a.id_anggota
WHERE p.jumlah_pinjaman > (SELECT AVG(jumlah_pinjaman) FROM Pengajuan_Pinjaman)
ORDER BY p.jumlah_pinjaman DESC
SQL;
$pinjamanDiAtasRata = db_semua($sqlDiAtasRata);

/* ---------- Laporan 3: LEFT JOIN (anggota tanpa transaksi tetap tampil) ---------- */
$sqlStatusAnggota = <<<'SQL'
SELECT a.id_anggota,
       a.nama_anggota,
       a.dusun,
       a.rw,
       a.status_aktif,
       COUNT(t.id_simpanan)                AS jml_transaksi,
       COALESCE(SUM(t.nominal_simpan), 0)  AS total_setoran
FROM Anggota_Desa a
LEFT JOIN Transaksi_Simpanan t ON a.id_anggota = t.id_anggota
GROUP BY a.id_anggota, a.nama_anggota, a.dusun, a.rw, a.status_aktif
ORDER BY jml_transaksi DESC, a.nama_anggota ASC
SQL;
$statusAnggota = db_semua($sqlStatusAnggota);

$totalRekapAnggota   = array_sum(array_column($rekapDusun, 'jml_anggota'));
$totalRekapTransaksi = array_sum(array_column($rekapDusun, 'jml_transaksi'));
$totalRekapSimpanan  = array_sum(array_column($rekapDusun, 'total_simpanan'));

render_head('Dashboard', 'index');
?>

<section class="hero mb-4">
    <div class="hero-inner">
        <span class="db-badge"><span class="db-dot"></span>Database terhubung</span>
        <h1>Koperasi Desa Merah Putih</h1>
        <p class="lead mb-4">Catat setoran simpanan, kelola pinjaman dan angsuran, serta pantau penjualan sembako anggota dari satu portal.</p>
        <div class="d-flex flex-wrap gap-2">
            <a href="simpanan.php" class="btn btn-hero btn-hero-light"><i class="bi bi-piggy-bank-fill me-2"></i>Catat setoran</a>
            <a href="pinjaman.php" class="btn btn-hero btn-hero-ghost"><i class="bi bi-cash-coin me-2"></i>Ajukan pinjaman</a>
        </div>
        <span class="hero-meta"><?= e(DB_NAME) ?> di <?= e(DB_HOST) ?>, MySQL <?= e($koneksi->server_info) ?></span>
    </div>
</section>

<section class="row g-3 mb-4" aria-label="Statistik koperasi">
    <div class="col-sm-6 col-xl-3">
        <a href="anggota.php" class="stat-card">
            <div class="stat-icon ic-crimson"><i class="bi bi-people-fill"></i></div>
            <div class="stat-label">Anggota Aktif</div>
            <div class="stat-value"><?= number_format($jmlAnggotaAktif, 0, ',', '.') ?></div>
            <div class="stat-sub">dari <?= number_format($jmlAnggotaSemua, 0, ',', '.') ?> anggota terdaftar</div>
        </a>
    </div>
    <div class="col-sm-6 col-xl-3">
        <a href="simpanan.php" class="stat-card">
            <div class="stat-icon ic-slate"><i class="bi bi-piggy-bank-fill"></i></div>
            <div class="stat-label">Total Simpanan</div>
            <div class="stat-value"><?= e(rp($totalSimpanan)) ?></div>
            <div class="stat-sub"><?= number_format($jmlTransSimpanan, 0, ',', '.') ?> transaksi setoran</div>
        </a>
    </div>
    <div class="col-sm-6 col-xl-3">
        <a href="pinjaman.php" class="stat-card">
            <div class="stat-icon ic-amber"><i class="bi bi-cash-coin"></i></div>
            <div class="stat-label">Pinjaman Aktif</div>
            <div class="stat-value"><?= number_format((int) $pinjamanAktif['jml'], 0, ',', '.') ?> pinjaman</div>
            <div class="stat-sub">pokok berjalan <?= e(rp($pinjamanAktif['total'])) ?></div>
        </a>
    </div>
    <div class="col-sm-6 col-xl-3">
        <a href="sembako.php" class="stat-card">
            <div class="stat-icon ic-teal"><i class="bi bi-basket3-fill"></i></div>
            <div class="stat-label">Omzet Sembako</div>
            <div class="stat-value"><?= e(rp($sembako['total'])) ?></div>
            <div class="stat-sub"><?= number_format((int) $sembako['jml'], 0, ',', '.') ?> transaksi belanja</div>
        </a>
    </div>
</section>

<!-- Laporan 1 -->
<section class="panel mb-4">
    <div class="panel-head">
        <div>
            <h2 class="panel-title"><i class="bi bi-geo-alt-fill text-crimson me-2"></i>Rekap simpanan per dusun dan RW</h2>
            <p class="panel-sub">Total setoran anggota yang dikelompokkan menurut wilayah tempat tinggal.</p>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-clean align-middle">
            <thead>
                <tr>
                    <th>No</th>
                    <th>Dusun</th>
                    <th>RW</th>
                    <th class="text-end">Anggota menyimpan</th>
                    <th class="text-end">Transaksi</th>
                    <th class="text-end">Total simpanan</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rekapDusun): ?>
                    <?= baris_kosong(6, 'Belum ada transaksi simpanan yang dapat direkap.') ?>
                <?php else: foreach ($rekapDusun as $i => $r): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td class="fw-semibold"><?= e($r['dusun']) ?></td>
                        <td>RW <?= e($r['rw']) ?></td>
                        <td class="num"><?= (int) $r['jml_anggota'] ?></td>
                        <td class="num"><?= (int) $r['jml_transaksi'] ?></td>
                        <td class="num fw-semibold"><?= e(rp($r['total_simpanan'])) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
            <?php if ($rekapDusun): ?>
            <tfoot>
                <tr>
                    <td colspan="3">Jumlah keseluruhan</td>
                    <td class="num"><?= (int) $totalRekapAnggota ?></td>
                    <td class="num"><?= (int) $totalRekapTransaksi ?></td>
                    <td class="num"><?= e(rp($totalRekapSimpanan)) ?></td>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>
    </div>
    <details class="sql-peek">
        <summary>Lihat query (INNER JOIN, GROUP BY, SUM dan COUNT)</summary>
        <pre><code><?= e($sqlRekap) ?></code></pre>
    </details>
</section>

<!-- Laporan 2 -->
<section class="panel mb-4">
    <div class="panel-head">
        <div>
            <h2 class="panel-title"><i class="bi bi-graph-up-arrow text-crimson me-2"></i>Pinjaman di atas rata-rata</h2>
            <p class="panel-sub">Rata-rata seluruh pengajuan pinjaman saat ini: <strong><?= e(rp($rataPinjaman)) ?></strong></p>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-clean align-middle">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Anggota</th>
                    <th>Tanggal pinjam</th>
                    <th class="text-end">Jumlah pinjaman</th>
                    <th class="text-end">Bunga</th>
                    <th class="text-end">Tenor</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$pinjamanDiAtasRata): ?>
                    <?= baris_kosong(7, 'Tidak ada pinjaman yang melebihi rata-rata.') ?>
                <?php else: foreach ($pinjamanDiAtasRata as $p): ?>
                    <tr>
                        <td>#<?= (int) $p['id_pinjaman'] ?></td>
                        <td class="fw-semibold"><?= e($p['nama_anggota']) ?></td>
                        <td><?= tgl_indo($p['tgl_pinjam']) ?></td>
                        <td class="num fw-semibold"><?= e(rp($p['jumlah_pinjaman'])) ?></td>
                        <td class="num"><?= e(number_format((float) $p['bunga_persen'], 2, ',', '.')) ?>%</td>
                        <td class="num"><?= (int) $p['tenor_bulan'] ?> bulan</td>
                        <td><?= badge_status($p['status_pinjaman']) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <details class="sql-peek">
        <summary>Lihat query (single-row subquery)</summary>
        <pre><code><?= e($sqlDiAtasRata) ?></code></pre>
    </details>
</section>

<!-- Laporan 3 -->
<section class="panel">
    <div class="panel-head">
        <div>
            <h2 class="panel-title"><i class="bi bi-person-lines-fill text-crimson me-2"></i>Status anggota dan jumlah transaksi simpanan</h2>
            <p class="panel-sub">Anggota yang belum pernah menyetor tetap ditampilkan dengan 0 transaksi.</p>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-clean align-middle">
            <thead>
                <tr>
                    <th>No</th>
                    <th>Anggota</th>
                    <th>Domisili</th>
                    <th>Status</th>
                    <th class="text-end">Jumlah transaksi</th>
                    <th class="text-end">Total setoran</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$statusAnggota): ?>
                    <?= baris_kosong(6, 'Belum ada data anggota.', 'bi-people') ?>
                <?php else: foreach ($statusAnggota as $i => $s): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td class="fw-semibold"><?= e($s['nama_anggota']) ?></td>
                        <td>Dusun <?= e($s['dusun']) ?>, RW <?= e($s['rw']) ?></td>
                        <td><?= badge_status($s['status_aktif']) ?></td>
                        <td class="num">
                            <?php if ((int) $s['jml_transaksi'] === 0): ?>
                                <span class="badge rounded-pill badge-status badge-nol">0 transaksi</span>
                            <?php else: ?>
                                <?= (int) $s['jml_transaksi'] ?>
                            <?php endif; ?>
                        </td>
                        <td class="num"><?= e(rp($s['total_setoran'])) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <details class="sql-peek">
        <summary>Lihat query (LEFT JOIN)</summary>
        <pre><code><?= e($sqlStatusAnggota) ?></code></pre>
    </details>
</section>

<?php render_foot(); ?>
