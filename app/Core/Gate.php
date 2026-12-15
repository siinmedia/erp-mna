<?php

declare(strict_types=1);

namespace App\Core;

class Gate
{
    /** Developer role bypasses individual permissions for system-wide access. */
    public static function allows(string $permission): bool
    {
        if (!Auth::check()) {
            return false;
        }

        if (Auth::roleSlug() === 'developer') {
            return true;
        }

        return Auth::hasPermission($permission);
    }

    public static function allowsAny(array $permissions): bool
    {
        if (!Auth::check()) {
            return false;
        }

        if (Auth::roleSlug() === 'developer') {
            return true;
        }

        foreach ($permissions as $permission) {
            if (Auth::hasPermission((string) $permission)) {
                return true;
            }
        }

        return false;
    }

    public static function authorize(string $permission, string $message = ''): void
    {
        Auth::requireAuth();

        if (!self::allows($permission)) {
            Response::abort(403, $message !== '' ? $message : 'Anda tidak memiliki hak akses (' . $permission . ').');
        }
    }

    public static function authorizeAny(array $permissions, string $message = ''): void
    {
        Auth::requireAuth();

        if (!self::allowsAny($permissions)) {
            Response::abort(403, $message !== '' ? $message : 'Anda tidak memiliki hak akses untuk modul ini.');
        }
    }
}
