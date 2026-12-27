<?php
namespace App\Services;

use App\Core\Database;
use Exception;
use PDO;

/**
 * Koreksi surat jalan keluar: berat dan harga jual per box.
 * - Hanya sisi tagihan mitra. Modal (HPP), stok, berat box, faktur dan utang pemasok tidak berubah.
 * - Nota dibatalkan atau hari yang sudah ditutup tidak bisa dikoreksi.
 * - Jurnal pengeluaran disesuaikan di tempat (satu nota satu jurnal, dipakai juga oleh pembatalan);
 *   nilai lama disimpan di tabel koreksi_nota.
 * - Setoran: nilai turun di bawah yang sudah dibayar -> kelebihan jadi titipan mitra;
 *   nota yang tadinya lunas lalu naik -> pembagian setoran digeser dari nota yang lebih baru.
 */
class KoreksiService
{
    public const HARGA_MAKS = 10000000;
    public const BERAT_MAKS = 1000;

    public static function ensureTable(): void
    {
        Database::getConnection()->exec("
            CREATE TABLE IF NOT EXISTS koreksi_nota (
                id BIGINT AUTO_INCREMENT PRIMARY KEY,
                transaksi_id BIGINT NOT NULL,
                revisi INT NOT NULL,
                alasan VARCHAR(255) NOT NULL,
                total_lama DECIMAL(16,2) NOT NULL,
                total_baru DECIMAL(16,2) NOT NULL,
                rincian TEXT NOT NULL,
                user_id INT NULL,
                created_at DATETIME NOT NULL,
                KEY idx_kn_trx (transaksi_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public static function jumlahRevisi(int $trxId): int
    {
        $st = Database::getConnection()->prepare("SELECT COALESCE(MAX(revisi), 0) FROM koreksi_nota WHERE transaksi_id = ?");
        $st->execute([$trxId]);
        return (int)$st->fetchColumn();
    }

    public static function daftarNota(): array
    {
        return Database::getConnection()->query("
            SELECT t.id, t.no_transaksi, COALESCE(NULLIF(t.no_referensi_eksternal, ''), t.no_bast, t.no_transaksi) AS sj,
                   t.created_at, t.total_kg, t.total_nilai_jual, m.nama_mitra,
                   (SELECT COALESCE(MAX(k.revisi), 0) FROM koreksi_nota k WHERE k.transaksi_id = t.id) AS revisi
            FROM transaksi_stok t
            LEFT JOIN mitra m ON m.id = t.mitra_id
            WHERE t.jenis_transaksi = 'PENGELUARAN' AND EXISTS (SELECT 1 FROM transaksi_stok_detail d WHERE d.transaksi_id = t.id)
            ORDER BY t.created_at DESC, t.id DESC")->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Kepala nota, box, dan riwayat koreksi; null bila bukan pengeluaran aktif. */
    public static function nota(int $trxId): ?array
    {
        $db = Database::getConnection();
        $st = $db->prepare("SELECT t.*, m.nama_mitra, COALESCE(NULLIF(t.no_referensi_eksternal, ''), t.no_bast, t.no_transaksi) AS sj
                            FROM transaksi_stok t LEFT JOIN mitra m ON m.id = t.mitra_id
                            WHERE t.id = ? AND t.jenis_transaksi = 'PENGELUARAN'");
        $st->execute([$trxId]);
        $t = $st->fetch(PDO::FETCH_ASSOC);
        if (!$t) return null;

        $st = $db->prepare("
            SELECT d.id, d.berat_netto, d.harga_mitra, d.total_jual, l.id_label, l.item_id, i.nama_item,
                   COALESCE(h.harga_per_kg, 0) AS harga_master
            FROM transaksi_stok_detail d
            JOIN labels l ON l.id = d.label_id
            JOIN items i ON i.id = l.item_id
            LEFT JOIN master_harga h ON h.item_id = l.item_id AND h.mitra_id = ?
            WHERE d.transaksi_id = ? ORDER BY i.nama_item, l.id_label");
        $st->execute([(int)$t['mitra_id'], $trxId]);
        $box = $st->fetchAll(PDO::FETCH_ASSOC);

        $st = $db->prepare("SELECT k.*, u.nama_lengkap FROM koreksi_nota k LEFT JOIN users u ON u.id = k.user_id WHERE k.transaksi_id = ? ORDER BY k.revisi DESC");
        $st->execute([$trxId]);

        return ['nota' => $t, 'box' => $box, 'riwayat' => $st->fetchAll(PDO::FETCH_ASSOC),
                'dibayar' => self::dibayar($trxId), 'tertutup' => PeriodeService::isTutup(substr((string)$t['created_at'], 0, 10))];
    }

    /**
     * Terapkan perubahan nilai jual ke kepala nota, jurnal, dan pembayaran mitra. Dipakai juga oleh koreksi penerimaan.
     * @param array $t baris transaksi_stok SEBELUM diubah. Harus dipanggil di dalam transaksi database.
     */
    public static function terapkanJual(array $t, float $selisih, float $selisihKg, string $alasan): array
    {
        $db = Database::getConnection();
        $trxId = (int)$t['id'];
        $lama = round((float)$t['total_nilai_jual'], 2);
        $baru = round($lama + $selisih, 2);
        $dibayarLama = self::dibayar($trxId);

        $db->prepare("UPDATE transaksi_stok SET total_kg = total_kg + ?, total_nilai_jual = ?, total_profit = total_profit + ? WHERE id = ?")
           ->execute([round($selisihKg, 2), $baru, $selisih, $trxId]);
        if (abs($selisih) > 0.005) {
            $st = $db->prepare("SELECT id FROM jurnal WHERE sumber_tipe = 'PENGELUARAN' AND sumber_id = ? AND status = 'POSTED'");
            $st->execute([$trxId]);
            $jurnalId = (int)$st->fetchColumn();
            if (!$jurnalId) throw new Exception('Jurnal nota mitra tidak ditemukan, koreksi dibatalkan.');
            $db->prepare("UPDATE jurnal_baris SET debit = debit + ? WHERE jurnal_id = ? AND kode_akun = '1100' AND debit > 0")->execute([$selisih, $jurnalId]);
            $db->prepare("UPDATE jurnal_baris SET kredit = kredit + ? WHERE jurnal_id = ? AND kode_akun = '4000' AND kredit > 0")->execute([$selisih, $jurnalId]);
        }

        $hasil = ['titipan' => 0.0, 'digeser' => [], 'dipindah' => []];
        $terdampak = [$trxId => true];
        if ($dibayarLama > $baru + 0.005) {
            $lepas = self::lepasKelebihan($t, round($dibayarLama - $baru, 2), $alasan);
            $hasil['titipan'] = $lepas['titipan'];
            $hasil['dipindah'] = $lepas['dipindah'];
            foreach ($lepas['dipindah'] as $g) $terdampak[$g['transaksi_id']] = true;
        } elseif ($selisih > 0 && $lama > 0 && $dibayarLama >= $lama - 0.005) {
            $hasil['digeser'] = self::geserSetoran($t, $selisih);
            foreach ($hasil['digeser'] as $g) $terdampak[$g['transaksi_id']] = true;
        }
        foreach (array_keys($terdampak) as $id) self::hitungUlangSisa((int)$id);
        return $hasil;
    }

    public static function dibayar(int $trxId): float
    {
        $st = Database::getConnection()->prepare("SELECT COALESCE(SUM(a.nominal_alokasi), 0) FROM ar_alokasi_pembayaran a
            JOIN ar_pembayaran p ON p.id = a.pembayaran_id WHERE a.transaksi_stok_id = ? AND p.status = 'AKTIF'");
        $st->execute([$trxId]);
        return round((float)$st->fetchColumn(), 2);
    }

    /**
     * @param array $baris [detail_id => ['berat' => kg, 'harga' => rp/kg]]
     * @param bool $simulasi true = hitung persis seperti menyimpan, lalu batalkan seluruhnya
     */
    public static function simpan(int $trxId, array $baris, string $alasan, float $totalLama, int $userId, bool $simulasi = false): array
    {
        $alasan = trim($alasan);
        if (!$simulasi && mb_strlen($alasan) < 3) throw new Exception('Alasan koreksi wajib diisi.');
        self::ensureTable();
        JurnalService::ensureTables();
        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $st = $db->prepare("SELECT * FROM transaksi_stok WHERE id = ? FOR UPDATE");
            $st->execute([$trxId]);
            $t = $st->fetch(PDO::FETCH_ASSOC);
            if (!$t || $t['jenis_transaksi'] !== 'PENGELUARAN') throw new Exception('Surat jalan tidak ditemukan atau sudah dibatalkan.');
            PeriodeService::pastikanTerbuka(substr((string)$t['created_at'], 0, 10), 'mengoreksi surat jalan ini');
            $lama = round((float)$t['total_nilai_jual'], 2);
            if (abs($lama - $totalLama) > 0.5) throw new Exception('Data nota sudah berubah sejak halaman dibuka. Muat ulang halaman.');

            $st = $db->prepare("SELECT id FROM jurnal WHERE sumber_tipe = 'PENGELUARAN' AND sumber_id = ? AND status = 'POSTED'");
            $st->execute([$trxId]);
            $jurnalId = (int)$st->fetchColumn();
            if (!$jurnalId) throw new Exception('Jurnal nota ini tidak ditemukan, koreksi dibatalkan.');

            $st = $db->prepare("SELECT d.*, l.id_label, i.nama_item FROM transaksi_stok_detail d
                JOIN labels l ON l.id = d.label_id JOIN items i ON i.id = l.item_id WHERE d.transaksi_id = ? FOR UPDATE");
            $st->execute([$trxId]);
            $updD = $db->prepare("UPDATE transaksi_stok_detail SET berat_netto = ?, harga_mitra = ?, total_jual = ?, profit = ? - total_beli WHERE id = ?");
            $updL = $db->prepare("UPDATE labels SET harga_per_kg = ?, total_nilai = ? WHERE id = ?");
            $ubah = [];
            $selisih = 0.0;
            $selisihKg = 0.0;
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $d) {
                $x = $baris[$d['id']] ?? null;
                if (!$x) continue;
                $berat = round((float)($x['berat'] ?? 0), 2);
                $harga = round((float)($x['harga'] ?? 0), 2);
                if (abs($berat - (float)$d['berat_netto']) < 0.005 && abs($harga - (float)$d['harga_mitra']) < 0.005) continue;
                if ($berat <= 0 || $berat > self::BERAT_MAKS) throw new Exception("Berat {$d['nama_item']} tidak wajar: isi lebih dari 0 sampai " . self::BERAT_MAKS . ' kg.');
                if ($harga <= 0 || $harga > self::HARGA_MAKS) throw new Exception("Harga {$d['nama_item']} tidak wajar.");
                $jual = round($berat * $harga, 2);
                $updD->execute([$berat, $harga, $jual, $jual, $d['id']]);
                $updL->execute([$harga, $jual, $d['label_id']]);
                $selisih += $jual - (float)$d['total_jual'];
                $selisihKg += $berat - (float)$d['berat_netto'];
                $ubah[] = ['produk' => $d['nama_item'], 'box' => $d['id_label'],
                           'berat' => [(float)$d['berat_netto'], $berat], 'harga' => [(float)$d['harga_mitra'], $harga]];
            }
            if (!$ubah) throw new Exception('Belum ada angka yang diubah.');
            $selisih = round($selisih, 2);
            $baru = round($lama + $selisih, 2);

            ['titipan' => $keTitipan, 'digeser' => $digeser, 'dipindah' => $dipindah] =
                self::terapkanJual($t, $selisih, $selisihKg, $alasan ?: 'Koreksi nota');

            $dibayar = self::dibayar($trxId);
            $revisi = self::jumlahRevisi($trxId) + 1;
            $hasil = ['sj' => $t['no_referensi_eksternal'] ?: $t['no_transaksi'], 'revisi' => $revisi,
                      'total_lama' => $lama, 'total_baru' => $baru, 'dibayar' => $dibayar, 'sisa' => round($baru - $dibayar, 2),
                      'titipan' => $keTitipan, 'digeser' => $digeser, 'dipindah' => $dipindah, 'box' => count($ubah)];

            if ($simulasi) {
                $db->rollBack();
                return $hasil;
            }
            $db->prepare("INSERT INTO koreksi_nota (transaksi_id, revisi, alasan, total_lama, total_baru, rincian, user_id, created_at) VALUES (?,?,?,?,?,?,?,?)")
               ->execute([$trxId, $revisi, mb_substr($alasan, 0, 255), $lama, $baru,
                          json_encode(['box' => $ubah, 'titipan' => $keTitipan, 'digeser' => $digeser, 'dipindah' => $dipindah], JSON_UNESCAPED_UNICODE), $userId, date('Y-m-d H:i:s')]);
            $db->prepare("INSERT INTO audit_logs (user_id, action_name, target_table, target_id, reason, ip_address) VALUES (?,?,?,?,?,?)")
               ->execute([$userId ?: null, 'KOREKSI_NOTA', 'transaksi_stok', (string)$trxId, mb_substr($alasan, 0, 255), $_SERVER['REMOTE_ADDR'] ?? 'cli']);
            $db->commit();
            return $hasil;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /**
     * Nilai nota turun di bawah yang sudah dibayar: lepaskan kelebihannya (alokasi terbaru dulu).
     * Uang setoran dipakai dulu untuk nota lain mitra yang masih berutang (terlama dulu), sisanya menjadi titipan.
     * Kelebihan yang berasal dari potongan titipan kembali menjadi titipan.
     * @return array{titipan:float, dipindah:array<int, array{transaksi_id:int, sj:string, nominal:float}>}
     */
    private static function lepasKelebihan(array $t, float $lebih, string $alasan): array
    {
        $db = Database::getConnection();
        $trxId = (int)$t['id'];
        $titipan = 0.0;
        $dipindah = [];
        $st = $db->prepare("SELECT a.id, a.pembayaran_id, a.nominal_alokasi, j.id AS jurnal_titipan, j.tanggal AS tgl_titipan
            FROM ar_alokasi_pembayaran a
            JOIN ar_pembayaran p ON p.id = a.pembayaran_id AND p.status = 'AKTIF'
            LEFT JOIN jurnal j ON j.sumber_tipe = 'AR_TITIPAN' AND j.sumber_id = a.id AND j.status = 'POSTED'
            WHERE a.transaksi_stok_id = ? AND a.nominal_alokasi > 0 ORDER BY a.id DESC");
        $st->execute([$trxId]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $a) {
            if ($lebih <= 0.005) break;
            $x = round(min($lebih, (float)$a['nominal_alokasi']), 2);
            $habis = $x >= (float)$a['nominal_alokasi'] - 0.005;
            if ($a['jurnal_titipan']) {
                if ($habis) { // potongan titipan dilepas seluruhnya, sama seperti saat nota dibatalkan
                    $db->prepare("UPDATE ar_alokasi_pembayaran SET nominal_asal = nominal_alokasi, nominal_alokasi = 0 WHERE id = ?")->execute([$a['id']]);
                    JurnalService::reverse('AR_TITIPAN', (int)$a['id'], $alasan);
                } else {
                    PeriodeService::pastikanTerbuka((string)$a['tgl_titipan'], 'mengubah potongan titipan nota ini');
                    $db->prepare("UPDATE ar_alokasi_pembayaran SET nominal_alokasi = nominal_alokasi - ? WHERE id = ?")->execute([$x, $a['id']]);
                    $db->prepare("UPDATE jurnal_baris SET debit = debit - ? WHERE jurnal_id = ? AND kode_akun = '2100' AND debit > 0")->execute([$x, $a['jurnal_titipan']]);
                    $db->prepare("UPDATE jurnal_baris SET kredit = kredit - ? WHERE jurnal_id = ? AND kode_akun = '1100' AND kredit > 0")->execute([$x, $a['jurnal_titipan']]);
                }
            } else {
                $db->prepare("UPDATE ar_alokasi_pembayaran SET nominal_alokasi = nominal_alokasi - ? WHERE id = ?")->execute([$x, $a['id']]);
                $sisa = $x;
                foreach (self::notaBerutang((int)$t['mitra_id'], $trxId) as $n) {
                    if ($sisa <= 0.005) break;
                    $y = round(min($sisa, (float)$n['sisa']), 2);
                    self::tambahAlokasi((int)$a['pembayaran_id'], (int)$n['id'], $y);
                    $sisa = round($sisa - $y, 2);
                    $dipindah[$n['id']] ??= ['transaksi_id' => (int)$n['id'], 'sj' => $n['sj'], 'nominal' => 0.0];
                    $dipindah[$n['id']]['nominal'] = round($dipindah[$n['id']]['nominal'] + $y, 2);
                }
                if ($sisa > 0.005) self::pindahKeTitipan((int)$a['pembayaran_id'], $sisa);
                else $sisa = 0.0;
                $jadiTitipan = $sisa;
            }
            $titipan = round($titipan + ($a['jurnal_titipan'] ? $x : $jadiTitipan), 2);
            $lebih = round($lebih - $x, 2);
        }
        return ['titipan' => $titipan, 'dipindah' => array_values($dipindah)];
    }

    /** Nota lain milik mitra yang masih berutang, terlama dulu. */
    private static function notaBerutang(int $mitraId, int $kecuali): array
    {
        $st = Database::getConnection()->prepare("
            SELECT t.id, COALESCE(NULLIF(t.no_referensi_eksternal, ''), t.no_transaksi) AS sj,
                   t.total_nilai_jual - COALESCE((SELECT SUM(a.nominal_alokasi) FROM ar_alokasi_pembayaran a
                        JOIN ar_pembayaran p ON p.id = a.pembayaran_id AND p.status = 'AKTIF' WHERE a.transaksi_stok_id = t.id), 0) AS sisa
            FROM transaksi_stok t
            WHERE t.jenis_transaksi = 'PENGELUARAN' AND t.mitra_id = ? AND t.id <> ?
            HAVING sisa > 0.005
            ORDER BY t.created_at, t.id");
        $st->execute([$mitraId, $kecuali]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function tambahAlokasi(int $pembayaranId, int $trxId, float $x): void
    {
        $db = Database::getConnection();
        $st = $db->prepare("SELECT id FROM ar_alokasi_pembayaran a WHERE pembayaran_id = ? AND transaksi_stok_id = ?
            AND NOT EXISTS (SELECT 1 FROM jurnal j WHERE j.sumber_tipe = 'AR_TITIPAN' AND j.sumber_id = a.id) ORDER BY id LIMIT 1");
        $st->execute([$pembayaranId, $trxId]);
        $id = (int)$st->fetchColumn();
        if ($id) {
            $db->prepare("UPDATE ar_alokasi_pembayaran SET nominal_alokasi = nominal_alokasi + ? WHERE id = ?")->execute([$x, $id]);
        } else {
            $db->prepare("INSERT INTO ar_alokasi_pembayaran (pembayaran_id, transaksi_stok_id, nominal_alokasi, sisa_piutang_setelah) VALUES (?, ?, ?, 0)")
               ->execute([$pembayaranId, $trxId, $x]);
        }
    }

    /** Di jurnal setoran, pindahkan $x dari Piutang (1100) ke Uang Muka Mitra (2100). */
    private static function pindahKeTitipan(int $pembayaranId, float $x): void
    {
        $db = Database::getConnection();
        $st = $db->prepare("SELECT id, tanggal FROM jurnal WHERE sumber_tipe = 'AR_SETOR' AND sumber_id = ? AND status = 'POSTED'");
        $st->execute([$pembayaranId]);
        $j = $st->fetch(PDO::FETCH_ASSOC);
        if (!$j) return;
        PeriodeService::pastikanTerbuka((string)$j['tanggal'], 'mengubah jurnal setoran nota ini');
        $db->prepare("UPDATE jurnal_baris SET kredit = kredit - ? WHERE jurnal_id = ? AND kode_akun = '1100' AND kredit > 0")->execute([$x, $j['id']]);
        $db->prepare("DELETE FROM jurnal_baris WHERE jurnal_id = ? AND kode_akun = '1100' AND debit <= 0 AND kredit <= 0.005")->execute([$j['id']]);
        $upd = $db->prepare("UPDATE jurnal_baris SET kredit = kredit + ? WHERE jurnal_id = ? AND kode_akun = '2100'");
        $upd->execute([$x, $j['id']]);
        if ($upd->rowCount() === 0) {
            $db->prepare("INSERT INTO jurnal_baris (jurnal_id, kode_akun, debit, kredit) VALUES (?, '2100', 0, ?)")->execute([$j['id'], $x]);
        }
    }

    /**
     * Nota lunas yang nilainya naik: dalam setoran yang sama, ambil dari bagian nota yang lebih baru
     * (nota terlama dilunasi lebih dulu). Total setoran dan jurnalnya tidak berubah.
     * @return array<int, array{transaksi_id:int, sj:string, nominal:float}>
     */
    private static function geserSetoran(array $t, float $butuh): array
    {
        $db = Database::getConnection();
        $bukanTitipan = "NOT EXISTS (SELECT 1 FROM jurnal j WHERE j.sumber_tipe = 'AR_TITIPAN' AND j.sumber_id = %s.id)";
        $st = $db->prepare("SELECT a.id, a.pembayaran_id FROM ar_alokasi_pembayaran a
            JOIN ar_pembayaran p ON p.id = a.pembayaran_id AND p.status = 'AKTIF'
            WHERE a.transaksi_stok_id = ? AND a.nominal_alokasi > 0 AND " . sprintf($bukanTitipan, 'a') . " ORDER BY a.id DESC");
        $st->execute([$t['id']]);
        $lain = $db->prepare("SELECT b.id, b.nominal_alokasi, b.transaksi_stok_id, COALESCE(NULLIF(x.no_referensi_eksternal, ''), x.no_transaksi) AS sj
            FROM ar_alokasi_pembayaran b JOIN transaksi_stok x ON x.id = b.transaksi_stok_id
            WHERE b.pembayaran_id = ? AND b.nominal_alokasi > 0 AND " . sprintf($bukanTitipan, 'b') . "
              AND (x.created_at > ? OR (x.created_at = ? AND x.id > ?))
            ORDER BY x.created_at, x.id");
        $tambah = $db->prepare("UPDATE ar_alokasi_pembayaran SET nominal_alokasi = nominal_alokasi + ? WHERE id = ?");
        $kurang = $db->prepare("UPDATE ar_alokasi_pembayaran SET nominal_alokasi = nominal_alokasi - ? WHERE id = ?");
        $hasil = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $a) {
            $lain->execute([$a['pembayaran_id'], $t['created_at'], $t['created_at'], $t['id']]);
            foreach ($lain->fetchAll(PDO::FETCH_ASSOC) as $b) {
                if ($butuh <= 0.005) break 2;
                $x = round(min($butuh, (float)$b['nominal_alokasi']), 2);
                $tambah->execute([$x, $a['id']]);
                $kurang->execute([$x, $b['id']]);
                $butuh = round($butuh - $x, 2);
                $hasil[] = ['transaksi_id' => (int)$b['transaksi_stok_id'], 'sj' => $b['sj'], 'nominal' => $x];
            }
        }
        return $hasil;
    }

    /** Catatan "sisa piutang sesudah setoran" tiap alokasi mengikuti nilai nota yang baru. */
    private static function hitungUlangSisa(int $trxId): void
    {
        $db = Database::getConnection();
        $st = $db->prepare("SELECT total_nilai_jual FROM transaksi_stok WHERE id = ?");
        $st->execute([$trxId]);
        $sisa = (float)$st->fetchColumn();
        $st = $db->prepare("SELECT id, nominal_alokasi FROM ar_alokasi_pembayaran WHERE transaksi_stok_id = ? ORDER BY id");
        $st->execute([$trxId]);
        $upd = $db->prepare("UPDATE ar_alokasi_pembayaran SET sisa_piutang_setelah = ? WHERE id = ?");
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $a) {
            $sisa = round($sisa - (float)$a['nominal_alokasi'], 2);
            $upd->execute([max(0, $sisa), $a['id']]);
        }
    }
}
