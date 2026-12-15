<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Csrf;
use App\Core\Response;
use App\Services\ShippingService;

$token = strtolower(trim((string) ($_POST['token'] ?? $_GET['t'] ?? '')));
$error = null;
$submitted = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::verifyOrFail();
    try {
        ShippingService::submitPublicFeedback(
            $token,
            (string) ($_POST['condition_status'] ?? ''),
            (string) ($_POST['reporter_name'] ?? ''),
            (string) ($_POST['complaint'] ?? ''),
            $_FILES['images'] ?? []
        );
        $submitted = true;
    } catch (\Throwable $e) {
        $error = $e->getMessage();
    }
}

$feedback = ShippingService::getPublicFeedback($token);
$feedbackImagesReady = ShippingService::supportsFeedbackImages();
$pageTitle = 'Feedback Pengiriman';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= Response::e($pageTitle) ?> | ERP MNA</title>

  <style>
    body.feedback-page { min-height:100vh; margin:0; padding:32px 16px; background:#f3f6f7; color:#172c35; font-family:Arial,sans-serif; }
    .feedback-card { width:min(100%,560px); margin:36px auto; padding:28px; background:#fff; border:1px solid #d9e1e4; border-radius:10px; box-shadow:0 8px 22px rgba(20,45,55,.07); }
    .feedback-card h1 { margin:0 0 8px; font-size:24px; }
    .feedback-card p { color:#536a73; line-height:1.55; }
    .feedback-meta { margin:20px 0; padding:14px 16px; background:#f5f8f8; border-radius:6px; }
    .feedback-meta div + div { margin-top:8px; }
    .feedback-meta span { color:#657b83; }
    .feedback-field { margin-top:16px; }
    .feedback-field label { display:block; margin-bottom:6px; font-weight:600; }
    .feedback-field input,.feedback-field select,.feedback-field textarea { width:100%; min-height:42px; padding:10px; border:1px solid #bdcbd0; border-radius:5px; background:#fff; color:#172c35; font:inherit; }
    .feedback-field textarea { min-height:120px; resize:vertical; }
    .feedback-message { margin:16px 0; padding:12px; border-radius:5px; background:#fef2f2; color:#9f2020; }
    .feedback-success { margin-top:18px; padding:14px; background:#edf8f1; color:#22633b; border-radius:5px; }
    .feedback-submit { margin-top:20px; padding:11px 16px; border:0; border-radius:5px; background:#1d3b46; color:#fff; font:inherit; font-weight:700; cursor:pointer; }
    .feedback-submit:focus-visible,.feedback-field input:focus-visible,.feedback-field select:focus-visible,.feedback-field textarea:focus-visible { outline:3px solid #438b82; outline-offset:2px; }
    @media(max-width:480px) { .feedback-page { padding:12px !important; } .feedback-card { margin:12px auto; padding:20px; } .feedback-card h1 { font-size:21px; } }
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
<body class="feedback-page">
  <main class="feedback-card">
    <h1>Feedback Pengiriman</h1>
    <p>Sampaikan kondisi unit yang diterima. Jika ada kerusakan, tulis bagian yang rusak agar tim kami bisa menindaklanjuti.</p>

    <?php if ($feedback === null): ?>
      <div class="feedback-message" role="alert">Tautan feedback tidak valid atau tidak tersedia.</div>
    <?php else: ?>
      <section class="feedback-meta" aria-label="Informasi pengiriman">
        <div><span>No. faktur:</span> <strong><?= Response::e($feedback['invoice_number']) ?></strong></div>
        <div><span>Penerima:</span> <strong><?= Response::e($feedback['recipient_name']) ?></strong></div>
      </section>

      <?php if ($feedback['condition_status'] !== null): ?>
        <div class="feedback-success" role="status">Feedback sudah diterima. Terima kasih sudah memberi kabar kepada tim kami.</div>
      <?php elseif ($submitted): ?>
        <div class="feedback-success" role="status">Feedback berhasil dikirim. Terima kasih.</div>
      <?php elseif ($feedback['status'] !== 'Delivered'): ?>
        <div class="feedback-message" role="status">Form feedback akan aktif setelah pengiriman ditandai Diterima.</div>
      <?php else: ?>
        <?php if ($error !== null): ?><div class="feedback-message" role="alert"><?= Response::e($error) ?></div><?php endif; ?>
        <form method="POST" enctype="multipart/form-data" action="<?= Response::e(Response::url('/shipping-feedback.php')) ?>">
          <?= Csrf::field() ?>
          <input type="hidden" name="token" value="<?= Response::e($token) ?>">
          <div class="feedback-field">
            <label for="feedbackCondition">Kondisi unit</label>
            <select name="condition_status" id="feedbackCondition" required>
              <option value="">Pilih kondisi</option>
              <option value="received">Diterima dengan baik</option>
              <option value="damaged" <?= ($_POST['condition_status'] ?? '') === 'damaged' ? 'selected' : '' ?>>Diterima, ada kerusakan</option>
            </select>
          </div>
          <div class="feedback-field">
            <label for="feedbackName">Nama pelapor (opsional)</label>
            <input type="text" name="reporter_name" id="feedbackName" maxlength="190" autocomplete="name" value="<?= Response::e((string) ($_POST['reporter_name'] ?? '')) ?>">
          </div>
          <div class="feedback-field" id="complaintField" <?= ($_POST['condition_status'] ?? '') === 'damaged' ? '' : 'hidden' ?>>
            <label for="feedbackComplaint">Keterangan kerusakan</label>
            <p>Jelaskan bagian yang rusak, bentuk kerusakannya, dan kapan kerusakan terlihat. Contoh: “Pintu kanan penyok sekitar 10 cm, terlihat saat unit diturunkan.”</p>
            <textarea name="complaint" id="feedbackComplaint" maxlength="5000" placeholder="Jelaskan bagian dan bentuk kerusakannya"><?= Response::e((string) ($_POST['complaint'] ?? '')) ?></textarea>
          </div>
          <div class="feedback-field" id="imageField" <?= ($_POST['condition_status'] ?? '') === 'damaged' ? '' : 'hidden' ?>>
            <label for="feedbackImages">Foto kerusakan (opsional)</label>
            <?php if ($feedbackImagesReady): ?>
              <p>Unggah sampai 3 foto JPG, PNG, atau WebP, maksimal 2 MB per foto. Sertakan foto keseluruhan unit dan foto dekat bagian yang rusak.</p>
              <input type="file" name="images[]" id="feedbackImages" accept="image/jpeg,image/png,image/webp" multiple>
            <?php else: ?>
              <p>Unggah foto belum tersedia. Administrator perlu menjalankan migrasi 017_shipping_feedback_images.sql.</p>
            <?php endif; ?>
          </div>
          <button type="submit" class="feedback-submit">Kirim feedback</button>
        </form>
      <?php endif; ?>
    <?php endif; ?>
  </main>
  <script>
    const feedbackCondition = document.getElementById('feedbackCondition');
    if (feedbackCondition) {
      feedbackCondition.addEventListener('change', () => {
        const isDamaged = feedbackCondition.value === 'damaged';
        document.getElementById('complaintField').hidden = !isDamaged;
        document.getElementById('imageField').hidden = !isDamaged;
        document.getElementById('feedbackComplaint').required = isDamaged;
        const imageInput = document.getElementById('feedbackImages');
        if (!isDamaged && imageInput) imageInput.value = '';
      });
      const initialDamage = feedbackCondition.value === 'damaged';
      document.getElementById('feedbackComplaint').required = initialDamage;
    }
  </script>
</body>
</html>
