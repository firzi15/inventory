<?php
/**
 * Profil Produk: katalog produk beserta foto, deskripsi, harga beli terakhir, dan stok gudang.
 */

use App\Core\Helper;
use App\Services\BukuService;
use App\Services\ProfilProdukService;

$pageTitle = 'Profil Produk';
$bolehEdit = ProfilProdukService::bolehEdit($_SESSION['user_login']['role'] ?? '');
$bolehUpload = ProfilProdukService::bolehUpload($_SESSION['user_login']['role'] ?? '');

$q         = trim((string)($_GET['q'] ?? ''));
$jenisId   = (int)($_GET['jenis'] ?? 0);
$pemasokId = (int)($_GET['pemasok'] ?? 0);
$fotoFlt   = in_array($_GET['foto'] ?? '', ['ada', 'belum'], true) ? $_GET['foto'] : '';
$hanyaStok = !isset($_GET['stok']) || $_GET['stok'] !== '0';
$mode      = ($_GET['mode'] ?? 'kartu') === 'daftar' ? 'daftar' : 'kartu';
$urut      = in_array($_GET['urut'] ?? '', ['stok_terbanyak', 'nama_asc', 'harga_tertinggi', 'harga_terendah'], true)
             ? $_GET['urut'] : 'stok_terbanyak';

$katalog = ProfilProdukService::katalog([
    'q'          => $q,
    'jenis_id'   => $jenisId,
    'pemasok_id' => $pemasokId,
    'foto'       => $fotoFlt,
    'stok'       => $hanyaStok ? '1' : '0',
    'urut'       => $urut,
]);

$totalAktif = $katalog['total_aktif'];
$rowsAll    = $katalog['rows'];
$totalHasil = count($rowsAll);

$perPage = 12;
$halMax  = max(1, (int)ceil($totalHasil / $perPage));
$hal     = min($halMax, max(1, (int)($_GET['hal'] ?? 1)));
$offset  = ($hal - 1) * $perPage;
$rows    = array_slice($rowsAll, $offset, $perPage);

$daftarJenis   = BukuService::daftarKategori();
$daftarPemasok = BukuService::daftarPemasok();

$rp = fn($n) => Helper::formatRupiah($n);
$kg = fn($n) => number_format((float)$n, 2, ',', '.') . ' kg';

$qs = function (array $ubah = []) {
    $params = array_merge($_GET, ['page' => 'profil_produk'], $ubah);
    return 'index.php?' . htmlspecialchars(http_build_query(array_filter($params, fn($v) => $v !== null && $v !== '')));
};

$eksporNama  = 'Profil_Produk_' . date('Ymd');
$eksporJudul = 'Profil Produk (' . date('d/m/Y') . ')';
$eksporTabel = 'tabelEksporProfilProduk';

require_once __DIR__ . '/layout/header.php';
?>

<style>
    .pp-breadcrumb { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; color: var(--text-muted); margin-bottom: 4px; }
    .pp-breadcrumb a { color: var(--primary, #0284c7); text-decoration: none; font-weight: 500; }
    .pp-breadcrumb a:hover { text-decoration: underline; }

    .pp-filter-card {
        padding: 14px 16px;
        margin-bottom: 16px;
        display: flex;
        gap: 12px;
        flex-wrap: wrap;
        align-items: flex-end;
    }
    .pp-filter-group { display: flex; flex-direction: column; gap: 4px; }
    .pp-switch-wrap {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        height: 38px;
        cursor: pointer;
        user-select: none;
        font-size: 13px;
        font-weight: 500;
        color: var(--text-main);
    }
    .pp-switch {
        position: relative;
        width: 38px;
        height: 22px;
        background: var(--border, #cbd5e1);
        border-radius: 999px;
        transition: background 0.2s;
        flex-shrink: 0;
    }
    .pp-switch::after {
        content: '';
        position: absolute;
        top: 3px;
        left: 3px;
        width: 16px;
        height: 16px;
        border-radius: 50%;
        background: #fff;
        box-shadow: 0 1px 3px rgba(0,0,0,0.2);
        transition: transform 0.2s;
    }
    .pp-switch-input { display: none; }
    .pp-switch-input:checked + .pp-switch { background: var(--primary, #0284c7); }
    .pp-switch-input:checked + .pp-switch::after { transform: translateX(16px); }

    .pp-mode-toggle {
        margin-left: auto;
        display: inline-flex;
        border: 1px solid var(--border);
        border-radius: 8px;
        overflow: hidden;
        background: var(--bg-card);
    }
    .pp-mode-btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 7px 12px;
        font-size: 13px;
        font-weight: 500;
        color: var(--text-muted);
        text-decoration: none;
        border: none;
        background: transparent;
        cursor: pointer;
    }
    .pp-mode-btn.active {
        background: rgba(2, 132, 199, 0.1);
        color: var(--primary, #0284c7);
        font-weight: 600;
    }

    .pp-meta-bar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
        margin-bottom: 14px;
        font-size: 13px;
        color: var(--text-muted);
    }
    .pp-meta-bar strong { color: var(--text-main); }

    .pp-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 16px;
        margin-bottom: 20px;
    }
    @media (max-width: 1200px) { .pp-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    @media (max-width: 900px)  { .pp-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 560px)  { .pp-grid { grid-template-columns: 1fr; } }

    .pp-card {
        background: var(--bg-card);
        border: 1px solid var(--border);
        border-radius: 12px;
        overflow: hidden;
        display: flex;
        flex-direction: column;
        transition: border-color 0.15s, box-shadow 0.15s;
    }
    .pp-card:hover {
        border-color: var(--primary, #0284c7);
        box-shadow: 0 4px 14px rgba(15, 23, 42, 0.06);
    }
    .pp-thumb {
        position: relative;
        width: 100%;
        aspect-ratio: 4 / 3;
        background: var(--bg-muted, #f1f5f9);
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        color: var(--text-muted);
        overflow: hidden;
        cursor: pointer;
    }
    .pp-thumb img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }
    .pp-thumb-empty {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 6px;
        font-size: 12px;
        color: var(--text-muted);
    }
    .pp-photo-count {
        position: absolute;
        bottom: 8px;
        right: 8px;
        background: rgba(15, 23, 42, 0.68);
        color: #fff;
        font-size: 11px;
        font-weight: 600;
        padding: 2px 7px;
        border-radius: 999px;
    }
    .pp-card-body {
        padding: 12px 14px 10px;
        flex: 1;
        display: flex;
        flex-direction: column;
        gap: 8px;
    }
    .pp-card-title {
        font-size: 14px;
        font-weight: 700;
        color: var(--text-main);
        line-height: 1.3;
    }
    .pp-badges { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
    .pp-badge-kode {
        font-family: 'JetBrains Mono', monospace;
        font-size: 11px;
        font-weight: 600;
        padding: 2px 8px;
        border-radius: 999px;
        background: rgba(2, 132, 199, 0.1);
        color: var(--primary, #0284c7);
    }
    .pp-badge-jenis {
        font-size: 11px;
        font-weight: 600;
        padding: 2px 8px;
        border-radius: 999px;
        background: var(--bg-muted, #f1f5f9);
        color: var(--text-muted);
        text-transform: uppercase;
    }
    .pp-metrics {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 8px;
        margin-top: 4px;
    }
    .pp-metric-label { font-size: 11px; color: var(--text-muted); margin-bottom: 2px; }
    .pp-metric-price { font-size: 14px; font-weight: 700; color: var(--text-main); }
    .pp-metric-price small { font-size: 11px; font-weight: 500; color: var(--text-muted); }
    .pp-metric-stock { font-size: 14px; font-weight: 700; color: #059669; text-align: right; }
    .pp-metric-stock.kosong { color: var(--text-muted); }
    .pp-metric-box { font-size: 11px; color: var(--text-muted); text-align: right; }

    .pp-card-foot {
        padding: 9px 14px;
        border-top: 1px solid var(--border);
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 8px;
        font-size: 11.5px;
        color: var(--text-muted);
    }
    .pp-card-foot-sup {
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .pp-link-profil {
        background: none;
        border: none;
        padding: 0;
        color: var(--primary, #0284c7);
        font-size: 12px;
        font-weight: 600;
        cursor: pointer;
        white-space: nowrap;
    }
    .pp-link-profil:hover { text-decoration: underline; }

    .pp-pager {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
        padding: 8px 0 18px;
        font-size: 13px;
        color: var(--text-muted);
    }
    .pp-pager-btns { display: flex; gap: 4px; align-items: center; }
    .pp-page-btn {
        min-width: 32px;
        height: 32px;
        padding: 0 8px;
        border-radius: 8px;
        border: 1px solid var(--border);
        background: var(--bg-card);
        color: var(--text-main);
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 13px;
        font-weight: 500;
    }
    .pp-page-btn.active {
        background: var(--primary, #0284c7);
        border-color: var(--primary, #0284c7);
        color: #fff;
        font-weight: 600;
    }
    .pp-page-btn.disabled { opacity: 0.45; pointer-events: none; }

    /* Modal */
    .pp-modal-backdrop {
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.55);
        z-index: 2000;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 16px;
    }
    .pp-modal-backdrop.open { display: flex; }
    .pp-modal {
        background: var(--bg-card);
        border: 1px solid var(--border);
        border-radius: 14px;
        width: 100%;
        max-width: 780px;
        max-height: 92vh;
        display: flex;
        flex-direction: column;
        overflow: hidden;
        box-shadow: 0 20px 50px rgba(15, 23, 42, 0.25);
    }
    .pp-modal-head {
        padding: 16px 20px 12px;
        border-bottom: 1px solid var(--border);
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 12px;
    }
    .pp-modal-eyebrow { font-size: 11px; font-weight: 700; letter-spacing: 0.05em; color: var(--text-muted); text-transform: uppercase; margin-bottom: 4px; }
    .pp-modal-title-row { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    .pp-modal-title { font-size: 18px; font-weight: 700; color: var(--text-main); margin: 0; }
    .pp-modal-close {
        background: none;
        border: none;
        font-size: 22px;
        line-height: 1;
        color: var(--text-muted);
        cursor: pointer;
        padding: 2px 6px;
    }
    .pp-modal-body {
        padding: 18px 20px;
        overflow-y: auto;
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 18px;
    }
    @media (max-width: 720px) { .pp-modal-body { grid-template-columns: 1fr; } }

    .pp-preview-box {
        position: relative;
        width: 100%;
        aspect-ratio: 4 / 3;
        border-radius: 10px;
        border: 1.5px dashed var(--border);
        background: var(--bg-muted, #f1f5f9);
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--text-muted);
    }
    .pp-preview-box img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .pp-tag-utama {
        position: absolute;
        top: 8px;
        left: 8px;
        background: var(--primary, #0284c7);
        color: #fff;
        font-size: 11px;
        font-weight: 600;
        padding: 3px 9px;
        border-radius: 999px;
    }
    .pp-tag-rasio {
        position: absolute;
        bottom: 8px;
        right: 8px;
        background: rgba(15, 23, 42, 0.72);
        color: #fff;
        font-size: 11px;
        font-weight: 600;
        padding: 2px 8px;
        border-radius: 6px;
    }
    .pp-thumb-strip {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
        margin-top: 10px;
    }
    .pp-mini-thumb {
        position: relative;
        width: 66px;
        height: 50px;
        border-radius: 8px;
        border: 1.5px solid var(--border);
        overflow: hidden;
        cursor: pointer;
        background: var(--bg-muted);
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .pp-mini-thumb.active { border-color: var(--primary, #0284c7); box-shadow: 0 0 0 2px rgba(2,132,199,0.2); }
    .pp-mini-thumb img { width: 100%; height: 100%; object-fit: cover; }
    .pp-mini-star {
        position: absolute;
        top: 2px;
        left: 2px;
        width: 18px;
        height: 18px;
        border-radius: 999px;
        border: none;
        background: rgba(15, 23, 42, 0.65);
        color: #fff;
        font-size: 11px;
        line-height: 18px;
        text-align: center;
        cursor: pointer;
        padding: 0;
    }
    .pp-mini-star.is-main { background: #f59e0b; color: #fff; }
    .pp-mini-del {
        position: absolute;
        top: 2px;
        right: 2px;
        width: 18px;
        height: 18px;
        border-radius: 999px;
        border: none;
        background: rgba(220, 38, 38, 0.85);
        color: #fff;
        font-size: 12px;
        line-height: 18px;
        text-align: center;
        cursor: pointer;
        padding: 0;
    }
    .pp-mini-add {
        width: 66px;
        height: 50px;
        border-radius: 8px;
        border: 1.5px dashed var(--border);
        background: transparent;
        color: var(--text-muted);
        font-size: 20px;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .pp-mini-add:hover { border-color: var(--primary, #0284c7); color: var(--primary, #0284c7); }

    .pp-dropzone {
        margin-top: 10px;
        padding: 14px 12px;
        border: 1.5px dashed #93c5fd;
        border-radius: 10px;
        background: rgba(2, 132, 199, 0.04);
        text-align: center;
        cursor: pointer;
        transition: background 0.15s, border-color 0.15s;
    }
    .pp-dropzone.dragover { background: rgba(2, 132, 199, 0.12); border-color: var(--primary, #0284c7); }
    .pp-dropzone-title { font-size: 13px; font-weight: 600; color: var(--text-main); margin-top: 4px; }
    .pp-dropzone-title span { color: var(--primary, #0284c7); text-decoration: underline; }
    .pp-dropzone-sub { font-size: 11px; color: var(--text-muted); margin-top: 2px; }

    /* Layar sentuh: tombol Kamera dan Galeri menggantikan kotak seret dan tombol + */
    .pp-pilih-sumber { display: none; gap: 8px; margin-top: 10px; }
    .pp-pilih-sumber .btn { flex: 1; min-height: 48px; justify-content: center; gap: 8px; }
    @media (pointer: coarse) {
        .pp-pilih-sumber { display: flex; }
        .pp-dropzone:not(.proses), .pp-mini-add { display: none !important; }
    }

    .pp-field-label { font-size: 11px; font-weight: 700; letter-spacing: 0.04em; color: var(--text-muted); text-transform: uppercase; margin-bottom: 6px; display: block; }
    .pp-desc-count { font-size: 11px; color: var(--text-muted); text-align: right; margin-top: 4px; }
    .pp-file-list { display: flex; flex-direction: column; gap: 6px; margin-top: 4px; max-height: 145px; overflow-y: auto; }
    .pp-file-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 8px;
        padding: 7px 10px;
        border: 1px solid var(--border);
        border-radius: 8px;
        font-size: 12px;
        background: var(--bg-body);
    }
    .pp-file-name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--text-main); }
    .pp-file-size { color: var(--text-muted); font-size: 11px; }
    .pp-file-status { font-weight: 600; font-size: 11.5px; white-space: nowrap; }
    .pp-file-status.ok { color: #059669; }
    .pp-file-status.busy { color: var(--primary, #0284c7); }

    .pp-info-box {
        margin-top: 10px;
        padding: 9px 11px;
        border-radius: 8px;
        background: var(--bg-muted, #f1f5f9);
        font-size: 11.5px;
        color: var(--text-muted);
        line-height: 1.45;
    }
    .pp-perm-note { font-size: 11.5px; color: var(--text-muted); margin-top: 10px; }

    .pp-modal-foot {
        padding: 12px 20px;
        border-top: 1px solid var(--border);
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px;
    }
    .pp-btn-danger-text {
        background: none;
        border: none;
        color: #dc2626;
        font-size: 13px;
        font-weight: 600;
        cursor: pointer;
        padding: 6px 4px;
    }
    .pp-btn-danger-text:hover { text-decoration: underline; }

    /* HP: modal selayar penuh, target sentuh lebih besar */
    @media (max-width: 720px) {
        .pp-modal-backdrop { padding: 0; }
        .pp-modal { max-width: none; height: 100vh; height: 100dvh; max-height: none; border: none; border-radius: 0; }
        .pp-modal-head { padding: 12px 14px 10px; }
        .pp-modal-title { font-size: 16px; }
        .pp-modal-close { min-width: 44px; min-height: 44px; }
        .pp-modal-body { flex: 1; min-height: 0; padding: 14px; align-content: start; grid-template-columns: minmax(0, 1fr); }
        .pp-thumb-strip { gap: 10px; }
        .pp-mini-thumb, .pp-mini-add { width: 96px; height: 76px; }
        .pp-mini-star, .pp-mini-del { width: 32px; height: 32px; font-size: 17px; line-height: 32px; }
        .pp-dropzone { padding: 18px 12px; }
        .pp-file-list { max-height: none; overflow: visible; }
        .pp-file-name { min-width: 0; }
        #ppDeskripsiInput { font-size: 16px; }
        .pp-modal-foot { flex-wrap: wrap; padding: 10px 14px calc(10px + env(safe-area-inset-bottom)); }
        .pp-modal-foot > div:last-child { flex: 1; justify-content: flex-end; }
        .pp-modal-foot .btn { min-height: 44px; justify-content: center; }
        .pp-modal-foot .btn-primary { flex: 1; }
        .pp-link-profil { min-height: 36px; }
    }
</style>

<div class="content-wrapper">

    <div class="page-header no-print">
        <div>
            <div class="pp-breadcrumb">
                <a href="index.php?page=purchase_book">&larr; Purchase Book</a>
                <span>/</span>
                <span>Profil Produk</span>
            </div>
            <h1 class="page-title">Profil Produk</h1>
            <p class="page-subtitle">Katalog produk beserta foto, harga beli terakhir, dan stok gudang</p>
        </div>
        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
            <?php include __DIR__ . '/layout/ekspor.php'; ?>
        </div>
    </div>

    <form method="GET" id="ppFilterForm" class="card pp-filter-card no-print">
        <input type="hidden" name="page" value="profil_produk">
        <input type="hidden" name="mode" value="<?= htmlspecialchars($mode) ?>">
        <input type="hidden" name="urut" value="<?= htmlspecialchars($urut) ?>">
        <input type="hidden" name="stok" id="ppStokHidden" value="<?= $hanyaStok ? '1' : '0' ?>">

        <div class="pp-filter-group" style="min-width: 210px; flex: 1;">
            <label class="form-label">Cari produk</label>
            <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" class="form-control" placeholder="Nama atau kode produk..." onkeydown="if(event.key==='Enter'){this.form.submit();}">
        </div>

        <div class="pp-filter-group" style="min-width: 155px;">
            <label class="form-label">Jenis</label>
            <select name="jenis" class="form-control" onchange="this.form.submit()">
                <option value="0">Semua jenis</option>
                <?php foreach ($daftarJenis as $j): ?>
                    <option value="<?= (int)$j['id'] ?>" <?= (int)$j['id'] === $jenisId ? 'selected' : '' ?>><?= htmlspecialchars($j['nama']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="pp-filter-group" style="min-width: 175px;">
            <label class="form-label">Pemasok</label>
            <select name="pemasok" class="form-control" onchange="this.form.submit()">
                <option value="0">Semua pemasok</option>
                <?php foreach ($daftarPemasok as $p): ?>
                    <option value="<?= (int)$p['id'] ?>" <?= (int)$p['id'] === $pemasokId ? 'selected' : '' ?>><?= htmlspecialchars($p['nama']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="pp-filter-group" style="min-width: 145px;">
            <label class="form-label">Foto</label>
            <select name="foto" class="form-control" onchange="this.form.submit()">
                <option value="" <?= $fotoFlt === '' ? 'selected' : '' ?>>Semua</option>
                <option value="ada" <?= $fotoFlt === 'ada' ? 'selected' : '' ?>>Sudah ada foto</option>
                <option value="belum" <?= $fotoFlt === 'belum' ? 'selected' : '' ?>>Belum ada foto</option>
            </select>
        </div>

        <div class="pp-filter-group">
            <label class="pp-switch-wrap">
                <input type="checkbox" class="pp-switch-input" <?= $hanyaStok ? 'checked' : '' ?> onchange="document.getElementById('ppStokHidden').value = this.checked ? '1' : '0'; this.form.submit();">
                <span class="pp-switch"></span>
                <span>Hanya yang ada stok</span>
            </label>
        </div>

        <div class="pp-mode-toggle">
            <a class="pp-mode-btn <?= $mode === 'kartu' ? 'active' : '' ?>" href="<?= $qs(['mode' => 'kartu', 'hal' => 1]) ?>">
                <i data-lucide="layout-grid" style="width: 14px; height: 14px;"></i>
                <span>Kartu</span>
            </a>
            <a class="pp-mode-btn <?= $mode === 'daftar' ? 'active' : '' ?>" href="<?= $qs(['mode' => 'daftar', 'hal' => 1]) ?>">
                <i data-lucide="list" style="width: 14px; height: 14px;"></i>
                <span>Daftar</span>
            </a>
        </div>
    </form>

    <div class="pp-meta-bar no-print">
        <div>
            <strong><?= number_format($totalAktif, 0, ',', '.') ?></strong> produk aktif
            &middot; <?= $hanyaStok ? 'menampilkan produk yang ada stok' : 'menampilkan semua produk' ?>
        </div>
        <div style="display: flex; align-items: center; gap: 6px;">
            <span>Urut:</span>
            <select class="form-control" style="width: auto; min-width: 165px; height: 32px; padding: 4px 10px; font-size: 12.5px;" onchange="location.href='<?= $qs(['urut' => '__U__', 'hal' => 1]) ?>'.replace('__U__', encodeURIComponent(this.value));">
                <option value="stok_terbanyak" <?= $urut === 'stok_terbanyak' ? 'selected' : '' ?>>stok terbanyak</option>
                <option value="nama_asc" <?= $urut === 'nama_asc' ? 'selected' : '' ?>>nama A-Z</option>
                <option value="harga_tertinggi" <?= $urut === 'harga_tertinggi' ? 'selected' : '' ?>>harga tertinggi</option>
                <option value="harga_terendah" <?= $urut === 'harga_terendah' ? 'selected' : '' ?>>harga terendah</option>
            </select>
        </div>
    </div>

    <?php if (empty($rows)): ?>
        <div class="card" style="padding: 40px 20px; text-align: center; color: var(--text-muted); margin-bottom: 20px;">
            Tidak ada produk yang sesuai dengan filter saat ini.
        </div>
    <?php elseif ($mode === 'kartu'): ?>
        <div class="pp-grid no-print">
            <?php foreach ($rows as $r): ?>
                <div class="pp-card" data-item-id="<?= (int)$r['id'] ?>">
                    <div class="pp-thumb" onclick="bukaModalProfil(<?= (int)$r['id'] ?>)">
                        <?php if (!empty($r['foto_utama'])): ?>
                            <img src="<?= htmlspecialchars($r['foto_utama']) ?>" alt="<?= htmlspecialchars($r['nama_item']) ?>" loading="lazy">
                            <?php if (count($r['fotos']) > 1): ?>
                                <span class="pp-photo-count"><?= count($r['fotos']) ?> foto</span>
                            <?php endif; ?>
                        <?php else: ?>
                            <div class="pp-thumb-empty">
                                <i data-lucide="camera" style="width: 28px; height: 28px; opacity: 0.6;"></i>
                                <span>Belum ada foto</span>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="pp-card-body">
                        <div class="pp-card-title"><?= htmlspecialchars($r['nama_item']) ?></div>
                        <div class="pp-badges">
                            <span class="pp-badge-kode"><?= htmlspecialchars($r['kode_item']) ?></span>
                            <span class="pp-badge-jenis"><?= htmlspecialchars($r['jenis']) ?></span>
                        </div>
                        <div class="pp-metrics">
                            <div>
                                <div class="pp-metric-label">Harga beli terakhir</div>
                                <div class="pp-metric-price">
                                    <?= $r['harga_terakhir'] > 0 ? $rp($r['harga_terakhir']) . '<small>/kg</small>' : '-' ?>
                                </div>
                            </div>
                            <div>
                                <div class="pp-metric-label" style="text-align: right;">Stok gudang</div>
                                <div class="pp-metric-stock <?= $r['stok_kg'] <= 0 ? 'kosong' : '' ?>"><?= $kg($r['stok_kg']) ?></div>
                                <div class="pp-metric-box"><?= number_format($r['stok_box'], 0, ',', '.') ?> box</div>
                            </div>
                        </div>
                    </div>
                    <div class="pp-card-foot">
                        <span class="pp-card-foot-sup" title="<?= htmlspecialchars($r['pemasok_terakhir']) ?>">
                            <?= $r['pemasok_terakhir'] !== '' ? 'Terakhir dari ' . htmlspecialchars($r['pemasok_terakhir']) : 'Belum ada penerimaan' ?>
                        </span>
                        <button type="button" class="pp-link-profil" onclick="bukaModalProfil(<?= (int)$r['id'] ?>)">Lihat profil &rarr;</button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="card no-print" style="overflow-x: auto; margin-bottom: 18px;">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width: 68px;">Foto</th>
                        <th>Kode</th>
                        <th>Nama Produk</th>
                        <th>Jenis</th>
                        <th style="text-align: right;">Harga Beli Terakhir</th>
                        <th>Pemasok Terakhir</th>
                        <th style="text-align: right;">Stok Gudang</th>
                        <th style="text-align: right;">Box</th>
                        <th style="text-align: right;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $r): ?>
                    <tr>
                        <td>
                            <div onclick="bukaModalProfil(<?= (int)$r['id'] ?>)" style="width: 52px; height: 39px; border-radius: 6px; overflow: hidden; background: var(--bg-muted); display: flex; align-items: center; justify-content: center; cursor: pointer;">
                                <?php if (!empty($r['foto_utama'])): ?>
                                    <img src="<?= htmlspecialchars($r['foto_utama']) ?>" alt="" style="width: 100%; height: 100%; object-fit: cover;">
                                <?php else: ?>
                                    <i data-lucide="camera" style="width: 16px; height: 16px; color: var(--text-muted);"></i>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td><span class="pp-badge-kode"><?= htmlspecialchars($r['kode_item']) ?></span></td>
                        <td style="font-weight: 600;"><?= htmlspecialchars($r['nama_item']) ?></td>
                        <td><span class="pp-badge-jenis"><?= htmlspecialchars($r['jenis']) ?></span></td>
                        <td style="text-align: right;"><?= $r['harga_terakhir'] > 0 ? $rp($r['harga_terakhir']) . '/kg' : '-' ?></td>
                        <td><?= $r['pemasok_terakhir'] !== '' ? htmlspecialchars($r['pemasok_terakhir']) : '-' ?></td>
                        <td style="text-align: right; font-weight: 600; color: <?= $r['stok_kg'] > 0 ? '#059669' : 'var(--text-muted)' ?>;"><?= $kg($r['stok_kg']) ?></td>
                        <td style="text-align: right;"><?= number_format($r['stok_box'], 0, ',', '.') ?></td>
                        <td style="text-align: right;">
                            <button type="button" class="pp-link-profil" onclick="bukaModalProfil(<?= (int)$r['id'] ?>)">Lihat profil &rarr;</button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <!-- Tabel tersembunyi untuk ekspor Excel & PDF seluruh hasil filter -->
    <table id="tabelEksporProfilProduk" style="display: none;">
        <thead>
            <tr>
                <th>Kode</th>
                <th>Nama Produk</th>
                <th>Jenis</th>
                <th>Harga Beli Terakhir</th>
                <th>Pemasok Terakhir</th>
                <th>Stok Gudang (kg)</th>
                <th>Jumlah Box</th>
                <th>Foto</th>
                <th>Deskripsi</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rowsAll as $r): ?>
            <tr>
                <td><?= htmlspecialchars($r['kode_item']) ?></td>
                <td><?= htmlspecialchars($r['nama_item']) ?></td>
                <td><?= htmlspecialchars($r['jenis']) ?></td>
                <td><?= $r['harga_terakhir'] > 0 ? $rp($r['harga_terakhir']) : '-' ?></td>
                <td><?= $r['pemasok_terakhir'] !== '' ? htmlspecialchars($r['pemasok_terakhir']) : '-' ?></td>
                <td><?= number_format($r['stok_kg'], 2, ',', '.') ?></td>
                <td><?= (int)$r['stok_box'] ?></td>
                <td><?= count($r['fotos']) > 0 ? count($r['fotos']) . ' foto' : 'Belum ada' ?></td>
                <td><?= htmlspecialchars($r['deskripsi']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <!-- Pagination -->
    <div class="pp-pager no-print">
        <div>
            <?php
            $awal  = $totalHasil > 0 ? $offset + 1 : 0;
            $akhir = min($totalHasil, $offset + count($rows));
            ?>
            Menampilkan <?= $awal ?>-<?= $akhir ?> dari <?= number_format($totalHasil, 0, ',', '.') ?> produk
        </div>
        <div class="pp-pager-btns">
            <a class="pp-page-btn <?= $hal <= 1 ? 'disabled' : '' ?>" href="<?= $qs(['hal' => 1]) ?>">&laquo;</a>
            <a class="pp-page-btn <?= $hal <= 1 ? 'disabled' : '' ?>" href="<?= $qs(['hal' => max(1, $hal - 1)]) ?>">&lsaquo;</a>
            <?php
            $halStart = max(1, $hal - 2);
            $halEnd   = min($halMax, $hal + 2);
            if ($halStart > 1) {
                echo '<a class="pp-page-btn" href="' . $qs(['hal' => 1]) . '">1</a>';
                if ($halStart > 2) echo '<span style="padding: 0 4px;">&hellip;</span>';
            }
            for ($i = $halStart; $i <= $halEnd; $i++) {
                echo '<a class="pp-page-btn ' . ($i === $hal ? 'active' : '') . '" href="' . $qs(['hal' => $i]) . '">' . $i . '</a>';
            }
            if ($halEnd < $halMax) {
                if ($halEnd < $halMax - 1) echo '<span style="padding: 0 4px;">&hellip;</span>';
                echo '<a class="pp-page-btn" href="' . $qs(['hal' => $halMax]) . '">' . $halMax . '</a>';
            }
            ?>
            <a class="pp-page-btn <?= $hal >= $halMax ? 'disabled' : '' ?>" href="<?= $qs(['hal' => min($halMax, $hal + 1)]) ?>">&rsaquo;</a>
            <a class="pp-page-btn <?= $hal >= $halMax ? 'disabled' : '' ?>" href="<?= $qs(['hal' => $halMax]) ?>">&raquo;</a>
        </div>
        <div>Per halaman <?= $perPage ?></div>
    </div>

</div>

<!-- Modal Foto & Deskripsi Produk -->
<div class="pp-modal-backdrop" id="ppModalBackdrop" onclick="if(event.target === this) tutupModalProfil();">
    <div class="pp-modal" role="dialog" aria-modal="true" aria-labelledby="ppModalTitle">
        <div class="pp-modal-head">
            <div>
                <div class="pp-modal-eyebrow">FOTO &amp; DESKRIPSI PRODUK</div>
                <div class="pp-modal-title-row">
                    <h2 class="pp-modal-title" id="ppModalTitle">-</h2>
                    <span class="pp-badge-kode" id="ppModalKode">-</span>
                    <span class="pp-badge-jenis" id="ppModalJenis">-</span>
                </div>
            </div>
            <button type="button" class="pp-modal-close" onclick="tutupModalProfil()" aria-label="Tutup">&times;</button>
        </div>

        <div class="pp-modal-body">
            <div>
                <div class="pp-preview-box" id="ppPreviewBox">
                    <span class="pp-tag-utama" id="ppPreviewUtamaTag" style="display: none;">&#9733; Foto utama</span>
                    <span class="pp-tag-rasio" id="ppPreviewRasioTag" style="display: none;">Dipotong 4:3</span>
                    <div id="ppPreviewContent" style="width: 100%; height: 100%; display: flex; align-items: center; justify-content: center;">
                        <span>Belum ada foto</span>
                    </div>
                </div>

                <div class="pp-thumb-strip" id="ppThumbStrip"></div>

                <?php if ($bolehUpload): ?>
                <div class="pp-dropzone" id="ppDropzone" onclick="document.getElementById('ppFileInput').click();">
                    <i data-lucide="upload" style="width: 20px; height: 20px; color: var(--primary, #0284c7);"></i>
                    <div class="pp-dropzone-title" id="ppDropzoneTitle">Ketuk untuk <span>pilih foto</span> (bisa lebih dari satu)</div>
                    <div class="pp-dropzone-sub">JPG, PNG, atau WEBP &middot; maksimal 3 MB, foto lebih besar otomatis dikecilkan</div>
                    <input type="file" id="ppFileInput" accept="image/jpeg,image/png,image/webp" multiple style="display: none;">
                </div>
                <div class="pp-pilih-sumber">
                    <button type="button" class="btn btn-primary" onclick="document.getElementById('ppKameraInput').click();">
                        <i data-lucide="camera" style="width: 18px; height: 18px;"></i><span>Kamera</span>
                    </button>
                    <button type="button" class="btn btn-outline" onclick="document.getElementById('ppFileInput').click();">
                        <i data-lucide="image" style="width: 18px; height: 18px;"></i><span>Galeri</span>
                    </button>
                </div>
                <input type="file" id="ppKameraInput" accept="image/*" capture="environment" style="display: none;">
                <?php endif; ?>
            </div>

            <div>
                <label class="pp-field-label" for="ppDeskripsiInput">DESKRIPSI</label>
                <textarea id="ppDeskripsiInput" class="form-control" rows="5" maxlength="500"
                    placeholder="Tulis deskripsi singkat produk (teks biasa, tanpa tag HTML/kode)..." <?= $bolehEdit ? '' : 'readonly' ?>
                    oninput="ppCekDeskripsi(this)"></textarea>
                <div class="pp-desc-count" id="ppDescCount">0 / 500</div>
                <div id="ppDescWarn" style="display:none; font-size:11.5px; color:#dc2626; margin-top:2px;">Deskripsi tidak boleh mengandung kode, tag HTML, atau skrip.</div>

                <label class="pp-field-label" style="margin-top: 12px;">FILE YANG DIUNGGAH</label>
                <div class="pp-file-list" id="ppFileList">
                    <div style="font-size: 12px; color: var(--text-muted);">Belum ada foto terunggah.</div>
                </div>

                <div class="pp-info-box">
                    Foto otomatis dipotong 4:3 dan dikecilkan supaya halaman tetap ringan. Klik &#9733; pada foto untuk menjadikannya foto utama.
                </div>
                <div class="pp-perm-note">Operator bisa menambah foto. Hapus foto, foto utama, dan deskripsi hanya oleh Admin dan Supervisor.</div>
            </div>
        </div>

        <div class="pp-modal-foot">
            <div>
                <?php if ($bolehEdit): ?>
                <button type="button" class="pp-btn-danger-text" id="ppBtnHapusSemua" onclick="hapusSemuaFotoModal()">Hapus semua foto</button>
                <?php endif; ?>
            </div>
            <div style="display: flex; gap: 8px; align-items: center;">
                <button type="button" class="btn btn-outline" onclick="tutupModalProfil()">Batal</button>
                <?php if ($bolehUpload): ?>
                <button type="button" class="btn btn-primary" id="ppBtnSimpan" onclick="simpanModalProfil()">Simpan</button>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const bolehEdit = <?= $bolehEdit ? 'true' : 'false' ?>;
    const bolehUpload = <?= $bolehUpload ? 'true' : 'false' ?>;
    const MAX_BYTES = <?= ProfilProdukService::MAX_FILE_BYTES ?>;
    const MAX_PER_SIMPAN = <?= max(1, (int)ini_get('max_file_uploads') ?: 20) ?>;
    let sedangProses = false;
    const state = {
        itemId: 0,
        existing: [],   // [{ id, path, nama_file, ukuran_bytes, is_utama }]
        deletedIds: [], // [id]
        hapusSemua: false,
        newFiles: [],   // [{ blob, name, size, url, progress, status }]
        utamaKey: '',   // 'existing:ID' | 'new:IDX'
        selectedKey: '' // currently previewed key
    };

    function formatBytes(b) {
        if (!b || b <= 0) return '0 KB';
        if (b >= 1024 * 1024) return (b / (1024 * 1024)).toFixed(1).replace('.', ',') + ' MB';
        return Math.max(1, Math.round(b / 1024)) + ' KB';
    }

    function esc(s) {
        const d = document.createElement('div');
        d.textContent = s == null ? '' : String(s);
        return d.innerHTML;
    }

    function allItems() {
        const list = [];
        state.existing.forEach(f => {
            if (!state.deletedIds.includes(f.id) && !state.hapusSemua) {
                list.push({
                    key: 'existing:' + f.id,
                    url: f.path,
                    name: f.nama_file,
                    size: f.ukuran_bytes,
                    status: 'Selesai',
                    progress: 100
                });
            }
        });
        state.newFiles.forEach((f, idx) => {
            list.push({
                key: 'new:' + idx,
                url: f.url,
                name: f.name,
                size: f.size,
                status: f.status,
                progress: f.progress
            });
        });
        return list;
    }

    function ensureKeys() {
        const items = allItems();
        if (items.length === 0) {
            state.utamaKey = '';
            state.selectedKey = '';
            return;
        }
        if (!items.some(i => i.key === state.utamaKey)) {
            state.utamaKey = items[0].key;
        }
        if (!items.some(i => i.key === state.selectedKey)) {
            state.selectedKey = state.utamaKey;
        }
    }

    function renderModal() {
        ensureKeys();
        const items = allItems();
        const previewBox = document.getElementById('ppPreviewContent');
        const utamaTag = document.getElementById('ppPreviewUtamaTag');
        const rasioTag = document.getElementById('ppPreviewRasioTag');

        const active = items.find(i => i.key === state.selectedKey);
        if (active) {
            previewBox.innerHTML = '<img src="' + esc(active.url) + '" alt="">';
            utamaTag.style.display = active.key === state.utamaKey ? 'inline-block' : 'none';
            rasioTag.style.display = 'inline-block';
        } else {
            previewBox.innerHTML = '<span style="font-size:13px;">Belum ada foto</span>';
            utamaTag.style.display = 'none';
            rasioTag.style.display = 'none';
        }

        const strip = document.getElementById('ppThumbStrip');
        let stripHtml = '';
        items.forEach(item => {
            const isSel = item.key === state.selectedKey;
            const isMain = item.key === state.utamaKey;
            stripHtml += '<div class="pp-mini-thumb ' + (isSel ? 'active' : '') + '" onclick="ppPilihPreview(\'' + esc(item.key) + '\')">'
                + '<img src="' + esc(item.url) + '" alt="">'
                + (bolehEdit ? '<button type="button" class="pp-mini-star ' + (isMain ? 'is-main' : '') + '" title="Jadikan foto utama" onclick="event.stopPropagation(); ppSetUtama(\'' + esc(item.key) + '\')">&#9733;</button>' : '')
                + (bolehEdit || item.key.startsWith('new:') ? '<button type="button" class="pp-mini-del" title="Hapus foto" onclick="event.stopPropagation(); ppHapusSatu(\'' + esc(item.key) + '\')">&times;</button>' : '')
                + '</div>';
        });
        if (bolehUpload) {
            stripHtml += '<button type="button" class="pp-mini-add" title="Tambah foto" onclick="document.getElementById(\'ppFileInput\').click();">+</button>';
        }
        strip.innerHTML = stripHtml;

        const fileList = document.getElementById('ppFileList');
        if (items.length === 0) {
            fileList.innerHTML = '<div style="font-size: 12px; color: var(--text-muted);">Belum ada foto terunggah.</div>';
        } else {
            fileList.innerHTML = items.map(item => {
                const statusHtml = item.progress < 100
                    ? '<span class="pp-file-status busy">Mengunggah ' + item.progress + '%</span>'
                    : '<span class="pp-file-status ok">&#10003; Selesai</span>';
                return '<div class="pp-file-item">'
                    + '<div class="pp-file-name">' + esc(item.name) + ' <span class="pp-file-size">&middot; ' + formatBytes(item.size) + '</span></div>'
                    + statusHtml
                    + '</div>';
            }).join('');
        }

        const btnHapusSemua = document.getElementById('ppBtnHapusSemua');
        if (btnHapusSemua) {
            btnHapusSemua.style.visibility = items.length > 0 ? 'visible' : 'hidden';
        }
    }

    // Potong 4:3 dan kecilkan; foto sebesar apa pun diterima lalu diturunkan sampai di bawah MAX_BYTES
    function cropTo4x3(file) {
        return new Promise((resolve, reject) => {
            const srcUrl = URL.createObjectURL(file);
            const img = new Image();
            const gagal = msg => { URL.revokeObjectURL(srcUrl); reject(new Error(msg)); };
            img.onerror = () => gagal('Format gambar "' + file.name + '" tidak valid.');
            img.onload = () => {
                const targetRatio = 4 / 3;
                const srcRatio = img.width / img.height;
                let sx = 0, sy = 0, sw = img.width, sh = img.height;
                if (srcRatio > targetRatio) {
                    sw = img.height * targetRatio;
                    sx = (img.width - sw) / 2;
                } else if (srcRatio < targetRatio) {
                    sh = img.width / targetRatio;
                    sy = (img.height - sh) / 2;
                }
                const mime = file.type === 'image/webp' ? 'image/webp' : 'image/jpeg';
                const ext = mime === 'image/webp' ? '.webp' : '.jpg';
                const outName = file.name.replace(/\.[^.]+$/, '') + ext;
                const canvas = document.createElement('canvas');

                const render = lebar => {
                    canvas.width = lebar;
                    canvas.height = Math.round(lebar / targetRatio);
                    canvas.getContext('2d').drawImage(img, sx, sy, sw, sh, 0, 0, canvas.width, canvas.height);
                    canvas.toBlob(blob => {
                        if (!blob) return gagal('Gagal memproses gambar "' + file.name + '".');
                        if (blob.size > MAX_BYTES && lebar > 400) return render(Math.round(lebar * 0.8));
                        URL.revokeObjectURL(srcUrl);
                        resolve({ blob, name: outName, size: blob.size, url: URL.createObjectURL(blob) });
                    }, mime, 0.85);
                };
                render(Math.min(1200, Math.round(sw)));
            };
            img.src = srcUrl;
        });
    }

    const polaKode = /(<|>|<\?|\?>|javascript\s*:|vbscript\s*:|data\s*:\s*text\/html|\bon[a-z]+\s*=)/i;

    window.ppCekDeskripsi = function (el) {
        document.getElementById('ppDescCount').textContent = el.value.length + ' / 500';
        const warn = document.getElementById('ppDescWarn');
        if (warn) warn.style.display = polaKode.test(el.value) ? 'block' : 'none';
    };

    async function isValidImageMagic(file) {
        const buf = await file.slice(0, 12).arrayBuffer();
        const b = new Uint8Array(buf);
        const isJpg = b.length >= 3 && b[0] === 0xFF && b[1] === 0xD8 && b[2] === 0xFF;
        const isPng = b.length >= 8 && b[0] === 0x89 && b[1] === 0x50 && b[2] === 0x4E && b[3] === 0x47 && b[4] === 0x0D && b[5] === 0x0A && b[6] === 0x1A && b[7] === 0x0A;
        const isWebp = b.length >= 12 && b[0] === 0x52 && b[1] === 0x49 && b[2] === 0x46 && b[3] === 0x46 && b[8] === 0x57 && b[9] === 0x45 && b[10] === 0x42 && b[11] === 0x50;
        return isJpg || isPng || isWebp;
    }

    async function handleFiles(fileList) {
        if (!bolehUpload || sedangProses || !fileList || fileList.length === 0) return;
        const files = Array.from(fileList);
        const sisa = Math.max(0, MAX_PER_SIMPAN - state.newFiles.length);
        if (files.length > sisa) {
            alert('Maksimal ' + MAX_PER_SIMPAN + ' foto per simpan. Simpan dulu, lalu tambahkan sisanya.');
            files.splice(sisa);
        }
        if (files.length === 0) return;

        const itemId = state.itemId;
        const judul = document.getElementById('ppDropzoneTitle');
        const judulAwal = judul.innerHTML;
        const btn = document.getElementById('ppBtnSimpan');
        sedangProses = true;
        btn.disabled = true;
        judul.parentElement.classList.add('proses');
        const ditolak = [];
        for (let i = 0; i < files.length; i++) {
            const f = files[i];
            judul.textContent = 'Memproses foto ' + (i + 1) + ' dari ' + files.length + '...';
            try {
                if (!['image/jpeg', 'image/png', 'image/webp'].includes(f.type) || !(await isValidImageMagic(f))) {
                    ditolak.push(f.name + ': hanya JPG, PNG, atau WEBP.');
                    continue;
                }
                const processed = await cropTo4x3(f);
                // Modal ditutup atau pindah produk saat foto masih diproses
                if (state.itemId !== itemId || !document.getElementById('ppModalBackdrop').classList.contains('open')) {
                    URL.revokeObjectURL(processed.url);
                    break;
                }
                state.hapusSemua = false;
                state.newFiles.push(Object.assign(processed, { progress: 100, status: 'Selesai' }));
                const newKey = 'new:' + (state.newFiles.length - 1);
                if (!state.utamaKey) state.utamaKey = newKey;
                state.selectedKey = newKey;
                renderModal();
            } catch (err) {
                ditolak.push(err.message);
            }
        }
        judul.innerHTML = judulAwal;
        judul.parentElement.classList.remove('proses');
        btn.disabled = false;
        sedangProses = false;
        if (ditolak.length) alert('Sebagian foto tidak bisa ditambahkan:\n' + ditolak.join('\n'));
    }

    window.bukaModalProfil = async function (itemId) {
        state.itemId = itemId;
        state.existing = [];
        state.deletedIds = [];
        state.hapusSemua = false;
        state.newFiles.forEach(f => URL.revokeObjectURL(f.url));
        state.newFiles = [];
        state.utamaKey = '';
        state.selectedKey = '';

        document.getElementById('ppModalTitle').textContent = 'Memuat...';
        document.getElementById('ppModalKode').textContent = '-';
        document.getElementById('ppModalJenis').textContent = '-';
        document.getElementById('ppDeskripsiInput').value = '';
        document.getElementById('ppDescCount').textContent = '0 / 500';
        const warnEl = document.getElementById('ppDescWarn');
        if (warnEl) warnEl.style.display = 'none';
        renderModal();
        document.getElementById('ppModalBackdrop').classList.add('open');

        try {
            const res = await fetch('index.php?action=profil_produk_detail&item_id=' + encodeURIComponent(itemId));
            const json = await res.json();
            if (!json.success) throw new Error(json.message || 'Gagal memuat profil produk.');
            const d = json.data;
            document.getElementById('ppModalTitle').textContent = d.nama_item;
            document.getElementById('ppModalKode').textContent = d.kode_item;
            document.getElementById('ppModalJenis').textContent = d.jenis;
            const desc = d.deskripsi || '';
            document.getElementById('ppDeskripsiInput').value = desc;
            document.getElementById('ppDescCount').textContent = desc.length + ' / 500';

            state.existing = d.fotos || [];
            const main = state.existing.find(f => f.is_utama) || state.existing[0];
            if (main) {
                state.utamaKey = 'existing:' + main.id;
                state.selectedKey = state.utamaKey;
            }
            renderModal();
        } catch (err) {
            alert(err.message);
            tutupModalProfil();
        }
    };

    window.tutupModalProfil = function () {
        document.getElementById('ppModalBackdrop').classList.remove('open');
        state.newFiles.forEach(f => URL.revokeObjectURL(f.url));
        state.newFiles = [];
    };

    window.ppPilihPreview = function (key) {
        state.selectedKey = key;
        renderModal();
    };

    window.ppSetUtama = function (key) {
        if (!bolehEdit) return;
        state.utamaKey = key;
        state.selectedKey = key;
        renderModal();
    };

    window.ppHapusSatu = function (key) {
        if (!bolehEdit && !(bolehUpload && key.startsWith('new:'))) return;
        if (key.startsWith('existing:')) {
            const id = parseInt(key.slice(9), 10);
            if (!state.deletedIds.includes(id)) state.deletedIds.push(id);
        } else if (key.startsWith('new:')) {
            const idx = parseInt(key.slice(4), 10);
            if (state.newFiles[idx]) {
                URL.revokeObjectURL(state.newFiles[idx].url);
                state.newFiles.splice(idx, 1);
                if (state.utamaKey === key) state.utamaKey = '';
            }
        }
        renderModal();
    };

    window.hapusSemuaFotoModal = function () {
        if (!bolehEdit) return;
        state.hapusSemua = true;
        state.newFiles.forEach(f => URL.revokeObjectURL(f.url));
        state.newFiles = [];
        state.utamaKey = '';
        state.selectedKey = '';
        renderModal();
    };

    window.simpanModalProfil = function () {
        if (!bolehUpload || !state.itemId) return;
        if (!bolehEdit && state.newFiles.length === 0) {
            alert('Pilih foto terlebih dahulu.');
            return;
        }
        const descVal = document.getElementById('ppDeskripsiInput').value;
        if (bolehEdit && polaKode.test(descVal)) {
            const warn = document.getElementById('ppDescWarn');
            if (warn) warn.style.display = 'block';
            alert('Deskripsi tidak boleh mengandung kode, tag HTML, atau skrip.');
            return;
        }
        const btn = document.getElementById('ppBtnSimpan');
        btn.disabled = true;
        btn.textContent = 'Menyimpan...';

        const fd = new FormData();
        fd.append('item_id', String(state.itemId));
        fd.append('deskripsi', document.getElementById('ppDeskripsiInput').value);
        fd.append('hapus_semua', state.hapusSemua ? '1' : '0');
        fd.append('hapus_ids', state.deletedIds.join(','));
        fd.append('utama_key', state.utamaKey);
        state.newFiles.forEach((f, idx) => {
            fd.append('fotos[' + idx + ']', f.blob, f.name);
        });

        const xhr = new XMLHttpRequest();
        xhr.open('POST', 'index.php?action=profil_produk_simpan', true);
        xhr.upload.onprogress = function (e) {
            if (e.lengthComputable && state.newFiles.length > 0) {
                const pct = Math.min(99, Math.round((e.loaded / e.total) * 100));
                state.newFiles.forEach(f => { f.progress = pct; });
                renderModal();
            }
        };
        xhr.onload = function () {
            btn.disabled = false;
            btn.textContent = 'Simpan';
            try {
                const res = JSON.parse(xhr.responseText);
                if (!res.success) {
                    alert(res.message || 'Gagal menyimpan profil produk.');
                    return;
                }
                tutupModalProfil();
                location.reload();
            } catch (e) {
                alert('Respon server tidak valid.');
            }
        };
        xhr.onerror = function () {
            btn.disabled = false;
            btn.textContent = 'Simpan';
            alert('Gagal terhubung ke server.');
        };
        xhr.send(fd);
    };

    ['ppFileInput', 'ppKameraInput'].forEach(id => {
        const input = document.getElementById(id);
        if (input) {
            input.addEventListener('change', function () {
                handleFiles(this.files);
                this.value = '';
            });
        }
    });

    const dropzone = document.getElementById('ppDropzone');
    if (dropzone) {
        ['dragenter', 'dragover'].forEach(ev => {
            dropzone.addEventListener(ev, e => { e.preventDefault(); dropzone.classList.add('dragover'); });
        });
        ['dragleave', 'drop'].forEach(ev => {
            dropzone.addEventListener(ev, e => { e.preventDefault(); dropzone.classList.remove('dragover'); });
        });
        dropzone.addEventListener('drop', e => {
            if (e.dataTransfer && e.dataTransfer.files) handleFiles(e.dataTransfer.files);
        });
    }
})();
</script>

<?php require_once __DIR__ . '/layout/footer.php'; ?>
