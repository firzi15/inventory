<?php
namespace App\Services;

use App\Core\Database;
use Exception;
use PDO;

/**
 * Koreksi penerimaan (harga beli dan berat dari pemasok). Sekali simpan membetulkan: box, faktur dan utang pemasok,
 * HPP nota mitra yang sudah berisi box itu, dan (bila beratnya yang salah) tagihan mitra.
 */
class KoreksiTerimaService
{
    private const HARGA_MAKS = 100000000;
    private const BERAT_MAKS = 1000;

    /** DDL: jangan dipanggil di dalam transaksi. */
    public static function ensureTable(): void
    {
        KoreksiService::ensureTable();
        Database::getConnection()->exec("
            CREATE TABLE IF NOT EXISTS koreksi_terima (
                id INT AUTO_INCREMENT PRIMARY KEY,
                no_surat_jalan VARCHAR(100) NOT NULL,
                revisi INT NOT NULL,
                alasan VARCHAR(255) NOT NULL,
                total_lama DECIMAL(16,2) NOT NULL,
                total_baru DECIMAL(16,2) NOT NULL,
                rincian TEXT NOT NULL,
                user_id INT NULL,
                created_at DATETIME NOT NULL,
                KEY idx_kt_sj (no_surat_jalan)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public static function daftar(): array
    {
        $db = Database::getConnection();
        $daftar = $db->query("
            SELECT no_surat_jalan AS sj, tanggal_invoice, nama_vendor, total_nominal, status_bayar
            FROM purchase_invoices
            WHERE tipe_invoice = 'STOK' AND status_bayar <> 'BATAL' AND no_surat_jalan <> ''
            ORDER BY tanggal_invoice DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
        // Dihitung terpisah: collation kedua tabel bisa berbeda, jadi tidak dibandingkan di SQL
        $revisi = $db->query("SELECT no_surat_jalan, MAX(revisi) FROM koreksi_terima GROUP BY no_surat_jalan")->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($daftar as &$d) $d['revisi'] = (int)($revisi[$d['sj']] ?? 0);
        unset($d);
        return $daftar;
    }

    private static function faktur(string $sj, bool $kunci = false): ?array
    {
        $st = Database::getConnection()->prepare("SELECT * FROM purchase_invoices
            WHERE no_surat_jalan = ? AND tipe_invoice = 'STOK' AND status_bayar <> 'BATAL' LIMIT 1" . ($kunci ? ' FOR UPDATE' : ''));
        $st->execute([$sj]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private static function dibayar(array $faktur): float
    {
        $st = Database::getConnection()->prepare("SELECT COALESCE(SUM(a.nominal_alokasi), 0) FROM ap_alokasi_pembayaran a
            JOIN ap_pembayaran p ON p.id = a.pembayaran_id AND p.status = 'AKTIF' WHERE a.invoice_id = ? OR a.no_surat_jalan = ?");
        $st->execute([$faktur['id'], $faktur['no_surat_jalan']]);
        return round((float)$st->fetchColumn(), 2);
    }

    public static function lihat(string $sj): ?array
    {
        $faktur = self::faktur($sj);
        if (!$faktur) return null;
        $db = Database::getConnection();
        $st = $db->prepare("
            SELECT l.id, l.id_label, l.item_id, l.berat_netto, l.harga_beli_per_kg, l.status, i.nama_item,
                   (SELECT GROUP_CONCAT(DISTINCT m.nama_mitra SEPARATOR ', ') FROM transaksi_stok_detail d
                      JOIN transaksi_stok t ON t.id = d.transaksi_id AND t.jenis_transaksi = 'PENGELUARAN'
                      LEFT JOIN mitra m ON m.id = t.mitra_id WHERE d.label_id = l.id) AS mitra
            FROM labels l JOIN items i ON i.id = l.item_id
            WHERE l.no_surat_jalan = ? AND l.status <> 'VOID' ORDER BY i.nama_item, l.id_label");
        $st->execute([$sj]);
        $box = $st->fetchAll(PDO::FETCH_ASSOC);
        $st = $db->prepare("SELECT k.*, u.nama_lengkap FROM koreksi_terima k LEFT JOIN users u ON u.id = k.user_id WHERE k.no_surat_jalan = ? ORDER BY k.revisi DESC");
        $st->execute([$sj]);
        return ['faktur' => $faktur, 'box' => $box, 'riwayat' => $st->fetchAll(PDO::FETCH_ASSOC),
                'dibayar' => self::dibayar($faktur), 'tertutup' => PeriodeService::isTutup((string)$faktur['tanggal_invoice'])];
    }

    /**
     * @param array $baris [label_id => ['berat' => kg, 'harga' => harga beli/kg]]
     * @param bool $simulasi true = hitung persis seperti menyimpan, lalu batalkan seluruhnya
     */
    public static function simpan(string $sj, array $baris, string $alasan, float $totalLama, int $userId, bool $simulasi = false): array
    {
        $alasan = trim($alasan);
        if (!$simulasi && mb_strlen($alasan) < 3) throw new Exception('Alasan koreksi wajib diisi.');
        self::ensureTable();
        JurnalService::ensureTables();
        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $faktur = self::faktur($sj, true);
            if (!$faktur) throw new Exception('Penerimaan tidak ditemukan atau sudah dibatalkan.');
            PeriodeService::pastikanTerbuka((string)$faktur['tanggal_invoice'], 'mengoreksi penerimaan ini');
            $lama = round((float)$faktur['total_nominal'], 2);
            if (abs($lama - $totalLama) > 0.5) throw new Exception('Data faktur sudah berubah sejak halaman dibuka. Muat ulang halaman.');

            [$ubah, $nota, $cetakUlang] = self::ubahBox($sj, $baris);
            if (!$ubah) throw new Exception('Belum ada angka yang diubah.');

            [$baru, $dibayar] = self::ubahFaktur($faktur);

            $hasilNota = [];
            foreach ($nota as $trxId => $n) {
                $hasilNota[] = self::ubahNota((int)$trxId, $n, $faktur['no_surat_jalan'], $alasan ?: 'Koreksi penerimaan', $userId);
            }

            $st = $db->prepare("SELECT COALESCE(MAX(revisi), 0) + 1 FROM koreksi_terima WHERE no_surat_jalan = ?");
            $st->execute([$sj]);
            $revisi = (int)$st->fetchColumn();
            $hasil = ['sj' => $sj, 'revisi' => $revisi, 'total_lama' => $lama, 'total_baru' => $baru, 'dibayar' => $dibayar,
                      'sisa' => round($baru - $dibayar, 2), 'box' => count($ubah), 'nota' => $hasilNota, 'cetak_ulang' => $cetakUlang];

            if ($simulasi) {
                $db->rollBack();
                return $hasil;
            }
            $db->prepare("INSERT INTO koreksi_terima (no_surat_jalan, revisi, alasan, total_lama, total_baru, rincian, user_id, created_at) VALUES (?,?,?,?,?,?,?,?)")
               ->execute([$sj, $revisi, mb_substr($alasan, 0, 255), $lama, $baru,
                          json_encode(['box' => $ubah, 'nota' => $hasilNota], JSON_UNESCAPED_UNICODE), $userId, date('Y-m-d H:i:s')]);
            $db->prepare("INSERT INTO audit_logs (user_id, action_name, target_table, target_id, reason, ip_address) VALUES (?,?,?,?,?,?)")
               ->execute([$userId ?: null, 'KOREKSI_TERIMA', 'labels', $sj, mb_substr($alasan, 0, 255), $_SERVER['REMOTE_ADDR'] ?? 'cli']);
            $db->commit();
            return $hasil;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /** Ubah box dan detail nota keluar yang memuatnya. @return array{0: array, 1: array, 2: string[]} */
    private static function ubahBox(string $sj, array $baris): array
    {
        $db = Database::getConnection();
        $st = $db->prepare("SELECT l.*, i.nama_item, i.kode_item FROM labels l JOIN items i ON i.id = l.item_id
            WHERE l.no_surat_jalan = ? AND l.status <> 'VOID' FOR UPDATE");
        $st->execute([$sj]);
        $detail = $db->prepare("SELECT d.* FROM transaksi_stok_detail d JOIN transaksi_stok t ON t.id = d.transaksi_id
            WHERE d.label_id = ? AND t.jenis_transaksi = 'PENGELUARAN' FOR UPDATE");
        $ubah = [];
        $nota = [];
        $cetakUlang = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $l) {
            $x = $baris[$l['id']] ?? null;
            if (!$x) continue;
            $berat = round((float)($x['berat'] ?? 0), 2);
            $harga = round((float)($x['harga'] ?? 0), 2);
            $deltaKg = round($berat - (float)$l['berat_netto'], 2);
            if ($deltaKg == 0 && abs($harga - (float)$l['harga_beli_per_kg']) < 0.005) continue;
            if ($berat <= 0 || $berat > self::BERAT_MAKS) throw new Exception("Berat {$l['nama_item']} tidak wajar: isi lebih dari 0 sampai " . self::BERAT_MAKS . ' kg.');
            if ($harga <= 0 || $harga > self::HARGA_MAKS) throw new Exception("Harga beli {$l['nama_item']} tidak wajar.");
            if ($l['status'] === 'DISESUAIKAN') throw new Exception("Box {$l['id_label']} sudah disesuaikan lewat opname, jadi tidak dapat dikoreksi.");

            $db->prepare("UPDATE labels SET berat_netto = ?, berat_bruto = berat_bruto + ?, harga_beli_per_kg = ? WHERE id = ?")
               ->execute([$berat, $deltaKg, $harga, $l['id']]);
            if ($l['status'] === 'AKTIF') {
                $db->prepare("UPDATE labels SET harga_per_kg = ?, total_nilai = ? WHERE id = ?")->execute([$harga, round($berat * $harga, 2), $l['id']]);
                if ($deltaKg != 0) $cetakUlang[] = $l['id_label'];
            }
            $ubah[] = ['produk' => $l['nama_item'], 'box' => $l['id_label'],
                       'berat' => [(float)$l['berat_netto'], $berat], 'harga' => [(float)$l['harga_beli_per_kg'], $harga]];

            $detail->execute([$l['id']]);
            foreach ($detail->fetchAll(PDO::FETCH_ASSOC) as $d) {
                // Berat salah: tagihan mitra ikut berat yang benar. Hanya harga beli salah: tagihan mitra tetap.
                $beratNota = $deltaKg != 0 ? $berat : (float)$d['berat_netto'];
                $jual = $deltaKg != 0 ? round($berat * (float)$d['harga_mitra'], 2) : (float)$d['total_jual'];
                $beli = round($berat * $harga, 2);
                $db->prepare("UPDATE transaksi_stok_detail SET berat_netto = ?, harga_pemasok = ?, total_beli = ?, total_jual = ?, profit = ? WHERE id = ?")
                   ->execute([$beratNota, $harga, $beli, $jual, round($jual - $beli, 2), $d['id']]);
                $db->prepare("UPDATE labels SET total_nilai = ? WHERE id = ?")->execute([$jual, $l['id']]);

                $n = $nota[$d['transaksi_id']] ?? ['jual' => 0.0, 'beli' => 0.0, 'kg' => 0.0, 'kode' => [], 'box' => []];
                $n['jual'] += $jual - (float)$d['total_jual'];
                $n['beli'] += $beli - (float)$d['total_beli'];
                $n['kg'] += $beratNota - (float)$d['berat_netto'];
                if ($deltaKg != 0) $n['kode'][$l['kode_item']] = ($n['kode'][$l['kode_item']] ?? 0) + ($beratNota - (float)$d['berat_netto']);
                if (abs($jual - (float)$d['total_jual']) > 0.005) {
                    $n['box'][] = ['produk' => $l['nama_item'], 'box' => $l['id_label'],
                                   'berat' => [(float)$d['berat_netto'], $beratNota], 'harga' => [(float)$d['harga_mitra'], (float)$d['harga_mitra']]];
                }
                $nota[$d['transaksi_id']] = $n;
            }
        }
        return [$ubah, $nota, $cetakUlang];
    }

    /** Susun ulang rincian faktur dari box, lalu utang, status bayar, dan jurnalnya. @return array{0: float, 1: float} */
    private static function ubahFaktur(array $faktur): array
    {
        $db = Database::getConnection();
        $st = $db->prepare("SELECT l.item_id, i.nama_item, COUNT(*) AS box, SUM(l.berat_netto) AS kg, l.harga_beli_per_kg AS harga
            FROM labels l JOIN items i ON i.id = l.item_id WHERE l.no_surat_jalan = ? AND l.status <> 'VOID'
            GROUP BY l.item_id, i.nama_item, l.harga_beli_per_kg");
        $st->execute([$faktur['no_surat_jalan']]);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        $db->prepare("DELETE FROM purchase_invoice_items WHERE invoice_id = ?")->execute([$faktur['id']]);
        $ins = $db->prepare("INSERT INTO purchase_invoice_items (invoice_id, item_id, deskripsi, qty, satuan, harga_satuan, subtotal) VALUES (?, ?, ?, ?, 'KG', ?, ?)");
        $subtotal = 0.0;
        foreach ($rows as $r) {
            $sub = round((float)$r['kg'] * (float)$r['harga'], 2);
            $subtotal += $sub;
            $ins->execute([$faktur['id'], $r['item_id'], $r['nama_item'] . ' (' . $r['box'] . ' Box)', $r['kg'], $r['harga'], $sub]);
        }
        $baru = round($subtotal + (float)$faktur['pajak_ppn'], 2);
        $dibayar = self::dibayar($faktur);
        if ($baru < $dibayar - 0.005) {
            throw new Exception('Nilai faktur setelah koreksi (Rp ' . number_format($baru, 0, ',', '.') . ') di bawah yang sudah dibayar ke pemasok (Rp '
                . number_format($dibayar, 0, ',', '.') . '). Batalkan pembayaran pemasoknya dulu, lalu koreksi dan bayar ulang.');
        }
        $sisa = max(0, round($baru - $dibayar, 2));
        $status = $sisa <= 0.01 ? 'LUNAS' : ($dibayar > 0 ? 'SEBAGIAN' : 'BELUM_BAYAR');
        $db->prepare("UPDATE purchase_invoices SET subtotal = ?, total_nominal = ?, total_bayar = ?, sisa_utang = ?, status_bayar = ? WHERE id = ?")
           ->execute([round($subtotal, 2), $baru, $dibayar, $sisa, $status, $faktur['id']]);

        $st = $db->prepare("SELECT id, nominal_alokasi FROM ap_alokasi_pembayaran WHERE invoice_id = ? OR no_surat_jalan = ? ORDER BY id");
        $st->execute([$faktur['id'], $faktur['no_surat_jalan']]);
        $berjalan = $baru;
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $a) {
            $berjalan = round($berjalan - (float)$a['nominal_alokasi'], 2);
            $db->prepare("UPDATE ap_alokasi_pembayaran SET sisa_utang_setelah = ? WHERE id = ?")->execute([max(0, $berjalan), $a['id']]);
        }

        $selisih = round($baru - (float)$faktur['total_nominal'], 2);
        $st = $db->prepare("SELECT id FROM jurnal WHERE sumber_tipe = 'PURCHASE_INV' AND sumber_id = ? AND status = 'POSTED'");
        $st->execute([$faktur['id']]);
        $jurnalId = (int)$st->fetchColumn();
        if (!$jurnalId) {
            JurnalService::postPurchaseInvoice((int)$faktur['id']);
        } elseif ($selisih != 0) {
            $db->prepare("UPDATE jurnal_baris SET debit = debit + ? WHERE jurnal_id = ? AND kode_akun = '1200' AND debit > 0")->execute([$selisih, $jurnalId]);
            $db->prepare("UPDATE jurnal_baris SET kredit = kredit + ? WHERE jurnal_id = ? AND kode_akun = '2000' AND kredit > 0")->execute([$selisih, $jurnalId]);
        }
        return [$baru, $dibayar];
    }

    /** HPP, tagihan, dan antrean Accurate satu nota mitra yang memuat box yang dikoreksi. */
    private static function ubahNota(int $trxId, array $n, string $sjMasuk, string $alasan, int $userId): array
    {
        $db = Database::getConnection();
        $st = $db->prepare("SELECT t.*, m.nama_mitra FROM transaksi_stok t LEFT JOIN mitra m ON m.id = t.mitra_id WHERE t.id = ? FOR UPDATE");
        $st->execute([$trxId]);
        $t = $st->fetch(PDO::FETCH_ASSOC);
        $sj = $t['no_referensi_eksternal'] ?: $t['no_transaksi'];
        PeriodeService::pastikanTerbuka(substr((string)$t['created_at'], 0, 10), "mengubah nota mitra {$sj}");
        if ($n['kode']) self::betulkanAntrean($trxId, $n['kode'], $sj);

        $beli = round($n['beli'], 2);
        $jual = round($n['jual'], 2);
        if ($beli != 0) {
            $db->prepare("UPDATE transaksi_stok SET total_nilai_beli = total_nilai_beli + ?, total_profit = total_profit - ? WHERE id = ?")
               ->execute([$beli, $beli, $trxId]);
            $st = $db->prepare("SELECT id FROM jurnal WHERE sumber_tipe = 'PENGELUARAN' AND sumber_id = ? AND status = 'POSTED'");
            $st->execute([$trxId]);
            $jurnalId = (int)$st->fetchColumn();
            if (!$jurnalId) throw new Exception("Jurnal nota {$sj} tidak ditemukan, koreksi dibatalkan.");
            foreach ([['5000', 'debit'], ['1200', 'kredit']] as [$akun, $sisi]) {
                $upd = $db->prepare("UPDATE jurnal_baris SET {$sisi} = {$sisi} + ? WHERE jurnal_id = ? AND kode_akun = ? AND {$sisi} > 0");
                $upd->execute([$beli, $jurnalId, $akun]);
                if ($upd->rowCount() === 0) {
                    $db->prepare("INSERT INTO jurnal_baris (jurnal_id, kode_akun, {$sisi}) VALUES (?, ?, ?)")->execute([$jurnalId, $akun, $beli]);
                }
            }
        }

        $bayar = ['titipan' => 0.0, 'digeser' => [], 'dipindah' => []];
        if ($jual != 0 || round($n['kg'], 2) != 0) {
            $bayar = KoreksiService::terapkanJual($t, $jual, round($n['kg'], 2), $alasan);
        }
        if ($jual != 0) { // tagihan mitra berubah: cetakan nota diberi tanda REVISI
            $lama = round((float)$t['total_nilai_jual'], 2);
            $db->prepare("INSERT INTO koreksi_nota (transaksi_id, revisi, alasan, total_lama, total_baru, rincian, user_id, created_at) VALUES (?,?,?,?,?,?,?,?)")
               ->execute([$trxId, KoreksiService::jumlahRevisi($trxId) + 1, mb_substr("Koreksi penerimaan {$sjMasuk}: {$alasan}", 0, 255),
                          $lama, round($lama + $jual, 2), json_encode(['box' => $n['box']] + $bayar, JSON_UNESCAPED_UNICODE), $userId, date('Y-m-d H:i:s')]);
        }
        return ['sj' => $sj, 'mitra' => (string)$t['nama_mitra'], 'lama' => (float)$t['total_nilai_jual'],
                'baru' => round((float)$t['total_nilai_jual'] + $jual, 2), 'hpp' => $beli] + $bayar;
    }

    /** Berat berubah: antrean Accurate yang belum terkirim ikut dibetulkan; yang sudah terkirim menolak koreksi. */
    private static function betulkanAntrean(int $trxId, array $kode, string $sj): void
    {
        $db = Database::getConnection();
        $st = $db->prepare("SELECT id, status, payload_json FROM accurate_sync_queue WHERE transaksi_id = ?");
        $st->execute([$trxId]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $q) {
            if ($q['status'] === 'SUCCESS') throw new Exception("Nota {$sj} sudah terkirim ke Accurate, jadi beratnya tidak dapat dikoreksi dari sini.");
            $p = json_decode($q['payload_json'], true);
            if (empty($p['detailItem'])) continue;
            foreach ($p['detailItem'] as &$d) {
                if (isset($kode[$d['itemNo']])) $d['quantity'] = round((float)$d['quantity'] + $kode[$d['itemNo']], 2);
            }
            unset($d);
            $db->prepare("UPDATE accurate_sync_queue SET payload_json = ? WHERE id = ?")
               ->execute([json_encode($p, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), $q['id']]);
        }
    }
}
