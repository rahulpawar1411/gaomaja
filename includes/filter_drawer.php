<?php

/**
 * Right-side filter drawer (Filcard-style).
 * CSS: assets/style.css · JS: assets/filter-drawer.js
 */

/** Count non-default filter values. */
function filter_active_count(array $values, array $defaults = []): int
{
    $n = 0;
    foreach ($values as $k => $v) {
        $d = array_key_exists($k, $defaults) ? $defaults[$k] : null;
        if (is_int($v) || is_float($v) || (is_string($v) && $v !== '' && ctype_digit((string) $v) && (is_int($d) || is_float($d) || $d === 0 || $d === '0' || $d === null))) {
            $iv = (int) $v;
            $id = ($d === null || $d === '') ? 0 : (int) $d;
            if ($iv !== $id) {
                $n++;
            }
            continue;
        }
        $s = trim((string) $v);
        $ds = $d === null ? '' : trim((string) $d);
        if ($s !== $ds) {
            $n++;
        }
    }
    return $n;
}

/** Toolbar button that opens drawer + optional reset. */
function filter_toolbar(string $drawerId, int $activeCount = 0, string $resetUrl = '', string $label = 'फिल्टर'): void
{
    $drawerId = preg_replace('/[^a-zA-Z0-9_-]/', '', $drawerId) ?: 'filters';
    ?>
    <div class="filter-toolbar">
      <button type="button" class="btn secondary filter-open-btn" data-filter-open="<?= e($drawerId) ?>" aria-haspopup="dialog" aria-controls="<?= e($drawerId) ?>">
        <span class="filter-open-ico" aria-hidden="true">⚙</span>
        <?= e($label) ?>
        <?php if ($activeCount > 0): ?>
          <span class="filter-badge"><?= (int) $activeCount ?></span>
        <?php endif; ?>
      </button>
      <?php if ($activeCount > 0 && $resetUrl !== ''): ?>
        <a class="btn secondary filter-reset-link" href="<?= e($resetUrl) ?>">Reset</a>
      <?php endif; ?>
    </div>
    <?php
}

/** Open drawer shell (before &lt;form&gt;). */
function filter_drawer_begin(string $id, string $title = 'फिल्टर'): void
{
    $id = preg_replace('/[^a-zA-Z0-9_-]/', '', $id) ?: 'filters';
    ?>
    <aside class="filter-drawer" id="<?= e($id) ?>" role="dialog" aria-modal="true" aria-labelledby="<?= e($id) ?>_title" aria-hidden="true" hidden>
      <div class="filter-drawer-card">
        <header class="filter-drawer-head">
          <h2 id="<?= e($id) ?>_title"><?= e($title) ?></h2>
          <button type="button" class="filter-drawer-close" data-filter-close aria-label="Close">×</button>
        </header>
        <div class="filter-drawer-scroll">
    <?php
}

/** Close drawer shell (after form). */
function filter_drawer_end(): void
{
    ?>
        </div>
      </div>
    </aside>
    <?php
}
