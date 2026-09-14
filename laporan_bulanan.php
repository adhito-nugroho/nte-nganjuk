<?php
require_once 'config.php';
$pageTitle = 'Capaian Realisasi per Bulan';
$db = getDB();

$tahun_filter = isset($_GET['tahun']) ? (int) $_GET['tahun'] : (int) date('Y');
$kab_filter = isset($_GET['kab_id']) ? (int) $_GET['kab_id'] : 0;

$kabupaten_list = $db->query("SELECT id, nama_kabupaten FROM kabupaten ORDER BY nama_kabupaten");
$tahun_list = $db->query("SELECT DISTINCT tahun FROM data_nte ORDER BY tahun DESC");
$tahun_rows = $tahun_list ? $tahun_list->fetch_all(MYSQLI_ASSOC) : [];
if (!$tahun_rows) {
    $tahun_rows = [['tahun' => $tahun_filter]];
}

$kab_where_d = $kab_filter ? "AND d.kabupaten_id=$kab_filter" : "";
$kab_where_t = $kab_filter ? "AND p.kabupaten_id=$kab_filter" : "";

// Realisasi per bulan
$bulan_q = $db->query("
  SELECT d.bulan,
         COUNT(d.id) AS jml_transaksi,
         COALESCE(SUM(d.nte_kth), 0) AS realisasi,
         COALESCE(SUM(d.jumlah_penjualan), 0) AS volume
  FROM data_nte d
  WHERE d.tahun=$tahun_filter $kab_where_d
  GROUP BY d.bulan
");
$bulan_agg = [];
if ($bulan_q) {
    while ($r = $bulan_q->fetch_assoc()) {
        $bulan_agg[(int) $r['bulan']] = $r;
    }
}

// Target tahunan (difilter kabupaten via penyuluh)
$total_target = (float) $db->query("
  SELECT COALESCE(SUM(t.target_nte), 0)
  FROM target_nte t
  JOIN penyuluh p ON t.penyuluh_id = p.id
  WHERE t.tahun=$tahun_filter $kab_where_t
")->fetch_row()[0];
$target_bulanan = $total_target > 0 ? $total_target / 12 : 0;

// Susun 12 baris bulan + kumulatif
$BN = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$rows = [];
$kumulatif = 0.0;
$grand_realisasi = 0.0;
$grand_trx = 0;
$bulan_terbaik = ['bulan' => 0, 'nilai' => 0.0];
for ($b = 1; $b <= 12; $b++) {
    $a = $bulan_agg[$b] ?? ['jml_transaksi' => 0, 'realisasi' => 0.0, 'volume' => 0.0];
    $real = (float) $a['realisasi'];
    $kumulatif += $real;
    $kum_target = $target_bulanan * $b;
    $pct = $kum_target > 0 ? $kumulatif / $kum_target * 100 : null;
    $rows[] = [
        'bulan' => $b,
        'trx' => (int) $a['jml_transaksi'],
        'realisasi' => $real,
        'volume' => (float) $a['volume'],
        'target_bln' => $target_bulanan,
        'kum_realisasi' => $kumulatif,
        'kum_target' => $kum_target,
        'pct' => $pct,
    ];
    $grand_realisasi += $real;
    $grand_trx += (int) $a['jml_transaksi'];
    if ($real > $bulan_terbaik['nilai']) {
        $bulan_terbaik = ['bulan' => $b, 'nilai' => $real];
    }
}
$pct_tahun = $total_target > 0 ? $grand_realisasi / $total_target * 100 : null;

$chart_real = json_encode(array_map(fn($r) => $r['realisasi'], $rows));
$chart_kum_real = json_encode(array_map(fn($r) => $r['kum_realisasi'], $rows));
$chart_kum_target = json_encode(array_map(fn($r) => $r['kum_target'], $rows));

require_once 'header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
  <div>
    <h2 class="page-title" style="font-size:20px;margin-bottom:2px;">Capaian Realisasi per Bulan</h2>
    <p class="text-muted mb-0" style="font-size:12.5px;">Realisasi bulanan vs target linear (target tahunan &divide; 12) &mdash; <?=$tahun_filter?><?=$kab_filter ? ' &bull; ' . h($db->query("SELECT nama_kabupaten FROM kabupaten WHERE id=$kab_filter")->fetch_row()[0] ?? '') : ''?></p>
  </div>
</div>

<!-- Filter Bar -->
<div class="card mb-4">
  <div class="card-body p-3">
    <form method="GET" class="row g-3 align-items-end" data-disable-on-submit>
      <div class="col-sm-6 col-md-3">
        <label class="form-label" style="font-size:12px;">Tahun</label>
        <select name="tahun" class="form-select form-select-sm">
          <?php foreach($tahun_rows as $ty): ?>
          <option value="<?=$ty['tahun']?>" <?=$ty['tahun']==$tahun_filter?'selected':''?>><?=$ty['tahun']?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-sm-6 col-md-5">
        <label class="form-label" style="font-size:12px;">Kabupaten</label>
        <select name="kab_id" class="form-select form-select-sm">
          <option value="">Semua Kabupaten</option>
          <?php while($k=$kabupaten_list->fetch_assoc()): ?>
          <option value="<?=$k['id']?>" <?=$k['id']==$kab_filter?'selected':''?>><?=h($k['nama_kabupaten'])?></option>
          <?php endwhile; ?>
        </select>
      </div>
      <div class="col-sm-12 col-md-4 d-flex gap-2">
        <button type="submit" class="btn btn-primary btn-sm flex-fill justify-content-center">
          <span class="material-symbols-outlined" style="font-size:18px;">search</span>
          Filter
        </button>
        <a href="laporan_bulanan.php?tahun=<?=$tahun_filter?>" class="btn btn-outline-secondary btn-sm">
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
          <div class="text-muted" style="font-size:12px;font-weight:500;">Total Realisasi <?=$tahun_filter?></div>
          <div class="tabular-nums" style="font-size:18px;font-weight:700;color:var(--md-sys-color-primary);"><?=rupiah($grand_realisasi)?></div>
        </div>
        <div class="stat-icon-wrap primary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-primary-container);color:var(--md-sys-color-on-primary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">payments</span>
        </div>
      </div>
      <small class="text-muted mt-2 d-block tabular-nums" style="font-size:11.5px;"><?=number_format($grand_trx, 0, ',', '.')?> transaksi</small>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Target Tahunan</div>
          <div class="tabular-nums" style="font-size:18px;font-weight:700;color:var(--md-sys-color-secondary);"><?=rupiah($total_target)?></div>
        </div>
        <div class="stat-icon-wrap secondary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-secondary-container);color:var(--md-sys-color-on-secondary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">ads_click</span>
        </div>
      </div>
      <small class="text-muted mt-2 d-block tabular-nums" style="font-size:11.5px;">Target/bulan: <?=rupiah($target_bulanan)?></small>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Capaian Tahun Berjalan</div>
          <div class="tabular-nums" style="font-size:22px;font-weight:700;color:var(--md-sys-color-tertiary);"><?=$pct_tahun === null ? '&mdash;' : persen_tanpa_pembulatan($pct_tahun, 1)?></div>
        </div>
        <div class="stat-icon-wrap tertiary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-tertiary-container);color:var(--md-sys-color-on-tertiary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">trending_up</span>
        </div>
      </div>
      <small class="text-muted mt-2 d-block" style="font-size:11.5px;">Realisasi &divide; target tahunan</small>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Bulan Terbaik</div>
          <div class="tabular-nums" style="font-size:20px;font-weight:700;color:var(--md-sys-color-on-surface);"><?= $bulan_terbaik['bulan'] ? $BN[$bulan_terbaik['bulan']] : '&mdash;' ?></div>
        </div>
        <div class="stat-icon-wrap" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-surface-container-high);color:var(--md-sys-color-on-surface);">
          <span class="material-symbols-outlined" style="font-size:22px;">emoji_events</span>
        </div>
      </div>
      <small class="text-muted mt-2 d-block tabular-nums" style="font-size:11.5px;"><?=rupiah($bulan_terbaik['nilai'])?></small>
    </div>
  </div>
</div>

<!-- Chart -->
<div class="card mb-4">
  <div class="card-header d-flex align-items-center gap-2">
    <span class="material-symbols-outlined text-primary">show_chart</span>
    <span class="fw-semibold">Tren Bulanan vs Target Kumulatif - <?=$tahun_filter?></span>
  </div>
  <div class="card-body">
    <div style="height:260px;position:relative;">
      <canvas id="chartBulanan"></canvas>
    </div>
  </div>
</div>

<!-- Table -->
<div class="card mb-4">
  <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div class="d-flex align-items-center gap-2">
      <span class="material-symbols-outlined text-primary">calendar_month</span>
      <span class="fw-semibold">Rincian Capaian per Bulan</span>
    </div>
    <span class="badge" style="background:var(--md-sys-color-surface-container);color:var(--md-sys-color-on-surface);border:1px solid var(--md-sys-color-outline-variant);">
      Target linear: tahunan &divide; 12
    </span>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover mb-0" style="font-size:13px;">
        <thead>
          <tr>
            <th style="width:110px;">Bulan</th>
            <th style="text-align:right;">Transaksi</th>
            <th style="text-align:right;">Realisasi</th>
            <th style="text-align:right;">Target Bulan</th>
            <th style="text-align:right;">Kum. Realisasi</th>
            <th style="text-align:right;">Kum. Target</th>
            <th style="text-align:center;width:110px;">Capaian Kum.</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach($rows as $r):
            $pct = $r['pct'];
            $bc = match(true) {
                $pct === null => '',
                $pct >= 100 => 'badge-success',
                $pct >= 75 => 'badge-primary',
                $pct >= 50 => 'badge-warning',
                default => 'badge-danger'
            };
          ?>
          <tr>
            <td class="fw-semibold"><?=$BN[$r['bulan']]?></td>
            <td style="text-align:right;" class="tabular-nums text-muted"><?=number_format($r['trx'], 0, ',', '.')?></td>
            <td style="text-align:right;" class="tabular-nums fw-semibold" style="color:var(--md-sys-color-primary);"><?=rupiah($r['realisasi'])?></td>
            <td style="text-align:right;" class="tabular-nums text-muted"><?= $total_target > 0 ? rupiah($r['target_bln']) : '&mdash;' ?></td>
            <td style="text-align:right;" class="tabular-nums"><?=rupiah($r['kum_realisasi'])?></td>
            <td style="text-align:right;" class="tabular-nums text-muted"><?= $total_target > 0 ? rupiah($r['kum_target']) : '&mdash;' ?></td>
            <td style="text-align:center;">
              <?php if ($pct !== null): ?>
                <span class="badge <?=$bc?> tabular-nums"><?=persen_tanpa_pembulatan($pct, 1)?></span>
              <?php else: ?>
                <span class="text-muted">&mdash;</span>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr style="font-weight:700;background:var(--md-sys-color-surface-container);">
            <td>Total <?=$tahun_filter?></td>
            <td style="text-align:right;" class="tabular-nums"><?=number_format($grand_trx, 0, ',', '.')?></td>
            <td style="text-align:right;" class="tabular-nums"><?=rupiah($grand_realisasi)?></td>
            <td style="text-align:right;" class="tabular-nums"><?=rupiah($total_target)?></td>
            <td colspan="2"></td>
            <td style="text-align:center;" class="tabular-nums"><?=$pct_tahun === null ? '&mdash;' : persen_tanpa_pembulatan($pct_tahun, 1)?></td>
          </tr>
        </tfoot>
      </table>
    </div>
  </div>
</div>

<?php
$extraJS = <<<JS
<script>
new Chart(document.getElementById('chartBulanan'), {
  data: {
    labels: ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agt','Sep','Okt','Nov','Des'],
    datasets: [
      {
        type: 'bar',
        label: 'Realisasi per Bulan',
        data: {$chart_real},
        backgroundColor: 'rgba(57, 73, 171, 0.2)',
        borderColor: '#3949AB',
        borderWidth: 2,
        borderRadius: 6,
        yAxisID: 'y'
      },
      {
        type: 'line',
        label: 'Kumulatif Realisasi',
        data: {$chart_kum_real},
        borderColor: '#146C5C',
        backgroundColor: '#146C5C',
        borderWidth: 2,
        tension: 0.25,
        pointRadius: 3,
        yAxisID: 'y1'
      },
      {
        type: 'line',
        label: 'Kumulatif Target',
        data: {$chart_kum_target},
        borderColor: '#B4780A',
        borderDash: [6, 4],
        borderWidth: 2,
        tension: 0,
        pointRadius: 0,
        yAxisID: 'y1'
      }
    ]
  },
  options: {
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: 'index', intersect: false },
    plugins: {
      legend: { position: 'bottom', labels: { font: { size: 11 }, boxWidth: 14 } },
      tooltip: { callbacks: { label: c => ' ' + c.dataset.label + ': Rp ' + (Number(c.raw)||0).toLocaleString('id-ID') } }
    },
    scales: {
      y: { position: 'left', ticks: { callback: v => 'Rp ' + Number(v).toLocaleString('id-ID'), font: { family: 'Roboto Mono', size: 10 } } },
      y1: { position: 'right', grid: { display: false }, ticks: { callback: v => 'Rp ' + Number(v).toLocaleString('id-ID'), font: { family: 'Roboto Mono', size: 10 } } },
      x: { grid: { display: false }, ticks: { font: { size: 11 } } }
    }
  }
});
</script>
JS;
require_once 'footer.php';
?>
