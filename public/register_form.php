<?php
declare(strict_types=1);

// Betöltünk mindent (config, autoload, security, stb.)
require_once __DIR__ . '/../app/bootstrap.php';

// CSRF + timestamp a formhoz
$form   = 'register';
$csrf   = csrf_token($form);
$formTs = time();

// közös fejléc + menü
require __DIR__ . '/_header.php';
?>

<!-- 1) Külső lib CSS -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/intl-tel-input@19.5.7/build/css/intlTelInput.css">

<!-- 2) SAJÁT oldalstílus (UTOLJÁRA, figyelj: css/style.css, nem public/css!) -->
<link rel="stylesheet" href="css/style.css">

<!-- Külső JS könyvtár -->
<script src="https://cdn.jsdelivr.net/npm/intl-tel-input@19.5.7/build/js/intlTelInput.min.js"></script>

<div class="page-wrap">
  <h1>Create your account</h1>

  <div class="toolbar">
    <span>Theme:</span>
    <select id="themeSel">
      <option value="default">Blue (default)</option>
      <option value="violet">Violet</option>
      <option value="emerald">Emerald</option>
      <option value="orange">Orange</option>
    </select>
  </div>

  <?php $SITE = rtrim(SITE_URL, '/'); ?>
  <form method="post" action="<?= $SITE ?>/public/register.php" id="regForm" novalidate>
    <!-- 🔐 SECURITY HIDDEN FIELDS -->
    <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf, ENT_QUOTES) ?>">
    <input type="hidden" name="form_ts" value="<?= (int)$formTs ?>">

    <!-- 🕳️ Honeypot (helperrel is lehetne, de így is jó) -->
    <div class="hp-wrap">
      <label>Website</label>
      <input name="website" autocomplete="off">
    </div>

    <label>Username
      <input name="username" required minlength="3" maxlength="50" autocomplete="username" placeholder="Your username">
    </label>

    <label>Full name
      <input name="full_name" required minlength="3" maxlength="100" autocomplete="name" placeholder="First and last name">
    </label>

    <div class="row">
      <div>
        <label>Email
          <input name="email" type="email" required autocomplete="email" placeholder="you@example.com">
        </label>
      </div>
      <div>
        <label>Confirm email
          <input name="email2" type="email" required autocomplete="email" placeholder="Repeat your email">
        </label>
      </div>
    </div>

    <label>Phone
      <input name="phone" id="phone" required placeholder="+1 202 555 0143" autocomplete="tel">
      <input type="hidden" name="phone_e164" id="phone_e164">
      <div class="hint">Use international format (e.g. +49 160 1234567). The flag picker supports all countries.</div>
    </label>

    <label>Street and house number
      <input name="street" required maxlength="120" autocomplete="address-line1" placeholder="Street 12/b">
    </label>

    <div class="row">
      <div class="suggestions">
        <label>City
          <input name="city" id="city" required maxlength="80" autocomplete="address-level2" placeholder="Start typing your city…">
        </label>
        <div id="cityDropdown" class="dropdown" style="display:none" role="listbox" aria-label="City suggestions"></div>
      </div>
      <div>
        <label>ZIP / Postal code
          <input name="zip" required pattern="^[0-9A-Za-z\- ]{3,10}$" autocomplete="postal-code" placeholder="e.g. 10115">
        </label>
      </div>
    </div>

    <label>Country
      <select name="country" id="country" required autocomplete="country-name">
        <option value="">Select your country</option>
      </select>
    </label>

    <div class="row">
      <div>
        <label>Password
          <input name="password" id="password" type="password" required minlength="8"
                 pattern="^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^\w\s]).{8,}$"
                 autocomplete="new-password" placeholder="At least 8 characters">
        </label>
        <div class="hint">Must contain lower + upper case, a number and a special character.</div>
      </div>
      <div>
        <label>Confirm password
          <input name="password2" id="password2" type="password" required minlength="8" autocomplete="new-password" placeholder="Repeat password">
        </label>
      </div>
    </div>

    <label class="tos">
      <input type="checkbox" name="tos" required>
      <span>I accept the Terms of Service</span>
    </label>

    <button type="submit">Create account</button>
    <div id="cErr" class="err" hidden></div>
  </form>
</div> <!-- ✅ itt zárul a page-wrap -->

<script>
  // --- Countries dropdown ---
  (async function loadCountries(){
    try{
      const res = await fetch('../data/countries.json');
      if(!res.ok) return;
      const countries = await res.json();
      const sel = document.getElementById('country');
      for(const c of countries){
        const opt = document.createElement('option');
        opt.value = c.code;
        opt.textContent = c.name;
        sel.appendChild(opt);
      }
    }catch(e){}
  })();

  // --- City autocomplete (../cities.php) ---
  const cityInput = document.getElementById('city');
  const dd = document.getElementById('cityDropdown');
  let lastQuery = '';
  let hideTimer = null;

  cityInput.addEventListener('input', async () => {
    const q = cityInput.value.trim();
    if (q.length < 2) { dd.style.display='none'; return; }
    lastQuery = q;
    try {
      const res = await fetch('../cities.php?q=' + encodeURIComponent(q));
      if (!res.ok) throw new Error('Network error');
      const items = await res.json();
      if (lastQuery !== q) return;
      if (!items.length) { dd.style.display='none'; return; }
      dd.innerHTML = items.map(c => `<div data-val="${c.replaceAll('"','&quot;')}">${c}</div>`).join('');
      dd.style.display = 'block';
    } catch (err) {
      dd.style.display = 'none';
    }
  });

  dd.addEventListener('click', (ev) => {
    const item = ev.target.closest('div[data-val]');
    if (!item) return;
    cityInput.value = item.dataset.val;
    dd.style.display = 'none';
  });

  document.addEventListener('click', (e) => {
    if (!e.target.closest('.suggestions')) dd.style.display = 'none';
  });
  cityInput.addEventListener('blur', () => {
    hideTimer = setTimeout(() => { dd.style.display='none'; }, 150);
  });
  cityInput.addEventListener('focus', () => {
    if (hideTimer) clearTimeout(hideTimer);
  });

  // --- intl-tel-input init + submit validáció ---
  const f     = document.getElementById('regForm');
  const cErr  = document.getElementById('cErr');
  const phoneInput = document.getElementById('phone');
  const phoneE164  = document.getElementById('phone_e164');

  const iti = window.intlTelInput(phoneInput, {
    initialCountry: "auto",
    separateDialCode: true,
    utilsScript: "https://cdn.jsdelivr.net/npm/intl-tel-input@19.5.7/build/js/utils.js"
  });

  const countrySel = document.getElementById('country');
  if (countrySel) {
    countrySel.addEventListener('change', () => {
      if (countrySel.value) iti.setCountry(countrySel.value.toLowerCase());
    });
  }

  f.addEventListener('submit', (e) => {
    cErr.hidden = true;
    cErr.textContent = '';

    const email  = f.email.value.trim();
    const email2 = f.email2.value.trim();
    if (email !== email2) {
      e.preventDefault();
      cErr.textContent = 'Emails do not match.';
      cErr.hidden = false;
      f.email.focus();
      return;
    }

    const p1 = f.password.value;
    const p2 = f.password2.value;
    if (p1 !== p2) {
      e.preventDefault();
      cErr.textContent = 'Passwords do not match.';
      cErr.hidden = false;
      f.password.focus();
      return;
    }

    if (!iti.isValidNumber()) {
      e.preventDefault();
      cErr.textContent = 'Please enter a valid phone number.';
      cErr.hidden = false;
      phoneInput.focus();
      return;
    }

    phoneE164.value = iti.getNumber(); // +E164
  });

  // --- Theme switcher ---
  const sel = document.getElementById('themeSel');
  const saved = localStorage.getItem('co2_theme');
  if (saved && saved !== 'default') document.documentElement.setAttribute('data-theme', saved);
  if (saved) sel.value = saved;
  sel.addEventListener('change', () => {
    const v = sel.value;
    if (v === 'default') {
      document.documentElement.removeAttribute('data-theme');
    } else {
      document.documentElement.setAttribute('data-theme', v);
    }
    localStorage.setItem('co2_theme', v);
  });
</script>

<?php
// közös lábléc
require __DIR__ . '/_footer.php';
