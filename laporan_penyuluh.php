<?php
require_once 'config.php';
$pageTitle = 'Status Penyuluh';
$db = getDB();

$tahun_filter = isset($_GET['tahun']) ? (int) $_GET['tahun'] : (int) date('Y');
$kab_filter = isset($_GET['kab_id']) ? (int)$_GET['kab_id'] : 0;
$status_filter = $_GET['status'] ?? 'semua';

$y_now = (int) date('Y');
$m_now = (int) date('n');
if ($tahun_filter < $y_now) {
    $bulan_akhir_monitor = 12;
} elseif ($tahun_filter === $y_now) {
    $bulan_akhir_monitor = $m_now;
} else {
    $bulan_akhir_monitor = 0;
}

$months_sql = '(SELECT 1 AS bln UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5 UNION SELECT 6
  UNION SELECT 7 UNION SELECT 8 UNION SELECT 9 UNION SELECT 10 UNION SELECT 11 UNION SELECT 12)';

$bulan_labels = ['','Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agt','Sep','Okt','Nov','Des'];
$bulan_nama_id = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];

$kabupaten_list = $db->query("SELECT id, nama_kabupaten FROM kabupaten ORDER BY nama_kabupaten");
$tahun_list = $db->query("SELECT DISTINCT tahun FROM data_nte ORDER BY tahun DESC");

$kab_cond = $kab_filter ? "AND k.id=$kab_filter" : "";

$penyuluh_data = $db->query("
  SELECT p.id, p.nama_penyuluh, k.nama_kabupaten, k.id as kab_id,
         COALESCE(d.total_nte, 0) as total_nte,
         COALESCE(d.jumlah_transaksi, 0) as jumlah_transaksi,
         COALESCE(d.bulan_input, '') as bulan_input,
         COALESCE(t.total_target, 0) as total_target,
         COALESCE(gap.bulan_belum, '') as bulan_belum,
         CASE
           WHEN $bulan_akhir_monitor < 1 THEN 'sudah'
           WHEN gap.penyuluh_id IS NULL THEN 'sudah'
           ELSE 'belum'
         END as status
  FROM penyuluh p
  JOIN kabupaten k ON p.kabupaten_id=k.id
  LEFT JOIN (
    SELECT penyuluh_id, SUM(nte_kth) as total_nte, COUNT(*) as jumlah_transaksi,
           GROUP_CONCAT(DISTINCT bulan ORDER BY bulan) as bulan_input
    FROM data_nte WHERE tahun=$tahun_filter
    GROUP BY penyuluh_id
  ) d ON d.penyuluh_id=p.id
  LEFT JOIN (
    SELECT penyuluh_id, SUM(target_nte) as total_target
    FROM target_nte WHERE tahun=$tahun_filter
    GROUP BY penyuluh_id
  ) t ON t.penyuluh_id=p.id
  LEFT JOIN (
    SELECT p2.id AS penyuluh_id, GROUP_CONCAT(mo.bln ORDER BY mo.bln) AS bulan_belum
    FROM penyuluh p2
    CROSS JOIN $months_sql mo
    WHERE p2.aktif=1
      AND mo.bln <= $bulan_akhir_monitor
      AND NOT EXISTS (
        SELECT 1 FROM data_nte d2
        WHERE d2.penyuluh_id = p2.id AND CAST(d2.tahun AS UNSIGNED) = $tahun_filter
          AND CAST(d2.bulan AS UNSIGNED) = mo.bln
      )
    GROUP BY p2.id
  ) gap ON gap.penyuluh_id = p.id
  WHERE p.aktif=1 $kab_cond
  " . ($status_filter=='sudah' ? "HAVING status='sudah'" : ($status_filter=='belum' ? "HAVING status='belum'" : "")) . "
  ORDER BY k.nama_kabupaten, status DESC, total_nte DESC
");

$rows_all = $penyuluh_data->fetch_all(MYSQLI_ASSOC);

// Rincian realisasi & target per produk per penyuluh (baris detail saat expand)
$detail_per_penyuluh = [];
$pids = array_map('intval', array_column($rows_all, 'id'));
if (!empty($pids)) {
    $in = implode(',', $pids);

    $qReal = $db->query("
      SELECT d.penyuluh_id,
        d.jenis_produk_id,
        COALESCE(MAX(jp.nama_produk), MAX(kp.nama_kategori), '&mdash;') AS nama_produk,
        MAX(kp.nama_kategori) AS nama_kategori,
        SUM(d.nte_kth) AS total_nte,
        COUNT(*) AS jumlah_transaksi
      FROM data_nte d
      LEFT JOIN jenis_produk jp ON d.jenis_produk_id = jp.id
      LEFT JOIN kategori_produk kp ON COALESCE(jp.kategori_id, d.kategori_id) = kp.id
      WHERE CAST(d.tahun AS UNSIGNED) = $tahun_filter AND d.penyuluh_id IN ($in)
      GROUP BY d.penyuluh_id, d.jenis_produk_id, d.kategori_id
    ");

    $qTgt = $db->query("
      SELECT t.id AS target_row_id, t.penyuluh_id, t.jenis_produk_id, t.target_nte,
        COALESCE(jp.nama_produk, 'Semua produk') AS nama_produk
      FROM target_nte t
      LEFT JOIN jenis_produk jp ON t.jenis_produk_id = jp.id
      WHERE t.tahun = $tahun_filter AND t.penyuluh_id IN ($in)
    ");

    $real_rows = [];
    if ($qReal) {
        while ($r = $qReal->fetch_assoc()) {
            $pid = (int) $r['penyuluh_id'];
            if (!isset($real_rows[$pid])) {
                $real_rows[$pid] = [];
            }
            $real_rows[$pid][] = $r;
        }
    }

    $tgt_rows = [];
    if ($qTgt) {
        while ($r = $qTgt->fetch_assoc()) {
            $pid = (int) $r['penyuluh_id'];
            if (!isset($tgt_rows[$pid])) {
                $tgt_rows[$pid] = [];
            }
            $tgt_rows[$pid][] = $r;
        }
    }

    foreach ($pids as $pid) {
        $merged = [];
        foreach ($real_rows[$pid] ?? [] as $r) {
            $jid = $r['jenis_produk_id'];
            if ($jid !== null && $jid !== '') {
                $key = 'jp' . (int) $jid;
            } else {
                $key = 'njp_' . md5($pid . '|' . ($r['nama_produk'] ?? '') . '|' . (string) ($r['nama_kategori'] ?? ''));
            }
            $merged[$key] = [
                'nama_produk' => $r['nama_produk'],
                'nama_kategori' => $r['nama_kategori'],
                'total_nte' => (float) $r['total_nte'],
                'jumlah_transaksi' => (int) $r['jumlah_transaksi'],
                'target_nte' => 0.0,
            ];
        }
        foreach ($tgt_rows[$pid] ?? [] as $t) {
            $jid = $t['jenis_produk_id'];
            if ($jid !== null && $jid !== '') {
                $key = 'jp' . (int) $jid;
            } else {
                $key = 'tgt' . (int) $t['target_row_id'];
            }
            $tv = (float) $t['target_nte'];
            if (!isset($merged[$key])) {
                $merged[$key] = [
                    'nama_produk' => $t['nama_produk'],
                    'nama_kategori' => '',
                    'total_nte' => 0.0,
                    'jumlah_transaksi' => 0,
                    'target_nte' => $tv,
                ];
            } else {
                $merged[$key]['target_nte'] = (float) ($merged[$key]['target_nte'] ?? 0) + $tv;
            }
        }
        uasort($merged, function ($a, $b) {
            return strcasecmp($a['nama_produk'] ?? '', $b['nama_produk'] ?? '');
        });
        $detail_per_penyuluh[$pid] = array_values($merged);
    }
}

require_once 'header.php';



?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
  <div>
    <h2 class="page-title" style="font-size:20px;margin-bottom:2px;">Status Pelaporan Penyuluh</h2>
    <p class="text-muted mb-0" style="font-size:12.5px;">Monitoring kepatuhan pelaporan bulanan dan capaian NTE per penyuluh CDK Wilayah Nganjuk.</p>
  </div>
</div>

<!-- Filter Bar -->
<div class="card mb-4">
  <div class="card-body p-3">
    <form method="GET" class="row g-3 align-items-end" data-disable-on-submit>
      <div class="col-sm-6 col-md-2">
        <label class="form-label" style="font-size:12px;">Tahun</label>
        <select name="tahun" class="form-select form-select-sm">
          <?php while($ty=$tahun_list->fetch_assoc()): ?>
          <option value="<?=$ty['tahun']?>" <?=$ty['tahun']==$tahun_filter?'selected':''?>><?=$ty['tahun']?></option>
          <?php endwhile; ?>
        </select>
      </div>
      <div class="col-sm-6 col-md-3">
        <label class="form-label" style="font-size:12px;">Kabupaten</label>
        <select name="kab_id" class="form-select form-select-sm">
          <option value="">Semua Kabupaten</option>
          <?php $kabupaten_list->data_seek(0); while($k=$kabupaten_list->fetch_assoc()): ?>
          <option value="<?=$k['id']?>" <?=$k['id']==$kab_filter?'selected':''?>><?=$k['nama_kabupaten']?></option>
          <?php endwhile; ?>
        </select>
      </div>
      <div class="col-sm-6 col-md-3">
        <label class="form-label" style="font-size:12px;">Status Pelaporan</label>
        <select name="status" class="form-select form-select-sm">
          <option value="semua" <?=$status_filter=='semua'?'selected':''?>>Semua Penyuluh</option>
          <option value="sudah" <?=$status_filter=='sudah'?'selected':''?>>Sudah Lengkap</option>
          <option value="belum" <?=$status_filter=='belum'?'selected':''?>>Belum Lengkap</option>
        </select>
      </div>
      <div class="col-sm-6 col-md-4 d-flex gap-2">
        <button type="submit" class="btn btn-primary btn-sm flex-fill justify-content-center">
          <span class="material-symbols-outlined" style="font-size:18px;">search</span>
          Filter
        </button>
        <a href="laporan_penyuluh.php?tahun=<?=$tahun_filter?>" class="btn btn-outline-secondary btn-sm">
          Reset
        </a>
      </div>
    </form>
  </div>
</div>

<!-- Summary stat cards -->
<?php
$total_all = count($rows_all);
$sudah_all = count(array_filter($rows_all, fn($r)=>$r['status']=='sudah'));
$belum_all = $total_all - $sudah_all;
$total_nte_all = array_sum(array_column($rows_all, 'total_nte'));
?>
<div class="row g-3 mb-4">
  <div class="col-sm-6 col-lg-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Total Penyuluh</div>
          <div class="tabular-nums" style="font-size:22px;font-weight:700;color:var(--md-sys-color-on-surface);"><?=$total_all?></div>
        </div>
        <div class="stat-icon-wrap primary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-primary-container);color:var(--md-sys-color-on-primary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">group</span>
        </div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-lg-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Sudah Input Lengkap</div>
          <div class="tabular-nums" style="font-size:22px;font-weight:700;color:var(--md-sys-color-tertiary);"><?=$sudah_all?></div>
        </div>
        <div class="stat-icon-wrap tertiary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-tertiary-container);color:var(--md-sys-color-on-tertiary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">check_circle</span>
        </div>
      </div>
      <div class="mt-2">
        <div class="progress" style="height:4px;">
          <div class="progress-bar" style="background:var(--md-sys-color-tertiary);width:<?=$total_all?($sudah_all/$total_all*100):0?>%"></div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-lg-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Belum Lengkap</div>
          <div class="tabular-nums" style="font-size:22px;font-weight:700;color:var(--md-sys-color-error);"><?=$belum_all?></div>
        </div>
        <div class="stat-icon-wrap" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-error-container);color:var(--md-sys-color-on-error-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">pending_actions</span>
        </div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-lg-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Total Realisasi NTE <?=$tahun_filter?></div>
          <div class="tabular-nums" style="font-size:17px;font-weight:700;color:var(--md-sys-color-primary);"><?=rupiah($total_nte_all)?></div>
        </div>
        <div class="stat-icon-wrap secondary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-secondary-container);color:var(--md-sys-color-on-secondary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">payments</span>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Table -->
<div class="card mb-4">
  <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div class="d-flex align-items-center gap-2">
      <span class="material-symbols-outlined text-primary">badge</span>
      <span class="fw-semibold">Detail Status Penyuluh Tahun <?=$tahun_filter?></span>
    </div>
    <span class="badge" style="background:var(--md-sys-color-surface-container);color:var(--md-sys-color-on-surface);border:1px solid var(--md-sys-color-outline-variant);"><?=$total_all?> Penyuluh</span>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead>
          <tr>
            <th style="width:40px;">#</th>
            <th style="min-width:200px;">Nama Penyuluh</th>
            <th>Kabupaten</th>
            <th style="text-align:center;width:110px;">Status</th>
            <th style="min-width:140px;">Bulan Belum Input</th>
            <th style="min-width:140px;">Bulan Sudah Input</th>
            <th style="text-align:right;width:90px;">Transaksi</th>
            <th style="text-align:right;min-width:130px;">Realisasi NTE</th>
            <th style="text-align:right;min-width:130px;">Target NTE</th>
            <th style="text-align:center;width:120px;">Capaian</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach($rows_all as $i=>$p): 
            $pct = $p['total_target']>0 ? ($p['total_nte']/$p['total_target']*100) : null;
            $pid = (int) $p['id'];
            $collapse_id = 'penyuluh-det-' . $pid;
            $detail_rows = $detail_per_penyuluh[$pid] ?? [];
          ?>
          <tr>
            <td class="text-muted tabular-nums"><?=$i+1?></td>
            <td>
              <button type="button" class="penyuluh-name-btn"
                      data-bs-toggle="collapse"
                      data-bs-target="#<?=htmlspecialchars($collapse_id)?>"
                      aria-expanded="false"
                      aria-controls="<?=htmlspecialchars($collapse_id)?>">
                <span class="material-symbols-outlined penyuluh-chevron-icon">expand_more</span>
                <span><?=htmlspecialchars($p['nama_penyuluh'])?></span>
              </button>
            </td>
            <td><span class="badge bg-light text-dark border"><?=h($p['nama_kabupaten'])?></span></td>
            <td style="text-align:center;">
              <?php if($p['status']=='sudah'): ?>
                <span class="badge badge-success">Lengkap</span>
              <?php else: ?>
                <span class="badge badge-danger">Belum</span>
              <?php endif; ?>
            </td>
            <td>
              <?php
              if (!empty($p['bulan_belum'])) {
                  echo '<div class="month-chips-wrap">';
                  foreach (explode(',', $p['bulan_belum']) as $b) {
                      $b = (int) $b;
                      echo '<span class="month-chip month-chip-missing" title="' . htmlspecialchars($bulan_nama_id[$b] ?? (string) $b) . '">'
                          . htmlspecialchars($bulan_labels[$b] ?? (string) $b) . '</span>';
                  }
                  echo '</div>';
              } else {
                  echo '<span class="badge badge-success">Lengkap</span>';
              }
              ?>
            </td>
            <td>
              <?php if($p['bulan_input']): ?>
                <div class="month-chips-wrap">
                <?php foreach(explode(',', $p['bulan_input']) as $b):
                  $b = (int) $b;
                  echo '<span class="month-chip month-chip-done" title="' . htmlspecialchars($bulan_nama_id[$b] ?? (string) $b) . '">' . htmlspecialchars($bulan_labels[$b] ?? (string) $b) . '</span>';
                endforeach; ?>
                </div>
              <?php else: ?>
                <span class="text-muted" style="font-size:12px;">&mdash;</span>
              <?php endif; ?>
            </td>
            <td style="text-align:right;">
              <?php if($p['jumlah_transaksi']>0): ?>
                <span class="badge bg-light text-dark border tabular-nums"><?=number_format((int) $p['jumlah_transaksi'], 0, ',', '.')?> trx</span>
              <?php else: ?>
                <span class="text-muted">0</span>
              <?php endif; ?>
            </td>
            <td style="text-align:right;" class="tabular-nums fw-semibold" style="color:var(--md-sys-color-primary);">
              <?=$p['total_nte']>0?rupiah($p['total_nte']):'&mdash;'?>
            </td>
            <td style="text-align:right;" class="tabular-nums text-muted">
              <?=$p['total_target']>0?rupiah($p['total_target']):'&mdash;'?>
            </td>
            <td style="text-align:center;">
              <?php if($pct!==null): ?>
                <div class="d-flex align-items-center justify-content-center mb-1">
                  <span class="badge <?=$pct>=100?'badge-success':($pct>=50?'badge-primary':'badge-danger')?> tabular-nums"><?=persen_tanpa_pembulatan($pct,2)?></span>
                </div>
                <div class="progress" style="height:4px;">
                  <div class="progress-bar" style="width:<?=min($pct,100)?>%;background:var(--md-sys-color-<?=$pct>=100?'tertiary':($pct>=50?'primary':'error')?>);"></div>
                </div>
              <?php else: ?>
                <span class="text-muted">&mdash;</span>
              <?php endif; ?>
            </td>
          </tr>
          <tr class="p-0">
            <td colspan="10" class="p-0 border-top-0">
              <div class="collapse" id="<?=htmlspecialchars($collapse_id)?>">
                <div class="penyuluh-detail-panel">
                  <div class="fw-semibold mb-2" style="font-size:12.5px;color:var(--md-sys-color-on-surface);">
                    <span class="material-symbols-outlined align-middle me-1" style="font-size:16px;">category</span>
                    Rincian Realisasi &amp; Target Komoditas: <?=htmlspecialchars($p['nama_penyuluh'])?>
                  </div>
                  <?php if (empty($detail_rows)): ?>
                    <p class="text-muted mb-0" style="font-size:12px;">Tidak ada rincian per komoditas tercatat untuk penyuluh ini.</p>
                  <?php else: ?>
                    <div class="table-responsive">
                      <table class="table detail-product-table mb-0">
                        <thead>
                          <tr>
                            <th>Komoditas Produk</th>
                            <th style="text-align:right;width:110px;">Transaksi</th>
                            <th style="text-align:right;min-width:140px;">Realisasi NTE</th>
                            <th style="text-align:right;min-width:140px;">Target NTE</th>
                            <th style="text-align:center;width:120px;">Capaian</th>
                          </tr>
                        </thead>
                        <tbody>
                          <?php foreach ($detail_rows as $dr): 
                            $d_real = (float) $dr['total_nte'];
                            $d_tgt = (float) $dr['target_nte'];
                            $d_pct = $d_tgt > 0 ? ($d_real / $d_tgt * 100) : null;
                            $kat = trim((string) ($dr['nama_kategori'] ?? ''));
                          ?>
                          <tr>
                            <td>
                              <span class="fw-semibold" style="color:var(--md-sys-color-on-surface);"><?=htmlspecialchars($dr['nama_produk'])?></span>
                              <?php if ($kat !== '' && $kat !== $dr['nama_produk']): ?>
                                <div class="text-muted" style="font-size:11px;"><?=htmlspecialchars($kat)?></div>
                              <?php endif; ?>
                            </td>
                            <td style="text-align:right;" class="tabular-nums text-muted">
                              <?= (int) $dr['jumlah_transaksi'] > 0 ? number_format((int) $dr['jumlah_transaksi'], 0, ',', '.') . ' trx' : '&mdash;' ?>
                            </td>
                            <td style="text-align:right;" class="tabular-nums fw-semibold" style="color:var(--md-sys-color-primary);">
                              <?= $d_real > 0 ? rupiah($d_real) : '&mdash;' ?>
                            </td>
                            <td style="text-align:right;" class="tabular-nums text-muted">
                              <?= $d_tgt > 0 ? rupiah($d_tgt) : '&mdash;' ?>
                            </td>
                            <td style="text-align:center;">
                              <?php if ($d_pct !== null): ?>
                                <div class="d-flex align-items-center justify-content-center mb-1">
                                  <span class="badge <?=$d_pct>=100?'badge-success':($d_pct>=50?'badge-primary':'badge-danger')?> tabular-nums"><?=persen_tanpa_pembulatan($d_pct, 2)?></span>
                                </div>
                                <div class="progress" style="height:4px;">
                                  <div class="progress-bar" style="width:<?=min($d_pct, 100)?>%;background:var(--md-sys-color-<?=$d_pct>=100?'tertiary':($d_pct>=50?'primary':'error')?>);"></div>
                                </div>
                              <?php else: ?>
                                <span class="text-muted">&mdash;</span>
                              <?php endif; ?>
                            </td>
                          </tr>
                          <?php endforeach; ?>
                        </tbody>
                      </table>
                    </div>
                  <?php endif; ?>
                </div>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require_once 'footer.php'; ?>



