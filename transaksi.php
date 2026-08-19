<?php
require_once 'config.php';
$pageTitle = 'Detail Transaksi';
$db = getDB();

$msg = ''; $msgType = '';

// ── Handle hapus satu baris transaksi ──────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_transaksi') {
    $del_id = (int)($_POST['transaksi_id'] ?? 0);
    if ($del_id > 0) {
        $stmt = $db->prepare('DELETE FROM data_nte WHERE id = ? LIMIT 1');
        $stmt->bind_param('i', $del_id);
        $stmt->execute();
        if ($stmt->affected_rows > 0) {
            $msg = 'Transaksi berhasil dihapus.'; $msgType = 'success';
        } else {
            $msg = 'Data tidak ditemukan.'; $msgType = 'warning';
        }
        $stmt->close();
    }
}

$kab_filter = isset($_GET['kab_id']) ? (int)$_GET['kab_id'] : 0;
$penyuluh_filter = isset($_GET['penyuluh_id']) ? (int)$_GET['penyuluh_id'] : 0;
$produk_filter = isset($_GET['produk_id']) ? (int)$_GET['produk_id'] : 0;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 25;
$offset = ($page - 1) * $perPage;


$kabupaten_list = $db->query("SELECT id, nama_kabupaten FROM kabupaten ORDER BY nama_kabupaten");
$penyuluh_list = $db->query("SELECT id, nama_penyuluh FROM penyuluh WHERE aktif=1 ORDER BY nama_penyuluh");
$produk_list = $db->query("SELECT id, nama_produk FROM jenis_produk ORDER BY nama_produk");

$where = "WHERE 1=1";
if ($kab_filter) $where .= " AND d.kabupaten_id=$kab_filter";
if ($penyuluh_filter) $where .= " AND d.penyuluh_id=$penyuluh_filter";
if ($produk_filter) $where .= " AND d.jenis_produk_id=$produk_filter";

$agg = $db->query("
    SELECT
        COUNT(*) as total_transaksi,
        COALESCE(SUM(d.nte_kth), 0) as total_nte,
        COALESCE(SUM(d.jumlah_penjualan), 0) as total_penjualan,
        COUNT(DISTINCT d.kabupaten_id) as total_kabupaten,
        COUNT(DISTINCT d.penyuluh_id) as total_penyuluh,
        COUNT(DISTINCT d.jenis_produk_id) as total_produk
    FROM data_nte d
    $where
")->fetch_assoc();

$totalRows = (int)$agg['total_transaksi'];
$totalPages = max(1, (int)ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

$transaksi_rows = $db->query("
    SELECT
        d.id, d.tahun, d.bulan, d.nama_kelompok, d.jumlah_penjualan, d.satuan, d.nte_kth,
        p.nama_penyuluh, k.nama_kabupaten, jp.nama_produk, kp.nama_kategori
    FROM data_nte d
    LEFT JOIN penyuluh p ON d.penyuluh_id = p.id
    LEFT JOIN kabupaten k ON d.kabupaten_id = k.id
    LEFT JOIN jenis_produk jp ON d.jenis_produk_id = jp.id
    LEFT JOIN kategori_produk kp ON d.kategori_id = kp.id
    $where
    ORDER BY d.tahun DESC, d.bulan DESC, d.id DESC
    LIMIT $perPage OFFSET $offset
");

$queryBase = $_GET;
unset($queryBase['page']);
function page_url($targetPage, $queryBase) {
    $query = $queryBase;
    $query['page'] = $targetPage;
    return 'transaksi.php?' . http_build_query($query);
}

$bulan_names = ['','Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agt','Sep','Okt','Nov','Des'];
require_once 'header.php';
?>

<?php if ($msg): ?>
<div class="alert alert-<?=$msgType?> alert-dismissible fade show mb-3" role="alert">
  <i class="bi bi-<?=$msgType==='success'?'check-circle-fill':'exclamation-triangle-fill'?> me-2"></i><?=$msg?>
  <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
  <div>
    <h2 class="page-title" style="font-size:20px;margin-bottom:2px;">Detail Transaksi NTE</h2>
    <p class="text-muted mb-0" style="font-size:12.5px;">Eksplorasi dan pelacakan seluruh rekaman transaksi ekonomi kelompok binaan CDK Wilayah Nganjuk.</p>
  </div>
</div>

<!-- Filter Bar -->
<div class="card mb-4">
  <div class="card-body p-3">
    <form method="GET" class="row g-3 align-items-end" data-disable-on-submit>
      <div class="col-sm-6 col-md-3">
        <label class="form-label" style="font-size:12px;">Kabupaten</label>
        <select name="kab_id" class="form-select form-select-sm">
          <option value="">Semua Kabupaten</option>
          <?php while($k = $kabupaten_list->fetch_assoc()): ?>
            <option value="<?=$k['id']?>" <?=$k['id']==$kab_filter?'selected':''?>><?=htmlspecialchars($k['nama_kabupaten'])?></option>
          <?php endwhile; ?>
        </select>
      </div>
      <div class="col-sm-6 col-md-3">
        <label class="form-label" style="font-size:12px;">Penyuluh</label>
        <select name="penyuluh_id" class="form-select form-select-sm">
          <option value="">Semua Penyuluh</option>
          <?php while($p = $penyuluh_list->fetch_assoc()): ?>
            <option value="<?=$p['id']?>" <?=$p['id']==$penyuluh_filter?'selected':''?>><?=htmlspecialchars($p['nama_penyuluh'])?></option>
          <?php endwhile; ?>
        </select>
      </div>
      <div class="col-sm-6 col-md-3">
        <label class="form-label" style="font-size:12px;">Produk</label>
        <select name="produk_id" class="form-select form-select-sm">
          <option value="">Semua Produk</option>
          <?php while($pr = $produk_list->fetch_assoc()): ?>
            <option value="<?=$pr['id']?>" <?=$pr['id']==$produk_filter?'selected':''?>><?=htmlspecialchars($pr['nama_produk'])?></option>
          <?php endwhile; ?>
        </select>
      </div>
      <div class="col-sm-6 col-md-3 d-flex gap-2">
        <button type="submit" class="btn btn-primary btn-sm flex-fill justify-content-center">
          <span class="material-symbols-outlined" style="font-size:18px;">search</span>
          Filter
        </button>
        <a href="transaksi.php" class="btn btn-outline-secondary btn-sm">
          Reset
        </a>
      </div>
    </form>
  </div>
</div>

<!-- Stat Cards -->
<div class="row g-3 mb-4">
  <div class="col-sm-6 col-xl-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Total Transaksi</div>
          <div class="tabular-nums" style="font-size:22px;font-weight:700;color:var(--md-sys-color-on-surface);"><?=number_format((int)$agg['total_transaksi'], 0, ',', '.')?></div>
        </div>
        <div class="stat-icon-wrap primary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-primary-container);color:var(--md-sys-color-on-primary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">receipt_long</span>
        </div>
      </div>
      <small class="text-muted mt-2 d-block" style="font-size:11.5px;">Baris data sesuai filter</small>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Total Nilai NTE</div>
          <div class="tabular-nums" style="font-size:18px;font-weight:700;color:var(--md-sys-color-primary);"><?=rupiah((float)$agg['total_nte'])?></div>
        </div>
        <div class="stat-icon-wrap primary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-primary-container);color:var(--md-sys-color-on-primary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">payments</span>
        </div>
      </div>
      <small class="text-muted mt-2 d-block" style="font-size:11.5px;">Akumulasi nilai transaksi</small>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Total Volume Penjualan</div>
          <div class="tabular-nums" style="font-size:20px;font-weight:700;color:var(--md-sys-color-tertiary);"><?=number_format((float)$agg['total_penjualan'], 2, ',', '.')?></div>
        </div>
        <div class="stat-icon-wrap tertiary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-tertiary-container);color:var(--md-sys-color-on-tertiary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">inventory</span>
        </div>
      </div>
      <small class="text-muted mt-2 d-block" style="font-size:11.5px;">Akumulasi kuantitas</small>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Penyuluh & Produk</div>
          <div class="tabular-nums" style="font-size:20px;font-weight:700;color:var(--md-sys-color-secondary);"><?=$agg['total_penyuluh']?> <span class="text-muted" style="font-size:13px;font-weight:400;">Penyuluh / <?=$agg['total_produk']?> Produk</span></div>
        </div>
        <div class="stat-icon-wrap secondary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-secondary-container);color:var(--md-sys-color-on-secondary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">category</span>
        </div>
      </div>
      <small class="text-muted mt-2 d-block" style="font-size:11.5px;"><?=$agg['total_kabupaten']?> Kabupaten aktif</small>
    </div>
  </div>
</div>

<!-- Table Card -->
<div class="card mb-4">
  <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div class="d-flex align-items-center gap-2">
      <span class="material-symbols-outlined text-primary">table_chart</span>
      <span class="fw-semibold">Data Transaksi NTE</span>
    </div>
    <span class="badge" style="background:var(--md-sys-color-surface-container);color:var(--md-sys-color-on-surface);border:1px solid var(--md-sys-color-outline-variant);">
      Halaman <?=$page?> dari <?=$totalPages?> (Total <?=$totalRows?> data)
    </span>
  </div>
  <div class="card-body p-0">
    <?php if ($transaksi_rows->num_rows == 0): ?>
      <div class="text-center py-5 px-3">
        <span class="material-symbols-outlined text-muted" style="font-size:48px;">receipt_long</span>
        <div class="fw-semibold text-muted mt-2" style="font-size:14px;">Tidak ada data transaksi untuk filter ini</div>
        <p class="text-muted" style="font-size:12px;">Coba ubah kombinasi filter kabupaten, penyuluh, atau produk.</p>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead>
            <tr>
              <th style="width:40px;">#</th>
              <th>Periode</th>
              <th>Kabupaten</th>
              <th>Penyuluh</th>
              <th>Kelompok KTH</th>
              <th>Kategori</th>
              <th>Komoditas</th>
              <th style="text-align:right;">Jumlah</th>
              <th style="text-align:right;">Nilai Transaksi</th>
              <th style="width:50px;text-align:center;">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php $i = $offset + 1; while($tr = $transaksi_rows->fetch_assoc()):
              $bln_label = $bulan_names[(int)$tr['bulan']] ?? '-';
            ?>
            <tr>
              <td class="text-muted tabular-nums"><?=$i++?></td>
              <td class="tabular-nums" style="font-size:12px;white-space:nowrap;">
                <?=$tr['tahun']?>-<?=str_pad((string)$tr['bulan'], 2, '0', STR_PAD_LEFT)?> (<?=$bln_label?>)
              </td>
              <td><span class="badge bg-light text-dark border"><?=h($tr['nama_kabupaten'] ?? '-')?></span></td>
              <td class="fw-semibold"><?=h($tr['nama_penyuluh'] ?? '-')?></td>
              <td style="font-size:12.5px;"><?=h($tr['nama_kelompok'] ?: '-')?></td>
              <td style="font-size:12px;color:var(--md-sys-color-on-surface-variant);"><?=h($tr['nama_kategori'] ?: '-')?></td>
              <td style="font-size:12.5px;"><?=h($tr['nama_produk'] ?: '-')?></td>
              <td style="text-align:right;" class="tabular-nums text-muted">
                <?=format_tanpa_pembulatan((float)$tr['jumlah_penjualan'], 2)?> <?=h($tr['satuan'] ?: '')?>
              </td>
              <td style="text-align:right;" class="tabular-nums fw-semibold" style="color:var(--md-sys-color-primary);">
                <?=rupiah((float)$tr['nte_kth'])?>
              </td>
              <td style="text-align:center;">
                <button type="button"
                  class="btn btn-sm btn-outline-danger p-1"
                  title="Hapus transaksi ini"
                  onclick="confirmDeleteTrx(
                    <?=(int)$tr['id']?>,
                    '<?=addslashes(h($tr['nama_penyuluh'] ?? '-'))?>',
                    '<?=addslashes(h($tr['nama_kelompok'] ?: '-'))?>',
                    '<?=$tr['tahun']?>-<?=$bln_label?>',
                    '<?=addslashes(rupiah((float)$tr['nte_kth']))?>')"
                >
                  <span class="material-symbols-outlined" style="font-size:15px;">delete</span>
                </button>
              </td>
            </tr>
            <?php endwhile; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
  <?php if ($totalPages > 1): ?>
  <div class="card-footer d-flex justify-content-between align-items-center">
    <small class="text-muted">Menampilkan <?=min($totalRows, $offset + 1)?> &ndash; <?=min($totalRows, $offset + $perPage)?> dari <?=$totalRows?> data</small>
    <nav>
      <ul class="pagination pagination-sm mb-0">
        <li class="page-item <?=$page<=1?'disabled':''?>">
          <a class="page-link" href="<?=$page<=1?'#':page_url($page-1, $queryBase)?>">Sebelumnya</a>
        </li>
        <?php
          $start = max(1, $page - 2);
          $end = min($totalPages, $page + 2);
          for ($p = $start; $p <= $end; $p++):
        ?>
          <li class="page-item <?=$p==$page?'active':''?>">
            <a class="page-link" href="<?=page_url($p, $queryBase)?>"><?=$p?></a>
          </li>
        <?php endfor; ?>
        <li class="page-item <?=$page>=$totalPages?'disabled':''?>">
          <a class="page-link" href="<?=$page>=$totalPages?'#':page_url($page+1, $queryBase)?>">Berikutnya</a>
        </li>
      </ul>
    </nav>
  </div>
  <?php endif; ?>
</div>

<!-- Modal Konfirmasi Hapus Transaksi -->
<div class="modal fade" id="modalHapusTrx" tabindex="-1" aria-labelledby="modalHapusTrxLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold text-danger" id="modalHapusTrxLabel">
            <i class="bi bi-trash3-fill me-2"></i>Hapus Transaksi
          </h5>
          <p class="text-muted mb-0" style="font-size:12px;">Tindakan ini tidak dapat dibatalkan.</p>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body pt-3">
        <div style="background:var(--md-sys-color-error-container);border-radius:10px;padding:12px 14px;font-size:13px;color:var(--md-sys-color-on-error-container);">
          <div class="mb-1"><strong>Penyuluh:</strong> <span id="delTrxPenyuluh"></span></div>
          <div class="mb-1"><strong>Kelompok:</strong> <span id="delTrxKelompok"></span></div>
          <div class="mb-1"><strong>Periode:</strong> <span id="delTrxPeriode"></span></div>
          <div><strong>Nilai NTE:</strong> <span id="delTrxNilai"></span></div>
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <form method="POST" id="formHapusTrx" class="m-0">
          <input type="hidden" name="action" value="delete_transaksi">
          <input type="hidden" name="transaksi_id" id="delTrxId">
          <button type="submit" class="btn btn-danger">
            <i class="bi bi-trash3-fill me-1"></i>Ya, Hapus
          </button>
        </form>
      </div>
    </div>
  </div>
</div>

<?php
$extraJS = <<<JS
<script>
function confirmDeleteTrx(id, penyuluh, kelompok, periode, nilai) {
  document.getElementById('delTrxId').value      = id;
  document.getElementById('delTrxPenyuluh').textContent = penyuluh;
  document.getElementById('delTrxKelompok').textContent = kelompok;
  document.getElementById('delTrxPeriode').textContent  = periode;
  document.getElementById('delTrxNilai').textContent    = nilai;
  // Preserve current filter params in form action
  document.getElementById('formHapusTrx').action = window.location.href.split('?')[0]
    + '?' + window.location.search.replace(/^\?/,'');
  new bootstrap.Modal(document.getElementById('modalHapusTrx')).show();
}
</script>
JS;
require_once 'footer.php';
?>
