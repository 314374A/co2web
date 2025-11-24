<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/bootstrap.php';
$pageTitle = 'Datenschutzerklärung · ' . SITE_NAME;
require __DIR__ . '/_header.php';
?>
<article class="doc" style="max-width:980px;margin:2rem auto;padding:1.5rem;line-height:1.6;">
  <h1>Datenschutzerklärung</h1>
  <p><em>Zuletzt aktualisiert:</em> <?= date('Y-m-d') ?></p>

  <h2>1. Verantwortlicher</h2>
  <p>
    <strong>Website / Projekt:</strong> <?= htmlspecialchars(SITE_NAME) ?><br>
    <strong>Verantwortliche Person / Unternehmen:</strong> **** [IHR NAME ODER UNTERNEHMEN]<br>
    <strong>Anschrift:</strong> **** [STRAßE UND HAUSNUMMER, PLZ ORT, LAND]<br>
    <strong>E-Mail:</strong> **** [IHR KONTAKT-E-MAIL]
  </p>

  <h2>2. Zweck und Geltungsbereich</h2>
  <p>
    Diese Datenschutzerklärung informiert über die Verarbeitung personenbezogener Daten gemäß
    <strong>DSGVO</strong>, <strong>BDSG</strong> und <strong>TTDSG</strong>.
    Sie gilt für die Nutzung dieser Web-Applikation, einschließlich aller Unterseiten und Online-Dienste.
  </p>

  <h2>3. Arten verarbeiteter Daten</h2>
  <ul>
    <li>Bestands- und Stammdaten (Name, E-Mail, Unternehmensangaben)</li>
    <li>Nutzungs- und Metadaten (IP-Adresse, User-Agent, Zugriffszeiten, Logfiles)</li>
    <li>Authentifizierungs- und Sicherheitsdaten (Login-Events, CSRF, 2FA „trusted device“)</li>
    <li>Kommunikationsdaten (Support, Kontaktformulare, Newsletter-Opt-in)</li>
    <li>Cookies und ähnliche Technologien gem. TTDSG §25</li>
  </ul>

  <h2>4. Zwecke & Rechtsgrundlagen</h2>
  <p>
    Die Verarbeitung personenbezogener Daten erfolgt ausschließlich auf einer der in Art. 6 Abs. 1 DSGVO genannten Rechtsgrundlagen.
    Nachfolgend sind die Zwecke unserer Verarbeitung und die jeweils einschlägige Rechtsgrundlage mit kurzer Erläuterung dargestellt:
  </p>

  <table style="width:100%;border-collapse:collapse;">
    <thead>
      <tr>
        <th style="text-align:left;padding:8px;border-bottom:2px solid #888;">Zweck</th>
        <th style="text-align:left;padding:8px;border-bottom:2px solid #888;">Rechtsgrundlage & Bedeutung</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td style="padding:8px;border-bottom:1px solid #333;">
          Bereitstellung des SaaS-Dienstes (Account, Authentifizierung, Nutzerverwaltung)
        </td>
        <td style="padding:8px;border-bottom:1px solid #333;">
          <strong>Art. 6 Abs. 1 lit. b DSGVO – Vertragserfüllung:</strong><br>
          Die Verarbeitung ist erforderlich, um den Vertrag mit Ihnen zu erfüllen oder vorvertragliche Maßnahmen durchzuführen,
          z.&nbsp;B. zur Erstellung eines Benutzerkontos oder zur Nutzung der Plattformfunktionen.
        </td>
      </tr>

      <tr>
        <td style="padding:8px;border-bottom:1px solid #333;">
          Sicherheit, Betrugsprävention und Protokollierung (z.&nbsp;B. Login-Versuche, 2FA, Serverlogs)
        </td>
        <td style="padding:8px;border-bottom:1px solid #333;">
          <strong>Art. 6 Abs. 1 lit. f DSGVO – Berechtigtes Interesse:</strong><br>
          Wir verarbeiten Daten zur Aufrechterhaltung der IT-Sicherheit, zur Fehleranalyse und zum Schutz unserer Systeme
          vor unberechtigten Zugriffen. Unser berechtigtes Interesse liegt in der sicheren und stabilen Bereitstellung des Dienstes.
        </td>
      </tr>

      <tr>
        <td style="padding:8px;border-bottom:1px solid #333;">
          Support & Kommunikation (z.&nbsp;B. Anfragen über Kontaktformular oder E-Mail)
        </td>
        <td style="padding:8px;border-bottom:1px solid #333;">
          <strong>Art. 6 Abs. 1 lit. b und f DSGVO – Vertrag / berechtigtes Interesse:</strong><br>
          Ihre Angaben werden verarbeitet, um Ihre Anfrage zu beantworten oder Support zu leisten.
          Wenn kein Vertrag besteht, beruht die Verarbeitung auf unserem berechtigten Interesse an effizienter Kommunikation.
        </td>
      </tr>

      <tr>
        <td style="padding:8px;border-bottom:1px solid #333;">
          Analyse & Marketing (z.&nbsp;B. Google Analytics, Meta Pixel, YouTube-Einbettungen)
        </td>
        <td style="padding:8px;border-bottom:1px solid #333;">
          <strong>Art. 6 Abs. 1 lit. a DSGVO – Einwilligung:</strong><br>
          Diese Daten werden nur mit Ihrer ausdrücklichen Zustimmung erhoben.
          Die Einwilligung ist freiwillig und kann jederzeit widerrufen werden.
          Sie dient der Verbesserung unserer Dienste und dem zielgerichteten Marketing.
        </td>
      </tr>

      <tr>
        <td style="padding:8px;border-bottom:1px solid #333;">
          Newsletter oder Informationsversand (z.&nbsp;B. über Mailtrap oder andere E-Mail-Dienste)
        </td>
        <td style="padding:8px;border-bottom:1px solid #333;">
          <strong>Art. 6 Abs. 1 lit. a DSGVO – Einwilligung:</strong><br>
          Die Anmeldung erfolgt nur mit Ihrer vorherigen Zustimmung.
          Sie können Ihre Einwilligung jederzeit über den Abmeldelink im Newsletter widerrufen.
        </td>
      </tr>

      <tr>
        <td style="padding:8px;border-bottom:1px solid #333;">
          Gesetzliche Verpflichtungen / Archivierung (z.&nbsp;B. Rechnungsdaten, Nachweispflichten)
        </td>
        <td style="padding:8px;border-bottom:1px solid #333;">
          <strong>Art. 6 Abs. 1 lit. c DSGVO – Rechtliche Verpflichtung:</strong><br>
          Die Verarbeitung ist erforderlich, um gesetzlichen Aufbewahrungspflichten nachzukommen,
          beispielsweise steuer- oder handelsrechtlichen Vorschriften.
        </td>
      </tr>
    </tbody>
  </table>

  <p style="margin-top:1rem;">
    <strong>Erläuterung der Rechtsgrundlagen (Art. 6 Abs. 1 DSGVO):</strong><br>
    a) Einwilligung – freiwillige Zustimmung des Nutzers<br>
    b) Vertragserfüllung – erforderlich für Nutzung oder Registrierung<br>
    c) Rechtliche Verpflichtung – gesetzlich vorgeschriebene Verarbeitung<br>
    f) Berechtigtes Interesse – legitime, verhältnismäßige Zwecke (z.&nbsp;B. Sicherheit, Wartung, Statistik)
  </p>

  <h2>5. Cookies & Einwilligung</h2>
  <p>
    Technisch notwendige Cookies setzen wir ohne Einwilligung. Nicht-notwendige Cookies (Analyse, Marketing, Einbettungen)
    setzen wir nur nach Ihrer Zustimmung über das Tool <strong>Cookie-Einstellungen</strong>.
    Details finden Sie in unserer <a href="<?= $PUBLIC_BASE ?>/cookie-policy.php">Cookie-Richtlinie</a>.
    Sie können Ihre Auswahl jederzeit ändern: <a href="#" onclick="showCookieSettings();return false;">Cookie-Einstellungen öffnen</a>.
  </p>

  <h2>6. Eingesetzte Dienste / Dritte</h2>
  <ul>
    <li>Google Analytics — **** [OPTION JA/NEIN]</li>
    <li>YouTube-Einbettungen — **** [OPTION JA/NEIN]</li>
    <li>Meta / Facebook Pixel — **** [OPTION JA/NEIN]</li>
    <li>Newsletter-Dienst (z. B. Mailtrap / MailerLite) — **** [OPTION JA/NEIN]</li>
    <li>reCAPTCHA — **** [OPTION JA/NEIN]</li>
    <li>Google Fonts CDN — **** [OPTION JA/NEIN]</li>
    <li>Hosting-Provider: **** [IHR HOSTING-ANBIETER]</li>
  </ul>

  <h2>7. Speicherdauer</h2>
  <ul>
    <li>Accountdaten: bis zur Kontolöschung, danach gemäß gesetzlichen Fristen.</li>
    <li>Sicherheits-/Logdaten: typischerweise 6–12 Monate.</li>
    <li>Einwilligungen (Cookie-Einstellungen): bis zu 180 Tage oder gesetzliche Nachweis-Dauer.</li>
  </ul>

  <h2>8. Drittlandübermittlungen</h2>
  <p>
    Übermittlungen außerhalb des EWR erfolgen nur mit Angemessenheitsbeschluss oder geeigneten Garantien (SCC, Data Privacy Framework)
    und nur, wenn Sie zugestimmt haben.
  </p>

  <h2>9. Betroffenenrechte</h2>
  <ul>
    <li>Auskunft, Berichtigung, Löschung, Einschränkung, Datenübertragbarkeit</li>
    <li>Widerspruch (insb. bei berechtigtem Interesse), Widerruf von Einwilligungen</li>
    <li>Beschwerderecht bei der Aufsichtsbehörde</li>
  </ul>
  <p>Kontakt zur Ausübung Ihrer Rechte: <a href="mailto:**** [IHR KONTAKT-E-MAIL]">**** [IHR KONTAKT-E-MAIL]</a></p>

  <h2>10. Aufsichtsbehörde</h2>
  <p>
    Zuständige Landesdatenschutzbehörde Ihres Bundeslandes, z.&nbsp;B.:<br>
    <strong>Der Berliner Beauftragte für Datenschutz und Informationsfreiheit</strong> – 
    <a href="https://www.datenschutz-berlin.de/" target="_blank" rel="noopener">www.datenschutz-berlin.de</a>
  </p>

  <h2>11. Änderungen</h2>
  <p>
    Wir behalten uns vor, diese Erklärung bei Bedarf zu aktualisieren.
    Die aktuelle Fassung finden Sie jederzeit auf dieser Seite.
  </p>

  <hr>
  <p><small>Bitte ersetzen Sie alle mit **** markierten Platzhalter vor Veröffentlichung.</small></p>
</article>
<?php require __DIR__ . '/_footer.php'; ?>
