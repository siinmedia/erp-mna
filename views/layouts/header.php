<?php

declare(strict_types=1);

$pageTitle = (string) ($pageTitle ?? 'ERP MNA');
$currentUser = $currentUser ?? (class_exists('App\\Core\\Auth') ? App\Core\Auth::user() : null);

$userName = '';
$userRole = '';
$userInitials = 'U';

if (is_array($currentUser)) {
    $userName = trim((string) ($currentUser['name'] ?? $currentUser['email'] ?? 'User'));
    $userRole = trim((string) ($currentUser['role_label'] ?? $currentUser['role_name'] ?? $currentUser['role'] ?? ''));

    $parts = preg_split('/\s+/', $userName) ?: [];
    if (count($parts) >= 2) {
        $first = function_exists('mb_substr') ? mb_substr($parts[0], 0, 1, 'UTF-8') : substr($parts[0], 0, 1);
        $second = function_exists('mb_substr') ? mb_substr($parts[1], 0, 1, 'UTF-8') : substr($parts[1], 0, 1);
        $userInitials = strtoupper($first . $second);
    } elseif ($userName !== '') {
        $userInitials = strtoupper(function_exists('mb_substr') ? mb_substr($userName, 0, 2, 'UTF-8') : substr($userName, 0, 2));
    }
}

$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
?>

<style>
    .app-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        min-height: 64px;
        padding: 12px 28px;
        background-color: #ffffff;
        border-bottom: 1px solid #e2e8f0;
        box-sizing: border-box;
        font-family: inherit;
    }

    .app-header__title {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }

    .app-header .sidebar-toggle {
        width: 36px;
        height: 36px;
        padding: 0;
        border-radius: 6px;
        border: 1px solid #cbd5e1;
        background-color: #ffffff;
        color: #0f172a;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        flex-shrink: 0;
        transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
    }

    .app-header .sidebar-toggle:hover {
        background-color: #f8fafc;
        border-color: #0f172a;
    }

    .app-header__heading {
        display: flex;
        flex-direction: column;
        min-width: 0;
    }

    .app-header__title h1 {
        margin: 0;
        font-size: 16.5px;
        font-weight: 700;
        letter-spacing: -0.01em;
        color: #0f172a;
        line-height: 1.3;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .app-header__user {
        display: flex;
        align-items: center;
        gap: 14px;
        flex-shrink: 0;
    }

    .app-header__profile {
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .app-header__avatar {
        width: 34px;
        height: 34px;
        border-radius: 6px;
        background: #0f172a;
        color: #ffffff;
        font-size: 12px;
        font-weight: 700;
        letter-spacing: 0.03em;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .app-header__user-meta {
        display: flex;
        flex-direction: column;
        line-height: 1.25;
        text-align: left;
    }

    .app-header__user-name {
        font-size: 13.5px;
        font-weight: 600;
        color: #0f172a;
        max-width: 180px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .app-header__user-role {
        font-size: 11px;
        font-weight: 500;
        color: #64748b;
        text-transform: capitalize;
    }

    .app-header__divider {
        width: 1px;
        height: 24px;
        background-color: #e2e8f0;
    }

    .app-header__logout-form {
        margin: 0;
    }

    .app-header .button--ghost {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        height: 34px;
        padding: 0 12px;
        border-radius: 6px;
        border: 1px solid #cbd5e1;
        background-color: #ffffff;
        color: #334155;
        font-size: 13px;
        font-weight: 600;
        font-family: inherit;
        cursor: pointer;
        transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
    }

    .app-header .button--ghost:hover {
        background-color: #fef2f2;
        border-color: #fecaca;
        color: #dc2626;
    }

    .app-header .button--ghost:focus-visible,
    .app-header .sidebar-toggle:focus-visible {
        outline: 2px solid #1d4ed8;
        outline-offset: 2px;
    }

    @media (max-width: 640px) {
        .app-header {
            padding: 12px 16px;
        }

        .app-header__user-meta,
        .app-header__divider {
            display: none;
        }

        .app-header .button--ghost span {
            display: none;
        }

        .app-header .button--ghost {
            padding: 0 10px;
        }
    }
</style>

<header class="app-header">
    <div class="app-header__title">
        <button type="button" class="sidebar-toggle" aria-label="Buka menu" data-sidebar-toggle>
            <i class="fa-solid fa-bars" aria-hidden="true"></i>
        </button>
        <div class="app-header__heading">
            <h1><?= $escape($pageTitle) ?></h1>
        </div>
    </div>

    <div class="app-header__user">
        <?php if (is_array($currentUser)): ?>
            <div class="app-header__profile">
                <span class="app-header__avatar" aria-hidden="true"><?= $escape($userInitials) ?></span>
                <div class="app-header__user-meta">
                    <span class="app-header__user-name"><?= $escape($userName) ?></span>
                    <?php if ($userRole !== ''): ?>
                        <span class="app-header__user-role"><?= $escape($userRole) ?></span>
                    <?php endif; ?>
                </div>
            </div>
            <span class="app-header__divider" aria-hidden="true"></span>
        <?php endif; ?>

        <form method="post" action="/logout.php" class="app-header__logout-form">
            <?php require BASE_PATH . '/views/partials/csrf.php'; ?>
            <button type="submit" class="button button--ghost" title="Keluar dari sistem">
                <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>
                <span>Keluar</span>
            </button>
        </form>
    </div>
</header>