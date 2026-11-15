<?php

/**
 * Shared list pagination (default 20) + CSV export helpers.
 */

function page_request(int $defaultPer = 20): array
{
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $per = (int) ($_GET['per_page'] ?? $defaultPer);
    if (!in_array($per, [10, 20, 50, 100], true)) {
        $per = $defaultPer;
    }
    return [$page, $per];
}

/** @return array{page:int,per_page:int,pages:int,total:int,offset:int} */
function page_meta(int $total, int $page, int $perPage): array
{
    $total = max(0, $total);
    $perPage = max(1, $perPage);
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, $page), $pages);
    return [
        'page' => $page,
        'per_page' => $perPage,
        'pages' => $pages,
        'total' => $total,
        'offset' => ($page - 1) * $perPage,
    ];
}

function page_qs(array $params, array $extra = []): string
{
    $q = array_merge($params, $extra);
    foreach ($q as $k => $v) {
        if ($v === null || $v === '' || $v === false) {
            unset($q[$k]);
            continue;
        }
        if (($k === 'page' && (int) $v <= 1) || ($k === 'assignee_id' && (int) $v === 0) || ($k === 'assignor_id' && (int) $v === 0) || ($k === 'user_id' && (int) $v === 0)) {
            unset($q[$k]);
        }
    }
    return http_build_query($q);
}

function csv_download(string $filename, array $headers, array $rows): void
{
    $filename = preg_replace('/[^\w.\-]+/', '_', $filename) ?: 'export.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $headers);
    foreach ($rows as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

/** Range text: दाखवत आहे 1–20 / 85 */
function page_range_label(int $total, int $page, int $perPage): string
{
    if ($total < 1) {
        return '0 records';
    }
    $from = (($page - 1) * $perPage) + 1;
    $to = min($page * $perPage, $total);
    return 'दाखवत आहे ' . $from . '–' . $to . ' / ' . $total;
}

/**
 * Render pagination nav.
 * @param array<string,scalar> $query current filters (without page)
 */
function render_pager(string $script, array $query, int $page, int $pages): void
{
    if ($pages <= 1) {
        return;
    }
    $window = 2;
    $start = max(1, $page - $window);
    $end = min($pages, $page + $window);
    $href = static function (int $p) use ($script, $query): string {
        return e($script . '?' . page_qs($query, ['page' => $p]));
    };
    ?>
    <nav class="pager" aria-label="Pagination">
      <?php if ($page > 1): ?>
        <a class="btn secondary" href="<?= $href(1) ?>">«</a>
        <a class="btn secondary" href="<?= $href($page - 1) ?>">‹</a>
      <?php else: ?>
        <span class="btn secondary" style="opacity:.45">«</span>
        <span class="btn secondary" style="opacity:.45">‹</span>
      <?php endif; ?>

      <?php if ($start > 1): ?>
        <a class="pager-num" href="<?= $href(1) ?>">1</a>
        <?php if ($start > 2): ?><span class="muted">…</span><?php endif; ?>
      <?php endif; ?>

      <?php for ($p = $start; $p <= $end; $p++): ?>
        <?php if ($p === $page): ?>
          <span class="pager-num is-on"><?= $p ?></span>
        <?php else: ?>
          <a class="pager-num" href="<?= $href($p) ?>"><?= $p ?></a>
        <?php endif; ?>
      <?php endfor; ?>

      <?php if ($end < $pages): ?>
        <?php if ($end < $pages - 1): ?><span class="muted">…</span><?php endif; ?>
        <a class="pager-num" href="<?= $href($pages) ?>"><?= (int) $pages ?></a>
      <?php endif; ?>

      <?php if ($page < $pages): ?>
        <a class="btn secondary" href="<?= $href($page + 1) ?>">›</a>
        <a class="btn secondary" href="<?= $href($pages) ?>">»</a>
      <?php else: ?>
        <span class="btn secondary" style="opacity:.45">›</span>
        <span class="btn secondary" style="opacity:.45">»</span>
      <?php endif; ?>
    </nav>
    <?php
}

/** List bar: range + export button */
function render_list_bar(string $rangeText, string $exportUrl, string $exportLabel = 'Export CSV'): void
{
    ?>
    <div class="list-bar">
      <span class="muted list-bar-range"><?= e($rangeText) ?></span>
      <a class="btn secondary list-export-btn" href="<?= e($exportUrl) ?>"><?= e($exportLabel) ?></a>
    </div>
    <?php
}
