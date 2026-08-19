<?php
require_once 'config.php';
$pageTitle = 'Dashboard';
$db = getDB();

$y_now  = (int) date('Y');
$m_now  = (int) date('n');

$tahun_filter = isset($_GET['tahun']) ? (int) $_GET['tahun'] : $y_now;

// Bulan akhir monitoring (otomatis per data tahun)
if ($tahun_filter < $y_now)       $bulan_akhir = 12;
elseif ($tahun_filter === $y_now)  $bulan_akhir = $m_now;
else                               $bulan_akhir = 0;

// Filter kumulatif s.d. bulan
$bulan_kumulatif = isset($_GET['bulan_sd'])
    ? max(1, min(12, (int) $_GET['bulan_sd']))
    : ($bulan_akhir > 0 ? $bulan_akhir : 12);

// ── Label ──────────────────────────────────────────────────────
$BL = ['','Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agt','Sep','Okt','Nov','Des'];
$BN = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];

// ── Tahun tersedia ─────────────────────────────────────────────
$tahun_options = [];
$res = $db->query("SELECT DISTINCT tahun FROM data_nte ORDER BY tahun DESC");
while ($r = $res->fetch_assoc()) $tahun_options[] = (int)$r['tahun'];
if (!in_array($tahun_filter, $tahun_options)) {
    array_unshift($tahun_options, $tahun_filter);
    rsort($tahun_options);
}

// ── Stats tahunan ──────────────────────────────────────────────
$total_nte       = (float) $db->query("SELECT COALESCE(SUM(nte_kth),0) FROM data_nte WHERE tahun=$tahun_filter")->fetch_row()[0];
$total_target    = (float) $db->query("SELECT COALESCE(SUM(target_nte),0) FROM target_nte WHERE tahun=$tahun_filter")->fetch_row()[0];
$total_transaksi = (int)   $db->query("SELECT COUNT(*) FROM data_nte WHERE tahun=$tahun_filter")->fetch_row()[0];
$total_penyuluh  = (int)   $db->query("SELECT COUNT(*) FROM penyuluh WHERE aktif=1")->fetch_row()[0];
$pct_realisasi   = $total_target > 0 ? min($total_nte / $total_target * 100, 999) : 0;

// ── NTE per bulan (untuk chart bar) ───────────────────────────
$nte_bulan = [];
$res = $db->query("SELECT bulan, SUM(nte_kth) as t FROM data_nte WHERE tahun=$tahun_filter GROUP BY bulan ORDER BY bulan");
while ($r = $res->fetch_assoc()) $nte_bulan[(int)$r['bulan']] = (float)$r['t'];
$chart_bar_data = json_encode(array_map(fn($i) => $nte_bulan[$i] ?? 0, range(1,12)));

// ── Kumulatif per bulan (untuk chart line) ────────────────────
$cum = 0;
$kumul_arr = [];
for ($b = 1; $b <= 12; $b++) { $cum += $nte_bulan[$b] ?? 0; $kumul_arr[] = round($cum, 2); }
$chart_kumul_data = json_encode($kumul_arr);

// Target proporsional per bulan
$target_line = [];
for ($b = 1; $b <= 12; $b++) $target_line[] = $total_target > 0 ? round($total_target * $b / 12, 2) : null;
$chart_target_line = json_encode($target_line);

// ── Kumulatif s.d. bulan terpilih ────────────────────────────
$nte_sd_bulan   = (float) $db->query("SELECT COALESCE(SUM(nte_kth),0) FROM data_nte WHERE tahun=$tahun_filter AND bulan<=$bulan_kumulatif")->fetch_row()[0];
$trx_sd_bulan   = (int)   $db->query("SELECT COUNT(*) FROM data_nte WHERE tahun=$tahun_filter AND bulan<=$bulan_kumulatif")->fetch_row()[0];
$target_prop    = $total_target > 0 ? $total_target * $bulan_kumulatif / 12 : 0;
$pct_kumul      = $target_prop > 0 ? min($nte_sd_bulan / $target_prop * 100, 999) : 0;
$label_kumul    = 'Jan–' . $BN[$bulan_kumulatif] . ' ' . $tahun_filter;

// ── NTE per kabupaten ─────────────────────────────────────────
$kab_rows = $db->query("SELECT k.nama_kabupaten, SUM(d.nte_kth) as t FROM data_nte d JOIN kabupaten k ON d.kabupaten_id=k.id WHERE d.tahun=$tahun_filter GROUP BY k.id ORDER BY t DESC")->fetch_all(MYSQLI_ASSOC);
$kab_total = array_sum(array_column($kab_rows, 't'));
$COLORS = ['#3949AB','#B4780A','#146C5C','#7C4DFF','#009688','#FF7043'];
$chart_kab_labels = json_encode(array_column($kab_rows, 'nama_kabupaten'));
$chart_kab_data   = json_encode(array_map(fn($r) => (float)$r['t'], $kab_rows));
$chart_colors     = json_encode($COLORS);

// ── Top penyuluh ──────────────────────────────────────────────
$top_penyuluh = $db->query("
  SELECT p.nama_penyuluh, k.nama_kabupaten, SUM(d.nte_kth) as realisasi,
         COALESCE(t.target_nte,0) as target
  FROM data_nte d
  JOIN penyuluh p ON d.penyuluh_id=p.id
  JOIN kabupaten k ON d.kabupaten_id=k.id
  LEFT JOIN (SELECT penyuluh_id, SUM(target_nte) as target_nte FROM target_nte WHERE tahun=$tahun_filter GROUP BY penyuluh_id) t ON t.penyuluh_id=p.id
  WHERE d.tahun=$tahun_filter
  GROUP BY p.id, p.nama_penyuluh, k.nama_kabupaten, t.target_nte
  ORDER BY SUM(d.nte_kth)/NULLIF(COALESCE(t.target_nte,0),0) DESC, realisasi DESC LIMIT 10
");

// ── Kumulatif per penyuluh ────────────────────────────────────
$kumul_penyuluh = $db->query("
  SELECT p.nama_penyuluh, k.nama_kabupaten,
         COALESCE(SUM(d.nte_kth),0) AS realisasi,
         COALESCE(t.target_nte,0)   AS target_tahunan
  FROM penyuluh p
  JOIN kabupaten k ON p.kabupaten_id=k.id
  LEFT JOIN data_nte d ON d.penyuluh_id=p.id AND d.tahun=$tahun_filter AND d.bulan<=$bulan_kumulatif
  LEFT JOIN (SELECT penyuluh_id, SUM(target_nte) AS target_nte FROM target_nte WHERE tahun=$tahun_filter GROUP BY penyuluh_id) t ON t.penyuluh_id=p.id
  WHERE p.aktif=1
  GROUP BY p.id, p.nama_penyuluh, k.nama_kabupaten, t.target_nte
  ORDER BY COALESCE(SUM(d.nte_kth),0)/NULLIF(COALESCE(t.target_nte,0)*$bulan_kumulatif/12,0) DESC, realisasi DESC
");

require_once 'header.php';
?>
<style>
.db { display:flex; flex-direction:column; gap:22px; max-width:1600px; margin:0 auto; }

/* ── Filter bar ── */
.db-filter { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; }
.db-filter-title h2 { font-size:20px; margin:0 0 2px; }
.db-filter-title p  { font-size:12.5px; color:var(--md-sys-color-on-surface-variant); margin:0; }
.db-filter-pill {
  display:flex; align-items:center; flex-wrap:wrap; gap:8px;
  background:var(--md-sys-color-surface-container-lowest);
  border:1px solid var(--md-sys-color-outline-variant);
  border-radius:20px; padding:5px 16px;
}
.db-filter-pill select {
  border:none; background:transparent; font-family:var(--font-mono);
  font-size:13px; font-weight:600; outline:none; cursor:pointer;
}
.db-filter-sep { color:var(--md-sys-color-outline-variant); }

/* ── Stat grid ── */
.stat-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:16px; }
.stat-card-hd { display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:12px; }
.stat-icon { width:42px; height:42px; border-radius:11px; display:flex; align-items:center; justify-content:center; }
.stat-icon.pri { background:var(--md-sys-color-primary-container); color:var(--md-sys-color-on-primary-container); }
.stat-icon.sec { background:var(--md-sys-color-secondary-container); color:var(--md-sys-color-on-secondary-container); }
.stat-icon.ter { background:var(--md-sys-color-tertiary-container); color:var(--md-sys-color-on-tertiary-container); }
.stat-icon.err { background:var(--md-sys-color-error-container); color:var(--md-sys-color-on-error-container); }
.stat-lbl  { font-size:12px; color:var(--md-sys-color-on-surface-variant); font-weight:500; margin-bottom:3px; }
.stat-val  { font-size:22px; font-weight:700; line-height:1.2; }
.stat-sub  { font-size:11.5px; color:var(--md-sys-color-on-surface-variant); margin-top:5px; }
.prog-track { height:5px; border-radius:99px; background:var(--md-sys-color-surface-container-high); overflow:hidden; margin-top:10px; }
.prog-fill  { height:100%; border-radius:99px; }
.prog-fill.pri { background:var(--md-sys-color-primary); }
.prog-fill.sec { background:var(--md-sys-color-secondary); }
.prog-fill.ter { background:var(--md-sys-color-tertiary); }
.prog-fill.err { background:var(--md-sys-color-error); }

/* ── Chart header ── */
.ch-hd {
  padding:14px 18px; border-bottom:1px solid var(--md-sys-color-outline-variant);
  display:flex; align-items:center; justify-content:space-between;
  background:var(--md-sys-color-surface-container-low);
}
.ch-hd-title { font-size:14px; font-weight:600; display:flex; align-items:center; gap:7px; }
.ch-hd-title .material-symbols-outlined { font-size:19px; color:var(--md-sys-color-primary); }

/* ── 2-col chart grids ── */
.row2 { display:grid; gap:16px; grid-template-columns:1.55fr 1fr; }
.row2b{ display:grid; gap:16px; grid-template-columns:1fr 1.4fr; }

/* ── Kab doughnut legend ── */
.kab-wrap { display:flex; align-items:center; gap:16px; min-height:190px; }
.kab-canvas{ width:165px; height:165px; flex-shrink:0; }
.kab-legend { flex:1; display:flex; flex-direction:column; gap:7px; }
.kab-leg-item { display:flex; align-items:center; gap:7px; font-size:12px; }
.kab-dot { width:9px; height:9px; border-radius:2px; flex-shrink:0; }
.kab-pct { font-family:var(--font-mono); font-size:11.5px; font-weight:600; margin-left:auto; flex-shrink:0; }

/* ── Kumulatif section ── */
.kumul-hd {
  display:flex; align-items:center; gap:10px; margin-bottom:14px;
}
.kumul-icon {
  width:34px; height:34px; border-radius:9px; flex-shrink:0;
  background:var(--md-sys-color-tertiary-container); color:var(--md-sys-color-on-tertiary-container);
  display:flex; align-items:center; justify-content:center;
}
.kumul-stat-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:14px; margin-bottom:16px; }
.kumul-chart-grid{ display:grid; grid-template-columns:1.15fr 1fr; gap:16px; }

/* ── Responsive ── */
@media(max-width:1200px){
  .stat-grid,.kumul-stat-grid { grid-template-columns:repeat(2,1fr); }
  .row2,.row2b,.kumul-chart-grid { grid-template-columns:1fr; }
}
@media(max-width:640px){
  .stat-grid,.kumul-stat-grid { grid-template-columns:1fr; }
  .kab-wrap { flex-direction:column; }
}
</style>

<div class="db">

  <!-- ① Filter Bar -->
  <div class="db-filter">
    <div class="db-filter-title">
      <h2>Overview NTE KTH</h2>
      <p>Monitoring realisasi vs target &mdash; <?=h(APP_BRAND_ORG)?></p>
    </div>
    <form method="GET" class="db-filter-pill">
      <span class="material-symbols-outlined" style="font-size:17px;color:var(--md-sys-color-primary);">calendar_today</span>
      <label for="tf" style="font-size:12px;font-weight:500;color:var(--md-sys-color-on-surface-variant);margin:0;">Tahun</label>
      <select id="tf" name="tahun" onchange="this.form.submit()" style="color:var(--md-sys-color-on-surface);">
        <?php foreach($tahun_options as $ty): ?>
          <option value="<?=$ty?>" <?=$ty===$tahun_filter?'selected':''?>><?=$ty?></option>
        <?php endforeach; ?>
      </select>
      <span class="db-filter-sep">|</span>
      <span class="material-symbols-outlined" style="font-size:17px;color:var(--md-sys-color-tertiary);">stacked_line_chart</span>
      <label for="bs" style="font-size:12px;font-weight:500;color:var(--md-sys-color-on-surface-variant);margin:0;white-space:nowrap;">Kumulatif s.d.</label>
      <select id="bs" name="bulan_sd" onchange="this.form.submit()" style="color:var(--md-sys-color-tertiary);">
        <?php for($bm=1;$bm<=12;$bm++): ?>
          <option value="<?=$bm?>" <?=$bm===$bulan_kumulatif?'selected':''?>><?=$BN[$bm]?></option>
        <?php endfor; ?>
      </select>
    </form>
  </div>

  <!-- ② Stat Cards -->
  <section class="stat-grid">

    <!-- Realisasi NTE -->
    <div class="card">
      <div class="card-body">
        <div class="stat-card-hd">
          <div class="stat-icon pri"><span class="material-symbols-outlined">payments</span></div>
          <span class="badge badge-primary tabular-nums"><?=$tahun_filter?></span>
        </div>
        <div class="stat-lbl">Total Realisasi NTE</div>
        <div class="stat-val tabular-nums"><?=rupiah($total_nte)?></div>
        <div class="stat-sub">dari <strong><?=number_format($total_transaksi,0,',','.')?></strong> transaksi</div>
      </div>
    </div>

    <!-- Target -->
    <div class="card">
      <div class="card-body">
        <div class="stat-card-hd">
          <div class="stat-icon sec"><span class="material-symbols-outlined">ads_click</span></div>
          <span class="badge badge-warning">Target</span>
        </div>
        <div class="stat-lbl">Target NTE Tahunan</div>
        <div class="stat-val tabular-nums"><?=rupiah($total_target)?></div>
        <div style="margin-top:10px;display:flex;justify-content:space-between;align-items:center;font-size:11.5px;">
          <span style="color:var(--md-sys-color-on-surface-variant);">Capaian tahun</span>
          <span style="font-weight:700;font-family:var(--font-mono);color:<?=$pct_realisasi>=100?'var(--md-sys-color-tertiary)':($pct_realisasi>=60?'var(--md-sys-color-secondary)':'var(--md-sys-color-error)')?>;"><?=persen_tanpa_pembulatan($pct_realisasi,1)?></span>
        </div>
        <div class="prog-track"><div class="prog-fill sec" style="width:<?=min($pct_realisasi,100)?>%"></div></div>
      </div>
    </div>

    <!-- Penyuluh aktif -->
    <div class="card">
      <div class="card-body">
        <div class="stat-card-hd">
          <div class="stat-icon ter"><span class="material-symbols-outlined">groups</span></div>
          <span class="badge badge-success">Aktif</span>
        </div>
        <div class="stat-lbl">Penyuluh Aktif</div>
        <div class="stat-val tabular-nums"><?=$total_penyuluh?></div>
        <div class="stat-sub">Wilayah Nganjuk, Jombang, Mojokerto</div>
      </div>
    </div>

    <!-- Kumulatif cepat -->
    <div class="card">
      <div class="card-body">
        <div class="stat-card-hd">
          <div class="stat-icon ter"><span class="material-symbols-outlined">price_check</span></div>
          <span class="badge" style="background:var(--md-sys-color-tertiary-container);color:var(--md-sys-color-on-tertiary-container);font-size:10.5px;">Jan–<?=$BL[$bulan_kumulatif]?></span>
        </div>
        <div class="stat-lbl">Realisasi Kumulatif</div>
        <div class="stat-val tabular-nums" style="font-size:18px;color:var(--md-sys-color-tertiary);"><?=rupiah($nte_sd_bulan)?></div>
        <div style="margin-top:10px;display:flex;justify-content:space-between;align-items:center;font-size:11.5px;">
          <span style="color:var(--md-sys-color-on-surface-variant);">vs target proporsional</span>
          <span style="font-weight:700;font-family:var(--font-mono);color:<?=$pct_kumul>=100?'var(--md-sys-color-tertiary)':($pct_kumul>=60?'var(--md-sys-color-secondary)':'var(--md-sys-color-error)')?>;"><?=persen_tanpa_pembulatan($pct_kumul,1)?></span>
        </div>
        <div class="prog-track"><div class="prog-fill ter" style="width:<?=min($pct_kumul,100)?>%"></div></div>
      </div>
    </div>

  </section>

  <!-- ③ Tren Bulanan + Kabupaten -->
  <section class="row2">

    <!-- Bar chart NTE per bulan -->
    <div class="card" style="overflow:hidden;">
      <div class="ch-hd">
        <div class="ch-hd-title">
          <span class="material-symbols-outlined">trending_up</span>
          Realisasi NTE per Bulan (<?=$tahun_filter?>)
        </div>
      </div>
      <div class="card-body" style="padding:16px 18px;">
        <canvas id="chartBar" style="width:100%;height:200px;max-height:200px;"></canvas>
      </div>
    </div>

    <!-- Donut kabupaten -->
    <div class="card" style="overflow:hidden;">
      <div class="ch-hd">
        <div class="ch-hd-title">
          <span class="material-symbols-outlined">pie_chart</span>
          NTE per Kabupaten
        </div>
      </div>
      <div class="card-body" style="padding:16px 18px;">
        <div class="kab-wrap">
          <div class="kab-canvas"><canvas id="chartKab"></canvas></div>
          <div class="kab-legend">
            <?php foreach($kab_rows as $i => $kab):
              $pct_k = $kab_total > 0 ? $kab['t'] / $kab_total * 100 : 0;
              $col_k = $COLORS[$i % count($COLORS)];
            ?>
            <div class="kab-leg-item">
              <span class="kab-dot" style="background:<?=$col_k?>"></span>
              <span style="flex:1;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?=h($kab['nama_kabupaten'])?></span>
              <span class="kab-pct"><?=number_format($pct_k,1,',','.')?>%</span>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>

  </section>

  <!-- ④ Top 10 Penyuluh -->
  <section>
    <div class="card" style="overflow:hidden;">
      <div class="ch-hd">
        <div class="ch-hd-title">
          <span class="material-symbols-outlined" style="color:var(--md-sys-color-secondary);">emoji_events</span>
          Top 10 Penyuluh — Realisasi vs Target (<?=$tahun_filter?>)
        </div>
        <a href="laporan_penyuluh.php" style="font-size:12px;font-weight:600;color:var(--md-sys-color-primary);text-decoration:none;">Lihat semua →</a>
      </div>
      <div style="overflow-x:auto;">
        <table class="table mb-0" style="font-size:13px;">
          <thead>
            <tr>
              <th style="width:36px;">#</th>
              <th>Penyuluh</th>
              <th>Kabupaten</th>
              <th style="text-align:right;">Realisasi</th>
              <th style="text-align:right;">Target</th>
              <th style="text-align:center;width:80px;">%</th>
            </tr>
          </thead>
          <tbody>
            <?php $idx=1; if($top_penyuluh->num_rows===0): ?>
            <tr><td colspan="6" style="text-align:center;padding:24px;color:var(--md-sys-color-on-surface-variant);">Belum ada data transaksi <?=$tahun_filter?>.</td></tr>
            <?php else: while($row=$top_penyuluh->fetch_assoc()):
              $pct_t = $row['target']>0 ? $row['realisasi']/$row['target']*100 : 0;
              $bc = $pct_t>=100?'badge-success':($pct_t>=75?'badge-primary':($pct_t>=50?'badge-warning':'badge-danger'));
            ?>
            <tr>
              <td class="tabular-nums text-muted"><?=$idx++?></td>
              <td><span style="font-weight:600;" title="<?=h($row['nama_penyuluh'])?>"><?=h($row['nama_penyuluh'])?></span></td>
              <td><span class="badge" style="background:var(--md-sys-color-surface-container);color:var(--md-sys-color-on-surface);border:1px solid var(--md-sys-color-outline-variant);"><?=h($row['nama_kabupaten'])?></span></td>
              <td style="text-align:right;" class="tabular-nums"><strong style="color:var(--md-sys-color-primary);"><?=rupiah($row['realisasi'])?></strong></td>
              <td style="text-align:right;color:var(--md-sys-color-on-surface-variant);" class="tabular-nums"><?=$row['target']>0?rupiah($row['target']):'—'?></td>
              <td style="text-align:center;">
                <?php if($row['target']>0): ?>
                  <span class="badge <?=$bc?> tabular-nums"><?=persen_tanpa_pembulatan($pct_t,1)?></span>
                <?php else: ?>
                  <span style="color:var(--md-sys-color-outline);">—</span>
                <?php endif; ?>
              </td>
            </tr>
            <?php endwhile; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </section>

  <!-- ═══════════════════════════════════════════════════════ -->
  <!-- ⑤ KUMULATIF CAPAIAN s.d. BULAN TERPILIH               -->
  <!-- ═══════════════════════════════════════════════════════ -->
  <section>

    <!-- Header section -->
    <div class="kumul-hd">
      <div class="kumul-icon"><span class="material-symbols-outlined" style="font-size:19px;">stacked_line_chart</span></div>
      <div>
        <div style="font-size:14.5px;font-weight:700;">Kumulatif Capaian Transaksi</div>
        <div style="font-size:12px;color:var(--md-sys-color-on-surface-variant);">Akumulasi realisasi NTE — <strong><?=h($label_kumul)?></strong></div>
      </div>
    </div>

    <!-- 3 stat cards kumulatif -->
    <div class="kumul-stat-grid">

      <div class="card">
        <div class="card-body">
          <div class="stat-card-hd">
            <div class="stat-icon ter"><span class="material-symbols-outlined">price_check</span></div>
            <span class="badge" style="background:var(--md-sys-color-tertiary-container);color:var(--md-sys-color-on-tertiary-container);font-size:10.5px;">Jan–<?=$BN[$bulan_kumulatif]?></span>
          </div>
          <div class="stat-lbl">Realisasi Kumulatif NTE</div>
          <div class="stat-val tabular-nums" style="font-size:18px;color:var(--md-sys-color-tertiary);"><?=rupiah($nte_sd_bulan)?></div>
          <div class="stat-sub">dari <strong><?=number_format($trx_sd_bulan,0,',','.')?></strong> transaksi</div>
        </div>
      </div>

      <div class="card">
        <div class="card-body">
          <div class="stat-card-hd">
            <div class="stat-icon sec"><span class="material-symbols-outlined">target</span></div>
            <span class="badge badge-warning" style="font-size:10.5px;"><?=$bulan_kumulatif?>/12 bulan</span>
          </div>
          <div class="stat-lbl">Target Proporsional</div>
          <div class="stat-val tabular-nums" style="font-size:18px;"><?=rupiah($target_prop)?></div>
          <div class="stat-sub"><?=$bulan_kumulatif?>/12 × target tahunan</div>
        </div>
      </div>

      <div class="card">
        <div class="card-body">
          <?php
          $ic = $pct_kumul>=100?'ter':($pct_kumul>=60?'sec':'err');
          $bc = $pct_kumul>=100?'badge-success':($pct_kumul>=60?'badge-warning':'badge-danger');
          $vc = $pct_kumul>=100?'var(--md-sys-color-tertiary)':($pct_kumul>=60?'var(--md-sys-color-secondary)':'var(--md-sys-color-error)');
          ?>
          <div class="stat-card-hd">
            <div class="stat-icon <?=$ic?>"><span class="material-symbols-outlined">percent</span></div>
            <span class="badge <?=$bc?>" style="font-size:10.5px;">Capaian</span>
          </div>
          <div class="stat-lbl">% Realisasi vs Target Proporsional</div>
          <div class="stat-val tabular-nums" style="font-size:26px;color:<?=$vc?>;"><?=persen_tanpa_pembulatan($pct_kumul,1)?></div>
          <div class="prog-track"><div class="prog-fill <?=$ic?>" style="width:<?=min($pct_kumul,100)?>%"></div></div>
        </div>
      </div>

    </div>

    <!-- Chart line + Tabel per penyuluh -->
    <div class="kumul-chart-grid">

      <!-- Chart line kumulatif -->
      <div class="card" style="overflow:hidden;">
        <div class="ch-hd">
          <div class="ch-hd-title">
            <span class="material-symbols-outlined" style="color:var(--md-sys-color-tertiary);">show_chart</span>
            Akumulasi NTE vs Target Proporsional (<?=$tahun_filter?>)
          </div>
        </div>
        <div class="card-body" style="padding:16px 18px;">
          <canvas id="chartLine" style="width:100%;height:220px;max-height:220px;"></canvas>
        </div>
      </div>

      <!-- Tabel kumulatif per penyuluh -->
      <div class="card" style="overflow:hidden;">
        <div class="ch-hd">
          <div class="ch-hd-title">
            <span class="material-symbols-outlined" style="color:var(--md-sys-color-tertiary);">leaderboard</span>
            Per Penyuluh — <?=h($label_kumul)?>
          </div>
        </div>
        <div style="overflow-x:auto;max-height:310px;overflow-y:auto;">
          <table class="table mb-0" style="font-size:12.5px;">
            <thead style="position:sticky;top:0;background:var(--md-sys-color-surface-container-low);z-index:1;">
              <tr>
                <th>#</th>
                <th>Penyuluh</th>
                <th style="text-align:right;">Realisasi</th>
                <th style="text-align:right;">Target Proporsional</th>
                <th style="text-align:center;width:66px;">%</th>
              </tr>
            </thead>
            <tbody>
              <?php $ki=1; while($kr=$kumul_penyuluh->fetch_assoc()):
                $tp = $kr['target_tahunan']>0 ? $kr['target_tahunan']*$bulan_kumulatif/12 : 0;
                $pp = $tp>0 ? min($kr['realisasi']/$tp*100,999) : 0;
                $bp = $pp>=100?'badge-success':($pp>=60?'badge-warning':'badge-danger');
              ?>
              <tr>
                <td class="tabular-nums text-muted"><?=$ki++?></td>
                <td>
                  <div style="font-weight:600;max-width:155px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" title="<?=h($kr['nama_penyuluh'])?>"><?=h($kr['nama_penyuluh'])?></div>
                  <div style="font-size:11px;color:var(--md-sys-color-on-surface-variant);"><?=h($kr['nama_kabupaten'])?></div>
                </td>
                <td style="text-align:right;" class="tabular-nums">
                  <strong style="color:<?=$kr['realisasi']>0?'var(--md-sys-color-tertiary)':'var(--md-sys-color-outline)'?>;"><?=$kr['realisasi']>0?rupiah($kr['realisasi']):'—'?></strong>
                </td>
                <td style="text-align:right;color:var(--md-sys-color-on-surface-variant);" class="tabular-nums"><?=$tp>0?rupiah($tp):'—'?></td>
                <td style="text-align:center;">
                  <?php if($tp>0): ?>
                    <span class="badge <?=$bp?> tabular-nums"><?=persen_tanpa_pembulatan($pp,1)?></span>
                  <?php else: ?>
                    <span style="color:var(--md-sys-color-outline);">—</span>
                  <?php endif; ?>
                </td>
              </tr>
              <?php endwhile; ?>
            </tbody>
          </table>
        </div>
      </div>

    </div>
  </section>

</div><!-- .db -->

<?php
$extraJS = <<<JS
<script>
const fmtRupiah = v => {
  const n = Number(v)||0;
  return 'Rp ' + Math.trunc(n).toLocaleString('id-ID');
};
const fmtShort = v => {
  const n = Number(v)||0;
  if(n>=1e12) return 'Rp '+(n/1e12).toFixed(1)+' T';
  if(n>=1e9)  return 'Rp '+(n/1e9).toFixed(1)+' M';
  if(n>=1e6)  return 'Rp '+(n/1e6).toFixed(1)+' jt';
  return 'Rp '+n.toLocaleString('id-ID');
};
const tip = {
  backgroundColor:'#1B1B21', titleColor:'#fff', bodyColor:'#DEE1FF',
  borderColor:'#3949AB', borderWidth:1, padding:10, cornerRadius:8,
  bodyFont:{family:"'Roboto Mono',monospace",size:12},
  callbacks:{label:c=>' '+fmtRupiah(c.raw)}
};
const BL = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agt','Sep','Okt','Nov','Des'];

// ── 1. Bar: NTE per Bulan ──────────────────────────────────────
const elBar = document.getElementById('chartBar');
if(elBar){
  new Chart(elBar, {
    type:'bar',
    data:{
      labels: BL,
      datasets:[{
        label:'Realisasi NTE',
        data: {$chart_bar_data},
        backgroundColor:'rgba(57,73,171,0.18)',
        borderColor:'#3949AB', borderWidth:2, borderRadius:7,
        hoverBackgroundColor:'#3949AB'
      }]
    },
    options:{
      responsive:false, maintainAspectRatio:false,
      plugins:{legend:{display:false}, tooltip:tip},
      scales:{
        y:{ticks:{callback:fmtShort,font:{family:"'Roboto Mono',monospace",size:10},color:'#46464F'},grid:{color:'#E9E7F0'}},
        x:{ticks:{font:{size:11},color:'#46464F'},grid:{display:false}}
      }
    }
  });
}

// ── 2. Doughnut: NTE per Kabupaten ────────────────────────────
const elKab = document.getElementById('chartKab');
if(elKab){
  new Chart(elKab, {
    type:'doughnut',
    data:{
      labels: {$chart_kab_labels},
      datasets:[{data:{$chart_kab_data},backgroundColor:{$chart_colors},borderWidth:2,borderColor:'#fff',hoverOffset:4}]
    },
    options:{
      responsive:true, maintainAspectRatio:false, cutout:'68%',
      plugins:{legend:{display:false}, tooltip:{...tip,callbacks:{label:c=>' '+c.label+': '+fmtRupiah(c.raw)}}}
    }
  });
}

// ── 3. Line: Kumulatif NTE vs Target Proporsional ────────────
const elLine = document.getElementById('chartLine');
if(elLine){
  const kBulan = {$bulan_kumulatif};
  const kData  = {$chart_kumul_data};
  const tData  = {$chart_target_line};

  const ptColors = kData.map((_,i)=> i < kBulan ? 'rgba(20,108,92,0.85)' : 'rgba(180,180,180,0.4)');
  const ptRadius = kData.map((_,i)=> i===kBulan-1 ? 7 : (i<kBulan ? 4 : 2));

  new Chart(elLine, {
    type:'line',
    data:{
      labels: BL,
      datasets:[
        {
          label:'Realisasi Kumulatif',
          data: kData,
          borderColor:'#146C5C', backgroundColor:'rgba(20,108,92,0.08)',
          borderWidth:2.5, fill:true, tension:0.35,
          pointBackgroundColor:ptColors, pointRadius:ptRadius, pointHoverRadius:8
        },
        {
          label:'Target Proporsional',
          data: tData,
          borderColor:'#B4780A', borderDash:[6,4], borderWidth:2,
          fill:false, tension:0, pointRadius:0, pointHoverRadius:6,
          pointBackgroundColor:'#B4780A'
        }
      ]
    },
    options:{
      responsive:false, maintainAspectRatio:false,
      interaction:{mode:'index',intersect:false},
      plugins:{
        legend:{display:true,position:'top',labels:{font:{size:11},boxWidth:12,padding:10}},
        tooltip:{...tip,callbacks:{label:c=>' '+c.dataset.label+': '+fmtRupiah(c.raw)}}
      },
      scales:{
        y:{ticks:{callback:fmtShort,font:{family:"'Roboto Mono',monospace",size:10},color:'#46464F'},grid:{color:'#E9E7F0'}},
        x:{ticks:{font:{size:11},color:(v)=>v.index<kBulan?'#1B1B21':'#AAAAAA'},grid:{display:false}}
      }
    }
  });
}
</script>
JS;

require_once 'footer.php';
?>
