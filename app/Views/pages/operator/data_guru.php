<?= $this->extend('layout/main') ?>
<?= $this->section('content') ?>
<style>
    /* nowrap ke semua sel jika diperlukan */
    table.dataTable td.dt-nowrap,
    table.dataTable th.dt-nowrap {
        white-space: nowrap;
    }

    .badge-male {
        background: #e7f1ff;
        color: #0d6efd;
    }

    .badge-female {
        background: #ffe7f3;
        color: #d63384;
    }

    .badge-unknown {
        background: #eee;
        color: #666;
    }
</style>
<div class="container-fluid px-4 page-section fade-in-up delay-300">
    <div class="d-sm-flex align-items-center justify-content-between mb-3">
        <div>
            <h1 class="mt-4 page-title"><?= esc($sub_judul) ?></h1>
            <ol class="breadcrumb breadcrumb-modern mb-0">
                <li class="breadcrumb-item"><a href="<?= base_url('/') ?>">Dashboard</a></li>
                <li class="breadcrumb-item active"><?= esc($sub_judul) ?></li>
            </ol>
        </div>
    </div>

    <div class="card card-elevated mb-3">
        <div class="card-body">
            <!-- Toolbar -->
            <div class="row g-2 align-items-center mb-3 toolbar">
                <!-- Filter (Form GET) -->
                <div class="col-12 col-md-6">
                    <form id="filterForm" method="get" class="row g-2 align-items-center">
                        <!-- Pencarian nama/NIP -->
                        <div class="col-12 col-md-6">
                            <div class="input-group input-group-sm search-group">
                                <span class="input-group-text"><i class="fa-solid fa-magnifying-glass"></i></span>
                                <input type="text" name="q" value="<?= esc($q ?? '') ?>" class="form-control" placeholder="Cari nama atau NIP..." autocomplete="off">
                            </div>
                        </div>

                        <!-- Filter Gender -->
                        <div class="col-6 col-md-3">
                            <?php $g = $gender ?? ''; ?>
                            <select name="gender" class="form-select form-select-sm">
                                <option value="" <?= $g === ''  ? 'selected' : '' ?>>Semua Gender</option>
                                <option value="L" <?= $g === 'L' ? 'selected' : '' ?>>Laki-laki</option>
                                <option value="P" <?= $g === 'P' ? 'selected' : '' ?>>Perempuan</option>
                            </select>
                        </div>

                        <!-- Filter Tahun Ajaran -->
                        <div class="col-6 col-md-3">
                            <?php $selectedTA = $tahun_ngajar ?? ''; ?>
                            <select name="tahun_ngajar" class="form-select form-select-sm">
                                <option value="">Semua Tahun Ajaran</option>
                                <?php foreach ($listTahun as $tahun): ?>
                                    <option value="<?= esc($tahun) ?>" <?= $selectedTA === $tahun ? 'selected' : '' ?>>
                                        <?= esc($tahun) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </form>

                </div>

                <!-- Lihat Penugasan (global) -->
                <div class="col-6 col-md-3 text-md-end">
                    <?php
                    // pakai total dari controller jika ada, jika tidak hitung dari d_guru
                    $totalPenugasanToolbar = isset($total_penugasan)
                        ? (int)$total_penugasan
                        : array_sum(array_map(static fn($r) => (int)($r['jum_penugasan'] ?? 0), $d_guru ?? []));
                    ?>
                    <?php if ($totalPenugasanToolbar > 0): ?>
                        <a href="<?= base_url('operator/penugasan-guru') ?>"
                            class="btn btn-outline-secondary rounded-pill btn-sm py-2 w-100 w-md-auto">
                            <i class="fa-solid fa-list-check me-2"></i>
                            Lihat Penugasan (<?= $totalPenugasanToolbar ?>)
                        </a>
                    <?php endif; ?>
                </div>

                <?php if (!empty($d_guru)): ?>
                    <!-- Tombol Tambah -->
                    <div class="col-6 col-md-3 text-md-end">
                        <a href="<?= base_url('operator/tambah-guru') ?>"
                            class="btn btn-gradient rounded-pill btn-sm py-2 w-100 w-md-auto">
                            <i class="fa-solid fa-file-circle-plus me-2"></i> Tambah
                        </a>
                    </div>
                <?php else: ?>
                <?php endif; ?>
            </div>

            <!-- Tabel -->
            <?php if (!empty($d_guru)): ?>
                <style>
                    /* Make disabled anchor truly non-clickable */
                    a.btn.disabled,
                    a.btn[aria-disabled="true"] {
                        pointer-events: none;
                        opacity: .6;
                    }

                    .avatar-40 {
                        width: 40px;
                        height: 40px;
                        object-fit: cover;
                    }
                </style>

                <div class="table-responsive">
                    <table id="tableDataGuru" class="table table-modern align-middle">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Foto</th>
                                <th>NIP</th>
                                <th>Nama Lengkap</th>
                                <th>JK</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no = 1; ?>
                            <?php foreach ($d_guru as $g): ?>
                                <?php
                                // Data per baris
                                $idGuru = (int)($g['id_guru'] ?? 0);
                                $nip    = (string)($g['nip'] ?? '');
                                $nama   = (string)($g['nama_lengkap'] ?? '');

                                // Jenis kelamin → badge
                                $jkRaw  = strtoupper((string)($g['jenis_kelamin'] ?? '')); // L/P/-
                                $tagJK  = ($jkRaw === 'L') ? 'Laki-laki' : (($jkRaw === 'P') ? 'Perempuan' : '—');
                                $badgeClass = ($jkRaw === 'L')
                                    ? 'badge-male'
                                    : (($jkRaw === 'P') ? 'badge-female' : 'badge-unknown');

                                // Flag dari controller
                                $sudahMapel   = !empty($g['has_mapel']);       // true jika sudah punya mapel (lihat logika controller)
                                $hasLaporanTa = !empty($g['has_laporan_ta']);  // true jika sudah ada entri tb_guru_tahun

                                // Blokir jabatan tertentu untuk Tambah Mapel (mis: Kepala Sekolah)
                                $blokJabatan = in_array(
                                    mb_strtolower(trim((string)($g['jabatan'] ?? '')), 'UTF-8'),
                                    ['kepala sekolah'],
                                    true
                                );
                                ?>
                                <tr data-name="<?= esc(mb_strtolower($nama, 'UTF-8')) ?>" data-nip="<?= esc($nip) ?>">
                                    <td class="text-muted"><?= $no++ ?>.</td>
                                    <td>
                                        <img src="<?= (isset($g['foto']) && $g['foto'])
                                                        ? base_url('assets/img/uploads/' . esc($g['foto']))
                                                        : base_url('assets/img/user.png') ?>"
                                            alt="Foto <?= esc($nama) ?>"
                                            class="avatar-40 rounded-circle border">
                                    </td>
                                    <td><span class="font-monospace"><?= esc($nip) ?></span></td>
                                    <td class="fw-semibold"><?= esc($nama) ?></td>
                                    <td><span class="badge <?= esc($badgeClass) ?>"><?= esc($tagJK) ?></span></td>

                                    <td class="text-end">
                                        <div class="btn-group btn-group-sm" role="group">
                                            <!-- Tambah Guru Mapel -->
                                            <?php if ($blokJabatan): ?>
                                                <button type="button"
                                                    class="btn btn-outline-secondary"
                                                    title="Jabatan ini tidak diperbolehkan menambahkan mapel"
                                                    disabled aria-disabled="true">
                                                    <i class="fa-solid fa-ban me-1"></i> Tambah Mapel
                                                </button>
                                            <?php else: ?>
                                                <?php if (!$sudahMapel): ?>
                                                    <!-- BELUM punya mapel: tombol aktif -->
                                                    <a href="<?= base_url('operator/guru-mapel/tambah/' . rawurlencode($nip)) ?>"
                                                        class="btn btn-outline-warning" title="Tambah Guru Mapel">
                                                        <i class="fa-solid fa-plus"></i>
                                                    </a>
                                                <?php else: ?>
                                                    <!-- SUDAH punya mapel: tombol plus disabled -->
                                                    <button type="button"
                                                        class="btn btn-outline-success"
                                                        title="Guru sudah memiliki penugasan"
                                                        disabled aria-disabled="true">
                                                        <i class="fa-solid fa-plus"></i>
                                                    </button>
                                                <?php endif; ?>
                                            <?php endif; ?>

                                            <!-- Detail -->
                                            <a href="<?= base_url('operator/detail-guru/' . rawurlencode($nip)) ?>"
                                                class="btn btn-outline-secondary" title="Detail">
                                                <i class="fa-regular fa-eye"></i>
                                            </a>

                                            <!-- Edit -->
                                            <a href="<?= base_url('operator/edit-guru/' . rawurlencode($nip)) ?>"
                                                class="btn btn-primary" title="Edit">
                                                <i class="fa-solid fa-pen-to-square"></i>
                                            </a>

                                            <!-- Hapus -->
                                            <a href="#"
                                                class="btn btn-outline-danger"
                                                title="Hapus"
                                                onclick="confirmDeleteGuru('<?= esc((string)$idGuru, 'js') ?>')">
                                                <i class="fa-solid fa-trash"></i>
                                            </a>

                                            <!-- Tambah Laporan Guru: hanya MUNCUL jika guru SUDAH punya mapel -->
                                            <?php if ($sudahMapel): ?>
                                                <?php if ($hasLaporanTa): ?>
                                                    <!-- SUDAH ada laporan: tombol disabled -->
                                                    <a href="javascript:void(0)"
                                                        class="btn btn-success disabled"
                                                        aria-disabled="true"
                                                        tabindex="-1"
                                                        title="Sudah ada laporan untuk tahun ajaran ini">
                                                        <i class="fa-solid fa-file-import"></i>
                                                    </a>
                                                <?php else: ?>
                                                    <!-- BELUM ada laporan: tombol aktif -->
                                                    <a href="<?= base_url('operator/tambah-laporan/guru/' . rawurlencode($nip)) ?>"
                                                        class="btn btn-success"
                                                        title="Tambah Laporan Guru">
                                                        <i class="fa-solid fa-file-import"></i>
                                                    </a>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <!-- Empty state -->
                <div class="empty-card text-center p-5">
                    <img src="<?= base_url('assets/img/empty-box.png') ?>" class="empty-illustration mb-3" alt="Kosong">
                    <h5 class="mb-1">Belum ada data guru</h5>
                    <p class="text-muted mb-3">Tambahkan data guru pertama Anda untuk mulai mengelola informasi.</p>
                    <a href="<?= base_url('operator/tambah-guru') ?>" class="btn btn-gradient rounded-pill btn-sm py-2">
                        <i class="fa-solid fa-file-circle-plus me-2"></i> Tambah Data
                    </a>
                </div>
            <?php endif; ?>

        </div>
    </div>
</div>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const form = document.getElementById('filterForm');
        const inpQ = document.getElementById('searchSiswa');
        const selG = document.getElementById('filterGender');
        const selTA = document.getElementById('filterTA');

        // Debounce submit saat mengetik
        let timer = null;
        inpQ.addEventListener('input', function() {
            clearTimeout(timer);
            timer = setTimeout(() => form.submit(), 350);
        });

        // Submit otomatis saat dropdown berubah
        selG.addEventListener('change', function() {
            form.submit();
        });

        selTA.addEventListener('change', function() {
            form.submit();
        });
    });


    function confirmDeleteGuru(id) {
        Swal.fire({
            title: "Apakah Anda yakin?",
            text: "Data yang dihapus tidak dapat dikembalikan!",
            icon: "warning",
            showCancelButton: true,
            confirmButtonColor: "#d33",
            cancelButtonColor: "#3085d6",
            confirmButtonText: "Ya, hapus!",
            cancelButtonText: "Batal",
            reverseButtons: true,
            focusCancel: true
        }).then((r) => {
            if (r.isConfirmed) {
                window.location.href = "<?= base_url('operator/data-guru/delete/') ?>" + encodeURIComponent(id);
            }
        });
    }
</script>
<?= $this->endSection() ?>