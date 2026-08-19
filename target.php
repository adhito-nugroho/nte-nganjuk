<?php
require_once 'config.php';
$pageTitle = 'Input Target NTE';
$db = getDB();

$colTj = $db->query("SHOW COLUMNS FROM target_nte LIKE 'target_jumlah_produksi'");
if ($colTj && $colTj->num_rows === 0) {
    $db->query("ALTER TABLE target_nte ADD COLUMN target_jumlah_produksi DECIMAL(18,4) NULL DEFAULT NULL COMMENT 'Target volume/jumlah produksi' AFTER target_nte, ADD COLUMN satuan_produksi VARCHAR(50) NULL DEFAULT NULL COMMENT 'Satuan target produksi' AFTER target_jumlah_produksi");
}

$msg = ''; $msgType = '';

// Handle POST - simpan target
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'save_target') {
        $penyuluh_id = (int)$_POST['penyuluh_id'];
        $jenis_produk_id = !empty($_POST['jenis_produk_id']) ? (int)$_POST['jenis_produk_id'] : null;
        $tahun = (int)$_POST['tahun'];
        $target_nte = parse_localized_number($_POST['target_nte'] ?? '0');
        $target_jumlah = parse_localized_number($_POST['target_jumlah_produksi'] ?? '0');
        $satuan_produksi = trim($_POST['satuan_produksi'] ?? '');
        $keterangan = trim($_POST['keterangan'] ?? '');

        if ($target_jumlah > 0 && $satuan_produksi === '') {
            $msg = 'Jika mengisi target jumlah produksi, isi juga satuan (mis. kg, ton, m3).';
            $msgType = 'danger';
        } elseif (!$penyuluh_id || !$tahun || ($target_nte <= 0 && $target_jumlah <= 0)) {
            $msg = 'Isi minimal salah satu: target NTE (Rp) atau target jumlah produksi (lebih dari 0).';
            $msgType = 'danger';
        } else {
            $target_jumlah_db = $target_jumlah > 0 ? $target_jumlah : null;
            $satuan_db = ($target_jumlah > 0 && $satuan_produksi !== '') ? $satuan_produksi : null;

            $stmt = $db->prepare("SELECT id FROM target_nte WHERE penyuluh_id=? AND tahun=? AND ((? IS NULL AND jenis_produk_id IS NULL) OR jenis_produk_id=?)");
            $stmt->bind_param('iiii', $penyuluh_id, $tahun, $jenis_produk_id, $jenis_produk_id);
            $stmt->execute();
            $check = $stmt->get_result();
            if ($check->num_rows > 0) {
                $existing_id = (int) $check->fetch_assoc()['id'];
                $stmt = $db->prepare("UPDATE target_nte SET target_nte=?, target_jumlah_produksi=?, satuan_produksi=?, keterangan=?, updated_at=NOW() WHERE id=?");
                $stmt->bind_param('ddssi', $target_nte, $target_jumlah_db, $satuan_db, $keterangan, $existing_id);
                $stmt->execute();
                $msg = 'Target berhasil diperbarui.';
            } else {
                $stmt = $db->prepare("INSERT INTO target_nte (penyuluh_id, jenis_produk_id, tahun, target_nte, target_jumlah_produksi, satuan_produksi, keterangan) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->bind_param('iiiddss', $penyuluh_id, $jenis_produk_id, $tahun, $target_nte, $target_jumlah_db, $satuan_db, $keterangan);
                $stmt->execute();
                $msg = 'Target berhasil disimpan.';
            }
            $msgType = 'success';
        }
    } elseif ($action === 'delete_target') {
        $del_id = (int)$_POST['target_id'];
        $stmt = $db->prepare("DELETE FROM target_nte WHERE id=?");
        $stmt->bind_param('i', $del_id);
        $stmt->execute();
        $msg = 'Target berhasil dihapus.'; $msgType = 'success';
    }
}

// Filter
$filter_tahun = isset($_GET['tahun']) ? (int) $_GET['tahun'] : (int) date('Y');
$filter_penyuluh = isset($_GET['penyuluh_id']) ? (int)$_GET['penyuluh_id'] : 0;
$filter_kab = isset($_GET['kab_id']) ? (int)$_GET['kab_id'] : 0;

// Data penyuluh
$penyuluh_list = $db->query("SELECT p.id, p.nama_penyuluh, k.nama_kabupaten FROM penyuluh p JOIN kabupaten k ON p.kabupaten_id=k.id WHERE p.aktif=1 ORDER BY k.nama_kabupaten, p.nama_penyuluh");
$penyuluh_rows = $penyuluh_list ? $penyuluh_list->fetch_all(MYSQLI_ASSOC) : [];
$kabupaten_list = $db->query("SELECT id, nama_kabupaten FROM kabupaten ORDER BY nama_kabupaten");
$produk_list = $db->query("SELECT jp.id, jp.nama_produk, kp.nama_kategori FROM jenis_produk jp LEFT JOIN kategori_produk kp ON jp.kategori_id=kp.id ORDER BY kp.nama_kategori, jp.nama_produk");

// Target list
$where = "WHERE t.tahun=$filter_tahun";
if ($filter_penyuluh) $where .= " AND t.penyuluh_id=$filter_penyuluh";
if ($filter_kab) $where .= " AND k.id=$filter_kab";

$target_list = $db->query("
  SELECT t.*, p.nama_penyuluh, k.nama_kabupaten, jp.nama_produk,
    (
      SELECT COALESCE(SUM(d2.nte_kth), 0)
      FROM data_nte d2
      WHERE d2.penyuluh_id = t.penyuluh_id
        AND CAST(d2.tahun AS UNSIGNED) = CAST(t.tahun AS UNSIGNED)
        AND (
          t.jenis_produk_id IS NULL
          OR d2.jenis_produk_id <=> t.jenis_produk_id
          OR (
            t.jenis_produk_id IS NOT NULL
            AND d2.jenis_produk_id IS NULL
            AND d2.kategori_id IS NOT NULL
            AND d2.kategori_id <=> (SELECT jp2.kategori_id FROM jenis_produk jp2 WHERE jp2.id = t.jenis_produk_id LIMIT 1)
          )
          OR (
            t.jenis_produk_id IS NOT NULL
            AND d2.jenis_produk_id IN (
              SELECT jpa.id FROM jenis_produk jpa
              WHERE jpa.nama_produk <=> (SELECT jpb.nama_produk FROM jenis_produk jpb WHERE jpb.id = t.jenis_produk_id LIMIT 1)
            )
          )
          OR (
            t.jenis_produk_id IS NOT NULL
            AND (
              SELECT jpt.nama_produk <=> kpt.nama_kategori
              FROM jenis_produk jpt
              LEFT JOIN kategori_produk kpt ON jpt.kategori_id = kpt.id
              WHERE jpt.id = t.jenis_produk_id
              LIMIT 1
            )
            AND d2.kategori_id IS NOT NULL
            AND d2.kategori_id <=> (SELECT jpc.kategori_id FROM jenis_produk jpc WHERE jpc.id = t.jenis_produk_id LIMIT 1)
          )
        )
    ) AS realisasi,
    (
      SELECT COALESCE(SUM(d3.jumlah_penjualan), 0)
      FROM data_nte d3
      WHERE d3.penyuluh_id = t.penyuluh_id
        AND CAST(d3.tahun AS UNSIGNED) = CAST(t.tahun AS UNSIGNED)
        AND (
          t.jenis_produk_id IS NULL
          OR d3.jenis_produk_id <=> t.jenis_produk_id
          OR (
            t.jenis_produk_id IS NOT NULL
            AND d3.jenis_produk_id IS NULL
            AND d3.kategori_id IS NOT NULL
            AND d3.kategori_id <=> (SELECT jp3.kategori_id FROM jenis_produk jp3 WHERE jp3.id = t.jenis_produk_id LIMIT 1)
          )
          OR (
            t.jenis_produk_id IS NOT NULL
            AND d3.jenis_produk_id IN (
              SELECT jpa.id FROM jenis_produk jpa
              WHERE jpa.nama_produk <=> (SELECT jpb.nama_produk FROM jenis_produk jpb WHERE jpb.id = t.jenis_produk_id LIMIT 1)
            )
          )
          OR (
            t.jenis_produk_id IS NOT NULL
            AND (
              SELECT jpt.nama_produk <=> kpt.nama_kategori
              FROM jenis_produk jpt
              LEFT JOIN kategori_produk kpt ON jpt.kategori_id = kpt.id
              WHERE jpt.id = t.jenis_produk_id
              LIMIT 1
            )
            AND d3.kategori_id IS NOT NULL
            AND d3.kategori_id <=> (SELECT jpc.kategori_id FROM jenis_produk jpc WHERE jpc.id = t.jenis_produk_id LIMIT 1)
          )
        )
    ) AS realisasi_jumlah,
    (
      SELECT COALESCE(SUM(dx.nte_kth), 0)
      FROM data_nte dx
      WHERE dx.penyuluh_id = t.penyuluh_id
        AND CAST(dx.tahun AS UNSIGNED) = CAST(t.tahun AS UNSIGNED)
    ) AS realisasi_total_tahun
  FROM target_nte t
  JOIN penyuluh p ON t.penyuluh_id=p.id
  JOIN kabupaten k ON p.kabupaten_id=k.id
  LEFT JOIN jenis_produk jp ON t.jenis_produk_id=jp.id
  $where
  ORDER BY k.nama_kabupaten, p.nama_penyuluh, jp.nama_produk
");

$tahun_options = range(date('Y')-2, date('Y')+2);

require_once 'header.php';


?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
  <div>
    <h2 class="page-title" style="font-size:20px;margin-bottom:2px;">Input Target NTE</h2>
    <p class="text-muted mb-0" style="font-size:12.5px;">Kelola target nilai transaksi ekonomi (Rp) dan target produksi per penyuluh.</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#targetModal" onclick="resetTargetForm()">
      <span class="material-symbols-outlined" style="font-size:18px;">add</span>
      Tambah Target
    </button>
    <a href="import_target.php" class="btn btn-outline-secondary btn-sm">
      <span class="material-symbols-outlined" style="font-size:18px;">upload_file</span>
      Import Target
    </a>
  </div>
</div>

<?php if ($msg): ?>
<div class="alert alert-<?=$msgType?> alert-dismissible fade show mb-4" role="alert">
  <i class="bi bi-<?=$msgType=='success'?'check-circle-fill':'x-circle-fill'?> me-2"></i><?=$msg?>
  <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
</div>
<?php endif; ?>

<!-- Filter Bar -->
<div class="card mb-4">
  <div class="card-body p-3">
    <form method="GET" class="row g-3 align-items-end" data-disable-on-submit>
      <div class="col-sm-6 col-md-2">
        <label class="form-label" style="font-size:12px;">Tahun</label>
        <select name="tahun" class="form-select form-select-sm">
          <?php foreach($tahun_options as $y): ?>
          <option value="<?=$y?>" <?=$y==$filter_tahun?'selected':''?>><?=$y?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-sm-6 col-md-3">
        <label class="form-label" style="font-size:12px;">Kabupaten</label>
        <select name="kab_id" class="form-select form-select-sm">
          <option value="">Semua Kabupaten</option>
          <?php $kabupaten_list->data_seek(0); while($k=$kabupaten_list->fetch_assoc()): ?>
          <option value="<?=$k['id']?>" <?=$k['id']==$filter_kab?'selected':''?>><?=$k['nama_kabupaten']?></option>
          <?php endwhile; ?>
        </select>
      </div>
      <div class="col-sm-8 col-md-4">
        <label class="form-label" style="font-size:12px;">Penyuluh</label>
        <select name="penyuluh_id" class="form-select form-select-sm">
          <option value="">Semua Penyuluh</option>
          <?php
          $filter_kab_group = '';
          foreach($penyuluh_rows as $p):
            if($p['nama_kabupaten'] !== $filter_kab_group):
              if($filter_kab_group) echo '</optgroup>';
              echo '<optgroup label="'.h($p['nama_kabupaten']).'">';
              $filter_kab_group = $p['nama_kabupaten'];
            endif;
          ?>
            <option value="<?=$p['id']?>" <?=$p['id']==$filter_penyuluh?'selected':''?>><?=h($p['nama_penyuluh'])?></option>
          <?php endforeach; if($filter_kab_group) echo '</optgroup>'; ?>
        </select>
      </div>
      <div class="col-sm-4 col-md-3 d-flex gap-2">
        <button type="submit" class="btn btn-primary btn-sm flex-fill justify-content-center">
          <span class="material-symbols-outlined" style="font-size:18px;">search</span>
          Filter
        </button>
        <span class="badge" style="background:var(--md-sys-color-surface-container);color:var(--md-sys-color-on-surface);border:1px solid var(--md-sys-color-outline-variant);align-self:center;padding:7px 12px;">
          <?=$target_list->num_rows?> Data
        </span>
      </div>
    </form>
  </div>
</div>

<!-- Target Table Card -->
<div class="card mb-4">
  <div class="card-header d-flex align-items-center justify-content-between">
    <div class="d-flex align-items-center gap-2">
      <span class="material-symbols-outlined text-primary">ads_click</span>
      <span class="fw-semibold">Daftar Target NTE Tahun <?=$filter_tahun?></span>
    </div>
  </div>
  <div class="card-body p-0">
    <?php if ($target_list->num_rows == 0): ?>
      <div class="text-center py-5 px-3">
        <span class="material-symbols-outlined text-muted" style="font-size:48px;">track_changes</span>
        <div class="fw-semibold text-muted mt-2" style="font-size:14px;">Belum ada target untuk filter ini</div>
        <p class="text-muted" style="font-size:12px;">Klik tombol "Tambah Target" di atas atau import melalui file Excel.</p>
      </div>
    <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead>
          <tr>
            <th style="min-width:160px;">Penyuluh</th>
            <th>Kabupaten</th>
            <th style="min-width:160px;">Produk</th>
            <th style="text-align:right;">Target Rp</th>
            <th style="text-align:right;">Target Prod.</th>
            <th style="text-align:right;">Real. Rp</th>
            <th style="text-align:right;">Real. Prod.</th>
            <th style="text-align:center;width:120px;">% NTE</th>
            <th style="text-align:center;width:90px;">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php while($t=$target_list->fetch_assoc()):
            $pct = $t['target_nte'] > 0 ? ($t['realisasi'] / $t['target_nte'] * 100) : 0;
            $pct_width = $pct > 100 ? 100 : ($pct > 0 && $pct < 2 ? 2 : $pct);
            $badge_pct = match(true) {
                $pct >= 100 => 'badge-success',
                $pct >= 75 => 'badge-primary',
                $pct >= 50 => 'badge-warning',
                default => 'badge-danger'
            };
            $tj = isset($t['target_jumlah_produksi']) ? (float) $t['target_jumlah_produksi'] : 0;
            $sat = trim((string) ($t['satuan_produksi'] ?? ''));
            $rj = isset($t['realisasi_jumlah']) ? (float) $t['realisasi_jumlah'] : 0;
            $real_rp = (float) $t['realisasi'];
          ?>
          <tr>
            <td>
              <span class="fw-semibold" style="color:var(--md-sys-color-on-surface);"><?=h($t['nama_penyuluh'])?></span>
            </td>
            <td>
              <span class="badge bg-light text-dark border"><?=h($t['nama_kabupaten'])?></span>
            </td>
            <td>
              <span style="font-size:12.5px;"><?=$t['nama_produk'] ? h($t['nama_produk']) : '<span class="text-muted fst-italic">Semua Produk</span>'?></span>
            </td>
            <td style="text-align:right;" class="tabular-nums fw-semibold">
              <?= $t['target_nte'] > 0 ? rupiah($t['target_nte']) : '<span class="text-muted">&mdash;</span>' ?>
            </td>
            <td style="text-align:right;" class="tabular-nums text-muted">
              <?php
              if ($tj > 0 && $sat !== '') {
                  echo htmlspecialchars(format_tanpa_pembulatan($tj, 2)) . ' ' . htmlspecialchars($sat);
              } else {
                  echo '&mdash;';
              }
              ?>
            </td>
            <td style="text-align:right;" class="tabular-nums" style="color:var(--md-sys-color-primary);">
              <?= rupiah($real_rp) ?>
            </td>
            <td style="text-align:right;" class="tabular-nums text-muted">
              <?php
              echo htmlspecialchars(format_tanpa_pembulatan($rj, 2));
              if ($sat !== '') echo ' ' . htmlspecialchars($sat);
              ?>
            </td>
            <td style="text-align:center;">
              <?php if ($t['target_nte'] > 0): ?>
                <span class="badge <?=$badge_pct?> tabular-nums"><?=persen_tanpa_pembulatan($pct,2)?></span>
              <?php else: ?>
                <span class="text-muted">&mdash;</span>
              <?php endif; ?>
            </td>
            <td style="text-align:center;">
              <div class="d-flex align-items-center justify-content-center gap-1">
                <button type="button" class="btn btn-sm btn-outline-secondary p-1" title="Edit target"
                        data-edit-tahun="<?=h($t['tahun'])?>"
                        data-edit-penyuluh="<?=h($t['penyuluh_id'])?>"
                        data-edit-produk="<?=h($t['jenis_produk_id'] ?? '')?>"
                        data-edit-nte="<?=h(format_tanpa_pembulatan((float) $t['target_nte'], 2))?>"
                        data-edit-jumlah="<?=h($tj > 0 ? format_tanpa_pembulatan($tj, 2) : '')?>"
                        data-edit-satuan="<?=h($sat)?>"
                        data-edit-keterangan="<?=h($t['keterangan'] ?? '')?>"
                        onclick="fillTargetFormFromButton(this)">
                  <span class="material-symbols-outlined" style="font-size:16px;">edit</span>
                </button>
                <form method="POST" class="mb-0 d-inline" onsubmit="return confirm('Yakin hapus target ini?')">
                  <input type="hidden" name="action" value="delete_target">
                  <input type="hidden" name="target_id" value="<?=$t['id']?>">
                  <button type="submit" class="btn btn-sm btn-outline-secondary p-1 text-danger" title="Hapus target">
                    <span class="material-symbols-outlined" style="font-size:16px;">delete</span>
                  </button>
                </form>
              </div>
            </td>
          </tr>
          <?php endwhile; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- Modal Tambah/Edit Target -->
<div class="modal fade" id="targetModal" tabindex="-1" aria-labelledby="targetModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <div class="modal-content border-0 shadow">
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold" id="targetModalLabel">Tambah Target</h5>
          <p class="text-muted mb-0" style="font-size:12px;">Isi target nilai NTE dan/atau target produksi per penyuluh.</p>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <form method="POST" id="targetForm">
        <div class="modal-body pt-3">
          <input type="hidden" name="action" value="save_target">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Tahun <span class="text-danger">*</span></label>
              <select name="tahun" class="form-select" required>
                <?php foreach($tahun_options as $y): ?>
                <option value="<?=$y?>" <?=$y==date('Y')?'selected':''?>><?=$y?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="col-md-6">
              <label class="form-label">Penyuluh <span class="text-danger">*</span></label>
              <select name="penyuluh_id" class="form-select" required id="penyuluhSelect">
                <option value="">-- Pilih Penyuluh --</option>
                <?php
                $kab_group = '';
                foreach($penyuluh_rows as $p):
                  if($p['nama_kabupaten'] !== $kab_group):
                    if($kab_group) echo '</optgroup>';
                    echo '<optgroup label="'.h($p['nama_kabupaten']).'">';
                    $kab_group = $p['nama_kabupaten'];
                  endif;
                ?>
                  <option value="<?=$p['id']?>"><?=h($p['nama_penyuluh'])?></option>
                <?php endforeach; if($kab_group) echo '</optgroup>'; ?>
              </select>
            </div>

            <div class="col-12">
              <label class="form-label">Jenis Produk <small class="text-muted">(opsional - kosongkan untuk semua produk)</small></label>
              <select name="jenis_produk_id" class="form-select" id="produkSelect">
                <option value="">-- Semua Produk --</option>
                <?php
                $kat_group = '';
                $produk_list->data_seek(0);
                while($pr=$produk_list->fetch_assoc()):
                  $kat = $pr['nama_kategori'] ?: 'Lainnya';
                  if($kat !== $kat_group):
                    if($kat_group) echo '</optgroup>';
                    echo '<optgroup label="'.htmlspecialchars($kat).'">';
                    $kat_group = $kat;
                  endif;
                ?>
                  <option value="<?=$pr['id']?>"><?=htmlspecialchars($pr['nama_produk'])?></option>
                <?php endwhile; if($kat_group) echo '</optgroup>'; ?>
              </select>
            </div>

            <div class="col-md-6">
              <label class="form-label">Target NTE (Rp)</label>
              <div class="input-group">
                <span class="input-group-text">Rp</span>
                <input type="text" name="target_nte" class="form-control" id="targetInput" placeholder="0" oninput="formatRupiah(this)">
              </div>
              <div id="targetReadable" class="mt-1 text-success fw-semibold" style="font-size:12px;"></div>
              <small class="text-muted" style="font-size:11px;">Kosongkan atau 0 jika hanya target produksi.</small>
            </div>

            <div class="col-md-6">
              <label class="form-label">Target Jumlah Produksi</label>
              <div class="input-group">
                <input type="text" name="target_jumlah_produksi" class="form-control" id="targetJumlahInput" placeholder="0" inputmode="decimal">
                <select name="satuan_produksi" class="form-select" style="max-width:110px;" id="satuanProduksi">
                  <option value="">Satuan</option>
                  <option value="kg">kg</option>
                  <option value="ton">ton</option>
                  <option value="m3">m3</option>
                  <option value="batang">batang</option>
                  <option value="liter">liter</option>
                  <option value="ekor">ekor</option>
                  <option value="ikat">ikat</option>
                  <option value="buah">buah</option>
                </select>
              </div>
              <small class="text-muted" style="font-size:11px;">Isi bersama satuan jika memakai target volume.</small>
            </div>

            <div class="col-12">
              <label class="form-label">Keterangan</label>
              <textarea name="keterangan" class="form-control" rows="2" placeholder="Catatan tambahan (opsional)..."></textarea>
            </div>
          </div>
          <div class="alert alert-warning mt-3 mb-0 py-2 px-3" style="font-size:12px;">
            <i class="bi bi-info-circle me-1"></i> Minimal salah satu: nilai Rp atau jumlah produksi, harus lebih dari 0.
          </div>
        </div>
        <div class="modal-footer border-0 pt-0">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">
            <span class="material-symbols-outlined" style="font-size:18px;">save</span>
            Simpan Target
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php
$extraJS = <<<JS
<script>
function formatRupiah(el) {
  let raw = el.value.replace(/\D/g,'');
  el.value = raw.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
  const num = parseInt(raw)||0;
  const readable = document.getElementById('targetReadable');
  if(num>0) readable.textContent='= Rp '+num.toLocaleString('id-ID', { maximumFractionDigits: 2 });
  else readable.textContent='';
}
function fillTargetFormFromButton(btn) {
  const form = document.getElementById('targetForm');
  if (!form) return;
  document.getElementById('targetModalLabel').textContent = 'Edit Target';
  const setValue = (selector, value) => {
    const el = form.querySelector(selector);
    if (el) el.value = value || '';
  };
  setValue('[name="tahun"]', btn.dataset.editTahun);
  setValue('[name="penyuluh_id"]', btn.dataset.editPenyuluh);
  setValue('[name="jenis_produk_id"]', btn.dataset.editProduk);
  setValue('[name="target_nte"]', btn.dataset.editNte);
  setValue('[name="target_jumlah_produksi"]', btn.dataset.editJumlah);
  const satuan = form.querySelector('[name="satuan_produksi"]');
  if (satuan) {
    const value = btn.dataset.editSatuan || '';
    if (value && !Array.from(satuan.options).some(opt => opt.value === value)) {
      satuan.add(new Option(value, value));
    }
    satuan.value = value;
  }
  setValue('[name="keterangan"]', btn.dataset.editKeterangan);
  formatRupiah(document.getElementById('targetInput'));
  const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('targetModal'));
  modal.show();
}
function resetTargetForm() {
  const form = document.getElementById('targetForm');
  if (!form) return;
  form.reset();
  document.getElementById('targetModalLabel').textContent = 'Tambah Target';
  const readable = document.getElementById('targetReadable');
  if (readable) readable.textContent = '';
}
</script>
JS;
require_once 'footer.php';
?>



