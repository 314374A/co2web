<?php

require __DIR__ . '/config.php';
require __DIR__ . '/vendor/autoload.php'; // Composer autoloader

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

try {
    $mail = new PHPMailer(true);
    $mail->SMTPDebug = 2;           // részletes SMTP log
$mail->Debugoutput = 'html';    // HTML-ben írja ki

      // SMTP
    $mail->isSMTP();
    $mail->Host       = SMTP_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = SMTP_USER;
    $mail->Password   = SMTP_PASS;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS; // STARTTLS biztonság
    $mail->Port       = 587; // ez biztosan működik Mailtrapnél

    $mail->SMTPOptions = [
        'ssl' => [
            'verify_peer'       => true,
            'verify_peer_name'  => true,
            'allow_self_signed' => false,
        ]
    ];

    // Feladó/címzett
    $mail->setFrom('no-reply@co2web.local', 'CO2 Web (Test)');
    $mail->addAddress('teszt@pelda.hu', 'Teszt Címzett');
   // --- Üzenet tartalom ---
    $mail->isHTML(true);
    $mail->Subject = 'Mailtrap teszt e-mail (587 STARTTLS)';
    $mail->Body    = '<p>Ez egy <b>teszt</b> e-mail PHPMailer-rel (587 STARTTLS).</p>';
    $mail->AltBody = 'Ez egy teszt e-mail PHPMailer-rel (587 STARTTLS).';   
    // Küldés
    $mail->send();
    echo "<p style='color:green'>✅ Teszt e-mail elküldve — nézd meg a Mailtrap Inboxod.</p>";

} catch (Exception $e) {
    echo "<p style='color:red'>❌ Nem sikerült küldeni. Hiba: "
        . htmlspecialchars($mail->ErrorInfo ?: $e->getMessage())
        . "</p>";
}