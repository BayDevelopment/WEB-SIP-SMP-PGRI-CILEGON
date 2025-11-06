<?= $this->extend('layout/main') ?>
<?= $this->section('content') ?>

<style>
    .page-title {
        font-weight: 800
    }

    .breadcrumb-modern .breadcrumb-item+.breadcrumb-item::before {
        content: "›"
    }

    .card-elevated {
        border: 0;
        border-radius: 1rem;
        box-shadow: 0 .6rem 1.2rem rgba(0, 0, 0, .06)
    }

    .card-header-modern {
        padding: .85rem 1.25rem;
        border-bottom: 1px solid #eef2f7;
        background: linear-gradient(135deg, rgba(59, 130, 246, .12), rgba(99, 102, 241, .10));
        border-radius: 1rem 1rem 0 0
    }

    .card-header-modern .title-wrap {
        font-weight: 700
    }

    .btn-gradient {
        background: linear-gradient(135deg, #2563eb, #7c3aed);
        border: 0;
        color: #fff
    }

    .btn-gradient:hover {
        filter: brightness(1.05);
        color: #fff
    }

    .form-control:focus,
    .form-select:focus {
        box-shadow: 0 0 0 .2rem rgba(37, 99, 235, .15);
        border-color: #93c5fd
    }

    /* freeze tanpa menghilangkan nilai */
    .form-lock {
        position: relative
    }

    .form-lock::after {
        content: '';
        position: absolute;
        inset: 0;
        background: rgba(255, 255, 255, .35);
        pointer-events: auto
    }

    /* overlay blocker tengah */
    .form-blocker {
        position: absolute;
        inset: 0;
        background: rgba(255, 255, 255, .6);
        backdrop-filter: blur(1px);
        display: flex;
        align-items: center;
        justify-content: center;
        z-index: 5
    }

    .form-blocker.d-none {
        display: none
    }

    .form-blocker-inner {
        display: flex;
        align-items: center;
        padding: .5rem .75rem;
        border-radius: .75rem;
        background: rgba(255, 255, 255, .9);
        box-shadow: 0 .4rem 1rem rgba(0, 0, 0, .08);
        font-weight: 600
    }
</style>

<div class="container-fluid px-4 page-section fade-in-up delay-300">
    <!-- Header -->
    <div class="d-sm-flex align-items-center justify-content-between mb-3">
        <div>
            <h1 class="mt-4 page-title"><?= esc($sub_judul ?? 'Tambah Kelas') ?></h1>
            <ol class="breadcrumb breadcrumb-modern mb-0">
                <li class="breadcrumb-item"><a href="<?= base_url('operator/dashboard') ?>">Dashboard</a></li>
                <li class="breadcrumb-item"><a href="<?= base_url('operator/kelas') ?>">Data Kelas</a></li>
                <li class="breadcrumb-item active"><?= esc($sub_judul ?? 'Tambah Kelas') ?></li>
            </ol>
        </div>
    </div>

    <?php if (session()->getFlashdata('sweet_error')): ?>
        <div class="alert alert-danger"><?= session()->getFlashdata('sweet_error') ?></div>
    <?php endif; ?>
    <?php if (session()->getFlashdata('sweet_success')): ?>
        <div class="alert alert-success"><?= session()->getFlashdata('sweet_success') ?></div>
    <?php endif; ?>

    <div class="card card-elevated mb-3">
        <div class="card-header-modern">
            <div class="title-wrap">
                <i class="fa-solid fa-school me-2"></i> Form Tambah Kelas
            </div>
        </div>

        <div class="card-body">
            <form id="formTambahKelas"
                action="<?= site_url('operator/kelas/tambah') ?>"
                method="post" autocomplete="off" novalidate
                class="position-relative">
                <?= csrf_field() ?>
                <?php
                $errors = session('errors') ?? [];
                $hasErr = fn($f) => isset($errors[$f]);
                $getErr = fn($f) => $errors[$f] ?? '';
                ?>

                <div class="row g-3 mb-3">
                    <!-- Nama Kelas -->
                    <div class="col-md-6">
                        <label for="nama_kelas" class="form-label">Nama Kelas</label>
                        <input type="text"
                            class="form-control<?= $hasErr('nama_kelas') ? ' is-invalid' : '' ?>"
                            id="nama_kelas" name="nama_kelas"
                            value="<?= esc(old('nama_kelas') ?? '') ?>"
                            placeholder="Misal: 6A / 5B / VII A" required
                            aria-describedby="namaKelasFeedback">
                        <?php if ($hasErr('nama_kelas')): ?>
                            <div id="namaKelasFeedback" class="invalid-feedback d-block">
                                <?= esc($getErr('nama_kelas')) ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Tingkat -->
                    <div class="col-md-6">
                        <label for="tingkat" class="form-label">Tingkat</label>
                        <select class="form-select<?= $hasErr('tingkat') ? ' is-invalid' : '' ?>"
                            id="tingkat" name="tingkat" required aria-describedby="tingkatFeedback">
                            <option value="" disabled <?= old('tingkat') ? '' : 'selected' ?>>— Pilih Tingkat —</option>
                            <?php foreach (['7', '8', '9'] as $t): ?>
                                <option value="<?= $t ?>" <?= old('tingkat') === $t ? 'selected' : '' ?>><?= $t ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($hasErr('tingkat')): ?>
                            <div id="tingkatFeedback" class="invalid-feedback d-block">
                                <?= esc($getErr('tingkat')) ?>
                            </div>
                        <?php endif; ?>
                        <div class="form-text">Silakan sesuaikan opsi bila sekolah menggunakan jenjang berbeda.</div>
                    </div>

                    <!-- Jurusan (opsional) -->
                    <div class="col-md-6">
                        <label for="jurusan" class="form-label">Jurusan (opsional)</label>
                        <input type="text"
                            class="form-control<?= $hasErr('jurusan') ? ' is-invalid' : '' ?>"
                            id="jurusan" name="jurusan"
                            value="<?= esc(old('jurusan') ?? '') ?>"
                            placeholder="Misal: IPA / IPS / —">
                        <?php if ($hasErr('jurusan')): ?>
                            <div class="invalid-feedback d-block">
                                <?= esc($getErr('jurusan')) ?>
                            </div>
                        <?php endif; ?>
                        <div class="form-text">Biarkan kosong bila tidak menggunakan jurusan.</div>
                    </div>
                    <div class="col-md-6">
                        <label for="id_walikelas" class="form-label">Wali Kelas</label>
                        <select name="id_walikelas" id="id_walikelas"
                            class="form-select<?= $hasErr('id_walikelas') ? ' is-invalid' : '' ?>">
                            <option value="">-- Pilih Wali Kelas --</option>
                            <?php foreach ($guruList as $guru): ?>
                                <option value="<?= esc($guru['id_guru']) ?>"
                                    <?= old('id_walikelas') == $guru['id_guru'] ? 'selected' : '' ?>>
                                    <?= esc($guru['nama_lengkap']) ?> (<?= esc($guru['jabatan']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($hasErr('id_walikelas')): ?>
                            <div class="invalid-feedback d-block">
                                <?= esc($getErr('id_walikelas')) ?>
                            </div>
                        <?php endif; ?>
                        <div class="form-text">Pilih guru yang akan menjadi wali kelas.</div>
                    </div>

                </div>

                <!-- Actions -->
                <div class="d-flex gap-2 mt-4">
                    <button type="submit" id="btnSubmit" class="btn btn-gradient rounded-pill d-inline-flex align-items-center">
                        <span class="spinner-border spinner-border-sm me-2 d-none" role="status" aria-hidden="true"></span>
                        <span class="btn-text"><i class="fa-solid fa-floppy-disk me-2"></i> Simpan</span>
                    </button>

                    <button type="reset" id="btnReset" class="btn btn-outline-secondary rounded-pill">
                        <i class="fa-solid fa-rotate-left me-2"></i> Reset
                    </button>

                    <a href="<?= base_url('operator/kelas') ?>" class="btn btn-dark rounded-pill">
                        <i class="fa-solid fa-arrow-left me-2"></i> Kembali
                    </a>
                </div>

                <!-- Overlay blocker -->
                <div id="formBlocker" class="form-blocker d-none" aria-hidden="true">
                    <div class="form-blocker-inner">
                        <div class="spinner-border" role="status" aria-hidden="true"></div>
                        <div class="ms-2">Loading…</div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const form = document.getElementById('formTambahKelas');
        const btn = document.getElementById('btnSubmit');
        const spin = btn ? btn.querySelector('.spinner-border') : null;
        const txt = btn ? btn.querySelector('.btn-text') : null;
        const blk = document.getElementById('formBlocker');
        if (!form || !btn) return;

        let loading = false;

        function freezeInputs(container) {
            const textLike = 'input[type="text"],input[type="email"],input[type="password"],input[type="number"],input[type="date"],input[type="time"],input[type="datetime-local"],input[type="search"],input[type="tel"],textarea';
            container.querySelectorAll(textLike).forEach(el => {
                el.setAttribute('readonly', 'readonly');
                el.setAttribute('aria-readonly', 'true');
            });
            container.querySelectorAll('select,input[type="checkbox"],input[type="radio"]').forEach(el => {
                el.setAttribute('aria-disabled', 'true');
            });
        }

        function armLoading(e) {
            if (loading) return;
            loading = true;

            spin && spin.classList.remove('d-none');
            txt && (txt.innerHTML = '<i class="fa-solid fa-floppy-disk me-2"></i> Menyimpan…');
            btn.setAttribute('disabled', 'disabled');
            btn.classList.add('disabled');

            blk && blk.classList.remove('d-none');
            form.setAttribute('aria-busy', 'true');
            form.classList.add('form-lock');
            freezeInputs(form);

            // CSRF biarkan aktif
            const csrf = form.querySelector('input[name="<?= csrf_token() ?>"]');
            if (csrf) csrf.disabled = false;

            // submit setelah repaint agar UI sempat berubah
            e && e.preventDefault();
            requestAnimationFrame(() => {
                requestAnimationFrame(() => form.submit());
            });
        }

        btn.addEventListener('click', armLoading);
        form.addEventListener('submit', armLoading);
    });
</script>

<?= $this->endSection() ?>