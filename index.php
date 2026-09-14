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
$total_penyuluh  = (int)   $db->query("SELECT COUNT(*) FROM penyuluh WHERE aktif=1")->fetch_row()[0];
$pct_realisasi   = $total_target > 0 ? min($total_nte / $total_target * 100, 999) : 0;

// ── NTE per bulan (untuk chart bar) ───────────────────────────
$nte_bulan = [];
$res = $db->query("SELECT bulan, SUM(nte_kth) as t FROM data_nte WHERE tahun=$tahun_filter GROUP BY bulan ORDER BY bulan");
while ($r = $res->fetch_assoc()) $nte_bulan[(int)$r['bulan']] = (float)$r['t'];

// Target linear per bulan — SATU-SATUNYA sumber angka target/bulan,
// dipakai chart (Perbaikan 1) dan tabel Capaian per Bulan di bawah.
$target_bulanan = $total_target > 0 ? $total_target / 12 : 0;
$chart_bar_data = json_encode(array_map(
    fn($i) => $i <= $bulan_akhir ? ($nte_bulan[$i] ?? 0) : null,
    range(1, 12)
));
$chart_target_data = json_encode(array_fill(0, 12, $target_bulanan));

// Warna bar: bulan s.d. periode berjalan normal, bulan berikutnya abu-abu "belum berjalan"
$bar_colors = []; $bar_borders = []; $bar_hover = [];
for ($i = 1; $i <= 12; $i++) {
    if ($i <= $bulan_akhir) {
        $bar_colors[]  = 'rgba(57,73,171,0.18)';
        $bar_borders[] = '#3949AB';
        $bar_hover[]   = '#3949AB';
    } else {
        $bar_colors[]  = 'rgba(170,170,185,0.10)';
        $bar_borders[] = 'rgba(170,170,185,0.55)';
        $bar_hover[]   = 'rgba(170,170,185,0.35)';
    }
}
$chart_bar_colors  = json_encode($bar_colors);
$chart_bar_borders = json_encode($bar_borders);
$chart_bar_hover   = json_encode($bar_hover);

// ── Kumulatif s.d. bulan terpilih ────────────────────────────
$nte_sd_bulan   = (float) $db->query("SELECT COALESCE(SUM(nte_kth),0) FROM data_nte WHERE tahun=$tahun_filter AND bulan<=$bulan_kumulatif")->fetch_row()[0];
$trx_sd_bulan   = (int)   $db->query("SELECT COUNT(*) FROM data_nte WHERE tahun=$tahun_filter AND bulan<=$bulan_kumulatif")->fetch_row()[0];

// ── Sisa target (Target Tahunan − Realisasi Kumulatif) ───────
$sisa_target = $total_target - $nte_sd_bulan;

// ── Capaian per bulan (realisasi + kumulatif; tanpa target linear) ───
$trx_bulan = [];
$res = $db->query("SELECT bulan, COUNT(*) AS c FROM data_nte WHERE tahun=$tahun_filter GROUP BY bulan");
while ($r = $res->fetch_assoc()) {
    $trx_bulan[(int) $r['bulan']] = (int) $r['c'];
}
$db_kum = 0.0;
$db_bulanan = [];
for ($bi = 1; $bi <= 12; $bi++) {
    $rBulan = $nte_bulan[$bi] ?? 0;
    $db_kum += $rBulan;
    // "Berjalan" murni dari tanggal sistem (via $bulan_akhir), bukan dari
    // ada/tidaknya data — supaya konsisten walau bulan lama datanya kosong.
    $berjalan = $bi <= $bulan_akhir;
    $kumT = $target_bulanan * $bi;
    $db_bulanan[] = [
        'bulan' => $bi,
        'realisasi' => $rBulan,
        'trx' => $trx_bulan[$bi] ?? 0,
        'kum_realisasi' => $db_kum,
        'kum_target' => $kumT,
        'pct' => $kumT > 0 ? $db_kum / $kumT * 100 : null,
        'berjalan' => $berjalan,
    ];
}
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

/* ── Responsive ── */
@media(max-width:1200px){
  .stat-grid { grid-template-columns:repeat(2,1fr); }
  .row2,.row2b { grid-template-columns:1fr; }
}
@media(max-width:640px){
  .stat-grid { grid-template-columns:1fr; }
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

    <!-- 1. Total Realisasi NTE (kumulatif s.d. bulan terpilih) -->
    <div class="card">
      <div class="card-body">
        <div class="stat-card-hd">
          <div class="stat-icon pri"><span class="material-symbols-outlined">payments</span></div>
          <span class="badge" style="background:var(--md-sys-color-tertiary-container);color:var(--md-sys-color-on-tertiary-container);font-size:10.5px;">Jan–<?=$BL[$bulan_kumulatif]?></span>
        </div>
        <div class="stat-lbl">Total Realisasi NTE</div>
        <div class="stat-val tabular-nums" style="color:var(--md-sys-color-primary);"><?=rupiah($nte_sd_bulan)?></div>
        <div class="stat-sub">dari <strong><?=number_format($trx_sd_bulan,0,',','.')?></strong> transaksi</div>
      </div>
    </div>

    <!-- 2. Sisa Target -->
    <div class="card">
      <div class="card-body">
        <div class="stat-card-hd">
          <div class="stat-icon err"><span class="material-symbols-outlined">hourglass_bottom</span></div>
          <span class="badge" style="background:var(--md-sys-color-error-container);color:var(--md-sys-color-on-error-container);">Sisa</span>
        </div>
        <div class="stat-lbl">Sisa Target NTE</div>
        <div class="stat-val tabular-nums"><?=rupiah($sisa_target)?></div>
        <div class="stat-sub">Target tahunan &minus; realisasi kumulatif s.d. <?=$BN[$bulan_kumulatif]?></div>
      </div>
    </div>

    <!-- 3. Target -->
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
          <span style="font-weight:700;font-family:var(--font-mono);color:var(--md-sys-color-secondary);"><?=persen_tanpa_pembulatan($pct_realisasi,1)?></span>
        </div>
        <div class="prog-track"><div class="prog-fill sec" style="width:<?=min($pct_realisasi,100)?>%"></div></div>
        <div style="font-size:11px;color:var(--md-sys-color-on-surface-variant);margin-top:6px;line-height:1.35;">Realisasi ÷ target tahunan (target musiman, tidak dibagi per bulan)</div>
      </div>
    </div>

    <!-- 4. Penyuluh aktif -->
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

  <!-- ③b Capaian per Bulan -->
  <section>
    <div class="card" style="overflow:hidden;">
      <div class="ch-hd">
        <div class="ch-hd-title">
          <span class="material-symbols-outlined" style="color:var(--md-sys-color-tertiary);">calendar_month</span>
          Capaian per Bulan (<?=$tahun_filter?>)
        </div>
        <a href="laporan_bulanan.php?tahun=<?=$tahun_filter?>" style="font-size:12px;font-weight:600;color:var(--md-sys-color-primary);text-decoration:none;">Lihat detail →</a>
      </div>
      <div style="overflow-x:auto;">
        <table class="table mb-0" style="font-size:12.5px;">
          <thead>
            <tr>
              <th style="width:90px;">Bulan</th>
              <th style="text-align:right;">Transaksi</th>
              <th style="text-align:right;">Realisasi</th>
              <th style="text-align:right;">Kum. Realisasi</th>
              <th style="text-align:right;">Kum. Target</th>
              <th style="min-width:150px;">Capaian Kum.</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach($db_bulanan as $br):
              $future = !$br['berjalan'];
              $pct_b = (!$future && $br['pct'] !== null) ? $br['pct'] : null;
              $bc_b = $pct_b===null?'':($pct_b>=100?'badge-success':($pct_b>=75?'badge-primary':($pct_b>=50?'badge-warning':'badge-danger')));
              $bar_c = $pct_b===null?'var(--md-sys-color-outline)':($pct_b>=100?'var(--md-sys-color-tertiary)':($pct_b>=75?'var(--md-sys-color-primary)':($pct_b>=50?'var(--md-sys-color-secondary)':'var(--md-sys-color-error)')));
              $dash = '<span style="color:var(--md-sys-color-outline);">—</span>';
            ?>
            <tr style="<?=$future?'opacity:.55;':''?>">
              <td><span style="font-weight:600;"><?=$BL[$br['bulan']]?></span><?=$future?' <span class="badge" style="background:var(--md-sys-color-surface-container-high);color:var(--md-sys-color-on-surface-variant);font-size:10px;">belum berjalan</span>':''?></td>
              <td style="text-align:right;" class="tabular-nums text-muted"><?=$future?'—':number_format($br['trx'], 0, ',', '.')?></td>
              <td style="text-align:right;" class="tabular-nums"><?=$future?$dash:rupiah($br['realisasi'])?></td>
              <td style="text-align:right;" class="tabular-nums text-muted"><?=$future?$dash:rupiah($br['kum_realisasi'])?></td>
              <td style="text-align:right;" class="tabular-nums text-muted"><?=$total_target>0?rupiah($br['kum_target']):'—'?></td>
              <td>
                <?php if($pct_b!==null): ?>
                  <div class="d-flex align-items-center gap-2">
                    <div class="prog-track" style="flex:1;margin-top:0;"><div class="prog-fill" style="width:<?=min($pct_b,100)?>%;background:<?=$bar_c?>;"></div></div>
                    <span class="badge <?=$bc_b?> tabular-nums"><?=persen_tanpa_pembulatan($pct_b,1)?></span>
                  </div>
                <?php else: ?>
                  <?=$dash?>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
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
              <th style="text-align:right;">Kontribusi</th>
              <th style="text-align:center;width:130px;">%</th>
            </tr>
          </thead>
          <tbody>
            <?php $idx=1; if($top_penyuluh->num_rows===0): ?>
            <tr><td colspan="7" style="text-align:center;padding:24px;color:var(--md-sys-color-on-surface-variant);">Belum ada data transaksi <?=$tahun_filter?>.</td></tr>
            <?php else: while($row=$top_penyuluh->fetch_assoc()):
              $pct_t = $row['target']>0 ? $row['realisasi']/$row['target']*100 : 0;
              $bc = $pct_t>=100?'badge-success':($pct_t>=75?'badge-primary':($pct_t>=50?'badge-warning':'badge-danger'));
              // Kontribusi thd total realisasi tahun berjalan (bukan thd target).
              $kontribusi = $total_nte > 0 ? $row['realisasi']/$total_nte*100 : 0;
              $cekData = $row['target'] > 0 && $pct_t > 200;
            ?>
            <tr>
              <td class="tabular-nums text-muted"><?=$idx++?></td>
              <td><span style="font-weight:600;" title="<?=h($row['nama_penyuluh'])?>"><?=h($row['nama_penyuluh'])?></span></td>
              <td><span class="badge" style="background:var(--md-sys-color-surface-container);color:var(--md-sys-color-on-surface);border:1px solid var(--md-sys-color-outline-variant);"><?=h($row['nama_kabupaten'])?></span></td>
              <td style="text-align:right;" class="tabular-nums"><strong style="color:var(--md-sys-color-primary);"><?=rupiah($row['realisasi'])?></strong></td>
              <td style="text-align:right;color:var(--md-sys-color-on-surface-variant);" class="tabular-nums"><?=$row['target']>0?rupiah($row['target']):'—'?></td>
              <td style="text-align:right;" class="tabular-nums text-muted"><?=persen_tanpa_pembulatan($kontribusi,1)?></td>
              <td style="text-align:center;">
                <?php if($row['target']>0): ?>
                  <span class="badge <?=$bc?> tabular-nums"><?=persen_tanpa_pembulatan($pct_t,1)?></span>
                  <?php if($cekData): ?>
                    <span class="badge badge-warning tabular-nums" title="Capaian >200% — kemungkinan anomali input target, cek manual">cek data</span>
                  <?php endif; ?>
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
  const bulanAkhir = {$bulan_akhir};
  new Chart(elBar, {
    type:'bar',
    data:{
      labels: BL,
      datasets:[{
        label:'Realisasi',
        data: {$chart_bar_data},
        backgroundColor: {$chart_bar_colors},
        borderColor: {$chart_bar_borders}, borderWidth:2, borderRadius:7,
        hoverBackgroundColor: {$chart_bar_hover}
      },{
        type:'line',
        label:'Target',
        data: {$chart_target_data},
        borderColor:'#B4780A', backgroundColor:'#B4780A',
        borderWidth:2, tension:0, fill:false,
        pointRadius:3, pointHoverRadius:5, pointStyle:'circle'
      }]
    },
    options:{
      responsive:false, maintainAspectRatio:false,
      interaction:{mode:'index',intersect:false},
      plugins:{
        legend:{display:true,position:'bottom',labels:{font:{size:11},boxWidth:14,usePointStyle:true}},
        tooltip:{...tip,mode:'index',callbacks:{
          label:c=>{
            if(c.dataset.label==='Target') return ' Target: '+fmtRupiah(c.raw);
            if(c.dataIndex>=bulanAkhir) return ' Realisasi: Belum berjalan';
            return ' Realisasi: '+fmtRupiah(c.raw);
          }
        }}
      },
      scales:{
        y:{ticks:{callback:fmtShort,font:{family:"'Roboto Mono',monospace",size:10},color:'#46464F'},grid:{color:'#E9E7F0'}},
        x:{ticks:{font:{size:11},color:(v)=>v.index>=bulanAkhir?'#AAAAAA':'#46464F'},grid:{display:false}}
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

</script>
JS;

require_once 'footer.php';
?>
