<?php
$appLogoPath = __DIR__ . '/' . APP_LOGO;
$appLogoOk = is_file($appLogoPath);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= isset($pageTitle) ? h($pageTitle) . ' - ' : '' ?><?= h(APP_NAME) ?> - <?= h(APP_BRAND_ORG) ?></title>
  <meta name="description" content="<?= h(APP_NAME . ' ' . APP_BRAND_ORG . ' - ' . APP_BRAND_PARENT) ?>">
  <?php if ($appLogoOk): ?>
  <link rel="icon" type="image/png" href="<?= h(APP_LOGO) ?>">
  <link rel="apple-touch-icon" href="<?= h(APP_LOGO) ?>">
  <?php endif; ?>

  <!-- Google Fonts: Roboto, Roboto Flex, Roboto Mono -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Roboto+Flex:opsz,wght@8..144,400;500;600;700&family=Roboto+Mono:wght@400;500;600;700&family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">

  <!-- Material Symbols Outlined -->
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,300..500,0..1,0" />

  <!-- Material Web Components (ESM Module in <head>) -->
  <script type="module">
    import 'https://esm.run/@material/web/all.js';
  </script>

  <!-- Bootstrap 5 CSS & App CSS with Cache Buster -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="stylesheet" href="assets/app.css?v=<?= filemtime(__DIR__ . '/assets/app.css') ?>">

  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
</head>
<body>

<!-- Sidebar Nav Rail -->
<nav id="sidebar">
  <div class="sidebar-brand">
    <div class="d-flex gap-3 align-items-start">
      <?php if ($appLogoOk): ?>
      <div class="brand-logo-wrap">
        <img src="<?= h(APP_LOGO) ?>" alt="<?= h(APP_BRAND_ORG) ?>" class="brand-logo-img" width="68" height="48" loading="eager" decoding="async">
      </div>
      <?php else: ?>
      <div class="brand-icon flex-shrink-0">
        <span class="material-symbols-outlined" style="font-size:24px;">forest</span>
      </div>
      <?php endif; ?>
      <div class="min-w-0">
        <div class="brand-org-title">Cabang Dinas Kehutanan</div>
        <div class="brand-org-sub">Wilayah Nganjuk</div>
        <h6 class="brand-app mb-0"><?= h(APP_NAME) ?></h6>
        <small><?= h(APP_BRAND_PARENT) ?></small>
      </div>
    </div>
  </div>

  <div class="sidebar-nav">
    <div class="nav-section-label">Menu Utama</div>
    <a href="index.php" class="nav-link <?= (basename($_SERVER['PHP_SELF'])=='index.php')?'active':'' ?>">
      <span class="material-symbols-outlined">dashboard</span>
      <span>Dashboard</span>
    </a>

    <div class="nav-section-label mt-2">Laporan</div>
    <a href="laporan_penyuluh.php" class="nav-link <?= (basename($_SERVER['PHP_SELF'])=='laporan_penyuluh.php')?'active':'' ?>">
      <span class="material-symbols-outlined">groups</span>
      <span>Status Penyuluh</span>
    </a>
    <a href="laporan_produk.php" class="nav-link <?= (basename($_SERVER['PHP_SELF'])=='laporan_produk.php')?'active':'' ?>">
      <span class="material-symbols-outlined">category</span>
      <span>Realisasi per Produk</span>
    </a>
    <a href="laporan_realisasi_penyuluh.php" class="nav-link <?= (basename($_SERVER['PHP_SELF'])=='laporan_realisasi_penyuluh.php')?'active':'' ?>">
      <span class="material-symbols-outlined">person_celebrate</span>
      <span>Realisasi per Penyuluh</span>
    </a>
    <a href="laporan_kth.php" class="nav-link <?= (basename($_SERVER['PHP_SELF'])=='laporan_kth.php')?'active':'' ?>">
      <span class="material-symbols-outlined">forest</span>
      <span>Realisasi per KTH</span>
    </a>
    <a href="laporan_bulanan.php" class="nav-link <?= (basename($_SERVER['PHP_SELF'])=='laporan_bulanan.php')?'active':'' ?>">
      <span class="material-symbols-outlined">calendar_month</span>
      <span>Capaian per Bulan</span>
    </a>
    <a href="transaksi.php" class="nav-link <?= (basename($_SERVER['PHP_SELF'])=='transaksi.php')?'active':'' ?>">
      <span class="material-symbols-outlined">receipt_long</span>
      <span>Detail Transaksi</span>
    </a>

    <div class="nav-section-label mt-2">Master Data</div>
    <a href="import.php" class="nav-link <?= (basename($_SERVER['PHP_SELF'])=='import.php')?'active':'' ?>">
      <span class="material-symbols-outlined">upload_file</span>
      <span>Import Data</span>
    </a>
    <a href="target.php" class="nav-link <?= (basename($_SERVER['PHP_SELF'])=='target.php')?'active':'' ?>">
      <span class="material-symbols-outlined">ads_click</span>
      <span>Input Target NTE</span>
    </a>
    <a href="import_target.php" class="nav-link <?= (basename($_SERVER['PHP_SELF'])=='import_target.php')?'active':'' ?>">
      <span class="material-symbols-outlined">table_view</span>
      <span>Import Target</span>
    </a>
    <a href="master_penyuluh.php" class="nav-link <?= (basename($_SERVER['PHP_SELF'])=='master_penyuluh.php')?'active':'' ?>">
      <span class="material-symbols-outlined">badge</span>
      <span>Master Penyuluh</span>
    </a>
    <a href="merge_penyuluh.php" class="nav-link <?= (basename($_SERVER['PHP_SELF'])=='merge_penyuluh.php')?'active':'' ?>">
      <span class="material-symbols-outlined">merge</span>
      <span>Gabung Duplikat</span>
    </a>
    <a href="bersih_penyuluh.php" class="nav-link <?= (basename($_SERVER['PHP_SELF'])=='bersih_penyuluh.php')?'active':'' ?>">
      <span class="material-symbols-outlined">person_remove</span>
      <span>Bersihkan Penyuluh</span>
    </a>
  </div>

  <div class="sidebar-footer">
    <div style="font-weight:600;color:var(--md-sys-color-on-surface);"><?= h(APP_BRAND_ORG) ?></div>
    <div style="font-size:10px;color:var(--md-sys-color-on-surface-variant);"><?= h(APP_BRAND_PARENT) ?></div>
    <div class="mt-1" style="font-size:10px;color:var(--md-sys-color-outline);">&copy; <?= date('Y') ?> &mdash; <?= h(APP_NAME) ?></div>
  </div>
</nav>
<div class="sidebar-backdrop" id="sidebarBackdrop" aria-hidden="true"></div>

<!-- Topbar -->
<header id="topbar">
  <div class="d-flex align-items-center gap-3 min-w-0">
    <button type="button" class="btn topbar-menu-btn d-lg-none" id="sidebarToggle" aria-label="Buka menu" aria-controls="sidebar" aria-expanded="false">
      <span class="material-symbols-outlined" style="font-size:20px;">menu</span>
    </button>
    <div class="min-w-0">
      <h1 class="page-title"><?= isset($pageTitle) ? h($pageTitle) : 'Dashboard' ?></h1>
      <div class="topbar-brand-line d-none d-md-block"><?= h(APP_BRAND_ORG) ?> &mdash; <?= h(APP_NAME) ?></div>
    </div>
  </div>

  <div class="d-flex align-items-center gap-3">
    <span class="badge" style="background:var(--md-sys-color-surface-container);color:var(--md-sys-color-on-surface-variant);font-weight:500;padding:6px 12px;">
      <span class="material-symbols-outlined me-1" style="font-size:14px;">calendar_today</span><?= date('d M Y') ?>
    </span>
    <div class="topbar-user">
      <div class="user-avatar">
        <span class="material-symbols-outlined">person</span>
      </div>
      <span style="font-size:13px;font-weight:600;color:var(--md-sys-color-on-surface);">Admin</span>
    </div>
  </div>
</header>

<!-- Main Content -->
<main id="main-content">
