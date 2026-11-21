<?php
/**
 * PARTIAL: page numbers under a table ("Showing 1-10 of 23" + Previous / 1 2 3 / Next).
 * Shared by every list page (Equipment, Borrowers, ...).
 *
 * The page that includes this file must set:
 *   $pager      - the array returned by paginate() (helpers.php)
 *   $pagerPath  - the page path, e.g. 'staff/equipment'
 *   $pagerQuery - the current search / filters, e.g. ['q' => $q, 'category' => $category]
 */
if ($pager['total'] === 0) {
    return;   // nothing to page through
}

$link = function (int $p) use ($pagerPath, $pagerQuery): string {
    // Link to page $p that keeps the current search and filters
    $query = array_filter($pagerQuery, fn($v) => $v !== '') + ['page' => $p];
    return url($pagerPath . '?' . http_build_query($query));
};

// Show at most 5 page numbers around the current page
$first = max(1, $pager['page'] - 2);
$last  = min($pager['pages'], $pager['page'] + 2);
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-3 py-2 border-top">
    <span class="small text-muted">
        Showing <?= (int) $pager['from'] ?>&ndash;<?= (int) $pager['to'] ?> of <?= (int) $pager['total'] ?>
    </span>

    <?php if ($pager['pages'] > 1): ?>
    <nav aria-label="Page navigation">
        <ul class="pagination pagination-sm mb-0">
            <li class="page-item <?= $pager['page'] === 1 ? 'disabled' : '' ?>">
                <a class="page-link" href="<?= e($link($pager['page'] - 1)) ?>">Previous</a>
            </li>

            <?php if ($first > 1): ?>
                <li class="page-item"><a class="page-link" href="<?= e($link(1)) ?>">1</a></li>
                <?php if ($first > 2): ?><li class="page-item disabled"><span class="page-link">&hellip;</span></li><?php endif; ?>
            <?php endif; ?>

            <?php for ($p = $first; $p <= $last; $p++): ?>
                <li class="page-item <?= $p === $pager['page'] ? 'active' : '' ?>">
                    <a class="page-link" href="<?= e($link($p)) ?>"><?= $p ?></a>
                </li>
            <?php endfor; ?>

            <?php if ($last < $pager['pages']): ?>
                <?php if ($last < $pager['pages'] - 1): ?><li class="page-item disabled"><span class="page-link">&hellip;</span></li><?php endif; ?>
                <li class="page-item"><a class="page-link" href="<?= e($link($pager['pages'])) ?>"><?= (int) $pager['pages'] ?></a></li>
            <?php endif; ?>

            <li class="page-item <?= $pager['page'] === $pager['pages'] ? 'disabled' : '' ?>">
                <a class="page-link" href="<?= e($link($pager['page'] + 1)) ?>">Next</a>
            </li>
        </ul>
    </nav>
    <?php endif; ?>
</div>
