<?php

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.use_only_cookies', '1');

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: geolocation=(self), microphone=(), camera=()');


/*
|--------------------------------------------------------------------------
| LOGIN + BUAT AKUN - 1 FILE
|--------------------------------------------------------------------------
| Pengunjung bisa daftar akun menggunakan Gmail + username.
| Password yang dibuat adalah password akun website, bukan password Gmail.
| Data akun disimpan ke file users.json dengan password_hash().
*/

$privateDir = __DIR__ . '/_private';
$usersFile = $privateDir . '/users.json';
$feedbackFile = $privateDir . '/feedback.json';
$loginLogFile = $privateDir . '/login_log.json';
$dataDir = __DIR__ . '/data';
$desaRealtimeFile = $dataDir . '/desa_keden.json';

/*
|--------------------------------------------------------------------------
| KONFIGURASI LINK DAN SUMBER DATA
|--------------------------------------------------------------------------
| Sesuaikan tautan penyimpanan data dengan kebutuhan kelompok.
*/
const DRIVE_DOWNLOAD_URL = 'https://drive.google.com/drive/folders/1hRGLJ0HfssKpht2zdgZtnWpXhEq6GrV-?usp=sharing';
const DRIVE_UPLOAD_URL   = 'https://drive.google.com/drive/folders/1cOD45QeK1JE1FB1Wtjapr31sm0pxr9Lo?usp=sharing';
const DRIVE_GUIDE_URL    = 'https://drive.google.com/drive/folders/1ea4dEJzznpaG5x1KWRdCwSF7FoIJ0XhW?usp=sharing';
const DESA_OFFICIAL_PROFILE_URL = 'https://keden.pedan.klaten.go.id/profil?sub=tentang&child=profil-desa';
const DESA_OFFICIAL_INFOGRAFIS_URL = 'https://keden.pedan.klaten.go.id/profil?sub=infografis';

/*
| Konfigurasi sumber data profil dan infografis.
| Contoh: const DESA_REALTIME_JSON_URL = 'https://script.google.com/macros/s/XXXXX/exec';
| Jika sumber utama tidak digunakan, website memakai file lokal data/desa_keden.json bila ada.
*/
const DESA_REALTIME_JSON_URL = '';

function h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function resolveAssetPath(array $candidates, string $fallback = ''): string {
    foreach ($candidates as $candidate) {
        $candidate = trim((string)$candidate);
        if ($candidate === '') continue;
        $fullPath = __DIR__ . '/' . ltrim($candidate, '/');
        if (is_file($fullPath)) {
            return $candidate;
        }
    }
    if ($fallback !== '') return $fallback;
    return $candidates[0] ?? '';
}

function assetUrl(string $relativePath): string {
    $relativePath = trim($relativePath);
    if ($relativePath === '') return '';
    $fullPath = __DIR__ . '/' . ltrim($relativePath, '/');
    $url = './' . ltrim($relativePath, './');
    if (is_file($fullPath)) {
        return $url . '?v=' . filemtime($fullPath);
    }
    return $url;
}

function ensurePrivateDir(string $dir): void {
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
}

ensurePrivateDir($privateDir);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function csrfInput(): string {
    return '<input type="hidden" name="csrf_token" value="' . h($_SESSION['csrf_token'] ?? '') . '">';
}

function verifyCsrf(?string $token): bool {
    return is_string($token) && hash_equals($_SESSION['csrf_token'] ?? '', $token);
}

ensurePrivateDir($dataDir);

function defaultDesaRealtimeData(): array {
    return [
        'status' => 'fallback',
        'updated_at' => date('c'),
        'profil' => [
            'luas_wilayah_ha' => 133.79,
            'total_penduduk' => 4333,
            'kepala_keluarga' => 1633,
            'laki_laki' => 2129,
            'perempuan' => 2204,
            'tahun_data' => 2025,
            'batas_utara' => 'Desa Sobayan dan Tambakboyo',
            'batas_timur' => 'Desa Jetiswetan',
            'batas_selatan' => 'Desa Sumber, Kecamatan Trucuk',
            'batas_barat' => 'Desa Tambakboyo'
        ],
        'agama' => [
            'Islam' => 3998,
            'Kristen' => 227,
            'Katolik' => 103,
            'Hindu' => 5,
            'Budha' => 0,
            'Konghucu' => 0
        ],
        'catatan' => 'Menggunakan data realtime.'
    ];
}

function mergeDesaRealtimeData(array $data): array {
    $default = defaultDesaRealtimeData();
    $merged = array_replace_recursive($default, $data);

    if (empty($merged['updated_at'])) {
        $merged['updated_at'] = date('c');
    }

    return $merged;
}

function loadDesaRealtimeData(string $file): array {
    if (!file_exists($file)) {
        return defaultDesaRealtimeData();
    }

    $json = file_get_contents($file);
    $data = json_decode($json, true);

    if (!is_array($data)) {
        return defaultDesaRealtimeData();
    }

    $data['status'] = $data['status'] ?? 'local';
    return mergeDesaRealtimeData($data);
}

function saveDesaRealtimeData(string $file, array $data): bool {
    $dir = dirname($file);
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    $payload = mergeDesaRealtimeData($data);
    $payload['status'] = 'local';
    $payload['updated_at'] = date('c');

    return file_put_contents($file, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX) !== false;
}

function parseDecimalInput($value, float $fallback = 0): float {
    $value = trim((string)$value);
    if ($value === '') return $fallback;

    if (str_contains($value, ',')) {
        $value = str_replace('.', '', $value);
        $value = str_replace(',', '.', $value);
    }

    $value = preg_replace('/[^0-9.\-]/', '', $value);
    return is_numeric($value) ? (float)$value : $fallback;
}

function parseIntInput($value, int $fallback = 0): int {
    $value = preg_replace('/[^0-9\-]/', '', (string)$value);
    return is_numeric($value) ? (int)$value : $fallback;
}

function fmtInt($value): string {
    return number_format((int)$value, 0, ',', '.');
}

function fmtDecimalId($value): string {
    $num = (float)$value;
    return number_format($num, 2, ',', '.');
}

function fmtYear($value): string {
    return (string)(int)$value;
}

/* Endpoint ringan untuk data real-time profil/infografis.
   - Untuk produksi, arahkan DESA_REALTIME_JSON_URL ke API/Google Apps Script resmi.
   - Bila sumber utama belum digunakan, website memakai file lokal data/desa_keden.json.
   - Form input di menu Profil menyimpan perubahan ke data/desa_keden.json. */
if (isset($_GET['api']) && $_GET['api'] === 'desa') {
    header('Content-Type: application/json; charset=utf-8');
    $source = trim(DESA_REALTIME_JSON_URL);
    $json = '';

    if ($source !== '') {
        $ctx = stream_context_create([
            'http' => [
                'timeout' => 8,
                'header'  => "User-Agent: SIFORTA-Desa-Keden/1.0\r\n"
            ]
        ]);
        $json = @file_get_contents($source, false, $ctx);
    }

    if ($json) {
        $remoteData = json_decode($json, true);
        if (is_array($remoteData)) {
            $remoteData['status'] = $remoteData['status'] ?? 'remote';
            echo json_encode(mergeDesaRealtimeData($remoteData), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
    }

    echo json_encode(loadDesaRealtimeData($desaRealtimeFile), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}


function defaultUsers(): array {
    return [
        [
            'username'   => 'admin',
            'email'      => 'admin@siforta.local',
            'password'   => password_hash('admin123', PASSWORD_DEFAULT),
            'role'       => 'admin',
            'created_at' => date('c')
        ],
        [
            'username'   => 'instansi',
            'email'      => 'instansi@siforta.local',
            'password'   => password_hash('instansi123', PASSWORD_DEFAULT),
            'role'       => 'instansi',
            'created_at' => date('c')
        ],
        [
            'username'   => 'mahasiswa',
            'email'      => 'mahasiswa@gmail.com',
            'password'   => password_hash('mahasiswa123', PASSWORD_DEFAULT),
            'role'       => 'mahasiswa',
            'created_at' => date('c')
        ],
        [
            'username'   => 'masyarakat',
            'email'      => 'masyarakat@gmail.com',
            'password'   => password_hash('masyarakat123', PASSWORD_DEFAULT),
            'role'       => 'masyarakat',
            'created_at' => date('c')
        ]
    ];
}

function loadUsers(string $usersFile): array {
    if (!file_exists($usersFile)) {
        file_put_contents($usersFile, json_encode(defaultUsers(), JSON_PRETTY_PRINT));
    }

    $json = file_get_contents($usersFile);
    $users = json_decode($json, true);

    if (!is_array($users)) {
        return defaultUsers();
    }

    return $users;
}

function saveUsers(string $usersFile, array $users): bool {
    return file_put_contents($usersFile, json_encode($users, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) !== false;
}

function findUserByLogin(array $users, string $login): ?array {
    $login = strtolower(trim($login));

    foreach ($users as $user) {
        $username = strtolower($user['username'] ?? '');
        $email    = strtolower($user['email'] ?? '');

        if ($login === $username || $login === $email) {
            return $user;
        }
    }

    return null;
}

function findUserForLogin(array $users, string $login, string $password): ?array {
    $login = strtolower(trim($login));

    foreach ($users as $user) {
        $username = strtolower($user['username'] ?? '');
        $email    = strtolower($user['email'] ?? '');
        $hash     = (string)($user['password'] ?? '');

        if (($login === $username || $login === $email) && password_verify($password, $hash)) {
            return $user;
        }
    }

    return null;
}

function usernameExists(array $users, string $username): bool {
    $username = strtolower(trim($username));

    foreach ($users as $user) {
        if (strtolower($user['username'] ?? '') === $username) {
            return true;
        }
    }

    return false;
}

function emailExists(array $users, string $email): bool {
    $email = strtolower(trim($email));

    foreach ($users as $user) {
        if (strtolower($user['email'] ?? '') === $email) {
            return true;
        }
    }

    return false;
}

function normalizeRole(?string $role): string {
    $role = strtolower(trim((string)$role));

    // Kompatibilitas: bila file users.json lama masih menyimpan role "pejabat",
    // sistem otomatis membacanya sebagai "instansi" sesuai revisi terbaru.
    if ($role === 'pejabat') {
        return 'instansi';
    }

    $allowed = ['masyarakat', 'mahasiswa', 'instansi', 'admin'];
    return in_array($role, $allowed, true) ? $role : 'masyarakat';
}

function inferRoleFromUsername(string $username): string {
    $username = strtolower(trim($username));
    if ($username === 'admin') return 'admin';
    if ($username === 'instansi' || $username === 'pejabat') return 'instansi';
    if ($username === 'mahasiswa') return 'mahasiswa';
    return 'masyarakat';
}

function roleLabel(string $role): string {
    $labels = [
        'masyarakat' => 'Masyarakat Umum',
        'mahasiswa'  => 'Mahasiswa / Peneliti',
        'instansi'    => 'Instansi',
        'admin'      => 'Admin'
    ];
    return $labels[$role] ?? 'Masyarakat Umum';
}

function canViewPopupByRole(string $role): bool {
    return in_array($role, ['masyarakat', 'mahasiswa', 'instansi', 'admin'], true);
}

function canDownloadByRole(string $role): bool {
    return in_array($role, ['mahasiswa', 'instansi', 'admin'], true);
}

function canAddDataByRole(string $role): bool {
    return in_array($role, ['instansi', 'admin'], true);
}

function canDevelopByRole(string $role): bool {
    return $role === 'admin';
}

function loadJsonArray(string $file): array {
    if (!file_exists($file)) return [];
    $json = file_get_contents($file);
    $data = json_decode($json, true);
    return is_array($data) ? $data : [];
}

function saveJsonArray(string $file, array $data): bool {
    return file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX) !== false;
}

function logLoginEvent(string $file, string $username, string $role, string $status): void {
    $items = loadJsonArray($file);
    $items[] = [
        'username' => mb_substr($username, 0, 80),
        'role' => normalizeRole($role),
        'status' => mb_substr($status, 0, 40),
        'ip_hash' => hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown'),
        'user_agent_hash' => hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'),
        'created_at' => date('c')
    ];

    if (count($items) > 500) {
        $items = array_slice($items, -500);
    }

    saveJsonArray($file, $items);
}

$users = loadUsers($usersFile);

$loginError    = '';
$registerError = '';
$feedbackStatus = '';
$feedbackError  = '';
$authMode      = 'login';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verifyCsrf($_POST['csrf_token'] ?? null)) {
    $loginError = 'Sesi keamanan berakhir. Silakan muat ulang halaman lalu coba lagi.';
    $registerError = '';
    $_POST = [];
}

if (isset($_GET['logout'])) {
    unset($_SESSION['siforta_logged_in'], $_SESSION['siforta_username'], $_SESSION['siforta_email'], $_SESSION['siforta_role']);
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guest_submit'])) {
    $_SESSION['siforta_logged_in'] = true;
    $_SESSION['siforta_username']  = 'Tamu';
    $_SESSION['siforta_email']     = '';
    $_SESSION['siforta_role']      = 'masyarakat';
    $_SESSION['siforta_welcome_voice'] = true;
    logLoginEvent($loginLogFile, 'Tamu', 'masyarakat', 'guest_login');

    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '#sec-peta');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_submit'])) {
    $loginId  = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $user = findUserForLogin($users, $loginId, $password);

    if ($user) {
        $_SESSION['siforta_logged_in'] = true;
        $_SESSION['siforta_username']  = $user['username'];
        $_SESSION['siforta_email']     = $user['email'] ?? '';
        $_SESSION['siforta_role']      = normalizeRole($user['role'] ?? inferRoleFromUsername($user['username'] ?? ''));
        $_SESSION['siforta_welcome_voice'] = true;
        logLoginEvent($loginLogFile, (string)$user['username'], $_SESSION['siforta_role'], 'success');

        header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '#sec-peta');
        exit;
    } else {
        logLoginEvent($loginLogFile, $loginId !== '' ? $loginId : 'unknown', 'masyarakat', 'failed');
        $loginError = 'Username/Gmail atau password salah. Silakan coba lagi.';
        $authMode = 'login';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register_submit'])) {
    $authMode = 'register';

    $email           = strtolower(trim($_POST['register_email'] ?? ''));
    $username        = trim($_POST['register_username'] ?? '');
    $password        = $_POST['register_password'] ?? '';
    $passwordConfirm = $_POST['register_password_confirm'] ?? '';
    $registerRole    = normalizeRole($_POST['register_role'] ?? 'mahasiswa');
    if (!in_array($registerRole, ['mahasiswa', 'instansi', 'admin'], true)) {
        $registerRole = 'mahasiswa';
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/@gmail\.com$/i', $email)) {
        $registerError = 'Gunakan alamat Gmail yang valid, contoh: nama@gmail.com.';
    } elseif (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username)) {
        $registerError = 'Username harus 3-30 karakter dan hanya boleh berisi huruf, angka, atau underscore.';
    } elseif (strlen($password) < 6) {
        $registerError = 'Password website minimal 6 karakter.';
    } elseif ($password !== $passwordConfirm) {
        $registerError = 'Konfirmasi password belum sama.';
    } elseif (usernameExists($users, $username)) {
        $registerError = 'Username ini sudah dipakai. Silakan pilih username lain.';
    } else {
        $newUser = [
            'username'   => $username,
            'email'      => $email,
            'password'   => password_hash($password, PASSWORD_DEFAULT),
            'role'       => $registerRole,
            'created_at' => date('c')
        ];

        $users[] = $newUser;

        if (saveUsers($usersFile, $users)) {
            $_SESSION['siforta_logged_in'] = true;
            $_SESSION['siforta_username']  = $username;
            $_SESSION['siforta_email']     = $email;
            $_SESSION['siforta_role']      = $registerRole;
            $_SESSION['siforta_welcome_voice'] = true;
            logLoginEvent($loginLogFile, $username, $registerRole, 'register_success');

            header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '#sec-peta');
            exit;
        } else {
            $registerError = 'Akun gagal disimpan. Pastikan folder project bisa ditulis oleh server.';
        }
    }
}

$isLoggedIn = isset($_SESSION['siforta_logged_in']) && $_SESSION['siforta_logged_in'] === true;
$usernameLogin = $_SESSION['siforta_username'] ?? '';
$currentRole = $isLoggedIn ? normalizeRole($_SESSION['siforta_role'] ?? inferRoleFromUsername($usernameLogin)) : 'masyarakat';
$currentRoleLabel = roleLabel($currentRole);
$canViewPopup  = true; // popup dibuka untuk semua pengunjung termasuk masyarakat umum / tamu
$canDownload   = $isLoggedIn && canDownloadByRole($currentRole);
$canAddData    = $isLoggedIn && canAddDataByRole($currentRole);
$canDevelop    = $isLoggedIn && canDevelopByRole($currentRole);
$shouldPlayWelcomeVoice = !empty($_SESSION['siforta_welcome_voice']);
unset($_SESSION['siforta_welcome_voice']);

$realtimeStatusMsg = $_SESSION['realtime_flash_success'] ?? '';
$realtimeErrorMsg  = $_SESSION['realtime_flash_error'] ?? '';
unset($_SESSION['realtime_flash_success'], $_SESSION['realtime_flash_error']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['realtime_update_submit'])) {
    if (!$canAddData) {
        $_SESSION['realtime_flash_error'] = 'Data real-time hanya dapat disimpan oleh akun Instansi atau Admin.';
        header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '#sec-profil');
        exit;
    }

    $currentRealtime = loadDesaRealtimeData($desaRealtimeFile);
    $profilCurrent = $currentRealtime['profil'] ?? [];
    $agamaCurrent = $currentRealtime['agama'] ?? [];

    $newRealtime = [
        'status' => 'local',
        'updated_at' => date('c'),
        'profil' => [
            'luas_wilayah_ha' => parseDecimalInput($_POST['rt_luas_wilayah_ha'] ?? '', (float)($profilCurrent['luas_wilayah_ha'] ?? 133.79)),
            'total_penduduk' => parseIntInput($_POST['rt_total_penduduk'] ?? '', (int)($profilCurrent['total_penduduk'] ?? 4333)),
            'kepala_keluarga' => parseIntInput($_POST['rt_kepala_keluarga'] ?? '', (int)($profilCurrent['kepala_keluarga'] ?? 1633)),
            'laki_laki' => parseIntInput($_POST['rt_laki_laki'] ?? '', (int)($profilCurrent['laki_laki'] ?? 2129)),
            'perempuan' => parseIntInput($_POST['rt_perempuan'] ?? '', (int)($profilCurrent['perempuan'] ?? 2204)),
            'tahun_data' => parseIntInput($_POST['rt_tahun_data'] ?? '', (int)($profilCurrent['tahun_data'] ?? 2025)),
            'batas_utara' => trim($_POST['rt_batas_utara'] ?? ($profilCurrent['batas_utara'] ?? 'Desa Sobayan dan Tambakboyo')),
            'batas_timur' => trim($_POST['rt_batas_timur'] ?? ($profilCurrent['batas_timur'] ?? 'Desa Jetiswetan')),
            'batas_selatan' => trim($_POST['rt_batas_selatan'] ?? ($profilCurrent['batas_selatan'] ?? 'Desa Sumber, Kecamatan Trucuk')),
            'batas_barat' => trim($_POST['rt_batas_barat'] ?? ($profilCurrent['batas_barat'] ?? 'Desa Tambakboyo'))
        ],
        'agama' => [
            'Islam' => parseIntInput($_POST['rt_agama_islam'] ?? '', (int)($agamaCurrent['Islam'] ?? 3998)),
            'Kristen' => parseIntInput($_POST['rt_agama_kristen'] ?? '', (int)($agamaCurrent['Kristen'] ?? 227)),
            'Katolik' => parseIntInput($_POST['rt_agama_katolik'] ?? '', (int)($agamaCurrent['Katolik'] ?? 103)),
            'Hindu' => parseIntInput($_POST['rt_agama_hindu'] ?? '', (int)($agamaCurrent['Hindu'] ?? 5)),
            'Budha' => parseIntInput($_POST['rt_agama_budha'] ?? '', (int)($agamaCurrent['Budha'] ?? 0)),
            'Konghucu' => parseIntInput($_POST['rt_agama_konghucu'] ?? '', (int)($agamaCurrent['Konghucu'] ?? 0))
        ],
        'catatan' => 'Diperbarui melalui form Profil SIFORTA.'
    ];

    if (saveDesaRealtimeData($desaRealtimeFile, $newRealtime)) {
        $_SESSION['realtime_flash_success'] = 'Data real-time profil dan infografis berhasil diperbarui.';
    } else {
        $_SESSION['realtime_flash_error'] = 'Data gagal disimpan. Pastikan folder data/ bisa ditulis oleh hosting.';
    }

    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . '#sec-profil');
    exit;
}

$desaRealtimeData = loadDesaRealtimeData($desaRealtimeFile);
$rtProfil = $desaRealtimeData['profil'] ?? defaultDesaRealtimeData()['profil'];
$rtAgama  = $desaRealtimeData['agama'] ?? defaultDesaRealtimeData()['agama'];
$rtInputDisabled = $canAddData ? '' : 'disabled';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['feedback_submit'])) {
    $nama = trim($_POST['feedback_nama'] ?? '');
    $email = trim($_POST['feedback_email'] ?? '');
    $kategori = trim($_POST['feedback_kategori'] ?? 'Umum');
    $pesan = trim($_POST['feedback_pesan'] ?? '');

    if ($nama === '' || $pesan === '') {
        $feedbackError = 'Nama dan kritik/saran wajib diisi.';
    } elseif (mb_strlen($pesan) < 10) {
        $feedbackError = 'Kritik/saran minimal 10 karakter agar dapat ditindaklanjuti.';
    } else {
        $items = loadJsonArray($feedbackFile);
        $items[] = [
            'nama' => mb_substr($nama, 0, 100),
            'email' => mb_substr($email, 0, 120),
            'kategori' => mb_substr($kategori, 0, 60),
            'pesan' => mb_substr($pesan, 0, 1500),
            'role' => $currentRole,
            'username' => $usernameLogin,
            'ip_hash' => hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown'),
            'created_at' => date('c')
        ];

        if (saveJsonArray($feedbackFile, $items)) {
            $feedbackStatus = 'Terima kasih, kritik/saran berhasil disimpan.';
        } else {
            $feedbackError = 'Kritik/saran gagal disimpan. Pastikan folder _private dapat ditulis server.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>SIFORTA DESA KEDEN</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<!-- Leaflet CSS -->
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>

<!-- Google Fonts -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Lora:ital,wght@0,600;1,500&display=swap" rel="stylesheet">

<!-- Tabler Icons -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@latest/tabler-icons.min.css">

<style>
/* ============================================================
   RESET & ROOT
   ============================================================ */
*, *::before, *::after {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

:root {
    --green-900: #0d3320;
    --green-800: #164d30;
    --green-700: #1e6b3f;
    --green-600: #2a8a52;
    --green-500: #3aaa68;
    --green-400: #5cc882;
    --green-300: #8ddba8;
    --green-200: #b6e8cb;
    --green-100: #e0f5ea;
    --green-50:  #f3fbf6;
    --gold:      #c9a84c;
    --gold-light:#f0d98a;
    --text-dark: #0d2b1a;
    --text-mid:  #2d5a3d;
    --text-muted:#5a8068;
    --surface:   #ffffff;
    --surface-2: #f4f9f6;
    --border:    rgba(42,138,82,0.15);
    --radius:    14px;
    --radius-sm: 8px;
    --navbar-h:  82px;
    --footer-strip-h: 58px;
    --shadow-card: 0 4px 24px rgba(13,51,32,0.10);
    --shadow-md:   0 8px 32px rgba(13,51,32,0.14);
}

html, body {
    height: 100%;
    overflow: hidden;
    font-family: 'Plus Jakarta Sans', sans-serif;
    color: var(--text-dark);
    background: var(--surface-2);
    scroll-behavior: smooth;
}

/* ============================================================
   NAVBAR
   ============================================================ */
.navbar {
    position: fixed;
    top: 0; left: 0; right: 0;
    height: var(--navbar-h);
    background: var(--green-900);
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 46px;
    z-index: 9999;
    border-bottom: 1px solid rgba(255,255,255,0.07);
    box-shadow: 0 8px 28px rgba(0,0,0,0.18);
}

.nav-brand {
    display: flex;
    align-items: center;
    gap: 14px;
    min-width: 245px;
}

.nav-right {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 18px;
    flex: 1;
}

.nav-logo-img {
    width: 52px;
    height: 52px;
    object-fit: contain;
    border-radius: 14px;
    background: var(--green-700);
    flex-shrink: 0;
}

.nav-brand-text h2 {
    font-size: 16.5px;
    font-weight: 700;
    color: #fff;
    line-height: 1.2;
    letter-spacing: 0.4px;
}

.nav-brand-text span {
    font-size: 12px;
    color: var(--green-400);
    font-weight: 500;
    letter-spacing: 0.5px;
}

.nav-links {
    display: flex;
    gap: 5px;
    align-items: center;
}

.nav-links a {
    display: flex;
    align-items: center;
    gap: 5px;
    background: transparent;
    border: none;
    color: rgba(255,255,255,0.65);
    font-size: 13.5px;
    font-weight: 700;
    padding: 9px 15px;
    border-radius: 8px;
    cursor: pointer;
    font-family: 'Plus Jakarta Sans', sans-serif;
    letter-spacing: 0.3px;
    transition: all 0.18s ease;
    text-decoration: none;
}

.nav-links a:hover {
    background: rgba(255,255,255,0.09);
    color: #fff;
}

.nav-links a.active {
    background: var(--green-600);
    color: #fff;
}

.nav-links a i { font-size: 16px; }

/* Kolom pencarian website */
.site-search {
    width: 300px;
    position: relative;
    flex-shrink: 0;
}

.site-search i {
    position: absolute;
    left: 13px;
    top: 50%;
    transform: translateY(-50%);
    color: var(--green-300);
    font-size: 17px;
    pointer-events: none;
}

.site-search input {
    width: 100%;
    height: 40px;
    border: 1px solid rgba(255,255,255,0.14);
    border-radius: 999px;
    background: rgba(255,255,255,0.08);
    color: #fff;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 13px;
    font-weight: 600;
    outline: none;
    padding: 0 14px 0 40px;
    transition: all 0.18s ease;
}

.site-search input::placeholder {
    color: rgba(255,255,255,0.58);
}

.site-search input:focus {
    background: rgba(255,255,255,0.13);
    border-color: var(--green-400);
    box-shadow: 0 0 0 3px rgba(92,200,130,0.16);
}

.search-results {
    display: none;
    position: absolute;
    top: calc(100% + 10px);
    left: 0;
    right: 0;
    background: rgba(255,255,255,0.98);
    border: 1px solid var(--border);
    border-radius: 14px;
    box-shadow: 0 18px 40px rgba(13,51,32,0.22);
    overflow: hidden;
    max-height: 330px;
    overflow-y: auto;
    z-index: 10020;
}

.search-results.show { display: block; }

.search-results button,
.search-empty {
    width: 100%;
    border: none;
    background: transparent;
    text-align: left;
    padding: 12px 14px;
    cursor: pointer;
    font-family: 'Plus Jakarta Sans', sans-serif;
    border-bottom: 1px solid rgba(42,138,82,0.10);
}

.search-results button:hover {
    background: var(--green-50);
}

.search-title {
    display: block;
    font-size: 12.5px;
    font-weight: 800;
    color: var(--green-800);
    margin-bottom: 3px;
}

.search-snippet,
.search-empty {
    font-size: 11.5px;
    line-height: 1.45;
    color: var(--text-muted);
}

.search-snippet mark {
    background: rgba(240,217,138,0.8);
    color: var(--green-900);
    padding: 0 2px;
    border-radius: 3px;
}


/* ============================================================
   MAIN SCROLL CONTAINER
   ============================================================ */
.main {
    margin-top: var(--navbar-h);
    height: calc(100vh - var(--navbar-h));
    overflow-y: auto;
    scroll-behavior: smooth;
    scroll-snap-type: y mandatory;
}

/* ============================================================
   PAGE SECTION BASE
   ============================================================ */
.page-section {
    min-height: calc(100vh - var(--navbar-h));
    scroll-snap-align: start;
    display: flex;
    flex-direction: column;
}

.section-body {
    flex: 1;
    padding: 40px 44px 20px;
    overflow: hidden;
}

/* ============================================================
   FOOTER STRIP (kontak ringkas tiap halaman)
   ============================================================ */
.footer-strip {
    height: var(--footer-strip-h);
    background: var(--green-900);
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 50px;
    flex-shrink: 0;
    border-top: 1px solid rgba(255,255,255,0.06);
}

.footer-strip-contacts {
    display: flex;
    align-items: center;
    gap: 28px;
}

.footer-strip-contacts span {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 12.8px;
    color: rgba(255,255,255,0.62);
    font-weight: 500;
}

.footer-strip-contacts span i {
    font-size: 15px;
    color: var(--green-400);
}

.footer-strip-copy {
    font-size: 11.8px;
    color: rgba(255,255,255,0.36);
}

/* ============================================================
   SECTION HEADER
   ============================================================ */
.section-header {
    margin-bottom: 26px;
}

.section-header .eyebrow {
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 2px;
    text-transform: uppercase;
    color: var(--green-500);
    margin-bottom: 6px;
    display: flex;
    align-items: center;
    gap: 6px;
}

.section-header .eyebrow::after {
    content: '';
    display: inline-block;
    width: 36px;
    height: 2px;
    background: var(--green-400);
    border-radius: 2px;
}

.section-header h1 {
    font-family: 'Lora', serif;
    font-size: 32px;
    font-weight: 600;
    color: var(--green-900);
    line-height: 1.2;
}

/* ============================================================
   HERO SECTION
   ============================================================ */
#sec-home {
    background:
        linear-gradient(150deg, rgba(13,51,32,0.96) 0%, rgba(30,107,63,0.88) 58%, rgba(13,51,32,0.94) 100%),
        url('img/perumahan_desa.jpg') center/cover no-repeat;
    position: relative;
    overflow: hidden;
}

#sec-home::before {
    content: '';
    position: absolute;
    inset: 0;
    background:
        radial-gradient(circle at 50% 44%, rgba(92,200,130,0.23), transparent 34%),
        linear-gradient(180deg, rgba(13,51,32,0.20), rgba(13,51,32,0.78));
    pointer-events: none;
    z-index: 1;
}

.home-bg-video {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    opacity: 0.38;
    filter: saturate(1.05) contrast(1.05);
    transform: scale(1.02);
    z-index: 0;
}

.hero-body {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 58px 56px 0;
    position: relative;
    z-index: 2;
    text-align: center;
}

.hero-text {
    max-width: 760px;
    margin: 0 auto;
    display: flex;
    flex-direction: column;
    align-items: center;
}

.hero-badge {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: rgba(255,255,255,0.09);
    border: 1px solid rgba(255,255,255,0.16);
    border-radius: 100px;
    padding: 5px 14px 5px 9px;
    font-size: 11.5px;
    font-weight: 600;
    color: var(--gold-light);
    letter-spacing: 0.5px;
    margin-bottom: 20px;
}

.hero-badge-dot {
    width: 6px;
    height: 6px;
    background: var(--green-400);
    border-radius: 50%;
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0%, 100% { opacity: 1; transform: scale(1); }
    50%       { opacity: 0.6; transform: scale(0.8); }
}

.hero-text h1 {
    font-family: 'Lora', serif;
    font-size: 54px;
    font-weight: 600;
    color: #fff;
    line-height: 1.14;
    margin-bottom: 18px;
}

.hero-text h1 em {
    font-style: italic;
    color: var(--gold-light);
}

.hero-text p {
    font-size: 15.5px;
    line-height: 1.72;
    color: rgba(255,255,255,0.68);
    max-width: 620px;
    margin: 0 auto 28px;
}

.hero-btn {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background: var(--green-400);
    color: var(--green-900);
    font-weight: 700;
    font-size: 13.5px;
    padding: 13px 26px;
    border-radius: 100px;
    border: none;
    cursor: pointer;
    font-family: 'Plus Jakarta Sans', sans-serif;
    letter-spacing: 0.3px;
    transition: all 0.2s ease;
    text-decoration: none;
}

.hero-btn:hover {
    background: #fff;
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(0,0,0,0.2);
}

.hero-stats {
    display: flex;
    justify-content: center;
    gap: 34px;
    margin-top: 38px;
    padding-top: 24px;
    border-top: 1px solid rgba(255,255,255,0.1);
    flex-wrap: wrap;
}

.hero-stat .val {
    font-family: 'Lora', serif;
    font-size: 24px;
    font-weight: 600;
    color: var(--gold-light);
    line-height: 1;
}

.hero-stat .lbl {
    font-size: 10.5px;
    color: rgba(255,255,255,0.45);
    margin-top: 4px;
    letter-spacing: 0.3px;
}

.hero-divider-v {
    width: 1px;
    background: rgba(255,255,255,0.12);
    align-self: stretch;
}

.hero-deco {
    position: absolute;
    right: 5%;
    bottom: 12%;
    opacity: 0.06;
    pointer-events: none;
    z-index: -1;
}

#sec-home .footer-strip {
    position: relative;
    z-index: 2;
    background: rgba(13,51,32,0.78);
    backdrop-filter: blur(8px);
}

/* ============================================================
   PROFIL SECTION
   ============================================================ */
#sec-profil {
    background: var(--surface-2);
}

.profil-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
}

.card {
    background: var(--surface);
    border-radius: var(--radius);
    border: 1px solid var(--border);
    padding: 26px 30px;
    box-shadow: var(--shadow-card);
}

.card-label {
    font-size: 10.5px;
    font-weight: 700;
    letter-spacing: 2px;
    text-transform: uppercase;
    color: var(--green-500);
    margin-bottom: 18px;
    display: flex;
    align-items: center;
    gap: 6px;
}

.batas-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px 24px;
}

.batas-item {
    border-left: 3px solid var(--green-400);
    padding-left: 10px;
}

.batas-item .dir {
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1px;
    color: var(--green-500);
    margin-bottom: 3px;
}

.batas-item .val {
    font-size: 13.5px;
    font-weight: 600;
    color: var(--text-dark);
}

.stat-row {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 13px 0;
    border-bottom: 1px solid rgba(42,138,82,0.1);
}

.stat-row:last-child  { border-bottom: none; padding-bottom: 0; }
.stat-row:first-child { padding-top: 0; }

.stat-icon {
    width: 40px;
    height: 40px;
    background: var(--green-100);
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
    flex-shrink: 0;
}

.stat-row .s-lbl { font-size: 11px; color: var(--text-muted); font-weight: 500; }

.stat-row .s-val {
    font-size: 22px;
    font-weight: 700;
    color: var(--green-800);
    font-family: 'Lora', serif;
    line-height: 1;
}

.stat-row .s-unit {
    font-size: 12px;
    color: var(--text-muted);
    font-weight: 400;
    margin-left: 4px;
}

/* ============================================================
   INFOGRAFIS SECTION
   ============================================================ */
#sec-infografis {
    background: #f0f7f2;
}

.info-metric-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 14px;
    margin-bottom: 18px;
}

.info-metric {
    background: var(--surface);
    border-radius: var(--radius);
    border: 1px solid var(--border);
    padding: 18px 20px;
    box-shadow: var(--shadow-card);
    position: relative;
    overflow: hidden;
}

.info-metric::before {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0;
    height: 3px;
    background: var(--green-500);
    border-radius: var(--radius) var(--radius) 0 0;
}

.info-metric .m-icon {
    font-size: 22px;
    margin-bottom: 10px;
    display: block;
}

.info-metric .m-lbl {
    font-size: 10.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1.2px;
    color: var(--text-muted);
    margin-bottom: 4px;
}

.info-metric .m-val {
    font-family: 'Lora', serif;
    font-size: 26px;
    font-weight: 600;
    color: var(--green-800);
    line-height: 1;
}

.info-metric .m-unit {
    font-size: 12px;
    color: var(--text-muted);
    font-weight: 500;
    margin-left: 4px;
}

/* Agama bar chart */
.agama-card {
    background: var(--surface);
    border-radius: var(--radius);
    border: 1px solid var(--border);
    padding: 22px 26px;
    box-shadow: var(--shadow-card);
}

.agama-header {
    font-size: 10.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 2px;
    color: var(--green-500);
    margin-bottom: 16px;
    display: flex;
    align-items: center;
    gap: 6px;
}

.agama-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 12px 20px;
}

.agama-item {}

.agama-item-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 5px;
}

.agama-name {
    font-size: 12.5px;
    font-weight: 600;
    color: var(--text-dark);
    display: flex;
    align-items: center;
    gap: 5px;
}

.agama-count {
    font-size: 12px;
    font-weight: 700;
    color: var(--green-700);
}

.agama-track {
    height: 7px;
    background: var(--green-100);
    border-radius: 100px;
    overflow: hidden;
}

.agama-fill {
    height: 100%;
    border-radius: 100px;
    background: linear-gradient(90deg, var(--green-600), var(--green-400));
}

/* ============================================================
   PETA SECTION
   ============================================================ */
#sec-peta {
    background:
        radial-gradient(circle at top center, rgba(92,200,130,0.13), transparent 36%),
        linear-gradient(180deg, #0d3320 0%, #092718 100%);
}

#sec-peta .section-body {
    padding: 18px 44px 10px !important;
}

#sec-peta .section-header .eyebrow {
    color: var(--green-400);
    margin-bottom: 4px;
}

#sec-peta .section-header .eyebrow::after {
    background: var(--green-400);
}

#sec-peta .section-header h1 {
    color: #fff;
    font-size: clamp(32px, 3vw, 42px);
    line-height: 1.05;
}

.map-access-note {
    margin: 7px auto 0;
    max-width: 640px;
    font-size: 12.5px;
    line-height: 1.55;
    color: rgba(255,255,255,0.66);
}

.map-section-header {
    text-align: center;
    margin-bottom: 8px !important;
}

.map-section-header .eyebrow {
    justify-content: center;
}

.map-wrapper {
    background:
        linear-gradient(180deg, rgba(255,255,255,0.08), rgba(255,255,255,0.025));
    border-radius: 24px;
    border: 1px solid rgba(92,200,130,0.18);
    padding: 10px;
    flex: 1;
    position: relative;
    box-shadow:
        0 22px 54px rgba(0,0,0,0.28),
        inset 0 0 0 1px rgba(255,255,255,0.04);
    backdrop-filter: blur(10px);
}

.map-wrapper::before {
    content: '';
    position: absolute;
    inset: 10px;
    border-radius: 18px;
    pointer-events: none;
    z-index: 500;
    box-shadow:
        inset 0 0 0 1px rgba(92,200,130,0.10),
        inset 0 0 36px rgba(13,51,32,0.18);
}

#map {
    width: 100%;
    height: calc(100vh - var(--navbar-h) - 105px - var(--footer-strip-h));
    min-height: 560px;
    border-radius: 18px;
    overflow: hidden;
    background: var(--green-900);
}

/* Panel kiri dibuat collapsible / futuristik */
.map-layer-panel.leaflet-control {
    width: 292px;
    background: rgba(7, 29, 18, 0.86);
    color: #ffffff;
    border-radius: 20px;
    padding: 12px;
    box-shadow: 0 18px 45px rgba(0,0,0,0.34);
    border: 1px solid rgba(92,200,130,0.20);
    font-family: 'Plus Jakarta Sans', sans-serif;
    backdrop-filter: blur(16px);
    overflow: hidden;
}

.map-panel-section {
    background: rgba(255,255,255,0.045);
    border: 1px solid rgba(255,255,255,0.075);
    border-radius: 16px;
    margin-bottom: 10px;
    overflow: hidden;
}

.map-panel-section:last-child {
    margin-bottom: 0;
}

.map-panel-head {
    width: 100%;
    min-height: 46px;
    border: none;
    background: linear-gradient(90deg, rgba(92,200,130,0.14), rgba(255,255,255,0.035));
    color: var(--green-200);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 14px;
    font-size: 13.5px;
    font-weight: 900;
    letter-spacing: 0.7px;
    text-transform: uppercase;
    cursor: pointer;
    font-family: 'Plus Jakarta Sans', sans-serif;
    transition: background 0.2s ease, color 0.2s ease;
}

.map-panel-head:hover {
    background: linear-gradient(90deg, rgba(92,200,130,0.24), rgba(255,255,255,0.07));
    color: #fff;
}

.map-panel-head-left {
    display: flex;
    align-items: center;
    gap: 9px;
}

.map-panel-body {
    max-height: 520px;
    overflow: hidden;
    opacity: 1;
    padding: 10px 14px 14px;
    transition: max-height 0.28s ease, opacity 0.22s ease, padding 0.28s ease;
}

.map-panel-section.collapsed .map-panel-body {
    max-height: 0;
    opacity: 0;
    padding: 0 14px;
}

.map-toggle-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 24px;
    height: 24px;
    border-radius: 999px;
    background: rgba(92,200,130,0.13);
    color: var(--green-200);
    font-size: 16px;
    line-height: 1;
    transition: transform 0.28s ease, background 0.2s ease;
}

.map-panel-section.collapsed .map-toggle-icon {
    transform: rotate(-90deg);
}

.map-panel-row {
    display: flex;
    align-items: center;
    gap: 11px;
    font-size: 13px;
    font-weight: 700;
    color: rgba(255,255,255,0.88);
    padding: 9px 0;
    cursor: pointer;
    user-select: none;
}

.map-panel-row:hover {
    color: #fff;
}

.map-panel-row input[type="radio"],
.map-panel-row input[type="checkbox"] {
    width: 18px;
    height: 18px;
    accent-color: var(--green-400);
    cursor: pointer;
    flex-shrink: 0;
}

.map-panel-range-label {
    display: block;
    font-size: 11.5px;
    font-weight: 800;
    color: rgba(255,255,255,0.68);
    padding: 11px 0 8px;
    border-top: 1px solid rgba(255,255,255,0.09);
    margin-top: 8px;
}

.map-panel-range {
    width: 100%;
    accent-color: var(--green-400);
    cursor: pointer;
}

.map-panel-note {
    font-size: 11.5px;
    line-height: 1.5;
    color: rgba(255,255,255,0.68);
    background: rgba(92,200,130,0.08);
    border: 1px solid rgba(92,200,130,0.14);
    border-radius: 12px;
    padding: 10px 12px;
    margin-bottom: 10px;
}

/* Leaflet legend kanan bawah dibuat glass effect */
.legend {
    background: rgba(7, 29, 18, 0.88);
    backdrop-filter: blur(14px);
    border: 1px solid rgba(92,200,130,0.18);
    border-radius: 18px;
    padding: 14px 18px;
    color: rgba(255,255,255,0.90);
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 12px;
    line-height: 1.7;
    max-height: 300px;
    overflow-y: auto;
    min-width: 210px;
    box-shadow: 0 16px 36px rgba(0,0,0,0.30);
}

.legend b {
    display: block;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 1.6px;
    color: var(--green-300);
    margin-bottom: 10px;
}

.legend hr {
    border: none;
    border-top: 1px solid rgba(255,255,255,0.11);
    margin: 7px 0 10px;
}

.legend div {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 3px 0;
}

.legend-box {
    width: 14px;
    height: 14px;
    border-radius: 4px;
    border: 1px solid rgba(255,255,255,0.30);
    flex-shrink: 0;
    display: inline-block;
}

/* Tombol zoom Leaflet dibuat lebih modern */
.leaflet-control-zoom {
    border: none !important;
    border-radius: 14px !important;
    overflow: hidden;
    box-shadow: 0 14px 28px rgba(0,0,0,0.22);
}

.leaflet-control-zoom a {
    width: 42px !important;
    height: 42px !important;
    line-height: 42px !important;
    border: none !important;
    background: rgba(255,255,255,0.94) !important;
    color: var(--green-900) !important;
    font-weight: 800;
}

.leaflet-control-zoom a:hover {
    background: #ffffff !important;
}

@media (max-width: 760px) {
    #sec-peta .section-body {
        padding: 16px 18px 10px !important;
    }

    #sec-peta .section-header h1 {
        font-size: 30px;
    }

    .map-layer-panel.leaflet-control {
        width: 240px;
        padding: 10px;
    }

    .map-panel-head {
        min-height: 42px;
        font-size: 12px;
        padding: 10px 12px;
    }

    .map-panel-row {
        font-size: 12px;
    }

    .legend {
        min-width: 180px;
        font-size: 11px;
        max-height: 230px;
    }

    #map {
        height: 500px;
        min-height: 500px;
    }
}

/* Popup informasi bidang tanah seperti contoh */
#popupOverlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,0.16);
    justify-content: center;
    align-items: center;
    z-index: 10000;
    padding: 24px;
}

.popup-box {
    background: #fff;
    width: min(92vw, 520px);
    border-radius: 18px;
    overflow: hidden;
    box-shadow: 0 22px 70px rgba(0,0,0,0.35);
    border: 1px solid rgba(255,255,255,0.65);
}

.popup-header {
    background: linear-gradient(135deg, #6578eb 0%, #8b4ed7 100%);
    color: #fff;
    padding: 12px 16px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

.popup-title-wrap {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 0;
}

.popup-pin {
    font-size: 22px;
    line-height: 1;
    flex-shrink: 0;
}

.popup-header small {
    display: block;
    font-size: 9px;
    font-weight: 800;
    letter-spacing: 1.6px;
    text-transform: uppercase;
    color: rgba(255,255,255,0.68);
    margin-bottom: 1px;
}

.popup-header h3 {
    margin: 0;
    font-size: 22px;
    font-weight: 800;
    line-height: 1.15;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.popup-header-close {
    width: 28px;
    height: 28px;
    border: none;
    background: rgba(255,255,255,0.15);
    color: rgba(255,255,255,0.9);
    border-radius: 999px;
    cursor: pointer;
    font-size: 20px;
    line-height: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: background 0.18s ease;
}

.popup-header-close:hover {
    background: rgba(255,255,255,0.26);
}

#popupContent {
    padding: 18px;
    max-height: min(62vh, 520px);
    overflow-y: auto;
    background: #fff;
}

.popup-data-group + .popup-data-group {
    margin-top: 18px;
    padding-top: 16px;
    border-top: 1px solid rgba(15,35,58,0.12);
}

.popup-group-title {
    font-size: 11px;
    font-weight: 900;
    text-transform: uppercase;
    letter-spacing: 1.3px;
    color: #6578eb;
    margin-bottom: 10px;
}

.attr-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

.attr-card {
    border: 1.6px solid rgba(20,31,46,0.78);
    border-radius: 10px;
    padding: 13px 14px;
    background: #f8fafc;
    min-height: 72px;
}

.attr-label {
    display: block;
    font-size: 11.5px;
    font-weight: 900;
    letter-spacing: 0.9px;
    color: #0c2842;
    text-transform: uppercase;
    margin-bottom: 8px;
}

.attr-value {
    display: block;
    font-size: 13.5px;
    font-weight: 500;
    color: #111827;
    line-height: 1.35;
    word-break: break-word;
}

.popup-empty {
    color: #617086;
    font-size: 13px;
    line-height: 1.6;
    text-align: center;
    padding: 18px 8px;
}

.popup-error-box {
    color: #7f1d1d;
    background: #fff1f2;
    border: 1px solid rgba(225,29,72,0.25);
    border-radius: 12px;
    padding: 12px;
    font-size: 13px;
    line-height: 1.55;
}

@media (max-width: 760px) {
    .map-layer-panel.leaflet-control {
        width: 230px;
        padding: 14px;
    }

    .map-panel-title { font-size: 13px; }
    .map-panel-row { font-size: 12px; }

    .attr-grid {
        grid-template-columns: 1fr;
    }

    .popup-header h3 {
        font-size: 18px;
    }
}

/* ============================================================
   TENTANG SECTION
   ============================================================ */
#sec-tentang {
    background: var(--surface);
}

.tentang-layout {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 22px;
}

.tentang-text {
    background: var(--surface-2);
    border-radius: var(--radius);
    border: 1px solid var(--border);
    padding: 26px 30px;
}

.tentang-text p {
    font-size: 14.5px;
    line-height: 1.8;
    color: var(--text-mid);
    margin-bottom: 14px;
}

.tentang-text p:last-child { margin-bottom: 0; }

.feature-list {
    display: flex;
    flex-direction: column;
    gap: 11px;
}

.feature-item {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    background: var(--surface-2);
    border: 1px solid var(--border);
    border-radius: 10px;
    padding: 13px 16px;
}

.feat-icon {
    width: 34px;
    height: 34px;
    background: var(--green-100);
    border-radius: 9px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 16px;
    flex-shrink: 0;
}

.feat-text strong {
    display: block;
    font-size: 13px;
    font-weight: 700;
    color: var(--green-800);
    margin-bottom: 2px;
}

.feat-text span {
    font-size: 12.5px;
    color: var(--text-muted);
    line-height: 1.5;
}

/* ============================================================
   KONTAK FULL PAGE
   ============================================================ */
#sec-kontak {
    background: var(--green-900);
}

#sec-kontak .section-header .eyebrow { color: var(--green-400); }
#sec-kontak .section-header .eyebrow::after { background: var(--green-400); }
#sec-kontak .section-header h1 { color: #fff; }

.kontak-layout {
    display: grid;
    grid-template-columns: 1fr 1.2fr;
    gap: 22px;
}

.kontak-stats {}

.big-stat-box {
    background: rgba(255,255,255,0.05);
    border: 1px solid rgba(255,255,255,0.09);
    border-radius: var(--radius);
    padding: 24px;
    text-align: center;
    margin-bottom: 14px;
}

.big-stat-box .val {
    font-family: 'Lora', serif;
    font-size: 42px;
    color: var(--gold-light);
    line-height: 1;
}

.big-stat-box .lbl {
    font-size: 11px;
    color: rgba(255,255,255,0.38);
    text-transform: uppercase;
    letter-spacing: 1.5px;
    margin-top: 6px;
}

.mini-stats {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}

.mini-stat {
    background: rgba(255,255,255,0.04);
    border: 1px solid rgba(255,255,255,0.08);
    border-radius: 10px;
    padding: 16px 18px;
    text-align: center;
}

.mini-stat .val {
    font-family: 'Lora', serif;
    font-size: 24px;
    color: #fff;
    line-height: 1;
}

.mini-stat .lbl {
    font-size: 10px;
    color: rgba(255,255,255,0.38);
    margin-top: 4px;
    letter-spacing: 0.4px;
}

.kontak-card {
    background: rgba(255,255,255,0.06);
    border: 1px solid rgba(255,255,255,0.1);
    border-radius: var(--radius);
    padding: 26px 30px;
}

.kontak-card h3 {
    font-size: 10.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 2px;
    color: var(--green-400);
    margin-bottom: 16px;
}

.kontak-row {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    padding: 13px 0;
    border-bottom: 1px solid rgba(255,255,255,0.07);
}

.kontak-row:last-child { border-bottom: none; padding-bottom: 0; }
.kontak-row:first-child { padding-top: 0; }

.kontak-row i {
    font-size: 17px;
    color: var(--green-400);
    margin-top: 1px;
    flex-shrink: 0;
}

.kontak-row strong {
    display: block;
    font-size: 10.5px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1px;
    color: rgba(255,255,255,0.35);
    margin-bottom: 3px;
}

.kontak-row span {
    font-size: 14px;
    color: rgba(255,255,255,0.82);
    line-height: 1.5;
}

.copyright-bar {
    text-align: center;
    padding: 14px;
    font-size: 11px;
    color: rgba(255,255,255,0.22);
    border-top: 1px solid rgba(255,255,255,0.07);
    margin-top: 18px;
}


/* ============================================================
   LOGIN MODAL
   ============================================================ */
#loginModal {
    display: none;
    position: fixed;
    top: 0; left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0,0,0,0.6);
    justify-content: center;
    align-items: center;
    z-index: 10001;
}

.login-box {
    background: #fff;
    border-radius: 16px;
    padding: 32px 36px;
    width: 340px;
    box-shadow: 0 20px 60px rgba(0,0,0,0.3);
}

.login-box h3 {
    font-size: 18px;
    font-weight: 700;
    color: var(--green-900);
    margin-bottom: 20px;
    font-family: 'Lora', serif;
}

.login-box input[type="text"],
.login-box input[type="email"],
.login-box input[type="password"] {
    width: 100%;
    padding: 11px 14px;
    border: 1.5px solid var(--border);
    border-radius: var(--radius-sm);
    font-size: 14px;
    font-family: 'Plus Jakarta Sans', sans-serif;
    color: var(--text-dark);
    margin-bottom: 12px;
    outline: none;
    transition: border-color 0.18s;
}

.login-box input:focus {
    border-color: var(--green-500);
}

.login-submit {
    width: 100%;
    padding: 12px;
    background: var(--green-600);
    color: #fff;
    border: none;
    border-radius: var(--radius-sm);
    font-size: 14px;
    font-weight: 700;
    cursor: pointer;
    font-family: 'Plus Jakarta Sans', sans-serif;
    transition: background 0.18s;
    margin-bottom: 10px;
}

.login-submit:hover { background: var(--green-700); }

.login-cancel {
    width: 100%;
    padding: 10px;
    background: transparent;
    border: 1.5px solid var(--border);
    border-radius: var(--radius-sm);
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    font-family: 'Plus Jakarta Sans', sans-serif;
    color: var(--text-muted);
    transition: all 0.18s;
}

.login-cancel:hover {
    background: var(--surface-2);
    color: var(--text-dark);
}


/* Status login di navbar */
.nav-auth {
    display: flex;
    align-items: center;
    gap: 6px;
    background: rgba(255,255,255,0.08) !important;
    color: rgba(255,255,255,0.82) !important;
}

.nav-auth.login {
    background: rgba(92,200,130,0.22) !important;
    color: #fff !important;
}

.nav-auth.logout {
    background: rgba(255,255,255,0.10) !important;
    color: var(--gold-light) !important;
}

/* Peta terkunci */
.map-locked-wrapper {
    flex: 1;
    display: grid;
    place-items: center;
    min-height: 390px;
    background:
        linear-gradient(135deg, rgba(13,51,32,0.92), rgba(30,107,63,0.78)),
        url('img/perumahan_desa.jpg') center/cover no-repeat;
    border-radius: var(--radius);
    border: 1px solid rgba(255,255,255,0.12);
    padding: 24px;
}

.map-locked-card {
    width: min(100%, 430px);
    background: rgba(255,255,255,0.96);
    border-radius: 22px;
    padding: 32px 34px;
    text-align: center;
    box-shadow: 0 24px 60px rgba(0,0,0,0.28);
}

.map-locked-card .lock-icon {
    font-size: 44px;
    margin-bottom: 12px;
}

.map-locked-card h2 {
    font-family: 'Lora', serif;
    color: var(--green-900);
    font-size: 28px;
    margin-bottom: 10px;
}

.map-locked-card p {
    color: var(--text-muted);
    font-size: 14px;
    line-height: 1.7;
    margin-bottom: 22px;
}

/* Login modal dibuat seperti card login referensi */
#loginModal {
    background:
        linear-gradient(135deg, rgba(13,51,32,0.58), rgba(13,51,32,0.82)),
        url('img/perumahan_desa.jpg') center/cover no-repeat;
    backdrop-filter: blur(2px);
}

.login-box {
    width: min(92vw, 460px);
    padding: 0;
    border-radius: 20px;
    overflow: hidden;
    background: #fff;
    box-shadow: 0 26px 70px rgba(0,0,0,0.36);
}

.login-head {
    position: relative;
    background: linear-gradient(135deg, #203d08, #4f8210);
    padding: 38px 34px 34px;
    text-align: center;
    color: #fff;
    overflow: hidden;
}

.login-head::before,
.login-head::after {
    content: '';
    position: absolute;
    width: 8px;
    height: 8px;
    background: rgba(240,217,138,0.32);
    border-radius: 50%;
}

.login-head::before { left: 48px; top: 48px; }
.login-head::after  { right: 70px; top: 48px; }

.login-icon {
    font-size: 46px;
    line-height: 1;
    margin-bottom: 14px;
}

.login-box h3 {
    color: #fff;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 29px;
    font-weight: 800;
    margin-bottom: 8px;
}

.login-subtitle {
    font-size: 14px;
    color: rgba(255,255,255,0.78);
    font-weight: 500;
}

.login-form-body {
    padding: 32px 34px 34px;
}

.login-label {
    display: block;
    font-size: 12.8px;
    font-weight: 800;
    color: var(--text-dark);
    margin-bottom: 8px;
}

.login-input-wrap {
    position: relative;
    margin-bottom: 18px;
}

.login-input-wrap i {
    position: absolute;
    left: 16px;
    top: 50%;
    transform: translateY(-50%);
    font-size: 18px;
    color: var(--green-700);
}

.toggle-password {
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);
    width: 34px;
    height: 34px;
    border: none;
    background: transparent;
    color: var(--green-700);
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    transition: all 0.18s ease;
}

.toggle-password:hover {
    background: var(--green-100);
    color: var(--green-900);
}

.toggle-password i {
    position: static;
    transform: none;
    font-size: 18px;
}
 
.login-box input[type="text"],
.login-box input[type="email"],
.login-box input[type="password"] {
    height: 48px;
    padding: 0 48px 0 46px;
    margin-bottom: 0;
    border: 1.8px solid rgba(137,176,26,0.72);
    border-radius: 10px;
    font-size: 14px;
}

.login-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin: 2px 0 18px;
    font-size: 12.5px;
    color: var(--text-mid);
}

.login-row label {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    font-weight: 700;
}

.login-forgot {
    color: #4f8210;
    text-decoration: none;
    font-weight: 800;
}

.login-submit {
    height: 50px;
    border-radius: 10px;
    background: linear-gradient(90deg, #5d8e12, #183b09);
    font-size: 15px;
    letter-spacing: 0.7px;
}

.login-submit:hover {
    background: linear-gradient(90deg, #6fa91b, #234f0e);
}

.login-cancel {
    margin-top: 2px;
}

.login-error {
    background: #fff1f1;
    color: #b42318;
    border: 1px solid #ffd0d0;
    border-radius: 10px;
    padding: 10px 12px;
    font-size: 12.5px;
    font-weight: 700;
    margin-bottom: 16px;
}

.login-help {
    text-align: center;
    margin-top: 18px;
    padding-top: 18px;
    border-top: 1px solid rgba(137,176,26,0.28);
    font-size: 12.5px;
    color: var(--text-muted);
}

.login-help strong {
    color: var(--green-800);
}


.login-tabs {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 8px;
    background: var(--green-50);
    border: 1px solid rgba(137,176,26,0.28);
    border-radius: 12px;
    padding: 6px;
    margin-bottom: 18px;
}

.login-tab {
    height: 38px;
    border: none;
    border-radius: 9px;
    background: transparent;
    color: var(--text-muted);
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 13px;
    font-weight: 800;
    cursor: pointer;
    transition: all 0.18s ease;
}

.login-tab.active {
    background: linear-gradient(90deg, #5d8e12, #183b09);
    color: #fff;
    box-shadow: 0 8px 18px rgba(13,51,32,0.16);
}

.auth-form {
    display: none;
}

.auth-form.active {
    display: block;
}

.login-switch {
    text-align: center;
    margin: 14px 0 4px;
    font-size: 12.5px;
    color: var(--text-muted);
}

.login-switch button {
    border: none;
    background: transparent;
    color: #4f8210;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 12.5px;
    font-weight: 900;
    cursor: pointer;
}

.login-switch button:hover,
.login-forgot:hover {
    color: var(--green-700);
    text-decoration: underline;
}

.login-note {
    margin-top: 12px;
    background: var(--green-50);
    border: 1px solid rgba(42,138,82,0.16);
    border-radius: 10px;
    padding: 10px 12px;
    color: var(--text-muted);
    font-size: 12px;
    line-height: 1.55;
}



/* ============================================================
   FULL UPGRADE SECTIONS: LAYANAN DATA DAN KOMPONEN PENDUKUNG
   ============================================================ */
#sec-layanan {
    background: var(--surface-2);
}

.contact-feedback-card {
    margin-top: 18px;
}


.upgrade-grid-4 {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 14px;
    margin-bottom: 18px;
}

.upgrade-grid-3 {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
}

.upgrade-grid-2 {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
}

.upgrade-card {
    background: #fff;
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 22px 24px;
    box-shadow: var(--shadow-card);
    position: relative;
    overflow: hidden;
}

.upgrade-card::before {
    content: '';
    position: absolute;
    top: 0; left: 0; right: 0;
    height: 3px;
    background: linear-gradient(90deg, var(--green-600), var(--gold));
}

.upgrade-card h3 {
    font-size: 16px;
    color: var(--green-900);
    margin-bottom: 10px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.upgrade-card p,
.upgrade-card li {
    font-size: 13px;
    line-height: 1.65;
    color: var(--text-muted);
}

.upgrade-card ul {
    padding-left: 18px;
}

.metric-big {
    font-family: 'Lora', serif;
    font-size: 34px;
    line-height: 1;
    color: var(--green-800);
    margin-bottom: 6px;
}

.metric-label {
    font-size: 11px;
    font-weight: 800;
    color: var(--text-muted);
    text-transform: uppercase;
    letter-spacing: 1px;
}

.analysis-table-wrap {
    max-height: 250px;
    overflow: auto;
    border: 1px solid rgba(42,138,82,0.12);
    border-radius: 12px;
}

.analysis-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 12.5px;
}

.analysis-table th,
.analysis-table td {
    padding: 10px 12px;
    border-bottom: 1px solid rgba(42,138,82,0.10);
    text-align: left;
}

.analysis-table th {
    background: var(--green-50);
    color: var(--green-800);
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.7px;
    position: sticky;
    top: 0;
}

.role-matrix {
    width: 100%;
    border-collapse: collapse;
    background: #fff;
    border-radius: var(--radius);
    overflow: hidden;
    box-shadow: var(--shadow-card);
}

.role-matrix th,
.role-matrix td {
    border: 1px solid rgba(42,138,82,0.12);
    padding: 12px 14px;
    font-size: 12.5px;
    text-align: center;
}

.role-matrix th {
    background: var(--green-900);
    color: #fff;
    font-size: 11.5px;
    text-transform: uppercase;
    letter-spacing: 0.8px;
}

.role-matrix td:first-child {
    text-align: left;
    font-weight: 800;
    color: var(--green-900);
}

.ok { color: #0f7a3b; font-weight: 900; }
.no { color: #b42318; font-weight: 900; }
.partial { color: #a36a00; font-weight: 900; }

.btn-row {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 14px;
}

.action-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 42px;
    padding: 10px 16px;
    border-radius: 999px;
    border: 1px solid rgba(42,138,82,0.18);
    background: var(--green-600);
    color: #fff;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 13px;
    font-weight: 800;
    text-decoration: none;
    cursor: pointer;
    transition: all 0.2s ease;
}

.action-btn:hover {
    transform: translateY(-1px);
    background: var(--green-700);
    box-shadow: 0 10px 22px rgba(13,51,32,0.16);
}

.action-btn.secondary {
    background: #fff;
    color: var(--green-800);
}

.action-btn.locked {
    background: #e6ece8;
    color: #789083;
    cursor: not-allowed;
}

.access-alert {
    margin-top: 12px;
    border-radius: 12px;
    padding: 12px 14px;
    background: var(--green-50);
    border: 1px solid rgba(42,138,82,0.18);
    color: var(--text-mid);
    font-size: 12.8px;
    line-height: 1.55;
}

.member-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 14px;
    margin-top: 18px;
}

.member-card {
    background: #fff;
    border: 1px solid var(--border);
    border-radius: 16px;
    overflow: hidden;
    box-shadow: var(--shadow-card);
}

.member-photo {
    height: 126px;
    background: linear-gradient(135deg, var(--green-100), #fff8dc);
    display: grid;
    place-items: center;
    color: var(--green-700);
    font-size: 34px;
}

.member-body {
    padding: 13px 14px 15px;
}

.member-body strong {
    display: block;
    color: var(--green-900);
    font-size: 13px;
    margin-bottom: 4px;
}

.member-body span {
    display: block;
    color: var(--text-muted);
    font-size: 11.5px;
    line-height: 1.5;
}

.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px;
}

.form-field label {
    display: block;
    font-size: 12px;
    font-weight: 800;
    color: var(--green-900);
    margin-bottom: 7px;
}

.form-field input,
.form-field select,
.form-field textarea,
.map-panel-input,
.map-panel-select {
    width: 100%;
    border: 1.5px solid rgba(42,138,82,0.20);
    border-radius: 11px;
    padding: 11px 12px;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 13px;
    outline: none;
    color: var(--text-dark);
    background: #fff;
}

.form-field textarea { min-height: 130px; resize: vertical; }
.form-field.full { grid-column: 1 / -1; }

.status-success,
.status-error {
    border-radius: 12px;
    padding: 12px 14px;
    font-size: 13px;
    font-weight: 700;
    margin-bottom: 14px;
}

.status-success { background: #ecfdf3; color: #027a48; border: 1px solid #abefc6; }
.status-error { background: #fff1f3; color: #b42318; border: 1px solid #fecdd6; }

.realtime-strip {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
    margin-top: 12px;
    font-size: 12px;
    color: var(--text-muted);
}

.realtime-pill {
    border-radius: 999px;
    background: var(--green-100);
    color: var(--green-800);
    padding: 7px 11px;
    font-weight: 800;
}

.map-query-results {
    margin-top: 10px;
    max-height: 150px;
    overflow: auto;
    display: grid;
    gap: 7px;
}

.map-result-btn {
    width: 100%;
    text-align: left;
    border: 1px solid rgba(255,255,255,0.11);
    background: rgba(255,255,255,0.06);
    color: rgba(255,255,255,0.88);
    border-radius: 10px;
    padding: 8px 10px;
    cursor: pointer;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 11.5px;
    line-height: 1.45;
}

.map-result-btn:hover {
    background: rgba(92,200,130,0.18);
    color: #fff;
}

.map-panel-mini-btn {
    width: 100%;
    min-height: 34px;
    border-radius: 10px;
    border: 1px solid rgba(92,200,130,0.20);
    background: rgba(92,200,130,0.16);
    color: var(--green-100);
    cursor: pointer;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-weight: 800;
    font-size: 12px;
    margin-top: 8px;
}

@media (max-width: 960px) {
    .upgrade-grid-4,
    .upgrade-grid-3,
    .upgrade-grid-2,
    .member-grid,
    .form-grid {
        grid-template-columns: 1fr;
    }
}

/* ============================================================
   RESPONSIVE
   ============================================================ */
@media (max-width: 1180px) {
    .site-search { width: 240px; }
    .nav-links a { padding: 8px 10px; font-size: 12.5px; }
}

@media (max-width: 960px) {
    .navbar {
        padding: 0 18px;
        height: auto;
        min-height: var(--navbar-h);
        flex-wrap: wrap;
        gap: 8px;
        padding-top: 10px;
        padding-bottom: 10px;
    }

    .main {
        margin-top: 148px;
        height: calc(100vh - 148px);
    }

    .page-section {
        min-height: calc(100vh - 148px);
    }

    .nav-right {
        width: 100%;
        flex-wrap: wrap;
        justify-content: center;
        gap: 10px;
    }

    .site-search {
        width: min(100%, 360px);
        order: -1;
    }

    .nav-links {
        flex-wrap: wrap;
        justify-content: center;
    }

    .section-body { padding: 28px 20px 16px; }

    .profil-grid,
    .tentang-layout,
    .kontak-layout { grid-template-columns: 1fr; }

    .info-metric-grid { grid-template-columns: 1fr 1fr; }

    .agama-grid { grid-template-columns: 1fr 1fr; }

    .hero-body { padding: 40px 24px 0; flex-direction: column; }

    .hero-text h1 { font-size: 38px; }

    .hero-deco { display: none; }

    .footer-strip {
        padding: 0 20px;
        height: auto;
        min-height: var(--footer-strip-h);
        flex-wrap: wrap;
        gap: 4px;
        padding-top: 8px;
        padding-bottom: 8px;
    }

    .footer-strip-contacts { flex-wrap: wrap; gap: 10px; }

    #map {
        height: 520px;
        min-height: 520px;
    }
}


/* ============================================================
   LOGIN GEOPORTAL V3 - SPLIT SCREEN, ROLE KHUSUS, TAMU CEPAT
   ============================================================ */
#loginModal {
    align-items: stretch;
    justify-content: center;
    padding: 0;
    overflow-y: auto;
    background:
        radial-gradient(circle at 78% 10%, rgba(92,200,130,0.22), transparent 28%),
        linear-gradient(135deg, rgba(7,29,18,0.98), rgba(13,51,32,0.92)),
        url('img/perumahan_desa.jpg') center/cover no-repeat;
    backdrop-filter: blur(0px);
}

.login-box.geoportal-login {
    width: min(100%, 1060px);
    min-height: min(100vh, 760px);
    margin: auto;
    display: grid;
    grid-template-columns: 1.05fr 0.95fr;
    border-radius: 28px;
    overflow: hidden;
    background: rgba(255,255,255,0.96);
    box-shadow: 0 34px 100px rgba(0,0,0,0.42);
    border: 1px solid rgba(255,255,255,0.34);
}

.login-left-panel {
    position: relative;
    padding: 48px 50px;
    color: #fff;
    background:
        linear-gradient(135deg, rgba(7,29,18,0.80), rgba(18,75,48,0.82)),
        url('img/perumahan_desa.jpg') center/cover no-repeat;
    overflow: hidden;
}

.login-left-panel::before {
    content: '';
    position: absolute;
    inset: 28px;
    border: 1px solid rgba(255,255,255,0.16);
    border-radius: 26px;
    pointer-events: none;
}

.login-left-panel::after {
    content: '';
    position: absolute;
    width: 440px;
    height: 440px;
    left: -180px;
    bottom: -190px;
    border-radius: 999px;
    background: rgba(92,200,130,0.12);
    border: 1px solid rgba(255,255,255,0.10);
}

.login-brand-block {
    position: relative;
    z-index: 1;
    display: flex;
    align-items: center;
    gap: 16px;
    margin-bottom: 88px;
}

.login-brand-block img {
    width: 66px;
    height: 66px;
    object-fit: contain;
    border-radius: 18px;
    background: rgba(255,255,255,0.16);
    padding: 7px;
    box-shadow: 0 14px 26px rgba(0,0,0,0.18);
}

.login-brand-block strong {
    display: block;
    font-size: 21px;
    font-weight: 900;
    letter-spacing: 0.2px;
}

.login-brand-block span {
    display: block;
    margin-top: 3px;
    font-size: 13px;
    color: rgba(255,255,255,0.70);
    font-weight: 700;
}

.login-left-content {
    position: relative;
    z-index: 1;
    max-width: 510px;
}

.login-left-content h2 {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: clamp(38px, 4.4vw, 62px);
    line-height: 1.08;
    letter-spacing: -1.9px;
    font-weight: 900;
    margin-bottom: 24px;
}

.login-left-content p {
    max-width: 470px;
    font-size: 15.5px;
    line-height: 1.75;
    color: rgba(255,255,255,0.78);
    font-weight: 650;
}

.login-feature-pills {
    position: relative;
    z-index: 1;
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
    margin-top: 34px;
}

.login-feature-pill {
    min-height: 102px;
    padding: 16px 14px;
    border-radius: 17px;
    background: rgba(255,255,255,0.11);
    border: 1px solid rgba(255,255,255,0.18);
    display: flex;
    flex-direction: column;
    gap: 9px;
    justify-content: center;
    color: rgba(255,255,255,0.91);
    font-size: 12px;
    font-weight: 850;
    line-height: 1.45;
}

.login-feature-pill span {
    font-size: 24px;
    line-height: 1;
}

.login-right-panel {
    position: relative;
    padding: 46px 42px;
    background:
        radial-gradient(circle at 100% 0%, rgba(92,200,130,0.14), transparent 35%),
        linear-gradient(180deg, #ffffff, #f6faf8);
    overflow-y: auto;
}

.login-right-panel::before {
    content: '';
    position: absolute;
    right: -78px;
    top: -92px;
    width: 210px;
    height: 210px;
    border-radius: 50%;
    background: rgba(42,138,82,0.08);
}

.login-kicker {
    position: relative;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 7px 14px;
    border-radius: 999px;
    border: 1px solid rgba(42,138,82,0.22);
    background: rgba(92,200,130,0.09);
    color: var(--green-800);
    font-size: 11px;
    font-weight: 900;
    letter-spacing: 1.1px;
    text-transform: uppercase;
    margin-bottom: 24px;
}

.login-right-panel h3 {
    color: var(--green-900);
    font-size: 34px;
    line-height: 1.1;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-weight: 900;
    letter-spacing: -0.9px;
    margin-bottom: 12px;
}

.login-subtitle.geoportal-subtitle {
    color: var(--text-muted);
    font-size: 14.5px;
    line-height: 1.7;
    margin-bottom: 26px;
}

.login-tabs.geoportal-tabs {
    grid-template-columns: 1fr 1fr;
    background: #eef5f1;
    border-color: rgba(42,138,82,0.16);
    border-radius: 18px;
    padding: 7px;
    margin-bottom: 16px;
}

.login-tabs.geoportal-tabs .login-tab {
    height: 46px;
    border-radius: 13px;
    font-size: 14px;
}

.login-tabs.geoportal-tabs .login-tab.active {
    background: linear-gradient(90deg, var(--green-800), var(--green-500));
}

.guest-form { margin-bottom: 14px; }

.guest-button {
    width: 100%;
    min-height: 56px;
    border: 1.8px solid rgba(92,200,130,0.30);
    border-radius: 18px;
    background: linear-gradient(90deg, rgba(255,255,255,0.96), rgba(224,245,234,0.88));
    color: var(--green-900);
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 14.5px;
    font-weight: 900;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    box-shadow: 0 16px 36px rgba(13,51,32,0.08);
    transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
}

.guest-button:hover {
    transform: translateY(-2px);
    border-color: var(--green-400);
    box-shadow: 0 20px 40px rgba(13,51,32,0.13);
}

.login-divider {
    display: flex;
    align-items: center;
    gap: 12px;
    margin: 14px 0 17px;
    color: var(--text-muted);
    font-size: 11px;
    font-weight: 900;
    letter-spacing: 1px;
    text-transform: uppercase;
}

.login-divider::before,
.login-divider::after {
    content: '';
    flex: 1;
    height: 1px;
    background: rgba(42,138,82,0.14);
}

.role-choice-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 10px;
    margin-bottom: 17px;
}

.role-choice {
    border: 1.5px solid rgba(42,138,82,0.14);
    background: #fff;
    color: var(--text-mid);
    border-radius: 15px;
    padding: 12px 10px;
    min-height: 82px;
    cursor: pointer;
    font-family: 'Plus Jakarta Sans', sans-serif;
    text-align: left;
    transition: all 0.18s ease;
}

.role-choice:hover,
.role-choice.active {
    border-color: var(--green-500);
    background: var(--green-50);
    box-shadow: 0 14px 26px rgba(13,51,32,0.08);
    transform: translateY(-1px);
}

.role-choice span {
    display: block;
    font-size: 21px;
    margin-bottom: 8px;
}

.role-choice strong {
    display: block;
    font-size: 11.5px;
    line-height: 1.3;
    color: var(--green-900);
}

.role-choice small {
    display: block;
    margin-top: 4px;
    font-size: 10.2px;
    color: var(--text-muted);
    font-weight: 700;
    line-height: 1.35;
}

.role-hint-box {
    margin-bottom: 16px;
    border: 1px solid rgba(42,138,82,0.14);
    border-radius: 14px;
    padding: 12px 14px;
    background: rgba(243,251,246,0.9);
    color: var(--text-muted);
    font-size: 12.5px;
    line-height: 1.55;
}

.login-input-wrap .password-eye {
    position: absolute;
    right: 10px;
    top: 50%;
    transform: translateY(-50%);
    height: 34px;
    min-width: 52px;
    border: none;
    border-radius: 999px;
    background: var(--green-50);
    color: var(--green-800);
    font-size: 11px;
    font-weight: 900;
    cursor: pointer;
}

.login-box.geoportal-login input[type="text"],
.login-box.geoportal-login input[type="email"],
.login-box.geoportal-login input[type="password"],
.login-box.geoportal-login select {
    height: 50px;
    border-radius: 16px !important;
    border: 1.5px solid rgba(42,138,82,0.17) !important;
    background: #f9fbfa;
    padding-left: 46px !important;
    color: var(--green-900);
    font-weight: 700;
}

.login-box.geoportal-login input:focus,
.login-box.geoportal-login select:focus {
    border-color: var(--green-500) !important;
    box-shadow: 0 0 0 4px rgba(92,200,130,0.12);
}

.login-submit.geoportal-submit {
    height: 56px;
    border-radius: 18px;
    background: linear-gradient(90deg, var(--green-800), #1f8f58, #31bd73);
    box-shadow: 0 18px 34px rgba(42,138,82,0.24);
}

.login-cancel.geoportal-cancel {
    margin-top: 12px;
    border-radius: 14px;
    border-color: rgba(42,138,82,0.18);
}

.login-help.geoportal-help {
    text-align: left;
    border-top: none;
    margin-top: 16px;
    padding: 14px 16px;
    border-radius: 16px;
    background: #f4f9f6;
    border: 1px solid rgba(42,138,82,0.13);
    line-height: 1.65;
}

.welcome-toast {
    position: fixed;
    right: 24px;
    bottom: 24px;
    max-width: 360px;
    z-index: 20000;
    background: rgba(13,51,32,0.96);
    color: #fff;
    border: 1px solid rgba(92,200,130,0.30);
    box-shadow: 0 22px 50px rgba(0,0,0,0.26);
    border-radius: 18px;
    padding: 15px 16px;
    font-size: 13px;
    line-height: 1.55;
}

.welcome-toast strong {
    display: block;
    color: var(--gold-light);
    margin-bottom: 3px;
}

.welcome-toast button {
    margin-top: 10px;
    width: 100%;
    height: 38px;
    border: none;
    border-radius: 12px;
    background: var(--green-400);
    color: var(--green-900);
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-weight: 900;
    cursor: pointer;
}

@media (max-width: 980px) {
    .login-box.geoportal-login {
        grid-template-columns: 1fr;
        width: min(94vw, 620px);
        margin: 24px auto;
    }

    .login-left-panel {
        min-height: 360px;
        padding: 38px 34px;
    }

    .login-brand-block {
        margin-bottom: 44px;
    }

    .login-right-panel {
        padding: 34px 24px;
    }
}

@media (max-width: 620px) {
    .login-feature-pills,
    .role-choice-grid {
        grid-template-columns: 1fr;
    }

    .login-left-content h2 {
        font-size: 34px;
    }

    .login-box.geoportal-login {
        border-radius: 22px;
    }
}



/* ============================================================
   REVISI LOGIN LAYAR PENUH - FIT SCREEN & SIMPEL
   ============================================================ */
body.has-login-modal {
    overflow: hidden;
}

body.has-login-modal .navbar,
body.has-login-modal .main {
    filter: blur(4px);
    pointer-events: none;
    user-select: none;
}

#loginModal {
    padding: clamp(12px, 2.5vh, 24px);
    align-items: center;
    justify-content: center;
}

.login-box.geoportal-login {
    width: min(1100px, calc(100vw - 32px));
    max-height: calc(100vh - 32px);
    min-height: 0;
    grid-template-columns: minmax(360px, 1fr) minmax(420px, 0.96fr);
}

.login-left-panel,
.login-right-panel {
    max-height: calc(100vh - 32px);
    overflow-y: auto;
}

.login-left-content h2 {
    font-size: clamp(34px, 4vw, 58px);
}

.auth-switch-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
    margin-bottom: 18px;
}

.auth-switch-btn {
    min-height: 48px;
    border-radius: 16px;
    border: 1.5px solid rgba(42,138,82,0.18);
    background: #ffffff;
    color: var(--green-800);
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 14px;
    font-weight: 900;
    cursor: pointer;
    transition: all 0.18s ease;
}

.auth-switch-btn:hover,
.auth-switch-btn.active {
    background: linear-gradient(90deg, var(--green-800), #1f8f58, #31bd73);
    color: #fff;
    box-shadow: 0 14px 26px rgba(42,138,82,0.20);
    border-color: transparent;
}

.login-divider.simple-divider {
    margin: 16px 0 14px;
}

.login-box.geoportal-login .auth-form {
    margin-top: 0;
}

.login-box.geoportal-login .login-label:first-of-type {
    margin-top: 4px;
}

@media (max-width: 980px) {
    #loginModal {
        padding: 12px;
        align-items: flex-start;
    }

    .login-box.geoportal-login {
        width: min(100%, 640px);
        max-height: calc(100vh - 24px);
        grid-template-columns: 1fr;
        margin: 0 auto;
    }

    .login-left-panel,
    .login-right-panel {
        max-height: none;
    }

    .login-left-panel {
        min-height: 300px;
        padding: 30px 26px;
    }

    .login-right-panel {
        padding: 28px 22px;
    }
}

@media (max-width: 620px) {
    .login-box.geoportal-login {
        width: calc(100vw - 16px);
        max-height: calc(100vh - 16px);
        border-radius: 22px;
    }

    .login-left-panel {
        min-height: 250px;
    }

    .login-brand-block {
        margin-bottom: 24px;
    }

    .login-left-content h2 {
        font-size: 34px;
        line-height: 1.08;
    }

    .login-left-content p {
        font-size: 14px;
        line-height: 1.6;
    }

    .auth-switch-row,
    .role-choice-grid,
    .login-feature-pills {
        grid-template-columns: 1fr;
    }
}



/* ============================================================
   LOGIN FUTURISTIK V3 - REVISI TAMPILAN
   ============================================================ */
#loginModal {
    padding: clamp(12px, 2vw, 24px);
    background:
        radial-gradient(circle at 15% 15%, rgba(92,200,130,0.18), transparent 24%),
        radial-gradient(circle at 85% 25%, rgba(92,200,130,0.12), transparent 20%),
        linear-gradient(135deg, rgba(3,18,11,0.96), rgba(9,39,24,0.96));
}

#loginModal::before {
    content: '';
    position: absolute;
    inset: 0;
    background-image:
        linear-gradient(rgba(92,200,130,0.05) 1px, transparent 1px),
        linear-gradient(90deg, rgba(92,200,130,0.05) 1px, transparent 1px);
    background-size: 28px 28px;
    mask-image: radial-gradient(circle at center, black, transparent 82%);
    pointer-events: none;
}

.login-box.future-login {
    position: relative;
    z-index: 1;
    width: min(1120px, calc(100vw - 36px));
    max-height: calc(100vh - 36px);
    min-height: 0;
    display: grid;
    grid-template-columns: minmax(360px, 1.02fr) minmax(420px, 0.98fr);
    border-radius: 30px;
    overflow: hidden;
    background: rgba(11, 36, 24, 0.84);
    border: 1px solid rgba(92,200,130,0.22);
    box-shadow:
        0 28px 90px rgba(0,0,0,0.42),
        inset 0 0 0 1px rgba(255,255,255,0.04);
    backdrop-filter: blur(18px);
}

.future-panel-left {
    position: relative;
    overflow: hidden;
    padding: 34px 30px 28px;
    background:
        radial-gradient(circle at top left, rgba(92,200,130,0.18), transparent 28%),
        linear-gradient(165deg, rgba(14,51,32,0.96), rgba(9,39,24,0.94));
    color: #fff;
}

.future-panel-left::before {
    content: '';
    position: absolute;
    inset: 20px;
    border-radius: 26px;
    border: 1px solid rgba(92,200,130,0.14);
    pointer-events: none;
}

.future-panel-left::after {
    content: '';
    position: absolute;
    width: 420px;
    height: 420px;
    right: -170px;
    bottom: -170px;
    border-radius: 50%;
    border: 1px solid rgba(92,200,130,0.16);
    background: radial-gradient(circle, rgba(92,200,130,0.10), transparent 62%);
    box-shadow: inset 0 0 40px rgba(92,200,130,0.08);
}

.future-brand {
    position: relative;
    z-index: 1;
    display: flex;
    align-items: center;
    gap: 14px;
    margin-bottom: 28px;
}

.future-brand img {
    width: 62px;
    height: 62px;
    object-fit: contain;
    border-radius: 18px;
    padding: 8px;
    background: rgba(255,255,255,0.10);
    border: 1px solid rgba(255,255,255,0.12);
    box-shadow: 0 14px 32px rgba(0,0,0,0.18);
}

.future-brand strong {
    display: block;
    font-size: 24px;
    line-height: 1.1;
    letter-spacing: -0.3px;
}

.future-brand span {
    display: block;
    margin-top: 5px;
    font-size: 13px;
    color: rgba(255,255,255,0.68);
    font-weight: 700;
    letter-spacing: 0.5px;
}

.future-chip {
    position: relative;
    z-index: 1;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    min-height: 36px;
    padding: 0 14px;
    border-radius: 999px;
    background: rgba(255,255,255,0.08);
    border: 1px solid rgba(92,200,130,0.20);
    color: var(--green-200);
    font-size: 11px;
    font-weight: 900;
    letter-spacing: 1px;
    text-transform: uppercase;
    margin-bottom: 18px;
}

.future-headline {
    position: relative;
    z-index: 1;
    font-size: clamp(38px, 4.3vw, 68px);
    line-height: 0.98;
    letter-spacing: -2.2px;
    font-weight: 900;
    max-width: 550px;
    margin-bottom: 16px;
}

.future-headline em {
    color: var(--green-300);
    font-style: normal;
    text-shadow: 0 0 18px rgba(92,200,130,0.16);
}

.future-desc {
    position: relative;
    z-index: 1;
    max-width: 520px;
    font-size: 15px;
    line-height: 1.72;
    color: rgba(255,255,255,0.74);
    margin-bottom: 24px;
}

.future-info-grid {
    position: relative;
    z-index: 1;
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
}

.future-info-card {
    min-height: 110px;
    border-radius: 20px;
    padding: 16px 14px;
    background: rgba(255,255,255,0.06);
    border: 1px solid rgba(255,255,255,0.10);
    box-shadow: inset 0 0 0 1px rgba(255,255,255,0.02);
}

.future-info-card .icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 38px;
    height: 38px;
    border-radius: 12px;
    background: rgba(92,200,130,0.16);
    color: #fff;
    font-size: 18px;
    margin-bottom: 10px;
}

.future-info-card strong {
    display: block;
    font-size: 13px;
    line-height: 1.35;
    margin-bottom: 4px;
}

.future-info-card span {
    display: block;
    font-size: 11.5px;
    line-height: 1.5;
    color: rgba(255,255,255,0.62);
}

.future-radar {
    position: relative;
    z-index: 1;
    margin-top: 22px;
    height: 144px;
    border-radius: 22px;
    border: 1px solid rgba(92,200,130,0.14);
    background:
        radial-gradient(circle at center, rgba(92,200,130,0.14), transparent 60%),
        linear-gradient(rgba(92,200,130,0.07) 1px, transparent 1px),
        linear-gradient(90deg, rgba(92,200,130,0.07) 1px, transparent 1px);
    background-size: auto, 20px 20px, 20px 20px;
    overflow: hidden;
}

.future-radar::before,
.future-radar::after {
    content: '';
    position: absolute;
    border-radius: 50%;
    border: 1px solid rgba(92,200,130,0.18);
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
}

.future-radar::before { width: 84px; height: 84px; }
.future-radar::after  { width: 132px; height: 132px; }

.future-radar-sweep {
    position: absolute;
    width: 58%;
    height: 2px;
    background: linear-gradient(90deg, rgba(92,200,130,0.0), rgba(92,200,130,0.85));
    top: 50%;
    left: 50%;
    transform-origin: left center;
    animation: radarSweep 6s linear infinite;
}

@keyframes radarSweep {
    from { transform: rotate(0deg); }
    to   { transform: rotate(360deg); }
}

.future-panel-right {
    position: relative;
    padding: 26px 24px;
    background:
        linear-gradient(180deg, rgba(248,252,249,0.98), rgba(236,246,240,0.96));
    overflow-y: auto;
}

.future-panel-right::before {
    content: '';
    position: absolute;
    top: -70px;
    right: -80px;
    width: 180px;
    height: 180px;
    border-radius: 50%;
    background: rgba(92,200,130,0.10);
}

.future-form-shell {
    position: relative;
    z-index: 1;
    background: rgba(255,255,255,0.70);
    border: 1px solid rgba(92,200,130,0.16);
    border-radius: 26px;
    padding: 24px 22px 20px;
    box-shadow: 0 20px 40px rgba(13,51,32,0.10);
    backdrop-filter: blur(18px);
}

.future-form-top {
    display: flex;
    justify-content: space-between;
    gap: 16px;
    align-items: flex-start;
    margin-bottom: 18px;
}

.future-form-kicker {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    min-height: 34px;
    padding: 0 12px;
    border-radius: 999px;
    background: rgba(92,200,130,0.10);
    border: 1px solid rgba(92,200,130,0.20);
    color: var(--green-800);
    font-size: 11px;
    font-weight: 900;
    letter-spacing: 0.9px;
    text-transform: uppercase;
    margin-bottom: 10px;
}

.future-form-title {
    color: var(--green-900);
    font-size: 34px;
    line-height: 1.05;
    font-weight: 900;
    letter-spacing: -0.8px;
    margin-bottom: 8px;
}

.future-form-subtitle {
    font-size: 13.6px;
    line-height: 1.65;
    color: var(--text-muted);
    max-width: 460px;
}

.future-status-box {
    min-width: 138px;
    padding: 12px 14px;
    border-radius: 18px;
    background: linear-gradient(135deg, rgba(14,51,32,0.96), rgba(42,138,82,0.92));
    color: #fff;
    box-shadow: 0 12px 28px rgba(13,51,32,0.18);
}

.future-status-box strong {
    display: block;
    font-size: 11px;
    letter-spacing: 1px;
    text-transform: uppercase;
    color: rgba(255,255,255,0.70);
    margin-bottom: 6px;
}

.future-status-box span {
    display: block;
    font-size: 14px;
    font-weight: 800;
    line-height: 1.4;
}

.future-action-grid {
    display: grid;
    grid-template-columns: 1fr 1fr 1fr;
    gap: 10px;
    margin-bottom: 14px;
}

.future-action-btn {
    min-height: 64px;
    border-radius: 18px;
    border: 1.5px solid rgba(92,200,130,0.16);
    background: #fff;
    padding: 12px 10px;
    text-align: left;
    font-family: 'Plus Jakarta Sans', sans-serif;
    cursor: pointer;
    transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
}

.future-action-btn:hover,
.future-action-btn.active {
    transform: translateY(-2px);
    border-color: var(--green-400);
    box-shadow: 0 16px 28px rgba(13,51,32,0.10);
    background: linear-gradient(180deg, #ffffff, #f6fbf8);
}

.future-action-btn strong {
    display: block;
    font-size: 13px;
    color: var(--green-900);
    margin-bottom: 4px;
}

.future-action-btn span {
    display: block;
    font-size: 11px;
    color: var(--text-muted);
    line-height: 1.4;
}

.future-action-btn .emoji {
    display: block;
    font-size: 20px;
    margin-bottom: 8px;
}

.future-guest-cta {
    width: 100%;
    min-height: 56px;
    border-radius: 18px;
    border: 1.5px solid rgba(92,200,130,0.25);
    background: linear-gradient(90deg, rgba(14,51,32,0.96), rgba(42,138,82,0.98));
    color: #fff;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 14px;
    font-weight: 900;
    letter-spacing: 0.3px;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    margin-bottom: 14px;
    box-shadow: 0 16px 32px rgba(13,51,32,0.16);
}

.future-guest-cta:hover {
    transform: translateY(-1px);
}

.future-toggle-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
    margin-bottom: 14px;
}

.future-toggle-btn {
    min-height: 46px;
    border-radius: 16px;
    border: 1.5px solid rgba(92,200,130,0.18);
    background: rgba(255,255,255,0.84);
    color: var(--green-800);
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 13px;
    font-weight: 900;
    cursor: pointer;
    transition: all 0.18s ease;
}

.future-toggle-btn.active,
.future-toggle-btn:hover {
    background: linear-gradient(90deg, var(--green-800), #1f8f58, #31bd73);
    color: #fff;
    border-color: transparent;
    box-shadow: 0 14px 24px rgba(42,138,82,0.18);
}

.future-divider {
    display: flex;
    align-items: center;
    gap: 10px;
    margin: 12px 0 14px;
    color: var(--text-muted);
    font-size: 10.5px;
    font-weight: 900;
    letter-spacing: 1.1px;
    text-transform: uppercase;
}

.future-divider::before,
.future-divider::after {
    content: '';
    flex: 1;
    height: 1px;
    background: rgba(42,138,82,0.14);
}

.future-panel-right .role-choice-grid {
    gap: 10px;
    margin-bottom: 14px;
}

.future-panel-right .role-choice {
    border-radius: 18px;
    min-height: 88px;
    padding: 12px 11px;
    background: rgba(255,255,255,0.84);
}

.future-panel-right .role-hint-box {
    margin-bottom: 14px;
    border-radius: 16px;
    background: rgba(243,251,246,0.9);
}

.future-panel-right .login-label {
    font-size: 12px;
    font-weight: 900;
    color: var(--green-900);
    margin-bottom: 7px;
}

.future-panel-right .login-input-wrap {
    margin-bottom: 14px;
}

.future-panel-right input[type="text"],
.future-panel-right input[type="email"],
.future-panel-right input[type="password"],
.future-panel-right select {
    height: 50px;
    border-radius: 15px !important;
    border: 1.5px solid rgba(42,138,82,0.18) !important;
    background: rgba(255,255,255,0.92) !important;
    color: var(--green-900);
    font-weight: 700;
}

.future-panel-right .geoportal-submit {
    margin-top: 4px;
    min-height: 54px;
    border-radius: 18px;
    background: linear-gradient(90deg, var(--green-800), #1f8f58, #31bd73);
    box-shadow: 0 16px 28px rgba(42,138,82,0.20);
}

.future-mini-note {
    margin-top: 14px;
    padding: 12px 14px;
    border-radius: 16px;
    background: rgba(255,255,255,0.74);
    border: 1px solid rgba(92,200,130,0.14);
    color: var(--text-muted);
    font-size: 12px;
    line-height: 1.6;
}

.future-panel-right .geoportal-help {
    margin-top: 14px;
    background: rgba(244,249,246,0.95);
    border: 1px solid rgba(42,138,82,0.13);
    border-radius: 16px;
    padding: 12px 14px;
}

.future-panel-right .geoportal-cancel {
    margin-top: 12px;
    border-radius: 16px;
}

@media (max-width: 980px) {
    .login-box.future-login {
        width: min(100%, 680px);
        max-height: calc(100vh - 24px);
        grid-template-columns: 1fr;
    }

    .future-panel-left,
    .future-panel-right {
        max-height: none;
    }

    .future-panel-left {
        padding: 28px 22px 22px;
    }

    .future-form-top {
        flex-direction: column;
    }

    .future-status-box {
        min-width: 0;
        width: 100%;
    }
}

@media (max-width: 640px) {
    #loginModal {
        padding: 8px;
    }

    .login-box.future-login {
        width: calc(100vw - 16px);
        max-height: calc(100vh - 16px);
        border-radius: 22px;
    }

    .future-headline {
        font-size: 34px;
        letter-spacing: -1.3px;
    }

    .future-desc {
        font-size: 13.5px;
    }

    .future-info-grid,
    .future-action-grid,
    .future-toggle-row,
    .future-panel-right .role-choice-grid {
        grid-template-columns: 1fr;
    }

    .future-radar {
        height: 110px;
    }

    .future-form-shell {
        padding: 18px 16px 16px;
        border-radius: 20px;
    }

    .future-form-title {
        font-size: 26px;
    }
}



/* ============================================================
   LOGIN V4 - KARTU KOMPAK, TIDAK KEPOTONG, WARNA HIJAU GELAP
   ============================================================ */
#loginModal {
    padding: 12px;
    background: rgba(4, 22, 11, 0.58);
    backdrop-filter: blur(6px);
}

#loginModal::before {
    content: '';
    position: absolute;
    inset: 0;
    background:
        radial-gradient(circle at 50% 20%, rgba(80, 153, 28, 0.18), transparent 30%),
        radial-gradient(circle at 50% 85%, rgba(24, 79, 36, 0.24), transparent 42%);
    pointer-events: none;
}

.login-box.simple-login-card {
    position: relative;
    z-index: 1;
    width: min(520px, calc(100vw - 24px));
    max-height: calc(100vh - 24px);
    overflow-y: auto;
    border-radius: 24px;
    background: #f8fbf8;
    box-shadow: 0 20px 60px rgba(0,0,0,0.32);
    border: 1px solid rgba(215,232,219,0.8);
}

.simple-login-top {
    position: relative;
    padding: 34px 28px 30px;
    border-radius: 24px 24px 0 0;
    background:
        radial-gradient(circle at 50% -10%, rgba(255,255,255,0.10), transparent 36%),
        linear-gradient(135deg, #5e8e09 0%, #325f0a 42%, #0f3a0b 100%);
    text-align: center;
    color: #fff;
    overflow: hidden;
}

.simple-login-top::before,
.simple-login-top::after {
    content: '';
    position: absolute;
    top: 12px;
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: rgba(255,255,255,0.28);
}

.simple-login-top::before { left: 18%; }
.simple-login-top::after  { right: 18%; }

.simple-login-icon {
    width: 62px;
    height: 62px;
    margin: 0 auto 12px;
    border-radius: 18px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 34px;
    background: rgba(255,255,255,0.10);
    border: 1px solid rgba(255,255,255,0.18);
    box-shadow: inset 0 0 0 1px rgba(255,255,255,0.03);
}

.simple-login-top h3 {
    margin: 0;
    font-size: 32px;
    line-height: 1.1;
    font-weight: 900;
    letter-spacing: -0.8px;
}

.simple-login-top p {
    margin: 10px auto 0;
    max-width: 320px;
    font-size: 14px;
    line-height: 1.6;
    color: rgba(255,255,255,0.82);
}

.simple-login-body {
    padding: 18px 28px 24px;
}

.simple-login-tabs {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0;
    padding: 5px;
    border-radius: 16px;
    background: #f1f7f2;
    border: 1px solid rgba(117,165,95,0.32);
    margin-bottom: 16px;
}

.simple-login-tab {
    min-height: 44px;
    border: none;
    border-radius: 12px;
    background: transparent;
    color: #587052;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 14px;
    font-weight: 900;
    cursor: pointer;
    transition: all 0.2s ease;
}

.simple-login-tab.active {
    background: linear-gradient(90deg, #5f960d, #103f0c);
    color: #fff;
    box-shadow: 0 10px 24px rgba(19, 67, 15, 0.18);
}

.simple-login-guest {
    width: 100%;
    min-height: 48px;
    border-radius: 14px;
    border: 1px solid rgba(117,165,95,0.45);
    background: #fff;
    color: #264826;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 14px;
    font-weight: 900;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    cursor: pointer;
    margin-bottom: 16px;
}

.simple-login-guest:hover {
    background: #f7fbf7;
}

.simple-login-divider {
    display: flex;
    align-items: center;
    gap: 12px;
    color: #7c967c;
    font-size: 11px;
    font-weight: 900;
    letter-spacing: 0.9px;
    text-transform: uppercase;
    margin: 0 0 16px;
}

.simple-login-divider::before,
.simple-login-divider::after {
    content: '';
    flex: 1;
    height: 1px;
    background: rgba(133,166,129,0.28);
}

.simple-login-body .auth-form {
    margin-top: 0;
}

.simple-role-select {
    margin-bottom: 14px;
}

.simple-role-select select {
    width: 100%;
    height: 48px;
    border-radius: 14px;
    border: 1px solid rgba(156,193,122,0.90);
    background: #fff;
    color: #18381f;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 14px;
    font-weight: 700;
    padding: 0 16px;
    outline: none;
}

.simple-login-body .login-label {
    display: block;
    margin-bottom: 8px;
    font-size: 13px;
    font-weight: 900;
    color: #223f24;
}

.simple-login-body .login-input-wrap {
    margin-bottom: 14px;
}

.simple-login-body .login-input-wrap i {
    left: 14px;
    color: #3c7647;
}

.simple-login-body input[type="text"],
.simple-login-body input[type="email"],
.simple-login-body input[type="password"],
.simple-login-body select {
    height: 50px;
    border-radius: 14px !important;
    border: 1px solid rgba(156,193,122,0.90) !important;
    background: #fff !important;
    color: #18381f;
    font-weight: 700;
}

.simple-login-body input:focus,
.simple-login-body select:focus {
    border-color: #7ca847 !important;
    box-shadow: 0 0 0 3px rgba(124,168,71,0.12) !important;
}

.simple-login-body .password-eye {
    border-radius: 12px;
    background: #eef6eb;
    color: #3c6b2c;
    font-weight: 800;
}

.simple-login-body .login-row {
    align-items: center;
    margin: 4px 0 16px;
}

.simple-login-body .login-row label,
.simple-login-body .login-row a,
.simple-login-body .login-row span {
    font-size: 13px;
}

.simple-login-submit {
    width: 100%;
    min-height: 46px;
    border: none;
    border-radius: 14px;
    background: linear-gradient(90deg, #5f960d, #103f0c);
    color: #fff;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 15px;
    font-weight: 900;
    letter-spacing: 0.3px;
    cursor: pointer;
    box-shadow: 0 12px 24px rgba(19, 67, 15, 0.18);
}

.simple-login-linkbox {
    margin-top: 14px;
    text-align: center;
    font-size: 13px;
    color: #7b8e7c;
}

.simple-login-linkbox button {
    border: none;
    background: transparent;
    color: #4e7f17;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 13px;
    font-weight: 900;
    cursor: pointer;
    padding: 0;
}

.simple-login-cancel {
    margin-top: 12px;
    width: 100%;
    min-height: 42px;
    border-radius: 12px;
    border: 1px solid rgba(202,223,204,0.9);
    background: #fff;
    color: #6d866f;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 14px;
    font-weight: 800;
    cursor: pointer;
}

.simple-login-demo {
    margin-top: 14px;
    padding-top: 14px;
    border-top: 1px solid rgba(133,166,129,0.24);
    text-align: center;
    color: #7d907f;
    font-size: 13px;
    line-height: 1.7;
}

.simple-login-demo strong {
    color: #244f25;
}

@media (max-width: 640px) {
    .login-box.simple-login-card {
        width: calc(100vw - 14px);
        max-height: calc(100vh - 14px);
        border-radius: 20px;
    }

    .simple-login-top {
        padding: 28px 18px 24px;
        border-radius: 20px 20px 0 0;
    }

    .simple-login-top h3 {
        font-size: 28px;
    }

    .simple-login-body {
        padding: 16px 16px 20px;
    }
}



/* ============================================================
   PROFIL & INFOGRAFIS REAL-TIME + TENTANG ANGGOTA
   ============================================================ */
.realtime-card {
    position: relative;
    overflow: hidden;
}

.realtime-card::after {
    content: '';
    position: absolute;
    right: -60px;
    top: -60px;
    width: 160px;
    height: 160px;
    border-radius: 50%;
    background: rgba(92,200,130,0.10);
    pointer-events: none;
}

.realtime-desc {
    color: var(--text-mid);
    font-size: 14px;
    line-height: 1.75;
    margin-bottom: 14px;
}

.infografis-realtime-strip {
    margin-top: 10px;
}

.realtime-admin-panel {
    background:
        radial-gradient(circle at 100% 0%, rgba(92,200,130,0.10), transparent 30%),
        #ffffff;
}

.compact-form-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px 12px;
}

.compact-form-grid .form-field label {
    font-size: 11.5px;
    margin-bottom: 5px;
}

.compact-form-grid .form-field input {
    min-height: 40px;
    padding: 9px 10px;
}

.compact-form-grid input:disabled {
    background: #eef4f0;
    cursor: not-allowed;
    color: #789083;
}

.about-layout-v2 {
    grid-template-columns: 0.95fr 1.15fr;
    align-items: start;
}

.about-text-v2 {
    background:
        radial-gradient(circle at 100% 0%, rgba(92,200,130,0.10), transparent 35%),
        var(--surface-2);
}

.about-text-v2 p {
    margin-bottom: 16px;
}

.team-panel {
    background: var(--surface-2);
    border: 1px solid var(--border);
    border-radius: var(--radius);
    padding: 22px;
    box-shadow: var(--shadow-card);
}

.about-member-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    margin-top: 0;
}

.member-card-v2 {
    display: grid;
    grid-template-columns: 82px 1fr;
    min-height: 132px;
}

.member-photo-v2 {
    height: auto;
    min-height: 132px;
    background: linear-gradient(135deg, var(--green-100), #fff8dc);
    position: relative;
    overflow: hidden;
}

.member-photo-v2 img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.member-photo-placeholder {
    width: 100%;
    height: 100%;
    display: grid;
    place-items: center;
    font-size: 30px;
    color: var(--green-700);
}

.member-card-v2 .member-body {
    padding: 12px 12px 13px;
}

.member-card-v2 .member-body strong {
    font-size: 12.5px;
    line-height: 1.35;
}

.member-card-v2 .member-body span {
    font-size: 11px;
}

.photo-file {
    color: var(--green-700) !important;
    font-weight: 700;
    margin-top: 4px;
    word-break: break-word;
}

@media (max-width: 1180px) {
    .about-layout-v2 {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 760px) {
    .compact-form-grid,
    .about-member-grid {
        grid-template-columns: 1fr;
    }
}



/* ============================================================
   REVISI V6: PROFIL & INFOGRAFIS FUTURISTIK, FOTO ANGGOTA, SCROLL
   ============================================================ */
html, body {
    min-height: 100%;
    overflow-x: hidden;
    overflow-y: auto;
}

body.has-login-modal {
    overflow: hidden;
}

.main {
    overflow-y: auto;
    scroll-snap-type: none !important;
    height: calc(100vh - var(--navbar-h));
}

.page-section {
    scroll-snap-align: none !important;
}

.section-body {
    overflow: visible !important;
}

#sec-kontak {
    min-height: calc(100vh - var(--navbar-h));
}

.future-section-body {
    position: relative;
    padding-bottom: 34px;
}

.future-section-header h1 {
    letter-spacing: -0.8px;
}

#sec-profil,
#sec-infografis {
    background:
        radial-gradient(circle at top right, rgba(92,200,130,0.20), transparent 32%),
        radial-gradient(circle at bottom left, rgba(13,51,32,0.08), transparent 35%),
        linear-gradient(180deg, #f6fbf8 0%, #eaf6ef 100%);
}

.future-profile-layout,
.future-info-dashboard {
    display: grid;
    grid-template-columns: minmax(0, 0.95fr) minmax(0, 1.05fr);
    gap: 18px;
    align-items: stretch;
}

.future-profile-hero,
.future-info-main,
.future-boundary-card,
.future-editor-card,
.future-gender-card,
.future-religion-card,
.team-panel-v3,
.about-text-v3 {
    position: relative;
    overflow: hidden;
    border-radius: 24px;
    border: 1px solid rgba(42,138,82,0.16);
    box-shadow: 0 18px 40px rgba(13,51,32,0.10);
}

.future-profile-hero,
.future-info-main {
    padding: 30px;
    background:
        radial-gradient(circle at 100% 0%, rgba(92,200,130,0.22), transparent 35%),
        linear-gradient(135deg, #0d3320, #164d30 62%, #0a2618);
    color: #fff;
}

.future-profile-hero h2,
.future-info-main h2 {
    font-size: clamp(34px, 4vw, 56px);
    line-height: 1.05;
    letter-spacing: -1.8px;
    margin: 18px 0 14px;
    font-weight: 900;
}

.future-profile-hero p,
.future-info-main p {
    max-width: 560px;
    color: rgba(255,255,255,0.72);
    font-size: 14.5px;
    line-height: 1.75;
}

.future-live-pill {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    min-height: 34px;
    padding: 0 13px;
    border-radius: 999px;
    background: rgba(255,255,255,0.10);
    border: 1px solid rgba(255,255,255,0.14);
    color: var(--green-200);
    font-size: 11px;
    font-weight: 900;
    letter-spacing: 1px;
    text-transform: uppercase;
}

.live-dot {
    width: 8px;
    height: 8px;
    border-radius: 999px;
    background: var(--green-400);
    box-shadow: 0 0 0 6px rgba(92,200,130,0.13);
}

.future-update-row {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 20px;
}

.future-update-row span,
.future-update-row strong {
    display: inline-flex;
    align-items: center;
    min-height: 34px;
    padding: 0 12px;
    border-radius: 999px;
    background: rgba(255,255,255,0.10);
    color: rgba(255,255,255,0.86);
    border: 1px solid rgba(255,255,255,0.12);
    font-size: 12px;
}

.future-profile-stats,
.future-info-cards {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
}

.future-stat-card {
    min-height: 142px;
    padding: 22px;
    border-radius: 22px;
    background: rgba(255,255,255,0.86);
    border: 1px solid rgba(42,138,82,0.14);
    box-shadow: 0 14px 30px rgba(13,51,32,0.08);
}

.future-stat-card.main-stat {
    background: linear-gradient(135deg, #ffffff, #e9f9ef);
}

.future-stat-card .stat-symbol {
    display: inline-flex;
    width: 42px;
    height: 42px;
    align-items: center;
    justify-content: center;
    border-radius: 14px;
    background: var(--green-100);
    margin-bottom: 13px;
}

.future-stat-card small,
.future-stat-card em {
    display: block;
    color: var(--text-muted);
    font-size: 11px;
    font-style: normal;
    font-weight: 800;
    letter-spacing: 0.7px;
    text-transform: uppercase;
}

.future-stat-card strong {
    display: block;
    color: var(--green-900);
    font-family: 'Lora', serif;
    font-size: 31px;
    line-height: 1;
    margin: 7px 0 5px;
}

.future-profile-lower,
.future-chart-grid {
    display: grid;
    grid-template-columns: 0.9fr 1.1fr;
    gap: 18px;
    margin-top: 18px;
}

.future-boundary-card,
.future-editor-card,
.future-gender-card,
.future-religion-card,
.team-panel-v3,
.about-text-v3 {
    background: rgba(255,255,255,0.86);
    padding: 24px;
}

.future-card-title {
    display: flex;
    align-items: center;
    gap: 8px;
    color: var(--green-900);
    font-size: 13px;
    font-weight: 900;
    letter-spacing: 1px;
    text-transform: uppercase;
    margin-bottom: 16px;
}

.future-boundary-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

.future-boundary-grid div {
    min-height: 96px;
    padding: 16px;
    border-radius: 18px;
    background: var(--green-50);
    border: 1px solid rgba(42,138,82,0.14);
}

.future-boundary-grid span {
    display: block;
    color: var(--green-600);
    font-size: 11px;
    font-weight: 900;
    letter-spacing: 1px;
    text-transform: uppercase;
    margin-bottom: 7px;
}

.future-boundary-grid strong {
    color: var(--green-900);
    font-size: 13.5px;
    line-height: 1.5;
}

.futuristic-form-grid input:disabled {
    background: #edf4ef;
    cursor: not-allowed;
}

.gender-bar-wrap {
    display: flex;
    height: 32px;
    border-radius: 999px;
    overflow: hidden;
    background: var(--green-100);
    border: 1px solid rgba(42,138,82,0.14);
    margin: 28px 0 16px;
}

.gender-bar.male {
    background: linear-gradient(90deg, #164d30, #2a8a52);
}

.gender-bar.female {
    background: linear-gradient(90deg, #5cc882, #b6e8cb);
}

.gender-legend {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    color: var(--text-muted);
    font-size: 12.5px;
    font-weight: 800;
}

.gender-legend i {
    display: inline-block;
    width: 10px;
    height: 10px;
    border-radius: 999px;
    background: var(--green-700);
    margin-right: 6px;
}

.gender-legend span:nth-child(2) i {
    background: var(--green-300);
}

.future-agama-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
}

.future-agama-grid .agama-item {
    padding: 14px;
    border-radius: 16px;
    background: var(--green-50);
    border: 1px solid rgba(42,138,82,0.13);
}

.about-layout-v3 {
    grid-template-columns: 0.9fr 1.2fr;
    align-items: start;
}

.team-grid-v6 {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
}

.team-card-v6 {
    grid-template-columns: 118px minmax(0, 1fr) !important;
    min-height: 158px !important;
}

.team-photo-v6 {
    position: relative !important;
    width: 118px !important;
    min-height: 158px !important;
    height: 158px !important;
    overflow: hidden !important;
    background: #f4f7f5 !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
}

.team-photo-v6 img {
    display: block !important;
    width: 165% !important;
    height: 165% !important;
    max-width: none !important;
    object-fit: contain !important;
    object-position: center center !important;
    transform: rotate(-90deg) scale(0.92) !important;
    transform-origin: center center !important;
    image-orientation: from-image !important;
}

.team-info-v6 {
    padding: 14px 14px !important;
}

.team-info-v6 strong {
    font-size: 13px !important;
    line-height: 1.3 !important;
}

.team-info-v6 span {
    font-size: 11px !important;
    line-height: 1.45 !important;
}

@media (max-width: 1100px) {
    .future-profile-layout,
    .future-info-dashboard,
    .future-profile-lower,
    .future-chart-grid,
    .about-layout-v3 {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 700px) {
    .future-profile-stats,
    .future-info-cards,
    .future-boundary-grid,
    .future-agama-grid,
    .team-grid-v6 {
        grid-template-columns: 1fr;
    }
}



/* ============================================================
   REVISI V7: NAV AKTIF, LAYANAN DATA, ANGGOTA KECIL
   ============================================================ */
:root { --navbar-h: 82px; }

.main {
    scroll-padding-top: 0;
    overflow-y: auto !important;
    height: calc(100vh - var(--navbar-h)) !important;
}

.page-section {
    min-height: calc(100vh - var(--navbar-h));
    scroll-snap-align: none !important;
}

#sec-profil .section-body,
#sec-infografis .section-body,
#sec-layanan .section-body,
#sec-tentang .section-body {
    padding-top: 32px;
    padding-bottom: 28px;
}

.future-profile-layout,
.future-info-dashboard {
    grid-template-columns: minmax(0, 0.95fr) minmax(0, 1.05fr) !important;
}

.future-profile-stats,
.future-info-cards {
    grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
}

.future-stat-card {
    min-height: 118px;
    padding: 18px;
}

.future-stat-card strong {
    font-size: 28px;
}

.future-info-main,
.future-profile-hero {
    min-height: 260px;
}

.future-chart-grid,
.future-profile-lower {
    grid-template-columns: 0.92fr 1.08fr !important;
}

.future-agama-grid,
.future-boundary-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
}

/* Layanan Data V7 */
.service-section-v7 {
    background:
        radial-gradient(circle at 96% 10%, rgba(92,200,130,0.20), transparent 30%),
        linear-gradient(180deg, #f7fcf9 0%, #eef8f2 100%);
}

.service-header-v7 {
    margin-bottom: 18px;
}

.service-subtitle-v7 {
    margin-top: 8px;
    max-width: 860px;
    color: var(--text-muted);
    font-size: 14px;
    line-height: 1.65;
}

.service-dashboard-v7 {
    display: grid;
    grid-template-columns: minmax(0, 0.98fr) minmax(0, 1.02fr);
    gap: 16px;
    margin-bottom: 14px;
}

.service-hero-v7 {
    min-height: 220px;
    padding: 24px;
    border-radius: 26px;
    color: #fff;
    background:
        radial-gradient(circle at 100% 0%, rgba(92,200,130,0.24), transparent 34%),
        linear-gradient(135deg, #0d3320, #164d30 62%, #0a2618);
    border: 1px solid rgba(255,255,255,0.12);
    box-shadow: 0 20px 42px rgba(13,51,32,0.14);
}

.service-hero-v7 h2 {
    max-width: 690px;
    margin: 16px 0 12px;
    font-size: clamp(28px, 3vw, 44px);
    line-height: 1.08;
    letter-spacing: -1.3px;
    font-weight: 900;
}

.service-hero-v7 p {
    max-width: 650px;
    color: rgba(255,255,255,0.72);
    font-size: 14px;
    line-height: 1.7;
}

.service-actions-v7 {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-top: 18px;
}

.service-action-main,
.service-action-secondary {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 42px;
    padding: 10px 16px;
    border-radius: 999px;
    border: 1px solid rgba(92,200,130,0.24);
    text-decoration: none;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-weight: 900;
    font-size: 12.5px;
    cursor: pointer;
}

.service-action-main {
    background: linear-gradient(90deg, var(--green-500), var(--green-400));
    color: var(--green-900);
}

.service-action-secondary {
    background: rgba(255,255,255,0.10);
    color: #fff;
}

.service-action-main.locked,
.service-action-secondary.locked {
    background: #e5ede8;
    color: #789083;
    cursor: not-allowed;
}

.service-metrics-v7 {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

.service-metric-v7 {
    min-height: 104px;
    padding: 16px;
    border-radius: 22px;
    background: rgba(255,255,255,0.88);
    border: 1px solid rgba(42,138,82,0.14);
    box-shadow: 0 12px 28px rgba(13,51,32,0.08);
}

.service-metric-v7 span {
    display: inline-grid;
    place-items: center;
    width: 36px;
    height: 36px;
    border-radius: 12px;
    background: var(--green-100);
    margin-bottom: 8px;
}

.service-metric-v7 small,
.service-metric-v7 em {
    display: block;
    color: var(--text-muted);
    font-size: 10.5px;
    font-style: normal;
    font-weight: 900;
    text-transform: uppercase;
    letter-spacing: 0.8px;
}

.service-metric-v7 strong {
    display: block;
    margin: 4px 0 2px;
    color: var(--green-900);
    font-family: 'Lora', serif;
    font-size: 25px;
    line-height: 1;
}

.service-tabs-v7 {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 10px;
    margin: 12px 0 14px;
}

.service-tab-v7 {
    min-height: 46px;
    border: 1px solid rgba(42,138,82,0.16);
    border-radius: 16px;
    background: rgba(255,255,255,0.92);
    color: var(--green-800);
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-weight: 900;
    font-size: 12.5px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    transition: all 0.18s ease;
}

.service-tab-v7.active,
.service-tab-v7:hover {
    background: linear-gradient(90deg, var(--green-800), var(--green-500));
    color: #fff;
    border-color: transparent;
    box-shadow: 0 12px 24px rgba(13,51,32,0.13);
}

.service-panel-wrap-v7 {
    border-radius: 26px;
    background: rgba(255,255,255,0.86);
    border: 1px solid rgba(42,138,82,0.14);
    box-shadow: 0 16px 34px rgba(13,51,32,0.09);
    overflow: hidden;
}

.service-panel-v7 {
    display: none;
    padding: 20px;
}

.service-panel-v7.active {
    display: block;
}

.service-panel-head-v7 {
    display: flex;
    gap: 14px;
    align-items: flex-start;
    margin-bottom: 16px;
}

.service-panel-head-v7 > span {
    display: inline-grid;
    place-items: center;
    width: 46px;
    height: 46px;
    border-radius: 16px;
    background: var(--green-100);
    flex-shrink: 0;
}

.service-panel-head-v7 h3 {
    color: var(--green-900);
    font-size: 18px;
    margin-bottom: 4px;
}

.service-panel-head-v7 p {
    color: var(--text-muted);
    font-size: 13px;
    line-height: 1.6;
}

.service-analysis-grid-v7,
.service-feature-grid-v7,
.service-role-grid-v7 {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 14px;
}

.service-feature-grid-v7 {
    grid-template-columns: repeat(3, minmax(0, 1fr));
}

.service-table-card-v7,
.service-feature-grid-v7 > div,
.service-role-grid-v7 > div,
.service-access-card-v7 {
    border-radius: 18px;
    background: var(--green-50);
    border: 1px solid rgba(42,138,82,0.13);
    padding: 16px;
}

.service-table-card-v7 h4 {
    color: var(--green-900);
    margin-bottom: 10px;
    font-size: 14px;
}

.service-feature-grid-v7 i {
    display: inline-grid;
    place-items: center;
    width: 38px;
    height: 38px;
    border-radius: 12px;
    background: #fff;
    color: var(--green-700);
    margin-bottom: 10px;
    font-size: 18px;
}

.service-feature-grid-v7 strong,
.service-role-grid-v7 strong {
    display: block;
    color: var(--green-900);
    font-size: 13px;
    margin-bottom: 5px;
}

.service-feature-grid-v7 p,
.service-role-grid-v7 span,
.service-access-card-v7 p {
    color: var(--text-muted);
    font-size: 12.5px;
    line-height: 1.6;
}

.service-status-v7 {
    margin-top: 14px;
}

/* Tentang dan anggota kelompok V7 */
.about-layout-v3 {
    display: grid !important;
    grid-template-columns: minmax(0, 0.95fr) minmax(0, 1.05fr) !important;
    gap: 18px;
    align-items: start;
}

.about-text-v3,
.team-panel-v3 {
    padding: 22px !important;
}

.team-panel-v3 {
    max-height: none;
}

.team-grid-v6 {
    display: grid !important;
    grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
    gap: 10px !important;
    margin-top: 0 !important;
}

.team-card-v6 {
    display: grid !important;
    grid-template-columns: 62px minmax(0, 1fr) !important;
    min-height: 78px !important;
    border-radius: 16px !important;
}

.team-photo-v6 {
    width: 62px !important;
    min-height: 78px !important;
    height: 78px !important;
    border-radius: 0 !important;
}

.team-photo-v6 img,
.team-photo-placeholder {
    width: 100% !important;
    height: 100% !important;
    object-fit: cover !important;
}

.team-photo-placeholder {
    font-size: 22px !important;
}

.team-info-v6 {
    padding: 10px 11px !important;
}

.team-info-v6 strong {
    font-size: 11.8px !important;
    line-height: 1.25 !important;
    margin-bottom: 3px !important;
}

.team-info-v6 span {
    font-size: 10.5px !important;
    line-height: 1.35 !important;
}

@media (max-width: 1100px) {
    .future-profile-layout,
    .future-info-dashboard,
    .future-profile-lower,
    .future-chart-grid,
    .about-layout-v3,
    .service-dashboard-v7 {
        grid-template-columns: 1fr !important;
    }
}

@media (max-width: 760px) {
    .future-profile-stats,
    .future-info-cards,
    .future-boundary-grid,
    .future-agama-grid,
    .team-grid-v6,
    .service-metrics-v7,
    .service-tabs-v7,
    .service-analysis-grid-v7,
    .service-feature-grid-v7,
    .service-role-grid-v7 {
        grid-template-columns: 1fr !important;
    }
}


/* ============================================================
   REVISI PERMINTAAN WORD: Login, Profil, Peta, Layanan, Tentang, Kontak
   ============================================================ */
.simple-login-guide {
    margin-top: 14px;
    padding-top: 14px;
    border-top: 1px solid rgba(133,166,129,0.24);
    text-align: center;
}

.simple-login-guide a {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    width: 100%;
    min-height: 42px;
    border-radius: 13px;
    background: #edf8ef;
    border: 1px solid rgba(42,138,82,0.22);
    color: var(--green-900);
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 13px;
    font-weight: 900;
    text-decoration: none;
}

.simple-login-guide span {
    display: block;
    margin-top: 8px;
    color: #7d907f;
    font-size: 12px;
    line-height: 1.5;
}

#sec-profil .future-profile-hero {
    min-height: 220px !important;
    padding: 24px !important;
}

#sec-profil .future-profile-hero h2 {
    font-size: clamp(30px, 3.2vw, 46px) !important;
}

#sec-profil .future-stat-card {
    min-height: 104px !important;
    padding: 16px !important;
}

.future-vision-doc-card {
    position: relative;
    overflow: hidden;
    border-radius: 24px;
    border: 1px solid rgba(42,138,82,0.16);
    box-shadow: 0 18px 40px rgba(13,51,32,0.10);
    background: rgba(255,255,255,0.90);
    padding: 24px;
}

.vision-box,
.mission-box {
    border-radius: 18px;
    background: var(--green-50);
    border: 1px solid rgba(42,138,82,0.14);
    padding: 16px 18px;
    margin-bottom: 14px;
}

.vision-box span,
.mission-box span,
.profile-doc-title {
    display: flex;
    align-items: center;
    gap: 8px;
    color: var(--green-800);
    font-size: 11px;
    font-weight: 900;
    letter-spacing: 1px;
    text-transform: uppercase;
    margin-bottom: 8px;
}

.vision-box p,
.mission-box ol {
    margin: 0;
    color: var(--text-mid);
    font-size: 13px;
    line-height: 1.65;
}

.mission-box ol {
    padding-left: 18px;
}

.mission-box li {
    margin-bottom: 5px;
}

.profile-doc-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
}

.profile-doc-grid figure {
    margin: 0;
    overflow: hidden;
    border-radius: 16px;
    border: 1px solid rgba(42,138,82,0.14);
    background: #fff;
}

.profile-doc-grid img,
.profile-doc-placeholder {
    width: 100%;
    height: 122px;
}

.profile-doc-grid img {
    display: block;
    object-fit: cover;
}

.profile-doc-placeholder {
    display: none;
    place-items: center;
    text-align: center;
    padding: 10px;
    background: linear-gradient(135deg, var(--green-100), #f8fff9);
    color: var(--green-800);
    font-size: 10.5px;
    font-weight: 800;
    line-height: 1.45;
}

.profile-doc-grid figcaption {
    padding: 9px 10px;
    color: var(--green-900);
    font-size: 11.5px;
    font-weight: 900;
}

.profile-doc-title-under-boundary {
    margin-top: 22px;
}

.profile-doc-grid-boundary {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}

.profile-doc-grid-boundary img,
.profile-doc-grid-boundary .profile-doc-placeholder {
    height: 150px;
}

@media (max-width: 760px) {
    .profile-doc-grid-boundary {
        grid-template-columns: 1fr;
    }
}    
    
.map-query-center-panel {
    position: absolute !important;
    z-index: 1000;
    top: 18px;
    right: 18px;
    left: auto;
    transform: none;
    width: 420px;
    max-width: calc(100% - 390px);
    background: rgba(7, 29, 18, 0.88);
    color: #fff;
    border-radius: 18px;
    padding: 12px;
    border: 1px solid rgba(92,200,130,0.22);
    box-shadow: 0 16px 38px rgba(0,0,0,0.28);
    backdrop-filter: blur(14px);
    font-family: 'Plus Jakarta Sans', sans-serif;
}

.map-query-center-head {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    color: var(--green-200);
    font-size: 12.5px;
    font-weight: 900;
    letter-spacing: 1px;
    text-transform: uppercase;
    margin-bottom: 7px;
}

.map-query-center-grid {
    display: grid;
    grid-template-columns: 1.2fr 0.8fr;
    gap: 6px;
}

.map-query-center-actions {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 6px;
}

.map-query-center-panel .map-panel-mini-btn {
    margin-top: 6px;
}

.kontak-map-card {
    background: rgba(255,255,255,0.92);
    border: 1px solid rgba(92,200,130,0.18);
    border-radius: 24px;
    padding: 18px;
    box-shadow: 0 18px 40px rgba(0,0,0,0.14);
}

.kontak-map-card h3 {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 0 0 14px;
    color: var(--green-900);
    font-size: 16px;
    font-weight: 900;
}

.kontak-map-frame {
    height: 260px;
    overflow: hidden;
    border-radius: 18px;
    border: 1px solid rgba(42,138,82,0.18);
    background: #e9f3ec;
}

.kontak-map-frame iframe {
    width: 100%;
    height: 100%;
    border: 0;
}

.kontak-map-note {
    margin-top: 12px;
    color: var(--text-mid);
    font-size: 13px;
    line-height: 1.65;
}

.team-card-v6 {
    grid-template-columns: 120px minmax(0, 1fr) !important;
    min-height: 170px !important;
}

.team-photo-v6 {
    width: 120px !important;
    min-height: 170px !important;
    height: 170px !important;
    overflow: hidden !important;
    background: #f4f7f5 !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    padding: 6px !important;
}

.team-photo-v6 img {
    width: 100% !important;
    height: 100% !important;
    max-width: 100% !important;
    object-fit: contain !important;
    object-position: center top !important;
    transform: none !important;
}

.team-photo-placeholder {
    width: 100% !important;
    height: 100% !important;
}

.team-info-v6 {
    padding: 14px 14px !important;
}

.team-info-v6 strong {
    font-size: 13px !important;
    line-height: 1.3 !important;
}

.team-info-v6 span {
    font-size: 11px !important;
    line-height: 1.45 !important;
}

@media (max-width: 960px) {
    .map-query-center-panel {
        top: 76px;
        right: 14px;
        left: 14px;
        width: auto;
        max-width: none;
        transform: none;
    }
}

@media (max-width: 760px) {
    .team-card-v6 {
        grid-template-columns: 96px minmax(0, 1fr) !important;
        min-height: 138px !important;
    }

    .team-photo-v6 {
        width: 96px !important;
        min-height: 138px !important;
        height: 138px !important;
    }

    .team-photo-v6 img {
        width: 160% !important;
        height: 160% !important;
        transform: rotate(-90deg) scale(0.90) !important;
    }
}
    


/* ============================================================
   FINAL REVISI: POLISH FUTURISTIK + FOTO ANGGOTA + QUERY PETA
   Catatan: hanya memperkuat tampilan, tidak mengubah data/warna/logo.
   ============================================================ */
:root {
    --siforta-glow-soft: 0 0 32px rgba(92,200,130,0.16);
    --siforta-glow-strong: 0 0 42px rgba(92,200,130,0.26);
}

body {
    background:
        radial-gradient(circle at 12% 8%, rgba(92,200,130,0.16), transparent 34%),
        radial-gradient(circle at 88% 18%, rgba(42,138,82,0.13), transparent 32%),
        linear-gradient(180deg, #062516 0%, #eaf4ee 34%, #f7fbf8 100%) !important;
}

.navbar {
    background: rgba(7, 48, 29, 0.94) !important;
    border-bottom: 1px solid rgba(92,200,130,0.22) !important;
    box-shadow: 0 18px 40px rgba(0,0,0,0.20) !important;
    backdrop-filter: blur(18px) saturate(140%) !important;
}

.brand-logo,
.nav-role-badge,
.logout-btn,
.nav-links a.active,
.nav-links a:hover {
    box-shadow: var(--siforta-glow-soft) !important;
}

.search-bar,
.nav-links a,
.nav-role-badge,
.logout-btn {
    border: 1px solid rgba(255,255,255,0.10) !important;
}

.page-section .section-body,
.future-profile-hero,
.future-boundary-card,
.future-vision-doc-card,
.future-info-dashboard,
.future-gender-card,
.future-religion-card,
.service-dashboard-v7,
.about-text-v3,
.team-panel-v3,
.kontak-map-card {
    position: relative;
    overflow: hidden;
    border: 1px solid rgba(42,138,82,0.16) !important;
    box-shadow: 0 24px 56px rgba(13,51,32,0.12), inset 0 1px 0 rgba(255,255,255,0.50) !important;
}

.page-section .section-body::before,
.future-profile-hero::before,
.future-boundary-card::before,
.future-vision-doc-card::before,
.service-dashboard-v7::before,
.team-panel-v3::before,
.about-text-v3::before {
    content: '';
    position: absolute;
    inset: 0;
    pointer-events: none;
    background:
        linear-gradient(135deg, rgba(255,255,255,0.38), transparent 28%),
        radial-gradient(circle at 12% 12%, rgba(92,200,130,0.12), transparent 26%);
    opacity: 0.78;
}

.section-header h1,
.future-profile-hero h2,
.service-hero-v7 h2,
.about-text-v3 h2 {
    text-shadow: 0 10px 28px rgba(13,51,32,0.16) !important;
}

.future-stat-card,
.future-boundary-grid div,
.vision-box,
.mission-box,
.profile-doc-grid figure,
.service-action-card-v7,
.service-metric-card-v7,
.team-card-v6 {
    position: relative;
    border: 1px solid rgba(42,138,82,0.15) !important;
    box-shadow: 0 14px 32px rgba(13,51,32,0.08) !important;
    transition: transform 0.22s ease, box-shadow 0.22s ease, border-color 0.22s ease;
}

.future-stat-card:hover,
.future-boundary-grid div:hover,
.profile-doc-grid figure:hover,
.service-action-card-v7:hover,
.service-metric-card-v7:hover,
.team-card-v6:hover {
    transform: translateY(-3px);
    border-color: rgba(92,200,130,0.38) !important;
    box-shadow: 0 20px 42px rgba(13,51,32,0.14), var(--siforta-glow-soft) !important;
}

.map-wrapper {
    border: 1px solid rgba(92,200,130,0.26) !important;
    box-shadow: 0 26px 70px rgba(0,0,0,0.34), var(--siforta-glow-soft) !important;
}

.map-layer-panel.leaflet-control,
.map-query-center-panel,
.legend {
    border: 1px solid rgba(92,200,130,0.26) !important;
    box-shadow: 0 18px 44px rgba(0,0,0,0.34), inset 0 1px 0 rgba(255,255,255,0.08) !important;
    backdrop-filter: blur(18px) saturate(135%) !important;
}

.map-query-center-panel {
    width: 500px !important;
    max-width: min(500px, calc(100% - 410px)) !important;
    background:
        linear-gradient(180deg, rgba(7, 29, 18, 0.94), rgba(6, 37, 22, 0.90)) !important;
}

.map-query-center-panel::before,
.map-layer-panel.leaflet-control::before,
.legend::before {
    content: '';
    position: absolute;
    inset: 0;
    pointer-events: none;
    border-radius: inherit;
    background: linear-gradient(135deg, rgba(255,255,255,0.10), transparent 35%);
}

.map-query-center-grid {
    grid-template-columns: 1fr 0.82fr !important;
}

.map-panel-input,
.map-panel-select,
.map-panel-mini-btn,
.service-tab-v7,
.auth-btn,
.btn-primary,
.btn-secondary {
    transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease !important;
}

.map-panel-input:focus,
.map-panel-select:focus {
    outline: none !important;
    border-color: rgba(92,200,130,0.65) !important;
    box-shadow: 0 0 0 3px rgba(92,200,130,0.13), var(--siforta-glow-soft) !important;
}

.map-panel-mini-btn:hover,
.service-tab-v7:hover,
.auth-btn:hover,
.btn-primary:hover,
.btn-secondary:hover {
    transform: translateY(-1px);
    box-shadow: var(--siforta-glow-soft) !important;
}

.map-query-results {
    max-height: 178px !important;
    scrollbar-width: thin;
}

.map-result-btn {
    display: block;
    border-radius: 14px !important;
    border-color: rgba(92,200,130,0.20) !important;
}

.map-result-type {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    margin-right: 6px;
    padding: 2px 7px;
    border-radius: 999px;
    background: rgba(92,200,130,0.16);
    color: var(--green-200);
    font-size: 10px;
    font-weight: 900;
    letter-spacing: 0.4px;
    text-transform: uppercase;
}

/* Foto anggota: otomatis tegak jika file foto masih terbaca landscape. */
.team-grid-v6 {
    gap: 14px !important;
}

.team-card-v6 {
    grid-template-columns: 142px minmax(0, 1fr) !important;
    min-height: 188px !important;
    background: rgba(255,255,255,0.92) !important;
    overflow: hidden !important;
}

.team-photo-v6 {
    position: relative !important;
    width: 142px !important;
    min-height: 188px !important;
    height: 188px !important;
    overflow: hidden !important;
    padding: 8px !important;
    background:
        linear-gradient(180deg, rgba(244,247,245,0.96), rgba(238,245,241,0.96)) !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
}

.team-photo-v6 img {
    display: block !important;
    max-width: none !important;
    object-fit: contain !important;
    object-position: center center !important;
    transform-origin: center center !important;
    image-orientation: from-image !important;
}

.team-photo-v6 img.member-photo-landscape {
    width: 180px !important;
    height: 126px !important;
    transform: rotate(-90deg) scale(0.96) !important;
}

.team-photo-v6 img.member-photo-portrait {
    width: 100% !important;
    height: 100% !important;
    transform: none !important;
}

.team-photo-placeholder {
    display: none !important;
    width: 100% !important;
    height: 100% !important;
    place-items: center !important;
}

.team-photo-v6 img[style*="display: none"] + .team-photo-placeholder {
    display: grid !important;
}

.team-info-v6 {
    padding: 20px 18px !important;
    align-self: center !important;
}

.team-info-v6 strong {
    display: block !important;
    font-size: 14px !important;
    line-height: 1.35 !important;
    margin-bottom: 5px !important;
}

.team-info-v6 span {
    display: block !important;
    font-size: 12px !important;
    line-height: 1.55 !important;
}

@media (max-width: 1100px) {
    .map-query-center-panel {
        top: 76px !important;
        right: 14px !important;
        left: 14px !important;
        width: auto !important;
        max-width: none !important;
        transform: none !important;
    }
}

@media (max-width: 760px) {
    .map-query-center-grid,
    .map-query-center-actions {
        grid-template-columns: 1fr !important;
    }

    .team-card-v6 {
        grid-template-columns: 112px minmax(0, 1fr) !important;
        min-height: 158px !important;
    }

    .team-photo-v6 {
        width: 112px !important;
        min-height: 158px !important;
        height: 158px !important;
        padding: 6px !important;
    }

    .team-photo-v6 img.member-photo-landscape {
        width: 154px !important;
        height: 108px !important;
        transform: rotate(-90deg) scale(0.96) !important;
    }
}


/* ============================================================
   PATCH 2026-06 NATURE CYBER FINAL - NAV TIDAK KEPOTONG, SINGLE SCROLL, DOKUMENTASI AMAN
   ============================================================ */
html, body {
    height: auto !important;
    min-height: 100%;
    overflow-x: hidden !important;
    overflow-y: auto !important;
}
body {
    position: relative;
    background:
        radial-gradient(circle at 50% -10%, rgba(92,200,130,0.08), transparent 28%),
        linear-gradient(180deg, #f4f9f6 0%, #edf6f0 100%) !important;
}
body::before,
body::after {
    content: '';
    position: fixed;
    inset: 0;
    pointer-events: none;
    z-index: 0;
}
body::before {
    background-image:
        linear-gradient(rgba(92,200,130,0.022) 1px, transparent 1px),
        linear-gradient(90deg, rgba(92,200,130,0.022) 1px, transparent 1px);
    background-size: 40px 40px;
    mask-image: radial-gradient(circle at center, black, transparent 86%);
}
body::after {
    background:
        radial-gradient(circle at 12% 24%, rgba(92,200,130,0.09), transparent 18%),
        radial-gradient(circle at 88% 18%, rgba(240,217,138,0.06), transparent 14%),
        radial-gradient(circle at 78% 78%, rgba(92,200,130,0.06), transparent 18%);
}
.main {
    margin-top: 126px !important;
    height: auto !important;
    min-height: calc(100vh - 126px) !important;
    overflow: visible !important;
    position: relative;
    z-index: 1;
}
.page-section {
    position: relative;
    scroll-margin-top: 136px;
}
.page-section::before {
    content: '';
    position: absolute;
    top: 0;
    left: 50%;
    transform: translateX(-50%);
    width: min(1180px, calc(100% - 60px));
    height: 1px;
    background: linear-gradient(90deg, transparent, rgba(42,138,82,0.14), transparent);
    pointer-events: none;
}
.section-body {
    max-width: 1560px;
    width: 100%;
    margin: 0 auto;
}
.navbar {
    top: 8px !important;
    left: 16px !important;
    right: 16px !important;
    width: auto !important;
    height: auto !important;
    min-height: 94px !important;
    padding: 14px 18px !important;
    border-radius: 26px !important;
    gap: 16px !important;
    background: linear-gradient(90deg, rgba(13,51,32,0.97), rgba(13,51,32,0.95)) !important;
    backdrop-filter: blur(16px);
    border: 1px solid rgba(92,200,130,0.16) !important;
    box-shadow: 0 22px 54px rgba(0,0,0,0.18), inset 0 0 0 1px rgba(255,255,255,0.03) !important;
    overflow: visible !important;
}
.navbar::before {
    content: '';
    position: absolute;
    inset: 0;
    border-radius: inherit;
    pointer-events: none;
    background: linear-gradient(135deg, rgba(255,255,255,0.06), transparent 26%, rgba(92,200,130,0.03));
}
.navbar::after {
    content: '';
    position: absolute;
    left: 26px;
    right: 26px;
    bottom: -1px;
    height: 1px;
    background: linear-gradient(90deg, transparent, rgba(92,200,130,0.40), transparent);
}
.nav-right {
    display: grid !important;
    grid-template-columns: minmax(260px, 380px) minmax(0, 1fr) !important;
    grid-template-areas:
        'search links'
        'search auth';
    align-items: center !important;
    gap: 10px 14px !important;
    width: 100% !important;
    min-width: 0 !important;
}
.site-search {
    grid-area: search;
    width: 100% !important;
    max-width: 100% !important;
    align-self: center;
}
.nav-links {
    grid-area: links;
    display: flex !important;
    align-items: center !important;
    justify-content: flex-start !important;
    gap: 10px !important;
    min-width: 0 !important;
    overflow-x: auto !important;
    overflow-y: hidden !important;
    scrollbar-width: none;
    padding-bottom: 4px !important;
}
.nav-links::-webkit-scrollbar { display: none !important; }
.nav-user-actions {
    grid-area: auth;
    display: flex !important;
    align-items: center !important;
    justify-content: flex-end !important;
    gap: 10px !important;
    min-width: 0;
    overflow-x: auto;
    scrollbar-width: none;
    padding-bottom: 2px;
}
.nav-user-actions::-webkit-scrollbar { display: none !important; }
.nav-links a,
.nav-user-actions a {
    position: relative;
    flex-shrink: 0;
    min-height: 44px;
    padding: 10px 15px;
    border-radius: 13px;
    white-space: nowrap;
}
.nav-links a::after,
.nav-user-actions a::after {
    content: '';
    position: absolute;
    left: 14px;
    right: 14px;
    bottom: 6px;
    height: 2px;
    border-radius: 999px;
    background: linear-gradient(90deg, var(--green-300), var(--gold-light));
    transform: scaleX(0);
    transform-origin: center;
    transition: transform 0.22s ease;
}
.nav-links a:hover::after,
.nav-links a.active::after,
.nav-user-actions a:hover::after { transform: scaleX(1); }
.nav-auth {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    white-space: nowrap !important;
    max-width: 100% !important;
}
.nav-auth-role {
    background: linear-gradient(135deg, rgba(255,255,255,0.12), rgba(92,200,130,0.18)) !important;
    border: 1px solid rgba(92,200,130,0.22) !important;
    box-shadow: 0 12px 26px rgba(13,51,32,0.14) !important;
}
.nav-auth.logout {
    background: linear-gradient(135deg, rgba(255,255,255,0.13), rgba(240,217,138,0.24)) !important;
    color: var(--gold-light) !important;
    border: 1px solid rgba(240,217,138,0.24) !important;
    box-shadow: 0 14px 28px rgba(13,51,32,0.16) !important;
}
.nav-auth.logout:hover {
    transform: translateY(-2px);
    box-shadow: 0 18px 34px rgba(13,51,32,0.22) !important;
}
.hero-text,
.future-profile-hero,
.future-info-main,
.future-boundary-card,
.future-editor-card,
.future-gender-card,
.future-religion-card,
.future-vision-doc-card,
.team-panel-v3,
.about-text-v3,
.map-wrapper,
.card,
.upgrade-card,
.service-card-v7,
.service-panel-v7 {
    position: relative;
    overflow: hidden;
}
.hero-text::after,
.future-profile-hero::after,
.future-info-main::after,
.future-boundary-card::after,
.future-vision-doc-card::after,
.map-wrapper::after {
    content: '';
    position: absolute;
    inset: 0;
    border-radius: inherit;
    pointer-events: none;
    background: linear-gradient(135deg, rgba(255,255,255,0.05), transparent 34%, rgba(92,200,130,0.04));
    mix-blend-mode: screen;
}
#sec-home::after,
#sec-profil::after,
#sec-infografis::after,
#sec-peta::after {
    content: '';
    position: absolute;
    width: 360px;
    height: 360px;
    border-radius: 50%;
    border: 1px solid rgba(92,200,130,0.08);
    box-shadow: inset 0 0 80px rgba(92,200,130,0.05);
    pointer-events: none;
    z-index: 1;
}
#sec-home::after { right: -120px; top: 110px; }
#sec-profil::after { left: -140px; bottom: 50px; }
#sec-infografis::after { right: -140px; top: 64px; }
#sec-peta::after { left: -160px; bottom: 60px; }
.future-profile-hero,
.future-info-main,
.future-boundary-card,
.future-editor-card,
.future-gender-card,
.future-religion-card,
.future-vision-doc-card,
.team-panel-v3,
.about-text-v3,
.card,
.upgrade-card,
.service-card-v7,
.service-panel-v7 {
    box-shadow: 0 20px 48px rgba(13,51,32,0.10);
}
.future-stat-card,
.info-metric,
.member-card,
.team-card-v6,
.profile-doc-grid figure,
.card,
.upgrade-card {
    transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
}
.future-stat-card:hover,
.info-metric:hover,
.member-card:hover,
.team-card-v6:hover,
.profile-doc-grid figure:hover,
.card:hover,
.upgrade-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 24px 44px rgba(13,51,32,0.14);
    border-color: rgba(92,200,130,0.24);
}
.profile-doc-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
}
.profile-doc-grid figure {
    background: rgba(255,255,255,0.92);
    border-radius: 18px;
    box-shadow: 0 16px 34px rgba(13,51,32,0.08);
}
.profile-doc-grid img,
.profile-doc-placeholder {
    width: 100%;
    height: 180px;
}
.profile-doc-grid img {
    display: block;
    object-fit: cover;
    background: linear-gradient(135deg, var(--green-100), #f8fff9);
}
.profile-doc-placeholder {
    min-height: 180px;
    font-size: 11px;
    letter-spacing: 0.2px;
    background: linear-gradient(135deg, rgba(224,245,234,0.92), rgba(248,255,249,0.92));
}
.profile-doc-grid figcaption {
    padding: 12px 13px;
    font-size: 13px;
    font-weight: 800;
}
.music-dock {
    position: fixed;
    right: 22px;
    bottom: 20px;
    z-index: 10040;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px;
    border-radius: 18px;
    background: rgba(13,51,32,0.88);
    border: 1px solid rgba(92,200,130,0.20);
    box-shadow: 0 20px 48px rgba(0,0,0,0.28);
    backdrop-filter: blur(14px);
}
.music-btn {
    min-height: 42px;
    border: 1px solid rgba(92,200,130,0.16);
    background: rgba(255,255,255,0.08);
    color: #fff;
    border-radius: 13px;
    padding: 0 14px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 12.5px;
    font-weight: 900;
    cursor: pointer;
    transition: transform .18s ease, box-shadow .18s ease, background .18s ease;
}
.music-btn:hover {
    transform: translateY(-2px);
    background: rgba(255,255,255,0.14);
    box-shadow: 0 12px 24px rgba(0,0,0,0.18);
}
.music-btn.primary,
.music-btn.is-playing {
    background: linear-gradient(135deg, rgba(92,200,130,0.28), rgba(92,200,130,0.18));
    color: var(--green-100);
}
.music-btn.is-muted {
    color: var(--gold-light);
    border-color: rgba(240,217,138,0.24);
}
.map-wrapper {
    border: 1px solid rgba(92,200,130,0.24);
    box-shadow: 0 28px 76px rgba(0,0,0,0.34), inset 0 0 0 1px rgba(255,255,255,0.04);
}
.map-layer-panel.leaflet-control,
.legend,
.map-query-center-panel {
    box-shadow: 0 22px 56px rgba(0,0,0,0.28);
}
@media (max-width: 1180px) {
    .nav-right {
        grid-template-columns: 1fr !important;
        grid-template-areas:
            'search'
            'links'
            'auth';
        gap: 10px !important;
    }
    .nav-user-actions {
        justify-content: flex-start !important;
    }
    .main { margin-top: 184px !important; }
    .page-section { scroll-margin-top: 196px; }
}
@media (max-width: 960px) {
    .navbar {
        top: 8px !important;
        left: 8px !important;
        right: 8px !important;
        padding: 12px 14px !important;
        min-height: 96px !important;
    }
    .main { margin-top: 198px !important; }
    .page-section { scroll-margin-top: 210px; }
    .profile-doc-grid { grid-template-columns: 1fr 1fr; }
    .music-dock {
        right: 12px;
        left: 12px;
        justify-content: space-between;
    }
}
@media (max-width: 640px) {
    .nav-brand { min-width: 0; gap: 10px; }
    .nav-brand-text h2 { font-size: 14px; }
    .nav-brand-text span { font-size: 11px; }
    .nav-links a,
    .nav-user-actions a {
        min-height: 42px;
        padding: 9px 13px;
        font-size: 12.5px;
    }
    .main { margin-top: 212px !important; }
    .page-section { scroll-margin-top: 224px; }
    .profile-doc-grid { grid-template-columns: 1fr; }
    .profile-doc-grid img,
    .profile-doc-placeholder { height: 200px; }
    .music-btn { flex: 1; }
}


/* ============================================================
   FINAL COMPACT NAVBAR - TENGAH TIDAK KOSONG
   ============================================================ */
#ambientMusic,
.music-dock,
#musicDock,
#musicToggleBtn,
#musicMuteBtn { display: none !important; }
html, body { overflow-x: hidden !important; overflow-y: auto !important; }
.navbar {
    top: 0 !important;
    left: 0 !important;
    right: 0 !important;
    width: 100% !important;
    min-height: 82px !important;
    height: auto !important;
    padding: 10px 18px !important;
    border-radius: 0 0 22px 22px !important;
    display: flex !important;
    align-items: center !important;
    justify-content: space-between !important;
}
.nav-brand {
    min-width: 290px !important;
    flex-shrink: 0 !important;
}
.nav-right {
    display: grid !important;
    grid-template-columns: minmax(220px, 300px) minmax(0, 1fr) auto !important;
    grid-template-areas: "search links auth" !important;
    gap: 10px !important;
    align-items: center !important;
    flex: 1 !important;
    min-width: 0 !important;
}
.site-search {
    grid-area: search !important;
    width: 100% !important;
    max-width: 100% !important;
}
.site-search input {
    height: 36px !important;
    font-size: 12.4px !important;
}
.nav-links {
    grid-area: links !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    gap: 8px !important;
    width: 100% !important;
    min-width: 0 !important;
    overflow-x: auto !important;
    overflow-y: hidden !important;
    scrollbar-width: none !important;
}
.nav-links::-webkit-scrollbar,
.nav-user-actions::-webkit-scrollbar { display: none !important; }
.nav-user-actions {
    grid-area: auth !important;
    display: flex !important;
    align-items: center !important;
    justify-content: flex-end !important;
    gap: 8px !important;
    min-width: max-content !important;
}
.nav-links a,
.nav-user-actions a {
    min-height: 38px !important;
    padding: 8px 12px !important;
    border-radius: 14px !important;
    font-size: 12px !important;
    white-space: nowrap !important;
    flex-shrink: 0 !important;
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
}
.nav-auth-role {
    max-width: 168px !important;
    overflow: hidden !important;
    text-overflow: ellipsis !important;
}
.main {
    margin-top: 94px !important;
    min-height: calc(100vh - 94px) !important;
    overflow: visible !important;
}
.page-section { scroll-margin-top: 104px !important; }
.hero-text p {
    display: inline-block !important;
    max-width: 760px !important;
    padding: 14px 18px !important;
    border-radius: 18px !important;
    background: rgba(13, 51, 32, 0.34) !important;
    border: 1px solid rgba(255,255,255,0.12) !important;
    backdrop-filter: blur(8px) !important;
}
.profile-doc-grid img,
.profile-doc-placeholder { height: 228px !important; }
.profile-doc-grid figcaption { display: none !important; }
.profile-doc-image { opacity: 0; transition: opacity .2s ease; }
.profile-doc-image.is-ready { opacity: 1; }
@media (max-width: 1240px) {
    .navbar { min-height: 108px !important; }
    .nav-right {
        grid-template-columns: 1fr !important;
        grid-template-areas:
            "search"
            "links"
            "auth" !important;
        gap: 8px !important;
    }
    .nav-links { justify-content: flex-start !important; }
    .nav-user-actions { justify-content: flex-start !important; overflow-x: auto !important; }
    .main {
        margin-top: 182px !important;
        min-height: calc(100vh - 182px) !important;
    }
    .page-section { scroll-margin-top: 192px !important; }
}

</style>

<script>
window.tryMemberPhotoFallback = window.tryMemberPhotoFallback || function(img) {
    var fallbacks = [];
    try {
        fallbacks = JSON.parse(img.getAttribute('data-fallbacks') || '[]');
    } catch (err) {
        fallbacks = [];
    }

    var index = parseInt(img.getAttribute('data-fallback-index') || '0', 10);
    if (index < fallbacks.length) {
        img.setAttribute('data-fallback-index', String(index + 1));
        img.src = fallbacks[index];
        return;
    }

    img.style.display = 'none';
    var placeholder = img.parentElement ? img.parentElement.querySelector('.team-photo-placeholder') : null;
    if (placeholder) {
        placeholder.style.display = 'grid';
    }
};

window.fixMemberPhoto = window.fixMemberPhoto || function(img) {
    if (!img) return;
    img.classList.remove('member-photo-landscape', 'member-photo-portrait');
    if (img.naturalWidth && img.naturalHeight && img.naturalWidth > img.naturalHeight) {
        img.classList.add('member-photo-landscape');
    } else {
        img.classList.add('member-photo-portrait');
    }
};

window.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.team-photo-v6 img').forEach(function(img) {
        if (img.complete) {
            window.fixMemberPhoto(img);
        } else {
            img.addEventListener('load', function() {
                window.fixMemberPhoto(img);
            });
        }
    });
});
</script>

</head>
<body>

<!-- ============================================================
     NAVBAR
     ============================================================ -->
<nav class="navbar">
    <div class="nav-brand">
        <img src="img/Logo_siforta.png" alt="Logo SIFORTA" class="nav-logo-img">
        <div class="nav-brand-text">
            <h2>SIFORTA DESA KEDEN</h2>
            <span>KECAMATAN PEDAN</span>
        </div>
    </div>

    <div class="nav-right">
        <div class="site-search" role="search">
            <i class="ti ti-search"></i>
            <input type="search" id="siteSearchInput" placeholder="Cari informasi..." autocomplete="off" aria-label="Cari informasi di website">
            <div class="search-results" id="searchResults"></div>
        </div>

        <div class="nav-links" id="navLinks">
            <a href="#sec-home" class="active" onclick="navClick(this); return false;"><i class="ti ti-home"></i> Home</a>
            <a href="#sec-profil" onclick="navClick(this); return false;">Profil</a>
            <a href="#sec-infografis" onclick="navClick(this); return false;">Infografis</a>
            <a href="#sec-peta" onclick="navClick(this); return false;"><i class="ti ti-map-2"></i> Peta</a>
            <a href="#sec-layanan" onclick="navClick(this); return false;"><i class="ti ti-database"></i> Layanan Data</a>
            <a href="#sec-tentang" onclick="navClick(this); return false;">Tentang</a>
            <a href="#sec-kontak" onclick="navClick(this); return false;">Kontak</a>
        </div>

        <div class="nav-user-actions">
            <?php if ($isLoggedIn): ?>
                <a href="#sec-layanan" onclick="navClick(this); return false;" class="nav-auth nav-auth-role"><i class="ti ti-user-shield"></i> <?php echo h($currentRoleLabel); ?></a>
                <a href="?logout=1" class="nav-auth logout"><i class="ti ti-power"></i> Logout</a>
            <?php else: ?>
                <a href="javascript:void(0)" onclick="openLogin()" class="nav-auth login"><i class="ti ti-login-2"></i> Login</a>
            <?php endif; ?>
        </div>
    </div>
</nav>


<!-- ============================================================
     MAIN SCROLL AREA
     ============================================================ -->
<div class="main" id="mainScroll">

    <!-- ======================================================
         HOME / HERO
         ====================================================== -->
    <section class="page-section" id="sec-home">
        <!-- Ganti file berikut dengan video/gambar perumahan desa yang kamu punya -->
        <video class="home-bg-video" autoplay muted loop playsinline poster="img/perumahan_desa.jpg">
            <source src="video/perumahan_desa.mp4" type="video/mp4">
        </video>

        <div class="hero-body">
            <div class="hero-text">
                <div class="hero-badge">
                    <div class="hero-badge-dot"></div>
                    Sistem Informasi Pertanahan
                </div>

                <h1>Selamat Datang<br>Website <em>Siforta</em></h1>

                <p>
                    Website ini berisikan informasi berkaitan dengan data spasial
                    pertanahan Desa Keden. Silahkan jelajahi layanan untuk mendapatkan
                    pengalaman lebih baik dalam menggunakan website SIFORTA.
                </p>

                <a href="#sec-peta" class="hero-btn" onclick="scrollToSection('sec-peta')">
                    <i class="ti ti-map-2"></i>
                    Jelajahi Peta
                </a>

                <div class="hero-stats">
                    <div class="hero-stat">
                        <div class="val">133,79</div>
                        <div class="lbl">Hektar Luas Desa</div>
                    </div>
                    <div class="hero-divider-v"></div>
                    <div class="hero-stat">
                        <div class="val">4.333</div>
                        <div class="lbl">Jiwa Penduduk</div>
                    </div>
                    <div class="hero-divider-v"></div>
                    <div class="hero-stat">
                        <div class="val">1.633</div>
                        <div class="lbl">Kepala Keluarga</div>
                    </div>
                    <div class="hero-divider-v"></div>
                    <div class="hero-stat">
                        <div class="val">2025</div>
                        <div class="lbl">Data Terkini</div>
                    </div>
                </div>
            </div>

            <!-- Dekorasi peta bulat -->
            <div class="hero-deco" aria-hidden="true">
                <svg width="320" height="320" viewBox="0 0 320 320" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <circle cx="160" cy="160" r="150" stroke="white" stroke-width="1.5"/>
                    <circle cx="160" cy="160" r="110" stroke="white" stroke-width="1"/>
                    <circle cx="160" cy="160" r="70"  stroke="white" stroke-width="0.5"/>
                    <line x1="10"  y1="160" x2="310" y2="160" stroke="white" stroke-width="0.5"/>
                    <line x1="160" y1="10"  x2="160" y2="310" stroke="white" stroke-width="0.5"/>
                    <line x1="54"  y1="54"  x2="266" y2="266" stroke="white" stroke-width="0.5"/>
                    <line x1="266" y1="54"  x2="54"  y2="266" stroke="white" stroke-width="0.5"/>
                </svg>
            </div>
        </div>

        <!-- Footer strip -->
        <div class="footer-strip">
            <div class="footer-strip-contacts">
                <span><i class="ti ti-map-pin"></i> Dusun 2, Desa Keden, Kec. Pedan, Kab. Klaten, 57468</span>
                <span><i class="ti ti-phone"></i> 081328080645</span>
                <span><i class="ti ti-brand-instagram"></i> @journeypdan_</span>
            </div>
            <div class="footer-strip-copy">© 2026 Kelompok 3 VTR-C PTRP 2023</div>
        </div>
    </section>

    <!-- ======================================================
         PROFIL - DATA REAL-TIME
         ====================================================== -->
    <section class="page-section" id="sec-profil">
        <div class="section-body future-section-body">
            <div class="section-header future-section-header">
                <div class="eyebrow"><i class="ti ti-building-community"></i> Profil Desa</div>
                <h1>Profil Desa Keden</h1>
            </div>

            <div class="future-profile-layout">
                <div class="future-profile-hero">
                    <div class="future-live-pill"><span class="live-dot"></span> Data Profil Aktif</div>
                    <h2>Desa Keden, Kecamatan Pedan</h2>
                    <p>
                        Informasi profil desa ditampilkan dari sumber data yang terhubung dengan sistem. Nilai pada kartu statistik dan batas wilayah akan mengikuti pembaruan data yang disimpan pada sistem.
                    </p>
                    <div class="future-update-row">
                        <span id="realtimeStatusProfil">Memuat status data...</span>
                        <strong id="realtimeUpdatedProfil">Update: <?php echo h($desaRealtimeData['updated_at'] ?? '-'); ?></strong>
                    </div>
                </div>

                <div class="future-profile-stats">
                    <div class="future-stat-card main-stat">
                        <span class="stat-symbol">🗺️</span>
                        <small>Luas Wilayah</small>
                        <strong><span id="rtLuasProfil"><?php echo h(fmtDecimalId($rtProfil['luas_wilayah_ha'] ?? 133.79)); ?></span></strong>
                        <em>Hektar</em>
                    </div>
                    <div class="future-stat-card">
                        <span class="stat-symbol">👥</span>
                        <small>Total Penduduk</small>
                        <strong><span id="rtPendudukProfil"><?php echo h(fmtInt($rtProfil['total_penduduk'] ?? 4333)); ?></span></strong>
                        <em>Jiwa</em>
                    </div>
                    <div class="future-stat-card">
                        <span class="stat-symbol">🏠</span>
                        <small>Kepala Keluarga</small>
                        <strong><span id="rtKKProfil"><?php echo h(fmtInt($rtProfil['kepala_keluarga'] ?? 1633)); ?></span></strong>
                        <em>KK</em>
                    </div>
                    <div class="future-stat-card">
                        <span class="stat-symbol">📅</span>
                        <small>Tahun Data</small>
                        <strong><span id="rtTahunProfil"><?php echo h(fmtYear($rtProfil['tahun_data'] ?? 2025)); ?></span></strong>
                        <em>Periode</em>
                    </div>
                </div>
            </div>

                <div class="future-profile-lower">
    <div class="future-boundary-card">
        <div class="future-card-title"><i class="ti ti-border-corners"></i> Batas Administratif</div>
        <div class="future-boundary-grid">
            <div><span>Utara</span><strong id="rtBatasUtara"><?php echo h($rtProfil['batas_utara'] ?? 'Desa Sobayan dan Tambakboyo'); ?></strong></div>
            <div><span>Timur</span><strong id="rtBatasTimur"><?php echo h($rtProfil['batas_timur'] ?? 'Desa Jetiswetan'); ?></strong></div>
            <div><span>Selatan</span><strong id="rtBatasSelatan"><?php echo h($rtProfil['batas_selatan'] ?? 'Desa Sumber, Kecamatan Trucuk'); ?></strong></div>
            <div><span>Barat</span><strong id="rtBatasBarat"><?php echo h($rtProfil['batas_barat'] ?? 'Desa Tambakboyo'); ?></strong></div>
        </div>

        <div class="profile-doc-title profile-doc-title-under-boundary">
            <i class="ti ti-photo"></i> Galeri Foto
        </div>

        <div class="profile-doc-grid profile-doc-grid-boundary">
            <figure>
                <?php $docImage1 = resolveAssetPath([
                    'img/dokumentasi_desa_keden_1.jpg',
                    'img/dokumentasi_desa_keden_1.jpeg',
                    'img/dokumentasi_desa_keden_1.png',
                    './img/dokumentasi_desa_keden_1.jpg',
                    './img/dokumentasi_desa_keden_1.jpeg',
                    './img/dokumentasi_desa_keden_1.png',
                    'image/dokumentasi_desa_keden_1.jpg',
                    'image/dokumentasi_desa_keden_1.jpeg',
                    'image/dokumentasi_desa_keden_1.png',
                    './image/dokumentasi_desa_keden_1.jpg',
                    'dokumentasi_desa_keden_1.jpg',
                    'dokumentasi_desa_keden_1.jpeg',
                    'dokumentasi_desa_keden_1.png',
                    'IMG/dokumentasi_desa_keden_1.jpg',
                    'IMG/dokumentasi_desa_keden_1.jpeg',
                    'IMG/dokumentasi_desa_keden_1.png',
                    'images/dokumentasi_desa_keden_1.jpg',
                    'images/dokumentasi_desa_keden_1.jpeg',
                    'images/dokumentasi_desa_keden_1.png',
                    'uploads/dokumentasi_desa_keden_1.jpg',
                    'uploads/dokumentasi_desa_keden_1.jpeg',
                    'uploads/dokumentasi_desa_keden_1.png',
                    'assets/img/dokumentasi_desa_keden_1.jpg',
                    'assets/img/dokumentasi_desa_keden_1.jpeg',
                    'assets/img/dokumentasi_desa_keden_1.png',
                    'assets/images/dokumentasi_desa_keden_1.jpg',
                    'assets/images/dokumentasi_desa_keden_1.jpeg',
                    'assets/images/dokumentasi_desa_keden_1.png'
                ], 'img/dokumentasi_desa_keden_1.jpg'); ?>
                <?php $docImage1Url = assetUrl($docImage1); ?>
                <img class="profile-doc-image" src="<?php echo h($docImage1Url); ?>" alt="Dokumentasi Desa Keden 1" data-fallback-srcs="./img/dokumentasi_desa_keden_1.jpg|./img/dokumentasi_desa_keden_1.jpeg|./img/dokumentasi_desa_keden_1.png|img/dokumentasi_desa_keden_1.jpg|img/dokumentasi_desa_keden_1.jpeg|img/dokumentasi_desa_keden_1.png|./image/dokumentasi_desa_keden_1.jpg|image/dokumentasi_desa_keden_1.jpg|dokumentasi_desa_keden_1.jpg|dokumentasi_desa_keden_1.jpeg|dokumentasi_desa_keden_1.png|IMG/dokumentasi_desa_keden_1.jpg|IMG/dokumentasi_desa_keden_1.jpeg|IMG/dokumentasi_desa_keden_1.png|images/dokumentasi_desa_keden_1.jpg|images/dokumentasi_desa_keden_1.jpeg|images/dokumentasi_desa_keden_1.png|uploads/dokumentasi_desa_keden_1.jpg|uploads/dokumentasi_desa_keden_1.jpeg|uploads/dokumentasi_desa_keden_1.png|assets/img/dokumentasi_desa_keden_1.jpg|assets/img/dokumentasi_desa_keden_1.jpeg|assets/img/dokumentasi_desa_keden_1.png|assets/images/dokumentasi_desa_keden_1.jpg|assets/images/dokumentasi_desa_keden_1.jpeg|assets/images/dokumentasi_desa_keden_1.png">
                <span class="profile-doc-placeholder"><?php echo h($docImage1); ?></span>
                <figcaption aria-hidden="true"></figcaption>
            </figure>
            <figure>
                <?php $docImage2 = resolveAssetPath([
                    'img/dokumentasi_desa_keden_2.jpg',
                    'img/dokumentasi_desa_keden_2.jpeg',
                    'img/dokumentasi_desa_keden_2.png',
                    './img/dokumentasi_desa_keden_2.jpg',
                    './img/dokumentasi_desa_keden_2.jpeg',
                    './img/dokumentasi_desa_keden_2.png',
                    'image/dokumentasi_desa_keden_2.jpg',
                    'image/dokumentasi_desa_keden_2.jpeg',
                    'image/dokumentasi_desa_keden_2.png',
                    './image/dokumentasi_desa_keden_2.jpg',
                    'dokumentasi_desa_keden_2.jpg',
                    'dokumentasi_desa_keden_2.jpeg',
                    'dokumentasi_desa_keden_2.png',
                    'IMG/dokumentasi_desa_keden_2.jpg',
                    'IMG/dokumentasi_desa_keden_2.jpeg',
                    'IMG/dokumentasi_desa_keden_2.png',
                    'images/dokumentasi_desa_keden_2.jpg',
                    'images/dokumentasi_desa_keden_2.jpeg',
                    'images/dokumentasi_desa_keden_2.png',
                    'uploads/dokumentasi_desa_keden_2.jpg',
                    'uploads/dokumentasi_desa_keden_2.jpeg',
                    'uploads/dokumentasi_desa_keden_2.png',
                    'assets/img/dokumentasi_desa_keden_2.jpg',
                    'assets/img/dokumentasi_desa_keden_2.jpeg',
                    'assets/img/dokumentasi_desa_keden_2.png',
                    'assets/images/dokumentasi_desa_keden_2.jpg',
                    'assets/images/dokumentasi_desa_keden_2.jpeg',
                    'assets/images/dokumentasi_desa_keden_2.png'
                ], 'img/dokumentasi_desa_keden_2.jpg'); ?>
                <?php $docImage2Url = assetUrl($docImage2); ?>
                <img class="profile-doc-image" src="<?php echo h($docImage2Url); ?>" alt="Dokumentasi Desa Keden 2" data-fallback-srcs="./img/dokumentasi_desa_keden_2.jpg|./img/dokumentasi_desa_keden_2.jpeg|./img/dokumentasi_desa_keden_2.png|img/dokumentasi_desa_keden_2.jpg|img/dokumentasi_desa_keden_2.jpeg|img/dokumentasi_desa_keden_2.png|./image/dokumentasi_desa_keden_2.jpg|image/dokumentasi_desa_keden_2.jpg|dokumentasi_desa_keden_2.jpg|dokumentasi_desa_keden_2.jpeg|dokumentasi_desa_keden_2.png|IMG/dokumentasi_desa_keden_2.jpg|IMG/dokumentasi_desa_keden_2.jpeg|IMG/dokumentasi_desa_keden_2.png|images/dokumentasi_desa_keden_2.jpg|images/dokumentasi_desa_keden_2.jpeg|images/dokumentasi_desa_keden_2.png|uploads/dokumentasi_desa_keden_2.jpg|uploads/dokumentasi_desa_keden_2.jpeg|uploads/dokumentasi_desa_keden_2.png|assets/img/dokumentasi_desa_keden_2.jpg|assets/img/dokumentasi_desa_keden_2.jpeg|assets/img/dokumentasi_desa_keden_2.png|assets/images/dokumentasi_desa_keden_2.jpg|assets/images/dokumentasi_desa_keden_2.jpeg|assets/images/dokumentasi_desa_keden_2.png">
                <span class="profile-doc-placeholder"><?php echo h($docImage2); ?></span>
                <figcaption aria-hidden="true"></figcaption>
            </figure>
            <figure>
                <?php $docImage3 = resolveAssetPath([
                    'img/dokumentasi_desa_keden_3.jpg',
                    'img/dokumentasi_desa_keden_3.jpeg',
                    'img/dokumentasi_desa_keden_3.png',
                    './img/dokumentasi_desa_keden_3.jpg',
                    './img/dokumentasi_desa_keden_3.jpeg',
                    './img/dokumentasi_desa_keden_3.png',
                    'image/dokumentasi_desa_keden_3.jpg',
                    'image/dokumentasi_desa_keden_3.jpeg',
                    'image/dokumentasi_desa_keden_3.png',
                    './image/dokumentasi_desa_keden_3.jpg',
                    'dokumentasi_desa_keden_3.jpg',
                    'dokumentasi_desa_keden_3.jpeg',
                    'dokumentasi_desa_keden_3.png',
                    'IMG/dokumentasi_desa_keden_3.jpg',
                    'IMG/dokumentasi_desa_keden_3.jpeg',
                    'IMG/dokumentasi_desa_keden_3.png',
                    'images/dokumentasi_desa_keden_3.jpg',
                    'images/dokumentasi_desa_keden_3.jpeg',
                    'images/dokumentasi_desa_keden_3.png',
                    'uploads/dokumentasi_desa_keden_3.jpg',
                    'uploads/dokumentasi_desa_keden_3.jpeg',
                    'uploads/dokumentasi_desa_keden_3.png',
                    'assets/img/dokumentasi_desa_keden_3.jpg',
                    'assets/img/dokumentasi_desa_keden_3.jpeg',
                    'assets/img/dokumentasi_desa_keden_3.png',
                    'assets/images/dokumentasi_desa_keden_3.jpg',
                    'assets/images/dokumentasi_desa_keden_3.jpeg',
                    'assets/images/dokumentasi_desa_keden_3.png'
                ], 'img/dokumentasi_desa_keden_3.jpg'); ?>
                <?php $docImage3Url = assetUrl($docImage3); ?>
                <img class="profile-doc-image" src="<?php echo h($docImage3Url); ?>" alt="Dokumentasi Desa Keden 3" data-fallback-srcs="./img/dokumentasi_desa_keden_3.jpg|./img/dokumentasi_desa_keden_3.jpeg|./img/dokumentasi_desa_keden_3.png|img/dokumentasi_desa_keden_3.jpg|img/dokumentasi_desa_keden_3.jpeg|img/dokumentasi_desa_keden_3.png|./image/dokumentasi_desa_keden_3.jpg|image/dokumentasi_desa_keden_3.jpg|dokumentasi_desa_keden_3.jpg|dokumentasi_desa_keden_3.jpeg|dokumentasi_desa_keden_3.png|IMG/dokumentasi_desa_keden_3.jpg|IMG/dokumentasi_desa_keden_3.jpeg|IMG/dokumentasi_desa_keden_3.png|images/dokumentasi_desa_keden_3.jpg|images/dokumentasi_desa_keden_3.jpeg|images/dokumentasi_desa_keden_3.png|uploads/dokumentasi_desa_keden_3.jpg|uploads/dokumentasi_desa_keden_3.jpeg|uploads/dokumentasi_desa_keden_3.png|assets/img/dokumentasi_desa_keden_3.jpg|assets/img/dokumentasi_desa_keden_3.jpeg|assets/img/dokumentasi_desa_keden_3.png|assets/images/dokumentasi_desa_keden_3.jpg|assets/images/dokumentasi_desa_keden_3.jpeg|assets/images/dokumentasi_desa_keden_3.png">
                <span class="profile-doc-placeholder"><?php echo h($docImage3); ?></span>
                <figcaption aria-hidden="true"></figcaption>
            </figure>
        </div>
    </div>

    <div class="future-vision-doc-card">
        <div class="future-card-title"><i class="ti ti-target-arrow"></i> Visi dan Misi Desa</div>
        <div class="vision-box">
            <span>VISI</span>
            <p>Terwujudnya Desa Keden yang mandiri <strong>“MAJU, AMANAH, DAMAI, INOVATIF, RELIGIUS”</strong> dengan motto <strong>“Guyub Rukun Mbangun Desa”</strong>.</p>
        </div>
        <div class="mission-box">
            <span>MISI</span>
            <ol>
                <li>Terwujudnya kehidupan masyarakat yang aman dan tenteram.</li>
                <li>Mewujudkan tata kelola pemerintahan yang baik.</li>
                <li>Mewujudkan peningkatan kualitas sumber daya manusia.</li>
                <li>Mewujudkan peningkatan SDA di bidang pertanian.</li>
                <li>Mewujudkan kemandirian perekonomian masyarakat.</li>
                <li>Mewujudkan pembangunan yang terencana, merata, dan berkelanjutan.</li>
                <li>Mewujudkan rasa persatuan, gotong royong, dan pemberdayaan karang taruna.</li>
            </ol>
        </div>
    </div>
</div>
            </div>
        </div>

        <div class="footer-strip">
            <div class="footer-strip-contacts">
                <span><i class="ti ti-map-pin"></i> Dusun 2, Desa Keden, Kec. Pedan, Kab. Klaten, 57468</span>
                <span><i class="ti ti-phone"></i> 081328080645</span>
                <span><i class="ti ti-brand-instagram"></i> @journeypdan_</span>
            </div>
            <div class="footer-strip-copy">© 2026 Kelompok 3 VTR-C PTRP 2023</div>
        </div>
    </section>

    <!-- ======================================================
         INFOGRAFIS - DATA REAL-TIME
         ====================================================== -->
    <section class="page-section" id="sec-infografis">
        <div class="section-body future-section-body">
            <div class="section-header future-section-header">
                <div class="eyebrow"><i class="ti ti-chart-pie"></i> Infografis Desa</div>
                <h1>Infografis Kependudukan Desa Keden</h1>
            </div>

            <?php
                $totalPendudukInfo = (int)($rtProfil['total_penduduk'] ?? 4333);
                $lakiInfo = (int)($rtProfil['laki_laki'] ?? 2129);
                $perempuanInfo = (int)($rtProfil['perempuan'] ?? 2204);
                $kkInfo = (int)($rtProfil['kepala_keluarga'] ?? 1633);
                $tahunInfo = (int)($rtProfil['tahun_data'] ?? 2025);
                $pctLaki = $totalPendudukInfo > 0 ? round(($lakiInfo / $totalPendudukInfo) * 100, 1) : 0;
                $pctPerempuan = $totalPendudukInfo > 0 ? round(($perempuanInfo / $totalPendudukInfo) * 100, 1) : 0;
            ?>

            <div class="future-info-dashboard">
                <div class="future-info-main">
                    <div class="future-live-pill"><span class="live-dot"></span> Data Kependudukan</div>
                    <h2><span id="rtPendudukInfografis"><?php echo h(fmtInt($totalPendudukInfo)); ?></span> Jiwa</h2>
                    <p>Total penduduk Desa Keden berdasarkan data aktif tahun <strong id="rtTahunInfografis"><?php echo h(fmtYear($tahunInfo)); ?></strong>.</p>
                    <div class="future-update-row">
                        <span id="realtimeStatusInfografis">Memuat status data...</span>
                        <strong id="realtimeUpdatedInfografis">Update: <?php echo h($desaRealtimeData['updated_at'] ?? '-'); ?></strong>
                    </div>
                </div>

                <div class="future-info-cards">
                    <div class="future-stat-card"><span class="stat-symbol">👪</span><small>Kepala Keluarga</small><strong id="rtKKInfografis"><?php echo h(fmtInt($kkInfo)); ?></strong><em>KK</em></div>
                    <div class="future-stat-card"><span class="stat-symbol">👨</span><small>Laki-laki</small><strong id="rtLakiInfografis"><?php echo h(fmtInt($lakiInfo)); ?></strong><em><?php echo h($pctLaki); ?>%</em></div>
                    <div class="future-stat-card"><span class="stat-symbol">👩</span><small>Perempuan</small><strong id="rtPerempuanInfografis"><?php echo h(fmtInt($perempuanInfo)); ?></strong><em><?php echo h($pctPerempuan); ?>%</em></div>
                </div>
            </div>

            <div class="future-chart-grid">
                <div class="future-gender-card">
                    <div class="future-card-title"><i class="ti ti-chart-donut"></i> Persentase Jenis Kelamin</div>
                    <div class="gender-bar-wrap">
                        <div class="gender-bar male" id="genderBarMale" style="width: <?php echo h($pctLaki); ?>%;"></div>
                        <div class="gender-bar female" id="genderBarFemale" style="width: <?php echo h($pctPerempuan); ?>%;"></div>
                    </div>
                    <div class="gender-legend">
                        <span><i></i> Laki-laki <b id="genderLegendMale"><?php echo h($pctLaki); ?>%</b></span>
                        <span><i></i> Perempuan <b id="genderLegendFemale"><?php echo h($pctPerempuan); ?>%</b></span>
                    </div>
                </div>

                <div class="future-religion-card">
                    <div class="future-card-title"><i class="ti ti-chart-bar"></i> Distribusi Berdasarkan Agama</div>
                    <div class="agama-grid future-agama-grid" id="agamaGrid">
                        <!-- Diisi otomatis dari data aktif -->
                    </div>
                </div>
            </div>
        </div>

        <div class="footer-strip">
            <div class="footer-strip-contacts">
                <span><i class="ti ti-map-pin"></i> Dusun 2, Desa Keden, Kec. Pedan, Kab. Klaten, 57468</span>
                <span><i class="ti ti-phone"></i> 081328080645</span>
                <span><i class="ti ti-brand-instagram"></i> @journeypdan_</span>
            </div>
            <div class="footer-strip-copy">© 2026 Kelompok 3 VTR-C PTRP 2023</div>
        </div>
    </section>

    <!-- ======================================================
         PETA
         ====================================================== -->
    <section class="page-section" id="sec-peta">
        <div class="section-body" style="display:flex; flex-direction:column; padding-bottom:14px;">
            <div class="section-header map-section-header" style="margin-bottom:14px;">
                <div class="eyebrow"><i class="ti ti-map-2"></i> Peta Spasial</div>
                <h1>Peta Desa Keden</h1>
                <p class="map-access-note">Peta, popup informasi bidang, query atribut, dan data detail dapat dilihat oleh semua pengunjung.</p>
            </div>

            <div class="map-wrapper">
                <div id="map"></div>
            </div>
        </div>

        <div class="footer-strip">
            <div class="footer-strip-contacts">
                <span><i class="ti ti-map-pin"></i> Dusun 2, Desa Keden, Kec. Pedan, Kab. Klaten, 57468</span>
                <span><i class="ti ti-phone"></i> 081328080645</span>
                <span><i class="ti ti-brand-instagram"></i> @journeypdan_</span>
            </div>
            <div class="footer-strip-copy">© 2026 Kelompok 3 VTR-C PTRP 2023</div>
        </div>
    </section>


    <!-- ======================================================
         LAYANAN DATA - GABUNGAN ANALISIS + LAYANAN
         ====================================================== -->
    <section class="page-section" id="sec-layanan">
        <div class="section-body future-section-body service-section-v7">
            <div class="section-header future-section-header service-header-v7">
                <div class="eyebrow"><i class="ti ti-database"></i> Layanan Data</div>
                <h1>Layanan Data Pertanahan Desa Keden</h1>
                <p class="service-subtitle-v7">
                    Menu ini memusatkan ringkasan analisis, download data, tambah/update data, metadata, dan hak akses pengguna agar alur layanan lebih mudah dipahami.
                </p>
            </div>

            <div class="service-dashboard-v7">
                <div class="service-hero-v7">
                    <div class="future-live-pill"><span class="live-dot"></span> Layanan aktif</div>
                    <h2>Analisis dan akses data pertanahan dalam satu panel.</h2>
                    <p>
                        Ringkasan bidang, status hak, penggunaan lahan, dan layanan data disusun agar pengguna dapat membaca informasi pertanahan dengan cepat dan terarah.
                    </p>
                    <div class="service-actions-v7">
                        <?php if ($canDownload): ?>
                            <a class="service-action-main" href="<?php echo h(DRIVE_DOWNLOAD_URL); ?>" target="_blank" rel="noopener"><i class="ti ti-download"></i> Download Data</a>
                        <?php else: ?>
                            <button class="service-action-main locked" type="button"><i class="ti ti-lock"></i> Download terkunci</button>
                        <?php endif; ?>

                        <?php if ($canAddData): ?>
                            <a class="service-action-secondary" href="<?php echo h(DRIVE_UPLOAD_URL); ?>" target="_blank" rel="noopener"><i class="ti ti-upload"></i> Tambah Data</a>
                        <?php else: ?>
                            <button class="service-action-secondary locked" type="button"><i class="ti ti-lock"></i> Tambah data terkunci</button>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="service-metrics-v7">
                    <div class="service-metric-v7">
                        <span>🧭</span>
                        <small>Total Bidang</small>
                        <strong id="analysisPersilTotal">-</strong>
                        <em>Persil tanah termuat</em>
                    </div>
                    <div class="service-metric-v7">
                        <span>🌱</span>
                        <small>Objek Lahan</small>
                        <strong id="analysisPLTotal">-</strong>
                        <em>Penggunaan lahan</em>
                    </div>
                    <div class="service-metric-v7">
                        <span>📌</span>
                        <small>Status Dominan</small>
                        <strong id="analysisHakDominan">-</strong>
                        <em>Status hak terbanyak</em>
                    </div>
                    <div class="service-metric-v7">
                        <span>📅</span>
                        <small>Tahun Aktif</small>
                        <strong id="analysisUpdated">2025</strong>
                        <em>Periode data</em>
                    </div>
                </div>
            </div>

            <div class="service-tabs-v7" role="tablist" aria-label="Fitur layanan data">
                <button type="button" class="service-tab-v7 active" data-service-tab="analisis" onclick="showServicePanel('analisis')"><i class="ti ti-chart-bar"></i> Analisis</button>
                <button type="button" class="service-tab-v7" data-service-tab="download" onclick="showServicePanel('download')"><i class="ti ti-download"></i> Download</button>
                <button type="button" class="service-tab-v7" data-service-tab="upload" onclick="showServicePanel('upload')"><i class="ti ti-upload"></i> Update Data</button>
                <button type="button" class="service-tab-v7" data-service-tab="akses" onclick="showServicePanel('akses')"><i class="ti ti-user-shield"></i> Akses</button>
            </div>

            <div class="service-panel-wrap-v7">
                <div class="service-panel-v7 active" data-service-panel="analisis">
                    <div class="service-panel-head-v7">
                        <span>📊</span>
                        <div>
                            <h3>Analisis Status Hak dan Penggunaan Lahan</h3>
                            <p>Ringkasan otomatis dari data GeoJSON untuk membantu pembacaan data pertanahan.</p>
                        </div>
                    </div>
                    <div class="service-analysis-grid-v7">
                        <div class="service-table-card-v7">
                            <h4>Status Hak</h4>
                            <div class="analysis-table-wrap">
                                <table class="analysis-table">
                                    <thead><tr><th>Status Hak</th><th>Jumlah</th><th>Persentase</th></tr></thead>
                                    <tbody id="analysisHakTable"><tr><td colspan="3">Menunggu data GeoJSON...</td></tr></tbody>
                                </table>
                            </div>
                        </div>
                        <div class="service-table-card-v7">
                            <h4>Penggunaan Lahan</h4>
                            <div class="analysis-table-wrap">
                                <table class="analysis-table">
                                    <thead><tr><th>Penggunaan Lahan</th><th>Jumlah</th><th>Persentase</th></tr></thead>
                                    <tbody id="analysisPLTable"><tr><td colspan="3">Menunggu data GeoJSON...</td></tr></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="service-panel-v7" data-service-panel="download">
                    <div class="service-panel-head-v7">
                        <span>⬇️</span>
                        <div>
                            <h3>Download Data</h3>
                            <p>Pengguna berwenang dapat mengunduh data untuk kebutuhan akademik, analisis, atau pekerjaan instansi.</p>
                        </div>
                    </div>
                    <div class="service-access-card-v7">
                        <?php if ($canDownload): ?>
                            <a class="service-action-main" href="<?php echo h(DRIVE_DOWNLOAD_URL); ?>" target="_blank" rel="noopener"><i class="ti ti-download"></i> Buka Drive Download</a>
                        <?php else: ?>
                            <button class="service-action-main locked" type="button"><i class="ti ti-lock"></i> Login sebagai Mahasiswa/Instansi/Admin</button>
                        <?php endif; ?>
                        <p>Format data dapat berupa GeoJSON, SHP, metadata, atau laporan ringkas sesuai ketersediaan data.</p>
                    </div>
                </div>

                <div class="service-panel-v7" data-service-panel="upload">
                    <div class="service-panel-head-v7">
                        <span>⬆️</span>
                        <div>
                            <h3>Tambah dan Update Data</h3>
                            <p>Update data diarahkan untuk Instansi dan Admin agar kualitas data tetap terkontrol.</p>
                        </div>
                    </div>
                    <div class="service-access-card-v7">
                        <?php if ($canAddData): ?>
                            <a class="service-action-main" href="<?php echo h(DRIVE_UPLOAD_URL); ?>" target="_blank" rel="noopener"><i class="ti ti-upload"></i> Buka Drive Tambah Data</a>
                        <?php else: ?>
                            <button class="service-action-main locked" type="button"><i class="ti ti-lock"></i> Hanya Instansi/Admin</button>
                        <?php endif; ?>
                        <p>Data yang diperbarui sebaiknya sudah melalui pengecekan atribut, sistem koordinat, dan kesesuaian geometri.</p>
                    </div>
                </div>

                <div class="service-panel-v7" data-service-panel="akses">
                    <div class="service-panel-head-v7">
                        <span>🔐</span>
                        <div>
                            <h3>Hak Akses Pengguna</h3>
                            <p>Setiap pengguna memiliki kewenangan berbeda agar data pertanahan tetap aman dan tertata.</p>
                        </div>
                    </div>
                    <div class="service-role-grid-v7">
                        <div><strong>Tamu / Masyarakat</strong><span>Informasi umum dan Lihat popup atribut peta.</span></div>
                        <div><strong>Mahasiswa / Peneliti</strong><span>Informasi umum, Lihat popup atribut, dan download data.</span></div>
                        <div><strong>Instansi</strong><span>nformasi umum, Lihat popup atribut, download data, tambah/update data.</span></div>
                        <div><strong>Admin</strong><span>Akses penuh untuk pemeliharaan sistem.</span></div>
                    </div>
                    <div class="access-alert service-status-v7">
                        Status login saat ini: <strong><?php echo $isLoggedIn ? h($usernameLogin) . ' — ' . h($currentRoleLabel) : 'Belum login / Masyarakat Umum'; ?></strong>.
                    </div>
                </div>
            </div>
        </div>

        <div class="footer-strip">
            <div class="footer-strip-contacts">
                <span><i class="ti ti-map-pin"></i> Dusun 2, Desa Keden, Kec. Pedan, Kab. Klaten, 57468</span>
                <span><i class="ti ti-phone"></i> 081328080645</span>
                <span><i class="ti ti-brand-instagram"></i> @journeypdan_</span>
            </div>
            <div class="footer-strip-copy">© 2026 Kelompok 3 VTR-C PTRP 2023</div>
        </div>
    </section>

    <section class="page-section" id="sec-tentang">
        <div class="section-body future-section-body">
            <div class="section-header future-section-header">
                <div class="eyebrow"><i class="ti ti-info-circle"></i> Tentang</div>
                <h1>Tentang SIFORTA</h1>
            </div>

            <div class="tentang-layout about-layout-v3">
                <div class="tentang-text about-text-v3">
                    <p>
                        <strong>SIFORTA</strong> merupakan Sistem Informasi Pertanahan Desa Keden yang dikembangkan untuk menyajikan profil desa, infografis kependudukan, dan peta spasial pertanahan dalam satu platform digital. Melalui pendekatan WebGIS, informasi pertanahan dapat ditampilkan secara visual, terstruktur, dan mudah dipahami oleh masyarakat, mahasiswa, instansi, serta pengelola desa.
                    </p>
                    <p>
                        Sistem ini mendukung keterbukaan informasi, pengelolaan data pertanahan, kegiatan akademik, serta pengambilan keputusan berbasis data spasial. Data yang disajikan dapat membantu membaca kondisi wilayah, penggunaan lahan, batas administrasi, dan kebutuhan layanan data pertanahan Desa Keden secara lebih tertata dan berkelanjutan.
                    </p>
                    <p>
                        <strong>Makna tema warna:</strong> hijau tua digunakan untuk menampilkan kesan resmi, aman, dan tepercaya, sedangkan hijau terang menggambarkan keterbukaan informasi, inovasi digital, dan kemudahan akses. Perpaduan warna tersebut mencerminkan hubungan antara karakter desa yang asri dengan pengembangan teknologi pemetaan modern.
                    </p>
                </div>

                <div class="team-panel team-panel-v3">
                    <div class="card-label"><i class="ti ti-users-group"></i> Anggota Kelompok</div>
                    <div class="team-grid-v6">
                        <?php
                        $teamMembers = [
                            ['Damaras Junaidi', '40030623620015', 'Team Leader, ide gagasan, dan pembuat website'],
                            ['Nafsika Adrian Ningrum', '40030623620007', 'Design WebGIS, ide konsep WebGIS, Pengembang WebGIS'],
                            ['Shavita Rilla Saddang I', '40030623630053', 'Data Profil'],
                            ['Mohamad Rizky Prianggada', '40030623630065', 'Data Spasial, Pengembang WebGIS'],
                            ['Malika Alifia', '40030623650085', 'Data Infografis dan Tentang SIFORTA'],
                            ['Muhammad Kharis Alfarizi', '40030623650091', 'Data Spasial, Dokumentasi'],
                            ['Gabriella Anastasya C', '40030623650131', 'Design WebGIS, Pengembang WebGIS'],
                            ['Miladia Dwi Hanun Khaerani', '40030623650135', 'Info Kontak, Saran Masukan'],
                        ];
                        foreach ($teamMembers as $member):
                            [$memberName, $memberNim, $memberJobdesk] = $member;
                            $photoBase = $memberName;
                            $photoSlug = trim(strtolower(preg_replace('/[^a-z0-9]+/i', '_', $memberName)), '_');
                            $photoCandidates = [];
                            foreach (['jpg', 'jpeg', 'png', 'webp', 'JPG', 'JPEG', 'PNG', 'WEBP'] as $ext) {
                                $photoCandidates[] = 'img/' . $photoBase . '.' . $ext;
                                $photoCandidates[] = 'img/' . $photoSlug . '.' . $ext;
                                $photoCandidates[] = 'img/anggota/' . $photoBase . '.' . $ext;
                                $photoCandidates[] = 'img/anggota/' . $photoSlug . '.' . $ext;
                            }
                            $primaryPhoto = array_shift($photoCandidates);
                        ?>
                            <div class="team-card-v6">
                                <div class="team-photo-v6">
                                    <img src="<?php echo h($primaryPhoto); ?>" data-fallbacks='<?php echo h(json_encode($photoCandidates, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)); ?>' alt="Foto <?php echo h($memberName); ?>" onload="fixMemberPhoto(this)" onerror="tryMemberPhotoFallback(this)">
                                    <span class="team-photo-placeholder">👤</span>
                                </div>
                                <div class="team-info-v6">
                                    <strong><?php echo h($memberName); ?></strong>
                                    <span>NIM: <?php echo h($memberNim); ?></span>
                                    <span>Jobdesk: <?php echo h($memberJobdesk); ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="footer-strip">
            <div class="footer-strip-contacts">
                <span><i class="ti ti-map-pin"></i> Dusun 2, Desa Keden, Kec. Pedan, Kab. Klaten, 57468</span>
                <span><i class="ti ti-phone"></i> 081328080645</span>
                <span><i class="ti ti-brand-instagram"></i> @journeypdan_</span>
            </div>
            <div class="footer-strip-copy">© 2026 Kelompok 3 VTR-C PTRP 2023</div>
        </div>
    </section>

    <!-- ======================================================
         KONTAK
         ====================================================== -->
    <section class="page-section" id="sec-kontak">
        <div class="section-body">
            <div class="section-header">
                <div class="eyebrow"><i class="ti ti-address-book"></i> Kontak</div>
                <h1>Hubungi Kami</h1>
            </div>

            <div class="kontak-layout">
                <div class="kontak-map-card">
                    <h3><i class="ti ti-map-pin"></i> Lokasi Kantor Desa Keden</h3>
                    <div class="kontak-map-frame">
                        <iframe
                            title="Peta Lokasi Kantor Desa Keden"
                            src="https://www.openstreetmap.org/export/embed.html?bbox=110.699294%2C-7.705790%2C110.705294%2C-7.699790&amp;layer=mapnik&amp;marker=-7.702790%2C110.702294"
                            loading="lazy"
                            referrerpolicy="no-referrer-when-downgrade"></iframe>
                    </div>
                    <div class="kontak-map-note">
                        <strong>Koordinat:</strong> -7.702790, 110.702294<br>
                        <a href="https://www.openstreetmap.org/?mlat=-7.702790&amp;mlon=110.702294#map=18/-7.702790/110.702294" target="_blank" rel="noopener">Buka lokasi kantor desa</a>
                    </div>
                </div>

                <div class="kontak-card">
                    <h3>Informasi Kontak</h3>

                    <div class="kontak-row">
                        <i class="ti ti-map-pin"></i>
                        <div>
                            <strong>Alamat</strong>
                            <span>Dusun 2, Desa Keden, Kecamatan Pedan,<br>
                            Kabupaten Klaten, Provinsi Jawa Tengah, 57468</span>
                        </div>
                    </div>

                    <div class="kontak-row">
                        <i class="ti ti-phone"></i>
                        <div>
                            <strong>Telepon</strong>
                            <span>081328080645</span>
                        </div>
                    </div>

                    <div class="kontak-row">
                        <i class="ti ti-brand-instagram"></i>
                        <div>
                            <strong>Instagram</strong>
                            <span>@journeypdan_</span>
                        </div>
                    </div>
                </div>
            </div>


            <div class="upgrade-card contact-feedback-card">
                <h3><i class="ti ti-message-2"></i> Kritik dan Saran</h3>
                <p>Kritik dan saran sekarang dimasukkan ke fitur Kontak agar menu lebih ringkas. Masukan pengguna dipakai untuk memperbaiki kualitas data, tampilan peta, dan layanan WebGIS.</p>

                <?php if ($feedbackStatus !== ''): ?>
                    <div class="status-success"><?php echo h($feedbackStatus); ?></div>
                <?php endif; ?>
                <?php if ($feedbackError !== ''): ?>
                    <div class="status-error"><?php echo h($feedbackError); ?></div>
                <?php endif; ?>

                <form method="POST" action="#sec-kontak">
                    <?php echo csrfInput(); ?>
                    <input type="hidden" name="feedback_submit" value="1">
                    <div class="form-grid">
                        <div class="form-field">
                            <label for="feedback_nama">Nama</label>
                            <input type="text" id="feedback_nama" name="feedback_nama" placeholder="Nama pengirim" required>
                        </div>
                        <div class="form-field">
                            <label for="feedback_email">Email/Instansi (opsional)</label>
                            <input type="text" id="feedback_email" name="feedback_email" placeholder="Email atau instansi">
                        </div>
                        <div class="form-field full">
                            <label for="feedback_kategori">Kategori</label>
                            <select id="feedback_kategori" name="feedback_kategori">
                                <option>Data Pertanahan</option>
                                <option>Fitur WebGIS</option>
                                <option>Desain UI/UX</option>
                                <option>Download/Tambah Data</option>
                                <option>Keamanan dan Akses</option>
                                <option>Lainnya</option>
                            </select>
                        </div>
                        <div class="form-field full">
                            <label for="feedback_pesan">Kritik/Saran</label>
                            <textarea id="feedback_pesan" name="feedback_pesan" placeholder="Tulis masukan dengan jelas..." required></textarea>
                        </div>
                    </div>
                    <div class="btn-row">
                        <button class="action-btn" type="submit"><i class="ti ti-send"></i> Kirim Masukan</button>
                    </div>
                </form>
            </div>

            <div class="copyright-bar">
                © 2026 Powered by Kelompok 3 VTR-C PTRP 2023 &nbsp;·&nbsp; SIFORTA Desa Keden, Kecamatan Pedan
            </div>
        </div>

        <div class="footer-strip">
            <div class="footer-strip-contacts">
                <span><i class="ti ti-map-pin"></i> Dusun 2, Desa Keden, Kec. Pedan, Kab. Klaten, 57468</span>
                <span><i class="ti ti-phone"></i> 081328080645</span>
                <span><i class="ti ti-brand-instagram"></i> @journeypdan_</span>
            </div>
            <div class="footer-strip-copy">© 2026 Kelompok 3 VTR-C PTRP 2023</div>
        </div>
    </section>

</div><!-- end .main -->

<!-- ============================================================
     LOGIN / BUAT AKUN MODAL - MODEL GEOPORTAL, TAMU, ROLE KHUSUS
     ============================================================ -->
<div id="loginModal" style="<?php echo (!$isLoggedIn || $loginError !== '' || $registerError !== '') ? 'display:flex;' : ''; ?>">
    <div class="login-box simple-login-card">
        <div class="simple-login-top">
            <div class="simple-login-icon">🔐</div>
            <h3 id="authTitle"><?php echo $authMode === 'register' ? 'Buat Akun' : 'Masuk'; ?></h3>
            <p>Sistem Informasi Pertanahan Desa Keden</p>
        </div>

        <div class="simple-login-body">
            <div class="simple-login-tabs" aria-label="Pilihan form autentikasi">
                <button type="button" id="switchLoginBtn" class="simple-login-tab <?php echo $authMode === 'login' ? 'active' : ''; ?>" onclick="showAuthForm('login')">Masuk</button>
                <button type="button" id="switchRegisterBtn" class="simple-login-tab <?php echo $authMode === 'register' ? 'active' : ''; ?>" onclick="showAuthForm('register')">Buat Akun</button>
            </div>

            <form class="guest-form" action="<?php echo h(strtok($_SERVER['REQUEST_URI'], '?')); ?>" method="POST">
                <?php echo csrfInput(); ?>
                <input type="hidden" name="guest_submit" value="1">
                <button type="submit" class="simple-login-guest"><span>👀</span> Masuk sebagai Tamu</button>
            </form>

            <div class="simple-login-divider">Akses Pengguna Khusus</div>

            <?php if ($loginError !== ''): ?>
                <div class="login-error auth-message login-message"><?php echo h($loginError); ?></div>
            <?php endif; ?>

            <?php if ($registerError !== ''): ?>
                <div class="login-error auth-message register-message"><?php echo h($registerError); ?></div>
            <?php endif; ?>

            <form id="loginForm" class="auth-form <?php echo $authMode === 'login' ? 'active' : ''; ?>" action="<?php echo h(strtok($_SERVER['REQUEST_URI'], '?')); ?>" method="POST">
                <?php echo csrfInput(); ?>
                <input type="hidden" name="login_submit" value="1">

                <label class="login-label" for="login_role_hint_select">Mode Akses</label>
                <div class="simple-role-select">
                    <select id="login_role_hint_select" name="login_role_hint" required>
                        <option value="mahasiswa">Mahasiswa / Peneliti</option>
                        <option value="instansi">Instansi</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>

                <label class="login-label" for="username">Username atau Gmail</label>
                <div class="login-input-wrap">
                    <i class="ti ti-user"></i>
                    <input type="text" id="username" name="username" placeholder="contoh: admin atau nama@gmail.com" autocomplete="username" required>
                </div>

                <label class="login-label" for="password">Password Website</label>
                <div class="login-input-wrap">
                    <i class="ti ti-lock"></i>
                    <input type="password" id="password" name="password" placeholder="Masukkan password" autocomplete="current-password" required>
                    <button type="button" class="password-eye" onclick="togglePasswordInput('password', this)">Lihat</button>
                </div>

                <div class="login-row">
                    <label><input type="checkbox" name="remember"> Ingat saya</label>
                    <span class="login-forgot">Lupa password?</span>
                </div>

                <button type="submit" class="simple-login-submit">MASUK</button>

                <div class="simple-login-linkbox">
                    Belum punya akun? <button type="button" onclick="showAuthForm('register')">Buat akun di sini</button>
                </div>
            </form>

            <form id="registerForm" class="auth-form <?php echo $authMode === 'register' ? 'active' : ''; ?>" action="<?php echo h(strtok($_SERVER['REQUEST_URI'], '?')); ?>" method="POST">
                <?php echo csrfInput(); ?>
                <input type="hidden" name="register_submit" value="1">

                <label class="login-label" for="register_role">Jenis Pengguna Baru</label>
                <div class="simple-role-select">
                    <select id="register_role" name="register_role" required>
                        <option value="mahasiswa">Mahasiswa / Peneliti</option>
                        <option value="instansi">Instansi</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>

                <label class="login-label" for="register_email">Gmail</label>
                <div class="login-input-wrap">
                    <i class="ti ti-mail"></i>
                    <input type="email" id="register_email" name="register_email" placeholder="contoh: nama@gmail.com" autocomplete="email" required>
                </div>

                <label class="login-label" for="register_username">Username</label>
                <div class="login-input-wrap">
                    <i class="ti ti-user-plus"></i>
                    <input type="text" id="register_username" name="register_username" placeholder="Buat username" autocomplete="username" required>
                </div>

                <label class="login-label" for="register_password">Password Website</label>
                <div class="login-input-wrap">
                    <i class="ti ti-lock"></i>
                    <input type="password" id="register_password" name="register_password" placeholder="Minimal 6 karakter" autocomplete="new-password" required>
                    <button type="button" class="password-eye" onclick="togglePasswordInput('register_password', this)">Lihat</button>
                </div>

                <label class="login-label" for="register_password_confirm">Ulangi Password</label>
                <div class="login-input-wrap">
                    <i class="ti ti-lock-check"></i>
                    <input type="password" id="register_password_confirm" name="register_password_confirm" placeholder="Ulangi password" autocomplete="new-password" required>
                    <button type="button" class="password-eye" onclick="togglePasswordInput('register_password_confirm', this)">Lihat</button>
                </div>

                <button type="submit" class="simple-login-submit">BUAT AKUN</button>

                <div class="simple-login-linkbox">
                    Sudah punya akun? <button type="button" onclick="showAuthForm('login')">Masuk di sini</button>
                </div>
            </form>

            <?php if ($isLoggedIn): ?>
                <button class="simple-login-cancel" onclick="closeLogin()">Batal</button>
            <?php endif; ?>

            <div class="simple-login-guide">
                <a href="<?php echo h(DRIVE_GUIDE_URL); ?>" target="_blank" rel="noopener">
                    <i class="ti ti-book"></i> Panduan Penggunaan SIFORTA
                </a>
                <span>Buka panduan penggunaan website melalui Google Drive.</span>
            </div>
        </div>
    </div>
</div>

<?php if ($canViewPopup): ?>
<!-- ============================================================
     POPUP ATRIBUT PETA
     ============================================================ -->
<div id="popupOverlay" onclick="if (event.target === this) closePopup()">
    <div class="popup-box" role="dialog" aria-modal="true" aria-labelledby="popupJudul">
        <div class="popup-header">
            <div class="popup-title-wrap">
                <span class="popup-pin">📍</span>
                <div>
                    <small id="popupKategori">INFORMASI BIDANG</small>
                    <h3 id="popupJudul">Informasi Bidang Tanah</h3>
                </div>
            </div>
            <button type="button" class="popup-header-close" onclick="closePopup()" aria-label="Tutup popup">×</button>
        </div>
        <div id="popupContent"></div>
    </div>
</div>
<?php endif; ?>

<!-- ============================================================
     LEAFLET JS
     ============================================================ -->
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<script>
const IS_LOGGED_IN = <?php echo $isLoggedIn ? 'true' : 'false'; ?>;
const CAN_VIEW_POPUP = <?php echo $canViewPopup ? 'true' : 'false'; ?>;
const CAN_DOWNLOAD_DATA = <?php echo $canDownload ? 'true' : 'false'; ?>;
const CAN_ADD_DATA = <?php echo $canAddData ? 'true' : 'false'; ?>;
const USER_ROLE = <?php echo json_encode($currentRole); ?>;
const SHOULD_PLAY_WELCOME = <?php echo $shouldPlayWelcomeVoice ? 'true' : 'false'; ?>;

/* ============================================================
   NAVIGASI & SCROLL SPY
   ============================================================ */
const mainEl   = document.getElementById('mainScroll');
const sections = ['sec-home','sec-profil','sec-infografis','sec-peta','sec-layanan','sec-tentang','sec-kontak'];
const navAs    = sections.map(function(id) {
    return document.querySelector('.nav-links a[href="#' + id + '"]');
});
const sectionLabels = {
    'sec-home': 'Home',
    'sec-profil': 'Profil Desa',
    'sec-infografis': 'Infografis',
    'sec-peta': 'Peta Desa',
    'sec-layanan': 'Layanan Data',
    'sec-tentang': 'Tentang SIFORTA',
    'sec-kontak': 'Kontak dan Kritik/Saran'
};
const siteSearchInput = document.getElementById('siteSearchInput');
const searchResults   = document.getElementById('searchResults');

function setActiveNavById(id) {
    navAs.forEach(function(a) {
        if (a) a.classList.remove('active');
    });
    var active = document.querySelector('.nav-links a[href="#' + id + '"]');
    if (active) active.classList.add('active');
}

function navClick(el) {
    if (!el) return;
    var href = el.getAttribute('href') || el.dataset.target || '';
    if (!href) return;
    if (href.charAt(0) === '#') href = href.substring(1);
    scrollToSection(href);
}

function getStickyOffset() {
    var nav = document.querySelector('.navbar');
    return nav ? (nav.offsetHeight + 18) : 110;
}

function getSectionTop(sec) {
    if (!sec) return 0;
    return Math.max(0, window.pageYOffset + sec.getBoundingClientRect().top - getStickyOffset());
}

function syncLocationHash(id) {
    if (!id) return;
    if (window.history && window.history.replaceState) {
        window.history.replaceState(null, '', '#' + id);
    } else {
        window.location.hash = id;
    }
}

function scrollToSection(id, behavior) {
    var sec = document.getElementById(id);
    if (!sec) return;
    window.scrollTo({ top: getSectionTop(sec), behavior: behavior || 'smooth' });
    setActiveNavById(id);
    syncLocationHash(id);
}

function updateActiveNavOnScroll() {
    var current = sections[0];
    var threshold = window.pageYOffset + getStickyOffset() + 36;

    sections.forEach(function(id) {
        var sec = document.getElementById(id);
        if (!sec) return;
        var secTop = window.pageYOffset + sec.getBoundingClientRect().top;
        if (secTop <= threshold) {
            current = id;
        }
    });

    setActiveNavById(current);
}

function initAnchorNavigation() {
    document.querySelectorAll('a[href^="#sec-"]').forEach(function(anchor) {
        anchor.addEventListener('click', function(ev) {
            ev.preventDefault();
            navClick(anchor);
        });
    });

    var initialHash = (window.location.hash || '').replace('#', '').trim();
    if (initialHash && document.getElementById(initialHash)) {
        window.requestAnimationFrame(function() {
            scrollToSection(initialHash, 'auto');
        });
    } else {
        updateActiveNavOnScroll();
    }
}

function escapeRegex(text) {
    return text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function makeSnippet(content, keyword) {
    var lowerContent = content.toLowerCase();
    var lowerKeyword = keyword.toLowerCase();
    var index = lowerContent.indexOf(lowerKeyword);
    var start = index > 38 ? index - 38 : 0;
    var snippet = content.substring(start, start + 120).trim();
    if (start > 0) snippet = '...' + snippet;

    var regex = new RegExp('(' + escapeRegex(keyword) + ')', 'ig');
    return snippet.replace(regex, '<mark>$1</mark>');
}

function renderSearchResults() {
    var keyword = siteSearchInput.value.trim();

    if (keyword.length < 2) {
        searchResults.classList.remove('show');
        searchResults.innerHTML = '';
        return;
    }

    var results = [];

    sections.forEach(function(id) {
        var sec = document.getElementById(id);
        if (!sec) return;

        var content = sec.innerText.replace(/\s+/g, ' ').trim();
        if (content.toLowerCase().indexOf(keyword.toLowerCase()) !== -1 ||
            (sectionLabels[id] && sectionLabels[id].toLowerCase().indexOf(keyword.toLowerCase()) !== -1)) {
            results.push({
                id: id,
                title: sectionLabels[id] || id,
                snippet: makeSnippet(content, keyword)
            });
        }
    });

    if (results.length === 0) {
        searchResults.innerHTML = '<div class="search-empty">Tidak ada hasil untuk <strong>' + keyword + '</strong>.</div>';
        searchResults.classList.add('show');
        return;
    }

    searchResults.innerHTML = results.map(function(item) {
        return '<button type="button" onclick="goToSearchResult(\'' + item.id + '\')">' +
            '<span class="search-title">' + item.title + '</span>' +
            '<span class="search-snippet">' + item.snippet + '</span>' +
        '</button>';
    }).join('');

    searchResults.classList.add('show');
}

function goToSearchResult(id) {
    searchResults.classList.remove('show');
    siteSearchInput.value = '';
    scrollToSection(id);
}

if (siteSearchInput) {
    siteSearchInput.addEventListener('input', renderSearchResults);
    siteSearchInput.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            var first = searchResults.querySelector('button');
            if (first) first.click();
        } else if (e.key === 'Escape') {
            searchResults.classList.remove('show');
        }
    });
}

document.addEventListener('click', function(e) {
    if (!e.target.closest('.site-search')) {
        searchResults.classList.remove('show');
    }
});

window.addEventListener('scroll', updateActiveNavOnScroll, { passive: true });
window.addEventListener('resize', updateActiveNavOnScroll, { passive: true });
window.addEventListener('load', updateActiveNavOnScroll);
window.addEventListener('hashchange', function() {
    var id = (window.location.hash || '').replace('#', '').trim();
    if (id && document.getElementById(id)) {
        scrollToSection(id, 'auto');
    }
});
initAnchorNavigation();
repairProfileDocumentImages();
setupAmbientMusic();

/* ============================================================
   INFOGRAFIS AGAMA — RENDER DARI DATA REAL-TIME
   ============================================================ */
var agamaIcons = {
    Islam: '🕌',
    Kristen: '✝️',
    Katolik: '⛪',
    Hindu: '🕉️',
    Budha: '☸️',
    Konghucu: '⛩️'
};

function formatNumberId(value) {
    var number = Number(value || 0);
    return number.toLocaleString('id-ID');
}

function formatYearId(value) {
    return String(Number(value || 0));
}

function formatDecimalId(value) {
    var number = Number(value || 0);
    return number.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}



function tryMemberPhotoFallback(img) {
    var fallbacks = [];
    try {
        fallbacks = JSON.parse(img.getAttribute('data-fallbacks') || '[]');
    } catch (err) {
        fallbacks = [];
    }

    var index = parseInt(img.getAttribute('data-fallback-index') || '0', 10);
    if (index < fallbacks.length) {
        img.setAttribute('data-fallback-index', String(index + 1));
        img.src = fallbacks[index];
        return;
    }

    img.style.display = 'none';
    var placeholder = img.parentElement ? img.parentElement.querySelector('.team-photo-placeholder') : null;
    if (placeholder) {
        placeholder.style.display = 'grid';
    }
}

function setText(id, value) {
    var el = document.getElementById(id);
    if (el) el.textContent = value;
}

function renderAgamaChart(agama, totalPenduduk) {
    var agamaGrid = document.getElementById('agamaGrid');
    if (!agamaGrid) return;

    var data = agama || {};
    var ordered = ['Islam', 'Kristen', 'Katolik', 'Hindu', 'Budha', 'Konghucu'];
    var total = Number(totalPenduduk || 0);
    if (!total) {
        total = ordered.reduce(function(sum, key) { return sum + Number(data[key] || 0); }, 0);
    }

    agamaGrid.innerHTML = '';
    ordered.forEach(function(key) {
        var jiwa = Number(data[key] || 0);
        var pct = total > 0 ? Math.round((jiwa / total) * 100) : 0;
        agamaGrid.innerHTML +=
            '<div class="agama-item">' +
                '<div class="agama-item-header">' +
                    '<div class="agama-name">' + (agamaIcons[key] || '•') + ' ' + key + '</div>' +
                    '<div class="agama-count">' + formatNumberId(jiwa) + '</div>' +
                '</div>' +
                '<div class="agama-track">' +
                    '<div class="agama-fill" style="width:' + (pct < 2 && jiwa > 0 ? 2 : pct) + '%"></div>' +
                '</div>' +
            '</div>';
    });
}

renderAgamaChart(<?php echo json_encode($rtAgama, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>, <?php echo (int)($rtProfil['total_penduduk'] ?? 4333); ?>);


/* ============================================================
   LAYANAN DATA TABS
   ============================================================ */
function showServicePanel(name) {
    document.querySelectorAll('.service-tab-v7').forEach(function(btn) {
        btn.classList.toggle('active', btn.getAttribute('data-service-tab') === name);
    });
    document.querySelectorAll('.service-panel-v7').forEach(function(panel) {
        panel.classList.toggle('active', panel.getAttribute('data-service-panel') === name);
    });
}

/* ============================================================
   LOGIN MODAL
   ============================================================ */
function setLoginModalState(show) {
    var modal = document.getElementById('loginModal');
    if (!modal) return;
    modal.style.display = show ? 'flex' : 'none';
    document.body.classList.toggle('has-login-modal', show);
}

function openLogin() {
    setLoginModalState(true);
    showAuthForm('login');
}

function closeLogin() {
    <?php if ($isLoggedIn): ?>
    setLoginModalState(false);
    <?php endif; ?>
}

function selectLoginRole(role, button) {
    var select = document.getElementById('login_role_hint_select');
    if (select && role) select.value = role;
}

function togglePasswordInput(inputId, button) {
    var input = document.getElementById(inputId);
    if (!input) return;
    if (input.type === 'password') {
        input.type = 'text';
        if (button) button.textContent = 'Tutup';
    } else {
        input.type = 'password';
        if (button) button.textContent = 'Lihat';
    }
}

function speakWelcomeSiforta() {
    var message = 'Selamat Datang di Website Siforta Desa Keden';
    var toast = document.createElement('div');
    toast.className = 'welcome-toast';
    toast.innerHTML = '<strong>Login berhasil</strong>Selamat Datang di Website Siforta Desa Keden<button type="button">Putar suara sambutan</button>';
    document.body.appendChild(toast);

    function playVoice() {
        if (!('speechSynthesis' in window)) return;
        window.speechSynthesis.cancel();
        var utterance = new SpeechSynthesisUtterance(message);
        utterance.lang = 'id-ID';
        utterance.rate = 0.95;
        utterance.pitch = 1;
        window.speechSynthesis.speak(utterance);
    }

    var button = toast.querySelector('button');
    if (button) button.addEventListener('click', playVoice);

    setTimeout(playVoice, 450);
    setTimeout(function() {
        if (toast && toast.parentNode) toast.parentNode.removeChild(toast);
    }, 8500);
}

document.addEventListener('DOMContentLoaded', function() {
    if (SHOULD_PLAY_WELCOME) {
        speakWelcomeSiforta();
    }
});

document.addEventListener('DOMContentLoaded', function() {
    var initialMode = <?php echo json_encode($authMode); ?>;
    var isLoggedInNow = <?php echo $isLoggedIn ? 'true' : 'false'; ?>;

    if (!isLoggedInNow || initialMode === 'register') {
        setLoginModalState(true);
    }

    showAuthForm(initialMode === 'register' ? 'register' : 'login');
});

function showAuthForm(mode) {
    var loginForm = document.getElementById('loginForm');
    var registerForm = document.getElementById('registerForm');
    var title = document.getElementById('authTitle');
    var loginBtn = document.getElementById('switchLoginBtn');
    var registerBtn = document.getElementById('switchRegisterBtn');
    var messages = document.querySelectorAll('.auth-message');

    messages.forEach(function(msg) {
        msg.style.display = 'none';
    });

    [loginBtn, registerBtn].forEach(function(btn) {
        if (btn) btn.classList.remove('active');
    });

    if (mode === 'register') {
        if (loginForm) loginForm.classList.remove('active');
        if (registerForm) registerForm.classList.add('active');
        if (title) title.textContent = 'Buat Akun';
        if (registerBtn) registerBtn.classList.add('active');
    } else {
        if (registerForm) registerForm.classList.remove('active');
        if (loginForm) loginForm.classList.add('active');
        if (title) title.textContent = 'Masuk';
        if (loginBtn) loginBtn.classList.add('active');
    }
}

function switchAuthMode(mode) {
    showAuthForm(mode);
}

function toggleMapPanel(button) {
    var section = button.closest('.map-panel-section');
    if (section) {
        section.classList.toggle('collapsed');
    }
}

function repairProfileDocumentImages() {
    var images = document.querySelectorAll('.profile-doc-image');
    images.forEach(function(img) {
        var placeholder = img.nextElementSibling;
        var candidates = String(img.dataset.fallbackSrcs || '').split('|').map(function(item) { return item.trim(); }).filter(Boolean);
        var current = String(img.getAttribute('src') || '').trim();
        if (current) candidates.unshift(current);

        function showPlaceholder() {
            img.style.display = 'none';
            img.classList.remove('is-ready');
            if (placeholder) placeholder.style.display = 'grid';
        }

        function showImage(path) {
            img.src = path;
            img.style.display = 'block';
            img.classList.add('is-ready');
            if (placeholder) placeholder.style.display = 'none';
        }

        function testCandidate(index) {
            if (index >= candidates.length) {
                showPlaceholder();
                return;
            }
            var candidate = candidates[index];
            var probe = new Image();
            probe.onload = function() { showImage(candidate); };
            probe.onerror = function() { testCandidate(index + 1); };
            probe.src = candidate;
        }

        img.style.display = 'none';
        if (placeholder) placeholder.style.display = 'grid';
        testCandidate(0);
    });
}

function setupAmbientMusic() {}

/* ============================================================
   POPUP ATRIBUT
   ============================================================ */
function closePopup() {
    var popup = document.getElementById('popupOverlay');
    if (popup) popup.style.display = 'none';

    // Hilangkan highlight batas saat popup ditutup
    if (window.clearSelectedFeature) {
        window.clearSelectedFeature();
    }
}

/* ============================================================
   LEAFLET MAP
   ============================================================ */
document.addEventListener('DOMContentLoaded', function () {

    var map = L.map('map', {
        zoomControl: true
    }).setView([-7.690489, 110.698570], 15);

    /* --- Basemap: citra satelit + peta jalan --- */
    var satelliteBase = L.tileLayer(
        'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
        {
            maxZoom: 22,
            attribution: 'Tiles © Esri'
        }
    );

    var osmBase = L.tileLayer(
        'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
        {
            maxZoom: 22,
            attribution: '© OpenStreetMap contributors'
        }
    );

    var hotBase = L.tileLayer(
        'https://{s}.tile.openstreetmap.fr/hot/{z}/{x}/{y}.png',
        {
            maxZoom: 20,
            attribution: '© OpenStreetMap contributors, HOT'
        }
    );

    var currentBaseLayer = satelliteBase.addTo(map);

    /* --- Highlight batas bidang/penggunaan lahan yang diklik --- */
    var selectedFeatureLayer = null;
    var currentLayerOpacity = null;

    function applyCurrentOpacity(styleObj) {
        styleObj = styleObj || {};

        if (currentLayerOpacity !== null) {
            styleObj.opacity = currentLayerOpacity;
            styleObj.fillOpacity = currentLayerOpacity * 0.55;
        }

        return styleObj;
    }

    function clearSelectedFeature() {
        if (selectedFeatureLayer && selectedFeatureLayer.layer && selectedFeatureLayer.baseStyleFn) {
            selectedFeatureLayer.layer.setStyle(
                applyCurrentOpacity(
                    selectedFeatureLayer.baseStyleFn(selectedFeatureLayer.layer.feature)
                )
            );
        }

        selectedFeatureLayer = null;
    }

    function highlightFeature(layer, baseStyleFn) {
        clearSelectedFeature();

        selectedFeatureLayer = {
            layer: layer,
            baseStyleFn: baseStyleFn
        };

        layer.setStyle({
            color: '#00e5ff',
            weight: 5,
            opacity: 1,
            dashArray: '8,4'
        });

        if (layer.bringToFront) {
            layer.bringToFront();
        }
    }

    function reHighlightSelectedFeature() {
        if (selectedFeatureLayer && selectedFeatureLayer.layer) {
            selectedFeatureLayer.layer.setStyle({
                color: '#00e5ff',
                weight: 5,
                opacity: 1,
                dashArray: '8,4'
            });

            if (selectedFeatureLayer.layer.bringToFront) {
                selectedFeatureLayer.layer.bringToFront();
            }
        }
    }

    // Dipanggil oleh closePopup() yang berada di luar DOMContentLoaded
    window.clearSelectedFeature = clearSelectedFeature;


  /* --- Helper ambil atribut GeoJSON --- */
function getAttr(props, keys) {
    props = props || {};
    var wanted = keys.map(function(k) {
        return String(k).toLowerCase().replace(/[^a-z0-9]/g, '');
    });

    for (var key in props) {
        var clean = String(key).toLowerCase().replace(/[^a-z0-9]/g, '');
        if (wanted.indexOf(clean) !== -1) {
            return props[key];
        }
    }

    return '';
}

/* --- Buka popup dari GeoJSON --- */
function bukaPopupGeoJSON(kategori, judul, props) {
    if (!CAN_VIEW_POPUP) return;

    var overlay = document.getElementById('popupOverlay');
    if (!overlay) return;

    document.getElementById('popupKategori').textContent = kategori;
    document.getElementById('popupJudul').textContent = judul;
    document.getElementById('popupContent').innerHTML =
        '<div class="popup-data-group">' +
            '<div class="popup-group-title">' + kategori + '</div>' +
            buatKartuAtribut(props || {}) +
        '</div>';

    overlay.style.display = 'flex';
}

/* --- Helper ambil atribut tanpa peduli huruf besar/kecil/spasi/underscore --- */
function getAttr(props, keys) {
    props = props || {};

    var targetKeys = keys.map(function(k) {
        return String(k).toLowerCase().replace(/[^a-z0-9]/g, '');
    });

    for (var key in props) {
        var cleanKey = String(key).toLowerCase().replace(/[^a-z0-9]/g, '');
        if (targetKeys.indexOf(cleanKey) !== -1) {
            return props[key];
        }
    }

    return '';
}

/* --- Layer Persil dari GeoJSON --- */
var persilLayer = L.geoJSON(null, {
    style: stylePersil,
    onEachFeature: function(feature, layer) {
        layer.on('click', function(e) {
            L.DomEvent.stopPropagation(e);

            if (!CAN_VIEW_POPUP) return;

            highlightFeature(layer, stylePersil);

            bukaPopupGeoJSON(
                'BIDANG TANAH',
                'Informasi Bidang Tanah',
                feature.properties
            );
        });
    }
}).addTo(map);

/* --- Layer Penggunaan Lahan dari GeoJSON --- */
var plLayer = L.geoJSON(null, {
    style: stylePL,
    onEachFeature: function(feature, layer) {
        layer.on('click', function(e) {
            L.DomEvent.stopPropagation(e);

            if (!CAN_VIEW_POPUP) return;

            highlightFeature(layer, stylePL);

            bukaPopupGeoJSON(
                'PENGGUNAAN LAHAN',
                'Informasi Penggunaan Lahan',
                feature.properties
            );
        });
    }
});
    
/* --- Helper ambil atribut tanpa peduli huruf besar/kecil/spasi/underscore --- */
function getAttr(props, keys) {
    props = props || {};

    var targetKeys = keys.map(function(k) {
        return String(k).toLowerCase().replace(/[^a-z0-9]/g, '');
    });

    for (var key in props) {
        var cleanKey = String(key).toLowerCase().replace(/[^a-z0-9]/g, '');
        if (targetKeys.indexOf(cleanKey) !== -1) {
            return props[key];
        }
    }

    return '';
}

function stylePersil(feature) {
    var props = feature.properties || {};

    // Di GeoJSON persil kamu, kolom hak ada di HM dan STATUS
    var hak = String(
        props.STATUS ||
        props.HM ||
        ''
    ).toLowerCase();

    var warna = '#15d44b'; // default Hak Milik

    if (hak.includes('guna bangunan') || hak.includes('hgb')) {
        warna = '#a516ec'; // Hak Guna Bangunan
    } else if (hak.includes('milik') || hak.includes('hm')) {
        warna = '#15d44b'; // Hak Milik
    } else if (hak.includes('pakai') || hak.includes('hp')) {
        warna = '#ffd84d'; // Hak Pakai
    } else if (hak.includes('jaringan')) {
        warna = '#d11b33'; // Jaringan Jalan
    }

    return {
        color: '#0b2f1c',
        weight: 1,
        fillColor: warna,
        fillOpacity: 0.75,
        opacity: 1
    };
}

function stylePL(feature) {
    var props = feature.properties || {};

    // Di GeoJSON penggunaan lahan kamu, kategori paling jelas ada di JENIS, KEGIATAN, JENIS_BANG, Penggunaan
    var jenis = String(
        props.JENIS_BANG ||
        props.JENIS ||
        props.KEGIATAN ||
        props.Penggunaan ||
        ''
    ).toLowerCase();

    var warna = '#77cb64'; // default

    if (jenis.includes('bangunan hunian') || jenis.includes('hunian')) {
        warna = '#f4e604';
    } else if (jenis.includes('pendidikan lainnya')) {
        warna = '#d9bd84';
    } else if (jenis.includes('pendidikan dasar')) {
        warna = '#7bd2b5';
    } else if (jenis.includes('perdagangan') || jenis.includes('jasa')) {
        warna = '#e31c5f';
    } else if (jenis.includes('jalan')) {
        warna = '#7337cd';
    } else if (jenis.includes('kantor') || jenis.includes('pemerintahan')) {
        warna = '#ea36f0';
    } else if (jenis.includes('kebun')) {
        warna = '#0ff01e';
    } else if (jenis.includes('klinik')) {
        warna = '#de78c5';
    } else if (jenis.includes('lapangan')) {
        warna = '#77e219';
    } else if (jenis.includes('masjid')) {
        warna = '#dc3b58';
    } else if (jenis.includes('menara')) {
        warna = '#877ceb';
    } else if (jenis.includes('musala') || jenis.includes('mushola') || jenis.includes('surau') || jenis.includes('langgar')) {
        warna = '#7389eb';
    } else if (jenis.includes('pabrik') || jenis.includes('industri')) {
        warna = '#89cfe6';
    } else if (jenis.includes('pekarangan')) {
        warna = '#77cb64';
    } else if (jenis.includes('pemakaman') || jenis.includes('makam')) {
        warna = '#1e70cd';
    } else if (jenis.includes('posyandu')) {
        warna = '#e46b1f';
    } else if (jenis.includes('pusat perdagangan') || jenis.includes('tradisional')) {
        warna = '#ccc652';
    } else if (jenis.includes('rumah toko') || jenis.includes('ruko')) {
        warna = '#df5093';
    } else if (jenis.includes('sawah')) {
        warna = '#419a18';
    } else if (jenis.includes('sungai')) {
        warna = '#458ce9';
    }

    return {
        color: '#0b2f1c',
        weight: 1,
        fillColor: warna,
        fillOpacity: 0.75,
        opacity: 1
    };
}
    

/* --- Query, filter, dan analisis data GeoJSON --- */
var allPersilData = null;
var allPlData = null;

function normalizeText(value) {
    return String(value || '').toLowerCase().trim();
}

function objectContainsQuery(props, query) {
    if (!query) return true;
    return JSON.stringify(props || {}).toLowerCase().indexOf(query.toLowerCase()) !== -1;
}

function getHakValue(feature) {
    var props = feature.properties || {};
    return String(props.STATUS || props.HM || props.HAK || props.JENIS_HAK || props.TIPE_HAK || '').toLowerCase();
}

function getPLValue(feature) {
    var props = feature.properties || {};
    var raw = getAttr(props, ['JENIS_BANG','JENIS BANG','JENIS','KEGIATAN','Penggunaan','PENGGUNAAN','PENGGUNAAN_LAHAN','PENGGUNAAN LAHAN','PL','KETERANGAN','NAMOBJ','DESKRIPSI','REMARK']);
    var value = String(raw || 'Tidak diketahui').trim();
    return value || 'Tidak diketahui';
}

function normalizePLValue(value) {
    var text = normalizeText(value).replace(/\s+/g, ' ').replace(/[–—]/g, '-').trim();
    if (!text) return 'tidak diketahui';
    var aliases = {
        'bangunan hunian': 'bangunan hunian',
        'rumah tinggal': 'bangunan hunian',
        'permukiman': 'bangunan hunian',
        'perumahan': 'bangunan hunian',
        'perdagangan': 'perdagangan & jasa',
        'perdagangan dan jasa': 'perdagangan & jasa',
        'perdagangan & jasa': 'perdagangan & jasa',
        'jasa': 'perdagangan & jasa',
        'kantor': 'kantor pemerintahan',
        'kantor pemerintahan': 'kantor pemerintahan',
        'jalan': 'jalan',
        'jaringan jalan': 'jalan',
        'kebun': 'kebun campuran',
        'kebun campuran': 'kebun campuran',
        'pekarangan': 'pekarangan',
        'sawah': 'sawah',
        'sungai': 'sungai'
    };
    return aliases[text] || text;
}

function toTitleCaseWords(value) {
    return String(value || '').toLowerCase().split(' ').filter(Boolean).map(function(word) {
        if (word === '&') return '&';
        return word.charAt(0).toUpperCase() + word.slice(1);
    }).join(' ');
}

function prettifyPLLabel(value) {
    var normalized = normalizePLValue(value);
    if (normalized === 'tidak diketahui') return 'Tidak diketahui';
    if (normalized === 'perdagangan & jasa') return 'Perdagangan & Jasa';
    return toTitleCaseWords(normalized);
}

function buildDynamicPLOptionsMarkup(features) {
    var counts = {};
    (features || []).forEach(function(feature) {
        var key = normalizePLValue(getPLValue(feature)) || 'tidak diketahui';
        counts[key] = (counts[key] || 0) + 1;
    });
    var priority = ['bangunan hunian','perdagangan & jasa','jalan','kantor pemerintahan','kebun campuran','pekarangan','sawah','sungai','tidak diketahui'];
    var keys = Object.keys(counts).sort(function(a, b) {
        var pa = priority.indexOf(a);
        var pb = priority.indexOf(b);
        if (pa !== -1 || pb !== -1) {
            if (pa === -1) return 1;
            if (pb === -1) return -1;
            return pa - pb;
        }
        return prettifyPLLabel(a).localeCompare(prettifyPLLabel(b), 'id');
    });
    return keys.map(function(key) {
        return '<option value="pl:' + key.replace(/\"/g, '&quot;') + '">' + prettifyPLLabel(key) + ' (' + counts[key] + ')' + '</option>';
    }).join('');
}

function populateDynamicPLFilterOptions(selectEl) {
    selectEl = selectEl || document.getElementById('hakFilterSelect');
    if (!selectEl) return;
    var previous = String(selectEl.value || '').toLowerCase();
    var html = '' +
        '<option value="">Semua kategori</option>' +
        '<optgroup label="Status Hak Persil">' +
            '<option value="hak:milik">Hak Milik</option>' +
            '<option value="hak:guna bangunan">Hak Guna Bangunan</option>' +
            '<option value="hak:pakai">Hak Pakai</option>' +
            '<option value="hak:jaringan">Jaringan Jalan</option>' +
        '</optgroup>' +
        '<optgroup label="Penggunaan Lahan">' +
            (buildDynamicPLOptionsMarkup((allPlData && allPlData.features) ? allPlData.features : []) || '<option value="pl:tidak diketahui">Tidak diketahui</option>') +
        '</optgroup>';
    selectEl.innerHTML = html;
    if (previous && selectEl.querySelector('option[value="' + previous.replace(/\"/g, '\\\"') + '"]')) {
        selectEl.value = previous;
    }
}

function readableHak(feature) {
    var hak = getHakValue(feature);
    if (hak.indexOf('guna bangunan') !== -1 || hak.indexOf('hgb') !== -1) return 'Hak Guna Bangunan';
    if (hak.indexOf('milik') !== -1 || hak === 'hm' || hak.indexOf('hm') !== -1) return 'Hak Milik';
    if (hak.indexOf('pakai') !== -1 || hak === 'hp' || hak.indexOf('hp') !== -1) return 'Hak Pakai';
    if (hak.indexOf('jaringan') !== -1) return 'Jaringan Jalan';
    return hak ? hak.toUpperCase() : 'Tidak diketahui';
}

function currentMapQuery() {
    var input = document.getElementById('mapSearchInput');
    return input ? input.value.trim() : '';
}

function currentMapFilter() {
    var select = document.getElementById('hakFilterSelect');
    return select ? select.value.trim().toLowerCase() : '';
}

function currentHakFilter() {
    var value = currentMapFilter();
    if (!value) return '';
    if (value.indexOf('hak:') === 0) return value.replace('hak:', '');
    if (value.indexOf('pl:') === 0) return '';
    return value; // menjaga kompatibilitas kalau masih ada value lama
}

function currentPlFilter() {
    var value = currentMapFilter();
    if (value.indexOf('pl:') === 0) return normalizePLValue(value.replace('pl:', ''));
    return '';
}

function filteredPersilFeatures() {
    var features = (allPersilData && allPersilData.features) ? allPersilData.features : [];
    var q = currentMapQuery();
    var hakFilter = currentHakFilter();

    return features.filter(function(feature) {
        var okQuery = objectContainsQuery(feature.properties, q);
        var okHak = !hakFilter || getHakValue(feature).indexOf(hakFilter) !== -1;
        return okQuery && okHak;
    });
}

function filteredPlFeatures() {
    var features = (allPlData && allPlData.features) ? allPlData.features : [];
    var q = currentMapQuery();
    var plFilter = currentPlFilter();

    return features.filter(function(feature) {
        var okQuery = objectContainsQuery(feature.properties, q);
        var normalizedPL = normalizePLValue(getPLValue(feature));
        var okPl = !plFilter || normalizedPL === plFilter || normalizedPL.indexOf(plFilter) !== -1;
        return okQuery && okPl;
    });
}

function ensureLayerVisibleForQuery() {
    var hakFilter = currentHakFilter();
    var plFilter = currentPlFilter();
    var togglePersil = document.getElementById('togglePersil');
    var togglePL = document.getElementById('togglePL');

    if (hakFilter && togglePersil && !togglePersil.checked) {
        togglePersil.checked = true;
        persilLayer.addTo(map);
    }

    if (plFilter && togglePL && !togglePL.checked) {
        togglePL.checked = true;
        plLayer.addTo(map);
    }
}

function percent(part, total) {
    if (!total) return '0%';
    return Math.round((part / total) * 1000) / 10 + '%';
}

function buildCountMap(features, labelFn) {
    var counts = {};
    features.forEach(function(feature) {
        var label = labelFn(feature) || 'Tidak diketahui';
        counts[label] = (counts[label] || 0) + 1;
    });
    return counts;
}

function renderCountTable(tbodyId, counts, total) {
    var tbody = document.getElementById(tbodyId);
    if (!tbody) return;

    var entries = Object.keys(counts).map(function(key) {
        return { label: key, count: counts[key] };
    }).sort(function(a, b) { return b.count - a.count; });

    if (entries.length === 0) {
        tbody.innerHTML = '<tr><td colspan="3">Belum ada data.</td></tr>';
        return;
    }

    tbody.innerHTML = entries.slice(0, 14).map(function(item) {
        return '<tr><td>' + escapeHtml(item.label) + '</td><td>' + item.count.toLocaleString('id-ID') + '</td><td>' + percent(item.count, total) + '</td></tr>';
    }).join('');
}

function updateAnalysisDashboard() {
    var persilFeatures = (allPersilData && allPersilData.features) ? allPersilData.features : [];
    var plFeatures = (allPlData && allPlData.features) ? allPlData.features : [];
    var hakCounts = buildCountMap(persilFeatures, readableHak);
    var plCounts = buildCountMap(plFeatures, function(feature) { return getPLValue(feature); });

    var topHak = Object.keys(hakCounts).sort(function(a, b) { return hakCounts[b] - hakCounts[a]; })[0] || '-';

    var persilTotal = document.getElementById('analysisPersilTotal');
    var plTotal = document.getElementById('analysisPLTotal');
    var hakDominan = document.getElementById('analysisHakDominan');

    if (persilTotal) persilTotal.textContent = persilFeatures.length.toLocaleString('id-ID');
    if (plTotal) plTotal.textContent = plFeatures.length.toLocaleString('id-ID');
    if (hakDominan) hakDominan.textContent = topHak;

    renderCountTable('analysisHakTable', hakCounts, persilFeatures.length);
    renderCountTable('analysisPLTable', plCounts, plFeatures.length);
}

function refreshFilteredLayers() {
    ensureLayerVisibleForQuery();

    if (allPersilData) {
        persilLayer.clearLayers();
        persilLayer.addData({ type: 'FeatureCollection', features: filteredPersilFeatures() });
    }

    if (allPlData) {
        plLayer.clearLayers();
        plLayer.addData({ type: 'FeatureCollection', features: filteredPlFeatures() });
    }

    var opacityInput = document.getElementById('layerOpacity');
    if (opacityInput) updateLayerOpacity(opacityInput.value);

    updateMapQueryResults();
    updateLegendByActiveLayer();
}

function updateMapQueryResults() {
    var box = document.getElementById('mapQueryResults');
    if (!box) return;

    var q = currentMapQuery();
    var mapFilter = currentMapFilter();
    var hakFilter = currentHakFilter();
    var plFilter = currentPlFilter();
    var results = [];

    function featureBounds(feature) {
        var temp = L.geoJSON(feature);
        return temp.getBounds();
    }

    function getAnyTitle(props, fallback) {
        return props.NOP || props.NIB || props.NAMA || props.NAMOBJ || props.OBJECTID || props.Id || props.id || fallback;
    }

    if (!plFilter) {
        filteredPersilFeatures().slice(0, 8).forEach(function(feature, idx) {
            var props = feature.properties || {};
            results.push({
                type: 'Bidang',
                badge: 'Persil',
                title: getAnyTitle(props, 'Bidang ' + (idx + 1)),
                subtitle: readableHak(feature),
                feature: feature
            });
        });
    }

    if (!hakFilter) {
        filteredPlFeatures().slice(0, 8).forEach(function(feature, idx) {
            var props = feature.properties || {};
            var plName = getPLValue(feature);
            results.push({
                type: 'Lahan',
                badge: 'Penggunaan Lahan',
                title: getAnyTitle(props, plName || ('Lahan ' + (idx + 1))),
                subtitle: 'Kategori: ' + (plName || 'Tidak diketahui'),
                feature: feature
            });
        });
    }

    if (!q && !mapFilter) {
        box.innerHTML = '<div class="map-panel-note">Masukkan kata kunci atau pilih status hak/kategori penggunaan lahan untuk menjelajah informasi peta.</div>';
        return;
    }

    if (results.length === 0) {
        box.innerHTML = '<div class="map-panel-note">Tidak ada hasil query pada persil maupun penggunaan lahan.</div>';
        return;
    }

    box.innerHTML = results.slice(0, 12).map(function(item, idx) {
        return '<button type="button" class="map-result-btn" data-result-index="' + idx + '">' +
            '<span class="map-result-type">' + escapeHtml(item.badge) + '</span>' +
            '<strong>' + escapeHtml(item.title) + '</strong><br>' +
            '<span>' + escapeHtml(item.subtitle) + '</span>' +
        '</button>';
    }).join('');

    box.querySelectorAll('.map-result-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var idx = parseInt(this.getAttribute('data-result-index'), 10);
            var item = results[idx];
            if (!item) return;
            var bounds = featureBounds(item.feature);
            if (bounds.isValid()) {
                map.fitBounds(bounds, { maxZoom: 20, padding: [30, 30] });
            }
        });
    });
}
function wireQueryControls() {
    var applyBtn = document.getElementById('applyMapQueryBtn');
    var resetBtn = document.getElementById('resetMapQueryBtn');
    var searchInput = document.getElementById('mapSearchInput');
    var hakSelect = document.getElementById('hakFilterSelect');

    if (applyBtn) applyBtn.addEventListener('click', refreshFilteredLayers);
    if (hakSelect) hakSelect.addEventListener('change', refreshFilteredLayers);
    if (searchInput) {
        searchInput.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                refreshFilteredLayers();
            }
        });
    }
    if (resetBtn) {
        resetBtn.addEventListener('click', function() {
            if (searchInput) searchInput.value = '';
            if (hakSelect) hakSelect.value = '';
            refreshFilteredLayers();
        });
    }
}

function loadRealtimeDesaData() {
    fetch('?api=desa')
        .then(function(res) { return res.json(); })
        .then(function(data) {
            var statusText = data.status === 'remote' ? 'Terhubung sumber data utama' : (data.status === 'local' ? 'Terhubung data lokal' : 'Menggunakan data realtime');
            var updatedText = data.updated_at ? ('Update: ' + data.updated_at) : 'Update: belum tersedia';

            setText('realtimeStatusProfil', statusText);
            setText('realtimeUpdatedProfil', updatedText);
            setText('realtimeStatusInfografis', statusText);
            setText('realtimeUpdatedInfografis', updatedText);

            if (data.profil) {
                var p = data.profil;
                setText('rtLuasProfil', formatDecimalId(p.luas_wilayah_ha));
                setText('rtPendudukProfil', formatNumberId(p.total_penduduk));
                setText('rtKKProfil', formatNumberId(p.kepala_keluarga));
                setText('rtTahunProfil', formatYearId(p.tahun_data));
                setText('rtBatasUtara', p.batas_utara || '-');
                setText('rtBatasTimur', p.batas_timur || '-');
                setText('rtBatasSelatan', p.batas_selatan || '-');
                setText('rtBatasBarat', p.batas_barat || '-');

                setText('rtTahunInfografis', formatYearId(p.tahun_data));
                setText('rtPendudukInfografis', formatNumberId(p.total_penduduk));
                setText('rtKKInfografis', formatNumberId(p.kepala_keluarga));
                setText('rtPerempuanInfografis', formatNumberId(p.perempuan));
                setText('rtLakiInfografis', formatNumberId(p.laki_laki));

                var totalGender = Number(p.total_penduduk || 0);
                var pctMale = totalGender > 0 ? ((Number(p.laki_laki || 0) / totalGender) * 100) : 0;
                var pctFemale = totalGender > 0 ? ((Number(p.perempuan || 0) / totalGender) * 100) : 0;
                var maleBar = document.getElementById('genderBarMale');
                var femaleBar = document.getElementById('genderBarFemale');
                if (maleBar) maleBar.style.width = pctMale.toFixed(1) + '%';
                if (femaleBar) femaleBar.style.width = pctFemale.toFixed(1) + '%';
                setText('genderLegendMale', pctMale.toFixed(1) + '%');
                setText('genderLegendFemale', pctFemale.toFixed(1) + '%');
            }

            renderAgamaChart(data.agama || {}, data.profil ? data.profil.total_penduduk : 0);
        })
        .catch(function(err) {
            setText('realtimeStatusProfil', 'Belum terhubung real-time');
            setText('realtimeUpdatedProfil', 'Data akan menggunakan informasi lokal yang tersedia.');
            setText('realtimeStatusInfografis', 'Belum terhubung real-time');
            setText('realtimeUpdatedInfografis', 'Data akan menggunakan informasi lokal yang tersedia.');
            console.warn('Gagal memuat data desa real-time:', err);
        });
}

/* --- Load file GeoJSON dari folder data --- */
fetch('data/persil_keden_pedan.geojson')
    .then(function(res) { return res.json(); })
    .then(function(data) {
        allPersilData = data;
        persilLayer.addData(data);
        updateAnalysisDashboard();

        if (persilLayer.getBounds().isValid()) {
            map.fitBounds(persilLayer.getBounds());
        }
    })
    .catch(function(err) {
        console.error('Gagal load persil_keden_pedan.geojson:', err);
    });

fetch('data/pl_keden_pedan.geojson')
    .then(function(res) { return res.json(); })
    .then(function(data) {
        allPlData = data;
        plLayer.addData(data);
        populateDynamicPLFilterOptions(document.getElementById('hakFilterSelect'));
        updateAnalysisDashboard();
        updateMapQueryResults();
    })
    .catch(function(err) {
        console.error('Gagal load pl_keden_pedan.geojson:', err);
    });

    map.fitBounds([
        [-7.700, 110.690],
        [-7.680, 110.710]
    ]);

   /* --- Marker Kantor Desa Keden --- */
var kantorDesaMarker = L.circleMarker([-7.702792, 110.702281], {
    radius: 8,
    color: '#ffffff',
    weight: 2,
    fillColor: '#2ecc71',
    fillOpacity: 1
}).addTo(map);

kantorDesaMarker.bindPopup(
    '<div style="width:230px;text-align:center;font-family:Plus Jakarta Sans,sans-serif;">' +
        '<img src="img/kantor_desa_keden.jpg" alt="Kantor Desa Keden" ' +
        'style="width:100%;height:130px;object-fit:cover;border-radius:10px;margin-bottom:8px;">' +
        '<b style="display:block;font-size:14px;color:#0d3320;margin-bottom:4px;">Kantor Desa Keden</b>' +
        '<small style="color:#5a8068;">Koordinat: -7.702792, 110.702281</small>' +
    '</div>',
    {
        maxWidth: 260
    }
);

    /* --- Panel kontrol layer di sebelah kiri: collapsible / dropdown --- */
    var mapPanel = L.control({ position: 'topleft' });

    mapPanel.onAdd = function () {
        var div = L.DomUtil.create('div', 'map-layer-panel leaflet-control');
        div.innerHTML =
            '<div class="map-panel-section collapsed">' +
                '<button type="button" class="map-panel-head" onclick="toggleMapPanel(this)">' +
                    '<span class="map-panel-head-left"><span>🗺️</span> Peta Dasar</span>' +
                    '<span class="map-toggle-icon">⌄</span>' +
                '</button>' +
                '<div class="map-panel-body">' +
                    '<label class="map-panel-row"><input type="radio" name="baseMap" value="satellite" checked> Citra Satelit</label>' +
                    '<label class="map-panel-row"><input type="radio" name="baseMap" value="osm"> OpenStreetMap</label>' +
                    '<label class="map-panel-row"><input type="radio" name="baseMap" value="hot"> OpenStreetMap Humanitarian</label>' +
                '</div>' +
            '</div>' +
            '<div class="map-panel-section">' +
                '<button type="button" class="map-panel-head" onclick="toggleMapPanel(this)">' +
                    '<span class="map-panel-head-left"><span>📊</span> Layer Data</span>' +
                    '<span class="map-toggle-icon">⌄</span>' +
                '</button>' +
                '<div class="map-panel-body">' +
                    (!CAN_VIEW_POPUP ? '<div class="map-panel-note">Hak akses saat ini belum dapat membuka popup atribut. Login sebagai Mahasiswa, Instansi, atau Admin.</div>' : '') +
                    '<label class="map-panel-row"><input type="checkbox" id="togglePersil" checked> Bidang Tanah</label>' +
                    '<label class="map-panel-row"><input type="checkbox" id="togglePL"> Penggunaan Lahan</label>' +
                    '<label class="map-panel-range-label" for="layerOpacity">Transparansi Layer Data</label>' +
                    '<input class="map-panel-range" type="range" id="layerOpacity" min="0.2" max="1" step="0.05" value="1">' +
                '</div>' +
            '</div>' +
            '';

        L.DomEvent.disableClickPropagation(div);
        L.DomEvent.disableScrollPropagation(div);
        return div;
    };

    mapPanel.addTo(map);

    var mapQueryCenterPanel = L.DomUtil.create('div', 'map-query-center-panel leaflet-control', map.getContainer());
    mapQueryCenterPanel.innerHTML =
        '<div class="map-query-center-head"><span>🔎</span> Jelajah Info Peta</div>' +
        '<div class="map-query-center-grid">' +
            '<input class="map-panel-input" type="search" id="mapSearchInput" placeholder="Cari NOP, nama, hak, penggunaan lahan...">' +
            '<select class="map-panel-select" id="hakFilterSelect">' +
                '<option value="">Semua kategori</option>' +
                '<optgroup label="Status Hak Persil">' +
                    '<option value="hak:milik">Hak Milik</option>' +
                    '<option value="hak:guna bangunan">Hak Guna Bangunan</option>' +
                    '<option value="hak:pakai">Hak Pakai</option>' +
                    '<option value="hak:jaringan">Jaringan Jalan</option>' +
                '</optgroup>' +
                '<optgroup label="Penggunaan Lahan">' +
                    '<option value="">Memuat jenis penggunaan lahan...</option>' +
                '</optgroup>' +
            '</select>' +
        '</div>' +
        '<div class="map-query-center-actions">' +
            '<button type="button" class="map-panel-mini-btn" id="applyMapQueryBtn">Terapkan</button>' +
            '<button type="button" class="map-panel-mini-btn" id="resetMapQueryBtn">Reset</button>' +
        '</div>' +
        '<div class="map-query-results" id="mapQueryResults"></div>';
    L.DomEvent.disableClickPropagation(mapQueryCenterPanel);
    L.DomEvent.disableScrollPropagation(mapQueryCenterPanel);

    wireQueryControls();
    populateDynamicPLFilterOptions(document.getElementById('hakFilterSelect'));
    updateMapQueryResults();
    loadRealtimeDesaData();

    function switchBaseLayer(nextLayer) {
        if (currentBaseLayer && map.hasLayer(currentBaseLayer)) {
            map.removeLayer(currentBaseLayer);
        }
        currentBaseLayer = nextLayer;
        currentBaseLayer.addTo(map);
        currentBaseLayer.bringToBack();
    }

    function updateLayerOpacity(value) {
    var opacity = parseFloat(value);
    currentLayerOpacity = opacity;

    if (persilLayer) {
        persilLayer.setStyle(function(feature) {
            var s = stylePersil(feature);
            s.opacity = opacity;
            s.fillOpacity = opacity * 0.55;
            return s;
        });
    }

    if (plLayer) {
        plLayer.setStyle(function(feature) {
            var s = stylePL(feature);
            s.opacity = opacity;
            s.fillOpacity = opacity * 0.55;
            return s;
        });
    }

    // Setelah semua layer diset ulang, batas terpilih ditebalkan lagi
    reHighlightSelectedFeature();
}

    document.querySelectorAll('input[name="baseMap"]').forEach(function(input) {
        input.addEventListener('change', function () {
            if (this.value === 'satellite') switchBaseLayer(satelliteBase);
            if (this.value === 'osm')       switchBaseLayer(osmBase);
            if (this.value === 'hot')       switchBaseLayer(hotBase);
        });
    });

    document.getElementById('togglePersil').addEventListener('change', function () {
        if (this.checked) {
            persilLayer.addTo(map);
        } else if (map.hasLayer(persilLayer)) {
            map.removeLayer(persilLayer);
        }
        updateLegendByActiveLayer();
    });

    document.getElementById('togglePL').addEventListener('change', function () {
        if (this.checked) {
            plLayer.addTo(map);
        } else if (map.hasLayer(plLayer)) {
            map.removeLayer(plLayer);
        }
        updateLegendByActiveLayer();
    });

    document.getElementById('layerOpacity').addEventListener('input', function () {
        updateLayerOpacity(this.value);
    });

    /* --- Legenda Dinamis --- */
    var legend = L.control({ position: 'bottomright' });

    legend.onAdd = function () {
        this._div = L.DomUtil.create('div', 'legend');
        this.update('Persil Tanah');
        return this._div;
    };

    legend.update = function (layerName) {
        var div = this._div;

        if (layerName === 'Persil Tanah') {
            div.innerHTML =
                '<b>Bidang / Persil Tanah</b><hr>' +
                '<div><span class="legend-box" style="background:#a516ec;"></span> Hak Guna Bangunan</div>' +
                '<div><span class="legend-box" style="background:#15d44b;"></span> Hak Milik</div>' +
                '<div><span class="legend-box" style="background:#ffd84d;"></span> Hak Pakai</div>' +
                '<div><span class="legend-box" style="background:#d11b33;"></span> Jaringan Jalan</div>';

        } else if (layerName === 'Penggunaan Lahan') {
            div.innerHTML =
                '<b>Penggunaan Lahan</b><hr>' +
                '<div><span class="legend-box" style="background:#f4e604;"></span> Bangunan Hunian</div>' +
                '<div><span class="legend-box" style="background:#d9bd84;"></span> Bangunan Pendidikan Lainnya</div>' +
                '<div><span class="legend-box" style="background:#e31c5f;"></span> Bangunan Perdagangan & Jasa</div>' +
                '<div><span class="legend-box" style="background:#7337cd;"></span> Jalan</div>' +
                '<div><span class="legend-box" style="background:#ea36f0;"></span> Kantor Pemerintahan</div>' +
                '<div><span class="legend-box" style="background:#0ff01e;"></span> Kebun Campuran</div>' +
                '<div><span class="legend-box" style="background:#de78c5;"></span> Klinik</div>' +
                '<div><span class="legend-box" style="background:#77e219;"></span> Lapangan Tidak Diperkeras</div>' +
                '<div><span class="legend-box" style="background:#dc3b58;"></span> Masjid</div>' +
                '<div><span class="legend-box" style="background:#877ceb;"></span> Menara Air Minum</div>' +
                '<div><span class="legend-box" style="background:#7389eb;"></span> Musala</div>' +
                '<div><span class="legend-box" style="background:#89cfe6;"></span> Pabrik</div>' +
                '<div><span class="legend-box" style="background:#77cb64;"></span> Pekarangan</div>' +
                '<div><span class="legend-box" style="background:#1e70cd;"></span> Pemakaman</div>' +
                '<div><span class="legend-box" style="background:#7bd2b5;"></span> Pendidikan Dasar</div>' +
                '<div><span class="legend-box" style="background:#e46b1f;"></span> Posyandu</div>' +
                '<div><span class="legend-box" style="background:#ccc652;"></span> Pusat Perdagangan Tradisional</div>' +
                '<div><span class="legend-box" style="background:#df5093;"></span> Rumah Toko</div>' +
                '<div><span class="legend-box" style="background:#419a18;"></span> Sawah</div>' +
                '<div><span class="legend-box" style="background:#458ce9;"></span> Sungai</div>';

        } else {
            div.innerHTML = '<b>Legenda</b><hr>Tidak ada layer aktif';
        }
    };

    legend.addTo(map);

    function updateLegendByActiveLayer() {
        if (currentPlFilter() && map.hasLayer(plLayer)) {
            legend.update('Penggunaan Lahan');
        } else if (currentHakFilter() && map.hasLayer(persilLayer)) {
            legend.update('Persil Tanah');
        } else if (map.hasLayer(plLayer) && !map.hasLayer(persilLayer)) {
            legend.update('Penggunaan Lahan');
        } else if (map.hasLayer(persilLayer)) {
            legend.update('Persil Tanah');
        } else if (map.hasLayer(plLayer)) {
            legend.update('Penggunaan Lahan');
        } else {
            legend.update('');
        }
    }

    /* --- GetFeatureInfo helper --- */
    function getFeatureInfoUrl(layerName, latlng) {
        var point  = map.latLngToContainerPoint(latlng, map.getZoom());
        var size   = map.getSize();
        var bounds = map.getBounds();
        var sw     = map.options.crs.project(bounds.getSouthWest());
        var ne     = map.options.crs.project(bounds.getNorthEast());

        var params = {
            service:       'WMS',
            version:       '1.1.1',
            request:       'GetFeatureInfo',
            layers:        layerName,
            query_layers:  layerName,
            bbox:          [sw.x, sw.y, ne.x, ne.y].join(','),
            width:         size.x,
            height:        size.y,
            srs:           'EPSG:3857',
            format:        'image/png',
            transparent:   true,
            info_format:   'application/json',
            feature_count: 1,
            x:             Math.round(point.x),
            y:             Math.round(point.y)
        };

        return 'http://localhost:8080/geoserver/nurc/wms' + L.Util.getParamString(params);
    }

    /* --- Kartu atribut untuk popup --- */
    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function normalizeKey(key) {
        return String(key).toLowerCase().replace(/[^a-z0-9]/g, '');
    }

    function formatLabel(key) {
        var clean = normalizeKey(key);
        var labelMap = {
            nop: 'NOP',
            namapemilik: 'NAMA PEMILIK',
            pemilik: 'NAMA PEMILIK',
            nama: 'NAMA',
            sertipikat: 'SERTIPIKAT',
            sertifikat: 'SERTIFIKAT',
            nik: 'NIK',
            nib: 'NIB',
            tipehak: 'TIPE HAK',
            jenishak: 'JENIS HAK',
            hak: 'TIPE HAK',
            luas: 'LUAS',
            penggunaanlahan: 'PENGGUNAAN LAHAN',
            penggunaan: 'PENGGUNAAN',
            keterangan: 'KETERANGAN'
        };

        if (labelMap[clean]) return labelMap[clean];
        return String(key).replace(/_/g, ' ').replace(/\s+/g, ' ').trim().toUpperCase();
    }

    function shouldHideAttribute(key) {
        var clean = normalizeKey(key);
        return ['geom', 'geometry', 'thegeom', 'shape', 'fid', 'gid'].indexOf(clean) !== -1;
    }

    function sortedAttributeKeys(props) {
        var priority = [
            'nop', 'namapemilik', 'pemilik', 'sertipikat', 'sertifikat',
            'nik', 'nib', 'tipehak', 'jenishak', 'hak', 'luas',
            'penggunaanlahan', 'penggunaan', 'keterangan'
        ];

        return Object.keys(props)
            .filter(function(key) { return !shouldHideAttribute(key); })
            .sort(function(a, b) {
                var aIndex = priority.indexOf(normalizeKey(a));
                var bi = priority.indexOf(normalizeKey(b));
                if (aIndex === -1) aIndex = 999;
                if (bi === -1) bi = 999;
                if (aIndex !== bi) return aIndex - bi;
                return String(a).localeCompare(String(b));
            });
    }

    function buatKartuAtribut(props) {
        var keys = sortedAttributeKeys(props);
        if (keys.length === 0) {
            return '<div class="popup-empty">Tidak ada atribut yang dapat ditampilkan.</div>';
        }

        var html = '<div class="attr-grid">';
        keys.forEach(function(key) {
            var value = props[key];
            if (value === null || value === undefined || value === '') value = '-';
            html +=
                '<div class="attr-card">' +
                    '<span class="attr-label">' + escapeHtml(formatLabel(key)) + '</span>' +
                    '<span class="attr-value">' + escapeHtml(value) + '</span>' +
                '</div>';
        });
        html += '</div>';
        return html;
    }

    /* --- Klik peta → GetFeatureInfo hanya untuk user yang sudah login --- */
    if (false && CAN_VIEW_POPUP) {
        map.on('click', function (e) {
            var daftarLayer = [];

            if (map.hasLayer(persilLayer)) { daftarLayer.push({ nama: 'nurc:persil_keden_pedan', judul: 'Informasi Bidang Tanah', kategori: 'BIDANG TANAH' }); }
            if (map.hasLayer(plLayer))     { daftarLayer.push({ nama: 'nurc:pl_keden_pedan',     judul: 'Informasi Penggunaan Lahan', kategori: 'PENGGUNAAN LAHAN' }); }

            if (daftarLayer.length === 0) return;

            var hasilPopup = '';

            function cekLayer(index) {
                if (index >= daftarLayer.length) {
                    var overlay = document.getElementById('popupOverlay');
                    if (!overlay) return;

                    if (hasilPopup !== '') {
                        document.getElementById('popupKategori').textContent = 'INFORMASI BIDANG';
                        document.getElementById('popupJudul').textContent    = 'Informasi Bidang Tanah';
                        document.getElementById('popupContent').innerHTML    = hasilPopup;
                    } else {
                        document.getElementById('popupKategori').textContent = 'INFORMASI';
                        document.getElementById('popupJudul').textContent    = 'Tidak Ada Data';
                        document.getElementById('popupContent').innerHTML    = '<div class="popup-empty">Tidak ada data pada lokasi yang diklik.</div>';
                    }
                    overlay.style.display = 'flex';
                    return;
                }

                var item = daftarLayer[index];
                var url  = getFeatureInfoUrl(item.nama, e.latlng);

                fetch(url)
                    .then(function (res) { return res.text(); })
                    .then(function (text) {
                        var data;
                        try { data = JSON.parse(text); } catch (err) {
                            document.getElementById('popupKategori').textContent = 'ERROR';
                            document.getElementById('popupJudul').textContent    = 'Respon Bukan JSON';
                            document.getElementById('popupContent').innerHTML    =
                                '<div class="popup-error-box">Respon GeoServer bukan JSON. Periksa kembali proxy_geoserver.php atau layer WMS.</div>';
                            document.getElementById('popupOverlay').style.display = 'flex';
                            return;
                        }

                        if (data.features && data.features.length > 0) {
                            hasilPopup +=
                                '<div class="popup-data-group">' +
                                    '<div class="popup-group-title">' + item.kategori + '</div>' +
                                    buatKartuAtribut(data.features[0].properties) +
                                '</div>';
                        }

                        cekLayer(index + 1);
                    })
                    .catch(function (err) {
                        console.error('FETCH ERROR:', err);
                        document.getElementById('popupKategori').textContent = 'ERROR';
                        document.getElementById('popupJudul').textContent    = 'GetFeatureInfo Gagal';
                        document.getElementById('popupContent').innerHTML    =
                            '<div class="popup-error-box">Request ke GeoServer gagal. Periksa proxy_geoserver.php atau Console browser.</div>';
                        document.getElementById('popupOverlay').style.display = 'flex';
                    });
            }

            cekLayer(0);
        });
    }

}); /* end DOMContentLoaded */
</script>

</body>
</html>