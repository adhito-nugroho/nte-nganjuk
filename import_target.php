<?php
require_once 'config.php';
$pageTitle = 'Import Target NTE';
$db = getDB();

$colTj = $db->query("SHOW COLUMNS FROM target_nte LIKE 'target_jumlah_produksi'");
if ($colTj && $colTj->num_rows === 0) {
    $db->query("ALTER TABLE target_nte ADD COLUMN target_jumlah_produksi DECIMAL(18,4) NULL DEFAULT NULL COMMENT 'Target volume/jumlah produksi' AFTER target_nte, ADD COLUMN satuan_produksi VARCHAR(50) NULL DEFAULT NULL COMMENT 'Satuan target produksi' AFTER target_jumlah_produksi");
}

$msg = '';
$msgType = '';
$errors = [];
$warnings = [];
$previewRows = [];
$summary = [
    'read' => 0,
    'success' => 0,
    'updated' => 0,
    'inserted' => 0,
    'skipped' => 0,
    'total_nte' => 0.0,
];

function normalize_import_text(string $value): string {
    $value = strtolower($value);
    $value = preg_replace('/\b(s\.?\s*p\.?|sp|s\.?\s*hut\.?|s\.?\s*h\.?|s\.?\s*m\.?|sst)\b/u', ' ', $value);
    $value = preg_replace('/\([^)]*\)/u', ' ', $value);
    $value = preg_replace('/[^a-z0-9]+/u', '', $value);
    return $value ?: '';
}

function import_similarity_score(string $needle, string $candidate): float {
    $a = normalize_import_text($needle);
    $b = normalize_import_text($candidate);
    if ($a === '' || $b === '') {
        return 0.0;
    }
    if ($a === $b) {
        return 1.0;
    }

    similar_text($a, $b, $pct);
    $score = $pct / 100;
    if (str_contains($a, $b) || str_contains($b, $a)) {
        $score = max($score, min(strlen($a), strlen($b)) / max(strlen($a), strlen($b)));
    }
    return $score;
}

function best_match(array $items, string $label, string $nameKey = 'nama'): ?array {
    $best = null;
    foreach ($items as $item) {
        $score = import_similarity_score($label, (string) $item[$nameKey]);
        if ($best === null || $score > $best['score']) {
            $best = ['item' => $item, 'score' => $score];
        }
    }
    return $best;
}

function split_komoditas_header(string $label): array {
    $unit = '';
    if (preg_match('/\(([^()]*)\)\s*$/u', $label, $m)) {
        $unit = trim($m[1]);
    }

    $name = preg_replace('/\([^)]*\)\s*$/u', '', $label);
    $name = preg_replace('/\s+/u', ' ', (string) $name);
    $name = trim($name, " \t\n\r\0\x0B-/");

    return [$name !== '' ? $name : trim($label), $unit];
}

function excel_target_number($value): ?float {
    if ($value === null || $value === '') {
        return null;
    }
    if (is_numeric($value)) {
        return (float) $value;
    }
    $parsed = parse_localized_number($value);
    return $parsed;
}

function fetch_penyuluh_options(mysqli $db): array {
    $rows = [];
    $res = $db->query("SELECT id, nama_penyuluh FROM penyuluh WHERE aktif=1 ORDER BY nama_penyuluh");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = ['id' => (int) $row['id'], 'nama' => $row['nama_penyuluh']];
        }
    }
    return $rows;
}

function fetch_kategori_options(mysqli $db): array {
    $rows = [];
    $res = $db->query("SELECT id, nama_kategori FROM kategori_produk ORDER BY nama_kategori");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = ['id' => (int) $row['id'], 'nama' => $row['nama_kategori']];
        }
    }
    return $rows;
}

function get_or_create_kategori(mysqli $db, string $nama): int {
    $stmt = $db->prepare("SELECT id FROM kategori_produk WHERE nama_kategori=? LIMIT 1");
    $stmt->bind_param('s', $nama);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row) {
        return (int) $row['id'];
    }

    $stmt = $db->prepare("INSERT INTO kategori_produk (nama_kategori) VALUES (?)");
    $stmt->bind_param('s', $nama);
    $stmt->execute();
    $id = (int) $db->insert_id;
    $stmt->close();
    return $id;
}

function get_or_create_target_produk(mysqli $db, string $nama, int $kategoriId): int {
    $stmt = $db->prepare("SELECT id FROM jenis_produk WHERE nama_produk=? AND kategori_id=? LIMIT 1");
    $stmt->bind_param('si', $nama, $kategoriId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row) {
        return (int) $row['id'];
    }

    $stmt = $db->prepare("INSERT INTO jenis_produk (nama_produk, kategori_id) VALUES (?, ?)");
    $stmt->bind_param('si', $nama, $kategoriId);
    $stmt->execute();
    $id = (int) $db->insert_id;
    $stmt->close();
    return $id;
}

function upsert_target_row(mysqli $db, int $penyuluhId, int $produkId, int $tahun, float $targetNte, ?float $targetJumlah, ?string $satuan, string $keterangan): string {
    $stmt = $db->prepare("SELECT id FROM target_nte WHERE penyuluh_id=? AND tahun=? AND jenis_produk_id=? LIMIT 1");
    $stmt->bind_param('iii', $penyuluhId, $tahun, $produkId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($row) {
        $id = (int) $row['id'];
        $stmt = $db->prepare("UPDATE target_nte SET target_nte=?, target_jumlah_produksi=?, satuan_produksi=?, keterangan=?, updated_at=NOW() WHERE id=?");
        $stmt->bind_param('ddssi', $targetNte, $targetJumlah, $satuan, $keterangan, $id);
        $stmt->execute();
        $stmt->close();
        return 'updated';
    }

    $stmt = $db->prepare("INSERT INTO target_nte (penyuluh_id, jenis_produk_id, tahun, target_nte, target_jumlah_produksi, satuan_produksi, keterangan) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param('iiiddss', $penyuluhId, $produkId, $tahun, $targetNte, $targetJumlah, $satuan, $keterangan);
    $stmt->execute();
    $stmt->close();
    return 'inserted';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file_target'])) {
    $tahun = (int) ($_POST['tahun'] ?? 0);
    $file = $_FILES['file_target'];
    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    $minPenyuluhScore = 0.55;
    $minKategoriScore = 0.50;

    if ($tahun < 2000 || $tahun > 2100) {
        $msg = 'Tahun target tidak valid.';
        $msgType = 'danger';
    } elseif (!in_array($ext, ['xlsx', 'xls'], true)) {
        $msg = 'Format file tidak valid. Upload file Excel .xlsx atau .xls.';
        $msgType = 'danger';
    } elseif (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $msg = 'Upload file gagal. Kode error: ' . (int) $file['error'];
        $msgType = 'danger';
    } elseif (!class_exists('PhpOffice\PhpSpreadsheet\IOFactory')) {
        $msg = 'PhpSpreadsheet tidak tersedia. Jalankan composer install terlebih dahulu.';
        $msgType = 'danger';
    } else {
        $tmpPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('target_nte_', true) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], $tmpPath)) {
            $msg = 'Gagal menyimpan file upload sementara.';
            $msgType = 'danger';
        } else {
            try {
                $prevLibxml = libxml_use_internal_errors(true);
                try {
                    $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($tmpPath);
                } finally {
                    libxml_clear_errors();
                    libxml_use_internal_errors($prevLibxml);
                }
                $sheet = $spreadsheet->getActiveSheet();
                $rows = $sheet->toArray(null, true, true, false);

                if (count($rows) < 3) {
                    throw new RuntimeException('Format file tidak dikenali. Minimal harus ada 2 baris header dan 1 baris data.');
                }

                $penyuluhOptions = fetch_penyuluh_options($db);
                $kategoriOptions = fetch_kategori_options($db);
                if (!$penyuluhOptions) {
                    throw new RuntimeException('Master penyuluh masih kosong.');
                }

                $pairs = [];
                $headerRow = $rows[1] ?? [];
                $maxCols = max(array_map('count', $rows));
                for ($col = 2; $col < $maxCols; $col += 2) {
                    $header = trim((string) ($headerRow[$col] ?? ''));
                    if ($header === '') {
                        continue;
                    }
                    [$komoditas, $satuan] = split_komoditas_header($header);
                    $pairs[] = [
                        'vol_col' => $col,
                        'rp_col' => $col + 1,
                        'raw' => $header,
                        'komoditas' => $komoditas,
                        'satuan' => $satuan,
                    ];
                }

                if (!$pairs) {
                    throw new RuntimeException('Header komoditas tidak ditemukan. Pastikan pasangan kolom dimulai dari kolom C.');
                }

                $db->begin_transaction();
                foreach (array_slice($rows, 2) as $rowIndex => $row) {
                    $excelRow = $rowIndex + 3;
                    $namaExcel = trim((string) ($row[1] ?? ''));
                    if ($namaExcel === '') {
                        continue;
                    }

                    $penyuluhMatch = best_match($penyuluhOptions, $namaExcel);
                    if (!$penyuluhMatch || $penyuluhMatch['score'] < $minPenyuluhScore) {
                        $summary['skipped']++;
                        $errors[] = "Baris $excelRow: penyuluh \"$namaExcel\" tidak punya kecocokan yang cukup kuat.";
                        continue;
                    }

                    $penyuluh = $penyuluhMatch['item'];
                    if ($penyuluhMatch['score'] < 0.80) {
                        $warnings[] = "Baris $excelRow: \"$namaExcel\" dicocokkan ke \"" . $penyuluh['nama'] . "\" (" . round($penyuluhMatch['score'] * 100) . "%).";
                    }

                    foreach ($pairs as $pair) {
                        $volume = excel_target_number($row[$pair['vol_col']] ?? null);
                        $rupiah = excel_target_number($row[$pair['rp_col']] ?? null);
                        if ($volume === null && $rupiah === null) {
                            continue;
                        }

                        $summary['read']++;
                        $targetNte = $rupiah !== null ? max(0.0, $rupiah) : 0.0;
                        $targetJumlah = $volume !== null && $volume > 0 ? $volume : null;
                        $satuan = $targetJumlah !== null && $pair['satuan'] !== '' ? $pair['satuan'] : null;
                        if ($targetNte <= 0 && ($targetJumlah === null || $targetJumlah <= 0)) {
                            $summary['skipped']++;
                            continue;
                        }

                        $kategoriMatch = best_match($kategoriOptions, $pair['komoditas']);
                        if ($kategoriMatch && $kategoriMatch['score'] >= $minKategoriScore) {
                            $kategoriId = (int) $kategoriMatch['item']['id'];
                            $kategoriName = $kategoriMatch['item']['nama'];
                            if ($kategoriMatch['score'] < 0.80) {
                                $warnings[] = "Kolom \"" . $pair['raw'] . "\" dicocokkan ke kategori \"$kategoriName\" (" . round($kategoriMatch['score'] * 100) . "%).";
                            }
                        } else {
                            $kategoriName = $pair['komoditas'];
                            $kategoriId = get_or_create_kategori($db, $kategoriName);
                            $kategoriOptions[] = ['id' => $kategoriId, 'nama' => $kategoriName];
                            $warnings[] = "Kategori baru dibuat dari kolom \"" . $pair['raw'] . "\": $kategoriName.";
                        }

                        $produkId = get_or_create_target_produk($db, $kategoriName, $kategoriId);
                        $keterangan = 'Import target Excel: ' . ($file['name'] ?? 'file target') . ' | Komoditas: ' . $pair['raw'];
                        $result = upsert_target_row($db, (int) $penyuluh['id'], $produkId, $tahun, $targetNte, $targetJumlah, $satuan, $keterangan);

                        $summary['success']++;
                        $summary[$result]++;
                        $summary['total_nte'] += $targetNte;
                        if (count($previewRows) < 25) {
                            $previewRows[] = [
                                'excel_row' => $excelRow,
                                'nama_excel' => $namaExcel,
                                'penyuluh' => $penyuluh['nama'],
                                'kategori' => $kategoriName,
                                'target_nte' => $targetNte,
                                'target_jumlah' => $targetJumlah,
                                'satuan' => $satuan,
                                'status' => $result,
                            ];
                        }
                    }
                }
                $db->commit();

                $msg = 'Import target selesai. ' . number_format($summary['success'], 0, ',', '.') . ' target berhasil diproses.';
                $msgType = $summary['success'] > 0 ? 'success' : 'warning';
            } catch (Throwable $e) {
                $db->rollback();
                $msg = 'Error: ' . $e->getMessage();
                $msgType = 'danger';
            } finally {
                if (is_file($tmpPath)) {
                    unlink($tmpPath);
                }
            }
        }
    }
}

$tahun_options = range((int) date('Y') - 2, (int) date('Y') + 2);
require_once 'header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
  <div>
    <h2 class="page-title" style="font-size:20px;margin-bottom:2px;">Import Target NTE</h2>
    <p class="text-muted mb-0" style="font-size:12.5px;">Upload file target matrix: nama penyuluh di kolom B, komoditas mulai kolom C, pasangan volume dan Rp.</p>
  </div>
  <a href="target.php" class="btn btn-outline-secondary btn-sm">
    <span class="material-symbols-outlined" style="font-size:18px;">arrow_back</span>
    Daftar Target
  </a>
</div>

<?php if ($msg): ?>
<div class="alert alert-<?=$msgType?> alert-dismissible fade show mb-4" role="alert">
  <i class="bi bi-<?=$msgType=='success'?'check-circle-fill':($msgType=='danger'?'x-circle-fill':'exclamation-triangle-fill')?> me-2"></i>
  <strong><?=h(strip_tags($msg))?></strong>
  <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
</div>
<?php endif; ?>

<!-- Summary Stat Cards -->
<div class="row g-3 mb-4">
  <div class="col-sm-4">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Target Tersimpan</div>
          <div class="tabular-nums" style="font-size:22px;font-weight:700;color:var(--md-sys-color-on-surface);"><?=number_format($summary['success'], 0, ',', '.')?></div>
        </div>
        <div class="stat-icon-wrap primary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-primary-container);color:var(--md-sys-color-on-primary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">task_alt</span>
        </div>
      </div>
    </div>
  </div>
  <div class="col-sm-4">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Diperbarui</div>
          <div class="tabular-nums" style="font-size:22px;font-weight:700;color:var(--md-sys-color-secondary);"><?=number_format($summary['updated'], 0, ',', '.')?></div>
        </div>
        <div class="stat-icon-wrap secondary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-secondary-container);color:var(--md-sys-color-on-secondary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">sync</span>
        </div>
      </div>
    </div>
  </div>
  <div class="col-sm-4">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Total Target Rp File</div>
          <div class="tabular-nums" style="font-size:18px;font-weight:700;color:var(--md-sys-color-tertiary);"><?=rupiah($summary['total_nte'])?></div>
        </div>
        <div class="stat-icon-wrap tertiary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-tertiary-container);color:var(--md-sys-color-on-tertiary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">payments</span>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="row g-4 mb-4">
  <!-- Upload Form Card -->
  <div class="col-lg-5">
    <div class="card h-100">
      <div class="card-header d-flex align-items-center gap-2">
        <span class="material-symbols-outlined text-primary">upload_file</span>
        <span class="fw-semibold">Upload File Target</span>
      </div>
      <div class="card-body">
        
        <!-- Format note -->
        <div class="mb-3 p-3" style="border-radius:12px;background:var(--md-sys-color-surface-container);border:1px solid var(--md-sys-color-outline-variant);">
          <div class="d-flex align-items-center gap-2 mb-1.5">
            <span class="material-symbols-outlined text-warning" style="font-size:18px;">info</span>
            <strong style="font-size:12.5px;">Petunjuk Kolom Target:</strong>
          </div>
          <p class="text-muted mb-2" style="font-size:12px;">Kolom B: Nama Penyuluh &bull; Kolom C dst: Nama Komoditas (Volume & Rp).</p>
          <div class="d-flex flex-wrap gap-1">
            <span class="badge bg-light text-dark border">No</span>
            <span class="badge bg-light text-dark border">Nama Penyuluh (Kolom B)</span>
            <span class="badge bg-light text-dark border">Komoditas Vol / Rp</span>
          </div>
        </div>

        <form method="POST" enctype="multipart/form-data" data-disable-on-submit>
          <div class="mb-3">
            <label class="form-label">Tahun Target <span class="text-danger">*</span></label>
            <select name="tahun" class="form-select" required>
              <?php foreach ($tahun_options as $y): ?>
              <option value="<?=$y?>" <?=$y == (int) date('Y') ? 'selected' : ''?>><?=$y?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label">Pilih File Excel <span class="text-danger">*</span></label>
            <div class="upload-area import-upload-area mb-2" id="uploadAreaTarget" role="button" tabindex="0" aria-label="Pilih file excel target" onclick="document.getElementById('file-upload-target').click()">
              <span class="material-symbols-outlined text-primary" style="font-size:36px;">folder_open</span>
              <div class="mt-2 fw-semibold" id="target-file-name-display" style="font-size:13px;">Klik untuk memilih file .xlsx / .xls</div>
              <div class="text-muted" style="font-size:11.5px;">Maksimum 50 MB</div>
            </div>
            <input id="file-upload-target" name="file_target" type="file" accept=".xlsx,.xls" class="d-none" required
                   onchange="document.getElementById('target-file-name-display').textContent = this.files[0]?.name || 'Klik untuk memilih file .xlsx / .xls'">
            <small class="text-muted d-block mt-1" style="font-size:11.5px;">Import otomatis mencocokkan nama penyuluh dan kategori, lalu menyimpan target.</small>
          </div>

          <button type="submit" class="btn btn-primary w-100 justify-content-center py-2.5">
            <span class="material-symbols-outlined" style="font-size:18px;">cloud_upload</span>
            Import Target
          </button>
        </form>
      </div>
    </div>
  </div>

  <!-- Results Card -->
  <div class="col-lg-7">
    <div class="card h-100">
      <div class="card-header d-flex align-items-center gap-2">
        <span class="material-symbols-outlined text-primary">analytics</span>
        <span class="fw-semibold">Hasil Import Terakhir</span>
      </div>
      <div class="card-body p-0">
        <?php if (!$previewRows): ?>
          <div class="text-center py-5 px-3">
            <span class="material-symbols-outlined text-muted" style="font-size:48px;">table_rows</span>
            <div class="fw-semibold text-muted mt-2" style="font-size:14px;">Belum ada file diproses</div>
            <p class="text-muted" style="font-size:12px;">Pilih tahun dan upload file target untuk mulai memproses data target penyuluh.</p>
          </div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover mb-0">
              <thead>
                <tr>
                  <th style="width:50px;">Baris</th>
                  <th>Nama Excel</th>
                  <th>Penyuluh Match</th>
                  <th>Kategori</th>
                  <th style="text-align:right;">Target Rp</th>
                  <th style="text-align:right;">Volume</th>
                  <th style="text-align:center;width:90px;">Status</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($previewRows as $r): ?>
                <?php
                $statusBadge = match ($r['status']) {
                    'updated' => 'badge-primary',
                    'skipped' => 'badge-warning',
                    'error' => 'badge-danger',
                    default => 'badge-success',
                };
                ?>
                <tr>
                  <td class="text-muted tabular-nums"><?=h($r['excel_row'])?></td>
                  <td class="fw-semibold"><?=h($r['nama_excel'])?></td>
                  <td><?=h($r['penyuluh'])?></td>
                  <td>
                    <span class="badge bg-light text-dark border"><?=h($r['kategori'])?></span>
                  </td>
                  <td style="text-align:right;" class="tabular-nums fw-semibold"><?=rupiah($r['target_nte'])?></td>
                  <td style="text-align:right;" class="tabular-nums text-muted">
                    <?= $r['target_jumlah'] !== null ? h(format_tanpa_pembulatan($r['target_jumlah'], 2) . ($r['satuan'] ? ' ' . $r['satuan'] : '')) : '<span class="text-muted">&mdash;</span>' ?>
                  </td>
                  <td style="text-align:center;">
                    <span class="badge <?=$statusBadge?>"><?=h($r['status'])?></span>
                  </td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php if ($warnings): ?>
<div class="card mb-4" style="border-color:var(--md-sys-color-secondary-container);">
  <div class="card-header d-flex align-items-center gap-2" style="background:var(--md-sys-color-secondary-container);color:var(--md-sys-color-on-secondary-container);">
    <span class="material-symbols-outlined" style="font-size:20px;">warning</span>
    <span class="fw-semibold" style="font-size:13.5px;">Catatan Matching</span>
  </div>
  <div class="card-body p-3" style="font-size:12.5px;color:var(--md-sys-color-on-surface);">
    <?php foreach (array_slice(array_unique($warnings), 0, 30) as $w): ?>
      <div class="mb-1">&bull; <?=h($w)?></div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<?php if ($errors): ?>
<div class="card mb-4" style="border-color:var(--md-sys-color-error-container);">
  <div class="card-header d-flex align-items-center gap-2" style="background:var(--md-sys-color-error-container);color:var(--md-sys-color-on-error-container);">
    <span class="material-symbols-outlined" style="font-size:20px;">error</span>
    <span class="fw-semibold" style="font-size:13.5px;">Data Dilewati</span>
  </div>
  <div class="card-body p-3" style="font-size:12.5px;color:var(--md-sys-color-on-surface);">
    <?php foreach (array_slice($errors, 0, 30) as $e): ?>
      <div class="mb-1">&bull; <?=h($e)?></div>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', () => {
  const uploadArea = document.getElementById('uploadAreaTarget');
  const fileInput = document.getElementById('file-upload-target');
  if (uploadArea && fileInput) {
    uploadArea.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' || e.key === ' ' || e.key === 'Spacebar') {
        e.preventDefault();
        fileInput.click();
      }
    });
  }
});
</script>

<?php require_once 'footer.php'; ?>
