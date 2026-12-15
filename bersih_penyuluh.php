<?php
require_once 'config.php';
$pageTitle = 'Bersihkan Penyuluh';
$db = getDB();

$msg = ''; $msgType = '';

// ── Cari semua penyuluh yang tidak masuk cakupan realisasi ──────
// Kriteria 1: tidak punya satu pun transaksi di data_nte
//             (tidak ada di daftar realisasi).
// Kriteria 2: kabupatennya tidak punya transaksi di data_nte
//             (tidak berada di lingkungan kabupaten yang ada di realisasi).
function cari_kandidat_bersih(mysqli $db): array {
    $res = $db->query("
        SELECT p.id, p.nama_penyuluh, p.aktif, p.kabupaten_id, k.nama_kabupaten,
               (SELECT COUNT(*) FROM data_nte d WHERE d.penyuluh_id = p.id) AS jml_trx,
               (SELECT COUNT(*) FROM target_nte t WHERE t.penyuluh_id = p.id) AS jml_target,
               (SELECT COUNT(*) FROM data_nte dk WHERE dk.kabupaten_id = p.kabupaten_id) AS trx_kabupaten
        FROM penyuluh p
        JOIN kabupaten k ON p.kabupaten_id = k.id
        ORDER BY k.nama_kabupaten, p.nama_penyuluh
    ");
    $rows = [];
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $tanpaTrx = ((int) $r['jml_trx'] === 0);
            $kabTanpaTrx = ((int) $r['trx_kabupaten'] === 0);
            if ($tanpaTrx || $kabTanpaTrx) {
                $r['tanpa_trx'] = $tanpaTrx;
                $r['kab_tanpa_trx'] = $kabTanpaTrx;
                $rows[(int) $r['id']] = $r;
            }
        }
    }
    return $rows;
}

// ── Kriteria tampilan (filter) ──────────────────────────────────
$critNoTrx = true;
$critKabNoTrx = true;
if (isset($_GET['crit'])) {
    $crit = (array) $_GET['crit'];
    $critNoTrx = in_array('no_trx', $crit, true);
    $critKabNoTrx = in_array('kab_no_trx', $crit, true);
    if (!$critNoTrx && !$critKabNoTrx) {
        $critNoTrx = true;
        $critKabNoTrx = true;
    }
}

// ── Proses aksi massal ──────────────────────────────────────────
$action = $_POST['action'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($action, ['hapus', 'nonaktifkan'], true)) {
    $ids = array_values(array_unique(array_filter(
        array_map('intval', (array) ($_POST['ids'] ?? [])),
        static fn($id) => $id > 0
    )));

    if (!$ids) {
        $msg = 'Pilih minimal satu penyuluh terlebih dahulu.';
        $msgType = 'warning';
    } else {
        $kandidat = cari_kandidat_bersih($db);
        // Validasi server-side: hanya ID yang benar-benar kandidat yang diproses.
        $validIds = array_values(array_intersect($ids, array_keys($kandidat)));

        if (!$validIds) {
            $msg = 'Data tidak valid: penyuluh yang dipilih bukan kandidat pembersihan.';
            $msgType = 'danger';
        } elseif ($action === 'nonaktifkan') {
            $in = implode(',', $validIds);
            $db->query("UPDATE penyuluh SET aktif = 0 WHERE id IN ($in)");
            $msg = count($validIds) . ' penyuluh berhasil dinonaktifkan dan tidak lagi tampil di laporan realisasi.';
            $msgType = 'success';
        } else {
            // Hapus permanen hanya untuk penyuluh tanpa transaksi.
            $hapusIds = [];
            $dilewati = 0;
            foreach ($validIds as $id) {
                if ((int) $kandidat[$id]['jml_trx'] === 0) {
                    $hapusIds[] = $id;
                } else {
                    $dilewati++;
                }
            }

            if (!$hapusIds) {
                $msg = 'Tidak ada penyuluh yang bisa dihapus: semua yang dipilih masih memiliki transaksi. Gunakan <strong>Nonaktifkan</strong>.';
                $msgType = 'warning';
            } else {
                $in = implode(',', $hapusIds);
                $db->begin_transaction();
                try {
                    // Target NTE ikut dihapus (FK target_nte -> penyuluh).
                    $db->query("DELETE FROM target_nte WHERE penyuluh_id IN ($in)");
                    $jmlTarget = $db->affected_rows;
                    $db->query("
                        DELETE FROM penyuluh
                        WHERE id IN ($in)
                          AND NOT EXISTS (SELECT 1 FROM data_nte d WHERE d.penyuluh_id = penyuluh.id)
                    ");
                    $jmlHapus = $db->affected_rows;
                    $db->commit();

                    $msg = "<strong>$jmlHapus penyuluh</strong> berhasil dihapus permanen";
                    if ($jmlTarget > 0) {
                        $msg .= " beserta $jmlTarget baris target NTE";
                    }
                    $msg .= '.';
                    if ($dilewati > 0) {
                        $msg .= " $dilewati penyuluh dilewati karena masih memiliki transaksi (gunakan Nonaktifkan).";
                    }
                    $msgType = $dilewati > 0 ? 'warning' : 'success';
                } catch (Throwable $e) {
                    $db->rollback();
                    $msg = 'Gagal menghapus: ' . h($e->getMessage());
                    $msgType = 'danger';
                }
            }
        }
    }
}

$kandidatAll = cari_kandidat_bersih($db);
$kandidatTampil = array_filter($kandidatAll, static function ($r) use ($critNoTrx, $critKabNoTrx) {
    return ($critNoTrx && $r['tanpa_trx']) || ($critKabNoTrx && $r['kab_tanpa_trx']);
});

// Statistik
$statTotal = (int) $db->query("SELECT COUNT(*) FROM penyuluh")->fetch_row()[0];
$statKandidat = count($kandidatAll);
$statTanpaTrx = count(array_filter($kandidatAll, static fn($r) => $r['tanpa_trx']));
$statKabTanpaTrx = count(array_filter($kandidatAll, static fn($r) => $r['kab_tanpa_trx']));
$statPunyaTrx = count(array_filter($kandidatAll, static fn($r) => (int) $r['jml_trx'] > 0));

require_once 'header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
  <div>
    <h2 class="page-title" style="font-size:20px;margin-bottom:2px;">Bersihkan Penyuluh</h2>
    <p class="text-muted mb-0" style="font-size:12.5px;">Temukan dan hapus penyuluh yang tidak ada di daftar realisasi atau berada di kabupaten yang tidak memiliki realisasi.</p>
  </div>
  <div class="d-flex gap-2">
    <a href="master_penyuluh.php" class="btn btn-outline-secondary btn-sm">
      <span class="material-symbols-outlined" style="font-size:18px;">arrow_back</span>
      Master Penyuluh
    </a>
  </div>
</div>

<?php if ($msg): ?>
<div class="alert alert-<?=$msgType?> alert-dismissible fade show mb-4" role="alert">
  <i class="bi bi-<?=$msgType=='success'?'check-circle-fill':($msgType=='danger'?'x-circle-fill':'exclamation-triangle-fill')?> me-2"></i><?=$msg?>
  <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
</div>
<?php endif; ?>

<!-- Stat Cards -->
<div class="row g-3 mb-4">
  <div class="col-sm-6 col-xl-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Total Penyuluh</div>
          <div class="tabular-nums" style="font-size:22px;font-weight:700;color:var(--md-sys-color-on-surface);"><?=$statTotal?></div>
        </div>
        <div class="stat-icon-wrap primary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-primary-container);color:var(--md-sys-color-on-primary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">groups</span>
        </div>
      </div>
      <small class="text-muted mt-2 d-block" style="font-size:11.5px;">Seluruh master penyuluh</small>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Kandidat Dibersihkan</div>
          <div class="tabular-nums" style="font-size:22px;font-weight:700;color:var(--md-sys-color-error);"><?=$statKandidat?></div>
        </div>
        <div class="stat-icon-wrap" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-error-container);color:var(--md-sys-color-on-error-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">person_remove</span>
        </div>
      </div>
      <small class="text-muted mt-2 d-block" style="font-size:11.5px;">Tidak masuk cakupan realisasi</small>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Tanpa Transaksi</div>
          <div class="tabular-nums" style="font-size:22px;font-weight:700;color:var(--md-sys-color-tertiary);"><?=$statTanpaTrx?></div>
        </div>
        <div class="stat-icon-wrap tertiary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-tertiary-container);color:var(--md-sys-color-on-tertiary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">receipt_long</span>
        </div>
      </div>
      <small class="text-muted mt-2 d-block" style="font-size:11.5px;">Tidak ada di daftar realisasi</small>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Kabupaten Tanpa Realisasi</div>
          <div class="tabular-nums" style="font-size:22px;font-weight:700;color:var(--md-sys-color-secondary);"><?=$statKabTanpaTrx?></div>
        </div>
        <div class="stat-icon-wrap secondary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-secondary-container);color:var(--md-sys-color-on-secondary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">location_off</span>
        </div>
      </div>
      <small class="text-muted mt-2 d-block" style="font-size:11.5px;">Wilayah tanpa data transaksi</small>
    </div>
  </div>
</div>

<!-- Filter Kriteria -->
<div class="card mb-4">
  <div class="card-body p-3">
    <form method="GET" class="row g-3 align-items-end">
      <div class="col-sm-12 col-md-8">
        <label class="form-label" style="font-size:12px;">Kriteria Kandidat</label>
        <div class="d-flex flex-wrap gap-3">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="crit[]" value="no_trx" id="critNoTrx" <?=$critNoTrx?'checked':''?>>
            <label class="form-check-label" for="critNoTrx" style="font-size:12.5px;">Tidak ada di daftar realisasi (tanpa transaksi)</label>
          </div>
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="crit[]" value="kab_no_trx" id="critKabNoTrx" <?=$critKabNoTrx?'checked':''?>>
            <label class="form-check-label" for="critKabNoTrx" style="font-size:12.5px;">Kabupaten tidak ada di realisasi</label>
          </div>
        </div>
      </div>
      <div class="col-sm-12 col-md-4 d-flex gap-2 justify-content-md-end">
        <button type="submit" class="btn btn-primary btn-sm">
          <span class="material-symbols-outlined" style="font-size:18px;">filter_alt</span>
          Terapkan
        </button>
        <a href="bersih_penyuluh.php" class="btn btn-outline-secondary btn-sm">Reset</a>
      </div>
    </form>
  </div>
</div>

<?php if ($statPunyaTrx > 0): ?>
<div class="alert alert-warning mb-4" style="font-size:12.5px;">
  <i class="bi bi-exclamation-triangle-fill me-1"></i>
  <strong><?=$statPunyaTrx?> penyuluh</strong> berada di kabupaten tanpa realisasi namun masih punya transaksi. Penyuluh seperti ini hanya dapat <strong>dinonaktifkan</strong>, tidak dihapus permanen.
</div>
<?php endif; ?>

<!-- Tabel Kandidat -->
<div class="card mb-4">
  <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div class="d-flex align-items-center gap-2">
      <span class="material-symbols-outlined text-primary">cleaning_services</span>
      <span class="fw-semibold">Kandidat Penyuluh Tidak Terpakai</span>
    </div>
    <span class="badge" style="background:var(--md-sys-color-surface-container);color:var(--md-sys-color-on-surface);border:1px solid var(--md-sys-color-outline-variant);">
      <?=count($kandidatTampil)?> Penyuluh
    </span>
  </div>
  <div class="card-body p-0">
    <?php if (!$kandidatTampil): ?>
      <div class="text-center py-5 px-3">
        <span class="material-symbols-outlined text-success" style="font-size:48px;">task_alt</span>
        <div class="fw-semibold mt-2" style="font-size:14px;">Tidak ada penyuluh yang perlu dibersihkan</div>
        <p class="text-muted mb-0" style="font-size:12px;">Semua penyuluh sudah tercatat di daftar realisasi.</p>
      </div>
    <?php else: ?>
    <form method="POST" id="formBersih">
      <div class="table-responsive">
        <table class="table table-hover mb-0" style="font-size:13px;">
          <thead>
            <tr>
              <th style="width:44px;text-align:center;">
                <input class="form-check-input" type="checkbox" id="checkAll" title="Pilih semua" onchange="toggleSemua(this)">
              </th>
              <th style="width:50px;">#</th>
              <th>Nama Penyuluh</th>
              <th>Kabupaten</th>
              <th style="text-align:center;width:100px;">Status</th>
              <th style="text-align:center;width:110px;">Transaksi</th>
              <th style="text-align:center;width:90px;">Target</th>
              <th>Alasan</th>
            </tr>
          </thead>
          <tbody>
            <?php $i = 1; foreach ($kandidatTampil as $r): ?>
            <tr>
              <td style="text-align:center;">
                <input class="form-check-input pilih-kandidat" type="checkbox" name="ids[]" value="<?=(int)$r['id']?>" onchange="perbaruiTombol()" title="Pilih penyuluh ini">
              </td>
              <td class="text-muted tabular-nums"><?=$i++?></td>
              <td class="fw-semibold" style="color:var(--md-sys-color-on-surface);"><?=h($r['nama_penyuluh'])?></td>
              <td>
                <span class="badge bg-light text-dark border"><?=h($r['nama_kabupaten'])?></span>
                <?php if ($r['kab_tanpa_trx']): ?>
                <span class="badge badge-danger ms-1" title="Kabupaten ini tidak memiliki transaksi realisasi">0 trx</span>
                <?php endif; ?>
              </td>
              <td style="text-align:center;">
                <?php if ($r['aktif']): ?>
                  <span class="badge badge-success">Aktif</span>
                <?php else: ?>
                  <span class="badge badge-danger">Nonaktif</span>
                <?php endif; ?>
              </td>
              <td style="text-align:center;" class="tabular-nums">
                <?php if ((int) $r['jml_trx'] > 0): ?>
                  <span class="badge bg-light text-dark border"><?=number_format((int) $r['jml_trx'], 0, ',', '.')?> trx</span>
                <?php else: ?>
                  <span class="text-danger fw-semibold">0</span>
                <?php endif; ?>
              </td>
              <td style="text-align:center;" class="tabular-nums text-muted">
                <?=(int)$r['jml_target'] > 0 ? number_format((int) $r['jml_target'], 0, ',', '.') : '&mdash;'?>
              </td>
              <td>
                <?php if ($r['tanpa_trx'] && $r['kab_tanpa_trx']): ?>
                  <span class="badge badge-warning">Tanpa transaksi &amp; kabupaten tanpa realisasi</span>
                <?php elseif ($r['tanpa_trx']): ?>
                  <span class="badge badge-warning">Tanpa transaksi</span>
                <?php else: ?>
                  <span class="badge badge-danger">Kabupaten tanpa realisasi</span>
                <?php endif; ?>
                <?php if ((int) $r['jml_trx'] > 0): ?>
                  <small class="text-muted d-block" style="font-size:11px;">Hanya dapat dinonaktifkan</small>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="p-3 d-flex align-items-center gap-2 flex-wrap" style="border-top:1px solid var(--md-sys-color-outline-variant);">
        <small class="text-muted me-auto" style="font-size:11.5px;">
          <strong id="selectedCount">0</strong> dipilih &bull; Hapus permanen hanya untuk penyuluh tanpa transaksi; target NTE ikut terhapus.
        </small>
        <button type="submit" name="action" value="nonaktifkan" class="btn btn-outline-secondary btn-sm bulk-btn" disabled
          onclick="return confirmBulk('nonaktifkan')">
          <span class="material-symbols-outlined" style="font-size:18px;">person_off</span>
          Nonaktifkan Terpilih
        </button>
        <button type="submit" name="action" value="hapus" class="btn btn-danger btn-sm bulk-btn" disabled
          onclick="return confirmBulk('hapus')">
          <span class="material-symbols-outlined" style="font-size:18px;">delete</span>
          Hapus Terpilih
        </button>
      </div>
    </form>
    <?php endif; ?>
  </div>
</div>

<?php
$extraJS = <<<JS
<script>
function toggleSemua(src) {
  document.querySelectorAll('.pilih-kandidat').forEach(function (cb) { cb.checked = src.checked; });
  perbaruiTombol();
}
function perbaruiTombol() {
  const n = document.querySelectorAll('.pilih-kandidat:checked').length;
  const info = document.getElementById('selectedCount');
  if (info) info.textContent = n;
  document.querySelectorAll('.bulk-btn').forEach(function (b) { b.disabled = n === 0; });
  const all = document.getElementById('checkAll');
  const boxes = document.querySelectorAll('.pilih-kandidat');
  if (all) all.checked = boxes.length > 0 && n === boxes.length;
}
function confirmBulk(aksi) {
  const n = document.querySelectorAll('.pilih-kandidat:checked').length;
  if (n === 0) { alert('Pilih minimal satu penyuluh.'); return false; }
  if (aksi === 'hapus') {
    return confirm('Hapus permanen ' + n + ' penyuluh terpilih? Target NTE terkait ikut terhapus. Penyuluh yang masih punya transaksi akan dilewati.');
  }
  return confirm('Nonaktifkan ' + n + ' penyuluh terpilih? Mereka tidak akan tampil di laporan realisasi.');
}
document.addEventListener('DOMContentLoaded', perbaruiTombol);
</script>
JS;
require_once 'footer.php';
?>
