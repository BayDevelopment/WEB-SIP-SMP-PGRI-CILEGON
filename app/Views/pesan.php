<!DOCTYPE html>
<html lang="id" data-theme="light">

<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Halaman Tidak Dapat Diakses</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://kit.fontawesome.com/a2e0e6adf5.js" crossorigin="anonymous"></script>
    <style>
        :root {
            --bg-light: #f8f9fa;
            --fg-light: #212529;
            --bg-dark: #121212;
            --fg-dark: #e9ecef;
            --accent: #0d6efd;
        }

        [data-theme="dark"] {
            background-color: var(--bg-dark);
            color: var(--fg-dark);
        }

        [data-theme="light"] {
            background-color: var(--bg-light);
            color: var(--fg-light);
        }

        body {
            display: flex;
            align-items: center;
            justify-content: center;
            height: 100vh;
            font-family: 'Poppins', sans-serif;
            transition: background-color 0.3s ease, color 0.3s ease;
        }

        .card-modern {
            max-width: 500px;
            background: rgba(255, 255, 255, 0.8);
            backdrop-filter: blur(10px);
            border-radius: 1.25rem;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            padding: 2rem;
            text-align: center;
            transition: all 0.3s ease;
        }

        [data-theme="dark"] .card-modern {
            background: rgba(30, 30, 30, 0.8);
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.4);
        }

        .icon-wrap {
            font-size: 4rem;
            color: var(--accent);
            margin-bottom: 1rem;
            animation: bounce 1.2s infinite alternate;
        }

        @keyframes bounce {
            from {
                transform: translateY(0);
            }

            to {
                transform: translateY(-8px);
            }
        }

        .price-info {
            background: rgba(13, 110, 253, 0.1);
            border: 1px solid var(--accent);
            border-radius: 0.75rem;
            padding: 0.75rem 1rem;
            margin-top: 1rem;
            font-size: 0.95rem;
        }

        .toggle-btn {
            position: absolute;
            top: 1rem;
            right: 1rem;
            border: none;
            background: transparent;
            cursor: pointer;
            color: var(--fg-light);
            font-size: 1.2rem;
        }

        [data-theme="dark"] .toggle-btn {
            color: var(--fg-dark);
        }
    </style>
</head>

<body>
    <button id="themeToggle" class="toggle-btn" title="Ganti Mode">
        <i class="fa-solid fa-moon"></i>
    </button>

    <div class="card-modern">
        <div class="icon-wrap">
            <i class="fa-solid fa-triangle-exclamation"></i>
        </div>
        <h2 class="fw-bold mb-2">Upss! Halaman Tidak Bisa Diakses</h2>
        <p class="mb-3">Sepertinya masa aktif hosting kamu sudah berakhir 🕒</p>

        <div class="price-info text-start">
            <p class="mb-1"><strong>Tanggal Pembelian Awal:</strong> 29 September 2025</p>
            <p class="mb-1"><strong>Harga Awal:</strong> Rp 100.000</p>
            <p class="mb-1"><strong>Harga Baru:</strong> Rp 200.000 / bulan</p>
            <p class="mb-0 text-muted"><i class="fa-solid fa-circle-info"></i> Segera hubungi admin untuk memperpanjang layanan Hostinger kamu.</p>
        </div>

        <a href="mailto:dayxcode@gmail.com" class="btn btn-primary rounded-pill mt-4 px-4 py-2">
            <i class="fa-solid fa-headset"></i> Hubungi Admin
        </a>
    </div>

    <script>
        // Toggle theme dark/light
        (function() {
            const root = document.documentElement;
            const toggleBtn = document.getElementById('themeToggle');
            let current = localStorage.getItem('theme') || 'light';
            applyTheme(current);

            toggleBtn.addEventListener('click', () => {
                current = (current === 'light') ? 'dark' : 'light';
                applyTheme(current);
                localStorage.setItem('theme', current);
            });

            function applyTheme(mode) {
                root.setAttribute('data-theme', mode);
                toggleBtn.innerHTML = mode === 'dark' ?
                    '<i class="fa-solid fa-sun"></i>' :
                    '<i class="fa-solid fa-moon"></i>';
            }
        })();
    </script>
</body>

</html>