<?php
require_once 'config.php';
$pageTitle = 'Master Penyuluh';
$db = getDB();

$msg = ''; $msgType = '';

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add_penyuluh') {
        $nama = trim((string) ($_POST['nama_penyuluh'] ?? ''));
        $kab_id = (int)$_POST['kabupaten_id'];
        if (!$nama || !$kab_id) {
            $msg = 'Nama penyuluh dan kabupaten wajib diisi.'; $msgType = 'danger';
        } else {
            $stmt = $db->prepare("SELECT id FROM penyuluh WHERE nama_penyuluh=? AND kabupaten_id=?");
            $stmt->bind_param('si', $nama, $kab_id);
            $stmt->execute();
            $check = $stmt->get_result();
            if ($check->num_rows > 0) {
                $msg = 'Penyuluh dengan nama tersebut sudah ada di kabupaten ini.'; $msgType = 'warning';
            } else {
                $stmt = $db->prepare("INSERT INTO penyuluh (nama_penyuluh, kabupaten_id) VALUES (?, ?)");
                $stmt->bind_param('si', $nama, $kab_id);
                $stmt->execute();
                $msg = 'Penyuluh berhasil ditambahkan.'; $msgType = 'success';
            }
        }
    } elseif ($action === 'edit_penyuluh') {
        $id = (int)$_POST['penyuluh_id'];
        $nama = trim((string) ($_POST['nama_penyuluh'] ?? ''));
        $kab_id = (int)$_POST['kabupaten_id'];
        $aktif = isset($_POST['aktif']) ? 1 : 0;
        if (!$id || !$nama || !$kab_id) {
            $msg = 'Nama penyuluh dan kabupaten wajib diisi.'; $msgType = 'danger';
        } else {
            $stmt = $db->prepare("UPDATE penyuluh SET nama_penyuluh=?, kabupaten_id=?, aktif=? WHERE id=?");
            $stmt->bind_param('siii', $nama, $kab_id, $aktif, $id);
            $stmt->execute();
            $msg = 'Data penyuluh berhasil diperbarui.'; $msgType = 'success';
        }
    } elseif ($action === 'delete_penyuluh') {
        $id = (int)$_POST['penyuluh_id'];
        $stmt = $db->prepare("SELECT COUNT(*) as c FROM data_nte WHERE penyuluh_id=?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $cek = $stmt->get_result()->fetch_assoc()['c'];
        if ($cek > 0) {
            $msg = "Tidak bisa dihapus, penyuluh memiliki $cek data NTE. Nonaktifkan saja."; $msgType = 'warning';
        } else {
            $stmt = $db->prepare("DELETE FROM penyuluh WHERE id=?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $msg = 'Penyuluh berhasil dihapus.'; $msgType = 'success';
        }
    }
}

$kab_filter = isset($_GET['kab_id']) ? (int)$_GET['kab_id'] : 0;
$search = isset($_GET['search']) ? trim((string) $_GET['search']) : '';

// Query daftar kabupaten untuk dropdown filter & modal
$kabupaten_list = $db->query("SELECT id, nama_kabupaten FROM kabupaten ORDER BY nama_kabupaten");

$whereParts = [];
$types = '';
$params = [];
if ($kab_filter) {
    $whereParts[] = 'p.kabupaten_id=?';
    $types .= 'i';
    $params[] = $kab_filter;
}
if ($search !== '') {
    $whereParts[] = 'p.nama_penyuluh LIKE ?';
    $types .= 's';
    $params[] = '%' . $search . '%';
}
$whereSql = $whereParts ? ' AND ' . implode(' AND ', $whereParts) : '';

$sqlPenyuluh = "
    SELECT p.id, p.nama_penyuluh, p.aktif, p.created_at,
           k.id as kab_id, k.nama_kabupaten,
           (SELECT COUNT(*) FROM data_nte WHERE penyuluh_id=p.id) as jumlah_data,
           (SELECT COALESCE(SUM(nte_kth),0) FROM data_nte WHERE penyuluh_id=p.id) as total_nte
    FROM penyuluh p
    JOIN kabupaten k ON p.kabupaten_id=k.id
    WHERE 1=1 $whereSql
    ORDER BY k.nama_kabupaten, p.nama_penyuluh
";
$stmt = $db->prepare($sqlPenyuluh);
bind_statement_params($stmt, $types, $params);
$stmt->execute();
$penyuluh_list = $stmt->get_result();

// Aggregate stats
$statTotalPenyuluh = (int)$db->query("SELECT COUNT(*) FROM penyuluh")->fetch_row()[0];
$statPenyuluhAktif = (int)$db->query("SELECT COUNT(*) FROM penyuluh WHERE aktif=1")->fetch_row()[0];
$statPenyuluhNonaktif = (int)$db->query("SELECT COUNT(*) FROM penyuluh WHERE aktif=0")->fetch_row()[0];
$statTotalNte = (float)$db->query("SELECT COALESCE(SUM(nte_kth), 0) FROM data_nte")->fetch_row()[0];

require_once 'header.php';
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
  <div>
    <h2 class="page-title" style="font-size:20px;margin-bottom:2px;">Master Data Penyuluh</h2>
    <p class="text-muted mb-0" style="font-size:12.5px;">Kelola data penyuluh kehutanan, penugasan wilayah kabupaten, dan status keaktifan.</p>
  </div>
  <div class="d-flex gap-2">
    <a href="merge_penyuluh.php" class="btn btn-outline-warning btn-sm">
      <span class="material-symbols-outlined" style="font-size:18px;">merge</span>
      Gabung Duplikat
    </a>
    <a href="bersih_penyuluh.php" class="btn btn-outline-danger btn-sm">
      <span class="material-symbols-outlined" style="font-size:18px;">person_remove</span>
      Bersihkan Penyuluh
    </a>
    <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalTambah">
      <span class="material-symbols-outlined" style="font-size:18px;">person_add</span>
      Tambah Penyuluh
    </button>
  </div>
</div>

<?php if ($msg): ?>
<div class="alert alert-<?=$msgType?> alert-dismissible fade show mb-4" role="alert">
  <i class="bi bi-<?=$msgType=='success'?'check-circle-fill':($msgType=='danger'?'x-circle-fill':'exclamation-triangle-fill')?> me-2"></i><?=$msg?>
  <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
</div>
<?php endif; ?>

<!-- Stat Cards -->
<div class="row g-3 mb-4">
  <div class="col-sm-6 col-xl-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Total Penyuluh</div>
          <div class="tabular-nums" style="font-size:22px;font-weight:700;color:var(--md-sys-color-on-surface);"><?=$statTotalPenyuluh?></div>
        </div>
        <div class="stat-icon-wrap primary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-primary-container);color:var(--md-sys-color-on-primary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">groups</span>
        </div>
      </div>
      <small class="text-muted mt-2 d-block" style="font-size:11.5px;">Wilayah Nganjuk, Jombang, Mojokerto</small>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Penyuluh Aktif</div>
          <div class="tabular-nums" style="font-size:22px;font-weight:700;color:var(--md-sys-color-tertiary);"><?=$statPenyuluhAktif?></div>
        </div>
        <div class="stat-icon-wrap tertiary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-tertiary-container);color:var(--md-sys-color-on-tertiary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">person_check</span>
        </div>
      </div>
      <small class="text-muted mt-2 d-block" style="font-size:11.5px;">Status penugasan aktif</small>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Penyuluh Non-Aktif</div>
          <div class="tabular-nums" style="font-size:22px;font-weight:700;color:var(--md-sys-color-error);"><?=$statPenyuluhNonaktif?></div>
        </div>
        <div class="stat-icon-wrap" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-error-container);color:var(--md-sys-color-on-error-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">person_off</span>
        </div>
      </div>
      <small class="text-muted mt-2 d-block" style="font-size:11.5px;">Status dinonaktifkan</small>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="card p-3">
      <div class="d-flex align-items-center justify-content-between">
        <div>
          <div class="text-muted" style="font-size:12px;font-weight:500;">Total Realisasi NTE</div>
          <div class="tabular-nums" style="font-size:17px;font-weight:700;color:var(--md-sys-color-primary);"><?=rupiah($statTotalNte)?></div>
        </div>
        <div class="stat-icon-wrap secondary" style="width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:var(--md-sys-color-secondary-container);color:var(--md-sys-color-on-secondary-container);">
          <span class="material-symbols-outlined" style="font-size:22px;">payments</span>
        </div>
      </div>
      <small class="text-muted mt-2 d-block" style="font-size:11.5px;">Total capaian seluruh transaksi</small>
    </div>
  </div>
</div>

<!-- Filter Bar -->
<div class="card mb-4">
  <div class="card-body p-3">
    <form method="GET" class="row g-3 align-items-end" data-disable-on-submit>
      <div class="col-sm-6 col-md-5">
        <label class="form-label" style="font-size:12px;">Cari Nama</label>
        <div class="input-group">
          <span class="input-group-text"><span class="material-symbols-outlined" style="font-size:18px;">search</span></span>
          <input type="text" name="search" class="form-control form-control-sm" placeholder="Ketik nama penyuluh..." value="<?=h($search)?>">
        </div>
      </div>
      <div class="col-sm-6 col-md-4">
        <label class="form-label" style="font-size:12px;">Kabupaten</label>
        <select name="kab_id" class="form-select form-select-sm">
          <option value="">Semua Kabupaten</option>
          <?php $kabupaten_list->data_seek(0); while($k=$kabupaten_list->fetch_assoc()): ?>
          <option value="<?=$k['id']?>" <?=$k['id']==$kab_filter?'selected':''?>><?=h($k['nama_kabupaten'])?></option>
          <?php endwhile; ?>
        </select>
      </div>
      <div class="col-sm-12 col-md-3 d-flex gap-2">
        <button type="submit" class="btn btn-primary btn-sm flex-fill justify-content-center">
          Filter
        </button>
        <a href="master_penyuluh.php" class="btn btn-outline-secondary btn-sm">
          Reset
        </a>
      </div>
    </form>
  </div>
</div>

<!-- Table Card -->
<div class="card mb-4">
  <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div class="d-flex align-items-center gap-2">
      <span class="material-symbols-outlined text-primary">groups</span>
      <span class="fw-semibold">Daftar Penyuluh Kehutanan</span>
    </div>
    <span class="badge" style="background:var(--md-sys-color-surface-container);color:var(--md-sys-color-on-surface);border:1px solid var(--md-sys-color-outline-variant);">
      <?=$penyuluh_list->num_rows?> Penyuluh
    </span>
  </div>
  <div class="card-body p-0">
    <?php if ($penyuluh_list->num_rows == 0): ?>
      <div class="text-center py-5 px-3">
        <span class="material-symbols-outlined text-muted" style="font-size:48px;">person_search</span>
        <div class="fw-semibold text-muted mt-2" style="font-size:14px;">Tidak ada penyuluh ditemukan</div>
        <p class="text-muted" style="font-size:12px;">Ubah filter pencarian atau klik tombol "Tambah Penyuluh" di atas.</p>
      </div>
    <?php else: ?>
    <div class="table-responsive">
      <table class="table table-hover mb-0">
        <thead>
          <tr>
            <th style="width:50px;">#</th>
            <th>Nama Penyuluh</th>
            <th>Kabupaten</th>
            <th style="text-align:center;width:110px;">Status</th>
            <th style="text-align:center;width:110px;">Jml. Transaksi</th>
            <th style="text-align:right;min-width:140px;">Total Realisasi NTE</th>
            <th style="min-width:110px;">Terdaftar</th>
            <th style="text-align:center;width:90px;">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php $i=1; while($p=$penyuluh_list->fetch_assoc()): 
            $initials = '';
            $words = explode(' ', trim($p['nama_penyuluh']));
            foreach (array_slice($words, 0, 2) as $w) {
                $initials .= strtoupper(substr($w, 0, 1));
            }
          ?>
          <tr>
            <td class="text-muted tabular-nums"><?=$i++?></td>
            <td>
              <div class="d-flex align-items-center gap-2">
                <div style="width:32px;height:32px;border-radius:8px;background:var(--md-sys-color-primary-container);color:var(--md-sys-color-on-primary-container);display:flex;align-items:center;justify-content:center;font-weight:700;font-size:11px;flex-shrink:0;">
                  <?=$initials?>
                </div>
                <span class="fw-semibold" style="color:var(--md-sys-color-on-surface);"><?=htmlspecialchars($p['nama_penyuluh'])?></span>
              </div>
            </td>
            <td><span class="badge bg-light text-dark border"><?=h($p['nama_kabupaten'])?></span></td>
            <td style="text-align:center;">
              <?php if($p['aktif']): ?>
                <span class="badge badge-success">Aktif</span>
              <?php else: ?>
                <span class="badge badge-danger">Nonaktif</span>
              <?php endif; ?>
            </td>
            <td style="text-align:center;">
              <?php if($p['jumlah_data']>0): ?>
                <span class="badge bg-light text-dark border tabular-nums"><?=number_format($p['jumlah_data'])?> trx</span>
              <?php else: ?>
                <span class="text-muted">&mdash;</span>
              <?php endif; ?>
            </td>
            <td class="tabular-nums fw-semibold" style="text-align:right;color:<?=$p['total_nte']>0?'var(--md-sys-color-primary)':'var(--md-sys-color-outline)'?>;">
              <?=$p['total_nte']>0?rupiah($p['total_nte']):'&mdash;'?>
            </td>
            <td class="text-muted tabular-nums" style="font-size:12px;"><?=date('d/m/Y', strtotime($p['created_at']))?></td>
            <td style="text-align:center;">
              <div class="d-flex gap-1 justify-content-center">
                <button type="button" class="btn btn-sm btn-outline-secondary p-1" title="Edit Penyuluh"
                  data-edit-id="<?=$p['id']?>"
                  data-edit-nama="<?=h($p['nama_penyuluh'])?>"
                  data-edit-kab="<?=$p['kab_id']?>"
                  data-edit-aktif="<?=$p['aktif']?>"
                  onclick="openEditFromButton(this)"
                  data-bs-toggle="modal" data-bs-target="#modalEdit">
                  <span class="material-symbols-outlined" style="font-size:16px;">edit</span>
                </button>
                <button type="button"
                  class="btn btn-sm btn-outline-danger p-1" title="Hapus Penyuluh"
                  onclick="confirmDeletePenyuluh(
                    <?=(int)$p['id']?>,
                    '<?=addslashes(h($p['nama_penyuluh']))?>',
                    '<?=h($p['nama_kabupaten'])?>',
                    <?=(int)$p['jumlah_data']?>)">
                  <span class="material-symbols-outlined" style="font-size:16px;">delete</span>
                </button>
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

<!-- Modal Tambah -->
<div class="modal fade" id="modalTambah" tabindex="-1" aria-labelledby="modalTambahLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold" id="modalTambahLabel">Tambah Penyuluh</h5>
          <p class="text-muted mb-0" style="font-size:12px;">Tambahkan entri nama penyuluh kehutanan baru.</p>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <form method="POST">
        <div class="modal-body pt-3">
          <input type="hidden" name="action" value="add_penyuluh">
          <div class="mb-3">
            <label class="form-label">Nama Penyuluh <span class="text-danger">*</span></label>
            <input type="text" name="nama_penyuluh" class="form-control" placeholder="Masukkan nama lengkap..." required>
          </div>
          <div class="mb-3">
            <label class="form-label">Kabupaten <span class="text-danger">*</span></label>
            <select name="kabupaten_id" class="form-select" required>
              <option value="">-- Pilih Kabupaten --</option>
              <?php $kabupaten_list->data_seek(0); while($k=$kabupaten_list->fetch_assoc()): ?>
              <option value="<?=$k['id']?>"><?=h($k['nama_kabupaten'])?></option>
              <?php endwhile; ?>
            </select>
          </div>
        </div>
        <div class="modal-footer border-0 pt-0">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">
            <span class="material-symbols-outlined" style="font-size:18px;">save</span>
            Simpan
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal Edit -->
<div class="modal fade" id="modalEdit" tabindex="-1" aria-labelledby="modalEditLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold" id="modalEditLabel">Edit Data Penyuluh</h5>
          <p class="text-muted mb-0" style="font-size:12px;">Perbarui data atau status keaktifan penyuluh.</p>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <form method="POST">
        <div class="modal-body pt-3">
          <input type="hidden" name="action" value="edit_penyuluh">
          <input type="hidden" name="penyuluh_id" id="editId">
          <div class="mb-3">
            <label class="form-label">Nama Penyuluh <span class="text-danger">*</span></label>
            <input type="text" name="nama_penyuluh" id="editNama" class="form-control" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Kabupaten <span class="text-danger">*</span></label>
            <select name="kabupaten_id" id="editKab" class="form-select" required>
              <option value="">-- Pilih Kabupaten --</option>
              <?php $kabupaten_list->data_seek(0); while($k=$kabupaten_list->fetch_assoc()): ?>
              <option value="<?=$k['id']?>"><?=h($k['nama_kabupaten'])?></option>
              <?php endwhile; ?>
            </select>
          </div>
          <div class="form-check form-switch mt-3">
            <input class="form-check-input" type="checkbox" name="aktif" id="editAktif" value="1">
            <label class="form-check-label fw-semibold" for="editAktif" style="font-size:13px;">Status Penyuluh Aktif</label>
          </div>
        </div>
        <div class="modal-footer border-0 pt-0">
          <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary">
            <span class="material-symbols-outlined" style="font-size:18px;">save</span>
            Perbarui
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal Hapus Penyuluh -->
<div class="modal fade" id="modalHapusPenyuluh" tabindex="-1" aria-labelledby="modalHapusPenyuluhLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content border-0 shadow">
      <div class="modal-header border-0 pb-0">
        <div>
          <h5 class="modal-title fw-semibold text-danger" id="modalHapusPenyuluhLabel">
            <i class="bi bi-trash3-fill me-2"></i>Hapus Penyuluh
          </h5>
          <p class="text-muted mb-0" style="font-size:12px;">Tindakan ini tidak dapat dibatalkan.</p>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body pt-3">
        <div id="delPenyuluhInfo" style="background:var(--md-sys-color-error-container);border-radius:10px;padding:12px 14px;font-size:13px;color:var(--md-sys-color-on-error-container);">
          <div class="mb-1"><strong>Nama:</strong> <span id="delPNama"></span></div>
          <div><strong>Kabupaten:</strong> <span id="delPKab"></span></div>
        </div>
        <div id="delPHasTrx" class="alert alert-warning mt-3 mb-0" style="font-size:12.5px;display:none;">
          <i class="bi bi-exclamation-triangle-fill me-1"></i>
          Penyuluh ini memiliki <strong id="delPJmlTrx"></strong> data transaksi.
          Hapus hanya diizinkan jika tidak ada transaksi. Gunakan fitur <strong>Nonaktifkan</strong> sebagai gantinya.
        </div>
      </div>
      <div class="modal-footer border-0 pt-0">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
        <form method="POST" id="formHapusPenyuluh" class="m-0">
          <input type="hidden" name="action" value="delete_penyuluh">
          <input type="hidden" name="penyuluh_id" id="delPId">
          <button type="submit" id="delPBtn" class="btn btn-danger">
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
function openEdit(id, nama, kabId, aktif) {
  document.getElementById('editId').value = id;
  document.getElementById('editNama').value = nama;
  document.getElementById('editKab').value = kabId;
  document.getElementById('editAktif').checked = aktif == 1;
}
function openEditFromButton(btn) {
  openEdit(btn.dataset.editId, btn.dataset.editNama, btn.dataset.editKab, btn.dataset.editAktif);
}
function confirmDeletePenyuluh(id, nama, kab, jumlahTrx) {
  document.getElementById('delPId').value       = id;
  document.getElementById('delPNama').textContent = nama;
  document.getElementById('delPKab').textContent  = kab;
  const hasTrx = jumlahTrx > 0;
  document.getElementById('delPHasTrx').style.display = hasTrx ? '' : 'none';
  if (hasTrx) {
    document.getElementById('delPJmlTrx').textContent = jumlahTrx.toLocaleString('id-ID') + ' transaksi';
  }
  document.getElementById('delPBtn').disabled = hasTrx;
  new bootstrap.Modal(document.getElementById('modalHapusPenyuluh')).show();
}
</script>
JS;
require_once 'footer.php';
?>



