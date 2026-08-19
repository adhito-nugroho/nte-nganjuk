<?php
require_once 'config.php';
$pageTitle = 'Realisasi per Penyuluh';
$db = getDB();

$tahun_filter = isset($_GET['tahun']) ? (int) $_GET['tahun'] : (int) date('Y');
$kab_filter = isset($_GET['kab_id']) ? (int) $_GET['kab_id'] : 0;

$kabupaten_list = $db->query("SELECT id, nama_kabupaten FROM kabupaten ORDER BY nama_kabupaten");
$tahun_list = $db->query("SELECT DISTINCT tahun FROM data_nte ORDER BY tahun DESC");
$tahun_rows = $tahun_list ? $tahun_list->fetch_all(MYSQLI_ASSOC) : [];
if (!$tahun_rows) {
    $tahun_rows = [['tahun' => $tahun_filter]];
}

$kab_where_p = $kab_filter ? "AND p.kabupaten_id=$kab_filter" : "";
$kab_where_d = $kab_filter ? "AND d.kabupaten_id=$kab_filter" : "";

$penyuluh_data = $db->query("
  SELECT p.id, p.nama_penyuluh, k.nama_kabupaten,
         COUNT(d.id) AS jumlah_transaksi,
         COALESCE(SUM(d.nte_kth), 0) AS total_nte,
         COALESCE(SUM(d.jumlah_penjualan), 0) AS total_jumlah,
         COUNT(DISTINCT d.jenis_produk_id) AS jumlah_produk,
         COALESCE(t.total_target, 0) AS total_target
  FROM penyuluh p
  JOIN kabupaten k ON p.kabupaten_id = k.id
  LEFT JOIN data_nte d
    ON d.penyuluh_id = p.id
   AND CAST(d.tahun AS UNSIGNED) = $tahun_filter
  LEFT JOIN (
    SELECT penyuluh_id, SUM(target_nte) AS total_target
    FROM target_nte
    WHERE tahun = $tahun_filter
    GROUP BY penyuluh_id
  ) t ON t.penyuluh_id = p.id
  WHERE p.aktif = 1 $kab_where_p
  GROUP BY p.id, p.nama_penyuluh, k.nama_kabupaten, t.total_target
  ORDER BY COALESCE(SUM(d.nte_kth), 0)/NULLIF(COALESCE(t.total_target, 0), 0) DESC, total_nte DESC, jumlah_transaksi DESC, p.nama_penyuluh
");

$bulan_data = $db->query("
  SELECT d.bulan, SUM(d.nte_kth) AS total
  FROM data_nte d
  WHERE CAST(d.tahun AS UNSIGNED) = $tahun_filter $kab_where_d
  GROUP BY d.bulan
  ORDER BY d.bulan
");

$kab_data = $db->query("
  SELECT k.nama_kabupaten, SUM(d.nte_kth) AS total
  FROM data_nte d
  JOIN kabupaten k ON d.kabupaten_id = k.id
  WHERE CAST(d.tahun AS UNSIGNED) = $tahun_filter $kab_where_d
  GROUP BY k.id, k.nama_kabupaten
  ORDER BY total DESC
");

$penyuluh_rows = $penyuluh_data ? $penyuluh_data->fetch_all(MYSQLI_ASSOC) : [];
$grand_total = array_sum(array_column($penyuluh_rows, 'total_nte'));
$total_target = array_sum(array_column($penyuluh_rows, 'total_target'));
$total_transaksi = array_sum(array_column($penyuluh_rows, 'jumlah_transaksi'));
$penyuluh_aktif_data = count(array_filter($penyuluh_rows, fn($row) => (float) $row['total_nte'] > 0));
$total_penyuluh = count($penyuluh_rows);
$pct_target = $total_target > 0 ? ($grand_total / $total_target * 100) : null;

$bulan_totals = array_fill(1, 12, 0);
if ($bulan_data) {
    while ($r = $bulan_data->fetch_assoc()) {
        $bulan = (int) $r['bulan'];
        if ($bulan >= 1 && $bulan <= 12) {
            $bulan_totals[$bulan] = (float) $r['total'];
        }
    }
}

$kab_rows = $kab_data ? $kab_data->fetch_all(MYSQLI_ASSOC) : [];
$chart_bulan_data = json_encode(array_values($bulan_totals));
$chart_kab_labels = json_encode(array_column($kab_rows, 'nama_kabupaten'));
$chart_kab_data = json_encode(array_column($kab_rows, 'total'));
$top10 = array_slice($penyuluh_rows, 0, 10);
$chart_top_labels = json_encode(array_column($top10, 'nama_penyuluh'));
$chart_top_data = json_encode(array_column($top10, 'total_nte'));

require_once 'header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
  <div>
    <h2 class="page-title" style="font-size:20px;margin-bottom:2px;">Realisasi per Penyuluh</h2>
    <p class="text-muted mb-0" style="font-size:12.5px;">Komparasi dan peringkat pencapaian target transaksi ekonomi antar penyuluh se-Wilayah Nganjuk.</p>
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
        <a href="laporan_realisasi_penyuluh.php?tahun=<?=$tahun_filter?>" class="btn btn-outline-secondary btn-sm">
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
          <div class="text-muted" style="font-size:12px;font-weight:500;">Total Realisasi NTE</div>
          <div class="tabular-nums" style="font-size:18px;font-weight:700;color:var(--md-sys-color-primary);"><?=rupiah($grand_total)?></div>
        </div>
        <div class="stat-icon-wrap primary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-primary-container);color:var(--md-sys-color-on-primary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">payments</span>
        </div>
      </div>
      <small class="text-muted mt-2 d-block tabular-nums" style="font-size:11.5px;"><?=number_format($total_transaksi, 0, ',', '.')?> transaksi</small>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Penyuluh Aktif</div>
          <div class="tabular-nums" style="font-size:20px;font-weight:700;color:var(--md-sys-color-tertiary);"><?=$penyuluh_aktif_data?> <span class="text-muted" style="font-size:14px;font-weight:400;">/ <?=$total_penyuluh?></span></div>
        </div>
        <div class="stat-icon-wrap tertiary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-tertiary-container);color:var(--md-sys-color-on-tertiary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">person_check</span>
        </div>
      </div>
      <small class="text-muted mt-2 d-block" style="font-size:11.5px;">Tercatat ada transaksi</small>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Total Target NTE</div>
          <div class="tabular-nums" style="font-size:18px;font-weight:700;color:var(--md-sys-color-secondary);"><?=rupiah($total_target)?></div>
        </div>
        <div class="stat-icon-wrap secondary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-secondary-container);color:var(--md-sys-color-on-secondary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">ads_click</span>
        </div>
      </div>
      <small class="text-muted mt-2 d-block tabular-nums" style="font-size:11.5px;"><?=$pct_target === null ? 'Belum ada target' : 'Capaian ' . persen_tanpa_pembulatan($pct_target, 2)?></small>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Rata-rata per Penyuluh</div>
          <div class="tabular-nums" style="font-size:18px;font-weight:700;color:var(--md-sys-color-on-surface);"><?=rupiah($total_penyuluh > 0 ? $grand_total / $total_penyuluh : 0)?></div>
        </div>
        <div class="stat-icon-wrap" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-surface-container-high);color:var(--md-sys-color-on-surface);">
          <span class="material-symbols-outlined" style="font-size:22px;">equalizer</span>
        </div>
      </div>
      <small class="text-muted mt-2 d-block" style="font-size:11.5px;">Rerata seluruh penyuluh</small>
    </div>
  </div>
</div>

<!-- Charts Row -->
<div class="row g-4 mb-4">
  <div class="col-lg-4">
    <div class="card h-100">
      <div class="card-header d-flex align-items-center gap-2">
        <span class="material-symbols-outlined text-primary">pie_chart</span>
        <span class="fw-semibold">Proporsi per Kabupaten</span>
      </div>
      <div class="card-body">
        <div style="height:240px;position:relative;">
          <canvas id="chartKab"></canvas>
        </div>
      </div>
    </div>
  </div>
  <div class="col-lg-8">
    <div class="card h-100">
      <div class="card-header d-flex align-items-center gap-2">
        <span class="material-symbols-outlined text-primary">bar_chart</span>
        <span class="fw-semibold">Tren NTE per Bulan - <?=$tahun_filter?></span>
      </div>
      <div class="card-body">
        <div style="height:240px;position:relative;">
          <canvas id="chartBulan"></canvas>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Top 10 Chart Card -->
<div class="card mb-4">
  <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div class="d-flex align-items-center gap-2">
      <span class="material-symbols-outlined text-primary">leaderboard</span>
      <span class="fw-semibold">Top 10 Realisasi Penyuluh</span>
    </div>
    <span class="badge" style="background:var(--md-sys-color-surface-container);color:var(--md-sys-color-on-surface);border:1px solid var(--md-sys-color-outline-variant);font-family:var(--font-mono);">
      Total: <?=rupiah($grand_total)?>
    </span>
  </div>
  <div class="card-body">
    <div style="height:280px;position:relative;">
      <canvas id="chartTop"></canvas>
    </div>
  </div>
</div>

<!-- Ranking Table Card -->
<div class="card mb-4">
  <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div class="d-flex align-items-center gap-2">
      <span class="material-symbols-outlined text-primary">format_list_numbered</span>
      <span class="fw-semibold">Peringkat Realisasi Penyuluh</span>
    </div>
    <span class="badge" style="background:var(--md-sys-color-surface-container);color:var(--md-sys-color-on-surface);border:1px solid var(--md-sys-color-outline-variant);">
      <?=$total_penyuluh?> Penyuluh
    </span>
  </div>
  <div class="card-body p-0">
    <?php if (!$penyuluh_rows): ?>
      <div class="text-center py-5 px-3">
        <span class="material-symbols-outlined text-muted" style="font-size:48px;">group_off</span>
        <div class="fw-semibold text-muted mt-2" style="font-size:14px;">Belum ada data penyuluh</div>
        <p class="text-muted" style="font-size:12px;">Import data transaksi atau tambahkan master penyuluh.</p>
      </div>
    <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead>
          <tr>
            <th style="width:60px;">Rank</th>
            <th>Nama Penyuluh</th>
            <th>Kabupaten</th>
            <th style="text-align:right;">Transaksi</th>
            <th style="text-align:right;">Realisasi NTE</th>
            <th style="text-align:right;">Target</th>
            <th style="text-align:center;width:120px;">Capaian</th>
          </tr>
        </thead>
        <tbody>
          <?php
          $rowCount = count($penyuluh_rows);
          foreach($penyuluh_rows as $i => $row):
            $rank = $i + 1;
            $target = (float) $row['total_target'];
            $total = (float) $row['total_nte'];
            $pct = $target > 0 ? ($total / $target * 100) : null;
            $badge_pct = match(true) {
                $pct === null => '',
                $pct >= 100 => 'badge-success',
                $pct >= 75 => 'badge-primary',
                $pct >= 50 => 'badge-warning',
                default => 'badge-danger'
            };
          ?>
          <tr>
            <td>
              <?php if ($rank === 1): ?>
                <span class="badge" style="background:#FFD700;color:#5A4A00;">🥇 1</span>
              <?php elseif ($rank === 2): ?>
                <span class="badge" style="background:#E0E0E0;color:#333;">🥈 2</span>
              <?php elseif ($rank === 3): ?>
                <span class="badge" style="background:#CD7F32;color:#FFF;">🥉 3</span>
              <?php else: ?>
                <span class="text-muted tabular-nums fw-semibold"><?=$rank?></span>
              <?php endif; ?>
            </td>
            <td>
              <span class="fw-semibold" style="color:var(--md-sys-color-on-surface);"><?=h($row['nama_penyuluh'])?></span>
            </td>
            <td>
              <span class="badge bg-light text-dark border"><?=h($row['nama_kabupaten'])?></span>
            </td>
            <td style="text-align:right;" class="tabular-nums text-muted">
              <?=number_format((int) $row['jumlah_transaksi'], 0, ',', '.')?>
            </td>
            <td style="text-align:right;" class="tabular-nums fw-semibold" style="color:var(--md-sys-color-primary);">
              <?=rupiah($total)?>
            </td>
            <td style="text-align:right;" class="tabular-nums text-muted">
              <?=$target > 0 ? rupiah($target) : '&mdash;'?>
            </td>
            <td style="text-align:center;">
              <?php if ($pct !== null): ?>
                <span class="badge <?=$badge_pct?> tabular-nums"><?=persen_tanpa_pembulatan($pct, 2)?></span>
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

<?php
$extraJS = <<<JS
<script>
const fmtRupiah = v => {
  const val = Number(v) || 0;
  const factor = 100;
  const truncated = val >= 0 ? Math.floor(val * factor) / factor : Math.ceil(val * factor) / factor;
  return 'Rp ' + truncated.toLocaleString('id-ID', { maximumFractionDigits: 2 });
};
const tooltipRupiah = { callbacks: { label: ctx => fmtRupiah(ctx.raw) } };
const colors = ['#3949AB','#B4780A','#146C5C','#5C5B7A','#725C00','#00687A','#825500','#48654E'];

new Chart(document.getElementById('chartKab'), {
  type: 'doughnut',
  data: { labels: {$chart_kab_labels}, datasets: [{ data: {$chart_kab_data}, backgroundColor: colors, borderWidth: 2 }] },
  options: {
    responsive: true,
    maintainAspectRatio: false,
    cutout: '65%',
    plugins: {
      legend: { position:'bottom', labels:{ font:{ size:11, family:'Roboto' } } },
      tooltip: tooltipRupiah
    }
  }
});

new Chart(document.getElementById('chartBulan'), {
  type: 'bar',
  data: {
    labels: ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agt','Sep','Okt','Nov','Des'],
    datasets: [{
      label: 'Realisasi NTE',
      data: {$chart_bulan_data},
      backgroundColor: 'rgba(57, 73, 171, 0.2)',
      borderColor: '#3949AB',
      borderWidth: 2,
      borderRadius: 6
    }]
  },
  options: {
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { display:false }, tooltip: tooltipRupiah },
    scales: {
      y: { ticks: { callback: v => fmtRupiah(v), font: { family: 'Roboto Mono', size: 10 } } },
      x: { grid: { display:false }, ticks: { font: { family: 'Roboto', size: 11 } } }
    }
  }
});

new Chart(document.getElementById('chartTop'), {
  type: 'bar',
  data: {
    labels: {$chart_top_labels},
    datasets: [{
      label: 'Realisasi NTE',
      data: {$chart_top_data},
      backgroundColor: 'rgba(20, 108, 92, 0.25)',
      borderColor: '#146C5C',
      borderWidth: 2,
      borderRadius: 6
    }]
  },
  options: {
    indexAxis: 'y',
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { display:false }, tooltip: tooltipRupiah },
    scales: {
      x: { ticks: { callback: v => fmtRupiah(v), font: { family: 'Roboto Mono', size: 10 } } },
      y: { ticks: { font: { family: 'Roboto', size: 11 } } }
    }
  }
});
</script>
JS;
require_once 'footer.php';
?>
