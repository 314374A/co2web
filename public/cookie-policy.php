<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/bootstrap.php';
$pageTitle = 'Cookie-Richtlinie · ' . SITE_NAME;
require __DIR__ . '/_header.php';
?>
<article class="doc" style="max-width:980px;margin:2rem auto;padding:1.5rem;line-height:1.6;">
  <h1>Cookie-Richtlinie</h1>
  <p><em>Zuletzt aktualisiert:</em> <?= date('Y-m-d') ?></p>

  <h2>1. Grundlagen</h2>
  <p>Diese Richtlinie erklärt den Einsatz von Cookies gemäß <strong>TTDSG §25</strong> und der <strong>DSGVO</strong>.</p>

  <h2>2. Kategorien</h2>
  <ul>
    <li><strong>Notwendig:</strong> Session/CSRF (z. B. <code>PHPSESSID</code>, <code>XSRF-TOKEN</code>)</li>
    <li><strong>Funktional:</strong> Einbettungen/Komfort (z. B. YouTube)</li>
    <li><strong>Analyse:</strong> Nutzungsstatistik (z. B. Google Analytics)</li>
    <li><strong>Marketing:</strong> Werbung/Tracking (z. B. Meta Pixel)</li>
  </ul>

  <h2>3. Einwilligung</h2>
  <p>Nicht-notwendige Cookies setzen wir erst nach Einwilligung über das CMP Cookie-Einstellungen. Einstellungen ändern:
    <a href="#" onclick="showCookieSettings();return false;">Cookie-Einstellungen öffnen</a>.
  </p>

  <h2>4. Dienste & Cookies (Beispiele)</h2>
  <table style="width:100%;border-collapse:collapse">
    <thead><tr><th style="text-align:left;padding:8px;border-bottom:1px solid #ddd">Service</th><th style="text-align:left;padding:8px;border-bottom:1px solid #ddd">Zweck</th><th style="text-align:left;padding:8px;border-bottom:1px solid #ddd">Cookie</th><th style="text-align:left;padding:8px;border-bottom:1px solid #ddd">Dauer</th></tr></thead>
    <tbody>
      <tr><td>PHP Session</td><td>Sitzung</td><td>PHPSESSID</td><td>Sitzungsende</td></tr>
      <tr><td>CSRF-Schutz</td><td>Sicherheit</td><td>XSRF-TOKEN</td><td>Stundenbereich</td></tr>
      <tr><td>Google Analytics*</td><td>Analyse</td><td>_ga, _gid, _gat</td><td>24 Std – 24 Monate</td></tr>
      <tr><td>YouTube*</td><td>Video</td><td>YSC, VISITOR_INFO1_LIVE</td><td>6 Monate</td></tr>
      <tr><td>Meta Pixel*</td><td>Marketing</td><td>_fbp, _fbc</td><td>90 Tage – 2 Jahre</td></tr>
    </tbody>
  </table>
  <p><small>* Nur nach Einwilligung.</small></p>

  <h2>5. Verwaltung</h2>
  <p>Sie können Cookies im Browser löschen/blockieren. Das Blockieren notwendiger Cookies kann die Funktion einschränken.</p>

  <h2>6. Änderungen</h2>
  <p>Wir aktualisieren diese Richtlinie bei Bedarf. Die jeweils aktuelle Fassung gilt.</p>
</article>
<?php require __DIR__ . '/_footer.php'; ?>
