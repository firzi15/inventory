<?php
/**
 * Koreksi surat jalan: keluar (berat dan harga jual) dan penerimaan (tab masuk). Hanya akun Akses::AKUN_LABA_RUGI.
 */

use App\Core\Helper;
use App\Services\KoreksiService;
use App\Services\KoreksiTerimaService;

$pageTitle = 'Koreksi Surat Jalan';
KoreksiTerimaService::ensureTable();
$masuk = ($_GET['tab'] ?? '') === 'masuk';
$id = $masuk ? 0 : (int)($_GET['id'] ?? 0);
$data = $id > 0 ? KoreksiService::nota($id) : null;
$daftar = ($masuk || $data) ? [] : KoreksiService::daftarNota();
$dipilih = $data || ($masuk && trim((string)($_GET['sj'] ?? '')) !== '');
$rp = fn($n) => Helper::formatRupiah($n);
$angka = fn($n) => rtrim(rtrim(number_format((float)$n, 2, '.', ''), '0'), '.');
$kg = fn($n) => number_format((float)$n, 2, ',', '.') . ' kg';

require_once __DIR__ . '/layout/header.php';
?>

<style>
    .ks-kartu { margin-bottom: 16px; padding: 16px 18px; }
    .ks-catatan { margin-bottom: 16px; font-size: 13px; }
    .ks-catatan summary { display: inline-flex; align-items: center; gap: 8px; cursor: pointer; list-style: none; padding: 6px 14px 6px 8px; border: 1px solid var(--border); border-radius: 999px; font-weight: 600; }
    .ks-catatan summary::-webkit-details-marker { display: none; }
    .ks-catatan ul { margin: 10px 0 0; padding: 12px 16px 12px 32px; border: 1px solid var(--border); border-radius: 10px; line-height: 1.7; }
    .ks-lencana { width: 20px; height: 20px; border-radius: 50%; background: #f59e0b; color: #fff; display: inline-flex; align-items: center; justify-content: center; font-style: italic; }
    .ks-kartu h2 { font-size: 15px; margin: 0 0 10px; }
    .ks-gulir { overflow-x: auto; }
    .ks-kartu .table { margin-left: 0; margin-right: 0; }
    .ks-kartu input[type="number"] { width: 130px; text-align: right; }
    .ks-berubah { border-color: #f59e0b !important; background: rgba(245, 158, 11, 0.12) !important; }
    .ks-kanan { text-align: right; white-space: nowrap; }
    .ks-kecil { font-size: 12px; color: var(--text-muted); }
    .ks-info { display: flex; gap: 24px; flex-wrap: wrap; font-size: 13px; }
    .ks-info b { display: block; font-size: 17px; }
    .ks-pakai { background: none; border: none; color: var(--aktif-fg); font-size: 12px; cursor: pointer; padding: 2px 0; }
    @media (max-width: 720px) {
        .ks-kartu input, .ks-kartu textarea { font-size: 16px; min-height: 40px; }
        .ks-kartu input[type="number"] { width: 140px; }
        .ks-isian thead, .ks-isian .ks-no { display: none; }
        .ks-isian, .ks-isian tbody, .ks-isian tr, .ks-isian td { display: block; width: 100%; min-width: 0 !important; box-sizing: border-box; white-space: normal; }
        .ks-isian tr { padding: 10px 0; border-bottom: 1px solid var(--border); }
        .ks-kartu .ks-isian td { border: none; padding: 3px 0; }
        .ks-isian td[data-label] { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 4px 12px; }
        .ks-isian td[data-label]::before { content: attr(data-label); color: var(--text-muted); font-size: 12px; }
        .ks-isian td[data-label] > div { width: 100%; }
        .ks-nama { font-weight: 700; }
        .ks-isian .ks-kecil { white-space: normal; }
    }
</style>

<div class="content-wrapper">
    <div class="page-header no-print">
        <div>
            <h1 class="page-title">Koreksi Surat Jalan</h1>
            <p class="page-subtitle"><?= $masuk
                ? 'Perbaiki berat atau harga beli dari pemasok. Faktur, utang, modal, dan nota mitra yang terkait ikut dibetulkan.'
                : 'Perbaiki berat atau harga jual yang salah. Yang berubah hanya tagihan mitra; modal, stok, dan pemasok tetap.' ?></p>
        </div>
        <?php if ($dipilih): ?>
            <a href="index.php?page=koreksi<?= $masuk ? '&amp;tab=masuk' : '' ?>" class="btn btn-outline">&larr; Pilih surat jalan lain</a>
        <?php endif; ?>
    </div>

    <?php if (!$dipilih): ?>
        <div class="no-print" style="display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 16px;">
            <a href="index.php?page=koreksi" class="btn <?= $masuk ? 'btn-outline' : 'btn-primary' ?>">Keluar ke mitra</a>
            <a href="index.php?page=koreksi&amp;tab=masuk" class="btn <?= $masuk ? 'btn-primary' : 'btn-outline' ?>">Penerimaan dari pemasok</a>
        </div>
    <?php endif; ?>

    <details class="ks-catatan no-print">
        <summary><span class="ks-lencana">i</span> Perlu diketahui sebelum koreksi</summary>
        <ul>
            <?php if ($masuk): ?>
                <li>Faktur dan utang pemasok, modal, serta nota mitra yang berisi box itu ikut dibetulkan.</li>
                <li>Kalau <b>berat</b> yang salah, tagihan mitra ikut berubah. Kalau hanya <b>harga beli</b>, tagihan mitra tetap.</li>
                <li>Faktur yang <b>sudah dibayar</b> tidak bisa dikoreksi turun. Batalkan dulu pembayaran pemasoknya, koreksi, lalu bayar ulang.</li>
                <li>Box di gudang yang beratnya berubah perlu <b>dicetak ulang labelnya</b>.</li>
            <?php else: ?>
                <li>Yang berubah hanya tagihan mitra. Modal, stok, dan utang pemasok tetap.</li>
                <li>Salah berat saat penerimaan? Koreksi lewat tab <b>Penerimaan dari pemasok</b>, bukan di sini.</li>
                <li>Harga naik pada nota lunas: setoran diatur ulang, sisa tagihan pindah ke nota yang lebih baru.</li>
                <li>Harga turun pada nota yang sudah dibayar: kelebihannya dipakai untuk nota lain yang belum lunas, sisanya jadi titipan mitra.</li>
                <li>Salah box, produk, atau mitra: batalkan surat jalan lalu buat ulang.</li>
            <?php endif; ?>
            <li>Backup dibuat otomatis setiap kali koreksi disimpan. Daftarnya ada di menu Backup.</li>
            <li>Tanggal yang sudah ditutup harus dibuka dulu di menu Tutup Harian.</li>
            <li>Setiap koreksi tercatat di riwayat. Cetak ulang surat jalan yang bertanda <b>REVISI</b> untuk mitra.</li>
        </ul>
    </details>

<?php if ($masuk): ?>
    <?php require __DIR__ . '/koreksi_penerimaan.php'; ?>

<?php elseif (!$data): ?>
    <?php if ($id > 0): ?><div class="card ks-kartu">Surat jalan tidak ditemukan atau sudah dibatalkan.</div><?php endif; ?>
    <div class="card ks-kartu">
        <div class="ks-gulir">
            <table class="table" data-halaman="15">
                <thead>
                    <tr><th>Surat Jalan</th><th>Tanggal</th><th>Mitra</th><th class="ks-kanan">Berat</th><th class="ks-kanan">Nilai</th><th class="ks-kanan">Aksi</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($daftar as $n): ?>
                        <tr>
                            <td><?= htmlspecialchars($n['sj']) ?><?php if ($n['revisi'] > 0): ?> <span class="badge">Revisi <?= (int)$n['revisi'] ?></span><?php endif; ?></td>
                            <td data-sort="<?= htmlspecialchars($n['created_at']) ?>"><?= date('d/m/Y H:i', strtotime($n['created_at'])) ?></td>
                            <td><?= htmlspecialchars((string)$n['nama_mitra']) ?></td>
                            <td class="ks-kanan"><?= $kg($n['total_kg']) ?></td>
                            <td class="ks-kanan"><?= $rp($n['total_nilai_jual']) ?></td>
                            <td class="ks-kanan"><a class="btn btn-outline btn-sm" href="index.php?page=koreksi&amp;id=<?= (int)$n['id'] ?>">Koreksi</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php else:
    $t = $data['nota'];
    $total = (float)$t['total_nilai_jual'];
    $produk = [];
    foreach ($data['box'] as $b) {
        $produk[$b['item_id']] ??= ['nama' => $b['nama_item'], 'harga' => (float)$b['harga_mitra'], 'master' => (float)$b['harga_master'], 'box' => 0, 'kg' => 0.0, 'campur' => false];
        $p = &$produk[$b['item_id']];
        $p['box']++;
        $p['kg'] += (float)$b['berat_netto'];
        if (abs($p['harga'] - (float)$b['harga_mitra']) > 0.005) $p['campur'] = true;
        unset($p);
    }
    $kunci = $data['tertutup'];
?>
    <div class="card ks-kartu">
        <div class="ks-info">
            <div>Surat jalan<b><?= htmlspecialchars($t['sj']) ?></b></div>
            <div>Mitra<b><?= htmlspecialchars((string)$t['nama_mitra']) ?></b></div>
            <div>Tanggal<b><?= date('d/m/Y H:i', strtotime($t['created_at'])) ?></b></div>
            <div>Nilai nota<b><?= $rp($total) ?></b></div>
            <div>Sudah dibayar<b><?= $rp($data['dibayar']) ?></b></div>
        </div>
        <?php if ($kunci): ?>
            <p style="color: var(--bad-fg); margin: 12px 0 0; font-size: 13px;">Tanggal nota ini sudah ditutup. Buka dulu di menu Tutup Harian untuk mengoreksi.</p>
        <?php endif; ?>
    </div>

    <form id="ksForm" onsubmit="return false;">
        <div class="card ks-kartu" data-no-tools>
            <h2>Harga jual per produk</h2>
            <div class="ks-gulir">
                <table class="table ks-isian">
                    <thead><tr><th>Produk</th><th class="ks-kanan">Box</th><th class="ks-kanan">Berat</th><th class="ks-kanan">Harga /kg</th></tr></thead>
                    <tbody>
                        <?php foreach ($produk as $item => $p): ?>
                            <tr>
                                <td class="ks-nama"><?= htmlspecialchars($p['nama']) ?></td>
                                <td class="ks-kanan" data-label="Box"><?= $p['box'] ?></td>
                                <td class="ks-kanan" data-label="Berat"><?= $kg($p['kg']) ?></td>
                                <td class="ks-kanan" data-label="Harga /kg">
                                    <input type="number" class="form-control ks-harga" style="display: inline-block;" min="1" step="1" inputmode="numeric"
                                        data-item="<?= (int)$item ?>" data-awal="<?= $angka($p['harga']) ?>" value="<?= $angka($p['harga']) ?>" <?= $kunci ? 'disabled' : '' ?>>
                                    <?php if ($p['campur']): ?><div class="ks-kecil">harga antar box berbeda; mengubah kolom ini menyamakan semua</div><?php endif; ?>
                                    <?php if ($p['master'] > 0 && abs($p['master'] - $p['harga']) > 0.005 && !$kunci): ?>
                                        <div><button type="button" class="ks-pakai" data-item="<?= (int)$item ?>" data-harga="<?= $angka($p['master']) ?>">Master sekarang <?= $rp($p['master']) ?> &middot; pakai</button></div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card ks-kartu" data-no-tools>
            <h2>Berat per box</h2>
            <div class="ks-gulir">
                <table class="table ks-isian">
                    <thead><tr><th>No</th><th>Produk</th><th class="ks-kanan">Berat (kg)</th><th class="ks-kanan">Subtotal</th></tr></thead>
                    <tbody>
                        <?php foreach ($data['box'] as $no => $b): ?>
                            <tr class="ks-box" data-id="<?= (int)$b['id'] ?>" data-item="<?= (int)$b['item_id'] ?>" data-harga="<?= $angka($b['harga_mitra']) ?>" data-jual="<?= $angka($b['total_jual']) ?>">
                                <td class="ks-no"><?= $no + 1 ?></td>
                                <td class="ks-nama"><?= htmlspecialchars($b['nama_item']) ?><div class="ks-kecil"><?= htmlspecialchars($b['id_label']) ?></div></td>
                                <td class="ks-kanan" data-label="Berat (kg)"><input type="number" class="form-control ks-berat" style="display: inline-block;" min="0.01" step="0.01" inputmode="decimal"
                                    data-awal="<?= $angka($b['berat_netto']) ?>" value="<?= $angka($b['berat_netto']) ?>" <?= $kunci ? 'disabled' : '' ?>></td>
                                <td class="ks-kanan ks-sub" data-label="Subtotal"><?= $rp($b['total_jual']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if (!$kunci): ?>
        <div class="card ks-kartu">
            <div class="ks-info" style="margin-bottom: 12px;">
                <div>Nilai sekarang<b><?= $rp($total) ?></b></div>
                <div>Nilai setelah koreksi<b id="ksBaru"><?= $rp($total) ?></b></div>
                <div>Selisih<b id="ksSelisih">Rp 0</b></div>
            </div>
            <label class="form-label" for="ksAlasan">Alasan koreksi (wajib)</label>
            <input type="text" id="ksAlasan" class="form-control" maxlength="255" placeholder="Contoh: harga master telat diperbarui">
            <div style="margin-top: 12px; text-align: right;">
                <button type="button" class="btn btn-primary" id="ksSimpan" disabled>Periksa &amp; Simpan</button>
            </div>
        </div>
        <?php endif; ?>
    </form>

    <?php if ($data['riwayat']): ?>
        <div class="card ks-kartu" data-no-tools>
            <h2>Riwayat koreksi</h2>
            <?php foreach ($data['riwayat'] as $r): $rinci = json_decode($r['rincian'], true) ?: []; ?>
                <div style="border-top: 1px solid var(--border); padding: 9px 0; font-size: 13px;">
                    <strong>Revisi <?= (int)$r['revisi'] ?></strong> &middot; <?= date('d/m/Y H:i', strtotime($r['created_at'])) ?> &middot; <?= htmlspecialchars((string)$r['nama_lengkap']) ?>
                    <div><?= $rp($r['total_lama']) ?> &rarr; <?= $rp($r['total_baru']) ?> &middot; <?= htmlspecialchars($r['alasan']) ?></div>
                    <?php foreach (($rinci['box'] ?? []) as $x): ?>
                        <div class="ks-kecil"><?= htmlspecialchars($x['produk'] . ' (' . $x['box'] . ')') ?>:
                            <?php if ($x['berat'][0] != $x['berat'][1]): ?>berat <?= $kg($x['berat'][0]) ?> &rarr; <?= $kg($x['berat'][1]) ?> <?php endif; ?>
                            <?php if ($x['harga'][0] != $x['harga'][1]): ?>harga <?= $rp($x['harga'][0]) ?> &rarr; <?= $rp($x['harga'][1]) ?><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <script>
    (function () {
        const trxId = <?= (int)$t['id'] ?>, totalLama = <?= $angka($total) ?>;
        const rupiah = n => (n < 0 ? '-' : '') + 'Rp ' + Math.abs(Math.round(n)).toLocaleString('en-US');
        const tombol = document.getElementById('ksSimpan');
        const hargaProduk = item => document.querySelector('.ks-harga[data-item="' + item + '"]');

        // Box yang berubah saja yang dikirim. Harga box mengikuti kolom produk hanya bila kolom itu diubah.
        function hitung() {
            const baris = {};
            let selisih = 0;
            document.querySelectorAll('.ks-box').forEach(tr => {
                const h = hargaProduk(tr.dataset.item), b = tr.querySelector('.ks-berat');
                const hargaDiubah = Number(h.value) !== Number(h.dataset.awal);
                const beratDiubah = Number(b.value) !== Number(b.dataset.awal);
                const harga = Number(hargaDiubah ? h.value : tr.dataset.harga);
                h.classList.toggle('ks-berubah', hargaDiubah);
                b.classList.toggle('ks-berubah', beratDiubah);
                let jual = Number(tr.dataset.jual);
                if (beratDiubah || harga !== Number(tr.dataset.harga)) {
                    jual = Math.round(Number(b.value) * harga * 100) / 100;
                    baris[tr.dataset.id] = { berat: b.value, harga: harga };
                    selisih += jual - Number(tr.dataset.jual);
                }
                tr.querySelector('.ks-sub').textContent = rupiah(jual);
            });
            if (tombol) {
                document.getElementById('ksBaru').textContent = rupiah(totalLama + selisih);
                document.getElementById('ksSelisih').textContent = (selisih > 0 ? '+' : '') + rupiah(selisih);
                tombol.disabled = Object.keys(baris).length === 0;
            }
            return baris;
        }

        async function kirim(action, baris) {
            const fd = new FormData();
            fd.append('id', trxId);
            fd.append('total_lama', totalLama);
            fd.append('alasan', document.getElementById('ksAlasan').value);
            fd.append('baris', JSON.stringify(baris));
            const res = await (await fetch('index.php?action=' + action, { method: 'POST', body: fd })).json();
            if (!res.success) throw new Error(res.message);
            return res;
        }

        document.getElementById('ksForm').addEventListener('input', hitung);
        document.querySelectorAll('.ks-pakai').forEach(btn => btn.addEventListener('click', () => {
            hargaProduk(btn.dataset.item).value = btn.dataset.harga;
            hitung();
        }));

        if (tombol) tombol.addEventListener('click', async () => {
            const baris = hitung();
            const alasan = document.getElementById('ksAlasan');
            if (alasan.value.trim().length < 3) {
                await Swal.fire({ icon: 'info', title: 'Isi alasan koreksi dulu' });
                alasan.focus();
                return;
            }
            tombol.disabled = true;
            try {
                const h = (await kirim('koreksi_periksa', baris)).hasil;
                let isi = '<div style="text-align:left;font-size:13px;line-height:1.8;">' +
                    'Nilai nota: <b>' + rupiah(h.total_lama) + ' &rarr; ' + rupiah(h.total_baru) + '</b><br>' +
                    'Sudah dibayar: ' + rupiah(h.dibayar) + '<br>Sisa tagihan nota: <b>' + rupiah(h.sisa) + '</b><br>';
                if (h.titipan > 0) isi += 'Kelebihan bayar ' + rupiah(h.titipan) + ' menjadi titipan mitra.<br>';
                const aman = teks => { const div = document.createElement('div'); div.textContent = teks; return div.innerHTML; };
                h.digeser.forEach(g => {
                    isi += 'Pembagian setoran digeser ' + rupiah(g.nominal) + ' dari ' + aman(g.sj) + ' (sisanya bertambah).<br>';
                });
                h.dipindah.forEach(g => {
                    isi += 'Kelebihan bayar ' + rupiah(g.nominal) + ' dipakai untuk ' + aman(g.sj) + ' (sisanya berkurang).<br>';
                });
                const ok = await Swal.fire({ icon: 'question', title: 'Simpan koreksi ini?', html: isi + '</div>', showCancelButton: true, confirmButtonText: 'Simpan', cancelButtonText: 'Batal' });
                if (ok.isConfirmed) {
                    const res = await kirim('koreksi_simpan', baris);
                    await Swal.fire({ icon: 'success', title: 'Tersimpan', text: res.message });
                    location.reload();
                    return;
                }
            } catch (e) {
                await Swal.fire({ icon: 'error', title: 'Tidak dapat diproses', text: e.message || 'Gagal terhubung ke server.' });
            }
            tombol.disabled = false;
        });
    })();
    </script>
<?php endif; ?>
</div>

<?php require_once __DIR__ . '/layout/footer.php'; ?>
