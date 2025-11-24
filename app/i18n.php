<?php
// app/i18n.php – tiny PHP i18n helper (EN/DE + autodetect) + built-in ESRS keys
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) { @session_start(); }

if (!defined('BASE_PATH')) { define('BASE_PATH', dirname(__DIR__)); }

const I18N_ALLOWED = ['en','de']; // támogatott UI-nyelvek
const I18N_DEFAULT = 'en';
const I18N_COOKIE  = 'lang';
const I18N_DAYS    = 180;

if (!function_exists('i18n_detect_lang')) {
    function i18n_detect_lang(): string {
        // ?lang=xx elsőbbség
        if (isset($_GET['lang'])) {
            $lang = strtolower(substr((string)$_GET['lang'], 0, 2));
            if (in_array($lang, I18N_ALLOWED, true)) {
                @setcookie(I18N_COOKIE, $lang, [
                    'expires'  => time() + I18N_DAYS*24*60*60,
                    'path'     => '/',
                    'samesite' => 'Lax',
                ]);
                $_SESSION['lang'] = $lang;
                return $lang;
            }
        }
        // session
        if (!empty($_SESSION['lang']) && in_array((string)$_SESSION['lang'], I18N_ALLOWED, true)) {
            return (string)$_SESSION['lang'];
        }
        // cookie
        if (!empty($_COOKIE[I18N_COOKIE]) && in_array((string)$_COOKIE[I18N_COOKIE], I18N_ALLOWED, true)) {
            $_SESSION['lang'] = (string)$_COOKIE[I18N_COOKIE];
            return (string)$_COOKIE[I18N_COOKIE];
        }
        // böngésző Accept-Language
        if (!empty($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
            $al = strtolower((string)$_SERVER['HTTP_ACCEPT_LANGUAGE']);
            foreach (I18N_ALLOWED as $code) {
                if (strpos($al, $code) === 0 || preg_match('~\b'.$code.'\b~', $al)) {
                    $_SESSION['lang'] = $code;
                    return $code;
                }
            }
        }
        $_SESSION['lang'] = I18N_DEFAULT;
        return I18N_DEFAULT;
    }
}

/**
 * Beépített (fallback) fordítások – csak ha a /lang/<code>.php nem tartalmazza a kulcsot.
 * EN és DE biztosan van; HU csak kényelmi fallback (nem része az I18N_ALLOWED-nak).
 */
if (!function_exists('i18n_builtin_translations')) {
    function i18n_builtin_translations(string $lang): array {
        $en = [
            // --- ESRS export modul (UI gombok) ---
            'esrs.export_title'    => 'ESRS E1 – Exports',
            'esrs.period_from'     => 'Period start',
            'esrs.period_to'       => 'Period end',
            'esrs.apply'           => 'Apply',
            'esrs.download_html'   => 'Download: HTML',
            'esrs.download_pdf'    => 'Download: PDF',
            'esrs.download_csv'    => 'Download: CSV',
            'esrs.hint_autoperiod' => 'If you leave the dates empty, the system will automatically determine the period based on available data.',

            // --- ESRS jelentésben használt kulcsok ---
            'title'           => 'ESRS E1 – Greenhouse Gas (GHG) Report',
            'summary'         => 'Summary',
            'period'          => 'Reporting period',
            'generated_at'    => 'Generated at',
            'org'             => 'Organisation',
            'total'           => 'Total CO₂e',
            'scope_breakdown' => 'Scope breakdown',
            'intensity'       => 'Intensity indicators',
            'kg_per_revenue'  => 'kgCO₂e / revenue',
            'kg_per_m2'       => 'kgCO₂e / m²',
            'kg_per_unit'     => 'kgCO₂e / product',
            'efs'             => 'Emission factor sources',
            'data_lineage'    => 'Data lineage & audit trail',
            'na'              => 'N/A',
            'S1'              => 'Scope 1 (direct)',
            'S2'              => 'Scope 2 (purchased energy)',
            'S3'              => 'Scope 3 (other indirect)',
            'value'           => 'Value',
            'unit'            => 'Unit',
        ];

        $de = [
            // --- ESRS export modul (UI gombok) ---
            'esrs.export_title'    => 'ESRS E1 – Exporte',
            'esrs.period_from'     => 'Zeitraum Beginn',
            'esrs.period_to'       => 'Zeitraum Ende',
            'esrs.apply'           => 'Anwenden',
            'esrs.download_html'   => 'Download: HTML',
            'esrs.download_pdf'    => 'Download: PDF',
            'esrs.download_csv'    => 'Download: CSV',
            'esrs.hint_autoperiod' => 'Wenn Sie die Daten leer lassen, bestimmt das System den Zeitraum automatisch anhand der verfügbaren Daten.',

            // --- ESRS Berichtsschlüssel ---
            'title'           => 'ESRS E1 – Treibhausgas-(THG)-Bericht',
            'summary'         => 'Zusammenfassung',
            'period'          => 'Berichtszeitraum',
            'generated_at'    => 'Erstellt am',
            'org'             => 'Organisation',
            'total'           => 'Gesamt-CO₂e',
            'scope_breakdown' => 'Scope-Aufschlüsselung',
            'intensity'       => 'Intensitätsindikatoren',
            'kg_per_revenue'  => 'kgCO₂e / Umsatz',
            'kg_per_m2'       => 'kgCO₂e / m²',
            'kg_per_unit'     => 'kgCO₂e / Produkt',
            'efs'             => 'Emissionsfaktor-Quellen',
            'data_lineage'    => 'Datenherkunft & Audit-Trail',
            'na'              => 'N/V',
            'S1'              => 'Scope 1 (direkt)',
            'S2'              => 'Scope 2 (eingekaufte Energie)',
            'S3'              => 'Scope 3 (sonstige indirekte)',
            'value'           => 'Wert',
            'unit'            => 'Einheit',
        ];

        // opcionális HU fallback – nem szükséges a UI-hoz, de hasznos fejlesztés közben
        $hu = [
            'esrs.export_title'    => 'ESRS E1 – Exportok',
            'esrs.period_from'     => 'Időszak kezdete',
            'esrs.period_to'       => 'Időszak vége',
            'esrs.apply'           => 'Alkalmaz',
            'esrs.download_html'   => 'Letöltés: HTML',
            'esrs.download_pdf'    => 'Letöltés: PDF',
            'esrs.download_csv'    => 'Letöltés: CSV',
            'esrs.hint_autoperiod' => 'Ha üresen hagyod a dátumokat, a rendszer a rendelkezésre álló adatokból állapítja meg az időszakot.',

            'title'           => 'ESRS E1 – Üvegházhatású gázok jelentés',
            'summary'         => 'Összefoglaló',
            'period'          => 'Jelentési időszak',
            'generated_at'    => 'Generálás ideje',
            'org'             => 'Szervezet',
            'total'           => 'Összes CO₂e',
            'scope_breakdown' => 'Scope bontás',
            'intensity'       => 'Intenzitási mutatók',
            'kg_per_revenue'  => 'kgCO₂e / árbevétel',
            'kg_per_m2'       => 'kgCO₂e / m²',
            'kg_per_unit'     => 'kgCO₂e / termék',
            'efs'             => 'Emissziós faktor források',
            'data_lineage'    => 'Adat-eredet és módosítási napló',
            'na'              => 'N/A',
            'S1'              => 'Scope 1 (közvetlen)',
            'S2'              => 'Scope 2 (vásárolt energia)',
            'S3'              => 'Scope 3 (egyéb közvetett)',
            'value'           => 'Érték',
            'unit'            => 'Egység',
        ];

        if ($lang === 'de') return $de;
        if ($lang === 'en') return $en;

        // nem támogatott UI-nyelv esetén (pl. fejlesztői HU) – angol + hu fallback
        return $hu + $en;
    }
}

if (!function_exists('i18n_load')) {
    function i18n_load(): array {
        static $loaded = null;
        if ($loaded !== null) return $loaded;

        $lang = i18n_detect_lang();
        $file = BASE_PATH . '/lang/' . $lang . '.php';
        $fallback = BASE_PATH . '/lang/' . I18N_DEFAULT . '.php';

        /** @noinspection PhpIncludeInspection */
        $fromFile = is_file($file) ? (require $file) : (is_file($fallback) ? require $fallback : []);
        if (!is_array($fromFile)) $fromFile = [];

        // beépített ESRS-kulcsok (csak a hiányzókat pótoljuk)
        $builtin = i18n_builtin_translations($lang);
        // ha valami még így is hiányzik, essünk vissza az angolra
        $builtinEn = i18n_builtin_translations('en');

        // merge sorrend: file elsőbbség, majd builtin(lang), végül builtin(en)
        $loaded = $fromFile + $builtin + $builtinEn;

        return $loaded;
    }
}

/**
 * FONTOS: t() guard alatt, hogy elkerüljük a "Cannot redeclare t()" hibát,
 * ha más modul is definiálna fordítót.
 */
if (!function_exists('t')) {
    function t(string $key, array $vars = []): string {
        static $L = null;
        if ($L === null) { $L = i18n_load(); }
        $text = $L[$key] ?? $key;
        foreach ($vars as $k => $v) {
            $text = str_replace('{{'.$k.'}}', (string)$v, $text);
        }
        return $text;
    }
}

if (!function_exists('lang_url')) {
    function lang_url(string $code): string {
        $q = $_GET;
        $q['lang'] = $code;
        $self = (string)($_SERVER['PHP_SELF'] ?? '');
        $qs   = http_build_query($q);
        return htmlspecialchars($self . ($qs ? ('?'.$qs) : ''), ENT_QUOTES, 'UTF-8');
    }
}
