<?php
/**
 * Estimasi Stok: stok gudang saat ini dikalikan harga Master Harga Mitra terbaru.
 * Hanya membaca data (tidak ada jurnal / perubahan stok). Dimuat dari profit_loss.php?tab=estimasi,
 * jadi aksesnya mengikuti menu Laba Rugi.
 */

use App\Core\Database;
use App\Core\Helper;
use App\Services\BukuService;
use App\Services\StockOnHandService;

$pageTitle = 'Estimasi Stok';

$jenisId = (int)($_GET['jenis'] ?? 0);
$mitraId = (int)($_GET['mitra'] ?? 0); // 0 = harga tertinggi tiap produk
$rp = fn($n) => Helper::formatRupiah($n);
$kg = fn($n) => number_format((float)$n, 2, ',', '.') . ' kg';
$warna = fn($n) => $n < 0 ? 'var(--bad-fg)' : 'var(--ok-fg)';
$untung = fn($n) => ($n > 0 ? '+' : '') . Helper::formatRupiah($n);

$db = Database::getConnection();
$produk = StockOnHandService::perProduk(['jenis_id' => $jenisId, 'tampil' => 'sisa']);
$mitras = BukuService::daftarMitra();

$harga = []; // [item_id][mitra_id] => harga/kg; harga 0 dianggap belum diisi
foreach ($db->query("SELECT mitra_id, item_id, harga_per_kg FROM master_harga WHERE harga_per_kg > 0") as $h) {
    $harga[(int)$h['item_id']][(int)$h['mitra_id']] = (float)$h['harga_per_kg'];
}
// Produk yang punya box di gudang tanpa harga beli: modalnya terlalu kecil, labanya terlalu besar
$modalKurang = array_flip($db->query("SELECT DISTINCT l.item_id FROM labels l WHERE " . StockOnHandService::SISA . " AND COALESCE(l.harga_beli_per_kg, 0) <= 0")->fetchAll(PDO::FETCH_COLUMN));

$nol = ['jual' => 0.0, 'modal' => 0.0, 'produk' => 0];
$totalMitra = array_fill_keys(array_column($mitras, 'id'), $nol);
$terbaik = $nol;
$totalModal = 0.0;
$totalKg = 0.0;

foreach ($produk as &$p) {
    $p['per_mitra'] = [];
    $totalModal += $p['sisa_nilai'];
    $totalKg += $p['sisa_kg'];
    foreach ($mitras as $m) {
        $h = $harga[$p['item_id']][$m['id']] ?? 0;
        if ($h <= 0) continue;
        $jual = round($p['sisa_kg'] * $h, 2);
        $p['per_mitra'][$m['id']] = ['harga' => $h, 'jual' => $jual, 'laba' => $jual - $p['sisa_nilai']];
        $totalMitra[$m['id']]['jual'] += $jual;
        $totalMitra[$m['id']]['modal'] += $p['sisa_nilai'];
        $totalMitra[$m['id']]['produk']++;
    }
    $p['jual_max'] = $p['per_mitra'] ? max(array_column($p['per_mitra'], 'jual')) : 0.0;
    if ($p['per_mitra']) {
        $terbaik['jual'] += $p['jual_max'];
        $terbaik['modal'] += $p['sisa_nilai'];
        $terbaik['produk']++;
    }
}
unset($p);
$jmlProduk = count($produk);


$namaMitra = array_column($mitras, 'nama', 'id');
if (!isset($namaMitra[$mitraId])) $mitraId = 0;

// Baris tabel sesuai pilihan "Dijual ke"
$baris = [];
$tanpaHarga = [];
foreach ($produk as $p) {
    if ($mitraId) {
        $x = $p['per_mitra'][$mitraId] ?? null;
        $ke = '';
    } else {
        $maks = array_filter($p['per_mitra'], fn($v) => $v['jual'] >= $p['jual_max']);
        $x = $maks ? reset($maks) : null;
        $ke = $maks ? $namaMitra[array_key_first($maks)] . (count($maks) > 1 ? ' +' . (count($maks) - 1) . ' lainnya' : '') : '';
    }
    if (!$x) $tanpaHarga[] = $p['nama_item'];
    $baris[] = $p + ['harga' => $x['harga'] ?? null, 'jual' => $x['jual'] ?? null, 'laba' => $x['laba'] ?? null, 'ke' => $ke];
}
// Untung terbesar di atas, yang belum ada harga di bawah
usort($baris, fn($a, $b) => ($b['laba'] ?? -INF) <=> ($a['laba'] ?? -INF));
$pilih = $mitraId ? $totalMitra[$mitraId] : $terbaik;
$labaPilih = $pilih['jual'] - $pilih['modal'];
$judulPilih = $mitraId ? $namaMitra[$mitraId] : 'harga tertinggi';

require_once __DIR__ . '/layout/header.php';
?>

<style>
    .es-kontrol { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
    .es-kontrol > div { min-width: 240px; }
    .es-ringkas { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); padding: 0; margin-bottom: 10px; }
    .es-ringkas > div { padding: 16px 20px; }
    .es-ringkas > div + div { border-left: 1px solid var(--border); }
    .es-label { font-size: 13px; color: var(--text-muted); }
    .es-angka { font-size: 24px; font-weight: 700; color: var(--text-main); margin-top: 2px; }
    .es-sub { font-size: 12px; color: var(--text-muted); }
    .es-info { font-size: 13px; color: var(--text-muted); margin: 0 0 14px; line-height: 1.6; }
    .es-info a { color: var(--aktif-fg); font-weight: 600; }
    .es-kanan { text-align: right; white-space: nowrap; }
    .es-daftar { margin-bottom: 20px; overflow-x: auto; }
    /* .table global memberi margin samping; dengan width 100% itu memotong kolom paling kanan */
    .es-per { display: inline-flex; align-items: center; gap: 8px; white-space: nowrap; font-size: 13px; color: var(--text-muted); margin: 0; }
    .es-per select { width: auto; min-width: 105px; }
    .es-daftar .sj-halaman-per { display: none; }
    .es-daftar .table { margin-left: 0; margin-right: 0; }
    .es-produk th, .es-produk td { box-sizing: border-box; padding-left: 10px; padding-right: 10px; }
    @media (max-width: 720px) {
        .es-kontrol > div { flex: 1 1 100%; }
        .es-per select { font-size: 16px; min-height: 40px; }
        .es-kontrol select { width: 100%; font-size: 16px; min-height: 44px; }
        .es-ringkas { grid-template-columns: 1fr; }
        .es-ringkas > div { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 11px 14px; }
        .es-ringkas > div + div { border-left: none; border-top: 1px solid var(--border); }
        .es-ringkas .es-angka { font-size: 17px; text-align: right; }
        /* tiap produk jadi satu blok: nama di atas, lalu pasangan label - nilai */
        .es-produk thead { display: none; }
        .es-produk, .es-produk tbody, .es-produk td { display: block; width: 100%; }
        .es-produk tr:not([hidden]) { display: block; padding: 10px 0; border-bottom: 1px solid var(--border); }
        .es-produk tbody tr:not([hidden]):not([style*="none"]) td { display: flex; justify-content: space-between; gap: 12px; border: none; padding: 3px 14px; text-align: right; }
        .es-produk td::before { content: attr(data-label); color: var(--text-muted); text-align: left; }
        .es-produk tbody tr:not([hidden]):not([style*="none"]) td.es-no, .es-produk tbody tr:not([hidden]):not([style*="none"]) td.es-nama { display: block; text-align: left; }
        .es-produk td.es-nama::before { display: none; }
        .es-produk td.es-no::before { content: 'No. '; }
    }
</style>

<div class="content-wrapper">

    <div class="page-header no-print">
        <div>
            <h1 class="page-title">Estimasi Stok</h1>
            <p class="page-subtitle">Perkiraan hasil kalau stok gudang dijual dengan harga mitra saat ini</p>
        </div>
        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
            <?php $eksporNama = 'Estimasi_Stok_' . date('Ymd'); $eksporJudul = 'Estimasi Stok, ' . $judulPilih . ' (' . date('d/m/Y') . ')'; $eksporTabel = 'tabelEksporEstimasi'; include __DIR__ . '/layout/ekspor.php'; ?>
        </div>
    </div>

    <form method="GET" class="es-kontrol no-print">
        <input type="hidden" name="page" value="profit_loss">
        <input type="hidden" name="tab" value="estimasi">
        <div>
            <label class="form-label">Dijual ke</label>
            <select name="mitra" class="form-control" onchange="this.form.submit()">
                <option value="0">Harga tertinggi tiap produk</option>
                <?php foreach ($mitras as $m): ?>
                    <option value="<?= (int)$m['id'] ?>" <?= (int)$m['id'] === $mitraId ? 'selected' : '' ?>><?= htmlspecialchars($m['nama']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="form-label">Jenis barang</label>
            <select name="jenis" class="form-control" onchange="this.form.submit()">
                <option value="0">Semua jenis</option>
                <?php foreach (BukuService::daftarKategori() as $j): ?>
                    <option value="<?= (int)$j['id'] ?>" <?= (int)$j['id'] === $jenisId ? 'selected' : '' ?>><?= htmlspecialchars($j['nama']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>

    <?php if (!$baris): ?>
        <div class="card" style="padding: 40px 20px; text-align: center; color: var(--text-muted);">Tidak ada stok di gudang untuk pilihan ini.</div>
    <?php else: ?>

        <div class="card es-ringkas">
            <div>
                <div class="es-label">Modal</div>
                <div class="es-angka"><?= $rp($pilih['modal']) ?></div>
            </div>
            <div>
                <div class="es-label">Perkiraan jual</div>
                <div class="es-angka"><?= $rp($pilih['jual']) ?></div>
            </div>
            <div>
                <div class="es-label">Perkiraan untung</div>
                <div class="es-angka" style="color: <?= $warna($labaPilih) ?>;"><?= $rp($labaPilih) ?></div>
            </div>
        </div>

        <p class="es-info">
            <?php if ($tanpaHarga): ?>
                Dihitung dari <?= $pilih['produk'] ?> dari <?= $jmlProduk ?> produk.
                <?= count($tanpaHarga) <= 3 ? htmlspecialchars(implode(', ', $tanpaHarga)) : count($tanpaHarga) . ' produk' ?> belum ada harga jual.
                <a href="index.php?page=master&amp;tab=harga_mitra">Isi harga</a>
                <br>
            <?php endif; ?>
            Untung belum dikurangi susut timbangan dan biaya operasional.
        </p>

        <div class="card es-daftar no-print">
            <table class="table es-produk" data-halaman="25">
                <thead>
                    <tr>
                        <th style="width: 56px;">No</th>
                        <th>Produk</th>
                        <th class="es-kanan">Stok</th>
                        <th class="es-kanan">Modal</th>
                        <th class="es-kanan">Harga jual /kg</th>
                        <th class="es-kanan">Perkiraan jual</th>
                        <th class="es-kanan">Untung</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($baris as $no => $p): $ada = $p['harga'] !== null; ?>
                        <tr>
                            <td class="es-no"><?= $no + 1 ?></td>
                            <td class="es-nama">
                                <strong><?= htmlspecialchars($p['nama_item']) ?></strong>
                                <div class="es-sub"><?= htmlspecialchars($p['kode_item']) ?><?= isset($modalKurang[$p['item_id']]) ? ' · ada box tanpa harga beli' : '' ?></div>
                            </td>
                            <td class="es-kanan" data-label="Stok" data-sort="<?= $p['sisa_kg'] ?>"><?= $kg($p['sisa_kg']) ?></td>
                            <td class="es-kanan" data-label="Modal" data-sort="<?= $p['sisa_nilai'] ?>"><?= $rp($p['sisa_nilai']) ?></td>
                            <td class="es-kanan" data-label="Harga jual /kg" data-sort="<?= (float)$p['harga'] ?>">
                                <span><?= $ada ? $rp($p['harga']) : '<span class="es-sub">belum diisi</span>' ?>
                                <?php if ($p['ke'] !== ''): ?><span class="es-sub" style="display: block;"><?= htmlspecialchars($p['ke']) ?></span><?php endif; ?></span>
                            </td>
                            <td class="es-kanan" data-label="Perkiraan jual" data-sort="<?= (float)$p['jual'] ?>"><?= $ada ? $rp($p['jual']) : '-' ?></td>
                            <td class="es-kanan" data-label="Untung" data-sort="<?= (float)$p['laba'] ?>" style="font-weight: 700; color: <?= $ada ? $warna($p['laba']) : 'var(--text-muted)' ?>;"><?= $ada ? $rp($p['laba']) : '-' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <table id="tabelEksporEstimasi" data-no-tools style="display: none;">
            <thead>
                <tr><th>No</th><th>Kode</th><th>Produk</th><th>Jenis</th><th>Stok (kg)</th><th>Modal</th><th>Dijual ke</th><th>Harga/kg</th><th>Perkiraan Jual</th><th>Untung</th></tr>
            </thead>
            <tbody>
                <?php foreach ($baris as $no => $p): $ada = $p['harga'] !== null; ?>
                    <tr>
                        <td><?= $no + 1 ?></td>
                        <td><?= htmlspecialchars($p['kode_item']) ?></td>
                        <td><?= htmlspecialchars($p['nama_item']) ?></td>
                        <td><?= htmlspecialchars($p['jenis']) ?></td>
                        <td><?= number_format($p['sisa_kg'], 2, ',', '.') ?></td>
                        <td><?= $rp($p['sisa_nilai']) ?></td>
                        <td><?= htmlspecialchars($mitraId ? $namaMitra[$mitraId] : ($p['ke'] ?: '-')) ?></td>
                        <td><?= $ada ? $rp($p['harga']) : 'belum diisi' ?></td>
                        <td><?= $ada ? $rp($p['jual']) : '-' ?></td>
                        <td><?= $ada ? $rp($p['laba']) : '-' ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<script>
// Nomor tetap urut 1, 2, 3 setelah tabel diurutkan atau dicari (berlanjut antar halaman)
(function () {
    const tbody = document.querySelector('.es-produk tbody');
    if (!tbody) return;
    new MutationObserver(function () {
        let n = 0;
        tbody.querySelectorAll('tr:not(.tt-hidden) > td.es-no').forEach(function (td) {
            const teks = String(++n);
            if (td.textContent !== teks) td.textContent = teks;
        });
    }).observe(tbody, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] });
})();

// Pilihan jumlah baris diletakkan di atas tabel, di samping pencarian (menggantikan yang di bawah)
window.addEventListener('load', function () {
    const kartu = document.querySelector('.es-daftar');
    const bar = kartu && kartu.querySelector('.tt-toolbar');
    const bawah = kartu && kartu.querySelector('.tt-pager .tt-per');
    if (!bar || !bawah) return; // baris sedikit: tidak perlu dipilih
    const label = document.createElement('div');
    label.className = 'es-per';
    label.innerHTML = 'Tampilkan <select class="form-control" aria-label="Jumlah baris per halaman">' + bawah.innerHTML + '</select> per halaman';
    bar.appendChild(label);
    label.querySelector('select').addEventListener('change', function () {
        const asli = kartu.querySelector('.tt-pager .tt-per');
        asli.value = this.value;
        asli.dispatchEvent(new Event('change', { bubbles: true }));
    });
});
</script>

<?php require_once __DIR__ . '/layout/footer.php'; ?>
