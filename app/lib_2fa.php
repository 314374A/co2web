<?php
declare(strict_types=1);

/**
 * Biztonsági segédfüggvények:
 * - AES-256-GCM titkosítás/dekódolás (TOTP_ENC_KEY használatával)
 * - CSRF token kezelés (összehangolva a bootstrap.php megoldásával)
 * - Botvédelem (honeypot + beküldési idő)
 * - IP binarizálás
 * - Rate limit / audit naplózás
 *
 * Feltételezi, hogy a config.php már betöltődött és a TOTP_ENC_KEY
 * egy 32 bájtos BINÁRIS kulcs (hex2bin után).
 */

if (defined('LIB_SECURITY_LOADED')) { return; }
define('LIB_SECURITY_LOADED', true);

// ---- session induljon, ha még nincs ----
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

// ---- OpenSSL ellenőrzés ----
if (!function_exists('openssl_encrypt') || !function_exists('openssl_decrypt')) {
    throw new RuntimeException('OpenSSL extension is required.');
}

/* ====================== BEÁLLÍTÁSOK ====================== */
/** A bootstrap 2 órát használ; ha külön konstans kell, itt definiáljuk. */
if (!defined('CSRF_TTL_SEC'))           define('CSRF_TTL_SEC', 2 * 60 * 60); // 2 óra
if (!defined('BOT_MIN_SUBMIT_SEC'))     define('BOT_MIN_SUBMIT_SEC', 5);
if (!defined('BOT_MAX_SUBMIT_SEC'))     define('BOT_MAX_SUBMIT_SEC', 7200);   // 2 óra

/* ====================== AES kulcs elérése ====================== */
if (!function_exists('__sec_get_aes_key')) {
    /** Belső: kulcsellenőrzés + visszaadás (32 bájtos bin). */
    function __sec_get_aes_key(): string {
        if (!defined('TOTP_ENC_KEY')) {
            throw new RuntimeException('TOTP_ENC_KEY is not defined (load config.php first).');
        }
        $key = TOTP_ENC_KEY; // bináris kulcs
        if (!is_string($key) || strlen($key) !== 32) {
            throw new RuntimeException('TOTP_ENC_KEY must be a 32-byte binary string.');
        }
        return $key;
    }
}

/* ====================== Titkosítás / Visszafejtés ====================== */

/** Titkosítás AES-256-GCM-mel. */
if (!function_exists('encrypt_secret')) {
    function encrypt_secret(string $plain): string {
        $key = __sec_get_aes_key();

        $iv  = random_bytes(12); // GCM IV méret
        $tag = '';
        $cipher = openssl_encrypt(
            $plain,
            'aes-256-gcm',
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );
        if ($cipher === false || $tag === '') {
            throw new RuntimeException('OpenSSL encrypt failed');
        }
        // 0x02 marker (jelzi, hogy OpenSSL blob)
        return base64_encode("\x02" . $iv . $tag . $cipher);
    }
}

/** Dekódolás AES-256-GCM blob-ból. */
if (!function_exists('decrypt_secret')) {
    function decrypt_secret(string $blob): string {
        $key = __sec_get_aes_key();

        $raw = base64_decode($blob, true);
        if ($raw === false || strlen($raw) < 1) {
            throw new RuntimeException('Invalid blob');
        }
        // marker
        $marker = $raw[0];
        $data   = substr($raw, 1);

        if ($marker !== "\x02") {
            throw new RuntimeException('Unknown blob marker (expected 0x02)');
        }

        if (strlen($data) < 12 + 16) {
            throw new RuntimeException('Invalid OpenSSL blob');
        }

        $iv     = substr($data, 0, 12);
        $tag    = substr($data, 12, 16);
        $cipher = substr($data, 28);

        $plain = openssl_decrypt(
            $cipher,
            'aes-256-gcm',
            $key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );
        if ($plain === false) {
            throw new RuntimeException('Decryption failed (openssl)');
        }
        return $plain;
    }
}

/* ====================== CSRF (bootstrap-kompatibilis) ====================== */
/**
 * A bootstrap ugyanazokat a kulcsokat használja:
 *   $_SESSION['_csrf'][<form>]   és  $_SESSION['_csrf_ts'][<form>]
 * - Token csak akkor generálódik, ha nincs; így több űrlap is beilleszthető az oldalon.
 * - Egyszer használatos: sikeres validáció után a token törlődik, a következő renderkor új jön.
 */
/* CSRF handling delegated to canonical implementation in app/bootstrap.php
   lib_2fa remains compatible but doesn't redefine storage/TTL here. */
if (!function_exists('verify_csrf')) {
    function verify_csrf(string $form, ?string $token): bool {
        return \csrf_validate($form, $token);
    }
}

/* ====================== Botvédelem ====================== */
if (!function_exists('anti_bot_ok')) {
    function anti_bot_ok(array $post): bool {
        // Fejlesztéskor teljes feloldás
        if (defined('TESTING_MODE') && TESTING_MODE === true) {
            return true;
        }

        // Honeypot kulcs rugalmasan: hp VAGY website
        $honeypot = trim((string)($post['hp'] ?? $post['website'] ?? ''));
        $formTs   = isset($post['form_ts']) ? (int)$post['form_ts'] : 0;
        $age      = time() - $formTs;

        if ($honeypot !== '') return false;
        if ($formTs <= 0)     return false;
        if ($age < 2)         return false;   // 2 mp elég
        if ($age > BOT_MAX_SUBMIT_SEC) return false;
        return true;
    }
}

/** Opcionális űrlap-helper: honeypot input (off-screen). */
if (!function_exists('hp_field')) {
    function hp_field(string $id = 'hp-website'): string {
        return
            '<div style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden;">'
          . '<label for="'.htmlspecialchars($id, ENT_QUOTES).'">Website</label>'
          . '<input id="'.htmlspecialchars($id, ENT_QUOTES).'" type="text" name="website" autocomplete="off" tabindex="-1" />'
          . '</div>';
    }
}

/** Opcionális űrlap-helper: beküldési idő. */
if (!function_exists('ts_field')) {
    function ts_field(): string {
        return '<input type="hidden" name="form_ts" value="'.time().'">';
    }
}

/* ====================== IP bin tárolás ====================== */
if (!function_exists('ip_bin')) {
    function ip_bin(string $ip): string {
        $bin = @inet_pton($ip);
        return $bin !== false ? (string)$bin : (string)inet_pton('0.0.0.0');
    }
}

/* ====================== Rate limit + audit ====================== */
/** Rate limit: adott route+IP alatt X sikertelen az utolsó N másodpercben → blokkol. */
if (!function_exists('too_many_attempts')) {
    function too_many_attempts(PDO $pdo, string $route, string $ip, int $windowSec, int $maxFails): bool {
        $windowSec = max(1, (int)$windowSec);
        $ipBin = ip_bin($ip);
        $sql = "
            SELECT COUNT(*) FROM auth_events
            WHERE ip = ? AND route = ? AND ok = 0
              AND created_at >= (NOW() - INTERVAL $windowSec SECOND)
        ";
        $q = $pdo->prepare($sql);
        $q->execute([$ipBin, $route]);
        return ((int)$q->fetchColumn()) >= $maxFails;
    }
}

/** Esemény rögzítés (siker/hiba). */
if (!function_exists('record_attempt')) {
    function record_attempt(PDO $pdo, string $route, string $ip, bool $ok): void {
        $q = $pdo->prepare("INSERT INTO auth_events (ip, route, ok, created_at) VALUES (?, ?, ?, NOW())");
        $q->execute([ip_bin($ip), $route, $ok ? 1 : 0]);
    }
}

/** Egységes, nem árulkodó hibaüzenet. */
if (!function_exists('generic_auth_error')) {
    function generic_auth_error(): string {
        return "The provided information is invalid or temporarily restricted.";
    }
}
