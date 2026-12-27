<?php
/**
 * Tab "Penerimaan" di menu Koreksi: harga beli dan berat dari pemasok. Dimuat oleh views/koreksi.php.
 */

use App\Services\KoreksiTerimaService;

$sj = trim((string)($_GET['sj'] ?? ''));
$data = $sj !== '' ? KoreksiTerimaService::lihat($sj) : null;
?>

<?php if (!$data): ?>
    <?php if ($sj !== ''): ?><div class="card ks-kartu">Penerimaan tidak ditemukan atau sudah dibatalkan.</div><?php endif; ?>
    <div class="card ks-kartu">
        <div class="ks-gulir">
            <table class="table" data-halaman="15">
                <thead>
                    <tr><th>Surat Jalan</th><th>Tanggal</th><th>Pemasok</th><th class="ks-kanan">Nilai Faktur</th><th>Status</th><th class="ks-kanan">Aksi</th></tr>
                </thead>
                <tbody>
                    <?php foreach (KoreksiTerimaService::daftar() as $n): ?>
                        <tr>
                            <td><?= htmlspecialchars($n['sj']) ?><?php if ($n['revisi'] > 0): ?> <span class="badge">Revisi <?= (int)$n['revisi'] ?></span><?php endif; ?></td>
                            <td data-sort="<?= htmlspecialchars($n['tanggal_invoice']) ?>"><?= date('d/m/Y', strtotime($n['tanggal_invoice'])) ?></td>
                            <td><?= htmlspecialchars((string)$n['nama_vendor']) ?></td>
                            <td class="ks-kanan"><?= $rp($n['total_nominal']) ?></td>
                            <td><?= ['LUNAS' => 'Lunas', 'SEBAGIAN' => 'Sebagian', 'BELUM_BAYAR' => 'Belum bayar'][$n['status_bayar']] ?? htmlspecialchars($n['status_bayar']) ?></td>
                            <td class="ks-kanan"><a class="btn btn-outline btn-sm" href="index.php?page=koreksi&amp;tab=masuk&amp;sj=<?= urlencode($n['sj']) ?>">Koreksi</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php else:
    $f = $data['faktur'];
    $total = (float)$f['total_nominal'];
    $kunci = $data['tertutup'];
    $produk = [];
    foreach ($data['box'] as $b) {
        $produk[$b['item_id']] ??= ['nama' => $b['nama_item'], 'harga' => (float)$b['harga_beli_per_kg'], 'box' => 0, 'kg' => 0.0, 'campur' => false];
        $p = &$produk[$b['item_id']];
        $p['box']++;
        $p['kg'] += (float)$b['berat_netto'];
        if (abs($p['harga'] - (float)$b['harga_beli_per_kg']) > 0.005) $p['campur'] = true;
        unset($p);
    }
?>
    <div class="card ks-kartu">
        <div class="ks-info">
            <div>Surat jalan<b><?= htmlspecialchars($f['no_surat_jalan']) ?></b></div>
            <div>Pemasok<b><?= htmlspecialchars((string)$f['nama_vendor']) ?></b></div>
            <div>Tanggal<b><?= date('d/m/Y', strtotime($f['tanggal_invoice'])) ?></b></div>
            <div>Nilai faktur<b><?= $rp($total) ?></b></div>
            <div>Sudah dibayar<b><?= $rp($data['dibayar']) ?></b></div>
        </div>
        <?php if ($kunci): ?>
            <p style="color: var(--bad-fg); margin: 12px 0 0; font-size: 13px;">Tanggal penerimaan ini sudah ditutup. Buka dulu di menu Tutup Harian untuk mengoreksi.</p>
        <?php endif; ?>
    </div>

    <form id="ktForm" onsubmit="return false;">
        <div class="card ks-kartu" data-no-tools>
            <h2>Harga beli per produk</h2>
            <div class="ks-gulir">
                <table class="table ks-isian">
                    <thead><tr><th>Produk</th><th class="ks-kanan">Box</th><th class="ks-kanan">Berat</th><th class="ks-kanan">Harga beli /kg</th></tr></thead>
                    <tbody>
                        <?php foreach ($produk as $item => $p): ?>
                            <tr>
                                <td class="ks-nama"><?= htmlspecialchars($p['nama']) ?></td>
                                <td class="ks-kanan" data-label="Box"><?= $p['box'] ?></td>
                                <td class="ks-kanan" data-label="Berat"><?= $kg($p['kg']) ?></td>
                                <td class="ks-kanan" data-label="Harga beli /kg">
                                    <input type="number" class="form-control ks-harga" style="display: inline-block;" min="1" step="1" inputmode="numeric"
                                        data-item="<?= (int)$item ?>" data-awal="<?= $angka($p['harga']) ?>" value="<?= $angka($p['harga']) ?>" <?= $kunci ? 'disabled' : '' ?>>
                                    <?php if ($p['campur']): ?><div class="ks-kecil">harga antar box berbeda; mengubah kolom ini menyamakan semua</div><?php endif; ?>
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
                    <thead><tr><th>No</th><th>Produk</th><th class="ks-kanan">Berat (kg)</th><th class="ks-kanan">Subtotal beli</th></tr></thead>
                    <tbody>
                        <?php foreach ($data['box'] as $no => $b): $sub = round((float)$b['berat_netto'] * (float)$b['harga_beli_per_kg'], 2); ?>
                            <tr class="ks-box" data-id="<?= (int)$b['id'] ?>" data-item="<?= (int)$b['item_id'] ?>" data-harga="<?= $angka($b['harga_beli_per_kg']) ?>" data-nilai="<?= $angka($sub) ?>">
                                <td class="ks-no"><?= $no + 1 ?></td>
                                <td class="ks-nama"><?= htmlspecialchars($b['nama_item']) ?><div class="ks-kecil"><?= htmlspecialchars($b['id_label']) ?> &middot; <?= $b['mitra'] !== null ? 'sudah ke ' . htmlspecialchars($b['mitra']) : 'di gudang' ?></div></td>
                                <td class="ks-kanan" data-label="Berat (kg)"><input type="number" class="form-control ks-berat" style="display: inline-block;" min="0.01" step="0.01" inputmode="decimal"
                                    data-awal="<?= $angka($b['berat_netto']) ?>" value="<?= $angka($b['berat_netto']) ?>" <?= $kunci ? 'disabled' : '' ?>></td>
                                <td class="ks-kanan ks-sub" data-label="Subtotal beli"><?= $rp($sub) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if (!$kunci): ?>
        <div class="card ks-kartu">
            <div class="ks-info" style="margin-bottom: 12px;">
                <div>Faktur sekarang<b><?= $rp($total) ?></b></div>
                <div>Faktur setelah koreksi<b id="ktBaru"><?= $rp($total) ?></b></div>
                <div>Selisih<b id="ktSelisih">Rp 0</b></div>
            </div>
            <label class="form-label" for="ktAlasan">Alasan koreksi (wajib)</label>
            <input type="text" id="ktAlasan" class="form-control" maxlength="255" placeholder="Contoh: salah ketik berat saat timbang">
            <div style="margin-top: 12px; text-align: right;">
                <button type="button" class="btn btn-primary" id="ktSimpan" disabled>Periksa &amp; Simpan</button>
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
                            <?php if ($x['harga'][0] != $x['harga'][1]): ?>harga beli <?= $rp($x['harga'][0]) ?> &rarr; <?= $rp($x['harga'][1]) ?><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <script>
    (function () {
        const sj = <?= json_encode($f['no_surat_jalan'], JSON_HEX_TAG) ?>, totalLama = <?= $angka($total) ?>;
        const rupiah = n => (n < 0 ? '-' : '') + 'Rp ' + Math.abs(Math.round(n)).toLocaleString('en-US');
        const aman = teks => { const div = document.createElement('div'); div.textContent = teks; return div.innerHTML; };
        const tombol = document.getElementById('ktSimpan');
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
                let nilai = Number(tr.dataset.nilai);
                if (beratDiubah || harga !== Number(tr.dataset.harga)) {
                    nilai = Math.round(Number(b.value) * harga * 100) / 100;
                    baris[tr.dataset.id] = { berat: b.value, harga: harga };
                    selisih += nilai - Number(tr.dataset.nilai);
                }
                tr.querySelector('.ks-sub').textContent = rupiah(nilai);
            });
            if (tombol) {
                document.getElementById('ktBaru').textContent = rupiah(totalLama + selisih);
                document.getElementById('ktSelisih').textContent = (selisih > 0 ? '+' : '') + rupiah(selisih);
                tombol.disabled = Object.keys(baris).length === 0;
            }
            return baris;
        }

        async function kirim(action, baris) {
            const fd = new FormData();
            fd.append('sj', sj);
            fd.append('total_lama', totalLama);
            fd.append('alasan', document.getElementById('ktAlasan').value);
            fd.append('baris', JSON.stringify(baris));
            const res = await (await fetch('index.php?action=' + action, { method: 'POST', body: fd })).json();
            if (!res.success) throw new Error(res.message);
            return res;
        }

        document.getElementById('ktForm').addEventListener('input', hitung);

        if (tombol) tombol.addEventListener('click', async () => {
            const baris = hitung();
            const alasan = document.getElementById('ktAlasan');
            if (alasan.value.trim().length < 3) {
                await Swal.fire({ icon: 'info', title: 'Isi alasan koreksi dulu' });
                alasan.focus();
                return;
            }
            tombol.disabled = true;
            try {
                const h = (await kirim('koreksi_masuk_periksa', baris)).hasil;
                let isi = '<div style="text-align:left;font-size:13px;line-height:1.8;">' +
                    'Faktur pemasok: <b>' + rupiah(h.total_lama) + ' &rarr; ' + rupiah(h.total_baru) + '</b><br>' +
                    'Sisa utang ke pemasok: <b>' + rupiah(h.sisa) + '</b><br>';
                if (!h.nota.length) isi += 'Belum ada box yang berubah di nota mitra.<br>';
                h.nota.forEach(n => {
                    isi += '<hr><b>' + aman(n.sj) + '</b> (' + aman(n.mitra) + ')<br>';
                    isi += n.lama !== n.baru ? 'Tagihan mitra: <b>' + rupiah(n.lama) + ' &rarr; ' + rupiah(n.baru) + '</b><br>' : 'Tagihan mitra tetap; hanya modal dan laba.<br>';
                    if (n.titipan > 0) isi += 'Kelebihan bayar ' + rupiah(n.titipan) + ' menjadi titipan mitra.<br>';
                    n.digeser.forEach(g => { isi += 'Pembagian setoran digeser ' + rupiah(g.nominal) + ' dari ' + aman(g.sj) + '.<br>'; });
                    n.dipindah.forEach(g => { isi += 'Kelebihan bayar ' + rupiah(g.nominal) + ' dipakai untuk ' + aman(g.sj) + '.<br>'; });
                });
                if (h.cetak_ulang.length) isi += '<hr>Cetak ulang label: ' + aman(h.cetak_ulang.join(', ')) + '<br>';
                const ok = await Swal.fire({ icon: 'question', title: 'Simpan koreksi ini?', html: isi + '</div>', showCancelButton: true, confirmButtonText: 'Simpan', cancelButtonText: 'Batal' });
                if (ok.isConfirmed) {
                    const res = await kirim('koreksi_masuk_simpan', baris);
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
