<?php
/**
 * NOTIFICATIONS view (shown by NotificationController::index), inside layouts/staff.php.
 *
 * Sections, top to bottom:
 *   1. Heading
 *   2. Notification history table (most recent first) + page numbers.
 *      Columns: Borrower, Loan / Equipment, Sent By, Sent At, Status. Clicking a row opens the loan details.
 */
?>
<?php /* ===== 1. Heading ===== */ ?>
<h1 class="page-title">Notification History</h1>
<p class="page-subtitle">Reminders, return receipts and renewal confirmations sent to borrowers, most recent first</p>

<?php /* ===== 2. Notification history table ===== */ ?>
<div class="table-card mb-4">
    <table class="table table-hover align-middle mb-0">
        <thead>
            <tr><th>Borrower</th><th>Recipient</th><th>Loan</th><th>Type</th><th>Sent By</th><th>Sent At</th><th>Status</th></tr>
        </thead>
        <tbody>
        <?php if (!$notifications): ?>
            <tr><td colspan="7" class="text-center text-muted py-4">No emails have been sent yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($notifications as $n): ?>
            <tr class="row-link" data-href="<?= e(url('staff/loan?id=' . (int) $n['loan_id'])) ?>">
                <td class="fw-semibold"><?= e($n['borrower_name']) ?></td>
                <td><?= e($n['recipient_email']) ?></td>
                <td class="fw-semibold"><?= e(loan_ref((int) $n['loan_id'])) ?></td>
                <td><?= e(['DueSoon' => 'Due soon', 'Overdue' => 'Overdue', 'Return' => 'Return receipt', 'Renewal' => 'Renewal'][$n['reminder_type']] ?? $n['reminder_type']) ?></td>
                <td><?= e($n['sent_by_name']) ?></td>
                <td><?= e(fmt_date_time($n['sent_at'])) ?></td>
                <td>
                    <span class="status-pill <?= $n['delivery_status'] === 'Sent' ? 'pill-available' : 'pill-overdue' ?>">
                        <?= e($n['delivery_status']) ?>
                    </span>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php
    // Page numbers under the table (shared pager, see views/partials/pagination.php)
    $pagerPath  = 'staff/notifications';
    $pagerQuery = [];
    require APP_ROOT . '/views/partials/pagination.php';
    ?>
</div>
