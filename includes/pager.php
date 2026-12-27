<?php

function pager_per_page(): int
{
    return 10;
}

/**
 * @return array{page:int,pages:int,per_page:int,total:int,offset:int,from:int,to:int}
 */
function pager_state(int $total, int $page, int $perPage = 0): array
{
    $perPage = $perPage > 0 ? $perPage : pager_per_page();
    $total = max(0, $total);
    $pages = max(1, (int) ceil($total / $perPage));
    if ($page < 1) {
        $page = 1;
    }
    if ($page > $pages) {
        $page = $pages;
    }
    $offset = ($page - 1) * $perPage;
    return [
        'page' => $page,
        'pages' => $pages,
        'per_page' => $perPage,
        'total' => $total,
        'offset' => $offset,
        'from' => $total === 0 ? 0 : $offset + 1,
        'to' => min($total, $offset + $perPage),
    ];
}

function pager_request_page(): int
{
    return (int) ($_GET['page'] ?? 1);
}

/**
 * @param array<string, scalar> $query
 */
function pager_url(string $path, array $query, int $page): string
{
    $query['page'] = $page;
    return $path . '?' . http_build_query($query);
}

/**
 * @return list<int|string>
 */
function pager_items(int $page, int $pages): array
{
    if ($pages <= 7) {
        return range(1, $pages);
    }
    $items = [1];
    $start = max(2, $page - 1);
    $end = min($pages - 1, $page + 1);
    if ($start > 2) {
        $items[] = '…';
    }
    for ($i = $start; $i <= $end; $i++) {
        $items[] = $i;
    }
    if ($end < $pages - 1) {
        $items[] = '…';
    }
    $items[] = $pages;
    return $items;
}

/**
 * @param array{page:int,pages:int,per_page:int,total:int,offset:int,from:int,to:int} $pager
 * @param array<string, scalar> $query
 */
function pager_render(array $pager, string $path, array $query, string $noun): void
{
    if ($pager['total'] < 1) {
        return;
    }
    $label = $pager['total'] === 1 ? $noun : $noun . 's';
    ?>
    <nav class="tm-pager" aria-label="<?= e(ucfirst($noun)) ?> pagination">
      <p class="tm-pager-meta">Showing <?= (int) $pager['from'] ?>–<?= (int) $pager['to'] ?> of <?= (int) $pager['total'] ?> <?= e($label) ?></p>
      <div class="tm-pager-pages">
        <?php if ($pager['page'] > 1): ?>
          <a class="tm-pager-btn" href="<?= e(pager_url($path, $query, $pager['page'] - 1)) ?>">Previous</a>
        <?php else: ?>
          <span class="tm-pager-btn is-disabled">Previous</span>
        <?php endif; ?>

        <?php foreach (pager_items($pager['page'], $pager['pages']) as $item): ?>
          <?php if ($item === '…'): ?>
            <span class="tm-pager-gap">…</span>
          <?php elseif ((int) $item === $pager['page']): ?>
            <span class="tm-pager-num is-on" aria-current="page"><?= (int) $item ?></span>
          <?php else: ?>
            <a class="tm-pager-num" href="<?= e(pager_url($path, $query, (int) $item)) ?>"><?= (int) $item ?></a>
          <?php endif; ?>
        <?php endforeach; ?>

        <?php if ($pager['page'] < $pager['pages']): ?>
          <a class="tm-pager-btn" href="<?= e(pager_url($path, $query, $pager['page'] + 1)) ?>">Next</a>
        <?php else: ?>
          <span class="tm-pager-btn is-disabled">Next</span>
        <?php endif; ?>
      </div>
    </nav>
    <?php
}
