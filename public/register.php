<?php
declare(strict_types=1);

use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailerException;

require_once __DIR__ . '/../app/bootstrap.php'; // config, autoload, $pdo, helpers

// ==== kapcsoló: fejlesztői részletes hibaüzenetek a böngészőre ====
if (!defined('DEV_VERBOSE_ERRORS')) {
    define('DEV_VERBOSE_ERRORS', true); // prodon legyen false
}

// ===== kis logger =====
$regLog = __DIR__ . '/../app/logs/register_debug.log';
@is_dir(dirname($regLog)) || @mkdir(dirname($regLog), 0777, true);
$log = static function(string $msg) use ($regLog): void {
    @file_put_contents($regLog, sprintf("[%s] %s\n", date('Y-m-d H:i:s'), $msg), FILE_APPEND);
};

// ===== gyorsteszt: alapkonstansok =====
if (!defined('SITE_URL')) { $log('FATAL: SITE_URL nincs definiálva'); }
if (!isset($pdo) || !$pdo instanceof PDO) { $log('FATAL: $pdo nincs inicializálva'); }

// ===== helper válaszok =====
function respond_bad(string $m, bool $devExposed = false): never {
    http_response_code(400);
    if (DEV_VERBOSE_ERRORS || $devExposed) {
        exit('❌ Error: ' . $m);
    }
    exit('❌ Error: Bad request.');
}
function respond_fail(string $m, bool $devExposed = false): never {
    http_response_code(500);
    if (DEV_VERBOSE_ERRORS || $devExposed) {
        exit('❌ Error: ' . $m);
    }
    exit('❌ Error: Unexpected server error.');
}

// ===== csak POST =====
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Location: ' . rtrim((string)SITE_URL, '/') . '/public/register_form.php');
    exit;
}

$route = 'register';
$ip    = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

// ===== CSRF / bot / rate =====
try {
    if (!verify_csrf($route, $_POST['csrf'] ?? null)) {
        record_attempt($pdo, $route, $ip, false);
        respond_bad('Invalid CSRF token.');
    }
    if (!anti_bot_ok($_POST)) {
        record_attempt($pdo, $route, $ip, false);
        respond_bad('Submission rejected.');
    }
    if (too_many_attempts($pdo, $route, $ip, 900, 5)) {
        respond_bad('Too many attempts. Please try again later.');
    }
} catch (Throwable $e) {
    error_log('[register.php] guard error: ' . $e->getMessage());
    $log('GUARD EX: '.$e->getMessage());
    respond_fail('Guard failure', true);
}

// ===== inputok =====
$u  = trim((string)($_POST['username']   ?? ''));
$fn = trim((string)($_POST['full_name']  ?? ''));
$e1 = trim((string)($_POST['email']      ?? ''));
$e2 = trim((string)($_POST['email2']     ?? ''));
$ph = (string)($_POST['phone'] ?? '');
$st = trim((string)($_POST['street']     ?? ''));
$ci = trim((string)($_POST['city']       ?? ''));
$zi = trim((string)($_POST['zip']        ?? ''));
$co = strtoupper(trim((string)($_POST['country'] ?? '')));
$p1 = (string)($_POST['password']  ?? '');
$p2 = (string)($_POST['password2'] ?? '');
$tos= $_POST['tos'] ?? '';

$log("INPUT u=$u, email=$e1, country=$co, ip=$ip");

// ===== basic validáció =====
if ($u === '' || mb_strlen($u) < 3 || mb_strlen($u) > 50) {
    record_attempt($pdo, $route, $ip, false);
    respond_bad('Invalid username.');
}
if ($fn === '' || mb_strlen($fn) < 3 || mb_strlen($fn) > 100) {
    record_attempt($pdo, $route, $ip, false);
    respond_bad('Invalid full name.');
}
if (!filter_var($e1, FILTER_VALIDATE_EMAIL)) {
    record_attempt($pdo, $route, $ip, false);
    respond_bad('Invalid email.');
}
if ($e1 !== $e2) {
    record_attempt($pdo, $route, $ip, false);
    respond_bad('Emails do not match.');
}
if ($st === '' || $ci === '' || $zi === '') {
    record_attempt($pdo, $route, $ip, false);
    respond_bad('Address fields are required.');
}
if ($p1 === '' || $p1 !== $p2) {
    record_attempt($pdo, $route, $ip, false);
    respond_bad('Passwords do not match.');
}
if (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^\w\s]).{8,}$/', $p1)) {
    record_attempt($pdo, $route, $ip, false);
    respond_bad('Password not strong enough.');
}
if (!$tos) {
    record_attempt($pdo, $route, $ip, false);
    respond_bad('Please accept the Terms of Service.');
}

// ===== országok + irányítószám =====
$countriesFile = BASE_PATH . '/data/countries.json';
if (!is_file($countriesFile)) {
    $log('countries.json MISSING at '.$countriesFile);
    respond_fail('Country database missing. Please contact support.');
}
$countryList = json_decode((string)file_get_contents($countriesFile), true);
if (!is_array($countryList)) {
    $log('countries.json INVALID JSON');
    respond_fail('Country database invalid.');
}
$validCodes  = array_map(
    fn($c) => strtoupper((string)($c['code'] ?? '')),
    $countryList
);
if (!in_array($co, $validCodes, true)) {
    record_attempt($pdo, $route, $ip, false);
    respond_bad('Please select a valid country.');
}

$rxMap = [
    'HU' => '/^\d{4}$/',
    'DE' => '/^\d{5}$/',
    'AT' => '/^\d{4}$/',
    'CH' => '/^\d{4}$/',
    'SK' => '/^\d{5}$/',
    'CZ' => '/^\d{3}\s?\d{2}$/',
    'PL' => '/^\d{2}-\d{3}$/',
    'GB' => '/^(GIR 0AA)|((([A-Z][0-9]{1,2})|(([A-Z]{2}[0-9]{1,2})|([A-Z][0-9][A-Z])|([A-Z]{2}[0-9][A-Z]?)))\s?[0-9][A-Z]{2})$/i',
    'US' => '/^\d{5}(-\d{4})?$/',
    'CA' => '/^[A-Z]\d[A-Z]\s?\d[A-Z]\d$/i',
    'FR' => '/^\d{5}$/',
    'IT' => '/^\d{5}$/',
    'ES' => '/^\d{5}$/',
    'NL' => '/^\d{4}\s?[A-Z]{2}$/i',
    'BE' => '/^\d{4}$/',
    'SE' => '/^\d{3}\s?\d{2}$/',
    'NO' => '/^\d{4}$/',
    'DK' => '/^\d{4}$/',
];
if (isset($rxMap[$co])) {
    if (!preg_match($rxMap[$co], $zi)) {
        record_attempt($pdo, $route, $ip, false);
        respond_bad('Invalid postal code for the selected country.');
    }
} else {
    if (strlen($zi) < 3 || strlen($zi) > 10) {
        record_attempt($pdo, $route, $ip, false);
        respond_bad('Invalid postal code.');
    }
}

// ===== city optional check =====
$citiesFile = BASE_PATH . '/data/cities.json';
if (is_file($citiesFile)) {
    $raw = json_decode((string)file_get_contents($citiesFile), true);
    if (!is_array($raw)) {
        $log('cities.json INVALID JSON (ignored)');
    } else {
        $needleCity = mb_strtolower($ci, 'UTF-8');
        $cityOk = false;
        if (isset($raw[0]) && is_array($raw[0]) && array_key_exists('name', $raw[0])) {
            foreach ($raw as $c) {
                $nm = mb_strtolower((string)($c['name'] ?? ''), 'UTF-8');
                $cc = strtoupper((string)($c['country'] ?? ''));
                if ($nm === $needleCity && $cc === $co) { $cityOk = true; break; }
            }
            if (!$cityOk) {
                record_attempt($pdo, $route, $ip, false);
                respond_bad('City does not match the selected country.');
            }
        } else {
            foreach ($raw as $nm) {
                if (mb_strtolower((string)$nm, 'UTF-8') === $needleCity) { $cityOk = true; break; }
            }
            if (!$cityOk) {
                record_attempt($pdo, $route, $ip, false);
                respond_bad('City not recognized; please choose from the suggestions.');
            }
        }
    }
}

// ===== telefon =====
$ph_norm = null;
try {
    $util = PhoneNumberUtil::getInstance();
    $ph_e164 = trim((string)($_POST['phone_e164'] ?? ''));
    $num = $ph_e164 !== '' ? $util->parse($ph_e164, null)
                           : $util->parse((string)$ph, $co ?: null);
    if (!$util->isValidNumber($num)) {
        record_attempt($pdo, $route, $ip, false);
        respond_bad('Please enter a valid phone number.');
    }
    $ph_norm   = $util->format($num, PhoneNumberFormat::E164);
    $numRegion = strtoupper((string)$util->getRegionCodeForNumber($num));
    if ($numRegion && $numRegion !== $co) {
        record_attempt($pdo, $route, $ip, false);
        respond_bad('Phone number country does not match the selected country.');
    }
} catch (Throwable $e) {
    $log('PHONE EX: '.$e->getMessage());
    record_attempt($pdo, $route, $ip, false);
    respond_bad('Invalid phone number.', true);
}

// ===== DB munka (TRANZAKCIÓ + levélküldés) =====
try {
    // sanity: táblák léteznek?
    $pdo->query("SELECT 1 FROM users LIMIT 1");
    $pdo->query("SELECT 1 FROM email_verifications LIMIT 1");
} catch (Throwable $e) {
    $log('TABLE CHECK EX: '.$e->getMessage());
    respond_fail('Database schema missing tables.', true);
}

try {
    // duplikáció
    $q = $pdo->prepare('SELECT id FROM users WHERE email = ? OR username = ? LIMIT 1');
    $q->execute([$e1, $u]);
    if ($q->fetch()) {
        record_attempt($pdo, $route, $ip, false);
        respond_bad('Email or username already exists.');
    }

    $pdo->beginTransaction();

    // insert user
    $hash = password_hash($p1, PASSWORD_DEFAULT);
    $ins  = $pdo->prepare('
        INSERT INTO users (username, full_name, email, phone, street, city, zip, country, password_hash, email_verified, verified_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, NULL)
    ');
    $ins->execute([$u, $fn, $e1, $ph_norm, $st, $ci, $zi, $co, $hash]);
    $uid = (int)$pdo->lastInsertId();

    // token
    $token = bin2hex(random_bytes(32)); // 64 hex
    $exp   = (new DateTime('+24 hours'))->format('Y-m-d H:i:s');
    $ti    = $pdo->prepare('INSERT INTO email_verifications (user_id, token, expires_at) VALUES (?,?,?)');
    $ti->execute([$uid, $token, $exp]);

    // verify URL
    $verifyUrl = rtrim((string)SITE_URL, '/') . '/public/verify.php?token=' . urlencode($token);

    // e-mail
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host       = SMTP_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = SMTP_USER;
    $mail->Password   = SMTP_PASS;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = defined('SMTP_PORT') ? SMTP_PORT : 587;
    $mail->CharSet    = 'UTF-8';

    $mail->setFrom(SMTP_FROM, SMTP_NAME);
    $mail->addAddress($e1, $fn);
    $mail->isHTML(true);
    $mail->Subject = 'Verify your email';
    $safeUrl = htmlspecialchars($verifyUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeFn  = htmlspecialchars($fn, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $mail->Body    = '<p>Hello <b>' . $safeFn . '</b>,</p>'
                   . '<p>Please confirm your email by clicking the link below:</p>'
                   . '<p><a href="' . $safeUrl . '">' . $safeUrl . '</a></p>'
                   . '<p>The link is valid for 24 hours.</p>';
    $mail->AltBody = "Hello $fn,\n\nOpen this link to verify your email:\n$verifyUrl\n\nValid for 24 hours.";

    $mail->send();

    // minden ok → COMMIT
    $pdo->commit();
    record_attempt($pdo, $route, $ip, true);

    header('Content-Type: text/plain; charset=utf-8');
    echo '✅ Registration successful! Check your inbox and click the verification link.';
} catch (MailerException $e) {
    $log('MAILER EX: '.$e->getMessage());
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    respond_fail('Could not send verification email. Please try again later.', true);
} catch (Throwable $e) {
    $log('DB/GEN EX: '.$e->getMessage());
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    respond_fail('Unexpected server error.', true);
}
