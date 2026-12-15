<?php

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Gate;
use App\Core\Response;
use App\Core\Session;

$user = Auth::user() ?? [
    'name'      => 'Operasional User',
    'role_name' => 'Administrator',
    'email'     => 'admin@erpmna.com',
];

$flashes = Session::pullFlashes();
$activeMenu = $activeMenu ?? 'dashboard';
$pageClass = $pageClass ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= Response::e($pageTitle ?? 'ERP MNA') ?> | Sistem Operasional Terpadu</title>

  <!-- Self-hosted DM Sans Latin font -->
  <link rel="preload" href="/assets/fonts/dmsans-latin.woff2" as="font" type="font/woff2" crossorigin>
  <!-- Font Awesome 6 Free -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

  <style>
    @font-face {
      font-family: 'DM Sans';
      src: url('/assets/fonts/dmsans-latin.woff2') format('woff2-variations');
      font-weight: 100 1000;
      font-style: normal;
      font-display: swap;
      unicode-range: U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA,
        U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+20AC, U+2122, U+2191,
        U+2193, U+2212, U+2215, U+FEFF, U+FFFD;
    }
    @font-face {
      font-family: 'DM Sans';
      src: url('/assets/fonts/dmsans-latin-ext.woff2') format('woff2-variations');
      font-weight: 100 1000;
      font-style: normal;
      font-display: swap;
      unicode-range: U+0100-02BA, U+02BD-02C5, U+02C7-02CC, U+02CE-02D7,
        U+02DD-02FF, U+0304, U+0308, U+0329, U+1D00-1DBF, U+1E00-1E9F,
        U+1EF2-1EFF, U+2020, U+20A0-20AB, U+20AD-20C4, U+2113, U+2C60-2C7F,
        U+A720-A7FF;
    }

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
      --success: #059669;
      --success-bg: #ecfdf5;
      --danger: #dc2626;
      --danger-bg: #fef2f2;
      --warning: #d97706;
      --warning-bg: #fffbeb;
      --sidebar-w: 248px;
      --header-h: 64px;
      --radius-panel: 10px;
    }

    * { box-sizing: border-box; margin: 0; padding: 0; }
    html { scroll-behavior: smooth; }

    body {
      font-family: 'DM Sans', -apple-system, BlinkMacSystemFont, sans-serif;
      background: var(--bg);
      color: var(--text);
      font-size: 13.5px;
      line-height: 1.5;
      -webkit-font-smoothing: antialiased;
      font-synthesis: none;
    }

    button, input, select, textarea, option { font-family: inherit; }

    :where(a, button, input, select, textarea, [tabindex]):focus-visible {
      outline: 2px solid var(--primary);
      outline-offset: 2px;
    }

    /* ===========================
       LAYOUT SHELL
       =========================== */
    .app-layout {
      display: flex;
      min-height: 100dvh;
    }

    /* ===========================
       SIDEBAR (CORPORATE NAVY)
       =========================== */
    .app-sidebar {
      position: fixed;
      top: 0;
      bottom: 0;
      left: 0;
      z-index: 100;
      width: var(--sidebar-w);
      flex-shrink: 0;
      display: flex;
      flex-direction: column;
      background: linear-gradient(155deg, #0f172a 0%, #172554 58%, #1e3a8a 100%);
      border-right: 1px solid rgba(255, 255, 255, 0.08);
      box-shadow: 4px 0 20px rgba(15, 23, 42, 0.1);
      color: #cbd5e1;
      overflow-x: hidden;
      transition: transform 0.22s cubic-bezier(0.2, 0.75, 0.25, 1);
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

    .app-sidebar :focus-visible {
      outline-color: #93c5fd;
    }

    .sidebar-scrim { display: none; }

    .brand-box {
      height: 76px;
      padding: 0 18px;
      display: flex;
      align-items: center;
      gap: 12px;
      background: transparent;
      border-bottom: 1px solid rgba(255, 255, 255, 0.12);
      flex-shrink: 0;
    }

    .brand-icon {
      width: 38px;
      height: 38px;
      border-radius: 9px;
      background: rgba(255, 255, 255, 0.12);
      border: 1px solid rgba(255, 255, 255, 0.22);
      color: #93c5fd;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 16px;
      flex-shrink: 0;
    }

    .brand-text h2 {
      color: #ffffff;
      font-size: 15px;
      font-weight: 700;
      letter-spacing: -0.015em;
      line-height: 1.2;
    }

    .brand-text span {
      display: block;
      margin-top: 2px;
      color: #93c5fd;
      font-size: 10px;
      font-weight: 600;
      letter-spacing: 0.08em;
      text-transform: uppercase;
    }

    .sidebar-menu {
      flex: 1;
      overflow-y: auto;
      padding: 12px 11px 18px;
      scrollbar-width: thin;
      scrollbar-color: rgba(148, 163, 184, 0.35) transparent;
    }

    .menu-group-title {
      margin-top: 10px;
      padding: 12px 11px 6px;
      border-top: 1px solid rgba(255, 255, 255, 0.1);
      color: #93c5fd;
      opacity: 0.8;
      font-size: 10px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.08em;
    }

    .menu-group-title:first-child {
      margin-top: 0;
      padding-top: 4px;
      border-top: 0;
    }

    .menu-item {
      display: flex;
      align-items: center;
      gap: 11px;
      min-height: 40px;
      padding: 8px 11px;
      margin-bottom: 2px;
      border: 1px solid transparent;
      border-left: 3px solid transparent;
      border-radius: 7px;
      color: #cbd5e1;
      text-decoration: none;
      font-size: 13px;
      font-weight: 500;
      transition: background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease, transform 0.15s ease;
    }

    .menu-item span {
      min-width: 0;
      line-height: 1.3;
      overflow-wrap: anywhere;
    }

    .menu-item i {
      width: 18px;
      text-align: center;
      font-size: 14px;
      color: #94a3b8;
      flex-shrink: 0;
      transition: color 0.15s ease;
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
      border-color: rgba(147, 197, 253, 0.16);
      border-left-color: #60a5fa;
      background: linear-gradient(90deg, rgba(37, 99, 235, 0.45) 0%, rgba(37, 99, 235, 0.16) 100%);
      color: #ffffff;
      font-weight: 600;
    }

    .menu-item.active i {
      color: #93c5fd;
    }

    .sidebar-logout {
      padding: 10px 11px 14px;
      border-top: 1px solid rgba(255, 255, 255, 0.12);
    }

    .sidebar-logout button {
      width: 100%;
      text-align: left;
      background: transparent;
      cursor: pointer;
      font: inherit;
    }

    .sidebar-logout button:hover {
      background: rgba(239, 68, 68, 0.16);
      color: #fecaca;
      transform: none;
    }

    .sidebar-logout button:hover i {
      color: #fecaca;
    }

    /* ===========================
       MAIN WORKSPACE & HEADER
       =========================== */
    .app-main {
      margin-left: var(--sidebar-w);
      flex: 1;
      display: flex;
      flex-direction: column;
      min-width: 0;
      background: var(--bg);
    }

    .app-header {
      min-height: var(--header-h);
      padding: 0 clamp(18px, 2.4vw, 32px);
      background: rgba(255, 255, 255, 0.96);
      -webkit-backdrop-filter: blur(12px);
      backdrop-filter: blur(12px);
      border-bottom: 1px solid var(--border);
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      position: sticky;
      top: 0;
      z-index: 90;
    }

    .header-left,
    .header-right {
      display: flex;
      align-items: center;
      gap: 10px;
    }

    .app-breadcrumb {
      display: flex;
      align-items: center;
      gap: 9px;
      min-width: 0;
      color: var(--text-muted);
      font-size: 12.5px;
    }

    .app-breadcrumb strong {
      color: var(--navy);
      font-weight: 700;
      white-space: nowrap;
    }

    .app-breadcrumb i {
      color: #94a3b8;
      font-size: 10px;
    }

    .mobile-toggle {
      display: none;
      min-width: 40px;
      min-height: 40px;
      background: var(--surface);
      border: 1px solid var(--border-strong);
      border-radius: 7px;
      font-size: 14px;
      color: var(--navy);
      cursor: pointer;
    }

    .quick-search-btn {
      display: inline-flex;
      align-items: center;
      gap: 10px;
      min-height: 38px;
      padding: 6px 12px;
      background: #f8fafc;
      border: 1px solid var(--border-strong);
      border-radius: 7px;
      font-size: 12px;
      font-family: inherit;
      color: var(--text-secondary);
      cursor: pointer;
      transition: border-color 0.15s ease, background-color 0.15s ease, color 0.15s ease;
    }

    .quick-search-btn:hover {
      border-color: var(--primary);
      background: var(--primary-subtle);
      color: var(--primary);
    }

    .quick-search-btn kbd {
      background: #e2e8f0;
      color: var(--text-secondary);
      border-radius: 4px;
      padding: 2px 6px;
      font-size: 10px;
      font-weight: 700;
    }

    .user-pill {
      display: flex;
      align-items: center;
      gap: 9px;
      padding: 4px 10px 4px 5px;
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: 8px;
    }

    .user-avatar {
      width: 32px;
      height: 32px;
      border-radius: 6px;
      background: linear-gradient(135deg, #2563eb 0%, #1e3a8a 100%);
      color: #ffffff;
      display: flex;
      align-items: center;
      justify-content: center;
      font-weight: 700;
      font-size: 12px;
      flex-shrink: 0;
    }

    .user-info {
      line-height: 1.25;
      text-align: left;
    }

    .user-info .name {
      font-weight: 600;
      font-size: 12.5px;
      color: var(--navy);
    }

    .user-info .role {
      font-size: 10.5px;
      color: var(--primary);
      font-weight: 600;
    }

    .btn-logout {
      background: none;
      border: none;
      min-width: 38px;
      min-height: 38px;
      color: var(--text-muted);
      font-size: 14px;
      cursor: pointer;
      padding: 6px;
      border-radius: 7px;
      transition: background-color 0.15s ease, color 0.15s ease;
    }

    .btn-logout:hover {
      background: var(--danger-bg);
      color: var(--danger);
    }

    /* ===========================
       CONTENT & SHARED COMPONENTS
       =========================== */
    .app-content {
      width: 100%;
      max-width: 1760px;
      margin-inline: auto;
      padding: 22px clamp(18px, 2.4vw, 32px) 32px;
      flex: 1;
      min-width: 0;
    }

    .flash-alert {
      padding: 11px 15px;
      border-radius: 8px;
      margin-bottom: 14px;
      font-size: 13px;
      display: flex;
      align-items: center;
      gap: 9px;
      background: var(--surface);
      border: 1px solid var(--border);
    }

    .flash-alert--success {
      background: var(--success-bg);
      border-color: #a7f3d0;
      border-left: 3px solid var(--success);
      color: #065f46;
    }

    .flash-alert--danger {
      background: var(--danger-bg);
      border-color: #fecaca;
      border-left: 3px solid var(--danger);
      color: #991b1b;
    }

    .page-header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      margin-bottom: 18px;
      flex-wrap: wrap;
      gap: 14px;
    }

    .page-title { min-width: 0; }

    .page-title h1 {
      color: var(--navy);
      font-size: clamp(20px, 1.7vw, 25px);
      font-weight: 700;
      letter-spacing: -0.025em;
      line-height: 1.2;
      text-wrap: balance;
    }

    .page-title p {
      max-width: 70ch;
      margin-top: 4px;
      color: var(--text-muted);
      font-size: 13px;
      line-height: 1.5;
    }

    .btn {
      display: inline-flex;
      align-items: center;
      gap: 7px;
      min-height: 38px;
      font-size: 13px;
      font-weight: 600;
      font-family: inherit;
      padding: 7px 14px;
      border-radius: 7px;
      border: 1px solid transparent;
      cursor: pointer;
      text-decoration: none;
      transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease, transform 0.12s ease;
    }

    .btn:active { transform: translateY(1px); }

    .btn-primary {
      background: var(--primary);
      border-color: var(--primary);
      color: #ffffff;
      box-shadow: 0 1px 3px rgba(37, 99, 235, 0.2);
    }

    .btn-primary:hover {
      background: var(--primary-hover);
      border-color: var(--primary-hover);
    }

    .btn-purple {
      background: var(--purple);
      border-color: var(--purple);
      color: #ffffff;
    }

    .btn-purple:hover {
      background: var(--purple-hover);
      border-color: var(--purple-hover);
    }

    .btn-white {
      background: var(--surface);
      border-color: var(--border-strong);
      color: var(--text-secondary);
    }

    .btn-white:hover {
      background: #f1f5f9;
      border-color: var(--navy);
      color: var(--navy);
    }

    .btn-sm {
      min-height: 34px;
      padding: 5px 10px;
      font-size: 12px;
      border-radius: 6px;
    }

    /* KPI Cards */
    .kpi-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
      gap: 12px;
      margin-bottom: 18px;
    }

    .kpi-card {
      min-height: 112px;
      padding: 16px 18px;
      border: 1px solid var(--border);
      border-top: 3px solid var(--primary);
      border-radius: 9px;
      background: var(--surface);
      display: flex;
      align-items: center;
      justify-content: space-between;
      box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
      transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }

    .kpi-card:hover {
      border-color: var(--border-strong);
      border-top-color: var(--primary);
      box-shadow: 0 4px 12px rgba(15, 23, 42, 0.06);
    }

    .kpi-metric .kpi-label {
      font-size: 11.5px;
      font-weight: 700;
      text-transform: uppercase;
      color: var(--text-muted);
      letter-spacing: 0.04em;
    }

    .kpi-metric .kpi-value {
      font-size: 26px;
      font-weight: 700;
      color: var(--navy);
      margin-top: 4px;
      line-height: 1.15;
      font-variant-numeric: tabular-nums;
    }

    .kpi-metric .kpi-sub {
      font-size: 11.5px;
      color: var(--text-muted);
      margin-top: 5px;
    }

    .kpi-icon {
      width: 40px;
      height: 40px;
      border-radius: 8px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 16px;
      flex-shrink: 0;
      background: var(--primary-subtle);
      color: var(--primary);
    }

    .kpi-icon.blue { background: var(--primary-subtle); color: var(--primary); }
    .kpi-icon.purple { background: var(--purple-subtle); color: var(--purple); }
    .kpi-icon.green { background: var(--success-bg); color: var(--success); }
    .kpi-icon.amber { background: var(--warning-bg); color: var(--warning); }

    /* Panels & Tables */
    .panel {
      background: var(--surface);
      border: 1px solid var(--border);
      border-radius: var(--radius-panel);
      box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
      overflow: hidden;
      margin-bottom: 18px;
    }

    .panel-header {
      min-height: 52px;
      padding: 11px 16px;
      background: linear-gradient(90deg, #f8fafc 0%, #ffffff 100%);
      border-bottom: 1px solid var(--border);
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      flex-wrap: wrap;
    }

    .panel-header h3 {
      font-size: 14px;
      font-weight: 700;
      color: var(--navy);
      letter-spacing: -0.01em;
    }

    .table-responsive {
      width: 100%;
      min-width: 0;
      overflow-x: auto;
      overscroll-behavior-inline: contain;
      scrollbar-color: var(--border-strong) #f1f5f9;
    }

    .table-compact {
      width: 100%;
      border-collapse: collapse;
      text-align: left;
      font-size: 13px;
      font-variant-numeric: tabular-nums;
    }

    .table-compact th {
      padding: 10px 12px;
      background: #f8fafc;
      border-bottom: 1px solid var(--border);
      color: var(--text-muted);
      font-size: 10.5px;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: 0.045em;
      white-space: nowrap;
    }

    .table-compact td {
      padding: 10px 12px;
      border-bottom: 1px solid #f1f5f9;
      color: var(--text-secondary);
      vertical-align: middle;
      line-height: 1.45;
    }

    .table-compact tbody tr { transition: background-color 0.14s ease; }
    .table-compact tbody tr:nth-child(even) { background: #fcfdff; }
    .table-compact tbody tr:hover { background: #f1f5f9; }

    .filter-bar {
      padding: 11px 14px;
      background: #f8fafc;
      border-bottom: 1px solid var(--border);
      display: flex;
      align-items: center;
      gap: 9px;
      flex-wrap: wrap;
    }

    .form-input-sm {
      min-height: 38px;
      padding: 7px 11px;
      font-size: 13px;
      font-family: inherit;
      border: 1px solid var(--border-strong);
      border-radius: 7px;
      background: var(--surface);
      color: var(--text);
      outline: none;
    }

    .form-input-sm:focus {
      border-color: var(--primary);
      box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14);
    }

    textarea.form-input-sm { min-height: 84px; resize: vertical; }
    label { color: var(--text-secondary); font-size: 12px; font-weight: 600; }

    /* Modal */
    .modal-overlay {
      position: fixed;
      inset: 0;
      background: rgba(15, 23, 42, 0.55);
      z-index: 999;
      display: none;
      align-items: center;
      justify-content: center;
      padding: 16px;
      backdrop-filter: blur(2px);
    }

    .modal-overlay.open { display: flex; }

    .modal-box {
      background: var(--surface);
      border-radius: 10px;
      max-width: 520px;
      width: 100%;
      border: 1px solid var(--border);
      box-shadow: 0 20px 50px rgba(15, 23, 42, 0.22);
      max-height: calc(100dvh - 32px);
      overflow-y: auto;
    }

    .modal-header {
      padding: 14px 18px;
      border-bottom: 1px solid var(--border);
      display: flex;
      align-items: center;
      justify-content: space-between;
      background: #f8fafc;
    }

    .modal-header h3 { font-size: 14.5px; font-weight: 700; color: var(--navy); }

    .modal-close {
      background: none;
      border: none;
      min-width: 34px;
      min-height: 34px;
      border-radius: 6px;
      font-size: 15px;
      color: var(--text-muted);
      cursor: pointer;
      display: inline-flex;
      align-items: center;
      justify-content: center;
    }

    .modal-close:hover { background: #e2e8f0; color: var(--navy); }
    .modal-body { padding: 18px; }

    .modal-footer {
      padding: 12px 18px;
      border-top: 1px solid var(--border);
      background: #f8fafc;
      display: flex;
      justify-content: flex-end;
      gap: 8px;
    }

    /* Dashboard Support Classes */
    .dashboard-page .kpi-grid { grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 12px; margin-bottom: 18px; }
    .dashboard-page .kpi-card { min-width: 0; min-height: 112px; padding: 16px; }
    .dashboard-breakdown-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; margin-bottom: 18px; }
    .dashboard-breakdown-panel { min-width: 0; margin-bottom: 0; }
    .dashboard-breakdown-content { display: grid; gap: 12px; padding: 16px 18px 18px; }
    .dashboard-status-row { min-width: 0; }
    .dashboard-status-copy { display: flex; justify-content: space-between; gap: 12px; margin-bottom: 5px; color: var(--text-secondary); font-size: 12.5px; }
    .dashboard-status-copy span { overflow-wrap: anywhere; }
    .dashboard-status-copy strong { color: var(--navy); font-variant-numeric: tabular-nums; }
    .dashboard-status-track { height: 6px; overflow: hidden; border-radius: 999px; background: #f1f5f9; }
    .dashboard-status-track span { display: block; height: 100%; border-radius: inherit; background: var(--primary); }
    .dashboard-empty { margin: 0; color: var(--text-muted); font-size: 12.5px; }
    .dashboard-orders-panel { overflow: hidden; }

    /* ===========================
       MODULE STYLES: PACKAGE ORDERS, DETAIL, MASTER DATA, PO, STOCK, SHIPPING
       =========================== */
    .package-orders-page {
      --package-ink: #0f172a;
      --package-text: #334155;
      --package-muted: #64748b;
      --package-accent: #2563eb;
      --package-accent-hover: #1d4ed8;
      --package-navy: #1e3a8a;
      --package-line: #e2e8f0;
      --package-border-strong: #cbd5e1;
      --package-wash: #f8fafc;
    }

    .package-orders-page .app-content { padding: 20px 22px 24px; }
    .package-orders-page .page-header { align-items: flex-end; margin-bottom: 14px; gap: 10px; }
    .package-orders-page .page-title h1 { color: var(--package-ink); font-size: clamp(19px, 1.8vw, 23px); letter-spacing: -0.025em; margin-bottom: 4px; }
    .package-orders-page .page-title p { color: var(--package-muted); font-size: 12.5px; }

    .package-orders-page .package-table-panel {
      margin: 0;
      overflow: visible;
      border: 0;
      border-radius: 0;
      background: transparent;
      box-shadow: none;
    }

    .package-list-page .app-content { display: flex; flex-direction: column; min-height: calc(100vh - var(--header-h)); }
    .package-list-page .page-header { flex: 0 0 auto; }
    .package-list-page .package-table-panel {
      display: flex;
      flex: 1 0 auto;
      flex-direction: column;
      min-height: 280px;
      padding: 14px 16px 12px;
      border: 1px solid var(--package-line);
      border-radius: 10px;
      background: #ffffff;
      box-shadow: 0 1px 3px rgba(15, 23, 42, .03);
    }

    .package-orders-page .filter-bar { padding: 0 0 12px; gap: 9px; background: transparent; border-bottom: 1px solid var(--package-line); }
    .package-orders-page .filter-bar form { min-width: min(100%, 520px); flex-wrap: wrap; }
    .package-orders-page .package-search { width: min(100%, 360px) !important; flex: 1 1 260px; }
    .package-orders-page .filter-bar select.form-input-sm { padding: 8px 32px 8px 11px; }
    .package-orders-page .filter-bar > div { color: var(--package-muted) !important; font-size: 13px !important; white-space: nowrap; }

    .package-list-page .table-responsive { flex: 1 0 auto; min-height: 220px; }
    .package-orders-page .table-compact th { padding: 10px 11px; }
    .package-orders-page .table-compact td { padding: 11px; color: var(--package-text); }
    .package-orders-page .table-compact td:first-child { color: var(--package-ink); font-weight: 600; }
    .package-orders-page .table-compact tbody tr:last-child td { border-bottom: 0; }
    .package-list-page .table-compact { min-width: 1120px; }
    .package-source-page .table-compact { min-width: 1260px; }

    .package-list-page .table-compact tbody tr.order-row--status-unupdated > td { background: #fff1f2; }
    .package-list-page .table-compact tbody tr.order-row--status-unupdated > td:first-child { border-left: 4px solid #dc2626; }
    .package-list-page .order-status-attention {
      display: block;
      width: fit-content;
      margin-top: 5px;
      padding: 3px 7px;
      border-radius: 5px;
      background: #fee2e2;
      color: #b91c1c;
      font-size: 10px;
      font-weight: 700;
      line-height: 1.3;
    }

    .package-orders-page .package-product { display: inline-block; max-width: 220px; color: var(--package-navy); font-weight: 600; white-space: normal; }
    .package-orders-page .package-name { margin-top: 3px; color: var(--package-muted); font-size: 12px; white-space: normal; }
    .package-orders-page .package-empty-state { padding: 38px 20px !important; color: var(--package-muted) !important; text-align: center; white-space: normal !important; line-height: 1.6; }

    .order-shipping-cost { display: flex; justify-content: space-between; gap: 10px; white-space: nowrap; }
    .order-shipping-cost + .order-shipping-cost { margin-top: 3px; }
    .order-shipping-cost span { color: var(--package-muted); font-size: 11px; }
    .order-shipping-cost strong { color: var(--package-ink); font-size: 12px; font-weight: 600; }
    .order-list-actions { display: flex; flex-wrap: wrap; gap: 5px; min-width: 150px; }

    /* Lead Order Summary Modal Helpers */
    .package-orders-page .lead-order-summary { margin-bottom: 16px; padding: 14px; border: 1px solid var(--package-line); border-radius: 8px; background: #ffffff; }
    .package-orders-page .lead-order-summary h4 { margin-bottom: 11px; color: var(--package-ink); font-size: 13px; }
    .package-orders-page .lead-order-summary dl { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px 16px; }
    .package-orders-page .lead-order-summary dl > div { min-width: 0; }
    .package-orders-page .lead-order-summary dt { color: var(--package-muted); font-size: 11px; }
    .package-orders-page .lead-order-summary dd { overflow-wrap: anywhere; color: var(--package-ink); font-size: 12px; font-weight: 600; }
    .package-orders-page .lead-shipping-estimate { display: grid; gap: 6px; margin: 0 0 12px; }
    .package-orders-page .lead-shipping-estimate > label { color: var(--package-ink); font-size: 12px; font-weight: 600; }
    .package-orders-page .lead-shipping-estimate__input { display: flex; align-items: center; gap: 8px; }
    .package-orders-page .lead-shipping-estimate__input span { color: var(--package-muted); font-size: 13px; font-weight: 600; }
    .package-orders-page .lead-shipping-estimate__input input { flex: 1; min-width: 0; }
    .package-orders-page .lead-shipping-estimate small { color: var(--package-muted); font-size: 11px; }

    /* Pagination */
    .package-list-page .orders-pagination {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
      margin: 12px 0 4px;
      padding: 14px 2px 2px;
      border-top: 1px solid var(--package-line);
    }
    .orders-pagination__summary { display: grid; gap: 3px; color: var(--package-muted); font-size: 11.5px; }
    .orders-pagination__summary strong { color: var(--package-ink); font-size: 12px; font-weight: 600; }
    .orders-pagination__controls { display: flex; align-items: center; gap: 4px; }
    .orders-pagination__page,
    .orders-pagination__step {
      display: inline-flex;
      min-width: 34px;
      height: 34px;
      align-items: center;
      justify-content: center;
      gap: 7px;
      padding: 0 9px;
      border: 1px solid var(--package-border-strong);
      border-radius: 6px;
      background: #ffffff;
      color: var(--package-text);
      font-size: 12px;
      font-weight: 600;
      line-height: 1;
      text-decoration: none;
      font-variant-numeric: tabular-nums;
      transition: background-color .15s ease, border-color .15s ease, color .15s ease;
    }
    .orders-pagination__page:hover,
    .orders-pagination__step:hover { border-color: var(--package-accent); background: #eff6ff; color: var(--package-accent); }
    .orders-pagination__page.is-current { border-color: var(--package-accent); background: var(--package-accent); color: #ffffff; }
    .orders-pagination__step.is-disabled { border-color: transparent; background: transparent; color: #94a3b8; }
    .orders-pagination__ellipsis { min-width: 20px; color: var(--package-muted); text-align: center; }

    /* Master Data & Catalog */
    .master-data-page .app-content { padding: 20px clamp(16px, 2.4vw, 32px) 32px; }
    .master-data-page .master-catalog-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 278px), 1fr)); gap: 13px; }
    .master-data-page .master-table-wrap { width: 100%; margin-bottom: 14px; }
    .master-data-page .master-data-table { width: 100%; min-width: 650px; border-collapse: collapse; }
    .master-data-page .master-data-table th { white-space: nowrap; }
    .master-data-page .master-data-table td { vertical-align: middle; }
    .master-data-page .master-data-table td:first-child { color: var(--package-ink); font-weight: 600; }
    .master-data-page .master-data-table tr[hidden] { display: none !important; }
    .master-data-page .master-status-text { color: #b45309; font-size: 12px; }
    .master-data-page .master-status-text.is-active { color: #047857; }
    .master-data-page .master-catalog-toolbar { display: flex; align-items: center; gap: 12px; margin: 0 0 14px; }
    .master-data-page .master-catalog-search { display: flex; min-width: 220px; max-width: 420px; flex: 1; align-items: center; gap: 9px; padding: 0 11px; border: 1px solid var(--border-strong); border-radius: 6px; background: #ffffff; color: var(--text-muted); }
    .master-data-page .master-catalog-search:focus-within { border-color: var(--primary); box-shadow: 0 0 0 3px rgba(37, 99, 235, .12); }
    .master-data-page .master-catalog-search__label { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; }
    .master-data-page .master-catalog-search input { width: 100%; min-width: 0; min-height: 38px; border: 0; background: transparent; color: var(--text); font: inherit; font-size: 13px; }
    .master-data-page .master-catalog-search input:focus { outline: none; }
    .master-data-page .master-catalog-filter { display: flex; align-items: center; gap: 8px; color: var(--text-muted); font-size: 12px; }
    .master-data-page .master-catalog-filter select { min-width: 150px; min-height: 38px; }
    .master-data-page .master-catalog-count { flex: 0 0 auto; color: var(--text-muted); font-size: 12px; font-variant-numeric: tabular-nums; }
    .master-data-page .master-catalog-card[hidden] { display: none; }
    .master-data-page .master-filter-empty { margin: 0; padding: 16px; border: 1px solid var(--border); border-radius: 7px; background: #ffffff; color: var(--text-secondary); font-size: 12.5px; }
    .master-data-page .master-catalog-card { display: flex; min-width: 0; min-height: 176px; flex-direction: column; padding: 16px; border: 1px solid var(--border); border-radius: 8px; background: #ffffff; transition: border-color .15s ease, box-shadow .15s ease; }
    .master-data-page .master-catalog-card:hover { border-color: var(--border-strong); box-shadow: 0 4px 12px rgba(15, 23, 42, .05); }
    .master-data-page .master-catalog-card__top { display: flex; min-width: 0; align-items: center; justify-content: space-between; gap: 10px; }
    .master-data-page .master-catalog-card__code,
    .master-data-page .master-product-card__brand { overflow: hidden; color: var(--indigo); font-size: 11px; font-weight: 700; text-overflow: ellipsis; white-space: nowrap; }
    .master-data-page .master-catalog-card__code { padding: 4px 7px; border-radius: 4px; background: #eff6ff; color: #1d4ed8; font-variant-numeric: tabular-nums; }
    .master-data-page .master-catalog-card__status { flex: 0 0 auto; color: #b91c1c; font-size: 11px; font-weight: 600; }
    .master-data-page .master-catalog-card__status.is-active { color: #047857; }
    .master-data-page .master-catalog-card__main { min-width: 0; margin: 18px 0 16px; }
    .master-data-page .master-catalog-card__eyebrow { margin: 0 0 4px; color: var(--text-muted); font-size: 11px; }
    .master-data-page .master-catalog-card__main h2 { overflow-wrap: anywhere; color: var(--navy); font-size: 17px; font-weight: 700; letter-spacing: -0.015em; line-height: 1.3; }
    .master-data-page .master-catalog-card__actions { display: flex; justify-content: flex-end; margin-top: auto; padding-top: 11px; border-top: 1px solid #f1f5f9; }
    .master-data-page .master-product-card__size { margin-top: 10px; color: var(--text-muted); font-size: 11.5px; }
    .master-data-page .master-product-card__size strong { color: var(--navy); font-weight: 600; }
    .master-data-page .master-product-card__price { display: flex; align-items: baseline; justify-content: space-between; gap: 10px; margin-top: auto; padding: 11px 0; border-top: 1px solid #f1f5f9; }
    .master-data-page .master-product-card__price span { color: var(--text-muted); font-size: 11.5px; }
    .master-data-page .master-product-card__price strong { color: var(--navy); font-size: 16px; font-variant-numeric: tabular-nums; }
    .master-data-page .master-product-card .master-catalog-card__actions { margin-top: 0; }
    .master-data-page .master-size-card__dimensions { display: flex; flex-direction: column; gap: 3px; margin-top: auto; padding: 10px 0; border-top: 1px solid #f1f5f9; color: var(--text-muted); font-size: 11.5px; }
    .master-data-page .master-size-card__dimensions strong { color: var(--navy); font-size: 14px; font-variant-numeric: tabular-nums; }
    .master-data-page .master-size-card__default { align-self: flex-start; margin: 0 0 8px; padding: 3px 8px; border-radius: 4px; background: #ecfdf5; color: #047857; font-size: 11px; font-weight: 600; }
    .master-data-page .master-vendor-card__details { display: grid; gap: 9px; margin-top: auto; padding: 11px 0; border-top: 1px solid #f1f5f9; }
    .master-data-page .master-vendor-card__details > div { min-width: 0; }
    .master-data-page .master-vendor-card__details dt { color: var(--text-muted); font-size: 10.5px; }
    .master-data-page .master-vendor-card__details dd { overflow-wrap: anywhere; color: var(--navy); font-size: 12px; font-weight: 600; }
    .master-data-page .master-empty-state { padding: 36px 18px; border: 1px dashed var(--border-strong); border-radius: 8px; background: #ffffff; text-align: center; }
    .master-data-page .master-empty-state h2 { color: var(--navy); font-size: 15px; }
    .master-data-page .master-empty-state p { margin-top: 5px; color: var(--text-muted); font-size: 12.5px; }

    /* Package Builder & Brand Package Settings */
    .master-data-page .package-builder { padding: 18px 20px; }
    .master-data-page #pkgModal .modal-box { width: min(100% - 28px, 640px); max-width: 640px; }
    .master-data-page .modal-body > .package-builder__grid { margin-bottom: 0 !important; }
    .master-data-page .package-builder__grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
    .master-data-page .package-builder__field { display: grid; align-content: start; gap: 6px; min-width: 0; margin: 0; padding: 0; border: 0; }
    .master-data-page .package-builder__field[hidden],
    .stock-page #stockSizeField[hidden],
    .stock-page #stockCustomSizeField[hidden],
    .po-page .po-form-field[hidden] { display: none !important; }
    .master-data-page .package-builder__field--wide { grid-column: 1 / -1; }
    .master-data-page .package-builder__field > label,
    .master-data-page .package-builder__field > legend { color: var(--text-secondary); font-size: 12px; font-weight: 600; }
    .master-data-page .package-builder__field .form-input-sm { width: 100%; min-height: 40px !important; padding: 8px 10px; border: 1px solid var(--border-strong); border-radius: 6px; color: var(--navy); font: inherit; font-size: 13px; }
    .master-data-page .package-builder__size-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 9px; }
    .master-data-page .package-builder__hint { color: var(--text-muted); font-size: 11.5px; line-height: 1.45; }
    .master-data-page .package-builder__checks { display: flex; flex-wrap: wrap; gap: 8px; }
    .master-data-page .package-builder__check { display: inline-flex; min-height: 40px; align-items: center; gap: 8px; padding: 7px 10px; border: 1px solid var(--border-strong); border-radius: 6px; background: #ffffff; color: var(--text-secondary); font-size: 12px; cursor: pointer; }
    .master-data-page .package-builder__check:has(input:checked) { border-color: var(--primary); background: #eff6ff; color: var(--navy); }
    .master-data-page .package-builder__check input { width: 16px; height: 16px; accent-color: var(--primary); }
    .master-data-page .package-builder__preview { display: block; min-height: 42px; padding: 11px 12px; border-left: 3px solid var(--primary); background: #eff6ff; color: var(--navy); font-size: 12px; line-height: 1.5; overflow-wrap: anywhere; }

    /* Stock, PO, Shipping */
    .stock-page .stock-filter-form { display: flex; min-width: 0; flex: 1; flex-wrap: wrap; align-items: center; gap: 8px; }
    .stock-page .stock-filter-form input { flex: 1 1 210px; min-width: 170px; }
    .stock-page .stock-filter-form select { min-width: 150px; }
    .stock-page .stock-filter-form :is(input, select, button, a) { min-height: 38px; }
    .stock-page .stock-result-count { flex: 0 0 auto; color: var(--text-muted); font-size: 12px; }
    .stock-page .stock-summary-table { margin: 0 0 18px; border-bottom: 1px solid var(--border); }
    .stock-page .stock-summary-table table { min-width: 980px; }
    .stock-page .stock-summary-table caption { padding: 0 0 9px; color: var(--text-muted); font-size: 12px; text-align: left; }
    .stock-page .stock-summary-table td:nth-child(n+5) { text-align: center; font-variant-numeric: tabular-nums; }
    .stock-page .stock-empty { padding: 18px; color: var(--text-muted); text-align: center; }
    .stock-page .stock-cell-secondary { display: block; margin-top: 3px; color: var(--text-muted); font-size: 11px; }
    .stock-page .stock-schema-notice,
    .po-page .stock-schema-notice { margin-bottom: 12px; padding: 11px 13px; border: 1px solid #fde68a; border-left: 3px solid #d97706; border-radius: 6px; background: #fffbeb; color: #92400e; font-size: 12px; line-height: 1.5; }
    .stock-page #createModal .modal-box { width: min(100% - 28px, 520px); }
    .stock-page #createModal :is(input, select, textarea) { min-height: 40px; }
    .stock-page #stockVendorHint { display: block; margin-top: 5px; color: var(--text-muted); font-size: 11px; line-height: 1.4; }
    .stock-page .modal-body > div { min-width: 0; }

    .stock-tabs { display: flex; gap: 6px; margin: -6px 0 16px; border-bottom: 1px solid var(--border); }
    .stock-tab { display: inline-flex; align-items: center; min-height: 40px; padding: 0 14px; border-bottom: 2px solid transparent; color: var(--text-muted); font-size: 13px; font-weight: 600; text-decoration: none; transition: color .15s ease, background-color .15s ease; }
    .stock-tab:hover { color: var(--navy); background: #f1f5f9; }
    .stock-tab.is-active { border-bottom-color: var(--primary); color: var(--primary); }
    .stock-settings-section { margin: 0 0 16px; padding: 18px 20px 16px; border: 1px solid var(--border); border-radius: 8px; background: #ffffff; }
    .stock-settings-section:first-of-type { border-top: 3px solid var(--indigo); }
    .stock-settings-heading { display: flex; justify-content: space-between; align-items: center; gap: 16px; margin-bottom: 13px; }
    .stock-settings-heading h2 { margin: 0; color: var(--navy); font-size: 15px; line-height: 1.3; }
    .stock-settings-heading p { max-width: 680px; margin: 4px 0 0; color: var(--text-muted); font-size: 12px; line-height: 1.5; }
    .stock-settings-count { flex: 0 0 auto; padding-left: 12px; border-left: 1px solid var(--border); color: var(--text-muted); font-size: 12px; font-weight: 600; }
    .stock-settings-table-wrap { border-top: 1px solid var(--border); }
    .stock-settings-table { min-width: 560px; }
    .stock-settings-table th { color: var(--text-muted); font-size: 10.5px; font-weight: 700; }
    .stock-settings-table td { vertical-align: middle; }
    .stock-settings-table td strong { display: block; color: var(--navy); font-weight: 600; }
    .stock-settings-default { display: block; margin-top: 3px; color: var(--primary); font-size: 10.5px; font-weight: 600; }
    .stock-settings-empty { padding: 14px; border: 1px dashed var(--border-strong); border-radius: 6px; color: var(--text-muted); }
    .stock-settings-form { display: grid; gap: 12px; padding: 16px 20px; }
    .stock-settings-form > label:not(.stock-check), .stock-dimensions > label { display: grid; gap: 5px; color: var(--text-secondary); font-size: 12px; font-weight: 600; }
    .stock-settings-form .form-input-sm { width: 100%; min-height: 38px; }
    .stock-settings-form textarea { min-height: 64px; resize: vertical; }
    .brand-package-brand-select { display: flex; flex-wrap: wrap; align-items: end; gap: 8px; margin: 2px 0 15px; }
    .brand-package-brand-select label { display: grid; gap: 5px; min-width: min(100%, 300px); color: var(--text-secondary); font-size: 12px; font-weight: 600; }
    .brand-package-brand-select select { width: 100%; min-height: 38px; }
    .brand-package-fieldset { min-width: 0; margin: 0 0 14px; padding: 0; border: 0; }
    .brand-package-fieldset legend { margin-bottom: 9px; color: var(--navy); font-size: 12px; font-weight: 700; }
    .brand-package-options { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; }
    .brand-package-option { display: flex; min-width: 0; min-height: 42px; align-items: center; gap: 9px; padding: 8px 10px; border: 1px solid var(--border-strong); border-radius: 6px; background: #f8fafc; color: var(--text-secondary); font-size: 12px; line-height: 1.4; cursor: pointer; }
    .brand-package-option:has(input:checked) { border-color: var(--primary); background: #eff6ff; color: var(--navy); }
    .brand-package-option input { width: 17px; height: 17px; flex: 0 0 auto; accent-color: var(--primary); }
    .brand-package-form > .btn { min-height: 38px; }
    .stock-dimensions { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; }
    .stock-check { display: flex; align-items: center; gap: 8px; min-height: 38px; color: var(--text-secondary); font-size: 12px; }
    .stock-check input { width: 16px; height: 16px; accent-color: var(--primary); }

    .po-page .po-page-header { padding-bottom: 14px; border-bottom: 1px solid var(--border); }
    .po-page .po-page-header .btn { min-height: 40px; padding-inline: 15px; }
    .po-page .po-approval-note { display: flex; align-items: flex-start; gap: 12px; margin: 16px 0; padding: 13px 16px; border: 1px solid #bfdbfe; border-left: 3px solid var(--primary); border-radius: 8px; background: #eff6ff; color: #1e3a8a; }
    .po-page .po-approval-note__icon { display: grid; place-items: center; width: 30px; height: 30px; flex: 0 0 30px; border-radius: 50%; background: #dbeafe; color: #1d4ed8; }
    .po-page .po-approval-note strong { display: block; font-size: 12.5px; }
    .po-page .po-approval-note p { margin: 3px 0 0; color: var(--text-secondary); font-size: 11.5px; line-height: 1.5; }
    .po-page .po-list-panel { padding: 16px 18px 8px; border: 1px solid var(--border); border-radius: 10px; background: #ffffff; box-shadow: 0 1px 3px rgba(15, 23, 42, .03); }
    .po-page .po-filter-bar { align-items: center; }
    .po-page .po-filter-bar form { display: flex; flex: 1 1 auto; align-items: center; gap: 8px; }
    .po-page .po-filter-bar .package-search { width: min(100%, 380px) !important; flex: 1 1 260px; }
    .po-page .po-result-count { color: var(--text-muted); font-size: 12px; font-weight: 600; white-space: nowrap; }
    .po-page .table-compact { min-width: 1050px; }
    .po-page .table-compact th { white-space: nowrap; }
    .po-page .po-secondary { display: block; margin-top: 3px; color: var(--text-muted); font-size: 11px; line-height: 1.4; }
    .po-page .po-description { max-width: 320px; color: var(--text-secondary); font-size: 12px; line-height: 1.5; overflow-wrap: anywhere; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; }
    .po-page .po-empty-state { padding: 30px 18px !important; color: var(--text-muted) !important; text-align: center; white-space: normal !important; }
    .po-page .po-modal-box { width: min(100% - 28px, 720px); max-width: 720px; }
    .po-page .po-modal-box .modal-header { align-items: flex-start; }
    .po-page .po-modal-box .modal-header h3 { color: var(--navy); font-size: 16px; }
    .po-page .po-modal-box .modal-header p { margin: 4px 0 0; color: var(--text-muted); font-size: 11.5px; line-height: 1.45; }
    .po-page .po-modal-body { display: grid; gap: 15px; padding: 17px 20px; }
    .po-page .po-form-section { padding: 0 0 14px; border-bottom: 1px solid var(--border); }
    .po-page .po-form-section h4 { margin: 0 0 11px; color: var(--navy); font-size: 12.5px; font-weight: 700; }
    .po-page .po-form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
    .po-page .po-form-field { display: grid; align-content: start; gap: 6px; min-width: 0; }
    .po-page .po-form-field--wide { grid-column: 1 / -1; }
    .po-page .po-form-field label { color: var(--text-secondary); font-size: 11.5px; font-weight: 600; }
    .po-page .po-form-field .form-input-sm { width: 100%; min-height: 38px; border-color: var(--border-strong); border-radius: 6px; padding: 7px 10px; font-size: 12.5px; }
    .po-page .po-notes-field textarea { min-height: 84px; resize: vertical; }
    .po-page .po-auto-approval-copy { margin: 0; padding: 10px 12px; border-left: 3px solid var(--primary); background: #eff6ff; color: #1e3a8a; font-size: 11.5px; line-height: 1.5; }
    .po-page .po-modal-box .modal-footer { gap: 8px; padding: 11px 20px; }

    .shipping-page .table-compact { min-width: 1450px; }
    .shipping-page .app-content { display: flex; flex-direction: column; min-height: calc(100vh - var(--header-h)); }
    .shipping-page .app-content > .panel { display: flex; flex: 1 0 auto; flex-direction: column; min-height: 0; }
    .shipping-page .app-content > .panel > .table-responsive { flex: 1 0 auto; min-height: 220px; }
    .shipping-page #shipModal .modal-box { width: min(100% - 28px, 640px); }
    .shipping-page .sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; }
    .shipping-status-form { display: flex; align-items: center; gap: 5px; margin-bottom: 6px; }
    .shipping-status-form select { min-width: 112px; min-height: 34px; }
    .shipping-page td:last-child { min-width: 180px; }
    .shipping-page td:last-child > .btn { margin: 2px 3px 2px 0; }

    /* ===========================
       RESPONSIVE BREAKPOINTS
       =========================== */
    @media (max-width: 1180px) {
      :root { --sidebar-w: 224px; }
      .app-content { padding-inline: 20px; }
      .dashboard-page .kpi-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }

    @media (max-width: 1100px) {
      .package-list-page .table-responsive { overflow: visible; min-height: 0; }
      .package-list-page .table-compact,
      .package-list-page .table-compact tbody { display: block; width: 100%; min-width: 0; }
      .package-list-page .table-compact thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; }
      .package-list-page .table-compact tbody tr { display: block; margin: 0 0 10px; padding: 6px 12px; border: 1px solid var(--border); border-radius: 8px; background: #ffffff; }
      .package-list-page .table-compact tbody tr:last-child { margin-bottom: 0; }
      .package-list-page .table-compact tbody td { display: grid; grid-template-columns: minmax(98px, .7fr) minmax(0, 1.3fr); gap: 10px; width: 100%; min-width: 0; padding: 8px 0; border-bottom: 1px solid #f1f5f9; text-align: left; overflow-wrap: anywhere; }
      .package-list-page .table-compact tbody td::before { content: attr(data-label); color: var(--text-muted); font-size: 10.5px; font-weight: 700; text-transform: uppercase; }
      .package-list-page .table-compact tbody td:last-child { border-bottom: 0; }
      .package-list-page .table-compact tbody td.package-empty-state { display: block; padding: 22px 10px !important; text-align: center; }
      .package-list-page .table-compact tbody td.package-empty-state::before { content: none; }
      .package-list-page .order-list-actions { min-width: 0; }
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
      .mobile-toggle {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        min-width: 72px;
        min-height: 40px;
        padding: 0 10px;
        font: 600 12.5px/1 'DM Sans', sans-serif;
      }
      .app-content { padding: 20px 18px 30px; }
    }

    @media (max-width: 720px) {
      .dashboard-breakdown-grid { grid-template-columns: minmax(0, 1fr); gap: 12px; }
    }

    @media (max-width: 680px) {
      :root { --header-h: 58px; }
      .app-header { min-height: var(--header-h); padding-inline: 14px; }
      .app-breadcrumb { display: none; }
      .header-right { gap: 6px; }
      .user-info { display: none; }
      .user-pill { padding: 3px; border: 0; background: transparent; }
      .quick-search-btn span, .quick-search-btn kbd { display: none; }
      .quick-search-btn { min-width: 38px; justify-content: center; padding-inline: 9px; }
      .app-content { padding: 16px 14px 26px; }
      .page-header { align-items: flex-start; flex-direction: column; gap: 12px; margin-bottom: 16px; }
      .page-header > div:last-child { display: flex; flex-wrap: wrap; gap: 8px; width: 100%; }
      .page-header > div:last-child .btn { flex: 1 1 145px; justify-content: center; }
      .kpi-grid, .dashboard-page .kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
      .kpi-card { min-height: 100px; padding: 13px; }
      .kpi-metric .kpi-value { font-size: 23px; }
      .kpi-icon { width: 34px; height: 34px; font-size: 14px; }
      .panel-header { padding-inline: 13px; }
      .filter-bar { align-items: stretch; }
      .filter-bar > * { max-width: 100%; }

      .package-list-page .orders-pagination { align-items: stretch; flex-direction: column; gap: 10px; }
      .orders-pagination__summary { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 4px 8px; }
      .orders-pagination__controls { flex-wrap: wrap; justify-content: center; gap: 5px; }
      .orders-pagination__page, .orders-pagination__step { min-width: 40px; height: 40px; }
      .master-data-page .master-catalog-toolbar { align-items: stretch; flex-wrap: wrap; }
      .master-data-page .master-catalog-search { max-width: none; min-width: 0; flex-basis: 100%; }
      .master-data-page .master-catalog-filter { flex: 1; justify-content: space-between; }
      .master-data-page .master-catalog-filter select { flex: 1; min-width: 0; }
      .master-data-page .master-catalog-grid { grid-template-columns: minmax(0, 1fr); }
      .master-data-page .master-catalog-card { min-height: 0; }
      .stock-page .filter-bar { align-items: stretch; flex-direction: column; }
      .stock-page .stock-filter-form { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
      .stock-page .stock-filter-form input { grid-column: 1 / -1; min-width: 0; }
      .stock-page .stock-dimensions { grid-template-columns: minmax(0, 1fr); }
      .brand-package-options { grid-template-columns: minmax(0, 1fr); }
      .po-page .po-filter-bar { align-items: stretch; flex-direction: column; }
      .po-page .po-filter-bar form { display: grid; grid-template-columns: minmax(0, 1fr) auto; }
      .po-page .po-filter-bar .package-search { grid-column: 1 / -1; width: 100% !important; }
      .po-page .po-form-grid { grid-template-columns: minmax(0, 1fr); }
      .po-page .po-form-field--wide { grid-column: auto; }
      .shipping-page .filter-bar form { grid-template-columns: minmax(0, 1fr) auto; }
    }

    @media (max-width: 390px) {
      .kpi-grid, .dashboard-page .kpi-grid { grid-template-columns: minmax(0, 1fr); }
      .app-content { padding-inline: 12px; }
      .orders-pagination__step span { display: none; }
    }

    @media (prefers-reduced-motion: reduce) {
      html { scroll-behavior: auto; }
      *, *::before, *::after { animation-duration: .01ms !important; animation-iteration-count: 1 !important; transition-duration: .01ms !important; }
    }
  </style>
</head>
<body class="<?= Response::e($pageClass) ?>">

<div class="app-layout">
  <!-- SIDEBAR 6 KATEGORI -->
  <aside class="app-sidebar" id="sidebar">
    <div class="brand-box">
      <div class="brand-icon"><i class="fa-solid fa-layer-group"></i></div>
      <div class="brand-text">
        <h2>ERP MNA</h2>
        <span>Operations Hub</span>
      </div>
    </div>

    <nav class="sidebar-menu">
      <?php if (Gate::allows('dashboard.view')): ?>
        <div class="menu-group-title">Dashboard</div>
        <a href="dashboard.php" class="menu-item <?= $activeMenu === 'dashboard' ? 'active' : '' ?>">
          <i class="fa-solid fa-chart-pie"></i> <span>Dashboard</span>
        </a>
      <?php endif; ?>

      <?php if (Gate::allowsAny(['leads.view', 'orders.view', 'materials.view', 'stock.view'])): ?>
        <div class="menu-group-title">Transaksi</div>
        <?php if (Gate::allows('leads.view')): ?>
          <a href="leads.php" class="menu-item <?= $activeMenu === 'leads' ? 'active' : '' ?>">
            <i class="fa-solid fa-users-viewfinder"></i> <span>Sumber Order Paket</span>
          </a>
        <?php endif; ?>
        <?php if (Gate::allows('orders.view')): ?>
          <a href="orders.php" class="menu-item <?= $activeMenu === 'orders' ? 'active' : '' ?>">
            <i class="fa-solid fa-cart-flatbed"></i> <span>Pemesanan Paket</span>
          </a>
        <?php endif; ?>
        <?php if (Gate::allowsAny(['orders.view', 'shipping.view'])): ?>
          <a href="order-deliveries.php" class="menu-item <?= $activeMenu === 'order_deliveries' ? 'active' : '' ?>">
            <i class="fa-solid fa-truck-fast"></i> <span>Status Pengiriman</span>
          </a>
        <?php endif; ?>
        <?php if (Gate::allows('stock.view')): ?>
          <a href="stock.php" class="menu-item <?= $activeMenu === 'stock' ? 'active' : '' ?>">
            <i class="fa-solid fa-boxes-stacked"></i> <span>Stok Kontainer</span>
          </a>
        <?php endif; ?>
      <?php endif; ?>

      <?php if (Gate::allows('material_purchases.view')): ?>
        <div class="menu-group-title">Pembelian</div>
        <a href="material-purchase-dashboard.php" class="menu-item <?= $activeMenu === 'material_purchase_dashboard' ? 'active' : '' ?>">
          <i class="fa-solid fa-chart-line"></i> <span>Dashboard Pembelian</span>
        </a>
        <a href="material-purchases.php" class="menu-item <?= $activeMenu === 'material_purchases' ? 'active' : '' ?>">
          <i class="fa-solid fa-basket-shopping"></i> <span>Daftar Pembelian</span>
        </a>
        <a href="material-purchase-settings.php" class="menu-item <?= $activeMenu === 'material_purchase_settings' ? 'active' : '' ?>">
          <i class="fa-solid fa-truck-field"></i> <span>Vendor Pembelian</span>
        </a>
      <?php endif; ?>

      <?php if (Gate::allows('material_transactions.view')): ?>
        <div class="menu-group-title">Bahan Baku</div>
        <a href="material-dashboard.php" class="menu-item <?= $activeMenu === 'material_dashboard' ? 'active' : '' ?>">
          <i class="fa-solid fa-chart-column"></i> <span>Dashboard Bahan Baku</span>
        </a>
        <a href="material-transactions.php" class="menu-item <?= $activeMenu === 'material_transactions' ? 'active' : '' ?>">
          <i class="fa-solid fa-box-open"></i> <span>Transaksi Bahan Baku</span>
        </a>
        <a href="material-process.php" class="menu-item <?= $activeMenu === 'material_process' ? 'active' : '' ?>">
          <i class="fa-solid fa-list-check"></i> <span>Transaksi Dalam Proses</span>
        </a>
        <a href="material-shipping.php" class="menu-item <?= $activeMenu === 'material_shipping' ? 'active' : '' ?>">
          <i class="fa-solid fa-truck-fast"></i> <span>Pengiriman Bahan Baku</span>
        </a>
        <a href="material-shipping-difference.php" class="menu-item <?= $activeMenu === 'material_shipping_difference' ? 'active' : '' ?>">
          <i class="fa-solid fa-scale-unbalanced-flip"></i> <span>Selisih Ongkir per Pembeli</span>
        </a>
      <?php endif; ?>

      <?php if (Gate::allows('shipping.manage')): ?>
        <div class="menu-group-title">Workflow</div>
        <a href="shipping-feedback-admin.php" class="menu-item <?= $activeMenu === 'shipping_feedback' ? 'active' : '' ?>">
          <i class="fa-solid fa-comment-dots"></i> <span>Feedback Pengiriman</span>
        </a>
      <?php endif; ?>

      <?php if (Gate::allows('reports.view')): ?>
        <div class="menu-group-title">Reporting</div>
        <a href="reports.php" class="menu-item <?= $activeMenu === 'reports' ? 'active' : '' ?>">
          <i class="fa-solid fa-file-waveform"></i> <span>Laporan & Audit</span>
        </a>
      <?php endif; ?>

      <?php if (Gate::allowsAny(['users.manage', 'developer.setup'])): ?>
        <div class="menu-group-title">Configuration</div>
        <?php if (Gate::allows('users.manage')): ?>
          <a href="users.php" class="menu-item <?= $activeMenu === 'users' ? 'active' : '' ?>">
            <i class="fa-solid fa-user-gear"></i> <span>User & Role</span>
          </a>
        <?php endif; ?>
        <?php if (Gate::allows('developer.setup')): ?>
          <a href="developer.php" class="menu-item <?= $activeMenu === 'developer' ? 'active' : '' ?>">
            <i class="fa-solid fa-code"></i> <span>Developer Setup</span>
          </a>
        <?php endif; ?>
      <?php endif; ?>
    </nav>

    <div class="sidebar-logout">
      <form method="post" action="/logout.php" style="margin:0;">
        <?= Csrf::field() ?>
        <button type="submit" class="menu-item" aria-label="Keluar dari ERP MNA">
          <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i> <span>Logout</span>
        </button>
      </form>
    </div>
  </aside>
  <button type="button" class="sidebar-scrim" id="sidebarScrim" aria-label="Tutup menu" hidden></button>

  <!-- MAIN AREA -->
  <div class="app-main">
    <header class="app-header">
      <div class="header-left">
        <button class="mobile-toggle" id="mobileToggle" aria-label="Menu" aria-controls="sidebar" aria-expanded="false">
          <i class="fa-solid fa-bars" aria-hidden="true"></i><span>Menu</span>
        </button>
        <nav class="app-breadcrumb" aria-label="Breadcrumb">
          <span>ERP MNA</span><i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
          <strong><?= Response::e($pageTitle ?? 'Dashboard') ?></strong>
        </nav>
      </div>

      <div class="header-right">
        <button class="quick-search-btn" id="openSearchBtn" aria-label="Cari Lead, Pesanan, Kontainer">
          <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
          <span>Cari Lead, Pesanan, Kontainer...</span>
          <kbd>Ctrl K</kbd>
        </button>
        <div class="user-pill">
          <div class="user-avatar"><?= strtoupper(substr($user['name'] ?? 'U', 0, 1)) ?></div>
          <div class="user-info">
            <div class="name"><?= Response::e($user['name']) ?></div>
            <div class="role"><?= Response::e($user['role_name'] ?? 'User') ?></div>
          </div>
        </div>

        <form method="POST" action="logout.php" style="margin:0;">
          <?= Csrf::field() ?>
          <button type="submit" class="btn-logout" title="Keluar / Logout">
            <i class="fa-solid fa-arrow-right-from-bracket"></i>
          </button>
        </form>
      </div>
    </header>

    <main class="app-content">
      <!-- Flash Alert -->
      <?php foreach ($flashes as $f): ?>
        <div class="flash-alert <?= $f['type'] === 'success' ? 'flash-alert--success' : 'flash-alert--danger' ?>" role="alert">
          <i class="fa-solid <?= $f['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
          <span><?= htmlspecialchars($f['message'], ENT_QUOTES, 'UTF-8') ?></span>
        </div>
      <?php endforeach; ?>

      <!-- Dynamic Content Page -->
      <?= $content ?>
    </main>
  </div>
</div>

<!-- Modal Quick Search (/, Ctrl+K) -->
<div class="modal-overlay" id="searchModal">
  <div class="modal-box">
    <div class="modal-header">
      <div style="display:flex; align-items:center; gap:8px;">
        <i class="fa-solid fa-magnifying-glass" style="color:var(--primary);"></i>
        <h3>Pencarian Cepat ERP</h3>
      </div>
      <button class="modal-close" onclick="closeSearchModal()"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <div class="modal-body">
      <input type="text" id="quickSearchInput" class="form-input-sm" style="width:100%; padding:10px; font-size:13px;" placeholder="Ketik nomor order, nama mitra, atau kode kontainer...">
      <div id="quickSearchResults" role="status" aria-live="polite" style="margin-top:12px; max-height:260px; overflow-y:auto; font-size:12.5px;">
        <div style="color:var(--text-muted); text-align:center; padding:20px;">Tekan <kbd>Esc</kbd> untuk menutup.</div>
      </div>
    </div>
  </div>
</div>

<script>
  // Mobile Sidebar Toggle
  const sidebar = document.getElementById('sidebar');
  const toggleBtn = document.getElementById('mobileToggle');
  const sidebarScrim = document.getElementById('sidebarScrim');
  function closeSidebar() {
    sidebar?.classList.remove('show');
    toggleBtn?.setAttribute('aria-expanded', 'false');
    if (sidebarScrim) sidebarScrim.hidden = true;
  }
  if (toggleBtn && sidebar) {
    toggleBtn.addEventListener('click', () => {
      const isOpen = sidebar.classList.toggle('show');
      toggleBtn.setAttribute('aria-expanded', String(isOpen));
      if (sidebarScrim) sidebarScrim.hidden = !isOpen;
    });
  }
  sidebarScrim?.addEventListener('click', closeSidebar);

  // Quick Search Shortcut Modal
  const searchModal = document.getElementById('searchModal');
  const searchInput = document.getElementById('quickSearchInput');
  const searchResults = document.getElementById('quickSearchResults');
  let searchTimer;
  function openSearchModal() {
    searchModal.classList.add('open');
    setTimeout(() => searchInput.focus(), 50);
  }
  function closeSearchModal() { searchModal.classList.remove('open'); }

  document.getElementById('openSearchBtn')?.addEventListener('click', openSearchModal);

  searchInput?.addEventListener('input', () => {
    clearTimeout(searchTimer);
    const query = searchInput.value.trim();
    if (query.length < 2) {
      searchResults.textContent = 'Ketik minimal 2 karakter untuk mencari.';
      return;
    }
    searchResults.textContent = 'Mencari…';
    searchTimer = setTimeout(async () => {
      try {
        const response = await fetch('api/search.php?q=' + encodeURIComponent(query), { headers: { Accept: 'application/json' } });
        const payload = await response.json();
        searchResults.replaceChildren();
        if (!response.ok || !payload.ok) throw new Error(payload.message || 'Pencarian gagal.');
        if (!payload.results.length) {
          searchResults.textContent = 'Tidak ada hasil yang cocok.';
          return;
        }
        payload.results.forEach((item) => {
          const link = document.createElement('a');
          link.href = item.url;
          link.style.cssText = 'display:block;padding:10px 12px;border-bottom:1px solid #e2e8f0;color:inherit;text-decoration:none;';
          const title = document.createElement('strong');
          title.textContent = item.label;
          const detail = document.createElement('div');
          detail.textContent = item.type + ' · ' + item.detail;
          detail.style.cssText = 'color:var(--text-muted);font-size:11px;margin-top:2px;';
          link.append(title, detail);
          searchResults.append(link);
        });
      } catch (error) {
        searchResults.textContent = error.message || 'Pencarian gagal.';
      }
    }, 220);
  });

  window.addEventListener('keydown', (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
      e.preventDefault();
      openSearchModal();
    } else if (e.key === '/' && document.activeElement.tagName !== 'INPUT' && document.activeElement.tagName !== 'TEXTAREA') {
      e.preventDefault();
      openSearchModal();
    } else if (e.key === 'Escape') {
      closeSearchModal();
      closeSidebar();
    }
  });

  function showToast(title, msg) {
    const toast = document.createElement('div');
    toast.style.cssText = "position:fixed; bottom:20px; right:20px; background:#0f172a; color:#fff; padding:12px 18px; border-radius:8px; border-left:3px solid #2563eb; box-shadow:0 8px 22px rgba(15,23,42,0.22); z-index:9999; font-size:12.5px;";
    const heading = document.createElement('strong');
    heading.textContent = title;
    const message = document.createElement('div');
    message.textContent = msg;
    message.style.cssText = 'font-size:11.5px;opacity:0.9;margin-top:2px;';
    toast.append(heading, message);
    document.body.appendChild(toast);
    setTimeout(() => toast.remove(), 4000);
  }
</script>
<script>
  (() => {
    const formatMoneyInput = (input) => {
      const caret = input.selectionStart ?? input.value.length;
      const digitCountBeforeCaret = input.value.slice(0, caret).replace(/\D/g, '').length;
      const digits = input.value.replace(/\D/g, '');
      input.value = digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
      let nextCaret = 0;
      let countedDigits = 0;
      while (nextCaret < input.value.length && countedDigits < digitCountBeforeCaret) {
        if (/\d/.test(input.value[nextCaret])) countedDigits++;
        nextCaret++;
      }
      input.setSelectionRange(nextCaret, nextCaret);
    };

    document.querySelectorAll('[data-money-input]').forEach(formatMoneyInput);
    document.addEventListener('input', (event) => {
      if (event.target instanceof HTMLInputElement && event.target.matches('[data-money-input]')) {
        formatMoneyInput(event.target);
      }
    });
  })();
</script>
</body>
</html>
