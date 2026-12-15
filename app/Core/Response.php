<?php

declare(strict_types=1);

namespace App\Core;

class Response
{
    private static ?string $cachedBasePath = null;

    /**
     * Mendeteksi base URL path secara otomatis (mendukung root domain maupun subfolder /public).
     */
    public static function basePath(): string
    {
        if (self::$cachedBasePath !== null) {
            return self::$cachedBasePath;
        }

        $publicDir = str_replace('\\', '/', realpath(BASE_PATH . '/public') ?: (BASE_PATH . '/public'));
        $docRoot = str_replace('\\', '/', realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? '')) ?: '');

        if ($docRoot !== '' && str_starts_with($publicDir, $docRoot)) {
            $relative = substr($publicDir, strlen($docRoot));
            self::$cachedBasePath = rtrim($relative, '/');
            return self::$cachedBasePath;
        }

        $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $dir = rtrim(dirname($scriptName), '/');
        if (str_ends_with($dir, '/api')) {
            $dir = substr($dir, 0, -4);
        }

        self::$cachedBasePath = $dir === '/' ? '' : $dir;
        return self::$cachedBasePath;
    }

    public static function url(string $path = '/'): string
    {
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }

        $normalized = '/' . ltrim($path, '/');
        return self::basePath() . $normalized;
    }

    public static function isApiRequest(): bool
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
        $xrw = (string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');

        return str_contains($uri, '/api/')
            || str_contains($accept, 'application/json')
            || strtolower($xrw) === 'xmlhttprequest';
    }

    public static function redirect(string $path, int $status = 302): never
    {
        header('Location: ' . self::url($path), true, $status);
        exit;
    }

    public static function back(string $fallback = '/dashboard.php'): never
    {
        $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        if ($referer !== '') {
            $refHost = parse_url($referer, PHP_URL_HOST);
            $curHost = $_SERVER['HTTP_HOST'] ?? '';
            $curHostNoPort = explode(':', $curHost)[0];

            if ($refHost === null || $refHost === $curHostNoPort || $refHost === $curHost) {
                header('Location: ' . $referer, true, 302);
                exit;
            }
        }

        self::redirect($fallback);
    }

    public static function json(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function view(string $viewName, array $data = [], ?string $layout = 'layouts/app'): void
    {
        $viewFile = BASE_PATH . '/views/' . ltrim($viewName, '/') . '.php';
        if (!is_file($viewFile)) {
            self::abort(500, 'Template view tidak ditemukan: ' . $viewName);
        }

        extract($data, EXTR_SKIP);

        ob_start();
        require $viewFile;
        $content = (string) ob_get_clean();

        // Bersihkan flash form old input & errors setelah dirender
        Session::clearOldInput();
        Session::clearErrors();

        if ($layout !== null) {
            $layoutFile = BASE_PATH . '/views/' . ltrim($layout, '/') . '.php';
            if (!is_file($layoutFile)) {
                self::abort(500, 'Layout tidak ditemukan: ' . $layout);
            }
            require $layoutFile;
            return;
        }

        echo $content;
    }

    public static function abort(int $code = 403, string $message = ''): never
    {
        http_response_code($code);

        $defaultMessages = [
            403 => 'Anda tidak memiliki izin untuk mengakses halaman atau aksi ini.',
            404 => 'Halaman atau data yang Anda cari tidak ditemukan.',
            419 => 'Sesi formulir kedaluwarsa. Silakan muat ulang halaman.',
            500 => 'Terjadi kesalahan internal pada server.',
        ];
        $finalMessage = $message !== '' ? $message : ($defaultMessages[$code] ?? 'Permintaan tidak dapat diproses.');

        if (self::isApiRequest()) {
            self::json([
                'ok'      => false,
                'code'    => $code,
                'message' => $finalMessage,
            ], $code);
        }

        $title = 'Error ' . $code;
        $dashboardUrl = self::e(self::url('/dashboard.php'));
        $escapedMsg = self::e($finalMessage);

        echo <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{$title} - ERP MNA</title>
  <style>
    body { margin:0; font-family: 'DM Sans', system-ui, -apple-system, sans-serif; background:#f4f7fc; color:#1e293b; display:flex; align-items:center; justify-content:center; min-height:100vh; padding:16px; }
    .card { max-width:460px; width:100%; background:#fff; border:1px solid #e2e8f0; border-radius:12px; padding:28px; box-shadow:0 8px 24px rgba(37,99,235,0.08); text-align:center; }
    .code { display:inline-block; font-size:13px; font-weight:700; color:#6d28d9; background:#f3e8ff; padding:4px 12px; border-radius:999px; margin-bottom:12px; }
    h1 { margin:0 0 8px; font-size:20px; color:#0f172a; }
    p { margin:0 0 20px; font-size:14px; line-height:1.5; color:#475569; }
    .btn { display:inline-block; background:#2563eb; color:#fff; text-decoration:none; font-size:14px; font-weight:600; padding:10px 18px; border-radius:8px; }
    .btn:hover { background:#1d4ed8; }
  </style>
</head>
<body>
  <div class="card" role="alert">
    <span class="code">HTTP {$code}</span>
    <h1>{$title}</h1>
    <p>{$escapedMsg}</p>
    <a class="btn" href="{$dashboardUrl}">Kembali ke Dashboard</a>
  </div>
</body>
</html>
HTML;
        exit;
    }
}