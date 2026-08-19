<?php
require_once 'config.php';
$pageTitle = 'Realisasi per Produk';
$db = getDB();

$tahun_filter = isset($_GET['tahun']) ? (int) $_GET['tahun'] : (int) date('Y');
$kab_filter = isset($_GET['kab_id']) ? (int)$_GET['kab_id'] : 0;
$kat_filter = isset($_GET['kat_id']) ? (int)$_GET['kat_id'] : 0;

$kabupaten_list = $db->query("SELECT id, nama_kabupaten FROM kabupaten ORDER BY nama_kabupaten");
$tahun_list = $db->query("SELECT DISTINCT tahun FROM data_nte ORDER BY tahun DESC");
$kat_list = $db->query("SELECT id, nama_kategori FROM kategori_produk ORDER BY nama_kategori");

$kab_cond = $kab_filter ? "AND d.kabupaten_id=$kab_filter" : "";
$kat_cond = $kat_filter ? "AND kp.id=$kat_filter" : "";
$target_kab_join = $kab_filter ? "JOIN penyuluh pt ON pt.id=t.penyuluh_id AND pt.kabupaten_id=$kab_filter" : "";

// NTE per produk + target
$produk_data = $db->query("
  SELECT jp.id, jp.nama_produk, kp.nama_kategori,
         SUM(d.nte_kth) as total_nte,
         COUNT(*) as jumlah_transaksi,
         SUM(d.jumlah_penjualan) as total_jumlah,
         COUNT(DISTINCT d.penyuluh_id) as jumlah_penyuluh,
         COALESCE(t.total_target,0) + COALESCE(tk.total_target_kategori,0) as total_target
  FROM data_nte d
  JOIN jenis_produk jp ON d.jenis_produk_id=jp.id
  LEFT JOIN kategori_produk kp ON jp.kategori_id=kp.id
  LEFT JOIN (
    SELECT t.jenis_produk_id, SUM(t.target_nte) as total_target
    FROM target_nte t
    $target_kab_join
    WHERE t.tahun=$tahun_filter
    GROUP BY t.jenis_produk_id
  ) t ON t.jenis_produk_id=jp.id
  LEFT JOIN (
    SELECT jpt.kategori_id, SUM(t.target_nte) as total_target_kategori
    FROM target_nte t
    JOIN jenis_produk jpt ON t.jenis_produk_id=jpt.id
    LEFT JOIN kategori_produk kpt ON jpt.kategori_id=kpt.id
    $target_kab_join
    WHERE t.tahun=$tahun_filter
      AND jpt.nama_produk <=> kpt.nama_kategori
    GROUP BY jpt.kategori_id
  ) tk ON tk.kategori_id=jp.kategori_id
  WHERE d.tahun=$tahun_filter $kab_cond $kat_cond
  GROUP BY jp.id, jp.nama_produk, kp.nama_kategori, t.total_target, tk.total_target_kategori
  ORDER BY total_nte DESC
");

// NTE per kategori untuk chart
$kat_data = $db->query("
  SELECT kp.nama_kategori, SUM(d.nte_kth) as total
  FROM data_nte d
  JOIN kategori_produk kp ON d.kategori_id=kp.id
  WHERE d.tahun=$tahun_filter $kab_cond
  GROUP BY kp.id ORDER BY total DESC
");

// NTE per bulan per kategori
$bulan_kat = $db->query("
  SELECT kp.nama_kategori, d.bulan, SUM(d.nte_kth) as total
  FROM data_nte d
  JOIN kategori_produk kp ON d.kategori_id=kp.id
  WHERE d.tahun=$tahun_filter $kab_cond
  GROUP BY kp.id, kp.nama_kategori, d.bulan
  ORDER BY kp.nama_kategori, d.bulan
");

$kat_rows = $kat_data->fetch_all(MYSQLI_ASSOC);
$chart_kat_labels = json_encode(array_column($kat_rows, 'nama_kategori'));
$chart_kat_data = json_encode(array_column($kat_rows, 'total'));

// Prepare bulan-kat data
$bulan_kat_data = [];
$all_kats = [];
while ($r = $bulan_kat->fetch_assoc()) {
    $bulan_kat_data[$r['nama_kategori']][$r['bulan']] = $r['total'];
    $all_kats[$r['nama_kategori']] = true;
}
$all_kats = array_keys($all_kats);

$colors = ['#1e6f5c','#29a882','#38b2ac','#4299e1','#9f7aea','#ed8936','#fc8181','#f6ad55'];
$chart_datasets = [];
foreach ($all_kats as $ci => $kat) {
    $data = array_map(fn($m) => $bulan_kat_data[$kat][$m] ?? 0, range(1,12));
    $totalNilai = array_sum(array_map('floatval', $data));
    if ($totalNilai > 0) {
        $chart_datasets[] = ['label'=>$kat,'data'=>$data,'borderColor'=>$colors[$ci%count($colors)],'backgroundColor'=>$colors[$ci%count($colors)].'22','tension'=>.3,'fill'=>false,'pointRadius'=>3];
    }
}
$chart_datasets = array_values(array_filter($chart_datasets, fn($dataset) => array_sum(array_map('floatval', $dataset['data'])) > 0));
usort($chart_datasets, function($a, $b) {
    $totalA = array_sum(array_map('floatval', $a['data']));
    $totalB = array_sum(array_map('floatval', $b['data']));
    return $totalB <=> $totalA;
});
$chart_datasets = array_values($chart_datasets);

foreach ($chart_datasets as $ci => &$ds) {
    if ($ci < 5) {
        $ds['borderWidth'] = 2.5;
        $ds['borderDash'] = [];
        $ds['pointRadius'] = 3;
    } else {
        $baseColor = $ds['borderColor'];
        $ds['borderWidth'] = 1;
        $ds['borderDash'] = [4, 4];
        $ds['pointRadius'] = 0;
        $ds['borderColor'] = $baseColor . '40';
        $ds['backgroundColor'] = $baseColor . '00';
    }
}
unset($ds);
$chart_line_data = json_encode(['labels'=>['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agt','Sep','Okt','Nov','Des'],'datasets'=>$chart_datasets]);

$produk_rows = $produk_data->fetch_all(MYSQLI_ASSOC);
$grand_total = array_sum(array_column($produk_rows, 'total_nte'));

require_once 'header.php';



?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
  <div>
    <h2 class="page-title" style="font-size:20px;margin-bottom:2px;">Realisasi per Komoditas Produk</h2>
    <p class="text-muted mb-0" style="font-size:12.5px;">Analisis capaian nilai transaksi ekonomi (NTE) berdasarkan jenis dan kategori komoditas.</p>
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
        <label class="form-label" style="font-size:12px;">Kategori</label>
        <select name="kat_id" class="form-select form-select-sm">
          <option value="">Semua Kategori</option>
          <?php $kat_list->data_seek(0); while($kt=$kat_list->fetch_assoc()): ?>
          <option value="<?=$kt['id']?>" <?=$kt['id']==$kat_filter?'selected':''?>><?=htmlspecialchars($kt['nama_kategori'])?></option>
          <?php endwhile; ?>
        </select>
      </div>
      <div class="col-sm-6 col-md-4 d-flex gap-2">
        <button type="submit" class="btn btn-primary btn-sm flex-fill justify-content-center">
          <span class="material-symbols-outlined" style="font-size:18px;">search</span>
          Filter
        </button>
        <a href="laporan_produk.php?tahun=<?=$tahun_filter?>" class="btn btn-outline-secondary btn-sm">
          Reset
        </a>
      </div>
    </form>
  </div>
</div>

<!-- Charts Row -->
<div class="row g-4 mb-4">
  <div class="col-lg-4">
    <div class="card h-100">
      <div class="card-header d-flex align-items-center gap-2">
        <span class="material-symbols-outlined text-primary">pie_chart</span>
        <span class="fw-semibold">Proporsi per Kategori</span>
      </div>
      <div class="card-body">
        <div style="height:220px;position:relative;">
          <canvas id="chartKat"></canvas>
        </div>
        <div class="mt-3" style="max-height:140px;overflow-y:auto;">
          <?php
          $kat_total_chart = array_sum(array_map('floatval', array_column($kat_rows, 'total')));
          foreach ($kat_rows as $i => $kr):
            $kv = (float) $kr['total'];
            if ($kv <= 0) continue;
            $kpct = $kat_total_chart > 0 ? ($kv / $kat_total_chart * 100) : 0;
            $kcolor = $colors[$i % count($colors)];
          ?>
          <div class="d-flex align-items-center justify-content-between py-1 border-bottom" style="font-size:12px;">
            <div class="d-flex align-items-center gap-2 text-truncate">
              <span style="width:10px;height:10px;border-radius:2px;background:<?=$kcolor?>;display:inline-block;flex-shrink:0;"></span>
              <span class="text-truncate"><?=h($kr['nama_kategori'])?></span>
            </div>
            <span class="tabular-nums fw-semibold text-muted ms-2"><?=number_format($kpct, 1, ',', '.')?>%</span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
  <div class="col-lg-8">
    <div class="card h-100">
      <div class="card-header d-flex align-items-center gap-2">
        <span class="material-symbols-outlined text-primary">show_chart</span>
        <span class="fw-semibold">Tren NTE per Kategori - <?=$tahun_filter?></span>
      </div>
      <div class="card-body">
        <div style="height:280px;position:relative;">
          <canvas id="chartLine"></canvas>
        </div>
        <small class="text-muted d-block text-end mt-2" style="font-size:11px;">
          Menampilkan kategori komoditas aktif sepanjang tahun <?=$tahun_filter?>.
        </small>
      </div>
    </div>
  </div>
</div>

<!-- Produk Table Card -->
<div class="card mb-4">
  <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div class="d-flex align-items-center gap-2">
      <span class="material-symbols-outlined text-primary">inventory_2</span>
      <span class="fw-semibold">Detail Realisasi per Jenis Produk</span>
    </div>
    <span class="badge" style="background:var(--md-sys-color-surface-container);color:var(--md-sys-color-on-surface);border:1px solid var(--md-sys-color-outline-variant);font-family:var(--font-mono);">
      Total: <?=rupiah($grand_total)?>
    </span>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead>
          <tr>
            <th style="width:40px;">#</th>
            <th style="min-width:180px;">Jenis Produk</th>
            <th style="min-width:140px;">Kategori</th>
            <th style="text-align:center;width:120px;">Aktivitas</th>
            <th style="text-align:right;min-width:140px;">Total NTE (Rp)</th>
            <th style="min-width:160px;">Target / Capaian</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach($produk_rows as $i=>$pr): 
            $pct = $pr['total_target']>0 ? ($pr['total_nte']/$pr['total_target']*100) : null;
            $pct_total = $grand_total>0 ? ($pr['total_nte']/$grand_total*100) : 0;
            $pct_width = $pct === null ? 0 : ($pct > 100 ? 100 : ($pct > 0 && $pct < 2 ? 2 : $pct));
            $badge_pct = match(true) {
                $pct === null => '',
                $pct >= 100 => 'badge-success',
                $pct >= 75 => 'badge-primary',
                $pct >= 50 => 'badge-warning',
                default => 'badge-danger'
            };
          ?>
          <tr>
            <td class="text-muted tabular-nums"><?=$i+1?></td>
            <td>
              <span class="fw-semibold" style="color:var(--md-sys-color-on-surface);"><?=h($pr['nama_produk'])?></span>
            </td>
            <td>
              <?php if (!empty($pr['nama_kategori'])): ?>
                <span class="badge bg-light text-dark border"><?=h($pr['nama_kategori'])?></span>
              <?php else: ?>
                <span class="text-muted">&mdash;</span>
              <?php endif; ?>
            </td>
            <td style="text-align:center;">
              <div class="d-flex align-items-center justify-content-center gap-2">
                <span class="badge bg-light text-dark border" title="Jumlah Penyuluh">
                  <span class="material-symbols-outlined align-middle" style="font-size:14px;">person</span>
                  <?=$pr['jumlah_penyuluh']?>
                </span>
                <span class="badge bg-light text-dark border" title="Jumlah Transaksi">
                  <span class="material-symbols-outlined align-middle" style="font-size:14px;">receipt_long</span>
                  <?=$pr['jumlah_transaksi']?>
                </span>
              </div>
            </td>
            <td style="text-align:right;">
              <div class="tabular-nums fw-semibold" style="color:var(--md-sys-color-primary);"><?=rupiah($pr['total_nte'])?></div>
              <small class="text-muted tabular-nums" style="font-size:11px;"><?=persen_tanpa_pembulatan($pct_total,2)?></small>
            </td>
            <td>
              <?php if($pct!==null): ?>
                <div class="d-flex align-items-center justify-content-between mb-1" style="font-size:11.5px;">
                  <span class="text-muted">Target: <?=rupiah($pr['total_target'])?></span>
                  <span class="badge <?=$badge_pct?> tabular-nums"><?=persen_tanpa_pembulatan($pct,2)?></span>
                </div>
                <div class="progress" style="height:4px;">
                  <div class="progress-bar" style="width:<?=$pct_width?>%;background:var(--md-sys-color-<?=$pct>=100?'tertiary':($pct>=50?'primary':'error')?>);"></div>
                </div>
              <?php else: ?>
                <span class="text-muted" style="font-size:12px;">Belum ada target</span>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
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

new Chart(document.getElementById('chartKat'), {
  type: 'doughnut',
  data: { labels: {$chart_kat_labels}, datasets: [{ data: {$chart_kat_data}, backgroundColor: colors, borderWidth: 2 }] },
  options: {
    responsive: true,
    maintainAspectRatio: false,
    cutout: '65%',
    plugins: {
      legend: { display: false },
      tooltip: {
        callbacks: {
          label: function(context) {
            const value = Number(context.parsed) || 0;
            const total = context.dataset.data.reduce((a, b) => Number(a) + Number(b || 0), 0);
            const pct = total > 0 ? ((value / total) * 100).toFixed(1) : '0.0';
            return ' ' + context.label + ': ' + fmtRupiah(value) + ' (' + pct + '%)';
          }
        }
      }
    }
  }
});

new Chart(document.getElementById('chartLine'), {
  type: 'line',
  data: {$chart_line_data},
  options: {
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode:'index' },
    plugins: {
      legend: {
        display: true,
        position: 'bottom',
        labels: {
          boxWidth: 10,
          boxHeight: 10,
          padding: 8,
          font: { size: 11, family: 'Roboto' }
        }
      },
      tooltip: {
        ...tooltipRupiah,
        filter: function(tooltipItem) {
          return Number(tooltipItem.raw) > 0;
        }
      }
    },
    scales: {
      y: { ticks: { callback: v => fmtRupiah(v), font: { family: 'Roboto Mono', size: 10 } } },
      x: { grid: { display:false }, ticks: { font: { family: 'Roboto', size: 11 } } }
    }
  }
});
</script>
JS;
require_once 'footer.php';
?>


