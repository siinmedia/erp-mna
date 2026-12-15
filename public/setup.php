<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

// 1. Cek apakah sistem sudah terinstal
$lockFile = BASE_PATH . '/storage/installed.lock';
$configFile = BASE_PATH . '/config/database.php';

if (is_file($lockFile) && is_file($configFile)) {
    http_response_code(403);
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>Akses Ditolak</title><style>body{font-family:sans-serif;background:#f8fafc;padding:40px;text-align:center;}</style></head><body><h1>Sistem Sudah Terinstal</h1><p>Halaman instalasi ini telah dinonaktifkan demi alasan keamanan.</p><p><a href="login.php">Kembali ke Halaman Login</a></p></body></html>';
    exit;
}

// 2. Helper deteksi URL saat ini
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? null) == 443) ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$currentScript = $_SERVER['SCRIPT_NAME'] ?? '/setup.php';
$scriptDir = rtrim(str_replace('\\', '/', dirname($currentScript)), '/');
$detectedAppUrl = rtrim($protocol . '://' . $host . $scriptDir, '/');

// 3. Handle AJAX Test Database Connection
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && (($_POST['action'] ?? '') === 'test_db')) {
    header('Content-Type: application/json; charset=utf-8');

    $hostInput = trim((string) ($_POST['db_host'] ?? '127.0.0.1'));
    $portInput = (int) ($_POST['db_port'] ?? 3306);
    $nameInput = trim((string) ($_POST['db_name'] ?? 'erp-mna'));
    $userInput = trim((string) ($_POST['db_user'] ?? 'root'));
    $passInput = (string) ($_POST['db_pass'] ?? '');

    try {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $hostInput, $portInput, $nameInput);
        $pdo = new PDO($dsn, $userInput, $passInput, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 3,
        ]);
        $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();

        echo json_encode([
            'ok'      => true,
            'message' => 'Koneksi database berhasil terhubung! (MySQL ' . $version . ')',
        ]);
    } catch (Throwable $e) {
        echo json_encode([
            'ok'      => false,
            'message' => 'Gagal terhubung ke database: ' . $e->getMessage(),
        ]);
    }
    exit;
}

// 4. Handle Submit Instalasi
$errors = [];
$successMessage = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && (($_POST['action'] ?? '') === 'install')) {
    $dbHost = trim((string) ($_POST['db_host'] ?? '127.0.0.1'));
    $dbPort = (int) ($_POST['db_port'] ?? 3306);
    $dbName = trim((string) ($_POST['db_name'] ?? 'erp-mna'));
    $dbUser = trim((string) ($_POST['db_user'] ?? 'root'));
    $dbPass = (string) ($_POST['db_pass'] ?? '');

    $appUrl = rtrim(trim((string) ($_POST['app_url'] ?? $detectedAppUrl)), '/');
    $devName = trim((string) ($_POST['dev_name'] ?? ''));
    $devEmail = strtolower(trim((string) ($_POST['dev_email'] ?? '')));
    $devPass = (string) ($_POST['dev_password'] ?? '');
    $devPassConfirm = (string) ($_POST['dev_password_confirmation'] ?? '');

    // Validasi
    if ($dbHost === '' || $dbName === '' || $dbUser === '') {
        $errors['db'] = 'Host, Nama Database, dan Username database wajib diisi.';
    }
    if ($appUrl === '' || !filter_var($appUrl, FILTER_VALIDATE_URL)) {
        $errors['app_url'] = 'Format Base App URL tidak valid.';
    }
    if ($devName === '') {
        $errors['dev_name'] = 'Nama lengkap developer wajib diisi.';
    }
    if ($devEmail === '' || !filter_var($devEmail, FILTER_VALIDATE_EMAIL)) {
        $errors['dev_email'] = 'Format email developer tidak valid.';
    }
    if (mb_strlen($devPass) < 12) {
        $errors['dev_password'] = 'Password minimal harus 12 karakter (sesuai standar keamanan ERP MNA).';
    }
    if ($devPass !== $devPassConfirm) {
        $errors['dev_password_confirmation'] = 'Konfirmasi password tidak cocok.';
    }

    if (empty($errors)) {
        try {
            // A. Uji Koneksi PDO
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $dbHost, $dbPort, $dbName);
            $pdo = new PDO($dsn, $dbUser, $dbPass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);

            // B. Jalankan Schema & Seed jika tabel 'roles' belum ada
            $checkTable = $pdo->query("SHOW TABLES LIKE 'roles'")->fetch();
            if (!$checkTable) {
                $schemaFile = BASE_PATH . '/database/migrations/001_schema.sql';
                $seedFile = BASE_PATH . '/database/seeds/001_initial_data.sql';

                if (is_file($schemaFile)) {
                    $pdo->exec((string) file_get_contents($schemaFile));
                }
                if (is_file($seedFile)) {
                    $pdo->exec((string) file_get_contents($seedFile));
                }
            }

            $materialOrdersMigration = BASE_PATH . '/database/migrations/002_material_orders.sql';
            if (is_file($materialOrdersMigration)) {
                $pdo->exec((string) file_get_contents($materialOrdersMigration));
            }

            $packageOrderDetailsMigration = BASE_PATH . '/database/migrations/003_package_order_details.sql';
            if (is_file($packageOrderDetailsMigration)) {
                $pdo->exec((string) file_get_contents($packageOrderDetailsMigration));
            }

            // C. Ambil ID Role Developer
            $roleId = $pdo->query("SELECT id FROM roles WHERE slug = 'developer' LIMIT 1")->fetchColumn();
            if (!$roleId) {
                // Fallback insert role developer jika belum ter-seed
                $pdo->exec("INSERT INTO roles (slug, name, description) VALUES ('developer', 'Developer', 'Konfigurasi sistem & developer')");
                $roleId = $pdo->lastInsertId();
            }

            // D. Buat / Update Akun Developer Pertama
            $passwordHash = password_hash($devPass, PASSWORD_DEFAULT);
            $checkUser = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
            $checkUser->execute(['email' => $devEmail]);
            $existingUserId = $checkUser->fetchColumn();

            if ($existingUserId) {
                $upd = $pdo->prepare('UPDATE users SET role_id = :role_id, name = :name, password_hash = :hash, is_active = 1, deleted_at = NULL WHERE id = :id');
                $upd->execute([
                    'role_id' => $roleId,
                    'name'    => $devName,
                    'hash'    => $passwordHash,
                    'id'      => $existingUserId,
                ]);
            } else {
                $ins = $pdo->prepare('INSERT INTO users (role_id, name, email, password_hash, is_active) VALUES (:role_id, :name, :email, :hash, 1)');
                $ins->execute([
                    'role_id' => $roleId,
                    'name'    => $devName,
                    'email'   => $devEmail,
                    'hash'    => $passwordHash,
                ]);
            }

            // E. Simpan App URL ke tabel system_settings
            $setAppUrl = $pdo->prepare("INSERT INTO system_settings (setting_group, setting_key, setting_value, is_encrypted, description)
                                        VALUES ('general', 'app_url', :val, 0, 'Base URL aplikasi')
                                        ON DUPLICATE KEY UPDATE setting_value = :val2");
            $setAppUrl->execute(['val' => $appUrl, 'val2' => $appUrl]);

            // F. Buat config/database.php
            $dbConfigContent = sprintf(
                "<?php\n\ndeclare(strict_types=1);\n\nreturn [\n    'driver'    => 'mysql',\n    'host'      => '%s',\n    'port'      => %d,\n    'database'  => '%s',\n    'username'  => '%s',\n    'password'  => '%s',\n    'charset'   => 'utf8mb4',\n    'collation' => 'utf8mb4_unicode_ci',\n    'options'   => [\n        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,\n        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,\n        PDO::ATTR_EMULATE_PREPARES   => false,\n        PDO::ATTR_STRINGIFY_FETCHES  => false,\n    ],\n];\n",
                addslashes($dbHost),
                $dbPort,
                addslashes($dbName),
                addslashes($dbUser),
                addslashes($dbPass)
            );
            file_put_contents(BASE_PATH . '/config/database.php', $dbConfigContent, LOCK_EX);

            // G. Generate encryption key baru di config/security.php jika belum valid
            $randomKey = 'base64:' . base64_encode(random_bytes(32));
            $secConfigFile = BASE_PATH . '/config/security.php';
            if (!is_file($secConfigFile)) {
                $secContent = sprintf(
                    "<?php\n\ndeclare(strict_types=1);\n\nreturn [\n    'encryption_key' => '%s',\n    'cipher'         => 'aes-256-cbc',\n    'password' => [\n        'min_length' => 12,\n        'algo'       => PASSWORD_DEFAULT,\n    ],\n    'password_reset' => [\n        'ttl_minutes' => 30,\n    ],\n    'csrf' => [\n        'token_key'   => '_csrf_token',\n        'header_name' => 'X-CSRF-TOKEN',\n    ],\n    'session' => [\n        'name'             => 'ERP_MNA_SESSID',\n        'cookie_httponly'  => true,\n        'cookie_samesite'  => 'Lax',\n        'use_strict_mode'  => true,\n        'default_lifetime' => 480,\n    ],\n];\n",
                    $randomKey
                );
                file_put_contents($secConfigFile, $secContent, LOCK_EX);
            }

            // H. Buat storage/installed.lock untuk mengunci installer
            $storageDir = BASE_PATH . '/storage';
            if (!is_dir($storageDir)) {
                @mkdir($storageDir, 0775, true);
            }
            file_put_contents($lockFile, 'INSTALLED_ON=' . date('Y-m-d H:i:s') . PHP_EOL . 'DEV_EMAIL=' . $devEmail . PHP_EOL, LOCK_EX);

            // Selesai, redirect ke login
            header('Location: login.php?installed=1', true, 302);
            exit;
        } catch (Throwable $e) {
            $errors['general'] = 'Proses setup gagal: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Setup Wizard Instalasi - ERP MNA</title>
  
  <!-- Font DM Sans & Font Awesome CDN -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

  <style>
    :root {
      --primary: #2563eb;
      --primary-hover: #1d4ed8;
      --purple: #6d28d9;
      --purple-hover: #5b21b6;
      --bg: #f8fafc;
      --surface: #ffffff;
      --border: #e2e8f0;
      --text: #0f172a;
      --text-muted: #64748b;
      --danger: #ef4444;
      --success: #10b981;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: 'DM Sans', -apple-system, BlinkMacSystemFont, sans-serif;
      background-color: var(--bg);
      color: var(--text);
      display: flex;
      align-items: center;
      justify-content: center;
      min-height: 100vh;
      padding: 32px 16px;
    }
    .setup-container {
      max-width: 680px;
      width: 100%;
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 16px;
      box-shadow: 0 10px 30px rgba(37, 99, 235, 0.08);
      overflow: hidden;
    }
    .setup-header {
      background: linear-gradient(135deg, #2563eb 0%, #6d28d9 100%);
      color: #fff;
      padding: 28px 32px;
      text-align: center;
    }
    .setup-header h1 { font-size: 24px; font-weight: 700; margin-bottom: 6px; }
    .setup-header p { font-size: 14px; opacity: 0.9; }
    .setup-body { padding: 32px; }
    .section-title {
      font-size: 16px;
      font-weight: 700;
      color: var(--purple);
      margin: 24px 0 16px;
      display: flex;
      align-items: center;
      gap: 8px;
      border-bottom: 2px solid #f1f5f9;
      padding-bottom: 8px;
    }
    .section-title:first-child { margin-top: 0; }
    .form-group { margin-bottom: 16px; }
    .form-group label {
      display: block;
      font-size: 13px;
      font-weight: 600;
      color: #334155;
      margin-bottom: 6px;
    }
    .form-control {
      width: 100%;
      padding: 10px 14px;
      font-size: 14px;
      font-family: inherit;
      border: 1.5px solid var(--border);
      border-radius: 8px;
      background: #fff;
      color: var(--text);
      transition: border-color 0.15s, box-shadow 0.15s;
    }
    .form-control:focus {
      outline: none;
      border-color: var(--primary);
      box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
    }
    .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
    @media (max-width: 600px) { .grid-2 { grid-template-columns: 1fr; } }
    .btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      padding: 11px 20px;
      font-size: 14px;
      font-weight: 600;
      border-radius: 8px;
      border: none;
      cursor: pointer;
      transition: background 0.15s, transform 0.1s;
    }
    .btn:active { transform: scale(0.98); }
    .btn-primary { background: var(--primary); color: #fff; width: 100%; padding: 14px; font-size: 15px; }
    .btn-primary:hover { background: var(--primary-hover); }
    .btn-secondary { background: #f1f5f9; color: #475569; border: 1px solid var(--border); }
    .btn-secondary:hover { background: #e2e8f0; }
    .alert {
      padding: 12px 16px;
      border-radius: 8px;
      font-size: 13.5px;
      margin-bottom: 20px;
      display: flex;
      align-items: flex-start;
      gap: 10px;
    }
    .alert-danger { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
    .alert-success { background: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; }
    .error-feedback { color: var(--danger); font-size: 12px; margin-top: 4px; display: block; }
    .db-status { margin-top: 10px; font-size: 13px; font-weight: 600; display: none; }
  </style>
</head>
<body>

<div class="setup-container">
  <div class="setup-header">
    <i class="fa-solid fa-layer-group fa-2x" style="margin-bottom: 10px;"></i>
    <h1>ERP MNA — Setup Wizard</h1>
    <p>Konfigurasi koneksi database dan setup akun Developer awal</p>
  </div>

  <div class="setup-body">
    <?php if (isset($errors['general'])): ?>
      <div class="alert alert-danger" role="alert">
        <i class="fa-solid fa-triangle-exclamation" style="margin-top: 3px;"></i>
        <div><?= htmlspecialchars($errors['general'], ENT_QUOTES, 'UTF-8') ?></div>
      </div>
    <?php endif; ?>

    <form method="POST" action="setup.php" id="setupForm" novalidate>
      <input type="hidden" name="action" value="install">

      <!-- SECTION 1: KONEKSI DATABASE -->
      <div class="section-title">
        <i class="fa-solid fa-database"></i> 1. Koneksi Database MySQL / MariaDB
      </div>

      <div class="grid-2">
        <div class="form-group">
          <label for="db_host">Host Database</label>
          <input type="text" id="db_host" name="db_host" class="form-control" value="<?= htmlspecialchars($_POST['db_host'] ?? '127.0.0.1', ENT_QUOTES, 'UTF-8') ?>" required>
        </div>
        <div class="form-group">
          <label for="db_port">Port</label>
          <input type="number" id="db_port" name="db_port" class="form-control" value="<?= htmlspecialchars((string) ($_POST['db_port'] ?? '3306'), ENT_QUOTES, 'UTF-8') ?>" required>
        </div>
      </div>

      <div class="form-group">
        <label for="db_name">Nama Database</label>
        <input type="text" id="db_name" name="db_name" class="form-control" value="<?= htmlspecialchars($_POST['db_name'] ?? 'erp-mna', ENT_QUOTES, 'UTF-8') ?>" required>
        <?php if (isset($errors['db'])): ?>
          <span class="error-feedback"><?= htmlspecialchars($errors['db'], ENT_QUOTES, 'UTF-8') ?></span>
        <?php endif; ?>
      </div>

      <div class="grid-2">
        <div class="form-group">
          <label for="db_user">Username Database</label>
          <input type="text" id="db_user" name="db_user" class="form-control" value="<?= htmlspecialchars($_POST['db_user'] ?? 'root', ENT_QUOTES, 'UTF-8') ?>" required>
        </div>
        <div class="form-group">
          <label for="db_pass">Password Database</label>
          <input type="password" id="db_pass" name="db_pass" class="form-control" placeholder="Kosongkan jika tidak ada password">
        </div>
      </div>

      <div style="margin-bottom: 20px;">
        <button type="button" id="btnTestDb" class="btn btn-secondary">
          <i class="fa-solid fa-plug"></i> Tes Koneksi Database
        </button>
        <div id="dbStatus" class="db-status"></div>
      </div>

      <!-- SECTION 2: SISTEM & URL -->
      <div class="section-title">
        <i class="fa-solid fa-globe"></i> 2. Pengaturan Aplikasi
      </div>

      <div class="form-group">
        <label for="app_url">Base URL Aplikasi</label>
        <input type="url" id="app_url" name="app_url" class="form-control" value="<?= htmlspecialchars($_POST['app_url'] ?? $detectedAppUrl, ENT_QUOTES, 'UTF-8') ?>" required>
        <small style="color: var(--text-muted); font-size: 12px;">Alamat URL yang digunakan saat membuka ERP di browser.</small>
        <?php if (isset($errors['app_url'])): ?>
          <span class="error-feedback"><?= htmlspecialchars($errors['app_url'], ENT_QUOTES, 'UTF-8') ?></span>
        <?php endif; ?>
      </div>

      <!-- SECTION 3: AKUN DEVELOPER -->
      <div class="section-title">
        <i class="fa-solid fa-user-shield"></i> 3. Akun Developer Utama
      </div>

      <div class="form-group">
        <label for="dev_name">Nama Lengkap</label>
        <input type="text" id="dev_name" name="dev_name" class="form-control" value="<?= htmlspecialchars($_POST['dev_name'] ?? 'Super Developer', ENT_QUOTES, 'UTF-8') ?>" required>
        <?php if (isset($errors['dev_name'])): ?>
          <span class="error-feedback"><?= htmlspecialchars($errors['dev_name'], ENT_QUOTES, 'UTF-8') ?></span>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <label for="dev_email">Alamat Email (Digunakan untuk Login)</label>
        <input type="email" id="dev_email" name="dev_email" class="form-control" value="<?= htmlspecialchars($_POST['dev_email'] ?? 'developer@erpmna.com', ENT_QUOTES, 'UTF-8') ?>" required>
        <?php if (isset($errors['dev_email'])): ?>
          <span class="error-feedback"><?= htmlspecialchars($errors['dev_email'], ENT_QUOTES, 'UTF-8') ?></span>
        <?php endif; ?>
      </div>

      <div class="grid-2">
        <div class="form-group">
          <label for="dev_password">Password (Min. 12 Karakter)</label>
          <input type="password" id="dev_password" name="dev_password" class="form-control" required minlength="12">
          <?php if (isset($errors['dev_password'])): ?>
            <span class="error-feedback"><?= htmlspecialchars($errors['dev_password'], ENT_QUOTES, 'UTF-8') ?></span>
          <?php endif; ?>
        </div>
        <div class="form-group">
          <label for="dev_password_confirmation">Ulangi Password</label>
          <input type="password" id="dev_password_confirmation" name="dev_password_confirmation" class="form-control" required minlength="12">
          <?php if (isset($errors['dev_password_confirmation'])): ?>
            <span class="error-feedback"><?= htmlspecialchars($errors['dev_password_confirmation'], ENT_QUOTES, 'UTF-8') ?></span>
          <?php endif; ?>
        </div>
      </div>

      <div style="margin-top: 28px;">
        <button type="submit" class="btn btn-primary" id="btnSubmit">
          <i class="fa-solid fa-circle-check"></i> Selesaikan Instalasi & Setup Sistem
        </button>
      </div>
    </form>
  </div>
</div>

<script>
  const btnTest = document.getElementById('btnTestDb');
  const dbStatus = document.getElementById('dbStatus');

  btnTest.addEventListener('click', async () => {
    btnTest.disabled = true;
    btnTest.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Menghubungkan...';
    dbStatus.style.display = 'none';

    const formData = new FormData();
    formData.append('action', 'test_db');
    formData.append('db_host', document.getElementById('db_host').value);
    formData.append('db_port', document.getElementById('db_port').value);
    formData.append('db_name', document.getElementById('db_name').value);
    formData.append('db_user', document.getElementById('db_user').value);
    formData.append('db_pass', document.getElementById('db_pass').value);

    try {
      const res = await fetch('setup.php', { method: 'POST', body: formData });
      const data = await res.json();

      dbStatus.style.display = 'block';
      if (data.ok) {
        dbStatus.style.color = 'var(--success)';
        dbStatus.innerHTML = '<i class="fa-solid fa-circle-check"></i> ' + data.message;
      } else {
        dbStatus.style.color = 'var(--danger)';
        dbStatus.innerHTML = '<i class="fa-solid fa-circle-xmark"></i> ' + data.message;
      }
    } catch (err) {
      dbStatus.style.display = 'block';
      dbStatus.style.color = 'var(--danger)';
      dbStatus.innerHTML = '<i class="fa-solid fa-circle-xmark"></i> Gagal menghubungi server: ' + err.message;
    } finally {
      btnTest.disabled = false;
      btnTest.innerHTML = '<i class="fa-solid fa-plug"></i> Tes Koneksi Database';
    }
  });
</script>
</body>
</html>
