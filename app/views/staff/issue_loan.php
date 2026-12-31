<?php
/**
 * ISSUE LOAN view (shown by LoanController::issueForm), inside layouts/staff.php.
 *
 * Sections, top to bottom:
 *   1. Heading + alert messages
 *   2. Issue Equipment form (borrower, equipment list with a quantity and a due date for each item, issue date)
 *   3. Confirm pop-up (modal) shown before the loan is saved (NFR06)
 */
$err = $form['errors'];
?>
<?php /* ===== 1. Heading + alert messages ===== */ ?>
<h1 class="page-title">Issue Equipment</h1>

<?php if ($error || isset($err['general'])): ?>
    <div class="alert alert-danger alert-icon alert-dismissible fade show py-2 small mt-3" role="alert">
        <span><?= e($error ?: $err['general']) ?></span>
        <button type="button" class="btn-close small" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>
<?php if ($success): ?>
    <div class="alert alert-success alert-icon alert-dismissible fade show py-2 small mt-3" data-auto-dismiss="8000" role="alert">
        <span><?= e($success) ?></span>
        <?php if ($slipBatch > 0): ?>
            <a href="<?= url('staff/issue-slip?batch=' . $slipBatch) ?>" target="_blank" rel="noopener">Print Slip</a>
        <?php endif; ?>
        <button type="button" class="btn-close small" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<?php /* Opened from the Reservations page: the student's reserved items are already in the list */ ?>
<?php if (!empty($fromReservation)): ?>
    <div class="alert alert-info alert-icon py-2 small mt-3" role="alert">
        <span>The items <?= e($form['borrower_label']) ?> reserved online are filled in below. Lower the quantity or remove any item the student is not taking, check the due dates, then issue.</span>
    </div>
<?php endif; ?>

<?php /* ===== 2. Issue Loan form (app.js fills the borrower, due date and confirm pop-up) ===== */ ?>
<div class="form-card mt-3">
    <form id="issue-form" action="<?= url('staff/issue-loan/save') ?>" method="POST" novalidate
          data-today="<?= e($today) ?>" data-extension="<?= (int) Loan::MAX_EXTENSION_DAYS ?>" data-max-items="<?= (int) $maxItems ?>"
          data-max-loans="<?= (int) $maxLoans ?>" data-held="<?= (int) $borrowerHeld ?>" data-overdue="<?= (int) $borrowerOverdue ?>" data-inactive="<?= !empty($borrowerInactive) ? '1' : '0' ?>"
          data-issued-text="<?= e(fmt_datetime(date('Y-m-d H:i:s'))) ?>"
          data-selected="<?= e(json_encode($form['items'])) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="borrower_id" id="borrower-id" value="<?= (int) $form['borrower_id'] ?>">

        <?php /* Borrower and Equipment sit side by side, in the same two columns as Issue Date / Due Date below */ ?>
        <div class="row g-4">
        <div class="col-md-6">
        <?php /* --- Borrower: type to search, pick from the list --- */ ?>
        <div class="mb-4">
            <?php /* A short search box; the chosen borrower's ID and name appear in two read-only boxes beside it.
                     To change the borrower: search again and pick another, or press the X. */ ?>
            <?php
            $borrowerChosen = ($form['borrower_id'] > 0 && $form['borrower_label'] !== '');
            $chosenName = $form['borrower_label'];
            $chosenId   = '';
            if ($borrowerChosen && preg_match('/^(.*) \((.*)\)$/u', $form['borrower_label'], $m)) {   // label is "Name (ID)"
                $chosenName = $m[1];
                $chosenId   = $m[2];
            }
            ?>
            <?php
            $initialsParts = preg_split('/\s+/', trim($chosenName), -1, PREG_SPLIT_NO_EMPTY);
            $chosenInitials = mb_strtoupper(count($initialsParts) >= 2
                ? mb_substr($initialsParts[0], 0, 1) . mb_substr($initialsParts[1], 0, 1)
                : mb_substr($initialsParts[0] ?? '?', 0, 2));
            ?>
            <label class="form-label required" for="borrower-lookup">Select Borrower</label>
            <div class="row">
                <div class="col-12">
                    <?php /* The search box and the chosen-borrower card take turns in the same place */ ?>
                    <div id="borrower-search" class="position-relative" <?= $borrowerChosen ? 'hidden' : '' ?>>
                        <input type="text" id="borrower-lookup" class="form-control" autocomplete="off"
                               placeholder="Search by name or student/staff ID" aria-label="Search borrowers"
                               data-url="<?= url('staff/issue-loan/borrowers') ?>"
                               data-register-url="<?= url('staff/borrowers?add=1') ?>#borrower-form">
                        <div id="borrower-results" class="lookup-results" hidden></div>
                    </div>
                    <div id="borrower-card" class="select-card" <?= $borrowerChosen ? '' : 'hidden' ?>>
                        <span class="select-card-badge" id="borrower-badge"><?= e($chosenInitials) ?></span>
                        <span class="select-card-text">
                            <strong id="borrower-name"><?= e($chosenName) ?></strong>
                            <small id="borrower-code"><?= e($chosenId) ?></small>
                        </span>
                        <button type="button" id="borrower-change" class="select-card-clear" title="Remove borrower" aria-label="Remove borrower">&times;</button>
                    </div>
                </div>
            </div>
            <?php /* Soft warning (not a block): the chosen borrower already has overdue loans */ ?>
            <div id="borrower-warning" class="alert alert-warning alert-icon py-2 small mt-2 mb-0" role="alert" <?= $borrowerOverdue > 0 ? '' : 'hidden' ?>>
                <span id="borrower-warning-text"><?= $borrowerOverdue > 0 ? e('This borrower has ' . $borrowerOverdue . ' overdue loan' . ($borrowerOverdue === 1 ? '' : 's') . '. You can still issue this loan.') : '' ?></span>
            </div>
            <div id="borrower-error" class="invalid-feedback field-error <?= isset($err['borrower']) ? 'd-block' : '' ?>">
                <?= e($err['borrower'] ?? 'Please search for and select a registered borrower.') ?>
            </div>
        </div>

        </div>
        <div class="col-md-6">
        <?php /* --- Equipment: only Available items (FR10). Each pick is added to the list below; one loan is created per item. --- */ ?>
        <?php
        // One small picture per category (each item row shows the one that matches its category)
        $categoryIcons = [
            'Chemistry'  => '<path d="M9 3h6"/><path d="M10 3v6L4.5 19a1.5 1.5 0 0 0 1.3 2.2h12.4a1.5 1.5 0 0 0 1.3-2.2L14 9V3"/><path d="M7.5 15h9"/>',
            'Electronics'=> '<rect x="6" y="6" width="12" height="12" rx="1.5"/><rect x="9.5" y="9.5" width="5" height="5"/><path d="M9 2v4M15 2v4M9 18v4M15 18v4M2 9h4M2 15h4M18 9h4M18 15h4"/>',
            'Optics'     => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.5-4.5"/><path d="M8 11a3 3 0 0 1 3-3"/>',
            'Mechanical' => '<circle cx="12" cy="12" r="3"/><circle cx="12" cy="12" r="6.5"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M19.1 4.9L17 7M7 17l-2.1 2.1"/>',
            'Physics'    => '<circle cx="12" cy="12" r="1.5"/><ellipse cx="12" cy="12" rx="10" ry="4"/><ellipse cx="12" cy="12" rx="10" ry="4" transform="rotate(60 12 12)"/><ellipse cx="12" cy="12" rx="10" ry="4" transform="rotate(120 12 12)"/>',
            'Other'      => '<path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/>',
        ];
        // Available items for the search list (app.js filters them as the staff member types).
        // max = units that can be issued to this borrower: the free units plus the ones they reserved.
        $equipmentList = array_map(function ($eq) {
            return ['id' => (int) $eq['equipment_id'], 'code' => $eq['equipment_code'],
                    'name' => $eq['name'], 'category' => $eq['category'], 'days' => (int) $eq['default_loan_days'],
                    'max' => max(0, (int) $eq['available_qty']) + (int) $eq['mine_qty'],
                    'reserved' => (int) $eq['mine_qty']];      // units this borrower reserved online
        }, $equipment);
        ?>
        <div class="mb-4">
            <label class="form-label required" for="equipment-lookup">Select Equipment</label>
            <div id="equipment-search" class="position-relative">
                <input type="text" id="equipment-lookup" class="form-control" autocomplete="off"
                       placeholder="<?= $equipment ? 'Search by name or equipment code' : 'No equipment available' ?>" aria-label="Search equipment"
                       data-items="<?= e(json_encode($equipmentList)) ?>" data-icons="<?= e(json_encode($categoryIcons)) ?>"
                       <?= $equipment ? '' : 'disabled' ?>>
                <div id="equipment-results" class="lookup-results" hidden></div>
            </div>
            <div id="equipment-error" class="invalid-feedback field-error <?= isset($err['equipment']) ? 'd-block' : '' ?>">
                <?= e($err['equipment'] ?? 'Please select the equipment to issue.') ?>
            </div>
            <?php /* Hint under the search; app.js changes it for a borrower who already has items on loan, and hides it while a red message shows */ ?>
            <div class="form-text" id="equipment-help"><?= $equipment ? 'Only equipment with free units is shown. You can issue up to ' . (int) $maxItems . ' units at a time.' : 'No equipment is currently available.' ?></div>
        </div>
        </div>
        </div>

        <?php /* --- Chosen equipment + issue date: shown only once at least one item is selected (app.js shows / hides it) --- */ ?>
        <div id="item-list-wrap" class="mb-3" <?= !empty($form['items']) ? '' : 'hidden' ?>>
            <div class="mb-2"><span class="form-label mb-0">Selected Equipment</span>
                <span class="unit-count" id="unit-count"></span><?php /* "(3 of 5 units)", kept up to date by app.js */ ?></div>
            <div class="table-card">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th style="width: 22%">Equipment</th><th style="width: 10%">Code</th><th style="width: 12%">Category</th>
                            <th style="width: 11%">Qty</th><th style="width: 18%">Issue Date</th><th style="width: 22%">Due Date</th><th style="width: 5%"></th>
                        </tr>
                    </thead>
                    <tbody id="item-list"></tbody>
                </table>
            </div>
            <div id="due-error" class="invalid-feedback field-error <?= isset($err['due']) ? 'd-block' : '' ?>"><?= e($err['due'] ?? 'Please choose a due date for every item.') ?></div>
        </div>

        <div class="d-flex gap-2 mt-3">
            <button type="submit" class="btn btn-brand px-4" <?= $equipment ? '' : 'disabled' ?>>Issue Equipment</button>
            <a href="<?= url('staff/dashboard') ?>" class="btn btn-outline-secondary px-4 d-flex align-items-center">Cancel</a>
        </div>
    </form>
</div>

<?php /* ===== 3. Confirm pop-up (same format as the Return / Renew pop-ups; Confirm saves the loans) ===== */ ?>
<div class="modal fade" id="issueConfirmModal" tabindex="-1" aria-labelledby="issueConfirmLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content modal-uniform">
            <div class="modal-header">
                <h2 class="modal-title h5" id="issueConfirmLabel">Confirm Issue Equipment</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body"><p class="modal-lead mb-0">Are you sure you want to issue the selected equipment?</p></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-brand px-4" id="confirm-issue-btn">Confirm</button>
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
            </div>
        </div>
    </div>
</div>
