<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | SIPN POLGRI</title>

    <!-- Bootstrap & Font Awesome -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:ital,wght@0,100;0,200;0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,100;1,200;1,300;1,400;1,500;1,600;1,700;1,800;1,900&display=swap');

        body {
            font-family: "Poppins", sans-serif;
            height: 100vh;
            overflow: hidden;
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #0d6efd 0%, #2b6eff 40%, #00b4d8 100%);
        }

        .login-container {
            height: 100vh;
        }

        .login-image {
            background: url('<?= base_url("assets/img/logo-login.jpg") ?>') center/cover no-repeat;
            height: 100%;
            animation: fadeInLeft 1s ease;
        }

        @media (max-width: 991px) {
            .login-image {
                display: none;
            }
        }

        .login-card {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.3);
            box-shadow: 0 8px 25px rgba(13, 110, 253, 0.25);
            border-radius: 20px;
            animation: fadeInUp 1s ease;
            transition: all 0.3s ease-in-out;
        }

        .login-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 30px rgba(13, 110, 253, 0.35);
        }

        .card-header {
            background: transparent;
            border: none;
        }

        .brand-title {
            font-weight: 700;
            color: #0d6efd;
        }

        .brand-logo {
            font-size: 2rem;
        }

        .btn-primary {
            background: linear-gradient(90deg, #0d6efd, #007bff);
            border: none;
            border-radius: 10px;
            font-weight: 600;
            box-shadow: 0 4px 10px rgba(13, 110, 253, 0.3);
            transition: 0.3s;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 18px rgba(13, 110, 253, 0.4);
        }

        #togglePass {
            position: absolute;
            top: 50%;
            right: 1rem;
            transform: translateY(-50%);
            color: #6c757d;
        }

        @keyframes fadeInLeft {
            from {
                opacity: 0;
                transform: translateX(-50px);
            }

            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(40px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
    </style>
</head>

<body>
    <!-- ==== SweetAlert (dari controller) ==== -->
    <?php if (session()->getFlashdata('sweet_success')) : ?>
        <script>
            const Toast = Swal.mixin({
                toast: true,
                position: "top-end",
                showConfirmButton: false,
                timer: 3000,
                timerProgressBar: true,
                didOpen: (toast) => {
                    toast.onmouseenter = Swal.stopTimer;
                    toast.onmouseleave = Swal.resumeTimer;
                }
            });

            Toast.fire({
                icon: "success",
                title: "<?= session()->getFlashdata('sweet_success'); ?>"
            });
        </script>
    <?php endif; ?>
    <?php if (session()->getFlashdata('sweet_error')) : ?>
        <script>
            const ErrorToast = Swal.mixin({
                toast: true,
                position: "top-end",
                showConfirmButton: false,
                timer: 3000,
                timerProgressBar: true,
                didOpen: (toast) => {
                    toast.onmouseenter = Swal.stopTimer;
                    toast.onmouseleave = Swal.resumeTimer;
                }
            });

            ErrorToast.fire({
                icon: "error", // cocok dengan sweet_error
                title: "<?= session()->getFlashdata('sweet_error'); ?>"
            });
        </script>
    <?php endif; ?>
    <div class="container-fluid login-container">
        <div class="row h-100">
            <!-- Gambar kiri -->
            <div class="col-lg-8 login-image d-none d-lg-block"></div>

            <!-- Form kanan -->
            <div class="col-lg-4 d-flex align-items-center justify-content-center bg-transparent">
                <div class="card login-card w-100 mx-4 mx-sm-5 my-5 p-4">
                    <div class="card-header text-center">
                        <h3 class="brand-title mb-2">
                            <i class="fa-solid fa-school brand-logo me-2"></i> SIP SMP PGRI
                        </h3>
                        <p class="text-muted mb-0">Kelola data dengan mudah dan praktis.</p>
                    </div>

                    <div class="card-body mt-3">
                        <form action="<?= base_url('auth/login') ?>" method="post" id="loginForm">
                            <?= csrf_field() ?>

                            <div class="form-floating mb-3">
                                <input
                                    class="form-control"
                                    id="inputUsername"
                                    name="username"
                                    type="text"
                                    placeholder="Username.."
                                    autocomplete="username"
                                    required autofocus>
                                <label for="inputUsername">Username</label>
                            </div>

                            <div class="form-floating mb-4 position-relative">
                                <input
                                    class="form-control"
                                    id="inputPassword"
                                    name="password"
                                    type="password"
                                    placeholder="Password"
                                    autocomplete="current-password"
                                    required>
                                <label for="inputPassword">Password</label>
                                <button type="button" id="togglePass" class="btn btn-link p-0 border-0">
                                    <i class="fa-regular fa-eye"></i>
                                </button>
                            </div>

                            <button type="submit" id="btnLogin" class="btn btn-primary w-100 py-2">
                                <i class="fas fa-right-to-bracket me-1"></i> Masuk
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Toggle password visibility
        document.getElementById('togglePass').addEventListener('click', function() {
            const passInput = document.getElementById('inputPassword');
            const icon = this.querySelector('i');
            if (passInput.type === 'password') {
                passInput.type = 'text';
                icon.classList.replace('fa-eye', 'fa-eye-slash');
            } else {
                passInput.type = 'password';
                icon.classList.replace('fa-eye-slash', 'fa-eye');
            }
        });

        // Form loading & disable state
        const form = document.getElementById('loginForm');
        const btnLogin = document.getElementById('btnLogin');

        form.addEventListener('submit', function(e) {
            // Ubah tombol menjadi loading
            btnLogin.disabled = true;
            btnLogin.innerHTML = `
                <span class="spinner-border spinner-border-sm me-2"></span>
                Loading...
            `;

            // Disable seluruh input (tapi value tetap dikirim)
            const inputs = form.querySelectorAll('input, button');
            inputs.forEach(el => {
                if (el !== btnLogin) el.readOnly = true;
            });
        });
    </script>
</body>

</html>