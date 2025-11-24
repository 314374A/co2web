<?php
// public/_footer.php — Single-screen cookie modal (EN), dark/blue/green theme
?>
</main>

<!-- Cookie Consent (single screen) -->
<div id="cookie-modal" class="cookie-modal" hidden aria-modal="true" role="dialog" style="display:none">
  <div class="cookie-dialog" role="document" aria-labelledby="cookie-title">
    <h2 id="cookie-title" class="cookie-title">Cookies & Privacy</h2>

    <details class="policy-details">
      <summary class="policy-summary">Full privacy policy</summary>
      <div class="policy-box">
        <?php
          $policy = __DIR__ . '/partials/policy_content.html';
          if (is_file($policy)) { readfile($policy); }
          else { echo '<p><em>Policy file missing: public/partials/policy_content.html</em></p>'; }
        ?>
      </div>
    </details>

    <ul class="prefs">
      <li class="pref-row pref-locked">
        <div class="pref-text">
          <div class="pref-title">Essential cookies (required)</div>
          <div class="pref-desc">Session / CSRF / Security</div>
        </div>
        <label class="switch">
          <input type="checkbox" checked disabled>
          <span class="track"></span>
        </label>
      </li>

      <li class="pref-row">
        <div class="pref-text">
          <div class="pref-title">Google Analytics</div>
          <div class="pref-desc">Usage statistics (ANALYTICS)</div>
        </div>
        <label class="switch">
          <input id="cc-analytics" type="checkbox">
          <span class="track"></span>
        </label>
      </li>

      <li class="pref-row">
        <div class="pref-text">
          <div class="pref-title">YouTube embeds</div>
          <div class="pref-desc">Embedded videos (FUNCTIONAL / MARKETING)</div>
        </div>
        <label class="switch">
          <input id="cc-youtube" type="checkbox">
          <span class="track"></span>
        </label>
      </li>

      <li class="pref-row">
        <div class="pref-text">
          <div class="pref-title">Meta / Facebook Pixel</div>
          <div class="pref-desc">Advertising / conversion tracking (MARKETING)</div>
        </div>
        <label class="switch">
          <input id="cc-fbpixel" type="checkbox">
          <span class="track"></span>
        </label>
      </li>

      <li class="pref-row">
        <div class="pref-text">
          <div class="pref-title">Newsletter service (Mailtrap / MailerLite)</div>
          <div class="pref-desc">Email sign-up & campaign delivery (FUNCTIONAL)</div>
        </div>
        <label class="switch">
          <input id="cc-newsletter" type="checkbox">
          <span class="track"></span>
        </label>
      </li>

      <li class="pref-row">
        <div class="pref-text">
          <div class="pref-title">reCAPTCHA</div>
          <div class="pref-desc">Spam protection on forms (SECURITY)</div>
        </div>
        <label class="switch">
          <input id="cc-recaptcha" type="checkbox">
          <span class="track"></span>
        </label>
      </li>

      <li class="pref-row">
        <div class="pref-text">
          <div class="pref-title">Google Fonts CDN</div>
          <div class="pref-desc">Load fonts from Google (FUNCTIONAL)</div>
        </div>
        <label class="switch">
          <input id="cc-gfonts" type="checkbox">
          <span class="track"></span>
        </label>
      </li>

      <li class="pref-row info">
        <div class="pref-text">
          <div class="pref-title">Hosting provider</div>
          <div class="pref-desc">Server log files (short-lived IP), essential for operation (legitimate interest).</div>
        </div>
        <span class="chip">[YOUR HOST]</span>
      </li>

      <li class="retention">Retention: consent cookie <b>180 days</b>. Other services per their policies.</li>
    </ul>

    <div class="actions">
      <button type="button" id="cc-reject" class="btn btn-dark">Reject all</button>
      <button type="button" id="cc-save"   class="btn btn-blue" disabled aria-disabled="true">Save choices</button>
      <button type="button" id="cc-accept" class="btn btn-green">Accept all</button>
    </div>
  </div>
</div>

<style>
  :root{
    --bg:#0b0b0b; --panel:#0f172a; --panel-2:#0b1220;
    --text:#e5e7eb; --muted:#94a3b8;
    --line:#253047; --line2:#1f2937;
    --blue:#3b82f6; --green:#22c55e;
  }
  .cookie-modal{
    position:fixed; inset:0; background:rgba(0,0,0,.72);
    display:flex; align-items:center; justify-content:center;
    z-index:2147483646 !important;
  }
  .cookie-dialog{
    background:var(--bg); color:var(--text);
    width:min(980px,95%); max-height:86vh; overflow:auto;
    border:1px solid var(--line2); border-radius:16px;
    box-shadow:0 12px 48px rgba(0,0,0,.45);
    padding:18px 18px 8px; position:relative; z-index:2147483647 !important;
  }
  .cookie-title{margin:0 0 10px; color:var(--green); font-size:26px}

  .policy-details{margin:6px 0 12px}
  .policy-summary{
    display:block; padding:9px 12px; border-radius:10px;
    background:var(--panel); border:1px solid var(--line2); color:var(--text); cursor:pointer;
  }
  .policy-box{
    margin-top:8px; padding:12px; border-radius:12px;
    background:var(--panel-2); color:var(--text); border:1px solid var(--line);
    max-height:38vh; overflow:auto; font-size:14px; line-height:1.6;
  }

  .prefs{list-style:none; padding:0; margin:6px 0}
  .pref-row{ display:flex; align-items:center; justify-content:space-between;
    gap:16px; padding:12px; border-bottom:1px solid var(--line); }
  .pref-row:last-child{border-bottom:none}
  .pref-text{min-width:0}
  .pref-title{font-weight:700}
  .pref-desc{color:var(--muted); font-size:14px}
  .pref-locked .pref-title::after{content:" (required)"; color:var(--muted); font-weight:500}
  .pref-row.info .chip{ background:var(--panel); border:1px solid var(--line2); color:var(--text);
    border-radius:10px; padding:6px 10px; white-space:nowrap; }
  .retention{padding:10px 12px; color:var(--muted); font-size:14px}

  .switch{position:relative; display:inline-flex; align-items:center}
  .switch input{appearance:none; width:0; height:0; position:absolute; opacity:0}
  .track{ width:54px; height:30px; border-radius:999px; background:#374151;
    outline:1px solid var(--line2); position:relative; transition:background .2s ease; }
  .track::after{ content:""; position:absolute; top:4px; left:4px; width:22px; height:22px;
    border-radius:50%; background:#fff; box-shadow:0 1px 2px rgba(0,0,0,.35); transition:left .2s; }
  .switch input:checked + .track{ background:var(--green) }
  .switch input:checked + .track::after{ left:28px }
  .switch input:disabled + .track{ background:#4b5563; opacity:.85 }

  .actions{ position:sticky; bottom:0; padding:12px 0 6px; margin-top:6px;
    display:flex; gap:10px; justify-content:flex-end;
    background:linear-gradient(to top, var(--bg), rgba(11,11,11,0)); }
  .btn{ padding:11px 16px; border-radius:12px; border:1px solid transparent; font-weight:700; cursor:pointer; }
  .btn:hover{filter:brightness(.97)}
  .btn-blue{background:var(--blue); color:#fff}
  .btn-green{background:var(--green); color:#08110a}
  .btn-dark{background:#111827; color:#fff; border-color:var(--line2)}
  .btn:disabled{ opacity:.5; cursor:not-allowed; filter:none; pointer-events:none }
</style>

<script>
(function(){
  // Ha több példány lenne a DOM-ban, hagyd meg az utolsót:
  (function(){
    const all = document.querySelectorAll('#cookie-modal');
    if (all.length > 1) for (let i=0;i<all.length-1;i++) all[i].remove();
  })();

  const NAME = 'cookie_consent_v3';
  const DAYS = 180;

  const modal = document.getElementById('cookie-modal');
  if (!modal) return;

  // --- cookie helpers ---
  function setCookie(name, value, days){
    const d=new Date(); d.setTime(d.getTime()+days*24*60*60*1000);
    let c = name + '=' + encodeURIComponent(value) + ';expires=' + d.toUTCString() + ';path=/;SameSite=Lax';
    if (location.protocol === 'https:') c += ';Secure';
    document.cookie = c;
  }
  function getCookie(name){
    const m=document.cookie.match(new RegExp('(?:^|;\\s*)'+name.replace(/[-.*+?^${}()|[\\]\\\\]/g,'\\$&')+'=([^;]*)'));
    return m?decodeURIComponent(m[1]):null;
  }
  function save(obj){ setCookie(NAME, JSON.stringify(obj), DAYS); }
  function load(){ try{const s=getCookie(NAME); return s?JSON.parse(s):null;}catch{ return null; } }

  // --- UI refs ---
  const btnSave   = modal.querySelector('#cc-save');
  const btnAccept = modal.querySelector('#cc-accept');
  const btnReject = modal.querySelector('#cc-reject');
  const toggleIds = ['cc-analytics','cc-youtube','cc-fbpixel','cc-newsletter','cc-recaptcha','cc-gfonts'];

  // --- helpers ---
  function anyOptionalOn(){
    return toggleIds.some(id => !!modal.querySelector('#'+id)?.checked);
  }
  function setUI(c){
    toggleIds.forEach(id=>{
      const el = modal.querySelector('#'+id);
      if (el) el.checked = !!(c && c[id.replace('cc-','')]);
    });
    updateButtons();
  }
  function updateButtons(){
    const hasAny = anyOptionalOn();
    if (btnSave)   { btnSave.disabled   = !hasAny; btnSave.setAttribute('aria-disabled', String(!hasAny)); }
    if (btnAccept) { btnAccept.disabled = !hasAny; btnAccept.setAttribute('aria-disabled', String(!hasAny)); }
    if (btnReject) { btnReject.disabled = false;  btnReject.setAttribute('aria-disabled','false'); }
  }
  function stateFromUI(){
    const g = id => !!modal.querySelector('#'+id)?.checked;
    return {
      necessary:true,
      analytics : g('cc-analytics'),
      youtube   : g('cc-youtube'),
      fbpixel   : g('cc-fbpixel'),
      newsletter: g('cc-newsletter'),
      recaptcha : g('cc-recaptcha'),
      gfonts    : g('cc-gfonts'),
      ts: Date.now()
    };
  }

  // 3rd-party betöltéshez ide tegyél hookot a consentre
  function applyConsent(){}

  // --- actions ---
  function acceptAll(){
    if (btnAccept && btnAccept.disabled) return; // guard
    const c={necessary:true,analytics:true,youtube:true,fbpixel:true,newsletter:true,recaptcha:true,gfonts:true,ts:Date.now()};
    save(c); setUI(c); applyConsent(); close();
  }
  function rejectAll(){
    const c={necessary:true,analytics:false,youtube:false,fbpixel:false,newsletter:false,recaptcha:false,gfonts:false,ts:Date.now()};
    save(c); setUI(c); applyConsent(); close();
  }
  function saveChoices(){
    if (btnSave && btnSave.disabled) return; // guard
    const c=stateFromUI();
    save(c); applyConsent(); close();
  }

  // --- modal open/close ---
  function open(){
    modal.hidden=false; modal.style.display='flex';
    document.documentElement.style.overflow='hidden';
    document.body.style.overflow='hidden';
    updateButtons();
  }
  function close(){
    modal.hidden=true; modal.style.display='none';
    document.documentElement.style.overflow='';
    document.body.style.overflow='';
  }

  // --- toggle listeners -> gombállapot frissítés ---
  toggleIds.forEach(id=>{
    const el = modal.querySelector('#'+id);
    if (el){
      el.addEventListener('change', updateButtons, {capture:true});
      el.addEventListener('click',  updateButtons, {capture:true});
    }
  });

  // --- kattintás kezelők: csak közvetlen bind, nincs duplikáció ---
  if (btnAccept) btnAccept.onclick = e=>{ e.preventDefault(); acceptAll(); };
  if (btnReject) btnReject.onclick = e=>{ e.preventDefault(); rejectAll(); };
  if (btnSave)   btnSave.onclick   = e=>{ e.preventDefault(); saveChoices(); };

  // ESC: csak ha már létezik consent (ne zárja le az első megjelenést)
  document.addEventListener('keydown',(e)=>{
    if (e.key==='Escape' && load()){ e.preventDefault(); close(); }
  });

  // --- első betöltés ---
  const existing = load();
  if (existing){ setUI(existing); applyConsent(); close(); }
  else{
    toggleIds.forEach(id=>{ const x=modal.querySelector('#'+id); if (x) x.checked=false; });
    open();
  }

  // publik hook
  window.showCookieSettings = function(){ setUI(load()||{}); open(); };
})();
</script>

<!-- (opcionális) Nyelvi dropdown JS – ha használod a headerben -->
<script>
(function(){
  const dd = document.querySelector('[data-lang]');
  if(!dd) return;
  const btn = dd.querySelector('.langdd__btn');
  const menu = dd.querySelector('.langdd__menu');

  function open(){
    dd.setAttribute('aria-expanded','true');
    btn.setAttribute('aria-expanded','true');
    const first = menu.querySelector('a'); first && first.focus();
    document.addEventListener('click', onDocClick);
    document.addEventListener('keydown', onKey);
  }
  function close(){
    dd.removeAttribute('aria-expanded');
    btn.setAttribute('aria-expanded','false');
    document.removeEventListener('click', onDocClick);
    document.removeEventListener('keydown', onKey);
  }
  function toggle(){ (dd.getAttribute('aria-expanded')==='true') ? close() : open(); }
  function onDocClick(e){ if(!dd.contains(e.target)) close(); }
  function onKey(e){
    if(e.key==='Escape'){ close(); btn.focus(); }
    if(e.key==='ArrowDown' || e.key==='ArrowUp'){
      e.preventDefault();
      const items = Array.from(menu.querySelectorAll('a'));
      let i = items.indexOf(document.activeElement);
      if(i===-1) i = 0;
      i += (e.key==='ArrowDown') ? 1 : -1;
      if(i<0) i = items.length-1;
      if(i>=items.length) i = 0;
      items[i].focus();
    }
  }
  btn.addEventListener('click', toggle);
  btn.addEventListener('keydown', (e)=>{
    if(e.key==='Enter' || e.key===' ' || e.key==='ArrowDown'){ e.preventDefault(); open(); }
  });
})();
</script>

</body>
</html>
