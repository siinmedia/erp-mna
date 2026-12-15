<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Response;
use App\Core\Session;

// Jika sudah login, langsung lempar ke dashboard
Auth::requireGuest();

$error = null;
$emailValue = '';

// Notifikasi instalasi selesai dari setup.php
if (isset($_GET['installed'])) {
    Session::flash('success', 'Instalasi sistem berhasil! Silakan login menggunakan akun Developer yang baru saja Anda buat.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::verifyOrFail();

    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $emailValue = $email;

    $result = Auth::attempt($email, $password);

    if ($result['ok']) {
        Session::flash('success', 'Selamat datang kembali, ' . htmlspecialchars($result['user']['name']) . '!');
        Response::redirect('/dashboard.php');
    } else {
        $error = $result['message'];
    }
}

$flashes = Session::pullFlashes();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login Pengguna — ERP MNA</title>
  
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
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

  <style>
    :root {
      --corp-navy: #0f172a;
      --corp-blue: #1e40af;
      --primary: #1d4ed8;
      --primary-hover: #1e3a8a;
      --surface: #ffffff;
      --bg-subtle: #f8fafc;
      --border: #cbd5e1;
      --border-light: #e2e8f0;
      --text: #0f172a;
      --text-secondary: #334155;
      --text-muted: #64748b;
      --danger: #dc2626;
      --success: #059669;
    }

    * {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
    }

    html, body {
      height: 100%;
    }

    body.auth-page {
      font-family: 'DM Sans', -apple-system, BlinkMacSystemFont, sans-serif;
      background-color: var(--surface);
      color: var(--text);
      margin: 0;
      padding: 0;
      display: block;
      min-height: 100vh;
    }

    /* Full-View Split Layout */
    .login-layout {
      display: flex;
      min-height: 100vh;
      width: 100%;
    }

    /* Panel Kiri: Corporate Branding */
    .brand-panel {
      flex: 1 1 52%;
      background: linear-gradient(155deg, #0f172a 0%, #172554 55%, #1e3a8a 100%);
      color: #ffffff;
      padding: 48px 56px;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      position: relative;
      overflow: hidden;
    }

    /* Aksen Garis Geometris Korporat */
    .brand-panel::before {
      content: "";
      position: absolute;
      inset: 0;
      background-image:
        linear-gradient(rgba(255, 255, 255, 0.035) 1px, transparent 1px),
        linear-gradient(90deg, rgba(255, 255, 255, 0.035) 1px, transparent 1px);
      background-size: 48px 48px;
      pointer-events: none;
    }

    .brand-panel::after {
      content: "";
      position: absolute;
      bottom: -140px;
      right: -140px;
      width: 420px;
      height: 420px;
      border-radius: 50%;
      background: radial-gradient(circle, rgba(59, 130, 246, 0.22) 0%, transparent 70%);
      pointer-events: none;
    }

    .brand-top {
      position: relative;
      z-index: 1;
      display: flex;
      align-items: center;
      gap: 14px;
    }

    .brand-logo {
      width: 44px;
      height: 44px;
      background: rgba(255, 255, 255, 0.1);
      border: 1px solid rgba(255, 255, 255, 0.2);
      border-radius: 8px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 20px;
      color: #93c5fd;
    }

    .brand-name {
      font-size: 18px;
      font-weight: 700;
      letter-spacing: 0.02em;
    }

    .brand-sub {
      font-size: 12px;
      color: #94a3b8;
      text-transform: uppercase;
      letter-spacing: 0.08em;
      margin-top: 2px;
    }

    .brand-content {
      position: relative;
      z-index: 1;
      max-width: 500px;
      margin: auto 0;
      padding: 40px 0;
    }

    .brand-badge {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      font-size: 12px;
      font-weight: 600;
      letter-spacing: 0.06em;
      text-transform: uppercase;
      color: #93c5fd;
      margin-bottom: 18px;
    }

    .brand-content h1 {
      font-size: 36px;
      font-weight: 700;
      line-height: 1.2;
      letter-spacing: -0.02em;
      margin-bottom: 16px;
      color: #ffffff;
    }

    .brand-content p {
      font-size: 15.5px;
      line-height: 1.65;
      color: #cbd5e1;
      margin-bottom: 36px;
    }

    .corp-highlights {
      display: grid;
      grid-template-columns: 1fr;
      gap: 16px;
      border-top: 1px solid rgba(255, 255, 255, 0.12);
      padding-top: 28px;
    }

    .highlight-item {
      display: flex;
      align-items: flex-start;
      gap: 14px;
    }

    .highlight-icon {
      width: 34px;
      height: 34px;
      flex-shrink: 0;
      border-radius: 6px;
      background: rgba(255, 255, 255, 0.08);
      border: 1px solid rgba(255, 255, 255, 0.12);
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 14px;
      color: #60a5fa;
    }

    .highlight-text strong {
      display: block;
      font-size: 14px;
      font-weight: 600;
      color: #f8fafc;
      margin-bottom: 2px;
    }

    .highlight-text span {
      font-size: 13px;
      color: #94a3b8;
      line-height: 1.4;
    }

    .brand-bottom {
      position: relative;
      z-index: 1;
      font-size: 12.5px;
      color: #94a3b8;
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
    }

    /* Panel Kanan: Form Login Full Flat (Tanpa Card) */
    .form-panel {
      flex: 1 1 48%;
      background-color: var(--surface);
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      padding: 40px 56px;
    }

    .mobile-brand {
      display: none;
      align-items: center;
      gap: 12px;
      margin-bottom: 32px;
    }

    .mobile-brand .mobile-logo {
      width: 40px;
      height: 40px;
      border-radius: 8px;
      background: var(--corp-navy);
      color: #ffffff;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      font-size: 18px;
    }

    .form-container {
      width: 100%;
      max-width: 400px;
      margin: auto;
    }

    .form-header {
      margin-bottom: 32px;
    }

    .form-header h2 {
      font-size: 26px;
      font-weight: 700;
      color: var(--text);
      letter-spacing: -0.02em;
      margin-bottom: 8px;
    }

    .form-header p {
      font-size: 14.5px;
      color: var(--text-muted);
      line-height: 1.5;
    }

    .form-group {
      margin-bottom: 20px;
    }

    .form-label-row {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 7px;
    }

    .form-group label {
      display: block;
      font-size: 13.5px;
      font-weight: 600;
      color: var(--text-secondary);
      margin-bottom: 7px;
    }

    .form-label-row label {
      margin-bottom: 0;
    }

    .forgot-link {
      font-size: 13px;
      color: var(--primary);
      text-decoration: none;
      font-weight: 600;
    }

    .forgot-link:hover {
      color: var(--primary-hover);
      text-decoration: underline;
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
      height: 44px;
      padding: 10px 40px 10px 40px;
      font-size: 14.5px;
      font-family: inherit;
      border: 1px solid var(--border);
      border-radius: 6px;
      background-color: #ffffff;
      color: var(--text);
      transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }

    .form-control::placeholder {
      color: #94a3b8;
    }

    .form-control:focus {
      outline: none;
      border-color: var(--primary);
      box-shadow: 0 0 0 3px rgba(29, 78, 216, 0.12);
    }

    .toggle-pass-btn {
      position: absolute;
      right: 10px;
      background: none;
      border: none;
      color: #64748b;
      cursor: pointer;
      font-size: 14px;
      padding: 6px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
    }

    .toggle-pass-btn:hover {
      color: var(--text);
    }

    .btn-submit {
      width: 100%;
      height: 46px;
      margin-top: 6px;
      background-color: var(--primary);
      color: #ffffff;
      border: none;
      border-radius: 6px;
      font-size: 14.5px;
      font-weight: 600;
      font-family: inherit;
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 10px;
      transition: background-color 0.15s ease, transform 0.1s ease;
    }

    .btn-submit:hover {
      background-color: var(--primary-hover);
    }

    .btn-submit:active {
      transform: scale(0.99);
    }

    .alert {
      padding: 12px 14px;
      border-radius: 6px;
      font-size: 13.5px;
      margin-bottom: 22px;
      display: flex;
      align-items: flex-start;
      gap: 10px;
      line-height: 1.45;
    }

    .alert-danger {
      background: #fef2f2;
      border: 1px solid #fecaca;
      border-left: 3px solid var(--danger);
      color: #991b1b;
    }

    .alert-success {
      background: #f0fdf4;
      border: 1px solid #bbf7d0;
      border-left: 3px solid var(--success);
      color: #166534;
    }

    .alert-warning {
      background: #fffbeb;
      border: 1px solid #fde68a;
      border-left: 3px solid #d97706;
      color: #92400e;
    }

    .form-note {
      margin-top: 24px;
      padding-top: 20px;
      border-top: 1px solid var(--border-light);
      display: flex;
      align-items: center;
      gap: 10px;
      font-size: 13px;
      color: var(--text-muted);
    }

    .form-note i {
      color: var(--primary);
      font-size: 14px;
    }

    .panel-footer {
      text-align: center;
      font-size: 12.5px;
      color: #94a3b8;
      margin-top: 24px;
    }

    /* Responsif Tablet & Mobile */
    @media (max-width: 960px) {
      .brand-panel {
        display: none;
      }

      .form-panel {
        flex: 1 1 100%;
        padding: 32px 24px;
      }

      .mobile-brand {
        display: flex;
      }
    }
  </style>
</head>
<body class="auth-page">

<div class="login-layout">
  <!-- Panel Kiri: Identitas Korporat -->
  <aside class="brand-panel">
    <div class="brand-top">
      <div class="brand-logo">
        <i class="fa-solid fa-cubes-stacked"></i>
      </div>
      <div>
        <div class="brand-name">ERP MNA</div>
        <div class="brand-sub">Enterprise Resource Planning</div>
      </div>
    </div>

    <div class="brand-content">
      <div class="brand-badge">
        <i class="fa-solid fa-shield-halved"></i>
        <span>Portal Internal Korporasi</span>
      </div>
      <h1>Sistem Operasional &amp; Manajemen Terpadu</h1>
      <p>
        Kelola operasional perusahaan, inventaris, keuangan, dan otorisasi pengguna secara terpusat dengan standar keamanan korporasi.
      </p>

      <div class="corp-highlights">
        <div class="highlight-item">
          <div class="highlight-icon">
            <i class="fa-solid fa-user-shield"></i>
          </div>
          <div class="highlight-text">
            <strong>Otorisasi Berbasis Peran</strong>
            <span>Hak akses modul disesuaikan otomatis berdasarkan jabatan dan divisi pengguna.</span>
          </div>
        </div>
        <div class="highlight-item">
          <div class="highlight-icon">
            <i class="fa-solid fa-chart-line"></i>
          </div>
          <div class="highlight-text">
            <strong>Integrasi Data Real-Time</strong>
            <span>Sinkronisasi transaksi antar departemen secara akurat dan terukur.</span>
          </div>
        </div>
      </div>
    </div>

    <div class="brand-bottom">
      <span>&copy; <?= date('Y') ?> ERP MNA. Seluruh hak cipta dilindungi.</span>
      <span>Secure Access</span>
    </div>
  </aside>

  <!-- Panel Kanan: Area Login Full Flat -->
  <main class="form-panel">
    <div class="mobile-brand">
      <div class="mobile-logo">
        <i class="fa-solid fa-cubes-stacked"></i>
      </div>
      <div>
        <div style="font-size:17px; font-weight:700; color:var(--text);">ERP MNA</div>
        <div style="font-size:12px; color:var(--text-muted);">Sistem Operasional Terpadu</div>
      </div>
    </div>

    <div class="form-container">
      <div class="form-header">
        <h2>Masuk ke Akun Anda</h2>
        <p>Gunakan kredensial email perusahaan Anda untuk mengakses sistem.</p>
      </div>

      <!-- Flash Messages -->
      <?php foreach ($flashes as $flash): ?>
        <div class="alert alert-<?= htmlspecialchars($flash['type'], ENT_QUOTES, 'UTF-8') ?>" role="alert">
          <i class="fa-solid <?= $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-info' ?>" style="margin-top: 2px;"></i>
          <div><?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?></div>
        </div>
      <?php endforeach; ?>

      <!-- Error Alert -->
      <?php if ($error !== null): ?>
        <div class="alert alert-danger" role="alert">
          <i class="fa-solid fa-triangle-exclamation" style="margin-top: 2px;"></i>
          <div><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        </div>
      <?php endif; ?>

      <form method="POST" action="login.php" novalidate>
        <?= Csrf::field() ?>

        <div class="form-group">
          <label for="email">Alamat Email</label>
          <div class="input-wrapper">
            <i class="fa-solid fa-envelope prefix-icon"></i>
            <input type="email" id="email" name="email" class="form-control" placeholder="nama@perusahaan.com" value="<?= htmlspecialchars($emailValue, ENT_QUOTES, 'UTF-8') ?>" required autofocus>
          </div>
        </div>

        <div class="form-group">
          <div class="form-label-row">
            <label for="password">Kata Sandi</label>
            <a href="forgot-password.php" class="forgot-link">Lupa Password?</a>
          </div>
          <div class="input-wrapper">
            <i class="fa-solid fa-lock prefix-icon"></i>
            <input type="password" id="password" name="password" class="form-control" placeholder="Masukkan kata sandi" required>
            <button type="button" class="toggle-pass-btn" id="togglePassword" aria-label="Tampilkan Kata Sandi">
              <i class="fa-solid fa-eye" id="eyeIcon"></i>
            </button>
          </div>
        </div>

        <button type="submit" class="btn-submit">
          <i class="fa-solid fa-right-to-bracket"></i> Masuk ke Sistem
        </button>
      </form>

      <div class="form-note">
        <i class="fa-solid fa-circle-info"></i>
        <span>Peran akses diambil otomatis dari sistem.</span>
      </div>
    </div>

    <div class="panel-footer">
      ERP MNA Corporate Portal
    </div>
  </main>
</div>

<script>
  const toggleBtn = document.getElementById('togglePassword');
  const passInput = document.getElementById('password');
  const eyeIcon = document.getElementById('eyeIcon');

  toggleBtn.addEventListener('click', () => {
    const isPassword = passInput.getAttribute('type') === 'password';
    passInput.setAttribute('type', isPassword ? 'text' : 'password');
    eyeIcon.classList.toggle('fa-eye', !isPassword);
    eyeIcon.classList.toggle('fa-eye-slash', isPassword);
  });
</script>
</body>
</html>