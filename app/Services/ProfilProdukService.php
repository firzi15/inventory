<?php
namespace App\Services;

use App\Core\Database;
use PDO;

/**
 * Profil Produk: katalog produk dengan foto, deskripsi, harga beli terakhir, dan stok gudang.
 * Menambah foto: ADMIN, SUPERVISOR, dan operator. Hapus foto, foto utama, dan deskripsi: ADMIN dan SUPERVISOR.
 */
class ProfilProdukService
{
    public const UPLOAD_REL_DIR = 'assets/uploads/produk_foto';
    public const MAX_FILE_BYTES = 3145728; // 3 MB

    public static function bolehEdit(string $role): bool
    {
        return in_array(strtoupper(trim($role)), ['ADMIN', 'SUPERVISOR'], true);
    }

    public static function bolehUpload(string $role): bool
    {
        return self::bolehEdit($role) || str_starts_with(strtoupper(trim($role)), 'OPERATOR');
    }

    public static function ensureTables(): void
    {
        $db = Database::getConnection();
        $ada = $db->query("SHOW COLUMNS FROM `items` LIKE 'deskripsi'")->fetch();
        if (!$ada) {
            $db->exec("ALTER TABLE `items` ADD COLUMN `deskripsi` TEXT NULL AFTER `nama_item`");
        }

        $db->exec("
            CREATE TABLE IF NOT EXISTS `produk_foto` (
                `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
                `item_id` INT NOT NULL,
                `path` VARCHAR(255) NOT NULL,
                `nama_file` VARCHAR(255) NOT NULL,
                `ukuran_bytes` INT UNSIGNED NOT NULL DEFAULT 0,
                `is_utama` TINYINT(1) NOT NULL DEFAULT 0,
                `urutan` INT NOT NULL DEFAULT 0,
                `created_by` INT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY `idx_pf_item` (`item_id`),
                CONSTRAINT `fk_pf_item` FOREIGN KEY (`item_id`) REFERENCES `items` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    /**
     * Ambil daftar katalog produk aktif beserta stok gudang, harga beli terakhir, pemasok terakhir, dan foto.
     */
    public static function katalog(array $f = []): array
    {
        $db = Database::getConnection();
        self::ensureTables();

        $totalAktif = (int)$db->query("SELECT COUNT(*) FROM items WHERE is_active = 1")->fetchColumn();

        $sql = "
            SELECT i.id, i.kode_item, i.nama_item, COALESCE(i.deskripsi, '') AS deskripsi,
                   i.jenis_id, COALESCE(j.nama_jenis, '-') AS jenis,
                   COALESCE(s.stok_box, 0) AS stok_box,
                   COALESCE(s.stok_kg, 0) AS stok_kg,
                   COALESCE(lt.harga_terakhir, 0) AS harga_terakhir,
                   lt.pemasok_id AS pemasok_terakhir_id,
                   COALESCE(p.nama_pemasok, '') AS pemasok_terakhir
            FROM items i
            LEFT JOIN jenis_barang j ON j.id = i.jenis_id
            LEFT JOIN (
                SELECT item_id,
                       SUM(CASE WHEN status = 'AKTIF' AND mitra_id IS NULL THEN 1 ELSE 0 END) AS stok_box,
                       SUM(CASE WHEN status = 'AKTIF' AND mitra_id IS NULL THEN berat_netto ELSE 0 END) AS stok_kg
                FROM labels
                WHERE status <> 'VOID'
                GROUP BY item_id
            ) s ON s.item_id = i.id
            LEFT JOIN (
                SELECT l1.item_id, l1.harga_beli_per_kg AS harga_terakhir, l1.pemasok_id
                FROM labels l1
                INNER JOIN (
                    SELECT item_id, MAX(id) AS max_id
                    FROM labels
                    WHERE status <> 'VOID' AND no_surat_jalan IS NOT NULL AND no_surat_jalan <> ''
                    GROUP BY item_id
                ) lm ON lm.max_id = l1.id
            ) lt ON lt.item_id = i.id
            LEFT JOIN pemasok p ON p.id = lt.pemasok_id
            WHERE i.is_active = 1
        ";
        $rows = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);

        // Foto per item
        $fotoRows = $db->query("SELECT id, item_id, path, nama_file, ukuran_bytes, is_utama, urutan FROM produk_foto ORDER BY is_utama DESC, urutan ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
        $fotoMap = [];
        foreach ($fotoRows as $fr) {
            $iid = (int)$fr['item_id'];
            $fotoMap[$iid][] = [
                'id'           => (int)$fr['id'],
                'path'         => $fr['path'],
                'nama_file'    => $fr['nama_file'],
                'ukuran_bytes' => (int)$fr['ukuran_bytes'],
                'is_utama'     => (int)$fr['is_utama'] === 1,
            ];
        }

        $q         = mb_strtolower(trim((string)($f['q'] ?? '')));
        $jenisId   = (int)($f['jenis_id'] ?? 0);
        $pemasokId = (int)($f['pemasok_id'] ?? 0);
        $fotoFlt   = (string)($f['foto'] ?? '');
        $hanyaStok = !isset($f['stok']) || (string)$f['stok'] !== '0';

        $filtered = [];
        foreach ($rows as $r) {
            $id = (int)$r['id'];
            $r['id'] = $id;
            $r['jenis_id'] = (int)$r['jenis_id'];
            $r['stok_box'] = (int)$r['stok_box'];
            $r['stok_kg'] = (float)$r['stok_kg'];
            $r['harga_terakhir'] = (float)$r['harga_terakhir'];
            $r['pemasok_terakhir_id'] = $r['pemasok_terakhir_id'] ? (int)$r['pemasok_terakhir_id'] : 0;
            $r['fotos'] = $fotoMap[$id] ?? [];
            $r['foto_utama'] = $r['fotos'][0]['path'] ?? '';

            if ($q !== '') {
                $hay = mb_strtolower($r['kode_item'] . ' ' . $r['nama_item']);
                if (mb_strpos($hay, $q) === false) continue;
            }
            if ($jenisId > 0 && $r['jenis_id'] !== $jenisId) continue;
            if ($pemasokId > 0 && $r['pemasok_terakhir_id'] !== $pemasokId) continue;
            if ($fotoFlt === 'ada' && empty($r['fotos'])) continue;
            if ($fotoFlt === 'belum' && !empty($r['fotos'])) continue;
            if ($hanyaStok && $r['stok_kg'] <= 0 && $r['stok_box'] <= 0) continue;

            $filtered[] = $r;
        }

        $urut = (string)($f['urut'] ?? 'stok_terbanyak');
        usort($filtered, function ($a, $b) use ($urut) {
            switch ($urut) {
                case 'nama_asc':
                    return strcasecmp($a['nama_item'], $b['nama_item']);
                case 'harga_tertinggi':
                    $c = $b['harga_terakhir'] <=> $a['harga_terakhir'];
                    return $c !== 0 ? $c : strcasecmp($a['nama_item'], $b['nama_item']);
                case 'harga_terendah':
                    $c = $a['harga_terakhir'] <=> $b['harga_terakhir'];
                    return $c !== 0 ? $c : strcasecmp($a['nama_item'], $b['nama_item']);
                case 'stok_terbanyak':
                default:
                    $c = $b['stok_kg'] <=> $a['stok_kg'];
                    if ($c !== 0) return $c;
                    $c = $b['stok_box'] <=> $a['stok_box'];
                    return $c !== 0 ? $c : strcasecmp($a['nama_item'], $b['nama_item']);
            }
        });

        return [
            'total_aktif' => $totalAktif,
            'rows'        => $filtered,
        ];
    }

    public static function detail(int $itemId): ?array
    {
        $db = Database::getConnection();
        self::ensureTables();

        $st = $db->prepare("
            SELECT i.id, i.kode_item, i.nama_item, COALESCE(i.deskripsi, '') AS deskripsi,
                   i.jenis_id, COALESCE(j.nama_jenis, '-') AS jenis
            FROM items i
            LEFT JOIN jenis_barang j ON j.id = i.jenis_id
            WHERE i.id = ? AND i.is_active = 1
        ");
        $st->execute([$itemId]);
        $item = $st->fetch(PDO::FETCH_ASSOC);
        if (!$item) return null;

        $sf = $db->prepare("SELECT id, path, nama_file, ukuran_bytes, is_utama, urutan FROM produk_foto WHERE item_id = ? ORDER BY is_utama DESC, urutan ASC, id ASC");
        $sf->execute([$itemId]);
        $fotos = [];
        foreach ($sf->fetchAll(PDO::FETCH_ASSOC) as $fr) {
            $fotos[] = [
                'id'           => (int)$fr['id'],
                'path'         => $fr['path'],
                'nama_file'    => $fr['nama_file'],
                'ukuran_bytes' => (int)$fr['ukuran_bytes'],
                'is_utama'     => (int)$fr['is_utama'] === 1,
            ];
        }

        return [
            'id'        => (int)$item['id'],
            'kode_item' => $item['kode_item'],
            'nama_item' => $item['nama_item'],
            'jenis'     => $item['jenis'],
            'deskripsi' => $item['deskripsi'],
            'fotos'     => $fotos,
        ];
    }

    /**
     * Simpan deskripsi dan foto produk.
     * $data: deskripsi, hapus_semua (0/1), hapus_ids (array/comma), utama_key ('existing:ID' atau 'new:IDX')
     * $files: $_FILES['fotos']
     * $bolehEdit false (operator): hanya menambah foto; deskripsi, hapus, dan pilihan foto utama diabaikan.
     */
    public static function simpan(int $itemId, array $data, array $files, int $userId, bool $bolehEdit): array
    {
        $db = Database::getConnection();
        self::ensureTables();

        $st = $db->prepare("SELECT id, kode_item FROM items WHERE id = ? AND is_active = 1");
        $st->execute([$itemId]);
        $item = $st->fetch(PDO::FETCH_ASSOC);
        if (!$item) {
            throw new \RuntimeException('Produk tidak ditemukan.');
        }

        if (!$bolehEdit) {
            $data = [];
        }
        $deskripsi = self::validasiDeskripsi((string)($data['deskripsi'] ?? ''));
        $hapusSemua = !empty($data['hapus_semua']) && (string)$data['hapus_semua'] !== '0';
        $hapusIds = [];
        if (!empty($data['hapus_ids'])) {
            $rawIds = is_array($data['hapus_ids']) ? $data['hapus_ids'] : explode(',', (string)$data['hapus_ids']);
            foreach ($rawIds as $rid) {
                $v = (int)trim((string)$rid);
                if ($v > 0) $hapusIds[] = $v;
            }
        }
        $utamaKey = trim((string)($data['utama_key'] ?? ''));

        $rootDir = dirname(__DIR__, 2);
        $uploadDir = $rootDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, self::UPLOAD_REL_DIR);
        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
                throw new \RuntimeException('Gagal membuat direktori upload foto produk.');
            }
        }
        self::ensureUploadHtaccess($uploadDir);

        // Validasi file baru secara ketat (MIME asli, header gambar, dan bebas skrip)
        $newFiles = [];
        if (!empty($files['name']) && is_array($files['name'])) {
            foreach ($files['name'] as $idx => $origName) {
                $err = $files['error'][$idx] ?? UPLOAD_ERR_NO_FILE;
                if ($err === UPLOAD_ERR_NO_FILE || $origName === '') continue;
                if ($err !== UPLOAD_ERR_OK) {
                    throw new \RuntimeException("Gagal mengunggah file (kode error {$err}).");
                }
                $size = (int)($files['size'][$idx] ?? 0);
                if ($size <= 0 || $size > self::MAX_FILE_BYTES) {
                    throw new \RuntimeException("Ukuran file melebihi batas maksimal 3 MB.");
                }
                $tmp = (string)$files['tmp_name'][$idx];
                if (!is_uploaded_file($tmp) && !is_file($tmp)) {
                    throw new \RuntimeException("File sementara tidak valid.");
                }
                $verified = self::validasiGambar($tmp, (string)$origName);
                $newFiles[$idx] = [
                    'tmp'       => $tmp,
                    'orig_name' => $verified['safe_name'],
                    'ext'       => $verified['ext'],
                    'size'      => $size,
                ];
            }
        }

        $filesToUnlink = [];

        $db->beginTransaction();
        try {
            if ($bolehEdit) {
                $db->prepare("UPDATE items SET deskripsi = ? WHERE id = ?")->execute([$deskripsi !== '' ? $deskripsi : null, $itemId]);
            } else {
                // Pertahankan foto utama yang sudah dipilih Admin/Supervisor
                $utamaLama = (int)$db->query("SELECT id FROM produk_foto WHERE item_id = " . (int)$itemId . " AND is_utama = 1 LIMIT 1")->fetchColumn();
                $utamaKey = $utamaLama > 0 ? 'existing:' . $utamaLama : '';
            }

            if ($hapusSemua) {
                $old = $db->prepare("SELECT path FROM produk_foto WHERE item_id = ?");
                $old->execute([$itemId]);
                foreach ($old->fetchAll(PDO::FETCH_COLUMN) as $p) {
                    $filesToUnlink[] = $rootDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $p);
                }
                $db->prepare("DELETE FROM produk_foto WHERE item_id = ?")->execute([$itemId]);
            } elseif (!empty($hapusIds)) {
                $placeholders = implode(',', array_fill(0, count($hapusIds), '?'));
                $params = array_merge([$itemId], $hapusIds);
                $old = $db->prepare("SELECT path FROM produk_foto WHERE item_id = ? AND id IN ($placeholders)");
                $old->execute($params);
                foreach ($old->fetchAll(PDO::FETCH_COLUMN) as $p) {
                    $filesToUnlink[] = $rootDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $p);
                }
                $db->prepare("DELETE FROM produk_foto WHERE item_id = ? AND id IN ($placeholders)")->execute($params);
            }

            $maxUrutan = (int)$db->query("SELECT COALESCE(MAX(urutan), 0) FROM produk_foto WHERE item_id = " . (int)$itemId)->fetchColumn();

            $newIdByIdx = [];
            foreach ($newFiles as $idx => $nf) {
                $maxUrutan++;
                $safeKode = preg_replace('/[^A-Za-z0-9_-]/', '_', $item['kode_item']);
                $fileName = sprintf('PRD_%d_%s_%s_%s.%s', $itemId, $safeKode, date('YmdHis'), bin2hex(random_bytes(3)), $nf['ext']);
                $destAbs = $uploadDir . DIRECTORY_SEPARATOR . $fileName;
                $destRel = self::UPLOAD_REL_DIR . '/' . $fileName;

                if (is_uploaded_file($nf['tmp'])) {
                    if (!move_uploaded_file($nf['tmp'], $destAbs)) {
                        throw new \RuntimeException("Gagal menyimpan file {$nf['orig_name']}.");
                    }
                } else {
                    if (!copy($nf['tmp'], $destAbs)) {
                        throw new \RuntimeException("Gagal menyalin file {$nf['orig_name']}.");
                    }
                }

                $ins = $db->prepare("INSERT INTO produk_foto (item_id, path, nama_file, ukuran_bytes, is_utama, urutan, created_by) VALUES (?, ?, ?, ?, 0, ?, ?)");
                $ins->execute([$itemId, $destRel, $nf['orig_name'], $nf['size'], $maxUrutan, $userId ?: null]);
                $newIdByIdx[$idx] = (int)$db->lastInsertId();
            }

            // Tetapkan foto utama
            $db->prepare("UPDATE produk_foto SET is_utama = 0 WHERE item_id = ?")->execute([$itemId]);
            $utamaId = 0;
            if (str_starts_with($utamaKey, 'existing:')) {
                $utamaId = (int)substr($utamaKey, 9);
            } elseif (str_starts_with($utamaKey, 'new:')) {
                $nIdx = (int)substr($utamaKey, 4);
                $utamaId = $newIdByIdx[$nIdx] ?? 0;
            }

            if ($utamaId > 0) {
                $upd = $db->prepare("UPDATE produk_foto SET is_utama = 1 WHERE id = ? AND item_id = ?");
                $upd->execute([$utamaId, $itemId]);
                if ($upd->rowCount() === 0) {
                    $utamaId = 0;
                }
            }
            if ($utamaId === 0) {
                $firstId = (int)$db->query("SELECT id FROM produk_foto WHERE item_id = " . (int)$itemId . " ORDER BY urutan ASC, id ASC LIMIT 1")->fetchColumn();
                if ($firstId > 0) {
                    $db->prepare("UPDATE produk_foto SET is_utama = 1 WHERE id = ?")->execute([$firstId]);
                }
            }

            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        foreach ($filesToUnlink as $abs) {
            if (is_file($abs)) {
                @unlink($abs);
            }
        }

        return self::detail($itemId) ?? [];
    }

    /**
     * Tolak deskripsi yang mengandung tag HTML, skrip, atau pola kode berbahaya.
     */
    public static function validasiDeskripsi(string $raw): string
    {
        $clean = str_replace("\0", '', $raw);
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $clean) ?? '';
        $clean = trim($clean);
        if ($clean === '') {
            return '';
        }
        $polaBerbahaya = '/(<|>|<\?|\?>|javascript\s*:|vbscript\s*:|data\s*:\s*text\/html|\bon[a-z]+\s*=)/i';
        if (preg_match($polaBerbahaya, $clean)) {
            throw new \RuntimeException('Deskripsi tidak boleh mengandung kode, tag HTML, atau skrip.');
        }
        return mb_substr($clean, 0, 500);
    }

    /**
     * Validasi bahwa file benar-benar gambar JPG/PNG/WEBP berdasarkan isi biner & MIME asli.
     */
    public static function validasiGambar(string $tmp, string $origName): array
    {
        $allowedMimes = [
            'image/jpeg' => ['ext' => 'jpg', 'type' => IMAGETYPE_JPEG],
            'image/png'  => ['ext' => 'png', 'type' => IMAGETYPE_PNG],
            'image/webp' => ['ext' => 'webp', 'type' => IMAGETYPE_WEBP],
        ];

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file($tmp);
        if (!isset($allowedMimes[$mime])) {
            throw new \RuntimeException('File harus berupa gambar valid (JPG, PNG, atau WEBP).');
        }

        $info = @getimagesize($tmp);
        if (!$info || empty($info[0]) || empty($info[1]) || $info[2] !== $allowedMimes[$mime]['type']) {
            throw new \RuntimeException('File gambar rusak atau bukan format JPG/PNG/WEBP yang sah.');
        }

        // Cek apakah ada sisipan tag PHP/HTML script di dalam payload file
        $rawHead = @file_get_contents($tmp, false, null, 0, 65536);
        if ($rawHead !== false && preg_match('/(<\?php|<\?=|<script\b)/i', $rawHead)) {
            throw new \RuntimeException('File ditolak karena mengandung konten skrip.');
        }

        $base = basename($origName);
        $base = preg_replace('/[^A-Za-z0-9._-]/', '_', $base) ?? 'foto';
        $base = mb_substr($base, 0, 120);

        return [
            'ext'       => $allowedMimes[$mime]['ext'],
            'mime'      => $mime,
            'safe_name' => $base,
        ];
    }

    /**
     * Pastikan direktori upload tidak bisa mengeksekusi skrip PHP/CGI.
     */
    private static function ensureUploadHtaccess(string $uploadDir): void
    {
        $htaccess = $uploadDir . DIRECTORY_SEPARATOR . '.htaccess';
        if (is_file($htaccess)) {
            return;
        }
        $rules = "<IfModule mod_php.c>\n    php_flag engine off\n</IfModule>\n"
            . "<IfModule mod_php7.c>\n    php_flag engine off\n</IfModule>\n"
            . "<IfModule mod_php8.c>\n    php_flag engine off\n</IfModule>\n"
            . "<FilesMatch \"\\.(php|phtml|php\\d|phar|pl|py|jsp|asp|sh|cgi|html|htm|svg|js)$\">\n"
            . "    Require all denied\n"
            . "</FilesMatch>\n"
            . "<IfModule mod_headers.c>\n"
            . "    Header set X-Content-Type-Options \"nosniff\"\n"
            . "</IfModule>\n";
        @file_put_contents($htaccess, $rules);
    }
}
