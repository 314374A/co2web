<?php
declare(strict_types=1);

/**
 * Egyszerű validációs segédfüggvények.
 * Minden függvény csak egyszer definiálódik.
 */

if (defined('LIB_VALIDATION_LOADED')) { return; }
define('LIB_VALIDATION_LOADED', true);

// --- EMAIL VALIDATION ---
if (!function_exists('is_valid_email')) {
    function is_valid_email(string $email): bool {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
}

// --- USERNAME VALIDATION ---
if (!function_exists('is_valid_username')) {
    function is_valid_username(string $u): bool {
        $len = strlen($u);
        if ($len < 3 || $len > 50) return false;
        return (bool)preg_match('/^[A-Za-z0-9._-]+$/', $u);
    }
}

// --- PASSWORD VALIDATION ---
if (!function_exists('is_valid_password')) {
    function is_valid_password(string $p): bool {
        // minimum 8 karakter, kis+NAGY+szám+spec
        return (bool)preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^\w\s]).{8,}$/', $p);
    }
}

// --- POSTAL CODE VALIDATION (általános) ---
if (!function_exists('is_valid_zip')) {
    function is_valid_zip(string $z): bool {
        return (bool)preg_match('/^[0-9A-Za-z\- ]{3,10}$/', $z);
    }
}
// --- SIMPLE SANITIZER ---
if (!function_exists('clean')) {
    function clean(?string $v): string {
        return htmlspecialchars(trim((string)$v), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
