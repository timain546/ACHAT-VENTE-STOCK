<?php

use Config\Database;

if (! function_exists('money_fr')) {
    /**
     * Formate un montant en Ariary (ou autre devise) au format français.
     */
    function money_fr($value, string $currency = 'Ar'): string
    {
        $value = (float) ($value ?? 0);
        $formatted = number_format($value, 2, ',', ' ');

        return $formatted . ' ' . $currency;
    }
}

if (! function_exists('qty_fr')) {
    /**
     * Formate une quantité sans zéros inutiles.
     */
    function qty_fr($value): string
    {
        $value = (float) ($value ?? 0);
        $formatted = number_format($value, 3, ',', ' ');
        $formatted = rtrim(rtrim($formatted, '0'), ',');

        return $formatted === '' ? '0' : $formatted;
    }
}

if (! function_exists('date_fr')) {
    function date_fr($date, bool $withTime = false): string
    {
        if (empty($date)) {
            return '—';
        }

        try {
            $dt = new DateTimeImmutable((string) $date);
        } catch (Exception $e) {
            return (string) $date;
        }

        return $dt->format($withTime ? 'd/m/Y H:i' : 'd/m/Y');
    }
}

if (! function_exists('app_setting')) {
    function app_setting(string $key, $default = null)
    {
        static $cache = [];

        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        try {
            $row = Database::connect()->table('app_setting')
                ->where('setting_key', $key)
                ->get()
                ->getRowArray();
            $cache[$key] = $row ? $row['setting_value'] : $default;
        } catch (Throwable $e) {
            $cache[$key] = $default;
        }

        return $cache[$key];
    }
}

if (! function_exists('app_setting_bool')) {
    function app_setting_bool(string $key, bool $default = false): bool
    {
        $value = app_setting($key, $default ? 'true' : 'false');

        return in_array(strtolower((string) $value), ['1', 'true', 'oui', 'yes', 'on'], true);
    }
}

if (! function_exists('app_setting_int')) {
    function app_setting_int(string $key, int $default = 0): int
    {
        return (int) app_setting($key, (string) $default);
    }
}

if (! function_exists('current_user')) {
    function current_user(): array
    {
        return [
            'id'        => session()->get('user_id'),
            'username'  => session()->get('username'),
            'full_name' => session()->get('full_name'),
            'roles'     => session()->get('roles') ?? [],
        ];
    }
}

if (! function_exists('has_role')) {
    function has_role(string ...$roles): bool
    {
        $mine = session()->get('roles') ?? [];
        if (in_array('ADMIN', $mine, true)) {
            return true;
        }

        return array_intersect($roles, $mine) !== [];
    }
}

if (! function_exists('status_badge')) {
    function status_badge(?string $status): string
    {
        $map = [
            'BROUILLON'          => 'secondary',
            'SOUMIS'             => 'info',
            'APPROUVE'           => 'success',
            'REJETE'             => 'danger',
            'COMMANDE'           => 'primary',
            'ANNULE'             => 'dark',
            'ANNULEE'            => 'dark',
            'CLOTURE'            => 'success',
            'NON_RECU'           => 'secondary',
            'PARTIEL'            => 'warning',
            'TOTAL'              => 'success',
            'VALIDEE'            => 'success',
            'BLOQUEE'            => 'danger',
            'A_PAYER'            => 'warning',
            'PARTIELLEMENT_PAYEE' => 'info',
            'SOLDEE'             => 'success',
            'OK'                 => 'success',
            'ECHEC'              => 'danger',
            'INSUFFISANT'        => 'danger',
            'EN_ATTENTE'         => 'warning',
            'IMPUTEE'            => 'success',
        ];
        $class = $map[strtoupper((string) $status)] ?? 'secondary';

        return '<span class="badge text-bg-' . $class . '">' . esc((string) $status) . '</span>';
    }
}

if (! function_exists('approval_role_for_level')) {
    function approval_role_for_level(int $level): string
    {
        return 'APPROBATEUR_N' . $level;
    }
}

if (! function_exists('old_value')) {
    function old_value(string $key, $default = '')
    {
        return old($key, $default);
    }
}

if (! function_exists('achat_url')) {
    function achat_url(string $path = ''): string
    {
        $path = trim($path, '/');

        return site_url('achats' . ($path === '' ? '' : '/' . $path));
    }
}

if (! function_exists('pct_fr')) {
    function pct_fr($value): string
    {
        return number_format((float) $value, 2, ',', ' ') . ' %';
    }
}
