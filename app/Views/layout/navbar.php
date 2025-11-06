<nav class="sb-topnav navbar navbar-expand navbar-dark bg-native">
    <a class="navbar-brand brand-wrapper" href="<?= base_url('/') ?>">
        <!-- Logo jika ada -->
        <!-- <img src="<?= base_url('assets/img/logo-panel-sdntalun2.svg') ?>" alt="Logo" class="navbar-logo mb-1"> -->

        <span class="brand-main">SIP PGRI</span>
        <span class="brand-panel">P A N E L</span>
    </a>
    <style>
        .brand-wrapper {
            display: flex;
            flex-direction: column;
            align-items: center;
            /* Tengah horizontal */
            justify-content: center;
            /* Tengah vertikal jika perlu */
            text-align: center;
        }

        .brand-main {
            font-weight: 700;
            font-size: 1.25rem;
            /* Modern dan cukup besar */
        }

        .brand-panel {
            font-weight: 700;
            font-size: 0.85rem;
            letter-spacing: 0.35em;
            /* Jadi P A N E L */
            color: #0d6efd;
            text-transform: uppercase;
            margin-top: -2px;
            /* Sedikit rapat ke atas */
        }
    </style>


    <!-- Sidebar Toggle -->
    <button class="btn btn-link btn-sm me-4" id="sidebarToggle">
        <i class="fas fa-bars"></i>
    </button>
    <!-- Navbar Right -->
    <ul class="navbar-nav ms-auto me-3 me-lg-4">
        <li class="nav-item dropdown">
            <a class="nav-link dropdown-toggle" id="navbarDropdown" href="#" role="button"
                data-bs-toggle="dropdown" aria-expanded="false">
                <i class="fas fa-user fa-fw"></i>
            </a>

            <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="navbarDropdown">
                <?php $role = session()->get('role'); ?>
                <?php if ($role === 'operator'): ?>
                    <li><a class="dropdown-item" href="<?= base_url('operator/profile') ?>">Settings</a></li>
                    <li>
                        <hr class="dropdown-divider" />
                    </li>
                <?php elseif ($role === 'guru'): ?>
                    <li><a class="dropdown-item" href="<?= base_url('guru/profile') ?>">Settings</a></li>
                    <li>
                        <hr class="dropdown-divider" />
                    </li>
                <?php elseif ($role === 'siswa'): ?>
                    <li><a class="dropdown-item" href="<?= base_url('siswa/profile') ?>">Settings</a></li>
                    <li>
                        <hr class="dropdown-divider" />
                    </li>
                <?php endif; ?>

                <!-- Trigger modal logout -->
                <li>
                    <button type="button"
                        class="dropdown-item text-danger"
                        data-bs-toggle="modal"
                        data-bs-target="#logoutModal">
                        Logout
                    </button>
                </li>
            </ul>
        </li>
    </ul>
</nav>