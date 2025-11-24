Write-Output "== Cookie cleanup started =="

$patterns = @(
  'klaro\.min\.css',
  'klaro-no-css\.min\.js',
  'cookie-consent\.js',
  'cookieconsent\.js',
  'cookieconsent\.css',
  'cookie-consent-root'
)

$files = Get-ChildItem -Recurse -Include *.php,*.html,*.htm,*.twig -File

foreach ($f in $files) {
  $content = Get-Content -Raw -LiteralPath $f.FullName
  $new = $content
  foreach ($p in $patterns) { $new = $new -replace $p, '' }
  $new = $new -replace 'klaro\.show\(\)', 'showCookieSettings()'
  if ($new -ne $content) {
    Set-Content -LiteralPath $f.FullName -Value $new -NoNewline
    Write-Output "Cleaned: $($f.FullName)"
  }
}

# régi fájlok törlése
$del = @(
  "public/js/cookie-consent.js",
  "public/assets/cookieconsent.js",
  "public/assets/cookieconsent.css"
)
foreach ($d in $del) { if (Test-Path $d) { Remove-Item -Force $d; Write-Output "Deleted: $d" } }

# összefoglaló
Write-Output "`n== Scan summary =="
$found = Select-String -Path (Get-ChildItem -Recurse -File).FullName -Pattern "klaro|cookieconsent|cookie-consent" -ErrorAction SilentlyContinue
if ($found) { $found | ForEach-Object { Write-Output ($_.Path + ": " + $_.Line.Trim()) } }
else { Write-Output "✅ Clean, no Klaro or old consent code found." }

Write-Output "`n== Done =="
