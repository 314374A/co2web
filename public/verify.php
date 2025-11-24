<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/bootstrap.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// --- token ellenőrzés ---
$rawToken = $_GET['token'] ?? '';
if (!is_string($rawToken) || !preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
    http_response_code(400);
    exit('❌ Invalid or missing verification token.');
}
$token = $rawToken;

try {
    // token keresése
    $stmt = $pdo->prepare('SELECT user_id, expires_at FROM email_verifications WHERE token = ? LIMIT 1');
    $stmt->execute([$token]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        http_response_code(400);
        exit('❌ Invalid or expired verification link.');
    }

    // érvényesség ellenőrzése
    if (strtotime((string)$row['expires_at']) < time()) {
        $pdo->prepare('DELETE FROM email_verifications WHERE token = ?')->execute([$token]);
        http_response_code(400);
        exit('❌ This verification link has expired.');
    }

    $uid = (int)$row['user_id'];

    // felhasználó aktiválása (feltételez: users.email_verified TINYINT(1), users.verified_at DATETIME)
    $pdo->prepare('UPDATE users SET email_verified = 1, verified_at = NOW() WHERE id = ?')->execute([$uid]);
    $pdo->prepare('DELETE FROM email_verifications WHERE user_id = ?')->execute([$uid]);

    $loginUrl = rtrim((string)SITE_URL, '/') . '/public/login.php';

    echo "<h2 style='color:#4CAF50;margin-top:24px'>✅ Email successfully verified!</h2>";
    echo "<p>You can now <a href='" . htmlspecialchars($loginUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "' style='color:#2196F3;'>log in</a>.</p>";
} catch (Throwable $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit('❌ Server error. Please try again later.');
}
