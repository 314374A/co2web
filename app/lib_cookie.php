<?php
declare(strict_types=1);

/**
 * Cookie preferenciák kezelése
 * - ÚJ frontendes cookie:    cc_prefs     (JS-ből jön, kategóriák: essential, ads, social, perf, measure)
 * - Legacy szerveres cookie: cookie_prefs (régi, kategóriák: essential, analytics, marketing)
 *
 * Ez a könyvtár mindkettőt támogatja.
 */

/* ============================================================
 *  Elsődleges, új API (frontendhez igazítva)
 * ============================================================ */

/** Egyszerű olvasó: JSON a cc_prefs sütiből (ha nincs, minimal defaulttal tér vissza) */
function cc_get_prefs(): array {
    if (!isset($_COOKIE['cc_prefs'])) {
        return ['essential' => true]; // minimál default
    }
    $j = json_decode($_COOKIE['cc_prefs'], true);
    return is_array($j) ? $j : ['essential' => true];
}

/** Gyors ellenőrzés: adott új kategóriára (ads/social/perf/measure) van-e engedély */
function cc_has(string $key): bool {
    $p = cc_get_prefs();
    return !empty($p[$key]);
}

/**
 * Példa: csak akkor állíts süti(ke)t, ha a megadott kategória engedélyezett
 * Alapértelmezett kategória: 'ads'
 */
function set_cookie_if_allowed(string $name, string $value, int $ttlSeconds, string $category = 'ads'): void {
    if (!cc_has($category)) return;
    setcookie($name, $value, [
        'expires'  => time() + $ttlSeconds,
        'path'     => '/',
        'samesite' => 'Lax',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
    ]);
}

/* ============================================================
 *  Visszafelé kompatibilis API (legacy + unifikált nézet)
 * ============================================================ */

/**
 * Unifikált preferencia olvasó.
 * Elsőbbség: cc_prefs (új), majd fallback: cookie_prefs (legacy).
 * Visszatérő kulcsok (mind boole): essential, ads, social, perf, measure, analytics, marketing
 */
function cookie_prefs(): array {
    $defaults = [
        'essential' => true,
        'ads'       => false,
        'social'    => false,
        'perf'      => false,
        'measure'   => false,
        'analytics' => false,
        'marketing' => false,
    ];

    $result = $defaults;

    // 1) ÚJ formátum: cc_prefs
    if (isset($_COOKIE['cc_prefs'])) {
        $cc = json_decode($_COOKIE['cc_prefs'], true);
        if (is_array($cc)) {
            foreach (['essential','ads','social','perf','measure'] as $k) {
                if (array_key_exists($k, $cc)) {
                    $result[$k] = (bool)$cc[$k];
                }
            }
            // származtatott legacy kulcsok
            $result['analytics'] = $result['perf'];
            $result['marketing'] = $result['ads'];
            return $result;
        }
    }

    // 2) Legacy formátum: cookie_prefs
    if (isset($_COOKIE['cookie_prefs'])) {
        $legacy = json_decode($_COOKIE['cookie_prefs'], true);
        if (is_array($legacy)) {
            // ismert legacy kulcsok beolvasása
            $legacyDefaults = ['essential'=>true,'analytics'=>false,'marketing'=>false];
            $legacy = array_merge($legacyDefaults, array_intersect_key($legacy, $legacyDefaults));

            $result['essential'] = (bool)$legacy['essential'];
            $result['analytics'] = (bool)$legacy['analytics'];
            $result['marketing'] = (bool)$legacy['marketing'];

            // származtatott új kulcsok
            $result['perf']   = $result['analytics'];
            $result['ads']    = $result['marketing'];
            // a többi marad default (social/measure)
        }
    }

    return $result;
}

/** Gyors ellenőrzés: megadott kategóriához van-e hozzájárulás (unifikált) */
function cookie_allowed(string $category): bool {
    $prefs = cookie_prefs();
    return !empty($prefs[$category]);
}

/** Biztonságos süti beállítás (SameSite=Lax, HttpOnly, Secure ha HTTPS) – általános célra */
function set_secure_cookie(string $name, string $value, int $ttlDays = 180): void {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    setcookie($name, $value, [
        'expires'  => time() + 60 * 60 * 24 * $ttlDays,
        'path'     => '/',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/* ============================================================
 *  2FA – „Remember this device” segédfüggvények
 * ============================================================ */

function hex_key(string $hex): string {
    $bin = @hex2bin($hex);
    if ($bin === false) {
        throw new RuntimeException('COOKIE_SIGN_KEY_HEX hibás.');
    }
    return $bin;
}

function hmac_sign(string $data): string {
    $key = hex_key(COOKIE_SIGN_KEY_HEX);
    return hash_hmac('sha256', $data, $key, true); // bináris
}

function hmac_verify(string $data, string $sigBin): bool {
    $calc = hmac_sign($data);
    return hash_equals($calc, $sigBin);
}

function ua_hash(): string {
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    return hash('sha256', $ua, true); // bináris
}

/**
 * IP prefix (bináris): IPv4 → első 2 byte, IPv6 → első 4 byte
 * Laza eszközkötéshez elég, tűzfal/NAT mögött is túlél.
 */
function ip_prefix(): ?string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if ($ip === '') return null;
    $packed = @inet_pton($ip);
    if ($packed === false) return null;
    if (strlen($packed) === 4) { // IPv4
        return substr($packed, 0, 2);
    }
    // IPv6
    return substr($packed, 0, 4);
}

/**
 * JAVÍTOTT: r2fa_cookie_set
 * - Nem szúr be 'id'-t (AUTO_INCREMENT-nek kell lennie az adatbázisban)
 * - Bináris oszlopok megfelelő PDO bindolása (PARAM_LOB)
 * - Biztonságos cookie: payload + HMAC aláírás
 *
 * Táblastruktúra elvárt (javaslat):
 *   auth_trusted_devices(
 *     id BIGINT AI PK,
 *     user_id INT NOT NULL,
 *     selector VARBINARY(16) NOT NULL,
 *     validator_hash VARBINARY(32) NOT NULL,
 *     ua_hash VARBINARY(32) NOT NULL,
 *     ip_prefix VARBINARY(4) NULL,
 *     created_at DATETIME NOT NULL,
 *     last_seen_at DATETIME NOT NULL,
 *     expires_at DATETIME NOT NULL,
 *     UNIQUE KEY (user_id, selector)
 *   )
 */
function r2fa_cookie_set(int $userId, \PDO $pdo): void {
    if (!defined('REMEMBER_2FA_ENABLED') || !REMEMBER_2FA_ENABLED) return;

    // bináris tokenek
    $selector  = random_bytes(16);      // 16 byte
    $validator = random_bytes(32);      // 32 byte
    $uaHash    = ua_hash();             // 32 byte bináris
    $ipPref    = ip_prefix();           // 2 vagy 4 byte, vagy NULL

    $now     = new DateTimeImmutable('now');
    $ttlDays = defined('REMEMBER_2FA_TTL_DAYS') ? (int)REMEMBER_2FA_TTL_DAYS : 30;
    if ($ttlDays < 1) $ttlDays = 30;
    $exp     = $now->modify('+' . $ttlDays . ' days');

    // a DB-be csak a validator HASH-e (bináris sha256) kerül
    $validatorHash = hash('sha256', $validator, true); // 32 byte

    $sql = "
        INSERT INTO auth_trusted_devices
          (user_id, selector, validator_hash, ua_hash, ip_prefix, created_at, last_seen_at, expires_at)
        VALUES
          (:uid, :sel, :valh, :uah, :ip, :ca, :lsa, :ea)
    ";
    $st = $pdo->prepare($sql);

    // INT
    $st->bindValue(':uid', $userId, PDO::PARAM_INT);

    // BINÁRIS MEZŐK → PARAM_LOB (MySQL PDO alatt bináris string mehet STR-rel is, de LOB a biztos)
    $st->bindValue(':sel',  $selector,       PDO::PARAM_LOB);
    $st->bindValue(':valh', $validatorHash,  PDO::PARAM_LOB);
    $st->bindValue(':uah',  $uaHash,         PDO::PARAM_LOB);

    if ($ipPref === null) {
        $st->bindValue(':ip', null, PDO::PARAM_NULL);
    } else {
        $st->bindValue(':ip', $ipPref, PDO::PARAM_LOB);
    }

    // DÁTUMOK
    $st->bindValue(':ca',  $now->format('Y-m-d H:i:s'), PDO::PARAM_STR);
    $st->bindValue(':lsa', $now->format('Y-m-d H:i:s'), PDO::PARAM_STR);
    $st->bindValue(':ea',  $exp->format('Y-m-d H:i:s'), PDO::PARAM_STR);

    $st->execute();

    // Cookie payload: base64(selector):base64(validator)
    $payload = base64_encode($selector) . ':' . base64_encode($validator);
    $sig     = hmac_sign($payload); // bináris

    $cookieValue = $payload . '.' . base64_encode($sig);

    $secure     = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $cookieName = defined('REMEMBER_2FA_COOKIE') ? REMEMBER_2FA_COOKIE : 'r2fa';

    setcookie($cookieName, $cookieValue, [
        'expires'  => $exp->getTimestamp(),
        'path'     => '/',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function r2fa_cookie_clear(): void {
    $secure     = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $cookieName = defined('REMEMBER_2FA_COOKIE') ? REMEMBER_2FA_COOKIE : 'r2fa';

    if (isset($_COOKIE[$cookieName])) {
        setcookie($cookieName, '', [
            'expires'  => time() - 3600,
            'path'     => '/',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        unset($_COOKIE[$cookieName]);
    }
}

function r2fa_cookie_check_and_touch(int $userId, \PDO $pdo): bool {
    if (!defined('REMEMBER_2FA_ENABLED') || !REMEMBER_2FA_ENABLED) return false;

    $cookieName = defined('REMEMBER_2FA_COOKIE') ? REMEMBER_2FA_COOKIE : 'r2fa';
    $raw = $_COOKIE[$cookieName] ?? '';
    if ($raw === '') return false;

    // payload.signed
    $parts = explode('.', $raw, 2);
    if (count($parts) !== 2) return false;
    [$payload, $sigB64] = $parts;

    $sig = base64_decode($sigB64, true);
    if ($sig === false) return false;

    if (!hmac_verify($payload, $sig)) {
        return false;
    }

    // payload = sel:val (mindkettő base64)
    $pv  = explode(':', $payload, 2);
    if (count($pv) !== 2) return false;

    $sel = base64_decode($pv[0], true);
    $val = base64_decode($pv[1], true);
    if ($sel === false || $val === false) return false;

    // Keresés selector alapján
    $stmt = $pdo->prepare("
        SELECT id, validator_hash, ua_hash, ip_prefix, expires_at
        FROM auth_trusted_devices
        WHERE user_id = :uid AND selector = :sel
        LIMIT 1
    ");
    $stmt->execute([':uid' => $userId, ':sel' => $sel]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return false;

    // lejárat
    if (strtotime((string)$row['expires_at']) < time()) {
        // opcionálisan törölheted is:
        // $pdo->prepare('DELETE FROM auth_trusted_devices WHERE id = ?')->execute([(int)$row['id']]);
        return false;
    }

    // eszköz-kötés ellenőrzés (ua/ip prefix)
    $uaOk = hash_equals((string)$row['ua_hash'], ua_hash());
    if (!$uaOk) return false;

    $ipOk = true;
    $dbIp = $row['ip_prefix'];
    if ($dbIp !== null) {
        $ipOk = hash_equals((string)$dbIp, ip_prefix() ?? '');
    }
    if (!$ipOk) return false;

    // validator ellenőrzés (hash)
    $calc = hash('sha256', $val, true);
    if (!hash_equals((string)$row['validator_hash'], $calc)) {
        return false;
    }

    // „touch” – frissítjük last_seen-t
    $pdo->prepare("UPDATE auth_trusted_devices SET last_seen_at = NOW() WHERE id = :id")
        ->execute([':id' => (int)$row['id']]);

    return true;
}
