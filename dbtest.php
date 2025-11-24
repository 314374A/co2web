<?php
// 1. Betöltjük a config.php fájlt, amiben a DB beállításaid vannak
require __DIR__ . '/config.php';

// 2. Megpróbálunk kapcsolódni az adatbázishoz PDO-val
try {
    // A PDO osztály létrehoz egy kapcsolatot az adatbázissal
    // Paraméterek: DSN (host+dbname+charset), user, password
    $pdo = new PDO(DB_DSN, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, // hibakezelés: dobjon kivételt
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC // adatok lekérdezése asszociatív tömbként
    ]);

    // 3. Ha sikerült a kapcsolat, ezt írjuk ki:
    echo "<h2 style='color:green'>✅ Kapcsolódás sikeres az adatbázishoz: " . DB_NAME . "</h2>";
} catch (Exception $e) {
    // 4. Ha hiba történt, elkapjuk és kiírjuk a hibaüzenetet
    echo "<h2 style='color:red'>❌ Hiba történt: " . htmlspecialchars($e->getMessage()) . "</h2>";
}
