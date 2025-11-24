<?php
// app/dashboard/modules/breakdown/view.php
declare(strict_types=1);
?>
<!-- Breakdown (click-to-open) panel – ÚJ MODUL, i18n-kompatibilis -->
<div id="breakdownPanel"
     class="bd-panel bd-collapsed"
     role="region"
     aria-label="<?= htmlspecialchars(t('bd.aria_label') ?? 'Breakdown details', ENT_QUOTES) ?>"
     style="margin-top:16px;">

  <div class="bd-head">
    <div class="bd-title">
      <strong><?= htmlspecialchars(t('bd.title') ?? 'Breakdown', ENT_QUOTES) ?></strong>
      <small id="bdRange" aria-live="polite"></small>
    </div>

    <div class="bd-actions">
      <label class="bd-all">
        <input type="checkbox" id="bdExportAll" checked>
        <span><?= htmlspecialchars(t('bd.all_dates') ?? 'All dates / Alle Daten', ENT_QUOTES) ?></span>
      </label>

      <button type="button"
              class="btn btn-sm"
              data-bd-export="csv"
              aria-label="<?= htmlspecialchars(t('bd.export_csv_aria') ?? 'Export CSV', ENT_QUOTES) ?>">
        <?= htmlspecialchars(t('bd.export_csv') ?? 'Export CSV', ENT_QUOTES) ?>
      </button>

      <button type="button"
              class="btn btn-sm"
              data-bd-export="pdf"
              aria-label="<?= htmlspecialchars(t('bd.export_pdf_aria') ?? 'Export PDF', ENT_QUOTES) ?>">
        <?= htmlspecialchars(t('bd.export_pdf') ?? 'Export PDF', ENT_QUOTES) ?>
      </button>
    </div>

    <!-- Lenyitható / becsukható fül -->
    <button type="button"
            id="bdToggle"
            class="bd-toggle"
            aria-label="<?= htmlspecialchars(t('bd.toggle') ?? 'Toggle breakdown panel', ENT_QUOTES) ?>">
      ▾
    </button>
  </div>

  <div id="breakdownTableWrap"
       class="bd-table-wrap"
       tabindex="0"
       aria-live="polite">
    <!-- Ide renderel a breakdown.js -->
    <div class="bd-empty">
      <?= htmlspecialchars(t('bd.initial_hint') ?? 'Click on the chart or select a period to see details.', ENT_QUOTES) ?>
    </div>
  </div>

  <div id="bdSpinner" class="bd-spinner" hidden aria-hidden="true"></div>
</div>

<!-- I18N config a JS-nek (EN/DE szövegek a lang fájlokból) -->
<div id="bd-i18n"
     data-loading="<?= htmlspecialchars(t('bd.loading') ?? 'Loading…', ENT_QUOTES) ?>"
     data-no-data="<?= htmlspecialchars(t('bd.no_data') ?? 'No data for the selected period.', ENT_QUOTES) ?>"
     data-missing-range="<?= htmlspecialchars(t('bd.missing_range') ?? 'Date range missing.', ENT_QUOTES) ?>"
     data-error-prefix="<?= htmlspecialchars(t('bd.error_prefix') ?? 'Error: ', ENT_QUOTES) ?>">
</div>

<style>
  /* Panel */
  .bd-panel {
    position: relative;
    border: 1px solid #e5e7eb;
    border-radius: 10px;
    background: #ffffff;
    color: #0f172a;
    transition: max-height 0.2s ease, box-shadow 0.2s ease;
    max-height: 520px;
    overflow: hidden;
  }
  .bd-panel.bd-collapsed {
    max-height: 48px;
  }

  .bd-head {
    position: relative;
    display:flex;
    align-items:center;
    justify-content:space-between;
    padding:10px 12px;
    border-bottom:1px solid #f1f5f9;
  }
  .bd-title strong { font-weight:600; }
  .bd-title small { margin-left:8px; color:#64748b; }

  /* Fül (lenyitás / összecsukás) */
  .bd-toggle {
    position:absolute;
    right:8px;
    top:8px;
    padding:2px 8px;
    border-radius:999px;
    border:1px solid #cbd5e1;
    background:#f8fafc;
    cursor:pointer;
    font-size:11px;
    line-height:1;
  }
  .bd-panel.bd-collapsed .bd-toggle {
    transform: rotate(180deg);
  }

  /* Buttons */
  .bd-actions {
    display:flex;
    align-items:center;
    gap:8px;
    margin-right:26px; /* hogy ne lógjon rá a fülre */
  }
  .bd-all {
    display:flex;
    align-items:center;
    gap:4px;
    font-size:12px;
    color:#64748b;
  }
  .bd-actions .btn {
    padding: 6px 10px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    background: #f8fafc;
    cursor: pointer;
    font-size: 12px;
  }
  .bd-actions .btn:hover {
    background:#eef2f7;
  }

  /* Table container */
  .bd-table-wrap {
    overflow:auto;
    max-height: 460px;
  }
  .bd-empty {
    padding: 12px;
    color: #64748b;
    font-size: 14px;
  }

  /* Table */
  .bd-table {
    width:100%;
    border-collapse:collapse;
  }
  .bd-table th,
  .bd-table td {
    padding:8px 10px;
    border-bottom:1px solid #f1f5f9;
    text-align:left;
    white-space:nowrap;

    /* kurzor / kijelölés tiltása */
    user-select: none;
    -webkit-user-select: none;
    -moz-user-select: none;
    caret-color: transparent;
    cursor: pointer;
  }
  .bd-table th {
    background:#f8fafc;
    position:sticky;
    top:0;
    z-index:1;
    font-weight:600;
    color:#0f172a;
  }
  .bd-table tbody tr:hover {
    background: #e0f2fe; /* hover */
  }
  .bd-table tbody tr.bd-row-active {
    background: #bfdbfe; /* aktív sor */
  }
  .text-right { text-align:right; }

  /* Spinner (mini) */
  .bd-spinner {
    width: 18px;
    height: 18px;
    margin: 8px 12px;
    border: 2px solid #cbd5e1;
    border-top-color: transparent;
    border-radius: 50%;
    animation: bdspin 0.8s linear infinite;
  }
  @keyframes bdspin { to { transform: rotate(360deg); } }

  /* ------- Dark UI (automatikus) ------- */
  @media (prefers-color-scheme: dark) {
    .bd-panel {
      background:#0b1220;
      border-color:#1f2937;
      color:#e5e7eb;
    }
    .bd-head {
      border-bottom-color:#1f2937;
    }
    .bd-title small {
      color:#94a3b8;
    }

    .bd-toggle {
      border-color:#334155;
      background:#0f172a;
      color:#e5e7eb;
    }

    .bd-actions .btn {
      background:#0f172a;
      color:#e5e7eb;
      border-color:#334155;
    }
    .bd-actions .btn:hover {
      background:#111a2b;
    }

    .bd-table th {
      background:#0f172a;
      color:#e2e8f0;
    }
    .bd-table td {
      color:#e5e7eb;
      border-bottom-color:#1f2937;
    }
    .bd-empty {
      color:#94a3b8;
    }

    .bd-table tbody tr:hover {
      background: rgba(59,130,246,0.2);
    }
    .bd-table tbody tr.bd-row-active {
      background: rgba(59,130,246,0.35);
    }
  }
</style>

<!-- Modul JS (útvonal a public/dashboard.php-hoz képest helyes) -->
<script defer src="../app/dashboard/assets/breakdown.js"></script>
