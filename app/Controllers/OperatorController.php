<?php

namespace App\Controllers;

use App\Controllers\BaseController;
use App\Models\GuruMatpel;
use App\Models\GuruTahunanModel;
use App\Models\KategoriNilai;
use App\Models\KelasModel;
use App\Models\ModelGuru;
use App\Models\ModelMatPel;
use App\Models\NilaiSiswaModel;
use App\Models\SiswaModel;
use App\Models\SiswaTahunanModel;
use App\Models\TahunAjaranModel;
use App\Models\UserModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

class OperatorController extends BaseController
{
    protected $UserModel;
    protected $SiswaModel;
    protected $ModelGuru;
    protected $ModelMatpel;
    protected $TahunAjaran;
    protected $ModelGuruMatpel;
    protected $ModelKelas;
    protected $SiswaTahunanModel;
    protected $GuruTahunanModel;
    public function __construct()
    {
        $this->UserModel = new UserModel();
        $this->SiswaModel = new SiswaModel();
        $this->ModelGuru = new ModelGuru();
        $this->ModelMatpel = new ModelMatPel();
        $this->TahunAjaran = new TahunAjaranModel();
        $this->ModelGuruMatpel = new GuruMatpel();
        $this->ModelKelas = new KelasModel();
        $this->ModelKelas = new KelasModel();
        $this->SiswaTahunanModel = new SiswaTahunanModel();
        $this->GuruTahunanModel = new GuruTahunanModel();
    }
    public function index()
    {
        $data = [
            'title'    => 'Operator | SMP PGRI',
            'nav_link' => 'Dashboard',
        ];

        $db         = \Config\Database::connect();
        $kelasModel = new \App\Models\KelasModel();

        // ===== Tahun Ajaran aktif / fallback terbaru
        $taAktif = $this->TahunAjaran
            ->where('is_active', 1)
            ->orderBy('tahun', 'DESC')
            ->orderBy('semester', 'DESC')
            ->first();

        if (! $taAktif) {
            $taAktif = $this->TahunAjaran
                ->orderBy('tahun', 'DESC')
                ->orderBy('semester', 'DESC')
                ->first();
        }

        $taId             = (int)($taAktif['id_tahun_ajaran'] ?? 0);
        $data['ta_aktif'] = $taAktif;

        // ============================================
        // GURU AKTIF (dari tb_guru, distinct id_guru)
        // ============================================
        $aktifSet = ['aktif', 'Aktif', 1, '1'];

        $builder = (clone $this->ModelGuru)
            ->select('COUNT(DISTINCT id_guru) AS jml', false)
            ->groupStart()
            ->whereIn('status_active', $aktifSet)
            ->orWhere('status_active', 1)
            ->groupEnd();

        $result    = $builder->get()->getRowArray();
        $guruCount = isset($result['jml']) ? (int)$result['jml'] : 0;
        $data['guruCount'] = $guruCount;

        // ============================================
        // SISWA AKTIF PER KELAS
        // ============================================
        $rowsPerKelas = $db->table('tb_siswa s')
            ->select('s.kelas_id, k.tingkat, k.nama_kelas, COUNT(*) AS jml', false)
            ->join('tb_users u', 'u.id_user = s.user_id', 'inner')
            ->join('tb_kelas k', 'k.id_kelas = s.kelas_id', 'left')
            ->where('u.role', 'siswa')
            ->where('u.is_active', 1)
            ->where('s.kelas_id IS NOT NULL', null, false)
            ->groupBy('s.kelas_id, k.tingkat, k.nama_kelas')
            ->get()->getResultArray();

        // Ambil daftar tingkat dari tb_kelas (distinct), urut ASC
        $kelasLevelsRaw = $kelasModel
            ->select('tingkat')
            ->groupBy('tingkat')
            ->orderBy('tingkat', 'ASC')
            ->findColumn('tingkat');

        $kelasLevels = [];
        if (is_array($kelasLevelsRaw)) {
            foreach ($kelasLevelsRaw as $t) {
                $t = (int)$t;
                if ($t > 0) {
                    $kelasLevels[$t] = $t;
                }
            }
        }

        // Hitung siswa per tingkat (dari hasil join tb_siswa + tb_kelas)
        $byClassRaw    = [];
        $siswaTotal    = 0;

        $kelasTerpadatId      = null;
        $kelasTerpadatJumlah  = 0;
        $kelasTerpadatNama    = null;
        $kelasTerpadatTingkat = null;

        foreach ($rowsPerKelas as $r) {
            $j = (int)($r['jml'] ?? 0);
            $siswaTotal += $j;

            $tingkat = null;
            if (isset($r['tingkat']) && $r['tingkat'] !== null) {
                $tingkat = (int)$r['tingkat'];
            } elseif (preg_match('/\d+/', (string)($r['nama_kelas'] ?? ''), $m)) {
                $tingkat = (int)$m[0];
            }

            if ($tingkat !== null && $tingkat > 0) {
                if (!isset($byClassRaw[$tingkat])) {
                    $byClassRaw[$tingkat] = 0;
                }
                $byClassRaw[$tingkat] += $j;
            }

            if ($j > $kelasTerpadatJumlah) {
                $kelasTerpadatJumlah  = $j;
                $kelasTerpadatId      = (int)($r['kelas_id'] ?? 0);
                $kelasTerpadatTingkat = $tingkat;
                $kelasTerpadatNama    = $r['nama_kelas'] ?? null;
            }
        }

        // Susun byClass FINAL mengikuti daftar tingkat dari tb_kelas
        $byClassFinal = [];
        foreach ($kelasLevels as $t) {
            $byClassFinal[$t] = (int)($byClassRaw[$t] ?? 0);
        }

        $data['kelasLevels']         = array_values($kelasLevels); // contoh: [7,8,9]
        $data['byClass']             = $byClassFinal;             // contoh: [7 => 32, 8 => 28, 9 => 30]
        $data['siswaTotal']          = $siswaTotal;
        $data['kelasTerpadat']       = ($kelasTerpadatTingkat !== null)
            ? (string)$kelasTerpadatTingkat
            : ($kelasTerpadatNama ?? '—');
        $data['kelasTerpadatJumlah'] = $kelasTerpadatJumlah;
        $data['kelasTerpadatNama']   = $kelasTerpadatNama;

        // ============================================
        // DISTRIBUSI MAPEL (jumlah data per nama mapel)
        // ============================================
        $rowsMapel = $db->table('tb_mapel')
            ->select('nama, COUNT(*) AS jml', false)
            ->groupBy('nama')
            ->orderBy('nama', 'ASC')
            ->get()->getResultArray();

        $mapelLabels = [];
        $mapelCounts = [];

        foreach ($rowsMapel as $rm) {
            $label = trim((string)($rm['nama'] ?? ''));
            $count = (int)($rm['jml'] ?? 0);

            if ($label !== '') {
                $mapelLabels[] = $label;
                $mapelCounts[] = $count;
            }
        }

        $data['mapelLabels'] = $mapelLabels;
        $data['mapelCounts'] = $mapelCounts;

        // ============================================
        // NILAI TERTINGGI (berdasarkan TA aktif)
        // ============================================
        $topNilai = 0;
        $topNama  = '—';
        $topKelas = null;

        if ($taId > 0) {
            try {
                $rowTop = $db->table('tb_nilai_siswa ns')
                    ->select('ns.skor, ns.siswa_id, s.full_name AS siswa_nama, ns.tanggal')
                    ->join('tb_siswa s', 's.id_siswa = ns.siswa_id', 'left')
                    ->where('ns.tahun_ajaran_id', $taId)
                    ->where('ns.skor IS NOT NULL', null, false)
                    ->orderBy('ns.skor', 'DESC')
                    ->orderBy('ns.tanggal', 'DESC')
                    ->limit(1)
                    ->get()->getRowArray();

                if ($rowTop) {
                    $topNilai = (float)($rowTop['skor'] ?? 0);
                    $topNama  = (string)($rowTop['siswa_nama'] ?? '—');

                    $kidTop = $db->table('tb_siswa')
                        ->select('kelas_id')
                        ->where('id_siswa', (int)$rowTop['siswa_id'])
                        ->get()->getRow('kelas_id');

                    if ($kidTop) {
                        $metaTop = $db->table('tb_kelas')
                            ->select('tingkat, nama_kelas')
                            ->where('id_kelas', (int)$kidTop)
                            ->get()->getRowArray();

                        if ($metaTop) {
                            $topKelas = !empty($metaTop['tingkat'])
                                ? (string)$metaTop['tingkat']
                                : (string)($metaTop['nama_kelas'] ?? null);
                        }
                    }
                }
            } catch (\Throwable $e) {
                // kalau error, biarkan default
            }
        }

        $data['topNilai'] = $topNilai;
        $data['topNama']  = $topNama;
        $data['topKelas'] = $topKelas;

        return view('pages/operator/dashboard_operator', $data);
    }

    public function Data_siswa()
    {
        $q      = trim((string) $this->request->getGet('q'));
        $gender = trim((string) $this->request->getGet('gender'));

        $rows = $this->SiswaModel
            ->select("
            tb_siswa.*,
            u.username AS user_name,
            u.is_active AS user_active,
            (
                SELECT COUNT(1)
                FROM tb_siswa_tahun st
                WHERE st.siswa_id = tb_siswa.id_siswa
            ) AS laporan_count
        ")
            ->join('tb_users AS u', 'u.id_user = tb_siswa.user_id', 'left')
            ->findAll();

        // Filter manual sesuai UI
        $filtered = array_values(array_filter($rows, function (array $row) use ($q, $gender) {
            $match = true;

            if ($q !== '') {
                $nama    = mb_strtolower((string)($row['full_name'] ?? ''), 'UTF-8');
                $nisn    = mb_strtolower((string)($row['nisn'] ?? ''), 'UTF-8');
                $keyword = mb_strtolower($q, 'UTF-8');
                $match   = (strpos($nama, $keyword) !== false) || (strpos($nisn, $keyword) !== false);
            }

            if ($match && $gender !== '') {
                $g = mb_strtolower((string)($row['gender'] ?? ''), 'UTF-8');
                $match = ($g === mb_strtolower($gender, 'UTF-8'));
            }

            return $match;
        }));

        // Hitung aktif/nonaktif dari hasil filter
        $SiswaAktif = 0;
        $SiswaNonAktif = 0;
        foreach ($filtered as $r) {
            $flag = (int)($r['user_active'] ?? 0);
            if ($flag === 1) $SiswaAktif++;
            else $SiswaNonAktif++;
        }

        $data = [
            'title'         => 'Data siswa | SDN Talun 2 Kota Serang',
            'sub_judul'     => 'Data Siswa/i',
            'nav_link'      => 'Data Siswa',
            'd_siswa'       => $filtered,       // now includes laporan_count
            'q'             => $q,
            'gender'        => $gender,
            'SiswaAktif'    => $SiswaAktif,
            'SiswaNonAktif' => $SiswaNonAktif,
            'totalSiswa'    => count($filtered),
        ];

        return view('pages/operator/data_siswa', $data);
    }



    public function page_tambah_siswa()
    {
        // Akun "siswa" yang belum punya entri di tb_siswa
        $belumIsi = $this->UserModel
            ->select('u.id_user, u.username, u.email, u.role, u.is_active')
            ->from('tb_users u', true) // overwrite FROM
            ->join('tb_siswa s', 's.user_id = u.id_user', 'left')
            ->where('u.role', 'siswa')
            ->where('u.is_active', 1)
            ->where('s.id_siswa', null)
            ->groupBy('u.id_user, u.username, u.email, u.role, u.is_active')
            ->orderBy('u.username', 'ASC')
            ->findAll();

        // ===== Ambil daftar kelas dari KelasModel =====
        // Sesuaikan kolom nama kelas sesuai skema kamu:
        //   - jika kolomnya "nama_kelas", pakai select di bawah
        //   - jika kolomnya "nama", ganti jadi: ->select('id_kelas, nama AS nama_kelas')
        $optKelas = $this->ModelKelas
            ->select('id_kelas, nama_kelas')   // <-- ganti ke 'id_kelas, nama AS nama_kelas' bila perlu
            ->orderBy('nama_kelas', 'ASC')
            ->findAll(200);

        return view('pages/operator/tambah_siswa', [
            'title'         => 'Tambah siswa | SMP PGRI',
            'sub_judul'     => 'Tambah Siswa/i',
            'nav_link'      => 'Tambah Siswa',
            'd_user'        => $belumIsi,
            'eligibleCount' => count($belumIsi),
            'optKelas'      => $optKelas,       // <-- kirim ke view
            'validation'    => \Config\Services::validation(),
        ]);
    }



    // === ACTION: Insert data siswa ===
    public function aksi_insert_siswa()
    {
        $req = $this->request;

        // ---------- RULES ----------
        $rules = [
            'user_id'     => ['rules' => 'required|is_natural_no_zero', 'errors' => [
                'required'           => 'User wajib dipilih.',
                'is_natural_no_zero' => 'User tidak valid.'
            ]],
            // KELAS WAJIB
            'kelas_id'    => ['rules' => 'required|is_natural_no_zero|is_not_unique[tb_kelas.id_kelas]', 'errors' => [
                'required'           => 'Kelas wajib dipilih.',
                'is_natural_no_zero' => 'Kelas tidak valid.',
                'is_not_unique'      => 'Kelas tidak ditemukan.'
            ]],
            'nisn'        => ['rules' => 'required|min_length[8]|max_length[16]|is_unique[tb_siswa.nisn]', 'errors' => [
                'required'   => 'NISN wajib diisi.',
                'min_length' => 'NISN minimal 8 digit.',
                'max_length' => 'NISN maksimal 16 digit.',
                'is_unique'  => 'NISN sudah terdaftar.'
            ]],
            'full_name'   => ['rules' => 'required|min_length[3]', 'errors' => [
                'required'   => 'Nama lengkap wajib diisi.',
                'min_length' => 'Nama minimal 3 karakter.'
            ]],
            'gender'      => ['rules' => 'required|in_list[L,P]', 'errors' => [
                'required' => 'Jenis kelamin wajib dipilih.',
                'in_list'  => 'Pilih L atau P.'
            ]],
            'birth_place' => ['rules' => 'required', 'errors' => ['required' => 'Tempat lahir wajib diisi.']],
            'birth_date'  => ['rules' => 'required|valid_date[Y-m-d]', 'errors' => [
                'required'   => 'Tanggal lahir wajib diisi.',
                'valid_date' => 'Format tanggal harus YYYY-MM-DD.'
            ]],
            'address'     => ['rules' => 'permit_empty', 'errors' => []],
            'parent_name' => ['rules' => 'required|min_length[3]', 'errors' => [
                'required'   => 'Nama orang tua wajib diisi.',
                'min_length' => 'Minimal 3 karakter.'
            ]],
            'phone'       => ['rules' => 'permit_empty|numeric|min_length[8]|max_length[20]', 'errors' => [
                'required'   => 'Nomor HP wajib diisi.',
                'numeric'    => 'Nomor HP harus angka.',
                'min_length' => 'Nomor HP minimal 8 digit.',
                'max_length' => 'Nomor HP maksimal 20 digit.'
            ]],
            'photo'       => [
                'rules' => 'permit_empty|is_image[photo]|max_size[photo,2048]|ext_in[photo,jpg,jpeg,png]|mime_in[photo,image/jpg,image/jpeg,image/png]',
                'errors' => [
                    'is_image' => 'File harus berupa gambar.',
                    'max_size' => 'Maksimal 2MB.',
                    'ext_in'   => 'Ekstensi wajib: jpg/jpeg/png.',
                    'mime_in'  => 'MIME harus image/jpg, image/jpeg, atau image/png.'
                ]
            ],
        ];

        if (! $this->validate($rules)) {
            session()->setFlashdata('sweet_error', 'Validasi gagal. Periksa kembali isian Anda.');
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        // ---------- AMBIL INPUT ----------
        $userId     = (int) $req->getPost('user_id');
        $kelasId    = (int) $req->getPost('kelas_id');          // <-- ambil kelas_id
        $nisn       = trim((string) $req->getPost('nisn'));
        $fullName   = trim((string) $req->getPost('full_name'));
        $gender     = (string) $req->getPost('gender');          // L / P
        $birthPlace = trim((string) $req->getPost('birth_place'));
        $birthDate  = (string) $req->getPost('birth_date');
        $address    = trim((string) $req->getPost('address'));
        $parentName = trim((string) $req->getPost('parent_name'));
        $phone      = trim((string) $req->getPost('phone'));

        // ---------- CEK USER VALID (role siswa & aktif) ----------
        $user = $this->UserModel
            ->select('id_user, role, is_active')
            ->where('id_user', $userId)
            ->first();

        if (! $user || $user['role'] !== 'siswa' || (int)$user['is_active'] !== 1) {
            session()->setFlashdata('sweet_error', 'User tidak valid / tidak aktif / bukan role siswa.');
            return redirect()->back()->withInput();
        }

        // ---------- CEK user_id SUDAH DIPAKAI DI tb_siswa? ----------
        $sudahAda = $this->SiswaModel->where('user_id', $userId)->first();
        if ($sudahAda) {
            session()->setFlashdata('sweet_error', 'User ini sudah memiliki data siswa.');
            return redirect()->back()->withInput();
        }

        // ---------- CEK nisn SUDAH ADA? (tambahan guard) ----------
        $nisnAda = $this->SiswaModel->where('nisn', $nisn)->first();
        if ($nisnAda) {
            session()->setFlashdata('sweet_error', 'NISN sudah terdaftar.');
            return redirect()->back()->withInput();
        }

        // (Opsional) Guard tambahan untuk kelas_id (di luar rules)
        // if (! $this->ModelKelas->where('id_kelas', $kelasId)->first()) {
        //     session()->setFlashdata('sweet_error', 'Kelas tidak ditemukan.');
        //     return redirect()->back()->withInput();
        // }

        // ---------- HANDLE FOTO ----------
        $uploadDir   = FCPATH . 'assets/img/uploads';
        $defaultSrc  = FCPATH . 'assets/img/user.png';
        $defaultName = 'user.png';

        if (! is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $photoFile = $req->getFile('photo');
        $photoName = null;

        if ($photoFile && $photoFile->isValid() && ! $photoFile->hasMoved()) {
            $ext       = strtolower($photoFile->getExtension() ?: 'jpg');
            $photoName = 'siswa_' . $userId . '_' . time() . '.' . $ext;
            try {
                $photoFile->move($uploadDir, $photoName);
            } catch (\Throwable $e) {
                session()->setFlashdata('sweet_error', 'Gagal menyimpan foto: ' . $e->getMessage());
                return redirect()->back()->withInput();
            }
        } else {
            $targetDefault = $uploadDir . DIRECTORY_SEPARATOR . $defaultName;
            if (! file_exists($targetDefault)) {
                @copy($defaultSrc, $targetDefault);
            }
            $photoName = $defaultName;
        }

        // ---------- INSERT ----------
        $dataInsert = [
            'user_id'     => $userId,
            'kelas_id'    => $kelasId,     // <-- simpan kelas_id
            'nisn'        => $nisn,
            'full_name'   => $fullName,
            'gender'      => $gender,
            'birth_place' => $birthPlace,
            'birth_date'  => $birthDate,
            'address'     => $address,
            'parent_name' => $parentName,
            'phone'       => $phone,
            'photo'       => $photoName,
        ];

        try {
            $this->SiswaModel->insert($dataInsert);
        } catch (\Throwable $e) {
            if ($photoName && $photoName !== $defaultName) {
                @unlink($uploadDir . DIRECTORY_SEPARATOR . $photoName);
            }
            session()->setFlashdata('sweet_error', 'Gagal menyimpan data: ' . $e->getMessage());
            return redirect()->back()->withInput();
        }

        session()->setFlashdata('sweet_success', 'Data siswa berhasil ditambahkan.');
        return redirect()->to(base_url('operator/data-siswa'));
    }


    public function page_edit_siswa(string $nisn)
    {
        $nisn = trim($nisn);

        // Ambil siswa + user + kelas; alias-kan kelas_id → id_kelas biar konsisten di view & aksi_update
        $siswa = $this->SiswaModel
            ->select([
                'tb_siswa.*',
                'tb_siswa.kelas_id AS id_kelas',        // <-- alias penting
                'tb_users.username AS user_name',
                'tb_kelas.nama_kelas AS kelas_name'
            ])
            ->join('tb_users', 'tb_users.id_user = tb_siswa.user_id', 'left')
            ->join('tb_kelas', 'tb_kelas.id_kelas = tb_siswa.kelas_id', 'left')
            ->where('tb_siswa.nisn', $nisn)
            ->first();

        if (! $siswa) {
            return redirect()->to(base_url('operator/data-siswa'))
                ->with('sweet_error', 'Data siswa tidak ditemukan.');
        }

        // Semua kelas untuk dropdown
        $kelasList = $this->ModelKelas   // pastikan nama model sesuai: ModelKelas atau KelasModel
            ->select('id_kelas, nama_kelas')
            ->orderBy('id_kelas', 'ASC') // atau 'nama_kelas' kalau penamaan bukan angka
            ->findAll();

        // (Opsional defensif) jika kelas siswa tidak ada di list (data lama), tambahkan sementara
        if (!empty($siswa['id_kelas']) && $siswa['id_kelas'] > 0) {
            $inList = array_search((int)$siswa['id_kelas'], array_column($kelasList, 'id_kelas'));
            if ($inList === false && !empty($siswa['kelas_name'])) {
                $kelasList[] = [
                    'id_kelas'   => (int)$siswa['id_kelas'],
                    'nama_kelas' => (string)$siswa['kelas_name'],
                ];
                // urutkan lagi
                usort($kelasList, fn($a, $b) => $a['id_kelas'] <=> $b['id_kelas']);
            }
        }

        $data = [
            'title'      => 'Edit siswa | SDN Talun 2 Kota Serang',
            'sub_judul'  => 'Edit Siswa/i',
            'nav_link'   => 'Edit Siswa',
            'siswa'      => $siswa,       // sudah punya 'id_kelas' (alias) & 'kelas_name'
            'kelasList'  => $kelasList,   // semua kelas untuk dropdown
            'validation' => \Config\Services::validation(),
        ];

        return view('pages/operator/edit_siswa', $data);
    }


    public function aksi_update_siswa(string $nisnParam)
    {
        $req = $this->request;

        $existing = $this->SiswaModel->where('nisn', $nisnParam)->first();
        if (! $existing) {
            session()->setFlashdata('sweet_error', 'Data siswa tidak ditemukan.');
            return redirect()->to(base_url('operator/data-siswa'));
        }

        $idSiswa = (int) ($existing['id_siswa'] ?? 0);
        $userId  = (int) ($existing['user_id'] ?? 0);

        $rules = [
            'nisn'        => "required|min_length[8]|max_length[16]|is_unique[tb_siswa.nisn,id_siswa,{$idSiswa}]",
            'full_name'   => 'required|min_length[3]',
            'gender'      => 'required|in_list[L,P]',
            'birth_place' => 'required',
            'birth_date'  => 'required|valid_date[Y-m-d]',
            'address'     => 'permit_empty',
            'parent_name' => 'required|min_length[3]',
            'phone'       => 'permit_empty|numeric|min_length[8]|max_length[20]',
            'photo'       => 'permit_empty|is_image[photo]|max_size[photo,2048]|ext_in[photo,jpg,jpeg,png]|mime_in[photo,image/jpg,image/jpeg,image/png]',
            'id_kelas'    => 'required|is_natural_no_zero|is_not_unique[tb_kelas.id_kelas]', // validasi input
        ];

        if (! $this->validate($rules)) {
            session()->setFlashdata('sweet_error', 'Validasi gagal. Periksa kembali isian Anda.');
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $nisnNew    = trim((string) $req->getPost('nisn'));
        $fullName   = trim((string) $req->getPost('full_name'));
        $gender     = (string) $req->getPost('gender');
        $birthPlace = trim((string) $req->getPost('birth_place'));
        $birthDate  = (string) $req->getPost('birth_date');
        $address    = trim((string) $req->getPost('address'));
        $parentName = trim((string) $req->getPost('parent_name'));
        $phone      = trim((string) $req->getPost('phone'));
        $photoOld   = trim((string) $req->getPost('photo_old'));
        $kelasId    = (int) $req->getPost('id_kelas');  // dari form

        // Validasi user existing...
        $user = $this->UserModel->select('id_user, role, is_active')->where('id_user', $userId)->first();
        if (! $user || $user['role'] !== 'siswa' || (int) $user['is_active'] !== 1) {
            session()->setFlashdata('sweet_error', 'User tidak valid / tidak aktif / bukan role siswa.');
            return redirect()->back()->withInput();
        }

        // Handle foto...
        $uploadDir   = FCPATH . 'assets' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'uploads';
        $defaultName = 'user.png';
        if (! is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }

        $photoFile = $req->getFile('photo');
        $photoName = $photoOld ?: $defaultName;

        if ($photoFile && $photoFile->isValid() && ! $photoFile->hasMoved()) {
            $ext       = strtolower($photoFile->getExtension() ?: 'jpg');
            $photoName = 'siswa_' . $userId . '_' . time() . '.' . $ext;
            try {
                $photoFile->move($uploadDir, $photoName);
                if (! empty($photoOld) && $photoOld !== $defaultName && $photoOld !== $photoName) {
                    $oldPath = $uploadDir . DIRECTORY_SEPARATOR . $photoOld;
                    if (is_file($oldPath)) {
                        @unlink($oldPath);
                    }
                }
            } catch (\Throwable $e) {
                session()->setFlashdata('sweet_error', 'Gagal menyimpan foto: ' . $e->getMessage());
                return redirect()->back()->withInput();
            }
        }

        // Simpan ke kolom 'kelas_id'
        $dataUpdate = [
            'user_id'     => $userId,
            'nisn'        => $nisnNew,
            'full_name'   => $fullName,
            'gender'      => $gender,
            'birth_place' => $birthPlace,
            'birth_date'  => $birthDate,
            'address'     => $address,
            'parent_name' => $parentName,
            'phone'       => $phone,
            'photo'       => $photoName,
            'kelas_id'    => $kelasId, // <-- konsisten dengan relasi di page_edit_siswa
        ];

        try {
            $this->SiswaModel->update($idSiswa, $dataUpdate);
        } catch (\Throwable $e) {
            session()->setFlashdata('sweet_error', 'Gagal mengubah data: ' . $e->getMessage());
            return redirect()->back()->withInput();
        }

        session()->setFlashdata('sweet_success', 'Data siswa berhasil diperbarui.');
        return redirect()->to(base_url('operator/data-siswa'));
    }




    public function page_detail_siswa(string $nisn)
    {
        $nisn = trim($nisn);

        // Ambil siswa by NISN + info kelas sekarang
        $detailSiswa = $this->SiswaModel
            ->select("
            tb_siswa.*,
            tb_users.username AS user_name,
            tb_users.username AS user_username,
            tb_siswa.kelas_id AS kelas_id_final,
            k.nama_kelas      AS nama_kelas
        ")
            ->join('tb_users', 'tb_users.id_user = tb_siswa.user_id', 'left')
            ->join('tb_kelas k', 'k.id_kelas = tb_siswa.kelas_id', 'left')
            ->where('tb_siswa.nisn', $nisn)
            ->first();

        if (! $detailSiswa) {
            session()->setFlashdata('sweet_error', 'Data siswa tidak ditemukan.');
            return redirect()->to(base_url('operator/data-siswa'));
        }

        $siswaId = (int) $detailSiswa['id_siswa'];

        // ===== Ambil TA aktif (fallback TA terbaru jika tidak ada yang aktif)
        $taAktif = $this->TahunAjaran
            ->where('is_active', 1)
            ->orderBy('tahun', 'DESC')
            ->orderBy('semester', 'DESC')
            ->first();

        if (! $taAktif) {
            $taAktif = $this->TahunAjaran
                ->orderBy('tahun', 'DESC')
                ->orderBy('semester', 'DESC')
                ->first();
        }

        $taAktifId = (int)($taAktif['id_tahun_ajaran'] ?? 0);

        // ===== Riwayat tb_siswa_tahun untuk siswa ini (join ke tahun ajaran untuk label)
        $riwayatTahun = $this->SiswaTahunanModel
            ->select('tb_siswa_tahun.*, ta.tahun, ta.semester, ta.is_active AS ta_is_active')
            ->join('tb_tahun_ajaran ta', 'ta.id_tahun_ajaran = tb_siswa_tahun.tahun_ajaran_id', 'left')
            ->where('tb_siswa_tahun.siswa_id', $siswaId)
            ->orderBy('ta.tahun', 'DESC')
            ->orderBy('ta.semester', 'DESC')
            ->findAll();

        // ===== Tentukan record yang akan diedit:
        $siswaTahunEdit = null;
        if ($taAktifId > 0) {
            $siswaTahunEdit = $this->SiswaTahunanModel
                ->where('siswa_id', $siswaId)
                ->where('tahun_ajaran_id', $taAktifId)
                ->first();
        }

        if (! $siswaTahunEdit && ! empty($riwayatTahun)) {
            $siswaTahunEdit = $riwayatTahun[0]; // yang paling baru berdasar order di atas
        }

        // ===== Supply dropdown data untuk view:
        $d_siswa = [[
            'id_siswa'  => $detailSiswa['id_siswa'],
            'full_name' => $detailSiswa['full_name'] ?? ($detailSiswa['nama_lengkap'] ?? '—'),
            'nisn'      => $detailSiswa['nisn'] ?? '',
        ]];

        // Tahun ajaran: tampilkan semua (aktif & tidak aktif)
        $d_tahun = $this->TahunAjaran
            ->select('id_tahun_ajaran, tahun, semester, is_active')
            ->orderBy('tahun', 'DESC')
            ->orderBy('semester', 'ASC')
            ->findAll();

        $data = [
            'title'          => 'Detail siswa | SDN Talun 2 Kota Serang',
            'sub_judul'      => 'Detail Siswa/i',
            'nav_link'       => 'Data Siswa',
            'siswa'          => $detailSiswa,

            'd_siswa'        => $d_siswa,
            'd_tahun'        => $d_tahun,
            'ta_aktif'       => $taAktif,
            'riwayatTahun'   => $riwayatTahun,
            'siswaTahunEdit' => $siswaTahunEdit,
        ];

        return view('pages/operator/detail_siswa', $data);
    }


    public function aksi_edit_detail_siswa()
    {
        $req = $this->request;

        // NISN sebagai sumber kebenaran siswa (bukan siswa_id dari POST)
        $nisn = trim((string) $req->getPost('nisn'));

        // Input utama
        $idSt          = (int) $req->getPost('id_siswa_tahun'); // boleh kosong -> insert
        $tahunAjaranId = (int) $req->getPost('tahun_ajaran_id');
        $status        = strtolower(trim((string) $req->getPost('status')));
        $tanggalMasuk  = $req->getPost('tanggal_masuk') ?: null;
        $tanggalKeluar = $req->getPost('tanggal_keluar') ?: null;

        // Validasi dasar
        $rules = [
            'nisn'            => 'required',
            'tahun_ajaran_id' => 'required|is_natural_no_zero',
            'status'          => 'required|in_list[aktif,keluar,lulus]',
            'tanggal_masuk'   => 'permit_empty|valid_date',
            'tanggal_keluar'  => 'permit_empty|valid_date',
        ];
        if (! $this->validate($rules)) {
            session()->setFlashdata('sweet_error', 'Validasi gagal. Periksa kembali isian Anda.');
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        // Aturan berbasis status
        if (empty($tanggalMasuk)) {
            session()->setFlashdata('sweet_error', 'Tanggal masuk wajib diisi.');
            return redirect()->back()->withInput()->with('errors', ['tanggal_masuk' => 'Wajib diisi.']);
        }
        $tsMasuk  = strtotime($tanggalMasuk) ?: null;
        $tsKeluar = $tanggalKeluar ? (strtotime($tanggalKeluar) ?: null) : null;
        if (! $tsMasuk) {
            session()->setFlashdata('sweet_error', 'Format tanggal masuk tidak valid.');
            return redirect()->back()->withInput()->with('errors', ['tanggal_masuk' => 'Format tanggal tidak valid (YYYY-MM-DD).']);
        }
        if ($status === 'aktif') {
            $tanggalKeluar = null;
            $tsKeluar = null;
        } else { // keluar/lulus
            if (empty($tanggalKeluar) || ! $tsKeluar) {
                session()->setFlashdata('sweet_error', 'Tanggal keluar wajib diisi untuk status Keluar/Lulus.');
                return redirect()->back()->withInput()->with('errors', ['tanggal_keluar' => 'Wajib diisi saat status Keluar/Lulus.']);
            }
            if ($tsKeluar < $tsMasuk) {
                session()->setFlashdata('sweet_error', 'Tanggal keluar tidak boleh lebih awal dari tanggal masuk.');
                return redirect()->back()->withInput()->with('errors', ['tanggal_keluar' => 'Harus ≥ tanggal masuk.']);
            }
        }

        // Resolve siswa dari NISN
        $siswaRow = $this->SiswaModel
            ->select('id_siswa, nisn, full_name')
            ->where('nisn', $nisn)
            ->first();
        if (! $siswaRow) {
            session()->setFlashdata('sweet_error', 'Siswa dengan NISN tersebut tidak ditemukan.');
            return redirect()->back()->withInput();
        }
        $siswaId = (int) $siswaRow['id_siswa'];

        // Valid Tahun Ajaran
        $ta = $this->TahunAjaran->select('id_tahun_ajaran')->find($tahunAjaranId);
        if (! $ta) {
            session()->setFlashdata('sweet_error', 'Tahun ajaran tidak valid.');
            return redirect()->back()->withInput();
        }

        // Anti-tamper saat update
        if ($idSt > 0) {
            $own = $this->SiswaTahunanModel
                ->select('id_siswa_tahun, siswa_id')
                ->where('id_siswa_tahun', $idSt)
                ->first();
            if (! $own) {
                session()->setFlashdata('sweet_error', 'Record riwayat siswa tidak ditemukan.');
                return redirect()->back()->withInput();
            }
            if ((int)$own['siswa_id'] !== $siswaId) {
                session()->setFlashdata('sweet_error', 'Tidak diizinkan: record tidak sesuai dengan siswa (NISN) ini.');
                return redirect()->back()->withInput();
            }
        }

        // Cegah duplikat (siswa_id, tahun_ajaran_id)
        $dupe = $this->SiswaTahunanModel
            ->select('id_siswa_tahun')
            ->where('siswa_id', $siswaId)
            ->where('tahun_ajaran_id', $tahunAjaranId)
            ->where('id_siswa_tahun !=', $idSt)
            ->first();
        if ($dupe) {
            session()->setFlashdata('sweet_error', 'Data untuk siswa & tahun ajaran tersebut sudah ada.');
            return redirect()->back()->withInput()->with('errors', [
                'tahun_ajaran_id' => 'Riwayat siswa untuk tahun ajaran ini sudah tersimpan.',
            ]);
        }

        // Payload final
        $payload = [
            'siswa_id'        => $siswaId,
            'tahun_ajaran_id' => $tahunAjaranId,
            'status'          => $status,
            'tanggal_masuk'   => date('Y-m-d', $tsMasuk),
            'tanggal_keluar'  => $tsKeluar ? date('Y-m-d', $tsKeluar) : null,
        ];

        try {
            if ($idSt > 0) {
                $this->SiswaTahunanModel->update($idSt, $payload);
                session()->setFlashdata('sweet_success', 'Riwayat siswa (tahun ajaran) berhasil diperbarui.');
            } else {
                $this->SiswaTahunanModel->insert($payload);
                session()->setFlashdata('sweet_success', 'Riwayat siswa (tahun ajaran) berhasil ditambahkan.');
            }
        } catch (\CodeIgniter\Database\Exceptions\DatabaseException $e) {
            if ((int)$e->getCode() === 1062 || stripos($e->getMessage(), 'Duplicate') !== false) {
                session()->setFlashdata('sweet_error', 'Duplikasi data: kombinasi siswa & tahun ajaran sudah ada.');
                return redirect()->back()->withInput()->with('errors', [
                    'tahun_ajaran_id' => 'Kombinasi siswa & tahun ajaran sudah ada.',
                ]);
            }
            session()->setFlashdata('sweet_error', 'Gagal menyimpan: ' . $e->getMessage());
            return redirect()->back()->withInput();
        } catch (\Throwable $e) {
            session()->setFlashdata('sweet_error', 'Gagal menyimpan: ' . $e->getMessage());
            return redirect()->back()->withInput();
        }

        $to = $nisn ? base_url('operator/detail-siswa/' . $nisn) : base_url('operator/data-siswa');
        return redirect()->to($to);
    }


    // OperatorController.php

    public function aksi_delete_siswa(string $nisn)
    {
        // // Disarankan: hanya izinkan POST/DELETE (hidden form + _method=DELETE)
        // if (! $this->request->is('post') && ! $this->request->is('delete')) {
        //     session()->setFlashdata('sweet_error', 'Metode tidak diizinkan.');
        //     return redirect()->to(base_url('operator/data-siswa'));
        // }

        // Ambil record berdasarkan NISN (bukan find, kecuali PK-mu memang NISN)
        $row = $this->SiswaModel
            ->select('id_siswa, nisn, photo')
            ->where('nisn', trim($nisn))
            ->first();

        if (! $row) {
            session()->setFlashdata('sweet_error', 'Data siswa tidak ditemukan.');
            return redirect()->to(base_url('operator/data-siswa'));
        }

        $uploadDir   = FCPATH . 'assets' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'uploads';
        $defaultName = 'user.png';
        $photoName   = (string)($row['photo'] ?? '');

        try {
            // Hapus di DB
            $this->SiswaModel->delete((int)$row['id_siswa']);

            // Hapus file foto kalau bukan default
            if ($photoName !== '' && $photoName !== $defaultName) {
                $path = $uploadDir . DIRECTORY_SEPARATOR . $photoName;
                if (is_file($path)) {
                    @unlink($path);
                }
            }
        } catch (\Throwable $e) {
            session()->setFlashdata('sweet_error', 'Gagal menghapus: ' . $e->getMessage());
            return redirect()->to(base_url('operator/data-siswa'));
        }

        session()->setFlashdata('sweet_success', 'Data siswa berhasil dihapus.');
        return redirect()->to(base_url('operator/data-siswa'));
    }

    // OperatorController.php
    public function page_profile()
    {
        $s = session();

        // pastikan login & role operator
        $userId = (int) ($s->get('id_user') ?? 0);
        $role   = (string) ($s->get('role') ?? '');
        if ($userId === 0) {
            $s->setFlashdata('sweet_error', 'Sesi berakhir. Silakan login kembali.');
            return redirect()->to(base_url('auth/logout'));
        }
        if ($role !== 'operator') {
            $s->setFlashdata('sweet_error', 'Akses ditolak. Halaman ini khusus operator.');
            return redirect()->to(base_url('auth/login'));
        }

        // ambil data operator langsung dari UserModel (termasuk photo)
        $operator = $this->UserModel
            ->select('id_user, username, role, email, is_active, created_at, updated_at') // pastikan kolom photo ada
            ->find($userId);

        if (! $operator) {
            $s->setFlashdata('sweet_error', 'User tidak ditemukan.');
            return redirect()->to(base_url('auth/logoutt'));
        }

        // url foto (fallback default)
        $photoName = trim((string)($operator['photo'] ?? ''));
        $photoUrl  = $photoName !== ''
            ? base_url('assets/img/uploads/' . $photoName)
            : base_url('assets/img/user.png');

        $data = [
            'title'     => 'Profil Operator | SDN Talun 2 Kota Serang',
            'nav_link'  => 'Profile',
            'sub_judul' => 'Profil Operator',
            'user'      => $operator,   // {id_user, username, role, email, is_active, created_at, updated_at, photo}
            'photoUrl'  => $photoUrl,
            'validation' => \Config\Services::validation()
        ];

        return view('pages/operator/profile', $data);
    }

    // EDIT PROFILE
    public function aksi_update_profile()
    {
        $session = session();
        $uid     = (int) $session->get('id_user');

        $user = $this->UserModel->find($uid);
        if (! $user) {
            return redirect()->back()->with('sweet_error', 'User tidak ditemukan.');
        }

        // Input mentah
        $usernameIn = (string) $this->request->getPost('username');
        $emailIn    = (string) $this->request->getPost('email');

        $isOperator = ((string) $session->get('role') === 'operator');

        // RULES
        $rules = [
            'username' => [
                'label'  => 'Username',
                'rules'  => "required|trim|min_length[4]|max_length[24]|regex_match[/^[A-Za-z0-9._]+$/]"
                    . "|is_unique[tb_users.username,id_user,{$uid}]",
                'errors' => [
                    'required'    => '{field} wajib diisi.',
                    'min_length'  => '{field} minimal {param} karakter.',
                    'max_length'  => '{field} maksimal {param} karakter.',
                    'regex_match' => '{field} hanya boleh huruf, angka, titik, atau underscore (tanpa spasi).',
                    'is_unique'   => '{field} sudah digunakan.',
                ],
            ],
            'email' => [
                'label'  => 'Email',
                'rules'  => "required|trim|valid_email|max_length[128]|is_unique[tb_users.email,id_user,{$uid}]",
                'errors' => [
                    'required'    => '{field} wajib diisi.',
                    'valid_email' => 'Format {field} tidak valid.',
                    'max_length'  => '{field} maksimal {param} karakter.',
                    'is_unique'   => '{field} sudah terdaftar.',
                ],
            ],
        ];

        // Hanya operator yang wajib kirim role & status
        if ($isOperator) {
            $rules['role'] = [
                'label'  => 'Role',
                'rules'  => 'required|in_list[operator,guru,siswa]',
                'errors' => [
                    'required' => '{field} wajib dipilih.',
                    'in_list'  => '{field} tidak valid. Pilih: operator, guru, atau siswa.',
                ],
            ];
            $rules['is_active'] = [
                'label'  => 'Status',
                'rules'  => 'required|in_list[0,1]',
                'errors' => [
                    'required' => '{field} wajib dipilih.',
                    'in_list'  => '{field} tidak valid. Pilih Aktif (1) atau Nonaktif (0).',
                ],
            ];
        }

        // Validasi
        if (! $this->validate($rules)) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $this->validator->getErrors())   // <-- view baca session('errors')
                ->with('sweet_error', 'Periksa kembali input Anda.')
                ->with('active_tab', 'account');
        }

        // Payload (normalisasi)
        $payload = [
            'id_user'    => $uid,
            'username'   => trim($usernameIn),
            'email'      => strtolower(trim($emailIn)),
            'updated_at' => date('Y-m-d H:i:s'),
        ];

        if ($isOperator) {
            $payload['role']      = (string) $this->request->getPost('role');
            $payload['is_active'] = (int) $this->request->getPost('is_active');
        } else {
            $payload['role']      = $user['role'];
            $payload['is_active'] = (int) $user['is_active'];
        }

        try {
            $this->UserModel->save($payload);

            // Sinkronkan session yang dipakai UI header
            $session->set('username', $payload['username']);
            $session->set('email', $payload['email']);
        } catch (\Throwable $e) {
            // 1062 = duplicate key (UNIQUE index di DB)
            if (strpos($e->getMessage(), '1062') !== false || stripos($e->getMessage(), 'Duplicate entry') !== false) {
                // Tampilkan di field email agar inline dengan form
                return redirect()->back()
                    ->withInput()
                    ->with('errors', ['email' => 'Email sudah terdaftar.'])
                    ->with('sweet_error', 'Periksa kembali input Anda.')
                    ->with('active_tab', 'account');
            }

            log_message('error', 'Profile update failed: {msg}', ['msg' => $e->getMessage()]);
            return redirect()->back()
                ->withInput()
                ->with('sweet_error', 'Gagal menyimpan perubahan.');
        }

        return redirect()->to(base_url('operator/profile'))
            ->with('sweet_success', 'Profil berhasil diperbarui.')
            ->with('active_tab', 'account');
    }




    public function aksi_update_password()
    {

        $session = session();
        $uid     = (int) $session->get('id_user');     // sesuaikan key session kamu
        $user    = $this->UserModel->find($uid);

        if (! $user) {
            return redirect()->back()->with('sweet_error', 'User tidak ditemukan.');
        }

        // RULES + ERRORS
        $rules = [
            'password' => [
                'label'  => 'Password Saat Ini',
                'rules'  => 'required',
                'errors' => [
                    'required' => '{field} wajib diisi.',
                ],
            ],
            'new_password' => [
                'label'  => 'Password Baru',
                'rules'  => 'required|min_length[8]|differs[password]',
                'errors' => [
                    'required'   => '{field} wajib diisi.',
                    'min_length' => '{field} minimal {param} karakter.',
                    'differs'    => '{field} harus berbeda dari Password Saat Ini.',
                ],
            ],
            'new_password_confirm' => [
                'label'  => 'Konfirmasi Password Baru',
                'rules'  => 'required|matches[new_password]',
                'errors' => [
                    'required' => '{field} wajib diisi.',
                    'matches'  => '{field} tidak sama dengan Password Baru.',
                ],
            ],
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('sweet_error', 'Periksa kembali input Anda.');
        }

        $curr = (string) $this->request->getPost('password');
        $new  = (string) $this->request->getPost('new_password');

        // ====== VERIFIKASI PASSWORD SAAT INI ======
        // Sesuaikan kolom hash di DB: 'password' / 'password_hash'
        $hashFromDb = (string) ($user['password'] ?? $user['password_hash'] ?? '');

        if ($hashFromDb === '' || ! password_verify($curr, $hashFromDb)) {
            // PENTING: pakai key field yang sama persis dengan di view: 'password'
            $validation = \Config\Services::validation();
            $validation->setError('password', 'Password saat ini salah.');
            return redirect()->back()
                ->withInput()
                ->with('validation', $validation)         // <— kirim sebagai 'validation'
                ->with('active_tab', 'security');         // (opsional) aktifkan tab keamanan
        }

        // ====== SIMPAN PASSWORD BARU (HASH) ======
        $newHash = password_hash($new, PASSWORD_ARGON2ID);

        try {
            $this->UserModel->update($uid, [
                // ganti kolom sesuai skema kamu
                'password'   => $newHash,            // atau 'password_hash' => $newHash
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'Update password gagal: {msg}', ['msg' => $e->getMessage()]);
            return redirect()->back()->withInput()->with('sweet_error', 'Gagal memperbarui password.');
        }

        // (opsional) re-generate session ID
        session()->regenerate();

        return redirect()->to(base_url('operator/profile'))
            ->with('sweet_success', 'Password berhasil diperbarui.');
    }

    // DATA GURU
    public function data_guru()
    {
        $req         = $this->request;
        $q           = trim((string) ($req->getGet('q') ?? ''));
        $gender      = strtoupper(trim((string) ($req->getGet('gender') ?? ''))); // L / P / ''
        $tahunNgajar = trim((string) ($req->getGet('tahun_ngajar') ?? ''));

        $guruModel = new \App\Models\ModelGuru();         // tb_guru
        $gtModel   = new \App\Models\GuruTahunanModel();  // tb_guru_tahun
        $gmModel   = new \App\Models\GuruMatpel();        // tb_guru_mapel

        // ==========================
        // 1) Ambil guru + filter q/gender + TAHUN_NGAJAR
        // ==========================
        $gq = $guruModel
            ->select('tb_guru.id_guru, tb_guru.nip, tb_guru.nama_lengkap, tb_guru.jenis_kelamin, tb_guru.jabatan, tb_guru.foto, tb_guru.status_active')
            ->orderBy('tb_guru.nama_lengkap', 'ASC');

        // Filter tahun ngajar → join ke tb_guru_tahun
        if ($tahunNgajar !== '' && ctype_digit($tahunNgajar)) {
            $gq->join('tb_guru_tahun gt', 'gt.guru_id = tb_guru.id_guru', 'inner')
                ->where('gt.tahun_ngajar', (int)$tahunNgajar);
        }

        // Filter gender
        if ($gender === 'L' || $gender === 'P') {
            $gq->where('tb_guru.jenis_kelamin', $gender);
        }

        // Filter pencarian nama/NIP
        if ($q !== '') {
            $gq->groupStart()
                ->like('tb_guru.nip', $q)
                ->orLike('tb_guru.nama_lengkap', $q)
                ->groupEnd();
        }

        $rows = $gq->findAll();

        // ==========================
        // 2) Dropdown semua tahun_ngajar (distinct dari tb_guru_tahun)
        // ==========================
        $listTahunRaw = $gtModel
            ->select('tahun_ngajar')
            ->groupBy('tahun_ngajar')
            ->orderBy('tahun_ngajar', 'DESC')
            ->findAll();

        $listTahun = array_column($listTahunRaw, 'tahun_ngajar') ?? [];

        // ==========================
        // 3) Flag has_laporan_ta (entri di tb_guru_tahun)
        //    Kalau $tahunNgajar diisi → hanya cek di tahun itu
        //    Kalau kosong → cek di semua tahun
        // ==========================
        $exists  = [];
        $existsQ = $gtModel->select('guru_id');

        if ($tahunNgajar !== '' && ctype_digit($tahunNgajar)) {
            $existsQ->where('tahun_ngajar', (int)$tahunNgajar);
        }

        $existsRows = $existsQ
            ->groupBy('guru_id')
            ->findAll();

        foreach ($existsRows as $er) {
            $exists[(int)$er['guru_id']] = true;
        }

        // ==========================
        // 4) Flag has_mapel (entri di tb_guru_mapel)
        //    Kalau $tahunNgajar diisi → cek hanya mapel di tahun itu
        //    Kalau kosong → cek mapel di tahun mana saja
        // ==========================
        $hasMapel = [];

        $mapelB = $gmModel->builder();
        $mapelB->select('id_guru');

        if ($tahunNgajar !== '' && ctype_digit($tahunNgajar)) {
            // di tb_guru_mapel kolomnya id_tahun_ajaran, isinya FK ke tahun_ajaran (sama dengan tahun_ngajar)
            $mapelB->where('id_tahun_ajaran', (int)$tahunNgajar);
        }

        $mapelB->groupBy('id_guru');

        $mapelRows = $mapelB->get()->getResultArray();

        foreach ($mapelRows as $mr) {
            $hasMapel[(int)$mr['id_guru']] = true;
        }

        // ==========================
        // 5) Sisipkan flag ke setiap guru
        // ==========================
        $d_guru = array_map(function (array $g) use ($exists, $hasMapel) {
            $gid = (int)$g['id_guru'];

            $g['has_laporan_ta'] = !empty($exists[$gid]);   // punya entri di tb_guru_tahun?
            $g['has_mapel']      = !empty($hasMapel[$gid]); // punya entri di tb_guru_mapel?

            return $g;
        }, $rows);

        return view('pages/operator/data_guru', [
            'title'        => 'Data Guru | SDN Talun 2 Kota Serang',
            'sub_judul'    => 'Data Guru',
            'nav_link'     => 'Data Guru',
            'd_guru'       => $d_guru,
            'q'            => $q,
            'gender'       => $gender,
            'tahun_ngajar' => $tahunNgajar,
            'listTahun'    => $listTahun,
            'totalGuru'    => count($d_guru),
        ]);
    }

    public function page_tambah_guru()
    {
        $belumIsi = $this->UserModel
            ->select('tb_users.*')
            ->join('tb_guru g', 'g.user_id = tb_users.id_user', 'left') // <-- pakai user_id
            ->where('tb_users.role', 'guru')
            ->where('tb_users.is_active', 1)
            ->where('g.id_guru', null)   // builder => "IS NULL"
            ->orderBy('tb_users.username', 'ASC')
            ->findAll();

        return view('pages/operator/tambah_guru', [
            'title'       => 'Tambah Guru | SDN Talun 2 Kota Serang',
            'sub_judul'   => 'Tambah Guru/i',
            'nav_link'    => 'Tambah Guru',
            'd_user'      => $belumIsi,
            'validation'  => \Config\Services::validation(),
        ]);
    }

    public function aksi_tambah_guru()
    {
        $req = $this->request;

        // ---------- RULES & Pesan Indonesia ----------
        $rules = [
            'user_id' => [
                'rules'  => 'required|is_natural_no_zero',
                'errors' => [
                    'required'            => 'User wajib dipilih.',
                    'is_natural_no_zero'  => 'User tidak valid.'
                ]
            ],
            'nip' => [
                'rules'  => 'required|min_length[8]|max_length[30]|is_unique[tb_guru.nip]',
                'errors' => [
                    'required'   => 'NIP wajib diisi.',
                    'min_length' => 'NIP minimal 8 karakter.',
                    'max_length' => 'NIP maksimal 30 karakter.',
                    'is_unique'  => 'NIP sudah terdaftar.'
                ]
            ],
            'nama_lengkap' => [
                'rules'  => 'required|min_length[3]',
                'errors' => [
                    'required'   => 'Nama lengkap wajib diisi.',
                    'min_length' => 'Nama lengkap minimal 3 karakter.'
                ]
            ],
            'jenis_kelamin' => [
                'rules'  => 'required|in_list[L,P]',
                'errors' => [
                    'required' => 'Jenis kelamin wajib dipilih.',
                    'in_list'  => 'Jenis kelamin harus L (Laki-laki) atau P (Perempuan).'
                ]
            ],
            'tgl_lahir' => [
                'rules'  => 'required|valid_date[Y-m-d]',
                'errors' => [
                    'required'   => 'Tanggal lahir wajib diisi.',
                    'valid_date' => 'Format tanggal harus YYYY-MM-DD.'
                ]
            ],
            'no_telp' => [
                'rules'  => 'permit_empty|numeric|min_length[8]|max_length[20]',
                'errors' => [
                    'numeric'    => 'No. Telepon harus berupa angka.',
                    'min_length' => 'No. Telepon minimal 8 digit.',
                    'max_length' => 'No. Telepon maksimal 20 digit.'
                ]
            ],
            'alamat' => [
                'rules'  => 'permit_empty',
                'errors' => []
            ],
            'foto' => [
                'rules'  => 'permit_empty|is_image[foto]|max_size[foto,2048]|ext_in[foto,jpg,jpeg,png]|mime_in[foto,image/jpg,image/jpeg,image/png]',
                'errors' => [
                    'is_image' => 'File foto harus berupa gambar.',
                    'max_size' => 'Ukuran foto maksimal 2MB.',
                    'ext_in'   => 'Ekstensi foto harus jpg, jpeg, atau png.',
                    'mime_in'  => 'MIME foto harus image/jpg, image/jpeg, atau image/png.'
                ]
            ],
            'status_active' => [
                'rules'  => 'required|in_list[0,1]',
                'errors' => [
                    'required' => 'Status aktif wajib diisi.',
                    'in_list'  => 'Status aktif hanya boleh 0 (nonaktif) atau 1 (aktif).'
                ]
            ],
            'jabatan' => [
                'rules'  => 'permit_empty|in_list[Kepala Sekolah,Guru Mapel,Wali Kelas]',
                'errors' => [
                    'in_list' => 'Jabatan tidak valid.'
                ]
            ],
        ];

        if (!$this->validate($rules)) {
            session()->setFlashdata('sweet_error', 'Validasi gagal. Periksa kembali isian Anda.');
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        // ---------- AMBIL INPUT ----------
        $userId       = (int) $req->getPost('user_id');
        $nip          = trim((string) $req->getPost('nip'));
        $namaLengkap  = trim((string) $req->getPost('nama_lengkap'));
        $jk           = (string) $req->getPost('jenis_kelamin'); // L/P
        $tglLahir     = (string) $req->getPost('tgl_lahir');     // Y-m-d
        $noTelp       = trim((string) $req->getPost('no_telp'));
        $alamat       = trim((string) $req->getPost('alamat'));
        $statusActive = (int) $req->getPost('status_active');

        $jabatanPost  = trim((string) $req->getPost('jabatan'));
        $whitelistJabatan = ['Kepala Sekolah', 'Guru Mapel', 'Wali Kelas'];
        $jabatan = in_array($jabatanPost, $whitelistJabatan, true) ? $jabatanPost : null;

        // ---------- CEK USER VALID ----------
        $user = $this->UserModel
            ->select('id_user, role, is_active')
            ->where('id_user', $userId)
            ->first();

        if (!$user || $user['role'] !== 'guru' || (int) $user['is_active'] !== 1) {
            session()->setFlashdata('sweet_error', 'User tidak valid / tidak aktif / bukan role guru.');
            return redirect()->back()->withInput();
        }

        // ---------- CEK user_id / NIP SUDAH ADA ----------
        if ($this->ModelGuru->where('user_id', $userId)->first()) {
            session()->setFlashdata('sweet_error', 'User ini sudah memiliki data guru.');
            return redirect()->back()->withInput();
        }
        if ($this->ModelGuru->where('nip', $nip)->first()) {
            session()->setFlashdata('sweet_error', 'NIP sudah terdaftar.');
            return redirect()->back()->withInput();
        }

        // ---------- RULE UNIK: Kepala Sekolah HANYA 1 ----------
        if ($jabatan === 'Kepala Sekolah') {
            $sudahAdaKepsek = $this->ModelGuru
                ->where("LOWER(TRIM(jabatan))", "kepala sekolah")
                ->countAllResults() > 0;

            if ($sudahAdaKepsek) {
                session()->setFlashdata(
                    'sweet_error',
                    'Hanya boleh 1 (satu) guru dengan jabatan "Kepala Sekolah". Silakan ubah jabatan Kepala Sekolah yang sudah ada terlebih dahulu.'
                );
                return redirect()->back()->withInput();
            }
        }

        // ---------- HANDLE FOTO ----------
        $uploadDir   = FCPATH . 'assets' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'uploads';
        $defaultSrc  = FCPATH . 'assets' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'user.png';
        $defaultName = 'user.png';

        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }

        $fotoFile = $req->getFile('foto');
        $fotoName = null;

        if ($fotoFile && $fotoFile->isValid() && !$fotoFile->hasMoved()) {
            $ext      = strtolower($fotoFile->getExtension() ?: 'jpg');
            $fotoName = 'guru_' . $userId . '_' . time() . '.' . $ext;

            try {
                $fotoFile->move($uploadDir, $fotoName);
            } catch (\Throwable $e) {
                session()->setFlashdata('sweet_error', 'Gagal menyimpan foto: ' . $e->getMessage());
                return redirect()->back()->withInput();
            }
        } else {
            $targetDefault = $uploadDir . DIRECTORY_SEPARATOR . $defaultName;
            if (!is_file($targetDefault)) {
                @copy($defaultSrc, $targetDefault);
            }
            $fotoName = $defaultName;
        }

        // ---------- INSERT ----------
        $dataInsert = [
            'user_id'       => $userId,
            'nip'           => $nip,
            'nama_lengkap'  => $namaLengkap,
            'jenis_kelamin' => $jk,
            'tgl_lahir'     => $tglLahir,
            'no_telp'       => $noTelp,
            'alamat'        => $alamat,
            'foto'          => $fotoName,
            'status_active' => $statusActive,
            'jabatan'       => $jabatan,
        ];

        try {
            $this->ModelGuru->insert($dataInsert);
        } catch (\Throwable $e) {
            if ($fotoName && $fotoName !== $defaultName) {
                @unlink($uploadDir . DIRECTORY_SEPARATOR . $fotoName);
            }
            session()->setFlashdata('sweet_error', 'Gagal menyimpan data guru: ' . $e->getMessage());
            return redirect()->back()->withInput();
        }

        session()->setFlashdata('sweet_success', 'Data guru berhasil ditambahkan.');
        return redirect()->to(base_url('operator/data-guru'));
    }


    public function page_edit_guru(string $nip)
    {
        $guru = $this->ModelGuru
            ->select('tb_guru.*, tb_users.username AS user_name, tb_users.id_user AS fresh_user_id')
            ->join('tb_users', 'tb_users.id_user = tb_guru.user_id', 'left')
            ->where('tb_guru.nip', $nip)
            ->first();

        if (!$guru) {
            session()->setFlashdata('sweet_error', 'Data guru tidak ditemukan.');
            return redirect()->to(base_url('operator/data-guru'));
        }

        // Ambil hanya 1 user “terbaru” MILIK guru ini (berdasarkan relasi user_id yang sama)
        // Artinya dropdown akan menampilkan 1 opsi: user yang saat ini ter-relasi + paling baru updated.
        $optUsers = $this->UserModel
            ->select('id_user, username, email, updated_at')
            ->where('id_user', (int)($guru['user_id'] ?? 0))
            ->orderBy('updated_at', 'DESC')
            ->limit(1)
            ->findAll();

        return view('pages/operator/edit_guru', [
            'title'      => 'Edit Guru | SDN Talun 2 Kota Serang',
            'sub_judul'  => 'Edit Guru',
            'nav_link'   => 'Edit Guru',
            'd_guru'     => $guru,
            'optUsers'   => $optUsers, // ← dropdown source
            'validation' => \Config\Services::validation(),
        ]);
    }


    public function aksi_update_guru(string $nipParam)
    {
        $nip = urldecode($nipParam);

        // 1) Ambil record existing
        $existing = $this->ModelGuru->where('nip', $nip)->first();
        if (! $existing) {
            session()->setFlashdata('sweet_error', 'Data guru tidak ditemukan.');
            return redirect()->to(base_url('operator/data-guru'));
        }

        $idGuru = (int)($existing['id_guru'] ?? 0);
        $userId = (int)($existing['user_id'] ?? 0); // LOCK user_id dari DB (abaikan input view)

        // 2) VALIDASI
        $rules = [
            'nip' => [
                'rules'  => "required|min_length[8]|max_length[30]|is_unique[tb_guru.nip,id_guru,{$idGuru}]",
                'errors' => [
                    'required'   => 'NIP wajib diisi.',
                    'min_length' => 'NIP minimal 8 digit.',
                    'max_length' => 'NIP maksimal 30 digit.',
                    'is_unique'  => 'NIP sudah terdaftar.',
                ],
            ],
            'nama_lengkap' => [
                'rules'  => 'required|min_length[3]',
                'errors' => [
                    'required'   => 'Nama lengkap wajib diisi.',
                    'min_length' => 'Nama lengkap minimal 3 karakter.',
                ],
            ],
            'jenis_kelamin' => [
                'rules'  => 'required|in_list[L,P]',
                'errors' => [
                    'required' => 'Jenis kelamin wajib dipilih.',
                    'in_list'  => 'Jenis kelamin harus L (Laki-laki) atau P (Perempuan).',
                ],
            ],
            'tgl_lahir' => [
                'rules'  => 'required|valid_date[Y-m-d]',
                'errors' => [
                    'required'   => 'Tanggal lahir wajib diisi.',
                    'valid_date' => 'Format tanggal lahir tidak valid (gunakan YYYY-MM-DD).',
                ],
            ],
            'no_telp' => [
                'rules'  => 'permit_empty|numeric|min_length[8]|max_length[20]',
                'errors' => [
                    'numeric'    => 'No. HP/WhatsApp harus berupa angka.',
                    'min_length' => 'No. HP/WhatsApp minimal 8 digit.',
                    'max_length' => 'No. HP/WhatsApp maksimal 20 digit.',
                ],
            ],
            'alamat' => [
                'rules'  => 'permit_empty',
                'errors' => [],
            ],
            'foto' => [
                'rules'  => 'permit_empty|is_image[foto]|max_size[foto,2048]|ext_in[foto,jpg,jpeg,png]|mime_in[foto,image/jpg,image/jpeg,image/png]',
                'errors' => [
                    'is_image' => 'File yang diunggah harus berupa gambar.',
                    'max_size' => 'Ukuran foto maksimal 2 MB.',
                    'ext_in'   => 'Ekstensi foto harus jpg, jpeg, atau png.',
                    'mime_in'  => 'Tipe file foto tidak didukung (harus image/jpg, image/jpeg, atau image/png).',
                ],
            ],
            'status_active' => [
                'rules'  => 'required|in_list[0,1]',
                'errors' => [
                    'required' => 'Status aktif wajib diisi.',
                    'in_list'  => 'Status aktif hanya boleh 0 (Nonaktif) atau 1 (Aktif).',
                ],
            ],
            'jabatan' => [
                'rules'  => 'permit_empty|in_list[Kepala Sekolah,Guru Mapel,Wali Kelas]',
                'errors' => [
                    'in_list' => 'Jabatan tidak valid.',
                ],
            ],
        ];

        if (! $this->validate($rules)) {
            session()->setFlashdata('sweet_error', 'Validasi gagal. Periksa kembali isian Anda.');
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        // 3) Ambil input (TANPA user_id)
        $nipNew       = trim((string)$this->request->getPost('nip'));
        $namaLengkap  = trim((string)$this->request->getPost('nama_lengkap'));
        $jk           = (string)$this->request->getPost('jenis_kelamin');
        $tglLahir     = (string)$this->request->getPost('tgl_lahir');
        $noTelp       = trim((string)$this->request->getPost('no_telp'));
        $alamat       = trim((string)$this->request->getPost('alamat'));
        $statusActive = (int)$this->request->getPost('status_active');

        $jabatanPost       = trim((string)$this->request->getPost('jabatan'));
        $whitelistJabatan  = ['Kepala Sekolah', 'Guru Mapel', 'Wali Kelas'];
        $jabatan           = $jabatanPost !== '' && in_array($jabatanPost, $whitelistJabatan, true) ? $jabatanPost : null;

        // (opsional) pastikan user masih role guru
        $user = $this->UserModel->select('id_user, role')->where('id_user', $userId)->first();
        if (! $user || ($user['role'] ?? '') !== 'guru') {
            session()->setFlashdata('sweet_error', 'User tidak valid / bukan role guru.');
            return redirect()->back()->withInput();
        }

        // === 3a) CEK UNIK: "Kepala Sekolah" HANYA 1 ORANG (seluruh tabel) ===
        // Jika jabatan yang diajukan adalah "Kepala Sekolah", pastikan tidak ada guru lain yang sudah jadi KS.
        if ($jabatan === 'Kepala Sekolah') {
            $sudahAdaKS = $this->ModelGuru
                ->where('LOWER(jabatan)', 'kepala sekolah')
                ->where('id_guru !=', $idGuru)          // selain dirinya
                // ->where('status_active', 1)           // aktif saja? buka komentar jika mau batasi ke yang aktif
                ->countAllResults();

            if ($sudahAdaKS > 0) {
                // Blok dan tampilkan alert
                session()->setFlashdata('sweet_error', 'Jabatan "Kepala Sekolah" sudah terisi. Hanya boleh 1 orang.');
                return redirect()->back()->withInput();
            }
        }

        // 4) Handle foto
        $uploadDir   = FCPATH . 'assets/img/uploads';
        $defaultName = 'user.png';
        if (! is_dir($uploadDir)) @mkdir($uploadDir, 0755, true);

        $fotoFile = $this->request->getFile('foto');
        $fotoLama = trim((string)($existing['foto'] ?? ''));
        $fotoBaru = $fotoLama ?: $defaultName;

        if ($fotoFile && $fotoFile->isValid() && ! $fotoFile->hasMoved()) {
            $ext = strtolower($fotoFile->getExtension() ?: 'jpg');
            $fotoBaru = 'guru_' . $userId . '_' . time() . '.' . $ext;
            try {
                $fotoFile->move($uploadDir, $fotoBaru);
                if ($fotoLama && $fotoLama !== $defaultName && $fotoLama !== $fotoBaru) {
                    $oldPath = $uploadDir . DIRECTORY_SEPARATOR . $fotoLama;
                    if (is_file($oldPath)) @unlink($oldPath);
                }
            } catch (\Throwable $e) {
                session()->setFlashdata('sweet_error', 'Gagal menyimpan foto: ' . $e->getMessage());
                return redirect()->back()->withInput();
            }
        }

        // 5) Update (user_id DIPAKSA dari DB)
        $dataUpdate = [
            'user_id'       => $userId,      // kunci di server
            'nip'           => $nipNew,
            'nama_lengkap'  => $namaLengkap,
            'jenis_kelamin' => $jk,
            'tgl_lahir'     => $tglLahir,
            'no_telp'       => $noTelp,
            'alamat'        => $alamat,
            'foto'          => $fotoBaru,
            'status_active' => $statusActive,
            'jabatan'       => $jabatan,     // sudah lolos cek unik KS
        ];

        try {
            $this->ModelGuru->update($idGuru, $dataUpdate);
        } catch (\Throwable $e) {
            session()->setFlashdata('sweet_error', 'Gagal mengubah data: ' . $e->getMessage());
            return redirect()->back()->withInput();
        }

        session()->setFlashdata('sweet_success', 'Data guru berhasil diperbarui.');
        return redirect()->to(base_url('operator/data-guru'));
    }


    public function page_detail_guru(string $nipRaw)
    {
        $nip = urldecode(trim($nipRaw));

        // --- Profil guru
        $guru = $this->ModelGuru
            ->select('g.*, g.jabatan AS jabatan, u.username AS user_name')
            ->from('tb_guru AS g')
            ->join('tb_users AS u', 'u.id_user = g.user_id', 'left')
            ->where('g.nip', $nip)
            ->first();

        if (!$guru) {
            session()->setFlashdata('sweet_error', 'Data guru tidak ditemukan.');
            return redirect()->to(base_url('operator/data-guru'));
        }
        $idGuru = (int)$guru['id_guru'];

        // --- Listing penugasan (untuk tabel ringkasan)
        $builder = $this->ModelGuruMatpel
            ->select('
            tb_guru_mapel.id_guru,
            tb_guru_mapel.id_mapel,
            tb_guru_mapel.id_tahun_ajaran,
            tb_guru_mapel.id_kelas,
            tb_guru_mapel.jam_per_minggu,
            tb_guru_mapel.keterangan,
            m.nama AS mapel,
            k.nama_kelas AS kelas,
            ta.start_date, ta.end_date, ta.semester
        ')
            ->join('tb_mapel m', 'm.id_mapel = tb_guru_mapel.id_mapel', 'inner')
            ->join('tb_tahun_ajaran ta', 'ta.id_tahun_ajaran = tb_guru_mapel.id_tahun_ajaran', 'inner')
            ->join('tb_kelas k', 'k.id_kelas = tb_guru_mapel.id_kelas', 'inner')
            ->where('tb_guru_mapel.id_guru', $idGuru);

        if (property_exists($this->ModelGuruMatpel, 'useSoftDeletes') && $this->ModelGuruMatpel->useSoftDeletes) {
            $builder->where('tb_guru_mapel.deleted_at', null);
        }

        $raw = $builder
            ->orderBy('ta.start_date', 'DESC')
            ->orderBy('m.nama', 'ASC')
            ->orderBy('k.nama_kelas', 'ASC')
            ->findAll();

        // --- Group: gabung kelas per (mapel, tahun_ajaran)
        $grouped = [];
        foreach ($raw as $r) {
            $idMap = (int)($r['id_mapel'] ?? 0);
            $idTa  = (int)($r['id_tahun_ajaran'] ?? 0);
            $key   = $idMap . '|' . $idTa;

            if (!isset($grouped[$key])) {
                $y1 = !empty($r['start_date']) ? (new \DateTime($r['start_date']))->format('Y') : '';
                $y2 = !empty($r['end_date'])   ? (new \DateTime($r['end_date']))->format('Y')   : '';
                $sem = trim((string)($r['semester'] ?? ''));
                $tahunAjar = $y1 && $y2 ? ($y1 . '/' . $y2 . ($sem !== '' ? ' - ' . $sem : '')) : ($sem ?: '');

                $grouped[$key] = [
                    'id_mapel'        => $idMap,
                    'mapel'           => (string)($r['mapel'] ?? ''),
                    'id_tahun_ajaran' => $idTa,
                    'tahun_ajaran'    => $tahunAjar,
                    'jam_per_minggu'  => (int)($r['jam_per_minggu'] ?? 0),
                    'keterangan'      => (string)($r['keterangan'] ?? ''),
                    'kelas_list'      => [],
                    'kelas_ids'       => [],
                ];
            }

            $grouped[$key]['kelas_list'][] = (string)($r['kelas'] ?? '');
            $grouped[$key]['kelas_ids'][]  = (int)($r['id_kelas'] ?? 0);
        }

        foreach ($grouped as &$g) {
            $pairs = array_map(fn($id, $nama) => ['id' => $id, 'nama' => $nama], $g['kelas_ids'], $g['kelas_list']);
            usort($pairs, fn($a, $b) => strcmp($a['nama'], $b['nama']));
            $g['kelas_ids']  = array_values(array_unique(array_column($pairs, 'id')));
            $g['kelas_list'] = array_values(array_unique(array_column($pairs, 'nama')));
        }
        unset($g);

        $penugasanGrouped = array_values($grouped);

        // --- Rows per baris (untuk tabel lama)
        $penugasanRows = array_map(function (array $r) {
            $y1 = !empty($r['start_date']) ? (new \DateTime($r['start_date']))->format('Y') : '';
            $y2 = !empty($r['end_date'])   ? (new \DateTime($r['end_date']))->format('Y')   : '';
            $sem = trim((string)($r['semester'] ?? ''));
            $tahunAjar = $y1 && $y2 ? ($y1 . '/' . $y2 . ($sem !== '' ? ' - ' . $sem : '')) : ($sem ?: '');
            return [
                'id_guru'         => (int)($r['id_guru'] ?? 0),
                'id_mapel'        => (int)($r['id_mapel'] ?? 0),
                'id_kelas'        => (int)($r['id_kelas'] ?? 0),
                'id_tahun_ajaran' => (int)($r['id_tahun_ajaran'] ?? 0),
                'mapel'           => (string)($r['mapel'] ?? ''),
                'kelas'           => (string)($r['kelas'] ?? ''),
                'tahun_ajaran'    => $tahunAjar,
                'jam_per_minggu'  => (int)($r['jam_per_minggu'] ?? 0),
                'keterangan'      => (string)($r['keterangan'] ?? ''),
            ];
        }, $raw);

        // --- Query param untuk preselect/filter form
        $qMapel = (int)($this->request->getGet('mapel') ?? 0);
        $qKelas = (int)($this->request->getGet('kelas') ?? 0);
        $qTa    = (int)($this->request->getGet('ta') ?? 0);

        // === OPTIONS DROPDOWN (master): ambil dari tabel master ===
        $optMapel = $this->ModelMatpel
            ->select('id_mapel, nama')
            ->orderBy('nama', 'ASC')
            ->findAll();

        $optKelas = $this->ModelKelas
            ->select('id_kelas, nama_kelas')
            ->orderBy('nama_kelas', 'ASC')
            ->findAll();

        // --- Tentukan baris default yang sedang diedit (untuk isian tunggal)
        $gmEdit = null;
        if ($qMapel && $qKelas && $qTa) {
            $gmEdit = $this->ModelGuruMatpel
                ->where([
                    'id_guru'         => $idGuru,
                    'id_mapel'        => $qMapel,
                    'id_kelas'        => $qKelas,
                    'id_tahun_ajaran' => $qTa,
                ])->first();
        }
        if (!$gmEdit && !empty($penugasanRows)) {
            $first  = $penugasanRows[0];
            $gmEdit = [
                'id_guru'         => $idGuru,
                'id_mapel'        => $first['id_mapel'],
                'id_kelas'        => $first['id_kelas'],
                'id_tahun_ajaran' => $first['id_tahun_ajaran'],
                'jam_per_minggu'  => $first['jam_per_minggu'],
                'keterangan'      => $first['keterangan'],
            ];
        }
        if (!isset($gmEdit) || !is_array($gmEdit)) {
            $gmEdit = [];
        }

        // --- PRESELECT (multi): ambil yang DIAMPU dari tb_guru_mapel
        // Mapel yang diampu (distinct), boleh difilter TA/kelas via query param
        $mapelDiampuQ = $this->ModelGuruMatpel
            ->select('id_mapel')
            ->where('id_guru', $idGuru);
        if ($qTa > 0) {
            $mapelDiampuQ->where('id_tahun_ajaran', $qTa);
        }
        if ($qKelas > 0) {
            $mapelDiampuQ->where('id_kelas', $qKelas);
        }
        if (property_exists($this->ModelGuruMatpel, 'useSoftDeletes') && $this->ModelGuruMatpel->useSoftDeletes) {
            $mapelDiampuQ->where('deleted_at', null);
        }
        $gmEdit['mapel_ids'] = array_values(array_unique(array_map(
            'intval',
            $mapelDiampuQ->groupBy('id_mapel')->orderBy('id_mapel', 'ASC')->findColumn('id_mapel') ?? []
        )));
        if (empty($gmEdit['mapel_ids']) && !empty($gmEdit['id_mapel'])) {
            $gmEdit['mapel_ids'] = [(int)$gmEdit['id_mapel']];
        }

        // Kelas yang diampu untuk kombinasi mapel & TA aktif (multi-kelas di form)
        $gmEdit['id_kelas_list'] = [];
        if (!empty($gmEdit['id_mapel']) && !empty($gmEdit['id_tahun_ajaran'])) {
            $kelasListQ = $this->ModelGuruMatpel
                ->select('id_kelas')
                ->where([
                    'id_guru'         => $idGuru,
                    'id_mapel'        => (int)$gmEdit['id_mapel'],
                    'id_tahun_ajaran' => (int)$gmEdit['id_tahun_ajaran'],
                ])
                ->orderBy('id_kelas', 'ASC');
            if (property_exists($this->ModelGuruMatpel, 'useSoftDeletes') && $this->ModelGuruMatpel->useSoftDeletes) {
                $kelasListQ->where('deleted_at', null);
            }
            $kelasList = $kelasListQ->findColumn('id_kelas');
            $kelasList = array_values(array_unique(array_map('intval', $kelasList ?? [])));
            if (empty($kelasList) && !empty($gmEdit['id_kelas'])) {
                $kelasList = [(int)$gmEdit['id_kelas']];
            }
            $gmEdit['id_kelas_list'] = $kelasList;
        }

        // --- Opsi Tahun Ajaran (master)
        $optTahunAjaran = $this->TahunAjaran
            ->select('id_tahun_ajaran, start_date, end_date, semester, tahun')
            ->orderBy('start_date', 'DESC')->findAll();

        return view('pages/operator/detail_guru', [
            'title'             => 'Detail Guru | SMP PGRI',
            'sub_judul'         => 'Detail Guru',
            'nav_link'          => 'Data Guru',
            'guru'              => $guru,
            'penugasanRows'     => $penugasanRows,     // ringkasan baris
            'penugasanGrouped'  => $penugasanGrouped,  // 1 mapel/TA berisi banyak kelas
            'optMapel'          => $optMapel,          // DROPDOWN: semua mapel (tb_mapel)
            'optKelas'          => $optKelas,          // DROPDOWN: semua kelas (tb_kelas)
            'optTahunAjaran'    => $optTahunAjaran,
            'gmEdit'            => $gmEdit,            // PRESELECT: mapel_ids (diampu) & id_kelas_list (diampu)
        ]);
    }


    public function aksi_detail_update_guru_mapel(string $nipParam)
    {

        $nip = urldecode(trim($nipParam));



        // 1) Ambil guru

        $guru = $this->ModelGuru

            ->select('id_guru, jabatan')

            ->where('nip', $nip)

            ->first();



        if (!$guru) {

            return redirect()->to(base_url('operator/data-guru'))

                ->with('sweet_error', 'Guru tidak ditemukan.');
        }



        $idGuru  = (int) $guru['id_guru'];

        $jabatan = strtolower(trim($guru['jabatan']));



        // 2) Validasi input

        $rules = [

            'id_mapel'        => 'required|is_natural_no_zero',

            'id_tahun_ajaran' => 'required|is_natural_no_zero',

            'id_kelas'        => 'permit_empty',

            'id_kelas.*'      => 'is_natural_no_zero',

            'jam_per_minggu'  => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[40]',

            'keterangan'      => 'permit_empty|max_length[190]',

        ];

        $messages = [

            'id_mapel' => [

                'required'           => 'Mata pelajaran wajib dipilih.',

                'is_natural_no_zero' => 'Mata pelajaran tidak valid.',

            ],

            'id_tahun_ajaran' => [

                'required'           => 'Tahun ajaran wajib dipilih.',

                'is_natural_no_zero' => 'Tahun ajaran tidak valid.',

            ],

            'id_kelas.*' => [

                'is_natural_no_zero' => 'Data kelas tidak valid.',

            ],

            'jam_per_minggu' => [

                'required'               => 'Jam per minggu wajib diisi.',

                'integer'                => 'Jam per minggu harus berupa bilangan bulat.',

                'greater_than_equal_to'  => 'Jam per minggu minimal 0.',

                'less_than_equal_to'     => 'Jam per minggu maksimal 40.',

            ],

            'keterangan' => [

                'max_length' => 'Keterangan maksimal 190 karakter.',

            ],

        ];



        if (! $this->validate($rules, $messages)) {

            return redirect()->back()->withInput()

                ->with('errors', $this->validator->getErrors())

                ->with('sweet_error', 'Validasi gagal. Periksa kembali isian Anda.');
        }



        // 3) Ambil input

        $idMapel = (int) $this->request->getPost('id_mapel');

        $idTa    = (int) $this->request->getPost('id_tahun_ajaran');

        $jam     = (int) $this->request->getPost('jam_per_minggu');

        $ket     = trim((string) $this->request->getPost('keterangan')) ?: null;



        // Ambil kelas (bisa banyak)

        $kelasPost = $this->request->getPost('id_kelas');

        $kelasArr  = [];

        if (!is_null($kelasPost)) {

            $kelasArr = is_array($kelasPost) ? $kelasPost : [$kelasPost];

            $kelasArr = array_values(array_unique(array_filter(array_map('intval', $kelasArr))));
        }



        // 4) Validasi mapel

        $validMapel = $this->ModelMatpel->find($idMapel);

        if (!$validMapel) {

            return redirect()->back()->withInput()

                ->with('sweet_error', 'Mata pelajaran tidak ditemukan.');
        }



        // 5) Validasi kelas (jika diisi)

        if (!empty($kelasArr)) {

            $validKelas = $this->ModelKelas

                ->whereIn('id_kelas', $kelasArr)

                ->findColumn('id_kelas');



            if (count($validKelas ?? []) !== count($kelasArr)) {

                return redirect()->back()->withInput()

                    ->with('sweet_error', 'Terdapat kelas yang tidak valid.');
            }
        }



        $gmModel = $this->ModelGuruMatpel;

        $db      = \Config\Database::connect();

        $db->transBegin();



        try {

            // ================================

            // STEP PENTING: HAPUS DATA LAMA

            // ================================

            // Hapus SEMUA penugasan guru di tahun ajaran ini

            // (baik mapel maupun kelas sebelumnya)

            $gmModel->where('id_guru', $idGuru)

                ->where('id_tahun_ajaran', $idTa)

                ->delete();



            // ================================

            // INSERT DATA BARU

            // ================================

            if (empty($kelasArr)) {

                // tanpa kelas spesifik

                $gmModel->insert([

                    'id_guru'         => $idGuru,

                    'id_mapel'        => $idMapel,

                    'id_tahun_ajaran' => $idTa,

                    'jam_per_minggu'  => $jam,

                    'keterangan'      => $ket,

                ]);
            } else {

                // dengan beberapa kelas

                foreach ($kelasArr as $kid) {

                    $gmModel->insert([

                        'id_guru'         => $idGuru,

                        'id_mapel'        => $idMapel,

                        'id_tahun_ajaran' => $idTa,

                        'id_kelas'        => $kid,

                        'jam_per_minggu'  => $jam,

                        'keterangan'      => $ket,

                    ]);
                }
            }



            $db->transCommit();
        } catch (\Throwable $e) {

            $db->transRollback();

            return redirect()->back()->withInput()

                ->with('sweet_error', 'Gagal menyimpan data: ' . $e->getMessage());
        }



        return redirect()->to(base_url('operator/data-guru'))

            ->with('sweet_success', 'Data guru-mapel berhasil diperbarui.');
    }



    public function delete_data_guru($id = null)
    {
        $id = (int) $id;
        if ($id <= 0) {
            session()->setFlashdata('sweet_error', 'Parameter ID tidak valid.');
            return redirect()->to(base_url('operator/data-guru'));
        }

        $guruModel = new \App\Models\ModelGuru();
        $gmModel   = new \App\Models\GuruMatpel(); // tb_guru_mapel

        // Cek data guru
        $guru = $guruModel->find($id);
        if (!$guru) {
            session()->setFlashdata('sweet_error', 'Data guru tidak ditemukan.');
            return redirect()->to(base_url('operator/data-guru'));
        }

        // Cek ketergantungan: masih punya penugasan?
        $masihAdaPenugasan = $gmModel->where('id_guru', $id)->countAllResults(true) > 0;
        if ($masihAdaPenugasan) {
            session()->setFlashdata('sweet_error', 'Tidak bisa dihapus: guru masih memiliki penugasan. Hapus penugasan terlebih dahulu.');
            return redirect()->to(base_url('operator/data-guru'));
        }

        // (Opsional) Hapus foto lokal jika ada & bukan default/URL
        try {
            $foto = trim((string)($guru['foto'] ?? ''));
            if ($foto !== '' && !preg_match('~^https?://~i', $foto)) {
                $uploadsRel = 'assets/img/uploads/';     // sesuaikan path upload
                $defaultRel = 'assets/img/user.png';     // sesuaikan default
                $fullPath   = FCPATH . $uploadsRel . $foto;

                if (is_file($fullPath) && basename($fullPath) !== basename($defaultRel)) {
                    @unlink($fullPath);
                }
            }
        } catch (\Throwable $e) {
            // Abaikan kegagalan hapus file; lanjut ke delete DB
        }

        // Hapus data guru
        try {
            $guruModel->delete($id); // hard delete (tidak pakai SoftDeletes)
            session()->setFlashdata('sweet_success', 'Data guru berhasil dihapus.');
        } catch (\Throwable $e) {
            // Tangani FK error (MySQL 1451) atau error lain
            $msg = 'Gagal menghapus data guru.';
            if (strpos($e->getMessage(), '1451') !== false) {
                $msg = 'Gagal menghapus: data guru masih terikat dengan data lain.';
            }
            session()->setFlashdata('sweet_error', $msg);
        }

        return redirect()->to(base_url('operator/data-guru'));
    }
    // routes:
    // $routes->delete('operator/detail-guru/(:segment)/delete-all', 'Operator::aksi_hapus_semua_guru_mapel/$1');

    public function aksi_hapus_semua_guru_mapel(string $nipParam)
    {
        $nip = urldecode(trim($nipParam));

        // 1) Lock id_guru by NIP
        $guru = $this->ModelGuru->select('id_guru, nip')->where('nip', $nip)->first();
        if (! $guru) {
            session()->setFlashdata('sweet_error', 'Guru tidak ditemukan.');
            return redirect()->to(base_url('operator/data-guru'));
        }
        $idGuru = (int)$guru['id_guru'];

        // 2) Hapus semua penugasan mapel milik id_guru (semua mapel/kelas/TA)
        $db = \Config\Database::connect();
        $db->transStart();

        // pastikan model menunjuk ke tabel penugasan (tb_guru_mapel / tbl_guru_mapel sesuai skema Anda)
        $this->ModelGuruMatpel->where('id_guru', $idGuru)->delete();

        $db->transComplete();

        if ($db->transStatus() === false) {
            session()->setFlashdata('sweet_error', 'Gagal menghapus semua penugasan mapel guru.');
            return redirect()->back();
        }

        session()->setFlashdata('sweet_success', 'Semua penugasan mapel guru berhasil dihapus.');
        return redirect()->to(base_url('operator/data-guru'));
    }






    // DATA USER
    public function data_user()
    {
        $allUsers = $this->UserModel->findAll();

        $q    = trim((string) $this->request->getGet('q'));
        $role = strtolower(trim((string) $this->request->getGet('role'))); // dari form

        // terima hanya role yang valid
        $allowedRoles = ['operator', 'guru', 'siswa'];
        if (!in_array($role, $allowedRoles, true)) {
            $role = '';
        }

        // filter
        $filtered = array_filter($allUsers, function ($row) use ($q, $role) {
            $ok = true;

            if ($q !== '') {
                $u = strtolower(trim((string)($row['username'] ?? '')));
                $e = strtolower(trim((string)($row['email'] ?? '')));
                $k = strtolower($q);
                $ok = (strpos($u, $k) !== false) || (strpos($e, $k) !== false);
            }

            if ($ok && $role !== '') {
                $r = strtolower(trim((string)($row['role'] ?? '')));
                $ok = ($r === $role);
            }

            return $ok;
        });

        // urutkan by username (case-insensitive)
        usort($filtered, fn($a, $b) => strcasecmp((string)($a['username'] ?? ''), (string)($b['username'] ?? '')));

        // tanpa pagination: kirim semua
        $pageData = array_values($filtered); // reindex

        return view('pages/operator/data_user', [
            'title'     => 'Data User | SMP PGRI',
            'sub_judul' => 'Data Pengguna',
            'nav_link'  => 'Data User',
            'd_user'    => $pageData,   // semua data tampil
            'q'         => $q,
            'role'      => $role,
            // metadata opsional (tidak dipakai di view)
            'total'     => count($pageData),
            'pages'     => 1,
            'page'      => 1,
            'per_page'  => 'all',
        ]);
    }


    public function page_tambah_user()
    {
        $allUsers = $this->UserModel->findAll();

        $data = [
            'title' => 'Tambah user | SMP PGRI',
            'sub_judul' => 'Tambah User/i',
            'nav_link' => 'Tambah User',
            'd_user' => $allUsers,
            'validation' => \Config\Services::validation(),
        ];
        return view('pages/operator/tambah_user', $data);
    }
    public function aksi_insert_user()
    {
        $req = $this->request;

        // ---------- RULES ----------
        $rules = [
            'username' => [
                'rules'  => 'required|min_length[4]|max_length[24]|regex_match[/^[A-Za-z0-9._]+$/]|is_unique[tb_users.username]',
                'errors' => [
                    'required'    => 'Username wajib diisi.',
                    'min_length'  => 'Username minimal 4 karakter.',
                    'max_length'  => 'Username maksimal 24 karakter.',
                    'regex_match' => 'Username hanya boleh huruf, angka, titik (.) dan underscore (_), tanpa spasi.',
                    'is_unique'   => 'Username sudah terdaftar, silakan gunakan yang lain.'
                ]
            ],
            'password' => [
                'rules'  => 'required|min_length[6]',
                'errors' => [
                    'required'   => 'Password wajib diisi.',
                    'min_length' => 'Password minimal 6 karakter.'
                ]
            ],
            'email' => [
                'rules'  => 'required|valid_email|is_unique[tb_users.email]',
                'errors' => [
                    'required'    => 'Email wajib diisi.',
                    'valid_email' => 'Format email tidak valid.',
                    'is_unique'   => 'Email sudah terdaftar.'
                ]
            ],
            'role' => [
                'rules'  => 'required|in_list[operator,siswa,guru,admin]',
                'errors' => [
                    'required' => 'Role wajib dipilih.',
                    'in_list'  => 'Role harus salah satu dari: operator, siswa, guru, atau admin.'
                ]
            ],
            'is_active' => [
                'rules'  => 'required|in_list[0,1]',
                'errors' => [
                    'required' => 'Status aktif wajib diisi.',
                    'in_list'  => 'Status aktif hanya boleh 0 (nonaktif) atau 1 (aktif).'
                ]
            ],
        ];

        if (! $this->validate($rules)) {
            session()->setFlashdata('sweet_error', 'Validasi gagal. Periksa kembali isian Anda.');
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        // ---------- AMBIL & NORMALISASI INPUT ----------
        $username = trim((string) $req->getPost('username'));
        $password = (string) $req->getPost('password');
        $email    = strtolower(trim((string) $req->getPost('email'))); // normalisasi email ke lowercase
        $role     = (string) $req->getPost('role');
        $isActive = (int) $req->getPost('is_active');

        // Guard ekstra format username
        if (!preg_match('/^[A-Za-z0-9._]+$/', $username)) {
            session()->setFlashdata('sweet_error', 'Username hanya boleh huruf, angka, titik (.) dan underscore (_), tanpa spasi.');
            return redirect()->back()->withInput();
        }

        // ---------- DOUBLE-CHECK UNIQUENESS (server-side) ----------
        // Cek apakah sudah ada user dengan username atau email ini
        $existing = $this->UserModel
            ->select('username,email')
            ->groupStart()
            ->where('username', $username)
            ->orWhere('email', $email)
            ->groupEnd()
            ->first();

        if ($existing) {
            // Tentukan pesan yang tepat
            if (strcasecmp($existing['username'] ?? '', $username) === 0 && strcasecmp($existing['email'] ?? '', $email) === 0) {
                $msg = 'Username dan email sudah digunakan.';
            } elseif (strcasecmp($existing['username'] ?? '', $username) === 0) {
                $msg = 'Username sudah digunakan.';
            } else {
                $msg = 'Email sudah digunakan.';
            }
            session()->setFlashdata('sweet_error', $msg);
            // Kirim balik error spesifik untuk menampilkan di form
            return redirect()->back()->withInput()->with('errors', [
                'username' => (stripos($msg, 'Username') !== false) ? 'Username sudah terdaftar.' : null,
                'email'    => (stripos($msg, 'Email') !== false)    ? 'Email sudah terdaftar.'    : null,
            ]);
        }

        // ---------- HASH PASSWORD ----------
        $passwordHash = password_hash($password, PASSWORD_ARGON2ID);

        // ---------- INSERT DENGAN HANDLING RACE CONDITION ----------
        $db = \Config\Database::connect();
        $db->transStart(); // opsional tapi bagus untuk konsistensi

        $dataInsert = [
            'username'  => $username,
            'password'  => $passwordHash,
            'email'     => $email,
            'role'      => $role,
            'is_active' => $isActive,
        ];

        try {
            $this->UserModel->insert($dataInsert);
            $db->transComplete();

            if ($db->transStatus() === false) {
                throw new \RuntimeException('Transaksi gagal.');
            }
        } catch (\CodeIgniter\Database\Exceptions\DatabaseException $e) {
            // Tangkap duplicate key (MySQL: 1062)
            if ((int) $e->getCode() === 1062 || stripos($e->getMessage(), 'Duplicate') !== false) {
                // Cari kata kunci kolom yang bentrok dari pesan
                $msg = 'Data bentrok: username/email sudah digunakan.';
                if (stripos($e->getMessage(), 'username') !== false) {
                    $msg = 'Username sudah digunakan.';
                } elseif (stripos($e->getMessage(), 'email') !== false) {
                    $msg = 'Email sudah digunakan.';
                }
                session()->setFlashdata('sweet_error', $msg);
                return redirect()->back()->withInput()->with('errors', [
                    'username' => (stripos($msg, 'Username') !== false) ? 'Username sudah terdaftar.' : null,
                    'email'    => (stripos($msg, 'Email') !== false)    ? 'Email sudah terdaftar.'    : null,
                ]);
            }
            // Error DB lain
            session()->setFlashdata('sweet_error', 'Gagal menyimpan data user: ' . $e->getMessage());
            return redirect()->back()->withInput();
        } catch (\Throwable $e) {
            session()->setFlashdata('sweet_error', 'Gagal menyimpan data user: ' . $e->getMessage());
            return redirect()->back()->withInput();
        }

        session()->setFlashdata('sweet_success', 'User baru berhasil ditambahkan.');
        return redirect()->to(base_url('operator/data-user'));
    }


    public function page_edit_user(string $idUserRaw)
    {
        // id_user numerik; jangan pakai nip lagi
        $idUser = (int) $idUserRaw;

        // Ambil user dari UserModel (sesuaikan nama tabel/model-mu)
        $user = $this->UserModel
            ->select('*')              // atau sebutkan kolom yang kamu butuhkan
            ->where('id_user', $idUser)
            ->first();

        if (! $user) {
            session()->setFlashdata('sweet_error', 'Data user tidak ditemukan.');
            return redirect()->to(base_url('operator/data-user'));
        }

        $data = [
            'title'      => 'Edit User | SMP PGRI',
            'sub_judul'  => 'Edit User',
            'nav_link'   => 'Edit User',
            'd_user'     => $user,
            'validation' => \Config\Services::validation(),
        ];

        return view('pages/operator/edit_user', $data);
    }
    public function aksi_update_user(string $idUserRaw)
    {
        $idUser = (int) $idUserRaw;

        // --- Cek data user existing ---
        $existing = $this->UserModel->where('id_user', $idUser)->first();
        if (! $existing) {
            session()->setFlashdata('sweet_error', 'Data user tidak ditemukan.');
            return redirect()->to(base_url('operator/data-user'));
        }

        // --- Rules validator ---
        $rules = [
            'username' => [
                'rules'  => "required|min_length[3]|max_length[50]|regex_match[/^[A-Za-z0-9._]+$/]|is_unique[tb_users.username,id_user,{$idUser}]",
                'errors' => [
                    'required'    => 'Username wajib diisi.',
                    'min_length'  => 'Username minimal 3 karakter.',
                    'max_length'  => 'Username maksimal 50 karakter.',
                    'regex_match' => 'Username hanya huruf/angka/titik/underscore.',
                    'is_unique'   => 'Username sudah digunakan.',
                ],
            ],
            'password' => [
                'rules'  => 'permit_empty|min_length[6]',
                'errors' => [
                    'min_length' => 'Password minimal 6 karakter.',
                ],
            ],
            'email' => [
                'rules'  => "required|valid_email|is_unique[tb_users.email,id_user,{$idUser}]",
                'errors' => [
                    'required'    => 'Email wajib diisi.',
                    'valid_email' => 'Format email tidak valid.',
                    'is_unique'   => 'Email sudah digunakan.',
                ],
            ],
            'role' => [
                'rules'  => 'required|in_list[operator,siswa,guru,admin]',
                'errors' => [
                    'required' => 'Role wajib dipilih.',
                    'in_list'  => 'Role harus salah satu dari: operator, siswa, guru, admin.',
                ],
            ],
            'is_active' => [
                'rules'  => 'required|in_list[0,1]',
                'errors' => [
                    'required' => 'Status aktif wajib diisi.',
                    'in_list'  => 'Status aktif hanya 0 (Nonaktif) atau 1 (Aktif).',
                ],
            ],
        ];

        if (! $this->validate($rules)) {
            session()->setFlashdata('sweet_error', 'Validasi gagal. Periksa kembali isian Anda.');
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        // --- Ambil input & normalisasi ---
        $username = trim((string) $this->request->getPost('username'));
        $email    = strtolower(trim((string) $this->request->getPost('email')));
        $role     = (string) $this->request->getPost('role');
        $isActive = (int) $this->request->getPost('is_active');
        $password = (string) $this->request->getPost('password'); // opsional

        // Guard ekstra format username
        if (! preg_match('/^[A-Za-z0-9._]+$/', $username)) {
            session()->setFlashdata('sweet_error', 'Username hanya boleh huruf, angka, titik (.) dan underscore (_), tanpa spasi.');
            return redirect()->back()->withInput();
        }

        // --- Double-check duplikasi selain diri sendiri ---
        $conflict = $this->UserModel
            ->select('id_user, username, email')
            ->groupStart()
            ->where('username', $username)
            ->orWhere('email', $email)
            ->groupEnd()
            ->where('id_user !=', $idUser)
            ->first();

        if ($conflict) {
            $msg = 'Data bentrok: ';
            if (strcasecmp($conflict['username'] ?? '', $username) === 0 && strcasecmp($conflict['email'] ?? '', $email) === 0) {
                $msg .= 'username dan email sudah digunakan.';
            } elseif (strcasecmp($conflict['username'] ?? '', $username) === 0) {
                $msg .= 'username sudah digunakan.';
            } else {
                $msg .= 'email sudah digunakan.';
            }
            session()->setFlashdata('sweet_error', $msg);
            return redirect()->back()->withInput()->with('errors', [
                'username' => (stripos($msg, 'username') !== false) ? 'Username sudah terdaftar.' : null,
                'email'    => (stripos($msg, 'email') !== false)    ? 'Email sudah terdaftar.'    : null,
            ]);
        }

        // --- Siapkan data update ---
        $dataUpdate = [
            'username'  => $username,
            'email'     => $email,
            'role'      => $role,
            'is_active' => $isActive,
        ];
        if ($password !== '') {
            $dataUpdate['password'] = password_hash($password, PASSWORD_ARGON2ID);
        }

        // Early-exit jika tidak ada perubahan
        $noChange = true;
        foreach ($dataUpdate as $k => $v) {
            if (($existing[$k] ?? null) !== $v) {
                $noChange = false;
                break;
            }
        }
        if ($noChange) {
            session()->setFlashdata('sweet_info', 'Tidak ada perubahan yang disimpan.');
            return redirect()->to(base_url('operator/data-user'));
        }

        // --- Update tb_users ---
        try {
            $this->UserModel->update($idUser, $dataUpdate);
        } catch (\CodeIgniter\Database\Exceptions\DatabaseException $e) {
            if ((int) $e->getCode() === 1062 || stripos($e->getMessage(), 'Duplicate') !== false) {
                $msg = 'Gagal menyimpan: username/email sudah digunakan.';
                if (stripos($e->getMessage(), 'username') !== false) $msg = 'Gagal menyimpan: username sudah digunakan.';
                if (stripos($e->getMessage(), 'email') !== false)    $msg = 'Gagal menyimpan: email sudah digunakan.';
                session()->setFlashdata('sweet_error', $msg);
                return redirect()->back()->withInput()->with('errors', [
                    'username' => (stripos($msg, 'username') !== false) ? 'Username sudah terdaftar.' : null,
                    'email'    => (stripos($msg, 'email') !== false)    ? 'Email sudah terdaftar.'    : null,
                ]);
            }
            session()->setFlashdata('sweet_error', 'Gagal mengubah data user: ' . $e->getMessage());
            return redirect()->back()->withInput();
        } catch (\Throwable $e) {
            session()->setFlashdata('sweet_error', 'Gagal mengubah data user: ' . $e->getMessage());
            return redirect()->back()->withInput();
        }

        // --- SYNC tb_guru.status_active & tb_guru_tahun (khusus GURU) ---
        try {
            if ($role === 'guru' || ($existing['role'] ?? '') === 'guru') {
                // Temukan guru via user_id
                $guruRow = $this->ModelGuru
                    ->select('id_guru, status_active')
                    ->where('user_id', $idUser)
                    ->first();

                if ($guruRow) {
                    $guruId     = (int) $guruRow['id_guru'];
                    $wasActive  = (int) ($existing['is_active'] ?? 0);
                    $nowJakarta = (new \DateTime('now', new \DateTimeZone('Asia/Jakarta')))->format('Y-m-d');

                    // 1) Samakan status_active di tb_guru dengan is_active tb_users
                    //    (Permintaanmu: jika users.is_active = 0 → guru.status_active = 0; saat 1 → set 1 agar seiras)
                    $this->ModelGuru->update($guruId, ['status_active' => $isActive]);

                    // 2) Kelola tb_guru_tahun (SKIP jika belum ada baris)
                    $GuruTahun = $this->GuruTahunModel ?? new \App\Models\GuruTahunanModel();

                    $hasRows = $GuruTahun->where('guru_id', $guruId)->countAllResults();

                    if ($hasRows > 0) {
                        if ($wasActive === 1 && $isActive === 0) {
                            // Aktif → Nonaktif: set status nonaktif + tanggal_keluar = hari ini
                            $GuruTahun->where('guru_id', $guruId)
                                ->set([
                                    'status'         => 'nonaktif',   // pakai '0' jika skema numerik
                                    'tanggal_keluar' => $nowJakarta,
                                ])->update();
                        } elseif ($wasActive === 0 && $isActive === 1) {
                            // Nonaktif → Aktif: set status aktif + clear tanggal_keluar
                            $GuruTahun->where('guru_id', $guruId)
                                ->set([
                                    'status'         => 'aktif',      // pakai '1' jika skema numerik
                                    'tanggal_keluar' => null,
                                ])->update();

                            // Opsional: isi tanggal_masuk bila kosong
                            $GuruTahun->where('guru_id', $guruId)
                                ->where('(tanggal_masuk IS NULL OR tanggal_masuk = "")', null, false)
                                ->set(['tanggal_masuk' => $nowJakarta])
                                ->update();
                        } else {
                            // Tidak ada transisi → sinkronkan status saja (tanpa mengubah tanggal)
                            $GuruTahun->where('guru_id', $guruId)
                                ->set(['status' => ($isActive === 1 ? 'aktif' : 'nonaktif')])
                                ->update();
                        }
                    }
                    // Jika $hasRows == 0 → SKIP sesuai kesepakatan (tidak insert apa pun)
                }
            }
        } catch (\Throwable $e) {
            log_message('error', 'SYNC guru/guru_tahun gagal untuk user_id=' . $idUser . ' | ' . $e->getMessage());
        }

        session()->setFlashdata('sweet_success', 'Data user berhasil diperbarui.');
        return redirect()->to(base_url('operator/data-user'));
    }


    public function aksi_delete_data_user(string $idUserRaw)
    {
        $idUser = (int) $idUserRaw;

        // --- Cek data user existing ---
        $existing = $this->UserModel->where('id_user', $idUser)->first();
        if (!$existing) {
            session()->setFlashdata('sweet_error', 'Data user tidak ditemukan.');
            return redirect()->to(base_url('operator/data-user'));
        }

        try {
            $this->UserModel->delete($idUser);
        } catch (\Throwable $e) {
            session()->setFlashdata('sweet_error', 'Gagal menghapus data user: ' . $e->getMessage());
            return redirect()->back();
        }

        session()->setFlashdata('sweet_success', 'Data user berhasil dihapus.');
        return redirect()->to(base_url('operator/data-user'));
    }

    public function page_detail_user(string $idUserRaw)
    {
        $idUser = (int) urldecode(trim($idUserRaw)); // id numerik

        // Ambil data user dari UserModel
        $user = $this->UserModel
            ->select('id_user, username, email, role, is_active, created_at, updated_at')
            ->where('id_user', $idUser)
            ->first();

        if (! $user) {
            session()->setFlashdata('sweet_error', 'Data user tidak ditemukan.');
            return redirect()->to(base_url('operator/data-user'));
        }

        return view('pages/operator/detail_user', [
            'title'     => 'Detail User | SMP PGRI',
            'sub_judul' => 'Detail User',
            'nav_link'  => 'Data User',
            'user'      => $user,
        ]);
    }

    // DATA MATPEL
    public function data_matpel()
    {
        $req = $this->request;
        $q   = trim((string)($req->getGet('q') ?? ''));

        $builder = $this->ModelMatpel
            ->select('id_mapel, kode, nama, is_active') // sesuaikan kolom yang ada
            ->orderBy('nama', 'ASC');

        if ($q !== '') {
            // Pecah jadi beberapa kata; setiap kata harus ketemu di kode ATAU nama
            $terms = preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY);
            $builder->groupStart();
            foreach ($terms as $t) {
                $builder->groupStart()
                    ->like('kode', $t)
                    ->orLike('nama', $t)
                    ->groupEnd();
            }
            $builder->groupEnd();
        }

        $d_mapel = $builder->findAll();

        return view('pages/operator/data_matpel', [
            'title'     => 'Data Mata Pelajaran | SMP PGRI',
            'sub_judul' => 'Data Mata Pelajaran',
            'nav_link'  => 'Data Mata Pelajaran',
            'd_mapel'   => $d_mapel,
            'q'         => $q, // agar value input tetap terisi
        ]);
    }


    // ====== PAGE: Tambah MatPel ======
    public function page_tambah_matpel()
    {
        // Ambil semua (kalau perlu untuk list/cek) — opsional
        $all = $this->ModelMatpel->orderBy('id_mapel', 'ASC')->findAll();

        // Hitung saran kode berikutnya dari data AKTIF
        $kodeSaran = $this->suggestNextKode(); // e.g. "MP007" atau "003" tergantung data

        $data = [
            'title'      => 'Tambah MatPel | SMP PGRI',
            'sub_judul'  => 'Tambah Mata Pelajaran',
            'nav_link'   => 'Data Matpel',
            'd_mapel'    => $all,
            'kode_saran' => $kodeSaran,  // Kirim ke view, bisa jadikan default value
        ];
        return view('pages/operator/tambah_mapel', $data);
    }

    // ====== AKSI: Insert MatPel ======
    public function aksi_insert_matpel()
    {
        $rules = [
            'nama' => [
                'rules'  => 'required|min_length[3]',
                'errors' => [
                    'required'   => 'Nama mata pelajaran wajib diisi.',
                    'min_length' => 'Nama mata pelajaran minimal 3 karakter.',
                ]
            ],
            'is_active'  => [
                'rules'  => 'required|in_list[0,1]',
                'errors' => [
                    'required' => 'Status aktif wajib dipilih.',
                    'in_list'  => 'Status aktif hanya 0 atau 1.',
                ]
            ],
        ];

        if (! $this->validate($rules)) {
            session()->setFlashdata('sweet_error', 'Validasi gagal. Periksa kembali isian Anda.');
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $nama  = trim((string)$this->request->getPost('nama'));
        $aktif = (int)$this->request->getPost('is_active');

        // KODE DIBUAT DI SERVER (prefix MP + urut)
        $kodeFinal = $this->suggestNextKode('MP', 3);

        // Safety: pastikan belum pernah dipakai (aktif/nonaktif)
        $col = 'kode'; // atau 'kode_mapel'
        $dup = $this->ModelMatpel->where($col, $kodeFinal)->first();
        if ($dup) {
            // Sangat jarang terjadi, tapi aman kalau race condition
            session()->setFlashdata('sweet_error', 'Terjadi bentrok penomoran. Silakan submit ulang.');
            return redirect()->back()->withInput();
        }

        try {
            $this->ModelMatpel->insert([
                $col         => $kodeFinal,
                'nama' => $nama,
                'is_active'  => $aktif,
            ]);
        } catch (\Throwable $e) {
            session()->setFlashdata('sweet_error', 'Gagal menyimpan data: ' . $e->getMessage());
            return redirect()->back()->withInput();
        }

        session()->setFlashdata('sweet_success', "Mata pelajaran <b>{$kodeFinal}</b> berhasil ditambahkan.");
        return redirect()->to(base_url('operator/matpel'));
    }

    private function suggestNextKode(string $prefixDefault = 'MP', int $padDefault = 3): string
    {
        $col = 'kode'; // ganti ke 'kode_mapel' kalau kolommu bernama itu

        $rows = $this->ModelMatpel
            ->select($col)
            ->where('is_active', 1)
            ->like($col, $prefixDefault, 'after')   // hanya kode berawalan "MP"
            ->findAll();

        $maxNum = 0;
        $pad    = $padDefault;

        foreach ($rows as $r) {
            $kode = $this->normalizeKode((string)($r[$col] ?? '')); // trim + strtoupper
            if (strpos($kode, $prefixDefault) !== 0) continue;

            [$pre, $num, $len] = $this->splitKode($kode); // pecah ke [prefix, angka, panjangAngka]
            if ($pre !== $prefixDefault) continue;

            if ($num > $maxNum) {
                $maxNum = $num;
                $pad    = max($pad, $len); // jaga padding jika ada yang lebih panjang
            }
        }

        $nextNum = $maxNum + 1;
        $numStr  = str_pad((string)$nextNum, $pad, '0', STR_PAD_LEFT);
        return $prefixDefault . $numStr; // contoh: "MP001"
    }
    private function normalizeKode(string $kode): string
    {
        return strtoupper(trim($kode));
    }
    private function splitKode(string $kode): array
    {
        if (preg_match('/^(.*?)(\d+)$/', $kode, $m)) {
            $pre = $m[1] ?? '';
            $numStr = $m[2] ?? '';
            $num = (int)$numStr;
            $len = strlen($numStr);
            return [$pre, $num, $len];
        }
        return [$kode, 0, 0]; // tidak ada angka di belakang
    }

    // GET: /operator/edit-matpel/{id}
    public function page_edit_matpel(string $idRaw)
    {
        $id = (int) trim($idRaw);

        // Ambil satu data mapel by id_mapel
        $mapel = $this->ModelMatpel->where('id_mapel', $id)->first();
        if (! $mapel) {
            session()->setFlashdata('sweet_error', 'Mata pelajaran tidak ditemukan.');
            return redirect()->to(base_url('operator/matpel'));
        }

        $data = [
            'title'      => 'Edit MatPel | SMP PGRI',
            'sub_judul'  => 'Edit Mata Pelajaran',
            'nav_link'   => 'Data Matpel',
            'mapel'      => $mapel,
            'validation' => \Config\Services::validation(),
        ];

        return view('pages/operator/edit_mapel', $data);
    }


    // PUT: /operator/edit-matpel/{id}
    public function aksi_update_matpel(string $idRaw)
    {
        $id = (int) trim($idRaw);

        $existing = $this->ModelMatpel->where('id_mapel', $id)->first();
        if (! $existing) {
            session()->setFlashdata('sweet_error', 'Mata pelajaran tidak ditemukan.');
            return redirect()->to(base_url('operator/matpel'));
        }

        // Aturan validasi (kolom formulir: kode, nama, is_active)
        // Catatan: ganti 'kode' & 'nama' di bawah jika kolom DB Anda bernama 'kode_mapel' / 'nama_mapel'.
        $rules = [
            'nama' => [
                'rules'  => 'required|min_length[3]|max_length[100]',
                'errors' => [
                    'required'   => 'Nama mata pelajaran wajib diisi.',
                    'min_length' => 'Nama minimal 3 karakter.',
                    'max_length' => 'Nama maksimal 100 karakter.',
                ]
            ],
            'is_active' => [
                'rules'  => 'required|in_list[0,1]',
                'errors' => [
                    'required' => 'Status aktif wajib dipilih.',
                    'in_list'  => 'Status aktif tidak valid.',
                ]
            ],
        ];

        if (! $this->validate($rules)) {
            session()->setFlashdata('sweet_error', 'Validasi gagal. Periksa kembali isian Anda.');
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        // Ambil input
        $nama     = trim((string) $this->request->getPost('nama'));
        $isActive = (int) $this->request->getPost('is_active');

        // (Opsional) Normalisasi/format kode, mis. "MP001" (biarkan apa adanya jika memang boleh diedit manual)
        // $kode = strtoupper($kode);

        // Update
        $dataUpdate = [
            'nama'      => $nama,
            'is_active' => $isActive,
        ];

        try {
            $this->ModelMatpel->update($id, $dataUpdate);
        } catch (\Throwable $e) {
            session()->setFlashdata('sweet_error', 'Gagal menyimpan perubahan: ' . $e->getMessage());
            return redirect()->back()->withInput();
        }

        session()->setFlashdata('sweet_success', 'Mata pelajaran berhasil diperbarui.');
        return redirect()->to(base_url('operator/matpel'));
    }
    // Controller: Operator.php (contoh)
    public function page_detail_matpel(string $idRaw)
    {
        // Sanitasi & validasi id
        $id = (int) trim($idRaw);
        if (!$id) {
            session()->setFlashdata('sweet_error', 'Parameter tidak valid.');
            return redirect()->to(base_url('operator/matpel'));
        }

        // Ambil data mapel by id_mapel
        $mapel = $this->ModelMatpel
            ->where('id_mapel', $id)
            ->first();

        if (! $mapel) {
            session()->setFlashdata('sweet_error', 'Mata Pelajaran tidak ditemukan.');
            return redirect()->to(base_url('operator/matpel'));
        }

        // Kirim ke view
        return view('pages/operator/detail_mapel', [
            'title'     => 'Detail MatPel | SMP PGRI',
            'sub_judul' => 'Detail Mata Pelajaran',
            'nav_link'  => 'Data Matpel',
            'mapel'     => $mapel, // view sudah menormalkan nama kolom (kode/kode_mapel, nama/nama_mapel)
        ]);
    }
    public function aksi_delete_matpel(string $idRaw)
    {

        // Sanitasi ID
        $id = (int) trim($idRaw);
        if (!$id) {
            session()->setFlashdata('sweet_error', 'Parameter tidak valid.');
            return redirect()->to(base_url('operator/matpel'));
        }

        // Ambil data mapel (untuk validasi & pesan)
        $row = $this->ModelMatpel
            ->select('id_mapel, kode, nama, is_active')
            ->where('id_mapel', $id)
            ->first();

        if (! $row) {
            session()->setFlashdata('sweet_error', 'Mata pelajaran tidak ditemukan.');
            return redirect()->to(base_url('operator/matpel'));
        }

        // Normalisasi kolom kode/nama (tergantung skema)
        $kode = (string) ($row['kode'] ?? '');
        $nama = (string) ($row['nama'] ?? '');

        // Cek relasi: sudah dipakai di tb_guru_mapel?
        try {
            $db = \Config\Database::connect();
            $linked = $db->table('tb_guru_mapel')
                ->where('id_mapel', $id)
                ->countAllResults();

            if ($linked > 0) {
                session()->setFlashdata(
                    'sweet_error',
                    'Tidak dapat menghapus karena mata pelajaran ini sudah dipakai pada relasi/penugasan guru.'
                );
                return redirect()->to(base_url('operator/matpel'));
            }
        } catch (\Throwable $e) {
            session()->setFlashdata('sweet_error', 'Gagal memeriksa relasi: ' . $e->getMessage());
            return redirect()->to(base_url('operator/matpel'));
        }

        // Hapus
        try {
            $this->ModelMatpel->delete($id);
        } catch (\Throwable $e) {
            session()->setFlashdata('sweet_error', 'Gagal menghapus: ' . $e->getMessage());
            return redirect()->to(base_url('operator/matpel'));
        }

        session()->setFlashdata(
            'sweet_success',
            'Mata pelajaran' . ($nama ? " <b>{$nama}</b>" : '') . ($kode ? " ({$kode})" : '') . ' berhasil dihapus.'
        );
        return redirect()->to(base_url('operator/matpel'));
    }

    // TAHUN AJARAN 
    public function data_tahun_ajaran()
    {
        $req = $this->request;
        $q   = trim((string)($req->getGet('q') ?? ''));

        $builder = $this->TahunAjaran
            ->select('id_tahun_ajaran, tahun, semester, is_active'/* , 'start_date', 'end_date', 'keterangan' */) // sesuaikan kolom yang ada
            ->orderBy('is_active', 'DESC')
            ->orderBy('tahun', 'DESC')
            ->orderBy('semester', 'DESC');

        if ($q !== '') {
            // tiap kata harus match di tahun/semester/(keterangan jika ada)
            $terms = preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($terms as $t) {
                $builder->groupStart()
                    ->like('tahun', $t)
                    ->orLike('semester', $t)
                    // ->orLike('keterangan', $t) // buka jika kolom ada
                    ->groupEnd();
            }
        }

        $rows = $builder->findAll();

        return view('pages/operator/data_tahun_ajaran', [
            'title'          => 'Tahun Ajaran | SMP PGRI',
            'sub_judul'      => 'Tahun Ajaran',
            'nav_link'       => 'Tahun Ajaran',
            'd_TahunAjaran'  => $rows,
            'q'              => $q, // agar nilai input tetap terisi
        ]);
    }

    public function tambah_tahun_ajaran()
    {
        $data = [
            'title'      => 'Tambah Tahun Ajaran | SMP PGRI',
            'sub_judul' => 'Tambah Tahun Ajaran',
            'nav_link'  => 'Tambah Tahun Ajaran',
            'validation'    => \Config\Services::validation(),

        ];
        return view('pages/operator/tambah_tahun_ajaran', $data);
    }
    public function aksi_tahun_ajaran()
    {

        $data = [
            'tahun'      => trim((string) $this->request->getPost('tahun')),
            'semester'   => trim((string) $this->request->getPost('semester')),
            'start_date' => (string) $this->request->getPost('start_date'),
            'end_date'   => (string) $this->request->getPost('end_date'),
            // hidden input 0 + switch 1 -> gunakan hadirnya checkbox
            'is_active'  => $this->request->getPost('is_active') ? 1 : 0,
        ];

        // Validasi dasar
        $rules = [
            'tahun'      => [
                'label'  => 'Tahun',
                'rules'  => 'required|regex_match[/^\d{4}\/\d{4}$/]',
                'errors' => [
                    'required'    => 'Tahun wajib diisi.',
                    'regex_match' => 'Format tahun harus YYYY/YYYY (contoh: 2024/2025).',
                ],
            ],
            'semester'   => [
                'label'  => 'Semester',
                'rules'  => 'required|in_list[ganjil,genap]',
                'errors' => [
                    'required' => 'Semester wajib dipilih.',
                    'in_list'  => 'Semester tidak valid.',
                ],
            ],
            'start_date' => [
                'label'  => 'Mulai',
                'rules'  => 'required|valid_date[Y-m-d]',
                'errors' => [
                    'required'  => 'Tanggal mulai wajib diisi.',
                    'valid_date' => 'Tanggal mulai tidak valid.',
                ],
            ],
            'end_date'   => [
                'label'  => 'Selesai',
                'rules'  => 'required|valid_date[Y-m-d]',
                'errors' => [
                    'required'  => 'Tanggal selesai wajib diisi.',
                    'valid_date' => 'Tanggal selesai tidak valid.',
                ],
            ],
            'is_active'  => [
                'label'  => 'Status',
                'rules'  => 'permit_empty|in_list[0,1]',
            ],
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        // Validasi lanjutan (logika bisnis)
        $errors = [];

        // 1) Tahun ajaran harus berurutan: 2024/2025 -> 2025 = 2024+1
        [$y1, $y2] = array_map('intval', explode('/', $data['tahun']));
        if ($y2 !== $y1 + 1) {
            $errors['tahun'] = 'Tahun ajaran harus berurutan, misal 2024/2025 (tahun kedua = tahun pertama + 1).';
        }

        // 2) start_date <= end_date
        if (strtotime($data['start_date']) > strtotime($data['end_date'])) {
            $errors['end_date'] = 'Tanggal selesai harus sama atau setelah tanggal mulai.';
        }

        $model = new TahunAjaranModel();

        // 3) Unique kombinasi tahun+semester
        $exist = $model->where([
            'tahun'    => $data['tahun'],
            'semester' => $data['semester'],
        ])->first();

        if ($exist) {
            $errors['tahun'] = 'Kombinasi Tahun dan Semester sudah ada.';
        }

        if (! empty($errors)) {
            return redirect()->back()->withInput()->with('errors', $errors);
        }

        // Jika set aktif, nonaktifkan yang lain
        if ((int) $data['is_active'] === 1) {
            // Hindari update masal tanpa kondisi tabel
            $model->where('is_active', 1)->set(['is_active' => 0])->update();
        }

        // Simpan
        try {
            $model->insert($data);
        } catch (\Throwable $e) {
            // Jika DB punya UNIQUE KEY (tahun, semester), antisipasi error DB
            return redirect()->back()->withInput()->with('errors', [
                'tahun' => 'Gagal menyimpan. Pastikan kombinasi Tahun & Semester belum terdaftar.',
            ]);
        }

        return redirect()->to(site_url('operator/tahun-ajaran'))
            ->with('success', 'Tahun ajaran berhasil ditambahkan.');
    }
    public function page_edit_tahun_ajaran(string $idRaw)
    {
        $id = (int) trim($idRaw);

        // Ambil satu data mapel by id_mapel
        $TahunAjaran = $this->TahunAjaran->where('id_tahun_ajaran', $id)->first();
        if (! $TahunAjaran) {
            session()->setFlashdata('sweet_error', 'Tahun Ajaran tidak ditemukan.');
            return redirect()->to(base_url('operator/tahun-ajaran'));
        }

        $data = [
            'title'      => 'Edit Tahun Ajaran | SMP PGRI',
            'sub_judul'  => 'Edit Tahun Ajaran',
            'nav_link'   => 'Data Tahun Ajaran',
            'd_TahunAjaran'      => $TahunAjaran,
            'validation' => \Config\Services::validation(),
        ];

        return view('pages/operator/edit_tahun_ajaran', $data);
    }
    // Di controller: app/Controllers/Operator/TahunAjaranController.php
    // use App\Models\TahunAjaranModel;  // opsional, jika tidak pakai FQCN di bawah

    public function aksi_edit_tahun_ajaran($id = null)
    {
        $req = $this->request;
        $id  = (int) $id;

        if ($id <= 0) {
            session()->setFlashdata('sweet_error', 'ID tidak valid.');
            return redirect()->to(base_url('operator/tahun-ajaran'));
        }

        $model = new \App\Models\TahunAjaranModel();

        // Pastikan data ada
        $row = $model->where('id_tahun_ajaran', $id)->first();
        if (! $row) {
            session()->setFlashdata('sweet_error', 'Data tahun ajaran tidak ditemukan.');
            return redirect()->to(base_url('operator/tahun-ajaran'));
        }

        // ---------- RULES ----------
        $rules = [
            'tahun' => [
                'rules'  => 'required|regex_match[/^\d{4}\/\d{4}$/]',
                'errors' => [
                    'required'    => 'Tahun wajib diisi.',
                    'regex_match' => 'Format tahun harus YYYY/YYYY (contoh: 2024/2025).',
                ]
            ],
            'semester' => [
                'rules'  => 'required|in_list[ganjil,genap]',
                'errors' => [
                    'required' => 'Semester wajib dipilih.',
                    'in_list'  => 'Semester tidak valid.',
                ]
            ],
            'start_date' => [
                'rules'  => 'required|valid_date[Y-m-d]',
                'errors' => [
                    'required'  => 'Tanggal mulai wajib diisi.',
                    'valid_date' => 'Tanggal mulai tidak valid.',
                ]
            ],
            'end_date' => [
                'rules'  => 'required|valid_date[Y-m-d]',
                'errors' => [
                    'required'  => 'Tanggal selesai wajib diisi.',
                    'valid_date' => 'Tanggal selesai tidak valid.',
                ]
            ],
            'is_active' => [
                'rules'  => 'permit_empty|in_list[0,1]',
                'errors' => [
                    'in_list' => 'Status aktif hanya boleh 0 (nonaktif) atau 1 (aktif).',
                ]
            ],
        ];

        if (! $this->validate($rules)) {
            session()->setFlashdata('sweet_error', 'Validasi gagal. Periksa kembali isian Anda.');
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        // ---------- AMBIL INPUT ----------
        $tahun     = trim((string) $req->getPost('tahun'));
        $semester  = strtolower(trim((string) $req->getPost('semester'))); // ganjil/genap
        $startDate = (string) $req->getPost('start_date');
        $endDate   = (string) $req->getPost('end_date');
        $isActive  = (int) $req->getPost('is_active'); // 0/1 (hidden 0 + switch 1)

        $dataUpdate = [
            'tahun'      => $tahun,
            'semester'   => $semester,
            'start_date' => $startDate,
            'end_date'   => $endDate,
            'is_active'  => $isActive,
        ];

        // ---------- VALIDASI LANJUTAN (LOGIKA BISNIS) ----------
        $errors = [];

        // 1) Tahun ajaran berurutan: 2024/2025 -> 2025 = 2024 + 1
        if (preg_match('/^\d{4}\/\d{4}$/', $tahun)) {
            [$y1, $y2] = array_map('intval', explode('/', $tahun));
            if ($y2 !== $y1 + 1) {
                $errors['tahun'] = 'Tahun ajaran harus berurutan, misal 2024/2025 (tahun kedua = tahun pertama + 1).';
            }
        }

        // 2) start_date <= end_date
        if (strtotime($startDate) > strtotime($endDate)) {
            $errors['end_date'] = 'Tanggal selesai harus sama atau setelah tanggal mulai.';
        }

        // 3) Unik kombinasi tahun + semester (kecuali baris saat ini)
        $dup = $model->where('tahun', $tahun)
            ->where('semester', $semester)
            ->where('id_tahun_ajaran !=', $id)
            ->first();

        if ($dup) {
            // bisa ditempelkan di 'tahun' atau 'semester'
            $errors['tahun'] = 'Kombinasi Tahun dan Semester sudah terdaftar.';
        }

        if (! empty($errors)) {
            session()->setFlashdata('sweet_error', 'Validasi gagal. Periksa kembali isian Anda.');
            return redirect()->back()->withInput()->with('errors', $errors);
        }

        // Jika set aktif, nonaktifkan yang lain
        if ((int) $isActive === 1) {
            $model->where('id_tahun_ajaran !=', $id)->set(['is_active' => 0])->update();
        }

        // ---------- UPDATE ----------
        try {
            $model->update($id, $dataUpdate);
        } catch (\Throwable $e) {
            // Antisipasi error DB (mis. unique index)
            session()->setFlashdata('sweet_error', 'Gagal memperbarui data: ' . $e->getMessage());
            return redirect()->back()->withInput();
        }

        session()->setFlashdata('sweet_success', 'Tahun ajaran berhasil diperbarui.');
        return redirect()->to(base_url('operator/tahun-ajaran'));
    }

    public function page_edit_detail_tahun_ajaran($id = null)
    {
        $id = (int) $id;
        if (!$id) {
            session()->setFlashdata('sweet_error', 'ID tidak valid.');
            return redirect()->to(base_url('operator/tahun-ajaran'));
        }

        $model = new TahunAjaranModel();
        $row = $model->where('id_tahun_ajaran', $id)->first();

        if (! $row) {
            session()->setFlashdata('sweet_error', 'Data tahun ajaran tidak ditemukan.');
            return redirect()->to(base_url('operator/tahun-ajaran'));
        }

        $data = [
            'title'      => 'Detail Tahun Ajaran | SMP PGRI',
            'sub_judul'      => 'Detail Tahun Ajaran',
            'nav_link'      => 'Detail Tahun Ajaran',
            'd_TahunAjaran'  => $row,
        ];

        return view('pages/operator/detail_tahun_ajaran', $data);
    }

    public function delete_tahun_ajaran($id = null)
    {
        $id = (int) $id;
        if (!$id) {
            session()->setFlashdata('sweet_error', 'ID tidak valid.');
            return redirect()->to(base_url('operator/tahun-ajaran'));
        }

        $model = new TahunAjaranModel();
        $row = $model->where('id_tahun_ajaran', $id)->first();

        if (! $row) {
            session()->setFlashdata('sweet_error', 'Data tahun ajaran tidak ditemukan.');
            return redirect()->to(base_url('operator/tahun-ajaran'));
        }

        // Opsional: blok jika masih aktif
        if ((int)($row['is_active'] ?? 0) === 1) {
            session()->setFlashdata('sweet_error', 'Tidak bisa menghapus data yang sedang Aktif. Nonaktifkan dulu.');
            return redirect()->back();
        }

        try {
            $model->delete($id); // hard/soft tergantung konfigurasi model
        } catch (\Throwable $e) {
            session()->setFlashdata('sweet_error', 'Gagal menghapus. Data mungkin terkait modul lain.');
            return redirect()->back();
        }

        session()->setFlashdata('sweet_success', 'Tahun ajaran berhasil dihapus.');
        return redirect()->to(base_url('operator/tahun-ajaran'));
    }

    // GURU MAPEL
    // di class controller (mis. Operator)
    private array $blockedJabatan = ['kepala sekolah'];

    private function isJabatanBlocked(?string $jabatan): bool
    {
        $j = mb_strtolower(trim((string)$jabatan), 'UTF-8');
        return in_array($j, $this->blockedJabatan, true);
    }

    public function page_tambah_guru_mapel(?string $nipGuru = null)
    {
        // --- Model
        $guruModel  = new \App\Models\ModelGuru();        // tb_guru
        $mapelModel = new \App\Models\ModelMatpel();      // tb_mapel
        $taModel    = new \App\Models\TahunAjaranModel(); // tb_tahun_ajaran
        $kelasModel = new \App\Models\KelasModel();       // tb_kelas
        $gmModel    = new \App\Models\GuruMatpel();       // tb_guru_mapel

        // --- Dropdown dasar
        $guruList = $guruModel->select('id_guru, nama_lengkap, nip')
            ->orderBy('nama_lengkap', 'ASC')
            ->findAll();

        // HANYA tahun ajaran AKTIF
        $tahunList = $taModel->select('id_tahun_ajaran, tahun, semester, is_active')
            ->where('is_active', 1)
            ->orderBy('tahun', 'DESC')
            ->orderBy('semester', 'ASC')
            ->findAll();

        // Kelas (tetap semua; nanti bisa dipersempit kalau wali kelas)
        $kelasList = $kelasModel->select('id_kelas, nama_kelas, tingkat, jurusan')
            ->orderBy('tingkat', 'ASC')
            ->orderBy('nama_kelas', 'ASC')
            ->findAll();

        // --- Ambil ID TA aktif (jika ada)
        $idTaAktif = null;
        if (!empty($tahunList)) {
            $idTaAktif = (int) ($tahunList[0]['id_tahun_ajaran'] ?? 0) ?: null;
        }

        // --- Preselect & guard bila NIP diberikan
        $d_row     = [];
        $idGuru    = null;
        $isWali    = false;
        $lockedKls = null;

        if (!empty($nipGuru)) {
            $guru = $guruModel->select('id_guru, jabatan, nama_lengkap, nip')
                ->where('nip', (string) $nipGuru)
                ->first();

            if (!$guru) {
                session()->setFlashdata('sweet_error', 'Guru dengan NIP ' . esc($nipGuru) . ' tidak ditemukan.');
                return redirect()->to(base_url('operator/data-guru'));
            }

            $idGuru = (int) $guru['id_guru'];

            // Blokir jabatan tertentu (opsional)
            $jabatanLower = mb_strtolower(trim((string) ($guru['jabatan'] ?? '')), 'UTF-8');
            $blokir = in_array(
                $jabatanLower,
                ['kepala sekolah', 'wakil kepala', 'operator', 'staff', 'staf'],
                true
            );

            if ($blokir) {
                session()->setFlashdata('sweet_error', 'Jabatan ini tidak diperbolehkan memiliki penugasan mapel.');
                return redirect()->to(base_url('operator/data-guru'));
            }

            // Aturan wali kelas (boleh 1 kelas saja di TA aktif)
            $isWali = ($jabatanLower === 'wali kelas');

            if ($isWali && $idTaAktif) {
                $kelasAssigned = $gmModel->select('id_kelas')
                    ->where('id_guru', $idGuru)
                    ->where('id_tahun_ajaran', $idTaAktif)
                    ->where('id_kelas IS NOT NULL', null, false)
                    ->groupBy('id_kelas')
                    ->get()->getResultArray();

                if (!empty($kelasAssigned)) {
                    $lockedKls = (int) $kelasAssigned[0]['id_kelas'];

                    $kelasList = $kelasModel->select('id_kelas, nama_kelas, tingkat, jurusan')
                        ->where('id_kelas', $lockedKls)
                        ->findAll();

                    $d_row['id_kelas']   = (string) $lockedKls;
                    $d_row['lock_kelas'] = true;
                } else {
                    $d_row['lock_kelas'] = false;
                }
            }

            $d_row['id_guru'] = (string) $idGuru;
            if ($idTaAktif) {
                $d_row['id_tahun_ajaran'] = (string) $idTaAktif;
            }
        }

        // =====================================================
        // FILTER MAPEL: HANYA YANG BELUM PERNAH MUNCUL DI tb_guru_mapel
        // (GLOBAL, TIDAK PEDULI GURU / TAHUN AJARAN)
        // =====================================================

        // ambil semua id_mapel yang sudah terpakai di tb_guru_mapel
        $mapelTerpakai = $gmModel->select('id_mapel')
            ->groupBy('id_mapel')
            ->findColumn('id_mapel');

        if (!is_array($mapelTerpakai)) {
            $mapelTerpakai = [];
        }

        $builderMapel = $mapelModel
            ->select('id_mapel, nama, kode')
            ->where('is_active', 1)
            ->orderBy('nama', 'ASC');

        if (!empty($mapelTerpakai)) {
            $builderMapel->whereNotIn('id_mapel', $mapelTerpakai);
        }

        $mapelList = $builderMapel->findAll();

        // --- Kirim ke view
        return view('pages/operator/guru_mapel', [
            'title'       => 'Tambah Guru Mapel | SMP PGRI',
            'sub_judul'   => 'Tambah Guru Mapel',
            'nav_link'    => 'Tambah Guru Mapel',
            'guruList'    => $guruList,
            'mapelList'   => $mapelList,   // hanya mapel yang BELUM ada di tb_guru_mapel
            'tahunList'   => $tahunList,
            'kelasList'   => $kelasList,
            'd_row'       => $d_row,
            'idTaAktif'   => $idTaAktif,
            'isWaliKelas' => $isWali,
        ]);
    }
    public function aksi_tambah_guru_mapel()
    {
        $req = $this->request;

        // --------------------------------------------------
        // VALIDASI DASAR FORM
        // --------------------------------------------------
        $rules = [
            'id_guru'         => 'required|is_natural_no_zero',
            'id_tahun_ajaran' => 'required|is_natural_no_zero',
            'jam_per_minggu'  => 'required|is_natural',
        ];

        $messages = [
            'id_guru' => [
                'required'           => 'Guru wajib dipilih.',
                'is_natural_no_zero' => 'Guru tidak valid.',
            ],
            'id_tahun_ajaran' => [
                'required'           => 'Tahun ajaran wajib dipilih.',
                'is_natural_no_zero' => 'Tahun ajaran tidak valid.',
            ],
            'jam_per_minggu' => [
                'required'   => 'Jam per minggu wajib diisi.',
                'is_natural' => 'Jam per minggu harus berupa angka 0 atau lebih.',
            ],
        ];

        if (!$this->validate($rules, $messages)) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        // --------------------------------------------------
        // AMBIL DATA POST
        // --------------------------------------------------
        $idGuru = (int) $req->getPost('id_guru');
        $idTa   = (int) $req->getPost('id_tahun_ajaran');
        $jam    = (int) $req->getPost('jam_per_minggu');
        $ket    = (string) $req->getPost('keterangan');

        $mapelArr = $req->getPost('id_mapel');
        $kelasArr = $req->getPost('id_kelas');

        // Normalisasi ke array
        if (!is_array($mapelArr)) {
            $mapelArr = ($mapelArr !== null && $mapelArr !== '') ? [$mapelArr] : [];
        }
        if (!is_array($kelasArr)) {
            $kelasArr = ($kelasArr !== null && $kelasArr !== '') ? [$kelasArr] : [];
        }

        // Helper normalisasi array integer & buang duplikat
        $normIntArray = static function (array $arr): array {
            $arr = array_map('intval', $arr);
            $arr = array_filter($arr, static fn($v) => $v > 0);
            return array_values(array_unique($arr));
        };

        $mapelIds = $normIntArray($mapelArr);
        $kelasIds = $normIntArray($kelasArr);

        // --------------------------------------------------
        // VALIDASI MANUAL (MAPEL & KELAS WAJIB ADA)
        // --------------------------------------------------
        $manualErrors = [];

        if (empty($mapelIds)) {
            $manualErrors['id_mapel'] = 'Minimal pilih satu mata pelajaran.';
        }

        if (empty($kelasIds)) {
            $manualErrors['id_kelas'] = 'Minimal pilih satu kelas.';
        }

        if (!empty($manualErrors)) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $manualErrors);
        }

        // --------------------------------------------------
        // CEK GURU & JABATAN
        // --------------------------------------------------
        $guruModel = new \App\Models\ModelGuru();

        $guru = $guruModel->select('id_guru, jabatan, nama_lengkap')
            ->where('id_guru', $idGuru)
            ->first();

        if (!$guru) {
            session()->setFlashdata('sweet_error', 'Guru tidak ditemukan.');
            return redirect()->to(base_url('operator/data-guru'));
        }

        $jabatan = strtolower(trim($guru['jabatan']));

        // Cegah Kepala Sekolah punya penugasan mapel
        if ($jabatan === 'kepala sekolah') {
            session()->setFlashdata(
                'sweet_error',
                'Kepala Sekolah tidak diperbolehkan memiliki penugasan mapel.'
            );
            return redirect()->to(base_url('operator/data-guru'));
        }

        // --------------------------------------------------
        // MODEL PENUGASAN & DATA EXISTING
        // --------------------------------------------------
        $gmModel = new \App\Models\GuruMatpel();

        // Semua penugasan guru ini di TA yang sama
        $existing = $gmModel->where('id_guru', $idGuru)
            ->where('id_tahun_ajaran', $idTa)
            ->findAll();

        $existingMapelIds = array_column($existing, 'id_mapel');
        $existingPairs    = array_map(
            static fn($r) => $r['id_mapel'] . '-' . $r['id_kelas'],
            $existing
        );

        // ==================================================
        // LOGIKA FINAL: SATU GURU SATU MAPEL PER TAHUN AJARAN
        // (BOLEH BANYAK KELAS, TANPA DUPLIKASI MAPEL+KELAS)
        // ==================================================

        // 1. Hanya boleh pilih 1 mapel di form
        if (count($mapelIds) > 1) {
            return redirect()->back()
                ->withInput()
                ->with('errors', [
                    'id_mapel' => 'Guru hanya diperbolehkan memilih satu mata pelajaran.',
                ]);
        }

        $mapelBaru = $mapelIds[0];

        // 2. Kalau sudah punya mapel di TA yang sama → tidak boleh beda mapel
        if (!empty($existingMapelIds)) {
            $distinct = array_unique(array_merge($existingMapelIds, [$mapelBaru]));
            if (count($distinct) > 1) {
                session()->setFlashdata(
                    'sweet_error',
                    'Guru ini sudah memiliki mapel berbeda di tahun ajaran tersebut. ' .
                        'Tidak dapat menambah mapel lain, hanya boleh menambah kelas.'
                );
                return redirect()->back()->withInput();
            }
        }

        // 3. Cegah kombinasi mapel+kelas yang sudah ada (duplikat)
        foreach ($kelasIds as $idKelas) {
            $pair = $mapelBaru . '-' . $idKelas;
            if (in_array($pair, $existingPairs, true)) {
                session()->setFlashdata(
                    'sweet_error',
                    'Mapel dan kelas yang sama sudah ada, tidak boleh duplikat.'
                );
                return redirect()->back()->withInput();
            }
        }

        // --------------------------------------------------
        // SIMPAN DATA BARU DENGAN TRANSAKSI
        // --------------------------------------------------
        $db = \Config\Database::connect();
        $db->transStart();

        $inserted = 0;

        try {
            foreach ($kelasIds as $idKelas) {
                $gmModel->insert([
                    'id_guru'         => $idGuru,
                    'id_mapel'        => $mapelBaru,
                    'id_tahun_ajaran' => $idTa,
                    'id_kelas'        => $idKelas,
                    'jam_per_minggu'  => $jam,
                    'keterangan'      => $ket,
                ]);
                $inserted++;
            }
        } catch (\Throwable $e) {
            // Kalau ada error query, paksa rollback
            $db->transRollback();
            log_message('error', 'Gagal insert guru_mapel: {error}', ['error' => $e->getMessage()]);
            session()->setFlashdata('sweet_error', 'Terjadi kesalahan saat menyimpan data penugasan.');
            return redirect()->back()->withInput();
        }

        $db->transComplete();

        if ($db->transStatus() === false) {
            session()->setFlashdata('sweet_error', 'Transaksi database gagal, data tidak tersimpan.');
            return redirect()->back()->withInput();
        }

        // --------------------------------------------------
        // FEEDBACK KE USER
        // --------------------------------------------------
        if ($inserted > 0) {
            session()->setFlashdata(
                'sweet_success',
                "Berhasil menambahkan {$inserted} penugasan guru."
            );
        } else {
            session()->setFlashdata(
                'sweet_warning',
                'Tidak ada data yang ditambahkan.'
            );
        }

        return redirect()->to(base_url('operator/data-guru'));
    }


    public function aksi_update_guru_mapel($idGuruMapel = null)
    {
        $idGuruMapel = (int) ($idGuruMapel ?? 0);
        if ($idGuruMapel <= 0) {
            return redirect()->to(base_url('operator/penugasan-guru'))
                ->with('sweet_error', 'ID penugasan tidak valid.');
        }

        $row = $this->ModelGuruMatpel->find($idGuruMapel);
        if (!$row) {
            return redirect()->to(base_url('operator/penugasan-guru'))
                ->with('sweet_error', 'Data penugasan tidak ditemukan.');
        }

        $idGuru = (int) ($row['id_guru'] ?? 0);
        if ($idGuru <= 0) {
            return redirect()->to(base_url('operator/penugasan-guru'))
                ->with('sweet_error', 'Relasi guru pada penugasan tidak valid.');
        }

        // ---------- VALIDASI INPUT ----------
        $rules = [
            'id_mapel' => [
                'label'  => 'Mata Pelajaran',
                'rules'  => 'required|is_natural_no_zero|is_not_unique[tb_mapel.id_mapel]',
                'errors' => [
                    'required'            => '{field} wajib dipilih.',
                    'is_natural_no_zero'  => '{field} tidak valid.',
                    'is_not_unique'       => '{field} tidak terdaftar di database.',
                ],
            ],
            'id_tahun_ajaran' => [
                'label'  => 'Tahun Ajaran',
                'rules'  => 'required|is_natural_no_zero|is_not_unique[tb_tahun_ajaran.id_tahun_ajaran]',
                'errors' => [
                    'required'            => '{field} wajib dipilih.',
                    'is_natural_no_zero'  => '{field} tidak valid.',
                    'is_not_unique'       => '{field} tidak terdaftar di database.',
                ],
            ],
            'id_kelas' => [
                'label'  => 'Kelas',
                'rules'  => 'required|is_natural_no_zero|is_not_unique[tb_kelas.id_kelas]',
                'errors' => [
                    'required'            => '{field} wajib dipilih.',
                    'is_natural_no_zero'  => '{field} tidak valid.',
                    'is_not_unique'       => '{field} tidak terdaftar di database.',
                ],
            ],
            'jam_per_minggu' => [
                'label'  => 'Jam per Minggu',
                'rules'  => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[40]',
                'errors' => [
                    'required'                 => '{field} wajib diisi.',
                    'integer'                  => '{field} harus berupa bilangan bulat.',
                    'greater_than_equal_to'    => '{field} minimal {param}.',
                    'less_than_equal_to'       => '{field} maksimal {param}.',
                ],
            ],
            'keterangan' => [
                'label'  => 'Keterangan',
                'rules'  => 'permit_empty|max_length[255]',
                'errors' => [
                    'max_length' => '{field} maksimal {param} karakter.',
                ],
            ],
        ];

        if (!$this->validate($rules)) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors())
                ->with('sweet_error', 'Periksa kembali isian Anda.');
        }

        $newData = [
            'id_mapel'        => (int) $this->request->getPost('id_mapel'),
            'id_tahun_ajaran' => (int) $this->request->getPost('id_tahun_ajaran'),
            'id_kelas'        => (int) $this->request->getPost('id_kelas'),
            'jam_per_minggu'  => (int) $this->request->getPost('jam_per_minggu'),
            'keterangan'      => ($k = trim((string) $this->request->getPost('keterangan'))) !== '' ? $k : null,
        ];

        // ---------- CEK JABATAN GURU ----------
        $guru = (new \App\Models\ModelGuru())
            ->select('id_guru, jabatan, nama_lengkap')
            ->where('id_guru', $idGuru)
            ->first();

        if (!$guru) {
            return redirect()->to(base_url('operator/penugasan-guru'))
                ->with('sweet_error', 'Guru tidak ditemukan.');
        }

        $jabatan = mb_strtolower(trim((string)($guru['jabatan'] ?? '')), 'UTF-8');

        // Blokir jabatan tertentu dari penugasan mapel
        $blokir = ['kepala sekolah', 'wakil kepala', 'operator', 'staff', 'staf'];
        if (in_array($jabatan, $blokir, true)) {
            return redirect()->to(base_url('operator/penugasan-guru'))
                ->with('sweet_error', 'Jabatan ini tidak diperbolehkan memiliki penugasan mapel.');
        }

        // ---------- CEK DUPLIKAT KOMBINASI (guru-mapel-kelas-TA) ----------
        $dupe = $this->ModelGuruMatpel
            ->where([
                'id_guru'         => $idGuru,
                'id_mapel'        => $newData['id_mapel'],
                'id_tahun_ajaran' => $newData['id_tahun_ajaran'],
                'id_kelas'        => $newData['id_kelas'],
            ])
            ->where('id_guru_mapel !=', $idGuruMapel)
            ->first();

        if ($dupe) {
            return redirect()->back()->withInput()
                ->with('errors', ['id_mapel' => 'Kombinasi guru–mapel–kelas–tahun sudah ada.'])
                ->with('sweet_error', 'Penugasan duplikat.');
        }

        // ---------- AMBIL PENUGASAN EKSISTING DI TAHUN AJARAN YANG SAMA (KECUALI BARIS INI) ----------
        $existingMapelIds = $this->ModelGuruMatpel->select('id_mapel')
            ->where('id_guru', $idGuru)
            ->where('id_tahun_ajaran', $newData['id_tahun_ajaran'])
            ->where('id_guru_mapel !=', $idGuruMapel)
            ->groupBy('id_mapel')
            ->findColumn('id_mapel') ?? [];

        $existingKelasIds = $this->ModelGuruMatpel->select('id_kelas')
            ->where('id_guru', $idGuru)
            ->where('id_tahun_ajaran', $newData['id_tahun_ajaran'])
            ->where('id_guru_mapel !=', $idGuruMapel)
            ->groupBy('id_kelas')
            ->findColumn('id_kelas') ?? [];

        // ============== ATURAN PER JABATAN ==============
        // 1) GURU: hanya 1 mapel per TA (boleh banyak kelas)
        if ($jabatan === 'guru') {
            if (!empty($existingMapelIds)) {
                // Jika ada mapel lain yang berbeda dari mapel yang sedang diedit → tolak
                $distinct = array_values(array_unique(array_merge($existingMapelIds, [$newData['id_mapel']])));

                if (count($distinct) > 1) {
                    return redirect()->back()->withInput()
                        ->with('sweet_error', 'Guru ini sudah memiliki satu mata pelajaran di tahun ajaran tersebut. Anda tidak dapat mengganti ke mapel lain—hanya menambah/ubah kelas untuk mapel yang sama.');
                }
            }
            // Note: kelas bebas (boleh ganti/tambah), aturan duplikat kombinasi tetap menjaga unique row.
        }

        // 2) WALI KELAS: hanya 1 kelas per TA (boleh banyak mapel)
        if ($jabatan === 'wali kelas') {
            if (!empty($existingKelasIds)) {
                // Jika ada kelas lain yang berbeda dari kelas yang sedang diedit → tolak
                $distinct = array_values(array_unique(array_merge($existingKelasIds, [$newData['id_kelas']])));

                if (count($distinct) > 1) {
                    return redirect()->back()->withInput()
                        ->with('sweet_error', 'Wali Kelas ini sudah terikat pada satu kelas di tahun ajaran tersebut. Anda tidak dapat mengganti ke kelas lain—hanya menambah/ubah mata pelajaran pada kelas yang sama.');
                }
            }
            // Note: mapel bebas (boleh ganti/tambah), aturan duplikat kombinasi tetap menjaga unique row.
        }

        // ---------- UPDATE ----------
        try {
            $this->ModelGuruMatpel->update($idGuruMapel, $newData);
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()
                ->with('sweet_error', 'Gagal memperbarui: ' . $e->getMessage());
        }

        return redirect()->to(base_url('operator/penugasan-guru'))
            ->with('sweet_success', 'Penugasan berhasil diperbarui.');
    }


    public function aksi_delete_guru_mapel($idGuruMapel = null)
    {
        // Validasi ID
        $id = (int) ($idGuruMapel ?? 0);
        if ($id <= 0) {
            return redirect()->to(base_url('operator/penugasan-guru'))
                ->with('sweet_error', 'ID penugasan tidak valid.');
        }

        // Pastikan data ada
        $row = $this->ModelGuruMatpel->find($id);
        if (! $row) {
            return redirect()->to(base_url('operator/penugasan-guru'))
                ->with('sweet_error', 'Data penugasan tidak ditemukan.');
        }

        // Hapus (soft delete kalau model di-set demikian)
        try {
            $this->ModelGuruMatpel->delete($id);
        } catch (\Throwable $e) {
            // Tangkap error constraint (FK): MySQL 1451, Postgres 23503
            $msg = $e->getMessage();
            if (preg_match('/1451|23503/', $msg)) {
                return redirect()->to(base_url('operator/penugasan-guru'))
                    ->with('sweet_error', 'Data tidak dapat dihapus karena masih digunakan pada data lain.');
            }
            return redirect()->to(base_url('operator/penugasan-guru'))
                ->with('sweet_error', 'Gagal menghapus: ' . $e->getMessage());
        }

        return redirect()->to(base_url('operator/penugasan-guru'))
            ->with('sweet_success', 'Penugasan berhasil dihapus.');
    }

    public function data_penugasan()
    {
        $q     = trim((string) $this->request->getGet('q'));
        $tahun = trim((string) $this->request->getGet('tahun'));

        $builder = $this->ModelGuruMatpel
            ->select("
            tb_guru_mapel.id_guru_mapel,
            tb_guru_mapel.id_guru_mapel AS id,
            tb_guru_mapel.id_guru,
            tb_guru_mapel.id_mapel,
            tb_guru_mapel.id_tahun_ajaran,
            tb_guru_mapel.id_kelas,
            tb_guru_mapel.jam_per_minggu,
            tb_guru_mapel.keterangan,
            g.nama_lengkap,
            m.nama,                               -- konsisten dgn view yg pakai \$p['nama']
            k.nama_kelas AS kelas,
            t.tahun
        ")
            ->join('tb_guru g',         'g.id_guru = tb_guru_mapel.id_guru', 'left')
            ->join('tb_mapel m',        'm.id_mapel = tb_guru_mapel.id_mapel', 'left')
            ->join('tb_kelas k',        'k.id_kelas = tb_guru_mapel.id_kelas', 'left')
            ->join('tb_tahun_ajaran t', 't.id_tahun_ajaran = tb_guru_mapel.id_tahun_ajaran', 'left');

        if ($q !== '') {
            $builder->groupStart()
                ->like('g.nama_lengkap', $q)
                ->orLike('m.nama', $q)
                ->orLike('k.nama_kelas', $q)
                ->orLike('t.tahun', $q)
                ->groupEnd();
        }

        if ($tahun !== '') {
            $builder->where('t.tahun', $tahun);
        }

        $builder->orderBy('t.tahun', 'DESC')
            ->orderBy('g.nama_lengkap', 'ASC');

        $d_penugasan = $builder->findAll();

        // Dropdown Tahun Ajaran (distinct tahun -> id terakhir)
        $list_tahun_ajaran = $this->TahunAjaran
            ->select('tahun, MAX(id_tahun_ajaran) AS id_tahun_ajaran', false)
            ->groupBy('tahun')
            ->orderBy('tahun', 'DESC')
            ->findAll();

        return view('pages/operator/data-penugasan', [
            'title'             => 'Data Penugasan | SMP PGRI',
            'sub_judul'         => 'Data Penugasan Guru',
            'nav_link'          => 'Data Penugasan',
            'd_penugasan'       => $d_penugasan,
            'q'                 => $q,
            'tahun'             => $tahun,
            'list_tahun_ajaran' => $list_tahun_ajaran,
        ]);
    }





    // KELAS
    public function data_kelas()
    {
        $req = $this->request;
        $q   = trim((string)($req->getGet('q') ?? ''));

        $builder = $this->ModelKelas
            ->select('
            tb_kelas.id_kelas,
            tb_kelas.nama_kelas,
            tb_kelas.tingkat,
            tb_kelas.jurusan,
            tb_guru.nama_lengkap AS wali_nama,
            tb_guru.jabatan AS wali_jabatan
        ')
            ->join('tb_guru', 'tb_guru.user_id = tb_kelas.id_walikelas', 'left') // ✅ disesuaikan
            ->orderBy('tb_kelas.tingkat', 'ASC')
            ->orderBy('tb_kelas.nama_kelas', 'ASC');

        // 🔍 Fitur pencarian
        if ($q !== '') {
            $terms = preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($terms as $t) {
                $builder->groupStart()
                    ->like('tb_kelas.nama_kelas', $t)
                    ->orLike('tb_kelas.tingkat', $t)
                    ->orLike('tb_kelas.jurusan', $t)
                    ->orLike('tb_guru.nama_lengkap', $t)
                    ->groupEnd();
            }
        }

        $data_kelas = $builder->findAll();

        return view('pages/operator/data_kelas', [
            'title'     => 'Data Kelas | SMP PGRI',
            'sub_judul' => 'Data Kelas',
            'nav_link'  => 'Data Kelas',
            'd_kelas'   => $data_kelas,
            'q'         => $q,
        ]);
    }

    public function page_tambah_kelas()
    {
        $guruModel  = new \App\Models\ModelGuru();
        $kelasModel = new \App\Models\KelasModel();

        // Ambil semua id_user yang sudah menjadi wali kelas
        $guruSudahWali = $kelasModel
            ->select('id_walikelas')
            ->where('id_walikelas IS NOT NULL', null, false)
            ->findColumn('id_walikelas');

        // Query guru dengan jabatan 'Wali Kelas' yang belum jadi wali di tb_kelas
        $guruList = $guruModel
            ->where('status_active', 1)
            ->where('jabatan', 'Wali Kelas')
            ->when(!empty($guruSudahWali), function ($query) use ($guruSudahWali) {
                return $query->whereNotIn('user_id', $guruSudahWali);
            })
            ->orderBy('nama_lengkap', 'ASC')
            ->findAll();

        $data = [
            'title'     => 'Tambah Kelas | SMP PGRI',
            'sub_judul' => 'Tambah Kelas',
            'nav_link'  => 'Tambah Kelas',
            'guruList'  => $guruList,
        ];

        return view('pages/operator/tambah_kelas', $data);
    }


    // Controller: Operator/KelasController.php (atau OperatorController.php)
    public function aksi_insert_kelas()
    {
        $req = $this->request;

        // Ambil input
        $nama_kelas   = trim((string) $req->getPost('nama_kelas'));
        $jurusan      = trim((string) $req->getPost('jurusan'));
        $tingkat      = trim((string) $req->getPost('tingkat'));
        $id_walikelas = (int) $req->getPost('id_walikelas'); // dari dropdown guru

        // Validasi form
        $validation = \Config\Services::validation();
        $rules = [
            'nama_kelas' => [
                'label'  => 'Nama Kelas',
                'rules'  => 'required|min_length[1]|max_length[50]',
                'errors' => [
                    'required'   => '{field} wajib diisi.',
                    'min_length' => '{field} terlalu pendek.',
                    'max_length' => '{field} terlalu panjang.'
                ]
            ],
            'tingkat' => [
                'label'  => 'Tingkat',
                'rules'  => 'required|in_list[7,8,9]',
                'errors' => [
                    'required' => '{field} wajib dipilih.',
                    'in_list'  => '{field} tidak valid.'
                ]
            ],
            'jurusan' => [
                'label'  => 'Jurusan',
                'rules'  => 'permit_empty|max_length[50]',
                'errors' => [
                    'max_length' => '{field} terlalu panjang.'
                ]
            ],
            'id_walikelas' => [
                'label'  => 'Wali Kelas',
                'rules'  => 'required|is_natural_no_zero',
                'errors' => [
                    'required'           => '{field} wajib dipilih.',
                    'is_natural_no_zero' => '{field} tidak valid.'
                ]
            ],
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $validation->getErrors())
                ->with('sweet_error', 'Periksa kembali isian Anda.');
        }

        // === Cek duplikat nama kelas ===
        $duplikat = $this->ModelKelas
            ->where('LOWER(nama_kelas)', strtolower($nama_kelas))
            ->first();

        if ($duplikat) {
            return redirect()->back()
                ->withInput()
                ->with('errors', ['nama_kelas' => 'Nama kelas sudah terdaftar.'])
                ->with('sweet_error', 'Nama kelas sudah ada.');
        }

        // === Ambil id_user dari tabel guru ===
        $guruModel = new \App\Models\ModelGuru();
        $waliData  = $guruModel->where('id_guru', $id_walikelas)->first();

        if (!$waliData) {
            return redirect()->back()
                ->withInput()
                ->with('sweet_error', 'Data wali kelas tidak ditemukan.');
        }

        $id_user_wali = (int) ($waliData['user_id'] ?? 0);

        if ($id_user_wali === 0) {
            return redirect()->back()
                ->withInput()
                ->with('sweet_error', 'Guru yang dipilih belum terhubung dengan user.');
        }

        // === CEK: apakah guru ini sudah jadi wali kelas di kelas lain ===
        $sudahMenjadiWali = $this->ModelKelas
            ->where('id_walikelas', $id_user_wali)
            ->first();

        if ($sudahMenjadiWali) {
            return redirect()->back()
                ->withInput()
                ->with('sweet_error', 'Guru yang dipilih sudah menjadi wali kelas di kelas lain: ' . $sudahMenjadiWali['nama_kelas']);
        }

        // === Siapkan data simpan ===
        $dataInsert = [
            'nama_kelas'   => $nama_kelas,
            'jurusan'      => ($jurusan === '') ? null : $jurusan,
            'tingkat'      => (int) $tingkat,
            'id_walikelas' => $id_user_wali, // simpan ID USER, bukan ID GURU
        ];

        try {
            $this->ModelKelas->insert($dataInsert);
        } catch (\Throwable $e) {
            return redirect()->back()
                ->withInput()
                ->with('sweet_error', 'Gagal menyimpan data: ' . $e->getMessage());
        }

        return redirect()->to(site_url('operator/kelas'))
            ->with('sweet_success', 'Kelas berhasil ditambahkan.');
    }


    public function page_edit_kelas($id = null)
    {
        $guruModel  = new \App\Models\ModelGuru();
        $kelasModel = new \App\Models\KelasModel();

        // Ambil data kelas berdasarkan ID
        $data_byID = $kelasModel->find($id);
        if (!$data_byID) {
            session()->setFlashdata('sweet_error', 'ID kelas tidak valid.');
            return redirect()->to(base_url('operator/kelas'));
        }

        // Ambil semua id_user yang sudah jadi wali kelas
        $guruSudahWali = $kelasModel
            ->select('id_walikelas')
            ->where('id_walikelas IS NOT NULL', null, false)
            ->findColumn('id_walikelas');

        // Jika ada wali kelas dari data yang sedang diedit, izinkan dia tetap muncul
        $idWaliKelasSaatIni = $data_byID['id_walikelas'] ?? null;
        if (!empty($guruSudahWali) && $idWaliKelasSaatIni) {
            $guruSudahWali = array_diff($guruSudahWali, [$idWaliKelasSaatIni]);
        }

        // Ambil guru aktif dengan jabatan "Wali Kelas" dan belum terpakai sebagai wali di kelas lain
        $guruList = $guruModel
            ->where('status_active', 1)
            ->where('jabatan', 'Wali Kelas')
            ->when(!empty($guruSudahWali), function ($query) use ($guruSudahWali) {
                return $query->whereNotIn('user_id', $guruSudahWali);
            })
            ->orderBy('nama_lengkap', 'ASC')
            ->findAll();

        // Kirim data ke view
        $data = [
            'title'      => 'Edit Kelas | SMP PGRI',
            'sub_judul'  => 'Edit Kelas',
            'nav_link'   => 'Edit Kelas',
            'data_kelas' => $data_byID,
            'guruList'   => $guruList,
        ];

        return view('pages/operator/edit_kelas', $data);
    }


    public function aksi_update_kelas($id = null)
    {
        // Pastikan data kelas ada
        $row = $this->ModelKelas->find($id);
        if (!$row) {
            return redirect()->to(site_url('operator/kelas'))
                ->with('sweet_error', 'ID tidak valid.');
        }

        $req = $this->request;

        // Ambil input
        $nama_kelas   = trim((string) $req->getPost('nama_kelas'));
        $jurusan      = trim((string) $req->getPost('jurusan'));
        $tingkat      = trim((string) $req->getPost('tingkat'));
        $id_walikelas = (int) $req->getPost('id_walikelas'); // dari dropdown guru

        // Validasi
        $rules = [
            'nama_kelas'   => 'required|min_length[1]|max_length[50]',
            'tingkat'      => 'required|in_list[7,8,9]',
            'jurusan'      => 'permit_empty|max_length[50]',
            'id_walikelas' => 'required|is_natural_no_zero',
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $this->validator->getErrors())
                ->with('sweet_error', 'Periksa kembali isian Anda.');
        }

        // === Cek duplikat nama kelas (hindari bentrok dengan kelas lain) ===
        $cek = $this->ModelKelas
            ->where('LOWER(nama_kelas)', strtolower($nama_kelas))
            ->where('id_kelas !=', $id)
            ->first();

        if ($cek) {
            return redirect()->back()
                ->withInput()
                ->with('errors', ['nama_kelas' => 'Nama kelas sudah digunakan.'])
                ->with('sweet_error', 'Nama kelas sudah ada.');
        }

        // === Ambil user_id dari tabel guru berdasarkan id_guru ===
        $guruModel = new \App\Models\ModelGuru();
        $waliData  = $guruModel->where('id_guru', $id_walikelas)->first();

        if (!$waliData) {
            return redirect()->back()
                ->withInput()
                ->with('sweet_error', 'Data wali kelas tidak ditemukan.');
        }

        $user_id_wali = (int) ($waliData['user_id'] ?? 0);

        if ($user_id_wali === 0) {
            return redirect()->back()
                ->withInput()
                ->with('sweet_error', 'Guru yang dipilih belum terhubung dengan user.');
        }

        // === CEK: apakah guru ini sudah menjadi wali kelas di kelas lain ===
        $cekWaliLain = $this->ModelKelas
            ->where('id_walikelas', $user_id_wali)
            ->where('id_kelas !=', $id)
            ->first();

        if ($cekWaliLain) {
            return redirect()->back()
                ->withInput()
                ->with('sweet_error', 'Guru yang dipilih sudah menjadi wali kelas di kelas lain: ' . $cekWaliLain['nama_kelas']);
        }

        // === Siapkan data update ===
        $dataUpdate = [
            'nama_kelas'   => $nama_kelas,
            'jurusan'      => ($jurusan === '') ? null : $jurusan,
            'tingkat'      => (int) $tingkat,
            'id_walikelas' => $user_id_wali, // simpan user_id wali kelas
        ];

        try {
            $this->ModelKelas->update($id, $dataUpdate);
        } catch (\Throwable $e) {
            return redirect()->back()
                ->withInput()
                ->with('sweet_error', 'Gagal memperbarui data: ' . $e->getMessage());
        }

        return redirect()->to(site_url('operator/kelas'))
            ->with('sweet_success', 'Kelas berhasil diperbarui.');
    }



    public function page_detail_kelas($id = null)
    {
        $data_byID = $this->ModelKelas->find($id);
        if (!$data_byID) {
            session()->setFlashdata('sweet_error', 'ID tidak valid.');
            return redirect()->to(base_url('operator/kelas'));
        }
        $data = [
            'title'      => 'Detail Kelas | SMP PGRI',
            'sub_judul' => 'Detail Kelas',
            'nav_link' => 'Detail Kelas',
            'data_kelas' => $data_byID
        ];
        return view('pages/operator/detail_kelas', $data);
    }
    public function aksi_delete_kelas($id = null)
    {
        // Pastikan kelas ada
        $row = $this->ModelKelas->find($id);
        if (!$row) {
            return redirect()->to(site_url('operator/kelas'))
                ->with('sweet_error', 'Data kelas tidak ditemukan.');
        }

        $db = \Config\Database::connect();

        // Cek relasi (ganti nama kolom kalau beda)
        $jmlSiswa     = (int) $db->table('tb_siswa')->where('kelas_id', $id)->countAllResults();
        $jmlGuruMapel = (int) $db->table('tb_guru_mapel')->where('id_kelas', $id)->countAllResults();

        if ($jmlSiswa > 0 || $jmlGuruMapel > 0) {
            $parts = [];
            if ($jmlSiswa > 0)     $parts[] = "- Siswa terdaftar: {$jmlSiswa}";
            if ($jmlGuruMapel > 0) $parts[] = "- Guru/Mapel terkait: {$jmlGuruMapel}";

            $msg = "Kelas tidak dapat dihapus karena masih digunakan:\n"
                . implode("\n", $parts)
                . "\n\nSilakan pindahkan siswa/guru mapel dari kelas ini terlebih dahulu.";

            return redirect()->to(site_url('operator/kelas'))
                ->with('sweet_error', nl2br($msg));
        }

        // Aman dihapus
        try {
            $this->ModelKelas->delete($id);
            return redirect()->to(site_url('operator/kelas'))
                ->with('sweet_success', 'Kelas berhasil dihapus.');
        } catch (\Throwable $e) {
            // fallback jika masih ada FK lain yang luput
            return redirect()->to(site_url('operator/kelas'))
                ->with('sweet_error', 'Gagal menghapus: kelas masih direferensikan atau terjadi kesalahan. Detail: ' . $e->getMessage());
        }
    }

    // Lapiran Data Siswa
    public function page_laporan_d_siswa()
    {
        $req        = $this->request;
        $q          = trim((string)($req->getGet('q') ?? ''));                   // cari nama/NISN
        $idTA       = trim((string)($req->getGet('tahunajaran') ?? ''));         // id_tahun_ajaran (opsional)
        $kategori   = strtoupper((string)($req->getGet('kategori') ?? ''));      // UTS/UAS (opsional) — belum dipakai
        $gender     = strtoupper(trim((string)($req->getGet('gender') ?? '')));  // 'L' / 'P' / ''
        $idKelas    = trim((string)($req->getGet('kelas') ?? ''));               // id_kelas (opsional)

        // ===== List TA untuk dropdown
        $listTA = $this->TahunAjaran
            ->select('id_tahun_ajaran, tahun, semester, is_active')
            ->orderBy('tahun', 'DESC')
            ->orderBy('semester', 'ASC')
            ->findAll();

        // ===== List Kelas untuk dropdown (opsional: disaring per TA jika skema mendukung)
        // Pastikan instance KelasModel ada
        $KelasModel = $this->KelasModel ?? new \App\Models\KelasModel();

        // Cek apakah tb_kelas punya kolom 'tahun_ajaran_id' dan 'tingkat'
        $db = \Config\Database::connect();
        $kelasFields = [];
        try {
            $kelasFields = $db->getFieldNames('tb_kelas');
        } catch (\Throwable $e) {
            $kelasFields = [];
        }
        $hasTAonKelas = in_array('tahun_ajaran_id', $kelasFields, true);
        $hasTingkat   = in_array('tingkat', $kelasFields, true);

        $kelasBuilder = $KelasModel
            ->select('id_kelas, nama_kelas' . ($hasTingkat ? ', tingkat' : ''));

        if ($idTA !== '' && ctype_digit($idTA) && $hasTAonKelas) {
            $kelasBuilder->where('tahun_ajaran_id', (int)$idTA);
        }

        if ($hasTingkat) {
            $kelasBuilder->orderBy('tingkat', 'ASC');
        }
        $kelasBuilder->orderBy('nama_kelas', 'ASC');

        $listKelas = $kelasBuilder->findAll();

        // ===== Query utama
        $builder = $this->SiswaTahunanModel
            ->select("
            id_siswa_tahun, siswa_id, tahun_ajaran_id, status, tanggal_masuk, tanggal_keluar,
            kelas_id,
            s.id_siswa, s.nisn, s.full_name, s.gender,
            u.username AS user_name, u.is_active AS user_active,
            ta.tahun AS tahun_ajaran, ta.semester AS semester, ta.is_active AS ta_active,
            k.nama_kelas
        ", false)
            ->join('tb_siswa s', 's.id_siswa = siswa_id', 'left')
            ->join('tb_users u', 'u.id_user = s.user_id', 'left')
            ->join('tb_tahun_ajaran ta', 'ta.id_tahun_ajaran = tahun_ajaran_id', 'left')
            ->join('tb_kelas k', 'k.id_kelas = kelas_id', 'left');

        // Filter q (nama / NISN)
        if ($q !== '') {
            $builder->groupStart()
                ->like('s.full_name', $q)
                ->orLike('s.nisn', $q)
                ->groupEnd();
        }

        // Filter Tahun Ajaran
        if ($idTA !== '' && ctype_digit($idTA)) {
            $builder->where('tahun_ajaran_id', (int)$idTA);
        }

        // Filter Gender (hanya jika L/P)
        if ($gender === 'L' || $gender === 'P') {
            $builder->where('s.gender', $gender);
        }

        // Filter Kelas (valid digit)
        if ($idKelas !== '' && ctype_digit($idKelas)) {
            $builder->where('kelas_id', (int)$idKelas);
        }

        // (opsional) filter kategori nilai...

        // Urutan: tingkat (jika ada), nama_kelas, nama siswa
        if ($hasTingkat) $builder->orderBy('k.tingkat', 'ASC');
        $rows = $builder->orderBy('k.nama_kelas', 'ASC')->orderBy('s.full_name', 'ASC')->findAll();

        // ===== Ringkasan
        $SiswaAktif = $SiswaNonAktif = $EnrolAktif = $EnrolNonAktif = 0;
        foreach ($rows as $r) {
            ((int)($r['user_active'] ?? 0) === 1) ? $SiswaAktif++ : $SiswaNonAktif++;
            $st = strtolower((string)($r['status'] ?? ''));
            in_array($st, ['1', 'aktif', 'active', 'ya', 'true'], true) ? $EnrolAktif++ : $EnrolNonAktif++;
        }

        return view('pages/operator/laporan_data_siswa', [
            'title'         => 'Laporan Data siswa | SMP PGRI',
            'sub_judul'     => 'Laporan Data Siswa/i',
            'nav_link'      => 'Laporan Data Siswa',
            'd_siswa'       => $rows,
            'q'             => $q,
            'tahunajaran'   => $idTA,
            'kategori'      => $kategori,
            'gender'        => $gender,
            'kelas'         => $idKelas,     // untuk selected option di view
            'listTA'        => $listTA,
            'listKelas'     => $listKelas,   // untuk dropdown kelas di view
            'SiswaAktif'    => $SiswaAktif,
            'SiswaNonAktif' => $SiswaNonAktif,
            'EnrolAktif'    => $EnrolAktif,
            'EnrolNonAktif' => $EnrolNonAktif,
            'totalSiswa'    => count($rows),
        ]);
    }

    public function page_tambah_laporan_siswa(?string $param = null)
    {
        $siswaModel = new \App\Models\SiswaModel();        // kolom: id_siswa, nisn, full_name
        $taModel    = new \App\Models\TahunAjaranModel();  // kolom: id_tahun_ajaran, tahun, semester, is_active

        $siswaTerpilih = null;
        $isParamNisn   = false;

        $param = isset($param) ? trim($param) : null;

        if (!empty($param)) {
            // 1) Coba sebagai id_siswa (numerik)
            if (ctype_digit($param)) {
                $siswaTerpilih = $siswaModel
                    ->select('id_siswa, nisn, full_name')
                    ->where('id_siswa', (int) $param)
                    ->limit(1)
                    ->first();
            }

            // 2) Jika belum ketemu, coba sebagai NISN
            if (!$siswaTerpilih) {
                $siswaTerpilih = $siswaModel
                    ->select('id_siswa, nisn, full_name')
                    ->where('nisn', $param)
                    ->limit(1)
                    ->first();

                if ($siswaTerpilih) {
                    $isParamNisn = true; // tandai param memang NISN
                }
            }

            // 3) Tetap tak ketemu → 404
            if (!$siswaTerpilih) {
                throw PageNotFoundException::forPageNotFound('Siswa tidak ditemukan.');
            }
        }

        // Dropdown siswa:
        // - Jika datang via NISN → kunci hanya 1 opsi
        // - Selain itu → tampilkan semua siswa
        if ($isParamNisn && $siswaTerpilih) {
            $d_siswa = [$siswaTerpilih];
        } else {
            $d_siswa = $siswaModel
                ->select('id_siswa, nisn, full_name')
                ->orderBy('full_name', 'ASC')
                ->findAll();
        }

        // Tahun ajaran: tampilkan SEMUA (aktif maupun nonaktif)
        $d_tahun = $taModel
            ->select('id_tahun_ajaran, tahun, semester, is_active')
            ->orderBy('is_active', 'DESC') // aktif dulu
            ->orderBy('tahun', 'DESC')
            ->orderBy('semester', 'ASC')
            ->findAll();

        $data = [
            'title'         => 'Tambah Laporan | SMP PGRI',
            'sub_judul'     => 'Tambah Laporan',
            'nav_link'      => 'Tambah Laporan',
            'd_siswa'       => $d_siswa,
            'd_tahun'       => $d_tahun,
            'siswaTerpilih' => $siswaTerpilih,
            'preselectId'   => (int) ($siswaTerpilih['id_siswa'] ?? 0),
            // guard NISN untuk POST (verifikasi pasangan siswa_id × nisn_lock)
            'nisn_lock'     => $isParamNisn && $siswaTerpilih ? (string) $siswaTerpilih['nisn'] : null,
            // opsional: memudahkan view mengunci dropdown
            'lock_dropdown' => $isParamNisn && $siswaTerpilih,
        ];

        return view('pages/operator/tambah_siswa_laporan', $data);
    }


    public function aksi_laporan_data_siswa()
    {

        $req        = $this->request;
        $siswaModel = new \App\Models\SiswaModel();          // id_siswa (PK), nisn, nama_lengkap
        $taModel    = new \App\Models\TahunAjaranModel();     // id_tahun_ajaran, tahun, semester, is_active
        $lapModel   = new \App\Models\SiswaTahunanModel();    // id_laporan, siswa_id, tahun_ajaran_id, status, tanggal_masuk, tanggal_keluar, created_at

        // ========= 1) RULES & MESSAGES =========
        $rules = [
            'siswa_id'         => 'required|is_natural_no_zero',
            'tahun_ajaran_id'  => 'required|is_natural_no_zero',
            'status'           => 'required|in_list[aktif,keluar,lulus]',
            'tanggal_masuk'    => 'required|valid_date[Y-m-d]',
            'tanggal_keluar'   => 'permit_empty|valid_date[Y-m-d]',
            // nisn_lock opsional (ada jika form dibuka via NISN)
        ];

        $messages = [
            'siswa_id' => [
                'required'           => 'Siswa wajib dipilih.',
                'is_natural_no_zero' => 'Siswa tidak valid.',
            ],
            'tahun_ajaran_id' => [
                'required'           => 'Tahun ajaran wajib dipilih.',
                'is_natural_no_zero' => 'Tahun ajaran tidak valid.',
            ],
            'status' => [
                'required' => 'Status wajib dipilih.',
                'in_list'  => 'Status harus salah satu dari: aktif, keluar, atau lulus.',
            ],
            'tanggal_masuk' => [
                'required'   => 'Tanggal masuk wajib diisi.',
                'valid_date' => 'Tanggal masuk harus berformat YYYY-MM-DD.',
            ],
            'tanggal_keluar' => [
                'valid_date' => 'Tanggal keluar harus berformat YYYY-MM-DD.',
            ],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        // ========= 2) AMBIL INPUT =========
        $siswaId    = (int) $req->getPost('siswa_id');
        $taId       = (int) $req->getPost('tahun_ajaran_id');
        $status     = (string) $req->getPost('status');
        $tglMasuk   = (string) $req->getPost('tanggal_masuk');
        $tglKeluar  = trim((string) $req->getPost('tanggal_keluar'));
        $nisnLock   = trim((string) $req->getPost('nisn_lock')); // opsional

        // ========= 3) GUARD nisn_lock (jika ada) =========
        if ($nisnLock !== '') {
            $pairOk = $siswaModel->select('id_siswa')
                ->where('id_siswa', $siswaId)
                ->where('nisn', $nisnLock)
                ->limit(1)
                ->first();

            if (! $pairOk) {
                return redirect()->back()->withInput()->with('errors', [
                    'siswa_id' => 'Tidak diizinkan: siswa tidak sesuai dengan NISN di URL.',
                ]);
            }
        }

        // ========= 4) CEK ENTITAS ADA =========
        $siswaRow = $siswaModel->select('id_siswa')->where('id_siswa', $siswaId)->first();
        if (! $siswaRow) {
            return redirect()->back()->withInput()->with('errors', [
                'siswa_id' => 'Siswa tidak ditemukan.',
            ]);
        }

        $taRow = $taModel->select('id_tahun_ajaran, is_active')->where('id_tahun_ajaran', $taId)->first();
        if (! $taRow) {
            return redirect()->back()->withInput()->with('errors', [
                'tahun_ajaran_id' => 'Tahun ajaran tidak ditemukan.',
            ]);
        }

        // ========= 5) LOGIKA STATUS & TANGGAL =========
        $logicErrors = [];

        // a) Status AKTIF → tanggal_keluar harus kosong
        if ($status === 'aktif' && $tglKeluar !== '') {
            $logicErrors['tanggal_keluar'] = 'Untuk status AKTIF, tanggal keluar harus dikosongkan.';
        }

        // b) Status KELUAR/LULUS → tanggal_keluar wajib
        if (in_array($status, ['keluar', 'lulus'], true) && $tglKeluar === '') {
            $logicErrors['tanggal_keluar'] = 'Untuk status KELUAR/LULUS, tanggal keluar wajib diisi.';
        }

        // c) Urutan tanggal: keluar ≥ masuk
        if ($tglKeluar !== '' && $tglMasuk !== '' && $tglKeluar < $tglMasuk) {
            $logicErrors['tanggal_keluar'] = 'Tanggal keluar tidak boleh lebih awal dari tanggal masuk.';
        }

        if (! empty($logicErrors)) {
            return redirect()->back()->withInput()->with('errors', $logicErrors);
        }

        // ========= 6) ANTI-DUPLIKASI (siswa_id × tahun_ajaran_id) =========
        $dupe = $lapModel->select('id_siswa_tahun')
            ->where('siswa_id', $siswaId)
            ->where('tahun_ajaran_id', $taId)
            ->limit(1)
            ->first();

        if ($dupe) {
            return redirect()->back()->withInput()->with('errors', [
                'tahun_ajaran_id' => 'Laporan untuk siswa & tahun ajaran tersebut sudah ada.',
            ]);
        }

        // ========= 7) SIMPAN =========
        try {
            $lapModel->insert([
                'siswa_id'        => $siswaId,
                'tahun_ajaran_id' => $taId,
                'status'          => $status,
                'tanggal_masuk'   => $tglMasuk,
                'tanggal_keluar'  => ($tglKeluar !== '' ? $tglKeluar : null),
                'created_at'      => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('errors', [
                'general' => 'Gagal menyimpan data. Silakan coba lagi. ' . ($e->getCode() ? '(Kode: ' . $e->getCode() . ')' : ''),
            ]);
        }

        // ========= 8) SUKSES =========
        return redirect()->to(site_url('operator/data-siswa'))
            ->with('sweet_success', 'Laporan siswa berhasil ditambahkan.');
    }
    public function aksi_delete_laporan_siswa($param = null)
    {
        $req        = $this->request;
        $siswaModel = new \App\Models\SiswaModel();         // tb_siswa
        $lapModel   = new \App\Models\SiswaTahunanModel();  // tb_siswa_tahun (PK: id_siswa_tahun)

        if ($param === null || $param === '') {
            return redirect()->back()->with('sweet_error', 'Parameter tidak valid.');
        }

        // ========== CASE 1: PARAM NUMERIC → anggap ID laporan (id_siswa_tahun) ==========
        if (ctype_digit((string)$param)) {
            $lap = $lapModel->select('id_siswa_tahun, siswa_id, tahun_ajaran_id')
                ->where('id_siswa_tahun', (int)$param)
                ->first();
            if (!$lap) {
                return redirect()->back()->with('sweet_error', 'Data laporan tidak ditemukan.');
            }

            try {
                $lapModel->delete((int)$lap['id_siswa_tahun']);
            } catch (\Throwable $e) {
                return redirect()->back()->with('sweet_error', 'Gagal menghapus laporan. ' . $e->getMessage());
            }

            return redirect()->back()->with('sweet_success', 'Laporan siswa berhasil dihapus.');
        }

        // ========== CASE 2: PARAM NON-NUMERIC → anggap NISN ==========
        $nisn  = (string) $param;
        $siswa = $siswaModel->select('id_siswa, nisn, nama_lengkap')
            ->where('nisn', $nisn)
            ->first();
        if (!$siswa) {
            return redirect()->back()->with('sweet_error', 'Siswa berdasarkan NISN tidak ditemukan.');
        }

        // Jika ada parameter tahun ajaran (?ta=ID), hapus laporan spesifik tsb
        $taId = (int) $req->getGet('ta');
        if ($taId > 0) {
            $row = $lapModel->select('id_siswa_tahun')
                ->where('siswa_id', (int)$siswa['id_siswa'])
                ->where('tahun_ajaran_id', $taId)
                ->first();
            if (!$row) {
                return redirect()->back()->with('sweet_error', 'Laporan untuk tahun ajaran tersebut tidak ditemukan.');
            }

            try {
                $lapModel->delete((int)$row['id_siswa_tahun']);
            } catch (\Throwable $e) {
                return redirect()->back()->with('sweet_error', 'Gagal menghapus laporan. ' . $e->getMessage());
            }

            return redirect()->back()->with('sweet_success', 'Laporan siswa berhasil dihapus.');
        }

        // Tanpa ?ta → cek jumlah laporan siswa ini
        $rows = $lapModel->select('id_siswa_tahun')
            ->where('siswa_id', (int)$siswa['id_siswa'])
            ->findAll();

        if (count($rows) === 0) {
            return redirect()->back()->with('sweet_warning', 'Tidak ada laporan untuk siswa ini.');
        }
        if (count($rows) > 1) {
            // Hindari mass-delete tidak sengaja
            return redirect()->back()->with(
                'sweet_error',
                'Terdapat lebih dari satu laporan untuk siswa ini. Sertakan parameter ?ta={tahun_ajaran_id} atau gunakan ID laporan numerik.'
            );
        }

        // Tepat satu laporan → hapus
        try {
            $lapModel->delete((int)$rows[0]['id_siswa_tahun']);
        } catch (\Throwable $e) {
            return redirect()->back()->with('sweet_error', 'Gagal menghapus laporan. ' . $e->getMessage());
        }

        return redirect()->back()->with('sweet_success', 'Laporan siswa berhasil dihapus.');
    }

    // Controller

    public function page_laporan_guru()
    {
        $req = $this->request;

        $q          = trim((string)($req->getGet('q') ?? ''));
        $gender     = trim((string)($req->getGet('gender') ?? ''));
        $tahunMasuk = trim((string)($req->getGet('tahunmasuk') ?? ''));

        $guruTahunan = new \App\Models\GuruTahunanModel();
        $db          = \Config\Database::connect();

        // === Dropdown: Ambil DISTINCT tahun masuk ===
        $listTahunMasuk = $guruTahunan->select("DISTINCT YEAR(tanggal_masuk) AS tahun_masuk", false)
            ->where("tanggal_masuk IS NOT NULL AND tanggal_masuk != '0000-00-00'")
            ->orderBy("tahun_masuk", "DESC")
            ->findAll();

        // === Subquery: Ambil data terbaru per guru ===
        $sub = $db->table('tb_guru_tahun gt')
            ->select("
            gt.id_guru_tahun,
            gt.guru_id,
            gt.tahun_ngajar,
            gt.status,
            gt.tanggal_masuk,
            gt.tanggal_keluar,
            ROW_NUMBER() OVER (
                PARTITION BY gt.guru_id
                ORDER BY gt.tanggal_masuk DESC
            ) AS rn
        ", false);

        // Filter jika ada tahun masuk
        if ($tahunMasuk !== '') {
            $sub->where("YEAR(gt.tanggal_masuk)", $tahunMasuk);
        }

        $subSql = $sub->getCompiledSelect(false);

        // === Ambil data utama ===
        $builder = $db->table("({$subSql}) latest")
            ->select("
            latest.id_guru_tahun,
            latest.guru_id,
            latest.tahun_ngajar,
            latest.status,
            latest.tanggal_masuk,
            latest.tanggal_keluar,
            g.id_guru,
            g.nip,
            g.nama_lengkap,
            g.jenis_kelamin,
            g.status_active AS guru_active,
            u.username AS user_name,
            u.is_active AS user_active
        ", false)
            ->join('tb_guru g', 'g.id_guru = latest.guru_id', 'left')
            ->join('tb_users u', 'u.id_user = g.user_id', 'left')
            ->where('latest.rn', 1);

        // Filter pencarian
        if ($q !== '') {
            $builder->groupStart()
                ->like('g.nama_lengkap', $q)
                ->orLike('g.nip', $q)
                ->groupEnd();
        }

        // Filter gender
        if (in_array($gender, ['L', 'P'], true)) {
            $builder->where('g.jenis_kelamin', $gender);
        }

        // === Ambil hasil unik per guru ===
        $rows = $builder->orderBy('g.nama_lengkap', 'ASC')->get()->getResultArray();

        // === Ringkasan ===
        $GuruAktif = $GuruNonAktif = $EnrolAktif = $EnrolNonAktif = 0;
        foreach ($rows as $r) {
            if ((int)($r['guru_active'] ?? 0) === 1) $GuruAktif++;
            else $GuruNonAktif++;

            $st = strtolower((string)($r['status'] ?? ''));
            if (in_array($st, ['1', 'aktif', 'active', 'ya', 'true'], true)) $EnrolAktif++;
            else $EnrolNonAktif++;
        }

        // === View ===
        return view('pages/operator/laporan_data_guru', [
            'title'         => 'Laporan Data Guru | SMP PGRI',
            'sub_judul'     => 'Laporan Data Guru',
            'nav_link'      => 'Laporan Data Guru',
            'd_guru'        => $rows,
            'q'             => $q,
            'gender'        => $gender,
            'tahunmasuk'    => $tahunMasuk,
            'listTA'        => $listTahunMasuk,
            'GuruAktif'     => $GuruAktif,
            'GuruNonAktif'  => $GuruNonAktif,
            'EnrolAktif'    => $EnrolAktif,
            'EnrolNonAktif' => $EnrolNonAktif,
            'totalGuru'     => count($rows),
        ]);
    }



    public function page_tambah_laporan_guru(?string $param = null)
    {
        $guruModel = new \App\Models\ModelGuru();          // tb_guru
        $taModel   = new \App\Models\TahunAjaranModel();   // tb_tahun_ajaran

        $guruTerpilih = null;
        $isParamNip   = false;

        $param = isset($param) ? trim($param) : null;

        if ($param !== null && $param !== '') {
            // 1) Coba sebagai id_guru
            if (ctype_digit($param)) {
                $guruTerpilih = $guruModel
                    ->select('id_guru, nip, nama_lengkap')
                    ->where('id_guru', (int)$param)
                    ->first();
            }

            // 2) Jika belum ketemu, coba sebagai NIP
            if (!$guruTerpilih) {
                $guruTerpilih = $guruModel
                    ->select('id_guru, nip, nama_lengkap')
                    ->where('nip', $param)
                    ->first();

                if ($guruTerpilih) {
                    $isParamNip = true;
                }
            }

            // 3) Tetap tak ketemu → 404
            if (!$guruTerpilih) {
                throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Guru tidak ditemukan.');
            }
        }

        // Dropdown guru
        if ($isParamNip && $guruTerpilih) {
            $d_guru = [$guruTerpilih];
        } else {
            $d_guru = $guruModel
                ->select('id_guru, nip, nama_lengkap')
                ->orderBy('nama_lengkap', 'ASC')
                ->findAll();
        }

        // ======= Tahun ajaran: hanya yang AKTIF =======
        // Ambil 1 TA aktif terbaru; kalau tidak ada, fallback ke TA terbaru (non-aktif) agar form tetap hidup.
        $taAktif = $taModel
            ->select('id_tahun_ajaran, tahun, semester, is_active')
            ->where('is_active', 1)
            ->orderBy('tahun', 'DESC')
            ->orderBy('semester', 'DESC')
            ->first();

        if (!$taAktif) {
            // fallback: pakai TA terbaru (non-aktif)
            $taAktif = $taModel
                ->select('id_tahun_ajaran, tahun, semester, is_active')
                ->orderBy('tahun', 'DESC')
                ->orderBy('semester', 'DESC')
                ->first();
        }

        // Kirim ke view sebagai array berisi satu item saja (TA aktif)
        $d_tahun = $taAktif ? [$taAktif] : [];

        $data = [
            'title'         => 'Tambah Laporan | SMP PGRI',
            'sub_judul'     => 'Laporan Data',
            'nav_link'      => 'Laporan Data Guru',
            'd_guru'        => $d_guru,
            'd_tahun'       => $d_tahun, // hanya 1 (aktif) atau fallback terbaru
            'guruTerpilih'  => $guruTerpilih,
            'preselectId'   => (int)($guruTerpilih['id_guru'] ?? 0),

            // guard NIP untuk POST
            'nip_lock'      => $isParamNip && $guruTerpilih ? (string)$guruTerpilih['nip'] : null,

            // kunci dropdown guru jika datang via NIP
            'lock_dropdown' => $isParamNip && $guruTerpilih,

            // memudahkan view kalau perlu id TA aktif
            'idTaAktif'     => (int)($taAktif['id_tahun_ajaran'] ?? 0),
        ];

        return view('pages/operator/tambah-guru-laporan', $data);
    }

    public function aksi_laporan_data_guru()
    {
        $req       = $this->request;
        $guruModel = new \App\Models\ModelGuru();
        $gtModel   = new \App\Models\GuruTahunanModel();

        // ========= 1) RULES & MESSAGES =========
        $rules = [
            'guru_id'       => 'required|is_natural_no_zero',
            'tahun_ngajar'  => 'required',
            'status'        => 'required|in_list[aktif,nonaktif]',
            'tanggal_masuk' => 'required|valid_date[Y-m-d]',
            'tanggal_keluar' => 'permit_empty|valid_date[Y-m-d]',
        ];
        $messages = [
            'guru_id' => [
                'required' => 'Guru wajib dipilih.',
                'is_natural_no_zero' => 'Guru tidak valid.',
            ],
            'tahun_ngajar' => [
                'required' => 'Tahun ajaran wajib dipilih.',
            ],
            'status' => [
                'required' => 'Status wajib dipilih.',
                'in_list'  => 'Status harus salah satu dari: aktif atau nonaktif.',
            ],
            'tanggal_masuk' => [
                'required'   => 'Tanggal masuk wajib diisi.',
                'valid_date' => 'Tanggal masuk harus berformat YYYY-MM-DD.',
            ],
            'tanggal_keluar' => [
                'valid_date' => 'Tanggal keluar harus berformat YYYY-MM-DD.',
            ],
        ];

        if (! $this->validate($rules, $messages)) {
            return redirect()->back()->withInput()
                ->with('errors', $this->validator->getErrors());
        }

        // ========= 2) INPUT =========
        $guruId      = (int) $req->getPost('guru_id');
        $tahunNgajar = (string) $req->getPost('tahun_ngajar');
        $status      = (string) $req->getPost('status');
        $tglMasuk    = (string) $req->getPost('tanggal_masuk');
        $tglKeluar   = trim((string) $req->getPost('tanggal_keluar'));
        $nipLock     = trim((string) $req->getPost('nip_lock'));

        // ========= 3) GUARD nip_lock (jika ada) =========
        if ($nipLock !== '') {
            $pairOk = $guruModel->select('id_guru')
                ->where('id_guru', $guruId)
                ->where('nip', $nipLock)
                ->limit(1)
                ->first();

            if (! $pairOk) {
                return redirect()->back()->withInput()->with('sweet_errors', [
                    'guru_id' => 'Tidak diizinkan: guru tidak sesuai dengan NIP di URL.',
                ]);
            }
        }

        // ========= 4) CEK ENTITAS ADA =========
        $guruRow = $guruModel->select('id_guru')->where('id_guru', $guruId)->first();
        if (! $guruRow) {
            return redirect()->back()->withInput()->with('sweet_errors', [
                'guru_id' => 'Guru tidak ditemukan.',
            ]);
        }

        // ========= 5) LOGIKA STATUS & TANGGAL =========
        $logicErrors = [];
        if ($status === 'aktif' && $tglKeluar !== '') {
            $logicErrors['tanggal_keluar'] = 'Untuk status AKTIF, tanggal keluar harus dikosongkan.';
        }
        if ($status === 'nonaktif' && $tglKeluar === '') {
            $logicErrors['tanggal_keluar'] = 'Untuk status NONAKTIF, tanggal keluar wajib diisi.';
        }
        if ($tglKeluar !== '' && $tglMasuk !== '' && $tglKeluar < $tglMasuk) {
            $logicErrors['tanggal_keluar'] = 'Tanggal keluar tidak boleh lebih awal dari tanggal masuk.';
        }
        if (! empty($logicErrors)) {
            return redirect()->back()->withInput()->with('errors', $logicErrors);
        }

        // ========= 6) CEK DUPLIKASI GURU_ID + TAHUN_NGAJAR =========
        $dupe = $gtModel->select('id_guru_tahun')
            ->where('guru_id', $guruId)
            ->where('tahun_ngajar', $tahunNgajar)
            ->first();

        if ($dupe) {
            return redirect()->back()->withInput()->with('sweet_errors', [
                'guru_id' => 'Laporan untuk guru ini pada tahun ajaran tersebut sudah ada. Tidak boleh ditambahkan lagi.',
            ]);
        }

        // ========= 7) SIMPAN =========
        try {
            $gtModel->insert([
                'guru_id'       => $guruId,
                'tahun_ngajar'  => $tahunNgajar,
                'status'        => $status,
                'tanggal_masuk' => $tglMasuk,
                'tanggal_keluar' => ($tglKeluar !== '' ? $tglKeluar : null),
                'created_at'    => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('sweet_errors', [
                'general' => 'Gagal menyimpan data. Silakan coba lagi. ' . ($e->getCode() ? '(Kode: ' . $e->getCode() . ')' : ''),
            ]);
        }

        // ========= 8) SUKSES =========
        return redirect()->to(site_url('operator/data-guru'))
            ->with('sweet_success', 'Laporan guru berhasil ditambahkan.');
    }


    public function aksi_delete_laporan_guru($param = null)
    {
        $req       = $this->request;
        $guruModel = new \App\Models\ModelGuru();        // tb_guru
        $gtModel   = new \App\Models\GuruTahunanModel(); // tb_guru_tahun (PK: id_guru_tahun)

        if ($param === null || $param === '') {
            return redirect()->back()->with('sweet_error', 'Parameter tidak valid.');
        }

        // ========== CASE 1: PARAM NUMERIC → anggap ID laporan (id_guru_tahun) ==========
        if (ctype_digit((string)$param)) {
            $lap = $gtModel->select('id_guru_tahun, guru_id, tahun_ajaran_id')
                ->where('id_guru_tahun', (int)$param)
                ->first();

            if (! $lap) {
                return redirect()->back()->with('sweet_error', 'Data laporan tidak ditemukan.');
            }

            try {
                $gtModel->delete((int)$lap['id_guru_tahun']);
            } catch (\Throwable $e) {
                return redirect()->back()->with('sweet_error', 'Gagal menghapus laporan. ' . $e->getMessage());
            }

            return redirect()->back()->with('sweet_success', 'Laporan guru berhasil dihapus.');
        }

        // ========== CASE 2: PARAM NON-NUMERIC → anggap NIP ==========
        $nip  = (string) $param;
        $guru = $guruModel->select('id_guru, nip, nama_lengkap')
            ->where('nip', $nip)
            ->first();

        if (! $guru) {
            return redirect()->back()->with('sweet_error', 'Guru berdasarkan NIP tidak ditemukan.');
        }

        // Jika ada parameter tahun ajaran (?ta=ID), hapus laporan spesifik tsb
        $taId = (int) $req->getGet('ta');
        if ($taId > 0) {
            $row = $gtModel->select('id_guru_tahun')
                ->where('guru_id', (int)$guru['id_guru'])
                ->where('tahun_ajaran_id', $taId)
                ->first();

            if (! $row) {
                return redirect()->back()->with('sweet_error', 'Laporan untuk tahun ajaran tersebut tidak ditemukan.');
            }

            try {
                $gtModel->delete((int)$row['id_guru_tahun']);
            } catch (\Throwable $e) {
                return redirect()->back()->with('sweet_error', 'Gagal menghapus laporan. ' . $e->getMessage());
            }

            return redirect()->back()->with('sweet_success', 'Laporan guru berhasil dihapus.');
        }

        // Tanpa ?ta → cek jumlah laporan guru ini
        $rows = $gtModel->select('id_guru_tahun')
            ->where('guru_id', (int)$guru['id_guru'])
            ->findAll();

        if (count($rows) === 0) {
            return redirect()->back()->with('sweet_warning', 'Tidak ada laporan untuk guru ini.');
        }

        if (count($rows) > 1) {
            // Hindari mass-delete tidak sengaja
            return redirect()->back()->with(
                'sweet_error',
                'Terdapat lebih dari satu laporan untuk guru ini. Sertakan parameter ?ta={tahun_ajaran_id} atau gunakan ID laporan numerik.'
            );
        }

        // Tepat satu laporan → hapus
        try {
            $gtModel->delete((int)$rows[0]['id_guru_tahun']);
        } catch (\Throwable $e) {
            return redirect()->back()->with('sweet_error', 'Gagal menghapus laporan. ' . $e->getMessage());
        }

        return redirect()->back()->with('sweet_success', 'Laporan guru berhasil dihapus.');
    }


    // laporan nilai siswa
    public function page_laporan_nilai_siswa()
    {
        $req      = $this->request;
        $q        = trim((string)($req->getGet('q') ?? ''));            // cari nama/NISN
        $idTA     = trim((string)($req->getGet('tahunajaran') ?? ''));  // id_tahun_ajaran
        $kodeKat  = trim((string)($req->getGet('kategori') ?? ''));     // kode kategori (misal: UTS/UAS/dll)
        $idMapel  = trim((string)($req->getGet('mapel') ?? ''));        // id_mapel
        $idKelas  = trim((string)($req->getGet('kelas') ?? ''));        // id_kelas

        $nilaiModel = new \App\Models\NilaiSiswaModel();  // tb_nilai_siswa

        $builder = $nilaiModel->builder()->from('tb_nilai_siswa ns')
            ->select("
            ns.id_nilai,
            ns.siswa_id,
            ns.tahun_ajaran_id,
            ns.mapel_id,
            ns.kategori_id,
            ns.skor,
            DATE_FORMAT(ns.tanggal, '%Y-%m-%d') AS tanggal_nilai,
            ns.keterangan AS keterangan_nilai,

            s.id_siswa         AS s_id,
            s.nisn             AS siswa_nisn,
            s.full_name        AS siswa_nama,
            s.gender           AS siswa_gender,
            s.kelas_id         AS kelas_id,

            kls.nama_kelas     AS kelas_nama,
            kls.tingkat        AS kelas_tingkat,

            ta.id_tahun_ajaran AS ta_id,
            ta.tahun           AS tahun_ajaran,
            ta.semester        AS semester,

            m.id_mapel         AS m_id,
            m.nama             AS mapel_nama,

            k.id_kategori      AS k_id,
            k.kode             AS kategori_kode,
            k.nama             AS kategori_nama
        ", false)
            ->join('tb_siswa s', 's.id_siswa = ns.siswa_id', 'left')
            ->join('tb_kelas kls', 'kls.id_kelas = s.kelas_id', 'left')
            ->join('tb_tahun_ajaran ta', 'ta.id_tahun_ajaran = ns.tahun_ajaran_id', 'left')
            ->join('tb_mapel m', 'm.id_mapel = ns.mapel_id', 'left')
            ->join('tb_kategori_nilai k', 'k.id_kategori = ns.kategori_id', 'left');

        // Filter q (nama / NISN)
        if ($q !== '') {
            $builder->groupStart()
                ->like('s.full_name', $q)
                ->orLike('s.nisn', $q)
                ->groupEnd();
        }

        // Filter Tahun Ajaran
        if ($idTA !== '' && ctype_digit($idTA)) {
            $builder->where('ns.tahun_ajaran_id', (int)$idTA);
        }

        // Filter Kategori (PAKAI KODE APA PUN YG ADA DI tb_kategori_nilai)
        if ($kodeKat !== '') {
            $builder->where('k.kode', strtoupper($kodeKat));
        }

        // Filter Mapel
        if ($idMapel !== '' && ctype_digit($idMapel)) {
            $builder->where('ns.mapel_id', (int)$idMapel);
        }

        // Filter Kelas
        if ($idKelas !== '' && ctype_digit($idKelas)) {
            $builder->where('s.kelas_id', (int)$idKelas);
        }

        $builder->groupBy('ns.id_nilai');

        $rows = $builder
            ->orderBy('s.full_name', 'ASC')
            ->orderBy('m.nama', 'ASC')
            ->orderBy('k.kode', 'ASC')
            ->orderBy('ns.tanggal', 'ASC')
            ->get()
            ->getResultArray();

        // Ringkasan
        $totalNilai = count($rows);
        $distinctSiswa = [];
        foreach ($rows as $r) {
            $distinctSiswa[(int)($r['siswa_id'] ?? 0)] = true;
        }
        $totalSiswa = count($distinctSiswa);

        // Opsi dropdown
        $db = \Config\Database::connect();

        $listTA = $db->table('tb_tahun_ajaran')
            ->select('id_tahun_ajaran, tahun, semester, is_active')
            ->orderBy('tahun', 'DESC')
            ->orderBy('semester', 'ASC')
            ->get()->getResultArray();

        // ✅ AMBIL SEMUA KATEGORI DI tb_kategori_nilai
        $listKat = $db->table('tb_kategori_nilai')
            ->select('id_kategori, kode, nama')
            ->orderBy('kode', 'ASC')
            ->get()->getResultArray();

        $listMapel = $db->table('tb_mapel')
            ->select('id_mapel, nama, kode')
            ->orderBy('nama', 'ASC')
            ->get()->getResultArray();

        // Daftar kelas
        $listKelas = $db->table('tb_kelas')
            ->select('id_kelas, nama_kelas, tingkat')
            ->orderBy('tingkat', 'ASC')
            ->orderBy('nama_kelas', 'ASC')
            ->get()->getResultArray();

        return view('pages/operator/laporan_nilai_siswa', [
            'title'       => 'Laporan Nilai Siswa | SMP PGRI',
            'sub_judul'   => 'Laporan Nilai Siswa',
            'nav_link'    => 'Laporan Nilai',
            'd_nilai'     => $rows,
            'q'           => $q,
            'tahunajaran' => $idTA,
            'kategori'    => $kodeKat,
            'mapel'       => $idMapel,
            'kelas'       => $idKelas,
            'totalNilai'  => $totalNilai,
            'totalSiswa'  => $totalSiswa,

            // opsi dropdown
            'listTA'      => $listTA,
            'listKat'     => $listKat,
            'listMapel'   => $listMapel,
            'listKelas'   => $listKelas,
        ]);
    }


    public function page_tambah_nilai_siswa()
    {
        $req     = $this->request;
        $q       = trim((string)($req->getGet('q') ?? ''));            // cari nama/NISN atau "kelas 1"
        $idTA    = trim((string)($req->getGet('tahunajaran') ?? ''));  // id_tahun_ajaran (opsional)
        $kodeKat = trim((string)($req->getGet('kategori') ?? ''));     // opsional: UTS/UAS
        $idMapel = trim((string)($req->getGet('mapel') ?? ''));        // opsional: id_mapel
        $idKelas = trim((string)($req->getGet('kelas') ?? ''));        // id_kelas (opsional)

        $nilaiModel = new \App\Models\NilaiSiswaModel();

        // ====== LIST DATA (tabel utama + join alias) ======
        $builder = $nilaiModel->builder()->from('tb_nilai_siswa ns')
            ->select("
            ns.id_nilai, ns.siswa_id, ns.tahun_ajaran_id, ns.mapel_id, ns.kategori_id, ns.skor,
            DATE_FORMAT(ns.tanggal, '%Y-%m-%d') AS tanggal,  /* konsisten format */
            ns.keterangan,

            s.nisn      AS siswa_nisn,
            s.full_name AS siswa_nama,
            s.gender    AS siswa_gender,

            ta.tahun    AS ta_tahun,
            ta.semester AS ta_semester,

            m.nama      AS mapel_nama,

            k.kode      AS kategori_kode,
            k.nama      AS kategori_nama
        ", false)
            ->join('tb_siswa s', 's.id_siswa = ns.siswa_id', 'left')
            ->join('tb_tahun_ajaran ta', 'ta.id_tahun_ajaran = ns.tahun_ajaran_id', 'left')
            ->join('tb_mapel m', 'm.id_mapel = ns.mapel_id', 'left')
            ->join('tb_kategori_nilai k', 'k.id_kategori = ns.kategori_id', 'left');

        // Batasi TA aktif (melalui join TA)
        $builder->where('ta.is_active', 1);

        // Filter pencarian nama/NISN
        if ($q !== '') {
            $builder->groupStart()
                ->like('s.full_name', $q)
                ->orLike('s.nisn', $q)
                ->groupEnd();
        }

        // Filter Tahun Ajaran
        if ($idTA !== '' && ctype_digit($idTA)) {
            $builder->where('ns.tahun_ajaran_id', (int)$idTA);
        }

        // Filter Kategori (by kode UTS/UAS)
        if ($kodeKat !== '') {
            $builder->where('k.kode', strtoupper($kodeKat));
        }

        // Filter Mapel
        if ($idMapel !== '' && ctype_digit($idMapel)) {
            $builder->where('ns.mapel_id', (int)$idMapel);
        }

        // PENTING: kunci ke baris unik nilai supaya tidak dobel karena join
        $builder->groupBy('ns.id_nilai');

        // Urutkan
        $rows = $builder
            ->orderBy('s.full_name', 'ASC')
            ->orderBy('m.nama', 'ASC')
            ->orderBy('k.kode', 'ASC')
            ->orderBy('ns.tanggal', 'ASC')
            ->get()->getResultArray();

        // Ringkasan
        $totalNilai    = count($rows);
        $distinctSiswa = [];
        foreach ($rows as $r) {
            $distinctSiswa[(int)($r['siswa_id'] ?? 0)] = true;
        }
        $totalSiswa = count($distinctSiswa);

        // ====== DROPDOWN ======
        $db = \Config\Database::connect();

        // Dropdown kelas
        $optKelas = $db->table('tb_kelas')
            ->select('id_kelas, nama_kelas, tingkat')
            ->orderBy('tingkat', 'ASC')->orderBy('nama_kelas', 'ASC')
            ->get()->getResultArray();

        // Siswa (filter by kelas & q yang paham "kelas 1")
        $siswaModel = new \App\Models\SiswaModel();
        $siswaQ = $siswaModel->from('tb_siswa s')
            ->select('s.id_siswa, s.nisn, s.full_name, s.kelas_id, k.nama_kelas, k.tingkat')
            ->join('tb_kelas k', 'k.id_kelas = s.kelas_id', 'left');

        // Filter kelas pilihan
        if ($idKelas !== '' && ctype_digit($idKelas)) {
            $siswaQ->where('s.kelas_id', (int)$idKelas);
        }

        // Filter q: nama/nisn/kelas + deteksi "kelas X"
        if ($q !== '') {
            $tingkatDariQ = null;
            if (preg_match('/\b(kelas|kls)\s*([1-6])\b/i', $q, $m)) {
                $tingkatDariQ = (int)$m[2];
            }

            $siswaQ->groupStart()
                ->like('s.full_name', $q)
                ->orLike('s.nisn', $q)
                ->orLike('k.nama_kelas', $q);

            if ($tingkatDariQ !== null) {
                $siswaQ->orWhere('k.tingkat', $tingkatDariQ);
            }
            $siswaQ->groupEnd();
        }

        // PENTING: dedup siswa dari join (kalau ada kemungkinan dobel)
        $siswaQ->groupBy('s.id_siswa')
            ->orderBy('k.tingkat', 'ASC')
            ->orderBy('s.full_name', 'ASC');

        $optSiswa = $siswaQ->findAll(1000);

        // Tahun Ajaran (hanya aktif)
        $taModel = new \App\Models\TahunAjaranModel();
        $optTA = $taModel->select('id_tahun_ajaran, tahun, semester, is_active')
            ->orderBy('tahun', 'DESC')
            ->orderBy('semester', 'ASC')
            ->findAll();



        // Mapel
        $mapelModel = new \App\Models\ModelMatPel();
        $optMapel   = $mapelModel->select('id_mapel, nama')
            ->orderBy('nama', 'ASC')->findAll(300);

        // Kategori Nilai
        $katModel    = new \App\Models\KategoriNilai();
        $optKategori = $katModel->select('id_kategori, kode, nama')
            ->orderBy('nama', 'ASC')->findAll(100);

        $allowedFields = method_exists($nilaiModel, 'getAllowedFields')
            ? $nilaiModel->getAllowedFields()
            : ['siswa_id', 'tahun_ajaran_id', 'mapel_id', 'kategori_id', 'skor', 'tanggal', 'keterangan'];

        return view('pages/operator/tambah_laporan_nilai', [
            'title'         => 'Tambah/Laporan Nilai Siswa | SMP PGRI',
            'sub_judul'     => 'Data Nilai Siswa',
            'nav_link'      => 'Nilai Siswa',

            'd_nilai'       => $rows,

            // filter GET
            'q'             => $q,
            'tahunajaran'   => $idTA,
            'kategori'      => $kodeKat,
            'mapel'         => $idMapel,
            'kelas'         => $idKelas,

            // ringkasan
            'totalNilai'    => $totalNilai,
            'totalSiswa'    => $totalSiswa,

            // dropdown sources
            'optSiswa'      => $optSiswa,
            'optKelas'      => $optKelas,
            'optTA'         => $optTA,
            'optMapel'      => $optMapel,
            'optKategori'   => $optKategori,

            // guard form
            'allowedFields' => $allowedFields,
        ]);
    }




    public function aksi_tambah_nilai_siswa()
    {
        $m = new \App\Models\NilaiSiswaModel();

        // Normalisasi & ambil nilai input
        $data = [
            'siswa_id'        => (string) $this->request->getPost('siswa_id'),
            'tahun_ajaran_id' => (string) $this->request->getPost('tahun_ajaran_id'),
            'mapel_id'        => (string) $this->request->getPost('mapel_id'),
            'kategori_id'     => (string) $this->request->getPost('kategori_id'),
            'skor'            => (string) $this->request->getPost('skor'),
            'tanggal'         => (string) $this->request->getPost('tanggal'),
            'keterangan'      => (string) $this->request->getPost('keterangan'),
        ];

        // Validasi (Bahasa Indonesia)
        $rules = [
            'siswa_id' => [
                'label'  => 'Siswa',
                'rules'  => 'required|is_natural_no_zero|is_not_unique[tb_siswa.id_siswa]',
                'errors' => [
                    'required'           => '{field} wajib dipilih.',
                    'is_natural_no_zero' => '{field} tidak valid.',
                    'is_not_unique'      => '{field} tidak ditemukan.',
                ],
            ],
            'tahun_ajaran_id' => [
                'label'  => 'Tahun Ajaran',
                'rules'  => 'required|is_natural_no_zero|is_not_unique[tb_tahun_ajaran.id_tahun_ajaran]',
                'errors' => [
                    'required'           => '{field} wajib dipilih.',
                    'is_natural_no_zero' => '{field} tidak valid.',
                    'is_not_unique'      => '{field} tidak ditemukan.',
                ],
            ],
            'mapel_id' => [
                'label'  => 'Mata Pelajaran',
                'rules'  => 'required|is_natural_no_zero|is_not_unique[tb_mapel.id_mapel]',
                'errors' => [
                    'required'           => '{field} wajib dipilih.',
                    'is_natural_no_zero' => '{field} tidak valid.',
                    'is_not_unique'      => '{field} tidak ditemukan.',
                ],
            ],
            'kategori_id' => [
                'label'  => 'Kategori Penilaian',
                'rules'  => 'required|is_natural_no_zero|is_not_unique[tb_kategori_nilai.id_kategori]',
                'errors' => [
                    'required'           => '{field} wajib dipilih.',
                    'is_natural_no_zero' => '{field} tidak valid.',
                    'is_not_unique'      => '{field} tidak ditemukan.',
                ],
            ],
            'skor' => [
                'label'  => 'Skor',
                'rules'  => 'required|decimal|greater_than_equal_to[0]|less_than_equal_to[100]',
                'errors' => [
                    'required'              => '{field} wajib diisi.',
                    'decimal'               => '{field} harus berupa angka/desimal.',
                    'greater_than_equal_to' => '{field} minimal {param}.',
                    'less_than_equal_to'    => '{field} maksimal {param}.',
                ],
            ],
            'tanggal' => [
                'label'  => 'Tanggal',
                'rules'  => 'required|valid_date[Y-m-d]',
                'errors' => [
                    'required'   => '{field} wajib diisi.',
                    'valid_date' => '{field} tidak valid (format: YYYY-MM-DD).',
                ],
            ],
            'keterangan' => [
                'label'  => 'Keterangan',
                'rules'  => 'permit_empty|max_length[200]',
                'errors' => [
                    'max_length' => '{field} maksimal {param} karakter.',
                ],
            ],
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        // Pastikan hanya field yang diizinkan yang tersimpan
        $payload = array_intersect_key($data, array_flip($m->getAllowedFields()));

        // ===== CEK DUPLIKASI: siswa_id + tahun_ajaran_id + mapel_id + kategori_id =====
        $exists = (clone $m)
            ->where('siswa_id',        $payload['siswa_id'])
            ->where('tahun_ajaran_id', $payload['tahun_ajaran_id'])
            ->where('mapel_id',        $payload['mapel_id'])
            ->where('kategori_id',     $payload['kategori_id'])
            ->countAllResults();

        if ($exists > 0) {
            // Ambil label untuk pesan yang informatif
            $db   = \Config\Database::connect();
            $nama = $db->table('tb_siswa')->select('full_name')->where('id_siswa', $payload['siswa_id'])->get()->getRow('full_name');
            $map  = $db->table('tb_mapel')->select('nama')->where('id_mapel', $payload['mapel_id'])->get()->getRow('nama');
            $kat  = $db->table('tb_kategori_nilai')->select('kode')->where('id_kategori', $payload['kategori_id'])->get()->getRow('kode');

            return redirect()->back()->withInput()->with(
                'sweet_error',
                'Duplikat nilai: ' . ($nama ?: 'Siswa') . ' - ' . ($map ?: 'Mapel') . ' - ' . ($kat ?: 'Kategori') . ' sudah ada.'
            );
        }

        try {
            $m->insert($payload);
            return redirect()
                ->to(base_url('operator/laporan/nilai-siswa'))
                ->with('sweet_success', 'Nilai siswa berhasil ditambahkan.');
        } catch (\Throwable $e) {
            // Tangkap kemungkinan duplicate key jika ada unique index di DB
            if (isset($e->errorInfo[1]) && (int)$e->errorInfo[1] === 1062) {
                return redirect()->back()->withInput()->with(
                    'sweet_error',
                    'Duplikat nilai: kombinasi siswa/TA/mapel/kategori sudah ada.'
                );
            }
            return redirect()->back()->withInput()->with('errors', ['db' => $e->getMessage()]);
        }
    }
    public function page_edit_nilai_siswa($idNilai = null)
    {
        $req = $this->request;

        // ===== Filter GET (untuk konteks kembali) =====
        $q       = trim((string)($req->getGet('q') ?? ''));            // cari nama/NISN
        $idTA    = trim((string)($req->getGet('tahunajaran') ?? ''));  // id_tahun_ajaran (opsional)
        $kodeKat = trim((string)($req->getGet('kategori') ?? ''));     // opsional: UTS/UAS
        $idMapel = trim((string)($req->getGet('mapel') ?? ''));        // opsional: id_mapel

        // ===== Validasi parameter utama =====
        if ($idNilai === null || !ctype_digit((string)$idNilai)) {
            $redirectUrl = base_url('operator/laporan/nilai-siswa') . '?' . http_build_query([
                'q'           => $q,
                'tahunajaran' => $idTA,
                'kategori'    => $kodeKat,
                'mapel'       => $idMapel,
            ]);
            return redirect()->to($redirectUrl)->with('sweet_error', 'Parameter nilai tidak valid.');
        }

        $nilaiModel = new \App\Models\NilaiSiswaModel();

        // ===== Ambil 1 data nilai (join alias untuk tampilan) =====
        $row = $nilaiModel->builder()->from('tb_nilai_siswa ns')
            ->select("
            ns.id_nilai, ns.siswa_id, ns.tahun_ajaran_id, ns.mapel_id, ns.kategori_id, ns.skor, ns.tanggal, ns.keterangan,

            s.nisn      AS siswa_nisn,
            s.full_name AS siswa_nama,
            s.gender    AS siswa_gender,

            ta.tahun    AS ta_tahun,
            ta.semester AS ta_semester,

            m.nama      AS mapel_nama,

            k.kode      AS kategori_kode,
            k.nama      AS kategori_nama
        ")
            ->join('tb_siswa s', 's.id_siswa = ns.siswa_id', 'left')
            ->join('tb_tahun_ajaran ta', 'ta.id_tahun_ajaran = ns.tahun_ajaran_id', 'left')
            ->join('tb_mapel m', 'm.id_mapel = ns.mapel_id', 'left')
            ->join('tb_kategori_nilai k', 'k.id_kategori = ns.kategori_id', 'left')
            ->where('ns.id_nilai', (int)$idNilai)
            ->get()->getRowArray();

        if (! $row) {
            $redirectUrl = base_url('operator/laporan/nilai-siswa') . '?' . http_build_query([
                'q'           => $q,
                'tahunajaran' => $idTA,
                'kategori'    => $kodeKat,
                'mapel'       => $idMapel,
            ]);
            return redirect()->to($redirectUrl)->with('sweet_error', 'Data nilai tidak ditemukan.');
        }

        // ====== DROPDOWN (sama seperti page_tambah...) ======
        // Siswa
        $siswaModel = new \App\Models\SiswaModel();
        $siswaQ = $siswaModel->select('id_siswa, nisn, full_name')->orderBy('full_name', 'ASC');
        if ($q !== '') {
            $siswaQ->groupStart()->like('full_name', $q)->orLike('nisn', $q)->groupEnd();
        }
        $optSiswa = $siswaQ->findAll(500);

        // Tahun Ajaran — tampilkan dan tandai yang aktif
        $taModel = new \App\Models\TahunAjaranModel();
        $optTA   = $taModel->select('id_tahun_ajaran, tahun, semester, is_active')
            ->orderBy('is_active', 'DESC')   // aktif di atas
            ->orderBy('tahun', 'DESC')
            ->orderBy('semester', 'ASC')
            ->findAll(200);
        // === Jika ingin hanya TA aktif, ganti blok di atas dengan:
        // $optTA = $taModel->select('id_tahun_ajaran, tahun, semester, is_active')
        //     ->where('is_active', 1)
        //     ->orderBy('tahun', 'DESC')->orderBy('semester', 'ASC')
        //     ->findAll(200);

        // Mapel
        $mapelModel = new \App\Models\ModelMatPel();
        $optMapel   = $mapelModel->select('id_mapel, nama')
            ->orderBy('nama', 'ASC')->findAll(300);

        // Kategori Nilai
        $katModel    = new \App\Models\KategoriNilai();
        $optKategori = $katModel->select('id_kategori, kode, nama')
            ->orderBy('nama', 'ASC')->findAll(100);

        // allowedFields (guard)
        $allowedFields = method_exists($nilaiModel, 'getAllowedFields')
            ? $nilaiModel->getAllowedFields()
            : ['siswa_id', 'tahun_ajaran_id', 'mapel_id', 'kategori_id', 'skor', 'tanggal', 'keterangan'];

        // ===== URL kembali (bawa filter) agar UX enak =====
        $backUrl = base_url('operator/laporan/nilai-siswa') . '?' . http_build_query([
            'q'           => $q,
            'tahunajaran' => $idTA,
            'kategori'    => $kodeKat,
            'mapel'       => $idMapel,
        ]);

        return view('pages/operator/edit_laporan_nilai', [
            'title'         => 'Edit Nilai Siswa | SMP PGRI',
            'sub_judul'     => 'Edit Nilai',
            'nav_link'      => 'Nilai Siswa',

            // data utama
            'row'           => $row,
            'id_nilai'      => (int)$idNilai,

            // filter GET (konteks)
            'q'             => $q,
            'tahunajaran'   => $idTA,
            'kategori'      => $kodeKat,
            'mapel'         => $idMapel,
            'backUrl'       => $backUrl,

            // dropdown sources
            'optSiswa'      => $optSiswa,
            'optTA'         => $optTA,       // sudah ada is_active
            'optMapel'      => $optMapel,
            'optKategori'   => $optKategori,

            // guard form
            'allowedFields' => $allowedFields,
        ]);
    }

    public function aksi_edit_nilai_siswa($idNilai = null)
    {
        // ID dari route wajib numerik
        if ($idNilai === null || !ctype_digit((string)$idNilai)) {
            return redirect()->to(base_url('operator/laporan/nilai-siswa'))
                ->with('sweet_error', 'Parameter nilai tidak valid.');
        }
        $idNilai = (int) $idNilai;

        $m   = new \App\Models\NilaiSiswaModel();
        $req = $this->request;

        // Pastikan data ada
        $current = $m->find($idNilai);
        if (! $current) {
            return redirect()->to(base_url('operator/laporan/nilai-siswa'))
                ->with('sweet_error', 'Data nilai tidak ditemukan.');
        }

        // ===== (OPSIONAL) Deteksi manipulasi hidden id_nilai =====
        $postedId = trim((string) ($req->getPost('id_nilai') ?? ''));
        if ($postedId !== '' && ctype_digit($postedId) && (int)$postedId !== $idNilai) {
            return redirect()->back()->withInput()->with(
                'sweet_error',
                'Manipulasi parameter terdeteksi: ID tidak sesuai.'
            );
        }

        // ===== Ambil filter GET untuk redirect balik =====
        $q         = trim((string)($req->getGet('q') ?? ''));
        $idTAGet   = trim((string)($req->getGet('tahunajaran') ?? ''));
        $kodeKat   = trim((string)($req->getGet('kategori') ?? ''));
        $idMapelGt = trim((string)($req->getGet('mapel') ?? ''));
        $redirectUrl = base_url('operator/laporan/nilai-siswa') . '?' . http_build_query([
            'q'           => $q,
            'tahunajaran' => $idTAGet,
            'kategori'    => $kodeKat,
            'mapel'       => $idMapelGt,
        ]);

        // ===== Input (rapikan tipe) =====
        $data = [
            'siswa_id'        => trim((string) $req->getPost('siswa_id')),
            'tahun_ajaran_id' => trim((string) $req->getPost('tahun_ajaran_id')),
            'mapel_id'        => trim((string) $req->getPost('mapel_id')),
            'kategori_id'     => trim((string) $req->getPost('kategori_id')),
            'skor'            => trim((string) $req->getPost('skor')),
            'tanggal'         => trim((string) $req->getPost('tanggal')),
            'keterangan'      => trim((string) $req->getPost('keterangan')),
        ];

        // ===== Ambil daftar Tahun Ajaran AKTIF untuk validasi =====
        $db = \Config\Database::connect();
        $activeTA = $db->table('tb_tahun_ajaran')
            ->select('id_tahun_ajaran')
            ->where('is_active', 1)
            ->get()->getResultArray();
        $activeTAIds = array_map('strval', array_column($activeTA, 'id_tahun_ajaran'));
        $taInListRule = $activeTAIds ? 'in_list[' . implode(',', $activeTAIds) . ']' : ''; // jika tidak ada TA aktif, rule ini kosong

        // ===== Validasi =====
        $rules = [
            'siswa_id' => [
                'label'  => 'Siswa',
                'rules'  => 'required|is_natural_no_zero|is_not_unique[tb_siswa.id_siswa]',
                'errors' => [
                    'required'           => '{field} wajib dipilih.',
                    'is_natural_no_zero' => '{field} tidak valid.',
                    'is_not_unique'      => '{field} tidak ditemukan.',
                ],
            ],
            'tahun_ajaran_id' => [
                'label'  => 'Tahun Ajaran',
                // wajib ada di tabel + (jika ada) wajib termasuk TA aktif
                'rules'  => 'required|is_natural_no_zero|is_not_unique[tb_tahun_ajaran.id_tahun_ajaran]' . ($taInListRule ? ('|' . $taInListRule) : ''),
                'errors' => [
                    'required'           => '{field} wajib dipilih.',
                    'is_natural_no_zero' => '{field} tidak valid.',
                    'is_not_unique'      => '{field} tidak ditemukan.',
                    'in_list'            => '{field} harus Tahun Ajaran yang aktif.',
                ],
            ],
            'mapel_id' => [
                'label'  => 'Mata Pelajaran',
                'rules'  => 'required|is_natural_no_zero|is_not_unique[tb_mapel.id_mapel]',
                'errors' => [
                    'required'           => '{field} wajib dipilih.',
                    'is_natural_no_zero' => '{field} tidak valid.',
                    'is_not_unique'      => '{field} tidak ditemukan.',
                ],
            ],
            'kategori_id' => [
                'label'  => 'Kategori Penilaian',
                'rules'  => 'required|is_natural_no_zero|is_not_unique[tb_kategori_nilai.id_kategori]',
                'errors' => [
                    'required'           => '{field} wajib dipilih.',
                    'is_natural_no_zero' => '{field} tidak valid.',
                    'is_not_unique'      => '{field} tidak ditemukan.',
                ],
            ],
            'skor' => [
                'label'  => 'Skor',
                'rules'  => 'required|decimal|greater_than_equal_to[0]|less_than_equal_to[100]',
                'errors' => [
                    'required'              => '{field} wajib diisi.',
                    'decimal'               => '{field} harus berupa angka/desimal.',
                    'greater_than_equal_to' => '{field} minimal {param}.',
                    'less_than_equal_to'    => '{field} maksimal {param}.',
                ],
            ],
            'tanggal' => [
                'label'  => 'Tanggal',
                'rules'  => 'required|valid_date[Y-m-d]',
                'errors' => [
                    'required'   => '{field} wajib diisi.',
                    'valid_date' => '{field} tidak valid (format: YYYY-MM-DD).',
                ],
            ],
            'keterangan' => [
                'label'  => 'Keterangan',
                'rules'  => 'permit_empty|max_length[200]',
                'errors' => [
                    'max_length' => '{field} maksimal {param} karakter.',
                ],
            ],
        ];

        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        // Whitelist fields + pastikan tidak ada id_nilai
        $payload = array_intersect_key($data, array_flip($m->getAllowedFields()));
        unset($payload['id_nilai']);

        // (opsional) normalisasi tipe numerik
        $payload['siswa_id']        = (int)$payload['siswa_id'];
        $payload['tahun_ajaran_id'] = (int)$payload['tahun_ajaran_id'];
        $payload['mapel_id']        = (int)$payload['mapel_id'];
        $payload['kategori_id']     = (int)$payload['kategori_id'];

        // ===== Cegah duplikasi kombinasi kunci (kecuali record ini) =====
        $exists = (clone $m)
            ->where('siswa_id',        $payload['siswa_id'])
            ->where('tahun_ajaran_id', $payload['tahun_ajaran_id'])
            ->where('mapel_id',        $payload['mapel_id'])
            ->where('kategori_id',     $payload['kategori_id'])
            ->where('id_nilai !=',     $idNilai)
            ->countAllResults();

        if ($exists > 0) {
            $nama = $db->table('tb_siswa')->select('full_name')->where('id_siswa', $payload['siswa_id'])->get()->getRow('full_name');
            $map  = $db->table('tb_mapel')->select('nama')->where('id_mapel', $payload['mapel_id'])->get()->getRow('nama');
            $kat  = $db->table('tb_kategori_nilai')->select('kode')->where('id_kategori', $payload['kategori_id'])->get()->getRow('kode');

            return redirect()->back()->withInput()->with(
                'sweet_error',
                'Duplikat nilai: ' . ($nama ?: 'Siswa') . ' - ' . ($map ?: 'Mapel') . ' - ' . ($kat ?: 'Kategori') . ' sudah ada.'
            );
        }

        try {
            $m->update($idNilai, $payload); // gunakan ID dari route, bukan dari POST
            return redirect()->to($redirectUrl)->with('sweet_success', 'Nilai siswa berhasil diperbarui.');
        } catch (\Throwable $e) {
            if (isset($e->errorInfo[1]) && (int)$e->errorInfo[1] === 1062) {
                return redirect()->back()->withInput()->with(
                    'sweet_error',
                    'Duplikat nilai: kombinasi siswa/TA/mapel/kategori sudah ada.'
                );
            }
            return redirect()->back()->withInput()->with('errors', ['db' => $e->getMessage()]);
        }
    }




    public function aksi_delete_nilai_siswa($idOrNisn = null)
    {
        $req = $this->request;

        // ---- Ambil filter untuk dibawa saat redirect ----
        $q           = trim((string)($req->getGet('q') ?? ''));
        $idTA        = trim((string)($req->getGet('tahunajaran') ?? '')); // id_tahun_ajaran (opsional)
        $kodeKat     = trim((string)($req->getGet('kategori') ?? ''));   // kode kategori: UTS/UAS (opsional)
        $idMapel     = trim((string)($req->getGet('mapel') ?? ''));      // id_mapel (opsional)

        $redirectUrl = base_url('operator/laporan/nilai-siswa') . '?' . http_build_query([
            'q'           => $q,
            'tahunajaran' => $idTA,
            'kategori'    => $kodeKat,
            'mapel'       => $idMapel,
        ]);

        if ($idOrNisn === null || $idOrNisn === '') {
            return redirect()->to($redirectUrl)->with('sweet_error', 'Parameter penghapusan tidak valid.');
        }

        $db = \Config\Database::connect();
        $mNilai = new \App\Models\NilaiSiswaModel();

        try {
            // ------------------------------
            // MODE 1: id_nilai (numerik)
            // ------------------------------
            if (ctype_digit((string)$idOrNisn)) {
                $idNilai = (int)$idOrNisn;

                // Pastikan ada datanya
                $exist = $mNilai->where('id_nilai', $idNilai)->first();
                if (! $exist) {
                    return redirect()->to($redirectUrl)->with('sweet_error', 'Data nilai tidak ditemukan atau sudah dihapus.');
                }

                $mNilai->where('id_nilai', $idNilai)->delete();
                $affected = $db->affectedRows();

                if ($affected > 0) {
                    return redirect()->to($redirectUrl)->with('sweet_success', '1 data nilai berhasil dihapus.');
                }
                return redirect()->to($redirectUrl)->with('sweet_error', 'Gagal menghapus data nilai.');
            }

            // ---------------------------------
            // MODE 2: NISN (string) + filter
            // ---------------------------------
            $nisn = trim((string)$idOrNisn);
            if ($nisn === '') {
                return redirect()->to($redirectUrl)->with('sweet_error', 'NISN tidak valid.');
            }

            // Ambil id_siswa dari NISN
            $siswaIds = $db->table('tb_siswa')->select('id_siswa')->where('nisn', $nisn)->get()->getResultArray();
            if (empty($siswaIds)) {
                return redirect()->to($redirectUrl)->with('sweet_error', 'Siswa dengan NISN tersebut tidak ditemukan.');
            }
            $siswaIds = array_map(fn($r) => (int)$r['id_siswa'], $siswaIds);

            // Opsional: map kode kategori (UTS/UAS) -> id_kategori
            $kategoriId = null;
            if ($kodeKat !== '') {
                $katRow = $db->table('tb_kategori_nilai')->select('id_kategori')->where('kode', strtoupper($kodeKat))->get()->getRowArray();
                if (! $katRow) {
                    return redirect()->to($redirectUrl)->with('sweet_error', 'Kategori penilaian tidak dikenali.');
                }
                $kategoriId = (int)$katRow['id_kategori'];
            }

            // Build where delete
            $builder = $db->table('tb_nilai_siswa');

            // Wajib: siswa_id ∈ (hasil dari NISN)
            $builder->whereIn('siswa_id', $siswaIds);

            // Opsional: filter tahun ajaran
            if ($idTA !== '' && ctype_digit($idTA)) {
                $builder->where('tahun_ajaran_id', (int)$idTA);
            }

            // Opsional: filter kategori (pakai id_kategori hasil mapping)
            if ($kategoriId !== null) {
                $builder->where('kategori_id', $kategoriId);
            }

            // Opsional: filter mapel
            if ($idMapel !== '' && ctype_digit($idMapel)) {
                $builder->where('mapel_id', (int)$idMapel);
            }

            // Eksekusi hapus
            $builder->delete();
            $affected = $db->affectedRows();

            if ($affected > 0) {
                return redirect()->to($redirectUrl)->with('sweet_success', $affected . ' data nilai berhasil dihapus.');
            }
            return redirect()->to($redirectUrl)->with('sweet_error', 'Tidak ada data yang cocok untuk dihapus.');
        } catch (\Throwable $e) {
            return redirect()->to($redirectUrl)->with('sweet_error', 'Terjadi kesalahan: ' . $e->getMessage());
        }
    }



    // kategori
    public function page_tambah_kategori()
    {
        $req   = $this->request;

        // ==== GET filters ====
        $q     = trim((string)($req->getGet('q') ?? ''));              // cari kode/nama
        $wajib = trim((string)($req->getGet('wajib') ?? ''));          // '' | '0' | '1'
        $bmin  = trim((string)($req->getGet('bmin') ?? ''));           // bobot min
        $bmax  = trim((string)($req->getGet('bmax') ?? ''));           // bobot max
        $sort  = strtolower((string)($req->getGet('sort') ?? 'kode')); // kode|nama|bobot|created_at
        $dir   = strtolower((string)($req->getGet('dir')  ?? 'asc'));  // asc|desc

        // Normalisasi sort & dir
        $allowedSorts = ['kode', 'nama', 'bobot', 'created_at'];
        if (!in_array($sort, $allowedSorts, true)) $sort = 'kode';
        $dir = $dir === 'desc' ? 'DESC' : 'ASC';

        $katModel = new \App\Models\KategoriNilai();

        // Penting: JANGAN tambah ->from() lagi agar tidak double FROM (duplikasi baris)
        $builder = $katModel->builder()
            ->select('id_kategori, kode, nama, bobot, is_wajib, created_at, updated_at');

        // Filter q: kode/nama
        if ($q !== '') {
            $builder->groupStart()
                ->like('kode', $q)
                ->orLike('nama', $q)
                ->groupEnd();
        }

        // Filter wajib
        if ($wajib === '0' || $wajib === '1') {
            $builder->where('is_wajib', (int)$wajib);
        }

        // Filter bobot min/max
        if ($bmin !== '' && is_numeric($bmin)) $builder->where('bobot >=', (float)$bmin);
        if ($bmax !== '' && is_numeric($bmax)) $builder->where('bobot <=', (float)$bmax);

        // Urutkan
        $builder->orderBy($sort, $dir);
        if ($sort !== 'kode') $builder->orderBy('kode', 'ASC'); // stabil

        $rows = $builder->get()->getResultArray();

        // Ringkasan
        $totalKategori = count($rows);
        $totalWajib = 0;
        foreach ($rows as $r) {
            if ((int)($r['is_wajib'] ?? 0) === 1) $totalWajib++;
        }

        // allowedFields → guard form
        $allowedFields = method_exists($katModel, 'getAllowedFields')
            ? $katModel->getAllowedFields()
            : ['kode', 'nama', 'bobot', 'is_wajib'];

        return view('pages/operator/data-kategori', [
            'title'         => 'Kategori Penilaian | SMP PGRI',
            'sub_judul'     => 'Kategori Penilaian',
            'nav_link'      => 'Kategori Nilai',

            // data
            'd_kategori'    => $rows,

            // sticky filters
            'q'             => $q,
            'wajib'         => $wajib,
            'bmin'          => $bmin,
            'bmax'          => $bmax,
            'sort'          => $sort,
            'dir'           => strtolower($dir),

            // ringkasan
            'totalKategori' => $totalKategori,
            'totalWajib'    => $totalWajib,

            // guard form
            'allowedFields' => $allowedFields,
        ]);
    }


    public function aksi_tambah_kategori()
    {
        $katModel = new KategoriNilai();

        // normalisasi is_wajib (hidden 0 + checkbox 1)
        $isWajib = $this->request->getPost('is_wajib') === '1' ? 1 : 0;

        $data = [
            'kode'     => trim((string)$this->request->getPost('kode')),
            'nama'     => trim((string)$this->request->getPost('nama')),
            'bobot'    => (string)$this->request->getPost('bobot'), // validasi di rules
            'is_wajib' => $isWajib,
        ];

        $rules = [
            'kode' => [
                'label'  => 'Kode',
                'rules'  => 'required|alpha_numeric_punct|min_length[1]|max_length[20]|is_unique[tb_kategori_nilai.kode]',
                'errors' => [
                    'required'             => '{field} wajib diisi.',
                    'alpha_numeric_punct'  => '{field} hanya boleh berisi huruf, angka, spasi, dan tanda baca umum.',
                    'min_length'           => '{field} minimal {param} karakter.',
                    'max_length'           => '{field} maksimal {param} karakter.',
                    'is_unique'            => '{field} sudah digunakan. Gunakan kode lain.',
                ],
            ],
            'nama' => [
                'label'  => 'Nama',
                'rules'  => 'required|min_length[2]|max_length[100]',
                'errors' => [
                    'required'   => '{field} wajib diisi.',
                    'min_length' => '{field} minimal {param} karakter.',
                    'max_length' => '{field} maksimal {param} karakter.',
                ],
            ],
            'bobot' => [
                'label'  => 'Bobot',
                'rules'  => 'required|decimal|greater_than_equal_to[0]|less_than_equal_to[100]',
                'errors' => [
                    'required'                 => '{field} wajib diisi.',
                    'decimal'                  => '{field} harus berupa angka desimal yang valid.',
                    'greater_than_equal_to'    => '{field} minimal {param}.',
                    'less_than_equal_to'       => '{field} maksimal {param}.',
                ],
            ],
            'is_wajib' => [
                'label'  => 'Status Wajib',
                'rules'  => 'permit_empty|in_list[0,1]',
                'errors' => [
                    'in_list' => '{field} hanya boleh bernilai 0 (Opsional) atau 1 (Wajib).',
                ],
            ],
        ];


        if (! $this->validate($rules)) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            $katModel->insert($data);
            return redirect()
                ->to(base_url('operator/kategori/tambah'))
                ->with('sweet_success', 'Kategori berhasil ditambahkan.');
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('errors', ['db' => $e->getMessage()]);
        }
    }

    /**
     * DELETE
     * GET: operator/kategori/delete/{id}
     */

    public function aksi_delete($id = null)
    {
        $katModel = new KategoriNilai();
        $id = (int)$id;

        if (!$katModel->find($id)) {
            return redirect()->to(base_url('operator/kategori/tambah'))->with('errors', ['notfound' => 'Data tidak ditemukan.']);
        }

        try {
            $katModel->delete($id);
            return redirect()
                ->to(base_url('operator/kategori/tambah'))
                ->with('sweet_success', 'Kategori berhasil dihapus.');
        } catch (\Throwable $e) {
            return redirect()
                ->to(base_url('operator/kategori/tambah'))
                ->with('sweet_errors', ['db' => $e->getMessage()]);
        }
    }
}
