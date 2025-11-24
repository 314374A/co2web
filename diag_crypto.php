<?php
require __DIR__ . '/config.php';
require __DIR__ . '/app/lib_security.php';

echo "OpenSSL loaded: " . (extension_loaded('openssl') ? 'yes' : 'no') . "<br>\n";
$enc = encrypt_secret('hello');
$dec = decrypt_secret($enc);
echo "Roundtrip OK: " . ($dec === 'hello' ? 'yes' : 'NO') . "<br>\n";
