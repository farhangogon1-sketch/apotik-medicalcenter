<?php

if (!function_exists('ems_is_https')) {
    function ems_is_https(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
            return true;
        }
        if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on') {
            return true;
        }
        if (!empty($_SERVER['HTTP_CF_VISITOR']) && str_contains((string)$_SERVER['HTTP_CF_VISITOR'], '"https"')) {
            return true;
        }
        return (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
    }
}

if (!function_exists('ems_partition_session_cookies')) {
    function ems_partition_session_cookies(): void
    {
        if (!ems_is_https() || headers_sent()) {
            return;
        }

        $sessionName = session_name();
        $headers = headers_list();
        $rewritten = [];
        $changed = false;

        foreach ($headers as $headerLine) {
            if (stripos($headerLine, 'Set-Cookie:') !== 0) {
                continue;
            }
            $cookieSpec = trim(substr($headerLine, strlen('Set-Cookie:')));
            if (stripos($cookieSpec, $sessionName . '=') === 0) {
                $changed = true;
                $parts = array_map('trim', explode(';', $cookieSpec));
                $base = array_shift($parts);
                $filtered = [];
                foreach ($parts as $part) {
                    $lower = strtolower($part);
                    if (
                        $part === '' ||
                        $lower === 'secure' ||
                        $lower === 'httponly' ||
                        $lower === 'partitioned' ||
                        str_starts_with($lower, 'samesite=')
                    ) {
                        continue;
                    }
                    $filtered[] = $part;
                }
                $filtered[] = 'Secure';
                $filtered[] = 'HttpOnly';
                $filtered[] = 'SameSite=None';
                $filtered[] = 'Partitioned';
                $rewritten[] = $base . '; ' . implode('; ', $filtered);
            } else {
                $rewritten[] = $cookieSpec;
            }
        }

        if ($changed) {
            header_remove('Set-Cookie');
            foreach ($rewritten as $cookieSpec) {
                header('Set-Cookie: ' . $cookieSpec, false);
            }
        }
    }
}

if (!function_exists('ems_apply_tablet_headers')) {
    function ems_apply_tablet_headers(): void
    {
        if (headers_sent()) {
            return;
        }

        // Izinkan halaman diakses penuh via GET/POST di dalam iframe tablet FiveM
        header_remove('X-Frame-Options');
        header('Content-Security-Policy: frame-ancestors *');
        header('Permissions-Policy: accelerometer=*, autoplay=*, camera=*, clipboard-read=*, clipboard-write=*, display-capture=*, fullscreen=*, geolocation=*, gyroscope=*, magnetometer=*, microphone=*, midi=*, payment=*, picture-in-picture=*, usb=*');

        $origin = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
        if ($origin !== '') {
            header('Access-Control-Allow-Origin: ' . $origin);
            header('Vary: Origin');
            header('Access-Control-Allow-Credentials: true');
            header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
        }
    }
}

if (!function_exists('ems_start_session')) {
    function ems_start_session(bool $forceReopen = false): void
    {
        ems_apply_tablet_headers();

        if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'OPTIONS') {
            http_response_code(204);
            exit;
        }

        if (!$forceReopen && !empty($GLOBALS['_ems_session_closed'])) {
            return;
        }

        if (session_status() === PHP_SESSION_NONE) {
            $isHttps = ems_is_https();
            if (!headers_sent()) {
                session_set_cookie_params([
                    'lifetime' => 0,
                    'path'     => '/',
                    'domain'   => '',
                    'secure'   => $isHttps,
                    'httponly' => true,
                    'samesite' => $isHttps ? 'None' : 'Lax',
                ]);
            }
            session_start();
            $GLOBALS['_ems_session_closed'] = false;
        }

        ems_partition_session_cookies();
    }
}

if (!function_exists('ems_regenerate_session_id')) {
    function ems_regenerate_session_id(bool $deleteOld = true): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id($deleteOld);
            ems_partition_session_cookies();
        }
    }
}

if (!function_exists('ems_set_remember_cookie')) {
    function ems_set_remember_cookie(string $value, int $expires): void
    {
        if (headers_sent()) {
            return;
        }

        $isHttps = ems_is_https();
        if ($isHttps) {
            $cookieHeader = sprintf(
                'Set-Cookie: remember_login=%s; Expires=%s; Max-Age=%d; Path=/; Secure; HttpOnly; SameSite=None; Partitioned',
                rawurlencode($value),
                gmdate('D, d M Y H:i:s T', $expires),
                max(0, $expires - time())
            );
            header($cookieHeader, false);
            return;
        }

        setcookie('remember_login', $value, [
            'expires'  => $expires,
            'path'     => '/',
            'domain'   => '',
            'secure'   => false,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}

if (!function_exists('ems_clear_remember_cookie')) {
    function ems_clear_remember_cookie(): void
    {
        if (headers_sent()) {
            return;
        }

        $past = time() - 3600;
        $expStr = gmdate('D, d M Y H:i:s T', $past);
        if (ems_is_https()) {
            // Hapus dari partitioned jar maupun unpartitioned jar agar tidak tersisa cookie lama
            header('Set-Cookie: remember_login=; Expires=' . $expStr . '; Max-Age=0; Path=/; Secure; HttpOnly; SameSite=None; Partitioned', false);
            header('Set-Cookie: remember_login=; Expires=' . $expStr . '; Max-Age=0; Path=/; Secure; HttpOnly; SameSite=None', false);
            header('Set-Cookie: remember_login=; Expires=' . $expStr . '; Max-Age=0; Path=/; HttpOnly', false);
            return;
        }

        setcookie('remember_login', '', [
            'expires'  => $past,
            'path'     => '/',
            'domain'   => '',
            'secure'   => false,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}

if (!function_exists('ems_clear_session_cookie')) {
    function ems_clear_session_cookie(): void
    {
        if (headers_sent()) {
            return;
        }

        $name = session_name();
        $past = time() - 3600;
        $expStr = gmdate('D, d M Y H:i:s T', $past);
        if (ems_is_https()) {
            header('Set-Cookie: ' . $name . '=; Expires=' . $expStr . '; Max-Age=0; Path=/; Secure; HttpOnly; SameSite=None; Partitioned', false);
            header('Set-Cookie: ' . $name . '=; Expires=' . $expStr . '; Max-Age=0; Path=/; Secure; HttpOnly; SameSite=None', false);
            return;
        }

        setcookie($name, '', [
            'expires'  => $past,
            'path'     => '/',
            'domain'   => '',
            'secure'   => false,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}

if (!function_exists('ems_release_session_lock')) {
    function ems_release_session_lock(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
            $GLOBALS['_ems_session_closed'] = true;
        }
    }
}
