<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Response;
use App\Core\Session;

Auth::requireGuest();

$rawToken = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
$tokenHash = hash('sha256', $rawToken);

$db = Database::getInstance();

// Validasi keberadaan & masa berlaku token
$resetRecord = $db->fetch(
    'SELECT pr.id, pr.user_id, pr.expires_at, u.name, u.email
     FROM password_resets pr
     INNER JOIN users u ON u.id = pr.user_id
     WHERE pr.token_hash = :hash AND pr.used_at IS NULL AND u.deleted_at IS NULL AND u.is_active = 1
     LIMIT 1',
    ['hash' => $tokenHash]
);

$isTokenValid = false;
$errorMessage = null;

if ($resetRecord !== null) {
    if (strtotime((string) $resetRecord['expires_at']) >= time()) {
        $isTokenValid = true;
    } else {
        $errorMessage = 'Tautan reset kata sandi telah kedaluwarsa. Silakan ajukan permohonan baru.';
    }
} else {
    $errorMessage = 'Tautan reset kata sandi tidak valid atau telah digunakan.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isTokenValid) {
    Csrf::verifyOrFail();

    $newPassword = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['password_confirmation'] ?? '');

    if (mb_strlen($newPassword) < 12) {
        $errorMessage = 'Kata sandi baru minimal harus terdiri dari 12 karakter.';
    } elseif ($newPassword !== $confirmPassword) {
        $errorMessage = 'Konfirmasi kata sandi tidak cocok.';
    } else {
        $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);

        $db->transaction(function (Database $db) use ($resetRecord, $passwordHash): void {
            // Update password user
            $db->execute('UPDATE users SET password_hash = :hash WHERE id = :uid', [
                'hash' => $passwordHash,
                'uid'  => (int) $resetRecord['user_id'],
            ]);

            // Tandai token telah digunakan
            $db->execute('UPDATE password_resets SET used_at = NOW() WHERE id = :id', [
                'id' => (int) $resetRecord['id'],
            ]);
        });

        Session::flash('success', 'Kata sandi berhasil diperbarui! Silakan masuk dengan kata sandi baru Anda.');
        Response::redirect('/login.php');
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Reset Kata Sandi — ERP MNA</title>
  
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

  <style>
    :root {
      --primary: #2563eb;
      --primary-hover: #1d4ed8;
      --purple: #6d28d9;
      --surface: #ffffff;
      --bg: #f8fafc;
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
      padding: 24px 16px;
    }
    .auth-card {
      max-width: 440px;
      width: 100%;
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 16px;
      box-shadow: 0 10px 25px -5px rgba(37, 99, 235, 0.08);
      overflow: hidden;
    }
    .auth-header {
      background: linear-gradient(135deg, #2563eb 0%, #6d28d9 100%);
      color: #fff;
      padding: 28px 24px;
      text-align: center;
    }
    .auth-header h1 { font-size: 20px; font-weight: 700; margin-bottom: 4px; }
    .auth-header p { font-size: 13.5px; opacity: 0.9; }
    .auth-body { padding: 28px; }
    .form-group { margin-bottom: 20px; }
    .form-group label {
      display: block;
      font-size: 13px;
      font-weight: 600;
      color: #334155;
      margin-bottom: 6px;
    }
    .input-wrapper {
      position: relative;
      display: flex;
      align-items: center;
    }
    .input-wrapper i.prefix-icon {
      position: absolute;
      left: 14px;
      color: #94a3b8;
      font-size: 14px;
      pointer-events: none;
    }
    .form-control {
      width: 100%;
      padding: 11px 14px 11px 40px;
      font-size: 14px;
      font-family: inherit;
      border: 1.5px solid var(--border);
      border-radius: 8px;
      background: #fff;
      color: var(--text);
      transition: all 0.15s ease-in-out;
    }
    .form-control:focus {
      outline: none;
      border-color: var(--primary);
      box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
    }
    .btn-submit {
      width: 100%;
      background: var(--primary);
      color: #fff;
      border: none;
      border-radius: 8px;
      padding: 12px;
      font-size: 14.5px;
      font-weight: 600;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      transition: background 0.15s;
    }
    .btn-submit:hover { background: var(--primary-hover); }
    .alert {
      padding: 12px 14px;
      border-radius: 8px;
      font-size: 13px;
      margin-bottom: 20px;
      display: flex;
      align-items: flex-start;
      gap: 10px;
      line-height: 1.4;
    }
    .alert-danger { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
    .auth-footer {
      margin-top: 24px;
      text-align: center;
      font-size: 13.5px;
    }
    .auth-footer a {
      color: var(--primary);
      text-decoration: none;
      font-weight: 600;
      display: inline-flex;
      align-items: center;
      gap: 6px;
    }
    .auth-footer a:hover { text-decoration: underline; }
  </style>
  <style>
/* Shared ERP interface: Corporate Navy & Royal Blue theme with clean, compact original proportions. */
:root {
  --navy: #0f172a;
  --navy-mid: #172554;
  --indigo: #1e3a8a;
  --primary: #2563eb;
  --primary-hover: #1d4ed8;
  --primary-subtle: #eff6ff;
  --purple: #6d28d9;
  --purple-hover: #5b21b6;
  --purple-subtle: #f5f3ff;
  --bg: #f4f7fb;
  --surface: #ffffff;
  --border: #e2e8f0;
  --border-strong: #cbd5e1;
  --text: #0f172a;
  --text-secondary: #334155;
  --text-muted: #64748b;
  --sidebar-w: 248px;
  --header-h: 64px;
  --radius-panel: 10px;
}

html { scroll-behavior: smooth; }

body {
  color: var(--text);
  background: var(--bg);
  font-family: 'DM Sans', -apple-system, BlinkMacSystemFont, sans-serif;
  font-size: 14px;
  line-height: 1.5;
}

.app-layout { min-height: 100dvh; }

/* ===========================
   SIDEBAR (FIXED, SELARAS LOGIN)
   =========================== */
.app-sidebar {
  position: fixed;
  top: 0;
  left: 0;
  bottom: 0;
  z-index: 100;
  width: var(--sidebar-w);
  background: linear-gradient(155deg, #0f172a 0%, #172554 58%, #1e3a8a 100%);
  border-right: 1px solid rgba(255, 255, 255, 0.08);
  box-shadow: 4px 0 20px rgba(15, 23, 42, 0.1);
  overflow-y: auto;
  overflow-x: hidden;
}

.app-sidebar::before {
  content: "";
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(rgba(255, 255, 255, 0.035) 1px, transparent 1px),
    linear-gradient(90deg, rgba(255, 255, 255, 0.035) 1px, transparent 1px);
  background-size: 40px 40px;
  pointer-events: none;
}

.app-sidebar > * {
  position: relative;
  z-index: 1;
}

.brand-box {
  height: 78px;
  padding: 0 18px;
  gap: 12px;
  background: transparent;
  border-bottom: 1px solid rgba(255, 255, 255, 0.12);
}

.brand-icon {
  width: 40px;
  height: 40px;
  border-radius: 10px;
  background: rgba(255, 255, 255, 0.12);
  border: 1px solid rgba(255, 255, 255, 0.22);
  color: #93c5fd;
  box-shadow: none;
}

.brand-text h2 {
  color: #ffffff;
  font-size: 15px;
  font-weight: 700;
  letter-spacing: -0.2px;
}

.brand-text span {
  color: #93c5fd;
  font-size: 10px;
  font-weight: 600;
  letter-spacing: 0.08em;
}

.sidebar-menu { padding: 13px 11px 18px; }

.menu-group-title {
  margin-top: 10px;
  padding: 13px 11px 6px;
  border-top: 1px solid rgba(255, 255, 255, 0.1);
  color: #93c5fd;
  opacity: 0.8;
  font-size: 10px;
  font-weight: 700;
  letter-spacing: 0.075em;
}

.menu-item {
  min-height: 42px;
  gap: 11px;
  margin-bottom: 2px;
  padding: 9px 11px;
  border-radius: 7px;
  border-left: 3px solid transparent;
  color: #cbd5e1;
  font-size: 13px;
  font-weight: 500;
  transition: background-color .16s ease, color .16s ease, transform .16s ease;
}

.menu-item i {
  width: 18px;
  color: #94a3b8;
  font-size: 14px;
}

.menu-item:hover {
  background: rgba(255, 255, 255, 0.09);
  color: #ffffff;
  transform: translateX(2px);
}

.menu-item:hover i {
  color: #93c5fd;
}

.menu-item.active {
  border-color: rgba(147, 197, 253, 0.18);
  border-left-color: #60a5fa;
  background: linear-gradient(90deg, rgba(37, 99, 235, 0.45) 0%, rgba(37, 99, 235, 0.16) 100%);
  box-shadow: none;
  color: #ffffff;
  font-weight: 600;
}

.menu-item.active i {
  color: #93c5fd;
}

.sidebar-logout { border-top: 1px solid rgba(255, 255, 255, 0.12); }

.sidebar-logout button:hover {
  background: rgba(239, 68, 68, 0.16);
  color: #fecaca;
}

/* ===========================
   MAIN & HEADER
   =========================== */
.app-main {
  min-width: 0;
  margin-left: var(--sidebar-w);
  background: var(--bg);
}

.app-header {
  min-height: var(--header-h);
  padding: 0 clamp(18px, 2.4vw, 34px);
  background: rgba(255, 255, 255, 0.97);
  border-bottom: 1px solid var(--border);
  box-shadow: 0 1px 0 rgba(15, 23, 42, 0.03);
  -webkit-backdrop-filter: blur(12px);
  backdrop-filter: blur(12px);
}

.app-breadcrumb { color: var(--text-muted); font-size: 12px; }
.app-breadcrumb strong { color: var(--navy); font-weight: 700; }

.mobile-toggle {
  min-width: 42px;
  min-height: 42px;
  border: 1px solid var(--border-strong);
  border-radius: 7px;
  color: var(--text);
}

.quick-search-btn {
  min-height: 40px;
  border: 1px solid var(--border-strong);
  border-radius: 7px;
  background: #f8fafc;
  color: var(--text-secondary);
  box-shadow: none;
}

.quick-search-btn:hover {
  border-color: var(--primary);
  background: var(--primary-subtle);
  color: var(--primary);
}

.quick-search-btn kbd {
  background: #e2e8f0;
  color: var(--text-secondary);
}

.user-pill { border: 1px solid var(--border); background: var(--surface); }

.user-avatar {
  background: linear-gradient(135deg, #2563eb 0%, #1e3a8a 100%);
  color: #ffffff;
  font-weight: 700;
}

.user-info .name { color: var(--navy); font-weight: 600; }
.user-info .role { color: var(--primary); font-weight: 600; }

.btn-logout {
  min-width: 40px;
  min-height: 40px;
  color: var(--text-muted);
}

.btn-logout:hover {
  background: #fef2f2;
  color: #dc2626;
}

/* ===========================
   CONTENT, PAGE HEADER & PANELS
   =========================== */
.app-content {
  width: 100%;
  max-width: 1760px;
  margin-inline: auto;
  padding: 26px clamp(18px, 2.5vw, 36px) 40px;
}

.page-header {
  align-items: center;
  gap: 16px;
  margin-bottom: 20px;
}

.page-title { min-width: 0; }

.app-main .page-title h1 {
  color: var(--navy);
  font-size: clamp(21px, 1.7vw, 26px);
  font-weight: 700;
  letter-spacing: -0.03em;
  line-height: 1.2;
  text-transform: none;
  text-wrap: balance;
}

.app-main .page-title p {
  max-width: 70ch;
  margin-top: 5px;
  color: var(--text-muted);
  font-size: 13px;
  line-height: 1.5;
}

.app-main .panel {
  margin-bottom: 18px;
  overflow: hidden;
  border: 1px solid var(--border);
  border-radius: var(--radius-panel);
  background: var(--surface);
  box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
}

.app-main .panel-header {
  min-height: 54px;
  padding: 12px 16px;
  background: #ffffff;
  border-bottom: 1px solid var(--border);
}

.app-main .panel-header h3 {
  color: var(--navy);
  font-size: 14px;
  font-weight: 700;
  letter-spacing: -0.01em;
  text-transform: none;
}

/* ===========================
   KPI CARDS (UKURAN RAPI & CLEAN)
   =========================== */
.kpi-grid { gap: 12px; margin-bottom: 18px; }

.app-main .kpi-card {
  min-height: 112px;
  padding: 17px 18px;
  border: 1px solid var(--border);
  border-top: 3px solid var(--primary);
  border-radius: 9px;
  background: var(--surface);
  box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
  transition: border-color .15s ease, box-shadow .15s ease;
}

.app-main .kpi-card:hover {
  border-color: var(--border-strong);
  border-top-color: var(--primary);
  box-shadow: 0 4px 12px rgba(15, 23, 42, 0.06);
}

.kpi-metric .kpi-label {
  color: var(--text-muted);
  font-size: 12px;
  font-weight: 600;
  letter-spacing: 0;
}

.kpi-metric .kpi-value {
  color: var(--navy);
  font-size: 27px;
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.kpi-icon {
  width: 40px;
  height: 40px;
  border-radius: 8px;
  background: var(--primary-subtle) !important;
  color: var(--primary) !important;
}

.kpi-icon.green {
  background: #ecfdf5 !important;
  color: #059669 !important;
}

.kpi-icon.purple {
  background: var(--purple-subtle) !important;
  color: var(--purple) !important;
}

.kpi-icon.amber {
  background: #fffbeb !important;
  color: #d97706 !important;
}

/* ===========================
   TABLES & FILTERS (COMPACT & CLEAN)
   =========================== */
.table-responsive {
  min-width: 0;
  overscroll-behavior-inline: contain;
  scrollbar-color: var(--border-strong) #f1f5f9;
}

.app-main .table-compact {
  font-size: 13px;
  font-variant-numeric: tabular-nums;
}

.app-main .table-compact th {
  padding: 10px 12px;
  background: #f8fafc;
  border-bottom: 1px solid var(--border);
  color: var(--text-muted);
  font-size: 10.5px;
  font-weight: 700;
  letter-spacing: 0.045em;
}

.app-main .table-compact td {
  padding: 11px 12px;
  border-bottom: 1px solid #f1f5f9;
  color: var(--text-secondary);
  line-height: 1.45;
}

.app-main .table-compact tbody tr:nth-child(even) { background: #fcfdff; }
.app-main .table-compact tbody tr:hover { background: #f1f5f9; }

.app-main .filter-bar {
  gap: 9px;
  padding: 11px 14px;
  background: #f8fafc;
  border-bottom: 1px solid var(--border);
}

.app-main .form-input-sm {
  min-height: 40px;
  padding: 8px 11px;
  border: 1px solid var(--border-strong);
  border-radius: 7px;
  background: var(--surface);
  color: var(--text);
  font: inherit;
  font-size: 13px;
}

.app-main .form-input-sm:focus {
  border-color: var(--primary);
  box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14);
}

textarea.form-input-sm { min-height: 88px; resize: vertical; }
label { color: var(--text-secondary); font-size: 12px; font-weight: 600; }

:where(a, button, input, select, textarea, [tabindex]):focus-visible {
  outline: 2px solid var(--primary);
  outline-offset: 2px;
}

/* ===========================
   BUTTONS & MODALS
   =========================== */
.btn {
  min-height: 40px;
  border-radius: 7px;
  font-weight: 600;
}

.btn-primary { background: var(--primary); box-shadow: 0 1px 3px rgba(37, 99, 235, 0.2); }
.btn-primary:hover { background: var(--primary-hover); }

.btn-purple { background: var(--purple); }
.btn-purple:hover { background: var(--purple-hover); }

.btn-white {
  border-color: var(--border-strong);
  color: var(--text-secondary);
  background: var(--surface);
}

.btn-white:hover {
  border-color: var(--navy);
  background: #f8fafc;
  color: var(--navy);
}

.btn:active { transform: translateY(1px); }
.app-sidebar :focus-visible { outline-color: #93c5fd; }

.modal-overlay { background: rgba(15, 23, 42, 0.55); }

.modal-box {
  border: 1px solid var(--border);
  border-radius: 10px;
  box-shadow: 0 20px 50px rgba(15, 23, 42, 0.22);
}

.modal-header,
.modal-footer {
  background: #f8fafc;
  border-color: var(--border);
}

/* ===========================
   AUTH & FEEDBACK PAGES
   =========================== */
body.auth-page {
  display: grid;
  min-height: 100dvh;
  place-items: center;
  padding: clamp(16px, 4vw, 32px);
  background: var(--bg);
  color: var(--text);
  font-family: 'DM Sans', -apple-system, BlinkMacSystemFont, sans-serif;
  font-size: 14px;
  line-height: 1.5;
}

.auth-layout { width: 100%; }

.auth-card {
  width: min(100%, 440px);
  overflow: hidden;
  border: 1px solid var(--border);
  border-radius: 11px;
  background: var(--surface);
  box-shadow: 0 12px 34px rgba(15, 23, 42, 0.08);
}

.auth-header {
  padding: 26px 28px 22px;
  background: linear-gradient(155deg, #0f172a 0%, #172554 58%, #1e3a8a 100%);
  color: #ffffff;
  text-align: left;
}

.auth-header .logo-icon {
  width: 44px;
  height: 44px;
  margin-bottom: 15px;
  border-radius: 9px;
  background: rgba(255, 255, 255, 0.12);
  border: 1px solid rgba(255, 255, 255, 0.22);
  color: #93c5fd;
  backdrop-filter: none;
}

.auth-header h1 { margin-bottom: 3px; font-size: 21px; letter-spacing: -0.02em; }
.auth-header p { color: #cbd5e1; font-size: 13px; opacity: 1; }
.auth-body { padding: 25px 28px 27px; }
.auth-body .form-group { margin-bottom: 18px; }
.auth-body .form-group label { color: var(--text-secondary); }
.auth-body .input-wrapper i.prefix-icon { color: var(--text-muted); }

.auth-body .form-control {
  min-height: 44px;
  border: 1px solid var(--border-strong);
  border-radius: 7px;
  color: var(--text);
}

.auth-body .form-control:focus {
  border-color: var(--primary);
  box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
}

.auth-body .toggle-pass-btn { min-width: 44px; min-height: 44px; color: var(--text-muted); }

.auth-body .btn-submit {
  min-height: 44px;
  border-radius: 7px;
  background: var(--primary);
  color: #ffffff;
}

.auth-body .btn-submit:hover { background: var(--primary-hover); }
.auth-body .auth-footer { color: var(--text-muted); }

.auth-page :where(a, button, input, select, textarea):focus-visible,
.feedback-page :where(a, button, input, select, textarea):focus-visible {
  outline: 2px solid var(--primary);
  outline-offset: 2px;
}

body.feedback-page {
  min-height: 100dvh;
  padding: clamp(14px, 4vw, 36px) 16px;
  background: var(--bg);
  color: var(--text);
  font-family: 'DM Sans', -apple-system, BlinkMacSystemFont, sans-serif;
  font-size: 14px;
}

.feedback-page .feedback-card {
  width: min(100%, 620px);
  margin: clamp(8px, 3vh, 28px) auto;
  padding: clamp(20px, 4vw, 30px);
  border: 1px solid var(--border);
  border-radius: 11px;
  background: var(--surface);
  box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08);
}

.feedback-page .feedback-card h1 { color: var(--navy); font-size: 24px; letter-spacing: -0.02em; }
.feedback-page .feedback-card p { color: var(--text-muted); }
.feedback-page .feedback-meta { background: #f1f5f9; }
.feedback-page .feedback-meta span { color: var(--text-secondary); }
.feedback-page .feedback-field label { color: var(--text-secondary); font-size: 13px; }

.feedback-page .feedback-field input,
.feedback-page .feedback-field select,
.feedback-page .feedback-field textarea {
  min-height: 44px;
  border: 1px solid var(--border-strong);
  border-radius: 7px;
  color: var(--text);
  font: inherit;
}

.feedback-page .feedback-submit {
  min-height: 44px;
  border-radius: 7px;
  background: var(--primary);
  color: #ffffff;
}

.feedback-page .feedback-submit:hover { background: var(--primary-hover); }
.feedback-page .feedback-success { background: #ecfdf5; color: #047857; }

/* ===========================
   RESPONSIVE BREAKPOINTS
   =========================== */
@media (max-width: 480px) {
  .auth-header { padding: 23px 21px 19px; }
  .auth-body { padding: 21px; }
  .feedback-page .feedback-card { margin: 0 auto; }
}

@media (max-width: 1180px) {
  :root { --sidebar-w: 224px; }
  .app-content { padding-inline: 22px; }
  .dashboard-page .kpi-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}

@media (max-width: 900px) {
  .app-sidebar { transform: translateX(-100%); }
  .app-sidebar.show { transform: translateX(0); }
  .app-sidebar.show + .sidebar-scrim {
    display: block;
    position: fixed;
    inset: 0;
    z-index: 99;
    border: 0;
    background: rgba(15, 23, 42, 0.45);
  }
  .app-main { margin-left: 0; }
  .mobile-toggle { display: inline-flex; align-items: center; justify-content: center; }
  .app-content { padding: 23px 20px 34px; }
}

@media (max-width: 680px) {
  :root { --header-h: 58px; }
  .app-header { min-height: var(--header-h); padding-inline: 12px; }
  .app-breadcrumb { display: none; }
  .header-right { gap: 6px; }
  .user-info { display: none; }
  .user-pill { padding: 3px; border: 0; background: transparent; }
  .app-content { padding: 19px 14px 28px; }
  .page-header { align-items: flex-start; flex-direction: column; gap: 12px; margin-bottom: 16px; }
  .page-header > div:last-child { display: flex; flex-wrap: wrap; gap: 8px; width: 100%; }
  .page-header > div:last-child .btn { flex: 1 1 145px; justify-content: center; }
  .btn-sm { min-height: 44px; }
  .kpi-grid, .dashboard-page .kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 9px; }
  .kpi-card { min-height: 100px; padding: 13px; }
  .kpi-metric .kpi-value { font-size: 24px; }
  .kpi-icon { width: 34px; height: 34px; }
  .panel-header { padding-inline: 13px; }
  .filter-bar { align-items: stretch; }
  .filter-bar > * { max-width: 100%; }
  .table-responsive { max-width: 100%; }
}

@media (max-width: 390px) {
  .kpi-grid, .dashboard-page .kpi-grid { grid-template-columns: minmax(0, 1fr); }
  .app-content { padding-inline: 12px; }
  .quick-search-btn { min-width: 40px; min-height: 40px; justify-content: center; padding-inline: 9px; }
  .quick-search-btn span, .quick-search-btn kbd { display: none; }
}

@media (prefers-reduced-motion: reduce) {
  html { scroll-behavior: auto; }
  *, *::before, *::after { animation-duration: .01ms !important; animation-iteration-count: 1 !important; transition-duration: .01ms !important; }
}
  </style>
</head>
<body class="auth-page">

<div class="auth-card">
  <div class="auth-header">
    <i class="fa-solid fa-lock-open fa-2x" style="margin-bottom: 8px;"></i>
    <h1>Buat Kata Sandi Baru</h1>
    <p><?= $isTokenValid ? 'Akun: ' . htmlspecialchars($resetRecord['email'], ENT_QUOTES, 'UTF-8') : 'Permintaan Tidak Valid' ?></p>
  </div>

  <div class="auth-body">
    <?php if ($errorMessage !== null): ?>
      <div class="alert alert-danger" role="alert">
        <i class="fa-solid fa-triangle-exclamation" style="margin-top: 2px;"></i>
        <div><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></div>
      </div>
    <?php endif; ?>

    <?php if ($isTokenValid): ?>
      <form method="POST" action="reset-password.php" novalidate>
        <?= Csrf::field() ?>
        <input type="hidden" name="token" value="<?= htmlspecialchars($rawToken, ENT_QUOTES, 'UTF-8') ?>">

        <div class="form-group">
          <label for="password">Kata Sandi Baru (Min. 12 Karakter)</label>
          <div class="input-wrapper">
            <i class="fa-solid fa-lock prefix-icon"></i>
            <input type="password" id="password" name="password" class="form-control" placeholder="Minimal 12 karakter" minlength="12" required autofocus>
          </div>
        </div>

        <div class="form-group">
          <label for="password_confirmation">Ulangi Kata Sandi Baru</label>
          <div class="input-wrapper">
            <i class="fa-solid fa-shield-halved prefix-icon"></i>
            <input type="password" id="password_confirmation" name="password_confirmation" class="form-control" placeholder="Ulangi kata sandi" minlength="12" required>
          </div>
        </div>

        <button type="submit" class="btn-submit">
          <i class="fa-solid fa-check-double"></i> Simpan Kata Sandi Baru
        </button>
      </form>
    <?php else: ?>
      <div style="text-align: center; margin: 20px 0;">
        <a href="forgot-password.php" style="color:var(--primary); font-weight:600; text-decoration:none;">
          <i class="fa-solid fa-arrow-rotate-left"></i> Ajukan tautan reset baru
        </a>
      </div>
    <?php endif; ?>

    <div class="auth-footer">
      <a href="login.php">
        <i class="fa-solid fa-arrow-left"></i> Kembali ke Halaman Login
      </a>
    </div>
  </div>
</div>

</body>
</html>
