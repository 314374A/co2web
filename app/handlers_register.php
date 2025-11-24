<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/lib_security.php';
require __DIR__ . '/lib_validation.php';

$route = 'register';
$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

/** Rate limit: max 5 sikertelen / 10 perc */
if (too_many_attempts($pdo, $route, $ip, 600, 5)) {
  record_attempt($pdo, $route, $ip, false);
  exit('Korlátozás: próbáld újra később.');
}

/** CSRF */
if (!verify_csrf('register', $_POST['csrf'] ?? null)) {
  record_attempt($pdo, $route, $ip, false);
  exit('Érvénytelen munkamenet. Frissítsd az oldalt és próbáld újra.');
}

/** Honeypot + időküszöb */
if (!anti_bot_ok($_POST)) {
  record_attempt($pdo, $route, $ip, false);
  exit('Hiba történt a beküldés során.');
}

/** Mezők */
$name = clean($_POST['name'] ?? '');
$email= clean($_POST['email'] ?? '');
$pass = (string)($_POST['password'] ?? '');

/** Validáció */
$errors = [];
if ($name === '' || mb_strlen($name) > 100) $errors[] = 'Adj meg érvényes nevet.';
if (!is_valid_email($email))             $errors[] = 'Adj meg érvényes e-mail címet.';
if (!is_valid_password($pass))           $errors[] = 'A jelszó túl rövid (min. 8).';

if ($errors) {
  record_attempt($pdo, $route, $ip, false);
  exit(implode("<br>", $errors));
}

/** E-mail egyediség */
$stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
$stmt->execute([$email]);
if ($stmt->fetch()) {
  record_attempt($pdo, $route, $ip, false);
  exit('Ez az e-mail már regisztrálva van.');
}

/** Mentés */
$hash = hash_password($pass);
$stmt = $pdo->prepare("INSERT INTO users (name, email, password_hash, is_active, created_at) VALUES (?, ?, ?, 1, NOW())");
$stmt->execute([$name, $email, $hash]);

record_attempt($pdo, $route, $ip, true);

/** Átirányítás */
header('Location: ' . SITE_URL . '/public/login.php?msg=registered');
exit;
