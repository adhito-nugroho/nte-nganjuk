<?php
require_once 'config.php';
$pageTitle = 'Realisasi per KTH';
$db = getDB();

$tahun_filter = isset($_GET['tahun']) ? (int) $_GET['tahun'] : (int) date('Y');
$kab_filter = isset($_GET['kab_id']) ? (int) $_GET['kab_id'] : 0;
$search = isset($_GET['search']) ? trim((string) $_GET['search']) : '';

$kabupaten_list = $db->query("SELECT id, nama_kabupaten FROM kabupaten ORDER BY nama_kabupaten");
$tahun_list = $db->query("SELECT DISTINCT tahun FROM data_nte ORDER BY tahun DESC");
$tahun_rows = $tahun_list ? $tahun_list->fetch_all(MYSQLI_ASSOC) : [];
if (!$tahun_rows) {
    $tahun_rows = [['tahun' => $tahun_filter]];
}

// ── Filter dasar (dipakai query utama & chart tren) ─────────────
$where = "d.tahun=$tahun_filter";
if ($kab_filter) {
    $where .= " AND d.kabupaten_id=$kab_filter";
}
$filterTypes = '';
$filterParams = [];
if ($search !== '') {
    $where .= " AND d.nama_kelompok LIKE ?";
    $filterTypes = 's';
    $filterParams[] = '%' . $search . '%';
}

// ── Realisasi per KTH (kelompok + kabupaten) ────────────────────
$sqlKth = "
  SELECT d.kabupaten_id, k.nama_kabupaten,
         COALESCE(NULLIF(TRIM(d.nama_kelompok), ''), 'Tanpa Nama') AS nama_kelompok,
         COUNT(*) AS jumlah_transaksi,
         COALESCE(SUM(d.nte_kth), 0) AS total_nte,
         COUNT(DISTINCT d.penyuluh_id) AS jumlah_penyuluh,
         COUNT(DISTINCT d.jenis_produk_id) AS jumlah_produk,
         COUNT(DISTINCT d.bulan) AS jumlah_bulan,
         GROUP_CONCAT(DISTINCT p.nama_penyuluh ORDER BY p.nama_penyuluh SEPARATOR '||') AS penyuluh_list
  FROM data_nte d
  JOIN kabupaten k ON k.id = d.kabupaten_id
  LEFT JOIN penyuluh p ON p.id = d.penyuluh_id
  WHERE $where
  GROUP BY d.kabupaten_id, k.nama_kabupaten, nama_kelompok
  ORDER BY total_nte DESC, jumlah_transaksi DESC, nama_kelompok
";
$stmt = $db->prepare($sqlKth);
bind_statement_params($stmt, $filterTypes, $filterParams);
$stmt->execute();
$kth_rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ── Tren bulanan top 5 KTH ──────────────────────────────────────
$top5 = array_slice($kth_rows, 0, 5);
$top5Keys = [];
foreach ($top5 as $r) {
    $top5Keys[$r['kabupaten_id'] . '||' . $r['nama_kelompok']] = true;
}

$sqlBulan = "
  SELECT d.kabupaten_id,
         COALESCE(NULLIF(TRIM(d.nama_kelompok), ''), 'Tanpa Nama') AS nama_kelompok,
         d.bulan, COALESCE(SUM(d.nte_kth), 0) AS total
  FROM data_nte d
  WHERE $where
  GROUP BY d.kabupaten_id, nama_kelompok, d.bulan
  ORDER BY d.bulan
";
$stmt = $db->prepare($sqlBulan);
bind_statement_params($stmt, $filterTypes, $filterParams);
$stmt->execute();
$resBulan = $stmt->get_result();

$bulan_map = [];
while ($r = $resBulan->fetch_assoc()) {
    $key = $r['kabupaten_id'] . '||' . $r['nama_kelompok'];
    if (isset($top5Keys[$key])) {
        $bulan_map[$key][(int) $r['bulan']] = (float) $r['total'];
    }
}

$colors = ['#3949AB', '#B4780A', '#146C5C', '#725C00', '#00687A'];
$chart_datasets = [];
foreach ($top5 as $i => $r) {
    $key = $r['kabupaten_id'] . '||' . $r['nama_kelompok'];
    $data = [];
    for ($m = 1; $m <= 12; $m++) {
        $data[] = $bulan_map[$key][$m] ?? 0;
    }
    $chart_datasets[] = [
        'label' => $r['nama_kelompok'] . ' (' . $r['nama_kabupaten'] . ')',
        'data' => $data,
        'borderColor' => $colors[$i % count($colors)],
        'backgroundColor' => $colors[$i % count($colors)] . '22',
        'tension' => 0.3,
        'fill' => false,
        'pointRadius' => 3,
        'borderWidth' => 2.5,
    ];
}
$chart_line_data = json_encode([
    'labels' => ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des'],
    'datasets' => $chart_datasets,
]);

$top10 = array_slice($kth_rows, 0, 10);
$chart_top_labels = json_encode(array_map(
    static fn($r) => $r['nama_kelompok'] . ' (' . $r['nama_kabupaten'] . ')',
    $top10
));
$chart_top_data = json_encode(array_map(static fn($r) => (float) $r['total_nte'], $top10));

// ── Statistik ───────────────────────────────────────────────────
$grand_total = array_sum(array_map(static fn($r) => (float) $r['total_nte'], $kth_rows));
$total_transaksi = array_sum(array_map(static fn($r) => (int) $r['jumlah_transaksi'], $kth_rows));
$total_kth = count($kth_rows);
$rata_kth = $total_kth > 0 ? $grand_total / $total_kth : 0;

require_once 'header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
  <div>
    <h2 class="page-title" style="font-size:20px;margin-bottom:2px;">Realisasi per KTH</h2>
    <p class="text-muted mb-0" style="font-size:12.5px;">Capaian nilai transaksi ekonomi (NTE) tiap Kelompok Tani Hutan (KTH) per kabupaten.</p>
  </div>
  <span class="badge" style="background:var(--md-sys-color-surface-container);color:var(--md-sys-color-on-surface);border:1px solid var(--md-sys-color-outline-variant);font-family:var(--font-mono);">
    Total: <?=rupiah($grand_total)?>
  </span>
</div>

<!-- Filter Bar -->
<div class="card mb-4">
  <div class="card-body p-3">
    <form method="GET" class="row g-3 align-items-end" data-disable-on-submit>
      <div class="col-sm-6 col-md-2">
        <label class="form-label" style="font-size:12px;">Tahun</label>
        <select name="tahun" class="form-select form-select-sm">
          <?php foreach ($tahun_rows as $ty): ?>
          <option value="<?=$ty['tahun']?>" <?=$ty['tahun']==$tahun_filter?'selected':''?>><?=$ty['tahun']?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-sm-6 col-md-3">
        <label class="form-label" style="font-size:12px;">Kabupaten</label>
        <select name="kab_id" class="form-select form-select-sm">
          <option value="">Semua Kabupaten</option>
          <?php $kabupaten_list->data_seek(0); while ($k = $kabupaten_list->fetch_assoc()): ?>
          <option value="<?=$k['id']?>" <?=$k['id']==$kab_filter?'selected':''?>><?=h($k['nama_kabupaten'])?></option>
          <?php endwhile; ?>
        </select>
      </div>
      <div class="col-sm-6 col-md-4">
        <label class="form-label" style="font-size:12px;">Cari KTH</label>
        <div class="input-group">
          <span class="input-group-text"><span class="material-symbols-outlined" style="font-size:18px;">search</span></span>
          <input type="text" name="search" class="form-control form-control-sm" placeholder="Ketik nama KTH..." value="<?=h($search)?>">
        </div>
      </div>
      <div class="col-sm-6 col-md-3 d-flex gap-2">
        <button type="submit" class="btn btn-primary btn-sm flex-fill justify-content-center">
          <span class="material-symbols-outlined" style="font-size:18px;">search</span>
          Filter
        </button>
        <a href="laporan_kth.php?tahun=<?=$tahun_filter?>" class="btn btn-outline-secondary btn-sm">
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
          <div class="text-muted" style="font-size:12px;font-weight:500;">Jumlah KTH</div>
          <div class="tabular-nums" style="font-size:22px;font-weight:700;color:var(--md-sys-color-on-surface);"><?=$total_kth?></div>
        </div>
        <div class="stat-icon-wrap primary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-primary-container);color:var(--md-sys-color-on-primary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">forest</span>
        </div>
      </div>
      <small class="text-muted mt-2 d-block" style="font-size:11.5px;">Kelompok dengan transaksi <?=$tahun_filter?></small>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Total Realisasi NTE</div>
          <div class="tabular-nums" style="font-size:18px;font-weight:700;color:var(--md-sys-color-primary);"><?=rupiah($grand_total)?></div>
        </div>
        <div class="stat-icon-wrap secondary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-secondary-container);color:var(--md-sys-color-on-secondary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">payments</span>
        </div>
      </div>
      <small class="text-muted mt-2 d-block" style="font-size:11.5px;">Total capaian seluruh KTH</small>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Total Transaksi</div>
          <div class="tabular-nums" style="font-size:22px;font-weight:700;color:var(--md-sys-color-tertiary);"><?=number_format($total_transaksi, 0, ',', '.')?></div>
        </div>
        <div class="stat-icon-wrap tertiary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-tertiary-container);color:var(--md-sys-color-on-tertiary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">receipt_long</span>
        </div>
      </div>
      <small class="text-muted mt-2 d-block" style="font-size:11.5px;">Baris realisasi tercatat</small>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Rata-rata per KTH</div>
          <div class="tabular-nums" style="font-size:18px;font-weight:700;color:var(--md-sys-color-on-surface);"><?=rupiah($rata_kth)?></div>
        </div>
        <div class="stat-icon-wrap" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-surface-container-high);color:var(--md-sys-color-on-surface);">
          <span class="material-symbols-outlined" style="font-size:22px;">equalizer</span>
        </div>
      </div>
      <small class="text-muted mt-2 d-block" style="font-size:11.5px;">Rerata realisasi seluruh KTH</small>
    </div>
  </div>
</div>

<!-- Charts Row -->
<div class="row g-4 mb-4">
  <div class="col-lg-5">
    <div class="card h-100">
      <div class="card-header d-flex align-items-center gap-2">
        <span class="material-symbols-outlined text-primary">leaderboard</span>
        <span class="fw-semibold">Top 10 KTH</span>
      </div>
      <div class="card-body">
        <div style="height:280px;position:relative;">
          <canvas id="chartTop"></canvas>
        </div>
      </div>
    </div>
  </div>
  <div class="col-lg-7">
    <div class="card h-100">
      <div class="card-header d-flex align-items-center gap-2">
        <span class="material-symbols-outlined text-primary">show_chart</span>
        <span class="fw-semibold">Tren NTE Top 5 KTH - <?=$tahun_filter?></span>
      </div>
      <div class="card-body">
        <div style="height:280px;position:relative;">
          <canvas id="chartLine"></canvas>
        </div>
        <small class="text-muted d-block text-end mt-2" style="font-size:11px;">
          Berdasarkan 5 KTH dengan realisasi NTE terbesar.
        </small>
      </div>
    </div>
  </div>
</div>

<!-- Table -->
<div class="card mb-4">
  <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div class="d-flex align-items-center gap-2">
      <span class="material-symbols-outlined text-primary">format_list_numbered</span>
      <span class="fw-semibold">Peringkat Realisasi KTH</span>
    </div>
    <span class="badge" style="background:var(--md-sys-color-surface-container);color:var(--md-sys-color-on-surface);border:1px solid var(--md-sys-color-outline-variant);">
      <?=$total_kth?> KTH
    </span>
  </div>
  <div class="card-body p-0">
    <?php if (!$kth_rows): ?>
      <div class="text-center py-5 px-3">
        <span class="material-symbols-outlined text-muted" style="font-size:48px;">forest</span>
        <div class="fw-semibold text-muted mt-2" style="font-size:14px;">Belum ada data realisasi KTH</div>
        <p class="text-muted mb-0" style="font-size:12px;">Ubah filter tahun/kabupaten atau import data transaksi terlebih dahulu.</p>
      </div>
    <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead>
          <tr>
            <th style="width:50px;">#</th>
            <th style="min-width:200px;">Nama KTH</th>
            <th>Kabupaten</th>
            <th style="text-align:center;width:110px;">Penyuluh</th>
            <th style="text-align:center;width:90px;">Produk</th>
            <th style="text-align:right;width:100px;">Transaksi</th>
            <th style="text-align:right;min-width:150px;">Realisasi NTE</th>
            <th style="min-width:140px;">Kontribusi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($kth_rows as $i => $r):
            $total = (float) $r['total_nte'];
            $share = $grand_total > 0 ? ($total / $grand_total * 100) : 0;
            $penyuluhNames = array_filter(explode('||', (string) $r['penyuluh_list']));
          ?>
          <tr>
            <td class="text-muted tabular-nums"><?=$i + 1?></td>
            <td>
              <span class="fw-semibold" style="color:var(--md-sys-color-on-surface);"><?=h($r['nama_kelompok'])?></span>
              <small class="text-muted d-block" style="font-size:11px;"><?=number_format((int) $r['jumlah_bulan'], 0, ',', '.')?> bulan aktif</small>
            </td>
            <td><span class="badge bg-light text-dark border"><?=h($r['nama_kabupaten'])?></span></td>
            <td style="text-align:center;">
              <span class="badge bg-light text-dark border" title="<?=h(implode(', ', $penyuluhNames))?>">
                <span class="material-symbols-outlined align-middle" style="font-size:14px;">person</span>
                <?=(int) $r['jumlah_penyuluh']?>
              </span>
            </td>
            <td style="text-align:center;" class="tabular-nums text-muted"><?=(int) $r['jumlah_produk']?></td>
            <td style="text-align:right;" class="tabular-nums text-muted"><?=number_format((int) $r['jumlah_transaksi'], 0, ',', '.')?></td>
            <td style="text-align:right;">
              <div class="tabular-nums fw-semibold" style="color:var(--md-sys-color-primary);"><?=rupiah($total)?></div>
            </td>
            <td>
              <div class="d-flex align-items-center justify-content-between mb-1" style="font-size:11.5px;">
                <span class="text-muted tabular-nums"><?=persen_tanpa_pembulatan($share, 2)?></span>
              </div>
              <div class="progress" style="height:4px;">
                <div class="progress-bar" style="width:<?=$share > 100 ? 100 : $share?>%;background:var(--md-sys-color-primary);"></div>
              </div>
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

new Chart(document.getElementById('chartTop'), {
  type: 'bar',
  data: {
    labels: {$chart_top_labels},
    datasets: [{
      label: 'Realisasi NTE',
      data: {$chart_top_data},
      backgroundColor: 'rgba(57, 73, 171, 0.25)',
      borderColor: '#3949AB',
      borderWidth: 2,
      borderRadius: 6
    }]
  },
  options: {
    indexAxis: 'y',
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { display: false }, tooltip: tooltipRupiah },
    scales: {
      x: { ticks: { callback: v => fmtRupiah(v), font: { family: 'Roboto Mono', size: 10 } } },
      y: { ticks: { font: { family: 'Roboto', size: 10 } } }
    }
  }
});

new Chart(document.getElementById('chartLine'), {
  type: 'line',
  data: {$chart_line_data},
  options: {
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: 'index' },
    plugins: {
      legend: {
        position: 'bottom',
        labels: { boxWidth: 10, boxHeight: 10, padding: 8, font: { size: 11, family: 'Roboto' } }
      },
      tooltip: {
        ...tooltipRupiah,
        filter: function (item) { return Number(item.raw) > 0; }
      }
    },
    scales: {
      y: { ticks: { callback: v => fmtRupiah(v), font: { family: 'Roboto Mono', size: 10 } } },
      x: { grid: { display: false }, ticks: { font: { family: 'Roboto', size: 11 } } }
    }
  }
});
</script>
JS;
require_once 'footer.php';
?>
