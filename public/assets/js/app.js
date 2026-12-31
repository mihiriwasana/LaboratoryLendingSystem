/*
 * Laboratory Lending System - shared client-side scripts
 *
 * Sections in this file:
 *   1. ALERTS (login + admin pages)  - success messages close themselves
 *   2. ADMIN PAGE                    - live search (also used by Manage Borrowers), Reset Password + Activate/Deactivate pop-ups
 *   3. LOGIN + ADMIN FORMS           - required-field validation, double-submit protection
 *   4. MANAGE EQUIPMENT PAGE         - filters apply on change, Loan Details pop-up
 *   5. ISSUE LOAN PAGE               - borrower type-ahead, due date from loan period, confirm pop-up
 *   6. LOAN DETAILS PAGE             - confirm pop-up for Return Equipment and Renew Loan
 *   7. SEND REMINDER POP-UP          - fills the pop-up on the staff dashboard, duplicate warning
 *   8. NOTIFICATION DETAIL POP-UP    - fills the record detail pop-up on the Notifications page
 *   9. DELETE EQUIPMENT POP-UP       - fills the confirm pop-up on the Manage Equipment page
 *  10. DELETE BORROWER POP-UP        - fills the confirm pop-up on the Manage Borrowers page
 *  11. SUCCESS / WARNING POP-UP      - shows the page's success / error message as a centred pop-up
 *  12. ADD / EDIT USER POP-UP        - Administrator dashboard: opens the user form as a pop-up
 *  13. REGISTER / EDIT BORROWER POP-UP - Manage Borrowers page: opens the borrower form as a pop-up
 *  14. REGISTER / EDIT EQUIPMENT POP-UP - Manage Equipment page: opens the equipment form as a pop-up
 *  15. BORROWER HISTORY PAGE         - the search box also opens a list of all borrowers
 *  16. EQUIPMENT LOAN DETAILS LIST    - the search runs by itself as you type
 *  17. RESERVATION RULES POP-UP      - student Equipment page: shows the rules the first time on a browser

 */

document.addEventListener('DOMContentLoaded', function () {

    // ===== SECTION 1: ALERTS =====
    // Auto-dismiss alerts that opt in, e.g. data-auto-dismiss="5000" (ms)
    document.querySelectorAll('.alert[data-auto-dismiss]').forEach(function (el) {
        setTimeout(function () {
            bootstrap.Alert.getOrCreateInstance(el).close();
        }, parseInt(el.dataset.autoDismiss, 10) || 5000);
    });

    // Drop-down list rows (borrowers and equipment): the name on the left, the ID / code in grey on the right
    function setLookupItem(el, name, code) {
        const n = document.createElement('span');
        n.className = 'lookup-name';
        n.textContent = name;                      // textContent keeps names safe
        const c = document.createElement('span');
        c.className = 'lookup-code';
        c.textContent = code;
        el.append(n, c);
    }

    // ===== SECTION 0: DATE FIELDS (every date box in the system) =====
    // Each <input type="date"> keeps working behind the scenes, but staff see "22 Nov 2026" with a calendar button.
    // The real field stays in the page (hidden) so the min / max rules, the form and the server checks are unchanged.
    (function () {
        const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        const show = function (iso) {
            const p = (iso || '').split('-');
            return p.length === 3 ? Number(p[2]) + ' ' + MONTHS[Number(p[1]) - 1] + ' ' + p[0] : '';
        };

        const enhance = function (native) {
            const display = document.createElement('input');
            display.type = 'text';
            display.className = 'form-control date-display';
            display.readOnly = true;
            display.placeholder = 'Select a date';
            display.autocomplete = 'off';
            display.id = native.id ? native.id + '_display' : '';
            display.disabled = native.disabled;

            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'date-button';
            button.setAttribute('aria-label', 'Open calendar');
            button.title = 'Open calendar';
            button.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>';

            native.classList.add('date-native');
            native.tabIndex = -1;
            native.parentElement.classList.add('date-field');
            native.after(display, button);                       // order matters: the red error border and message follow the real field

            // The label now points at the visible box
            if (native.id) {
                const label = document.querySelector('label[for="' + native.id + '"]');
                if (label) label.setAttribute('for', display.id);
            }

            const place = function () {
                // Put the real field and the calendar button exactly over the visible box
                native.style.top = display.offsetTop + 'px';
                native.style.height = display.offsetHeight + 'px';
                button.style.top = (display.offsetTop + (display.offsetHeight - button.offsetHeight) / 2) + 'px';
            };
            place();
            if (window.ResizeObserver) new ResizeObserver(place).observe(display);   // also when a hidden box is shown later (Reports dates)
            window.addEventListener('load', place);
            window.addEventListener('resize', place);
            display.addEventListener('focus', place);
            const sync = function () { display.value = show(native.value); };
            const open = function () {
                if (native.disabled) return;
                try { native.showPicker(); } catch (e) { native.focus(); native.click(); }
            };
            native.syncDisplay = sync;                           // other code calls this after it sets the date
            native.addEventListener('input', sync);
            native.addEventListener('change', sync);
            display.addEventListener('click', open);
            button.addEventListener('click', open);
            display.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ' ' || event.key === 'ArrowDown') { event.preventDefault(); open(); }
            });
            sync();
        };
        window.enhanceDateField = enhance;                       // pages that add date boxes later (Issue Equipment rows) call this
        document.querySelectorAll('input[type="date"]').forEach(enhance);
    })();

    // ===== SECTION 2: ADMIN PAGE =====

    // Live search: hide table rows that don't match what is typed
        // Works on the admin (staff table), borrowers and equipment pages


const noMatchRow = document.getElementById('no-match-row');
const searchInput = document.getElementById('staff-search');
const staffRows = document.querySelectorAll('#staff-table tr[data-search], #borrower-table tr[data-search]');

/*admin search scenario */
if (searchInput && staffRows.length) {
    searchInput.addEventListener('input', function () {
        const term = searchInput.value.trim().toLowerCase();
        let visible = 0;

        staffRows.forEach(function (row) {
            const isMatch = row.dataset.search.includes(term);
            row.hidden = !isMatch;
            if (isMatch) visible++;
        });

        noMatchRow.hidden = visible !== 0;   // show "no match" message when nothing is left
    });
}

 
    // Reset-password modal: remember which staff member it is for, start with empty hidden fields,
    // and check that the confirmation matches the new password
    const resetModal = document.getElementById('resetModal');
    if (resetModal) {
        const resetPw      = document.getElementById('reset-password');
        const resetConfirm = document.getElementById('reset-password-confirm');
        const confirmHelp  = document.getElementById('reset-confirm-feedback');

        const checkMatch = function () {
            // Empty or different: the confirm box is invalid and says why; same: it is valid
            if (resetConfirm.value === '') {
                resetConfirm.setCustomValidity('empty');
                confirmHelp.textContent = 'Please re-enter the new password.';
            } else if (resetConfirm.value !== resetPw.value) {
                resetConfirm.setCustomValidity('mismatch');
                confirmHelp.textContent = 'Passwords do not match.';
            } else {
                resetConfirm.setCustomValidity('');
            }
        };
        resetPw.addEventListener('input', checkMatch);
        resetConfirm.addEventListener('input', checkMatch);

        resetModal.addEventListener('show.bs.modal', function (event) {
            const trigger = event.relatedTarget;
            document.getElementById('reset-user-id').value = trigger.dataset.userId;
                resetPw.value = '';
            resetConfirm.value = '';
            checkMatch();
            // Back to hidden characters (eye icon) every time the pop-up opens
            resetModal.querySelectorAll('[data-toggle-password]').forEach(function (b) {
                document.getElementById(b.dataset.togglePassword).type = 'password';
                b.querySelector('.pw-show').classList.remove('d-none');
                b.querySelector('.pw-hide').classList.add('d-none');
            });
            resetPw.closest('form').classList.remove('was-validated');
        });
        resetModal.addEventListener('shown.bs.modal', function () {
            resetPw.focus();
        });
    }

    // Change-password pop-up (Profile page): start empty and hidden each time, and check the confirmation matches
    const changePwModal = document.getElementById('changePwModal');
    if (changePwModal) {
        const cpCurrent = document.getElementById('cp-current');
        const cpNew     = document.getElementById('cp-new');
        const cpConfirm = document.getElementById('cp-confirm');
        const cpHelp    = document.getElementById('cp-confirm-feedback');
        let cpServerMsg = changePwModal.dataset.open === '1' ? cpHelp.textContent : null;   // message from the server, kept for the first open

        const cpCheckMatch = function () {
            // Empty or different: the confirm box is invalid and says why; same: it is valid
            if (cpConfirm.value === '') {
                cpConfirm.setCustomValidity('empty');
                cpHelp.textContent = 'Please re-enter the new password.';
            } else if (cpConfirm.value !== cpNew.value) {
                cpConfirm.setCustomValidity('mismatch');
                cpHelp.textContent = 'Passwords do not match.';
            } else {
                cpConfirm.setCustomValidity('');
            }
        };
        cpNew.addEventListener('input', cpCheckMatch);
        cpConfirm.addEventListener('input', cpCheckMatch);

        changePwModal.addEventListener('show.bs.modal', function () {
            cpCurrent.value = '';
            cpNew.value = '';
            cpConfirm.value = '';
            cpCheckMatch();
            if (cpServerMsg !== null) {
                cpHelp.textContent = cpServerMsg;
                cpServerMsg = null;
            }
            changePwModal.querySelectorAll('[data-toggle-password]').forEach(function (b) {
                document.getElementById(b.dataset.togglePassword).type = 'password';
                b.querySelector('.pw-show').classList.remove('d-none');
                b.querySelector('.pw-hide').classList.add('d-none');
            });
            cpCurrent.closest('form').classList.remove('was-validated');
        });
        changePwModal.addEventListener('shown.bs.modal', function () {
            cpCurrent.focus();
        });

        // After a failed save the page comes back with this pop-up open and the wrong field marked
        if (changePwModal.dataset.open === '1' && window.bootstrap) {
            new bootstrap.Modal(changePwModal).show();
        }
    }

    // Show / hide password: any button with data-toggle-password="<input id>" flips that box between dots and text
    document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const input = document.getElementById(btn.dataset.togglePassword);
            const show  = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.querySelector('.pw-show').classList.toggle('d-none', show);
            btn.querySelector('.pw-hide').classList.toggle('d-none', !show);
            btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            btn.title = show ? 'Hide password' : 'Show password';
        });
    });

    // Activate / Deactivate pop-up: fill in the name and the wording
const statusModal = document.getElementById('statusModal');
if (statusModal) {
    statusModal.addEventListener('show.bs.modal', function (event) {
        const trigger = event.relatedTarget;                 // the button that was clicked
        const deactivating = trigger.dataset.active === '1';
        const verb = deactivating ? 'Deactivate' : 'Activate';

        document.getElementById('status-user-id').value = trigger.dataset.userId;
        document.getElementById('status-title').textContent = verb;
        document.getElementById('status-submit').textContent = verb;
        document.getElementById('status-message').textContent = deactivating
            ? 'Are you sure you want to deactivate this user?'
            : 'Are you sure you want to activate this user?';
    });
}
    // Borrowers page: Activate / Deactivate pop-up (same pattern as the staff one above)
const borrowerStatusModal = document.getElementById('borrowerStatusModal');
if (borrowerStatusModal) {
    borrowerStatusModal.addEventListener('show.bs.modal', function (event) {
        const trigger = event.relatedTarget;
        const deactivating = trigger.dataset.active === '1';
        const verb = deactivating ? 'Deactivate' : 'Activate';

        document.getElementById('borrower-status-id').value = trigger.dataset.id;
        document.getElementById('borrower-status-title').textContent = verb;
        document.getElementById('borrower-status-submit').textContent = verb;
        document.getElementById('borrower-status-message').textContent = deactivating
            ? 'Deactivate ' + trigger.dataset.name + '? They will not be able to borrow, reserve or log in. Items they already have on loan must still be returned.'
            : 'Activate ' + trigger.dataset.name + '? They will be able to borrow, reserve and log in again.';
    });
}
    // ===== SECTION 4: MANAGE EQUIPMENT PAGE =====
    // Category / availability drop-downs apply the filter as soon as they change
    document.querySelectorAll('select[data-auto-submit], input[type="date"][data-auto-submit]').forEach(function (select) {
        select.addEventListener('change', function () {
            select.form.submit();
        });
    });
    
        // Search box: the server searches ALL records about half a second after you stop typing.
    // (Clearing the box also reloads, which brings back the full list.)
    const equipmentSearch = document.querySelector('input[data-auto-search]');
    if (equipmentSearch) {
        let searchTimer;
        equipmentSearch.addEventListener('input', function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () {
                equipmentSearch.form.submit();      // no page number is sent, so you go back to page 1
            }, 500);
        });

        // After the reload, put the cursor back at the end of what was typed
        if (equipmentSearch.value !== '') {
            equipmentSearch.focus();
            equipmentSearch.setSelectionRange(equipmentSearch.value.length, equipmentSearch.value.length);
        }
    }



    // Who has it pop-up: copy in the open loans and reservations of the clicked item (UC07).
    // The rows are built by the server in a <template> next to the eye button, so nothing here needs escaping.
    const holdersModal = document.getElementById('holdersModal');
    if (holdersModal) {
        holdersModal.addEventListener('show.bs.modal', function (event) {
            const t = event.relatedTarget;   // the eye button that was clicked
            const rows = document.getElementById(t.dataset.template);
            document.getElementById('holders-equipment').textContent = t.dataset.equipment;
            const body = document.getElementById('holders-body');
            body.innerHTML = '';
            if (rows) body.append(rows.content.cloneNode(true));
        });
    }





    // ===== SECTION 5: ISSUE LOAN PAGE =====
    const issueForm = document.getElementById('issue-form');
    if (issueForm) {
        const borrowerInput = document.getElementById('borrower-lookup');
        const resultsBox    = document.getElementById('borrower-results');
        const borrowerId    = document.getElementById('borrower-id');
        const borrowerSearch = document.getElementById('borrower-search');    // search box (hidden while a borrower is chosen)
        const borrowerCard   = document.getElementById('borrower-card');      // chosen-borrower card (takes the search box's place)
        const borrowerBadge  = document.getElementById('borrower-badge');     // initials circle on the card
        const codeBox       = document.getElementById('borrower-code');       // card text: Student/Staff ID
        const nameBox       = document.getElementById('borrower-name');       // card text: Borrower name
        const clearButton   = document.getElementById('borrower-change');     // the X on the card
        const showBorrowerCard = function (chosen) {
            // Swap between the search box and the chosen-borrower card
            borrowerSearch.hidden = chosen;
            borrowerCard.hidden   = !chosen;
        };
        const initialsOf = function (name) {
            // "Mihiri Wijerathne" = MW (first letter of the first two words)
            const parts = name.trim().split(/\s+/).filter(Boolean);
            return (parts.length >= 2 ? parts[0][0] + parts[1][0] : (parts[0] || '?').slice(0, 2)).toUpperCase();
        };
        const borrowerError = document.getElementById('borrower-error');
        const equipmentInput   = document.getElementById('equipment-lookup');   // short search box
        const equipmentResults = document.getElementById('equipment-results');
        const equipmentError   = document.getElementById('equipment-error');
        const equipmentItems   = JSON.parse(equipmentInput.dataset.items || '[]');   // Available items only
        const equipmentIcons   = JSON.parse(equipmentInput.dataset.icons || '{}');   // one small picture per category (from the page)
        const itemWrap   = document.getElementById('item-list-wrap');           // the "Selected Equipment" block
        const itemList   = document.getElementById('item-list');                // one row per chosen item
        const dueError   = document.getElementById('due-error');
        const perIssue   = parseInt(issueForm.dataset.maxItems, 10) || 5;       // most units in one issue (Loan::MAX_ITEMS_PER_ISSUE)
        const maxLoans   = parseInt(issueForm.dataset.maxLoans, 10) || 5;       // most items one borrower can hold (Loan::MAX_LOANS_PER_BORROWER)
        let held         = parseInt(issueForm.dataset.held, 10) || 0;           // items the chosen borrower holds now (0 = no borrower yet)
        let overdueHeld  = parseInt(issueForm.dataset.overdue, 10) || 0;        // how many of those are overdue (for the borrower notice)
        let inactive     = issueForm.dataset.inactive === '1';                  // the chosen borrower is Inactive: nothing can be issued
        const maxItems   = function () {
            // Units that can be chosen now: 5 per issue, but never more than the borrower's free allowance (5 minus what they hold).
            // An inactive borrower can take nothing. The server checks all of this again when the issue is saved.
            if (inactive) return 0;
            return Math.max(0, Math.min(perIssue, maxLoans - held));
        };
        const atBorrowerLimit = function () { return inactive || held >= maxLoans; };   // the borrower cannot take anything more
        const plural = function (n, word) { return n + ' ' + word + (n === 1 ? '' : 's'); };
        const limitMessage = function () {
            // Red message under the equipment when the units chosen are more than allowed: the borrower's limit or the one for a single issue
            if (held > 0 && maxLoans - held < perIssue) {
                return 'This borrower can take only ' + plural(maxItems(), 'more unit') + ' (' + held + ' already on loan, limit ' + maxLoans + ').';
            }
            return 'You can issue at most ' + perIssue + ' units at a time.';
        };
        let limitShown = false;                                                  // true while one of the limit messages above is on screen
        const MONTHS   = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        const fmtDate  = function (iso) {
            // 2026-11-21 -> 21 Nov 2026 (one date style across the page)
            const p = (iso || '').split('-');
            return p.length === 3 ? Number(p[2]) + ' ' + MONTHS[Number(p[1]) - 1] + ' ' + p[0] : '';
        };

        // --- Borrower search: type to filter (about 300 ms after typing stops), or open the box to see the whole list ---
        let lookupTimer;
        function loadBorrowers() {
            // Ask the server: nothing typed = the full list, otherwise the matches (needs 2 characters)
            const term = borrowerInput.value.trim();
            if (term.length === 1) { resultsBox.hidden = true; return; }
            fetch(borrowerInput.dataset.url + '?q=' + encodeURIComponent(term), { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(showResults)
                .catch(function () { resultsBox.hidden = true; });
        }
        borrowerInput.addEventListener('input', function () {
            clearTimeout(lookupTimer);
            lookupTimer = setTimeout(loadBorrowers, 300);
        });
        borrowerInput.addEventListener('focus', loadBorrowers);
        borrowerInput.addEventListener('click', loadBorrowers);

        function showResults(rows) {
            // Fill the drop-down list with the matching borrowers (or a "not found" message)
            resultsBox.innerHTML = '';
            if (rows.length === 0) {
                const none = document.createElement('div');
                none.className = 'lookup-empty';
                none.append('No borrower found. ');
                const link = document.createElement('a');
                link.href = borrowerInput.dataset.registerUrl;
                link.textContent = 'Register the borrower first.';
                none.append(link);
                resultsBox.append(none);
            }
            rows.forEach(function (row) {
                const item = document.createElement('button');
                item.type = 'button';
                item.className = 'lookup-item';
                // name on the left, ID on the right (an inactive borrower is still listed, marked, so staff see why nothing can be issued)
                setLookupItem(item, row.full_name, row.student_staff_id + (String(row.is_active) === '0' ? ' · Inactive' : ''));
                item.addEventListener('click', function () { chooseBorrower(row); });
                resultsBox.append(item);
            });
            resultsBox.hidden = false;
        }

        const borrowerWarning     = document.getElementById('borrower-warning');
        const borrowerWarningText = document.getElementById('borrower-warning-text');
        const equipmentHelp       = document.getElementById('equipment-help');    // grey hint under the equipment search
        const defaultHelp         = equipmentHelp ? equipmentHelp.textContent : '';
        const noEquipment         = equipmentInput.disabled;                      // nothing at all can be lent today
        const defaultPlaceholder  = equipmentInput.placeholder;
        const borrowerChosen = function () { return (parseInt(borrowerId.value, 10) || 0) > 0; };

        function updateBorrowerNotice() {
            // ONE box under the borrower, so the messages never contradict each other:
            //   red    = the borrower already holds the most allowed, nothing can be issued (equipment search is switched off)
            //   yellow = the borrower has overdue loans, but the loan can still be issued
            const atLimit = borrowerChosen() && atBorrowerLimit();
            let text = '';
            if (atLimit && inactive) {
                text = 'This borrower is inactive, so equipment cannot be issued. Activate them on the Borrowers page first.';
            } else if (atLimit) {
                text = 'This borrower already has ' + plural(held, 'item') + ' on loan' + (overdueHeld > 0 ? ' (' + overdueHeld + ' overdue)' : '')
                     + ', the most allowed. Nothing more can be issued until an item is returned.';
            } else if (borrowerChosen() && overdueHeld > 0) {
                text = 'This borrower has ' + plural(overdueHeld, 'overdue loan') + '. You can still issue this loan.';
            }
            borrowerWarning.classList.toggle('alert-danger', atLimit);
            borrowerWarning.classList.toggle('alert-warning', !atLimit);
            borrowerWarningText.textContent = text;
            borrowerWarning.hidden = text === '';

            equipmentInput.disabled    = noEquipment || atLimit;
            equipmentInput.placeholder = atLimit ? (inactive ? 'This borrower is inactive' : 'This borrower cannot take more equipment') : defaultPlaceholder;
            if (atLimit) {
                equipmentResults.hidden = true;
                equipmentError.classList.remove('d-block');                   // the red box above already says it
                limitShown = false;
            }
            updateHelp();
        }

        function updateHelp() {
            // The grey hint says how many units can be chosen; it is hidden while a red message is showing (one message at a time)
            if (!equipmentHelp || noEquipment) return;
            const atLimit = borrowerChosen() && atBorrowerLimit();
            equipmentHelp.textContent = (borrowerChosen() && held > 0 && !atLimit)
                ? 'This borrower has ' + plural(held, 'item') + ' on loan, so you can issue up to ' + plural(maxItems(), 'more unit') + '.'
                : defaultHelp;
            equipmentHelp.hidden = atLimit || equipmentError.classList.contains('d-block');
        }

        function chooseBorrower(row) {
            // Remember the chosen borrower and show the ID and name in their own read-only boxes
            borrowerId.value = row.borrower_id;
            codeBox.textContent = row.student_staff_id;
            nameBox.textContent = row.full_name;
            borrowerBadge.textContent = initialsOf(row.full_name);
            showBorrowerCard(true);                   // the card replaces the search box
            borrowerInput.value = '';

            borrowerError.classList.remove('d-block');
            resultsBox.hidden = true;

            // Overdue warning or limit notice, and the per-borrower limit for the count, the + buttons and the search
            overdueHeld = parseInt(row.overdue_count, 10) || 0;
            held        = parseInt(row.held_count, 10) || 0;
            inactive    = String(row.is_active) === '0';
            updateBorrowerNotice();
            syncLimit();
        }

        clearButton.addEventListener('click', function () {
            // X: forget the chosen borrower, empty the ID / name boxes and go back to the search box
            borrowerId.value = '';
            borrowerInput.value = '';
            codeBox.textContent = '';
            nameBox.textContent = '';
            showBorrowerCard(false);                  // back to the search box
            held = 0;                                 // no borrower: only the limit for one issue applies
            overdueHeld = 0;
            inactive = false;
            updateBorrowerNotice();                   // hides the notice and switches the equipment search back on
            syncLimit();
            borrowerInput.focus();
        });

        document.addEventListener('click', function (event) {
            // Clicking anywhere else closes the list
            if (!resultsBox.contains(event.target) && event.target !== borrowerInput) resultsBox.hidden = true;
            if (!equipmentResults.contains(event.target) && event.target !== equipmentInput) equipmentResults.hidden = true;
        });

        // --- Chosen equipment: one row per item, each with its own due date (default = today + the item's loan days) ---
        function addDays(iso, days) {
            // Add a number of days to a date written as YYYY-MM-DD and return it in the same format
            const p = iso.split('-').map(Number);
            const d = new Date(p[0], p[1] - 1, p[2] + days);
            return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        }
        const chosenIds = function () {
            // Ids of the items already in the list (they are left out of the search results)
            return Array.from(itemList.querySelectorAll('input[name="equipment_id[]"]')).map(function (i) { return i.value; });
        };
        function refreshCount() {
            // The whole block (list + issue date) is hidden while nothing is selected
            const n = itemList.children.length;
            itemWrap.hidden = n === 0;
        }
        const totalUnits = function () {
            // Units chosen across all rows (the Qty boxes); the limit for one issue counts units, not rows
            return Array.from(itemList.querySelectorAll('input[name="qty[]"]')).reduce(function (sum, box) {
                return sum + (parseInt(box.value, 10) || 0);
            }, 0);
        };
        const tooMany = function () {
            if (borrowerChosen() && atBorrowerLimit()) { updateBorrowerNotice(); return; }   // already explained under the borrower
            equipmentError.textContent = limitMessage();
            equipmentError.classList.add('d-block');
            limitShown = true;
            updateHelp();
        };
        const unitCount = document.getElementById('unit-count');
        function syncLimit() {
            // After any Qty change, add or remove: show "(N of 5 units)" by the heading, and grey out every + button
            // once the total reaches the limit (each + also stops at its own item's free units)
            const total = totalUnits(), limit = maxItems();
            if (unitCount) {
                // "(3 of 5 units)", or "(2 of 2 units · 3 already on loan)" when the borrower already holds items
                // No count when the borrower can take nothing (the red box under the borrower explains it)
                unitCount.textContent = (borrowerChosen() && atBorrowerLimit()) ? '' : '(' + total + ' of ' + limit + ' units)';
                unitCount.classList.toggle('is-full', total >= limit);
            }
            let overItem = '';                                                   // a typed Qty above that item's free units
            itemList.querySelectorAll('.qty-stepper').forEach(function (group) {
                const box = group.querySelector('input');
                const n = parseInt(box.value, 10) || 1, max = parseInt(box.max, 10) || 1;
                group.querySelector('[data-qty-step="1"]').disabled = n >= max || total >= limit;
                if (!overItem && box.validity.rangeOverflow) {
                    const name = box.closest('tr').dataset.name;
                    overItem = 'Only ' + box.max + ' unit' + (box.max === '1' ? '' : 's') + ' of ' + name + ' can be issued now.';
                }
            });
            if (total > limit) tooMany();
            else if (overItem) {
                // Shown as soon as the number is typed, not only when Issue Equipment is pressed
                equipmentError.textContent = overItem;
                equipmentError.classList.add('d-block');
                limitShown = true;
            } else if (limitShown || equipmentError.textContent.indexOf('units at a time') !== -1) {
                equipmentError.classList.remove('d-block');
                limitShown = false;
            }
            updateHelp();
        }

        function addItem(it, due, qty) {
            // Add one equipment row (a quantity box, a due date box, a remove button) - at most maxItems units in total
            if (totalUnits() >= maxItems()) {
                tooMany();
                return;
            }
            qty = Math.max(1, Math.min(parseInt(qty, 10) || 1, it.max || 1, maxItems() - totalUnits()));
            equipmentError.classList.remove('d-block');
            itemWrap.hidden = false;                  // show the list before the date box is built (so it can be placed correctly)

            const latest = addDays(issueForm.dataset.today, it.days + parseInt(issueForm.dataset.extension, 10));   // loan period + extra days
            const row = document.createElement('tr');
            row.className = 'item-row';
            row.dataset.name = it.name;
            row.innerHTML =
                '<td class="fw-semibold item-name"></td>' +
                '<td class="item-code"></td>' +
                '<td class="item-category"></td>' +
                '<td><div class="qty-cell"><div class="input-group input-group-sm qty-stepper">' +
                        '<button type="button" class="btn btn-outline-secondary" data-qty-step="-1" aria-label="One less">&minus;</button>' +
                        '<input type="number" class="form-control text-center item-qty" name="qty[]" min="1" step="1" required aria-label="Quantity">' +
                        '<button type="button" class="btn btn-outline-secondary" data-qty-step="1" aria-label="One more">+</button>' +
                    '</div><div class="cell-sub item-max"></div></div></td>' +
                '<td class="item-issued"></td>' +
                '<td><div class="item-date"><input type="date" class="form-control" name="due_date[]" required></div>' +
                    '<input type="hidden" name="equipment_id[]"></td>' +
                '<td class="text-end"><button type="button" class="select-card-clear" title="Remove equipment" aria-label="Remove equipment">&times;</button></td>';
            row.querySelector('.item-name').textContent = it.name;
            row.querySelector('.item-code').textContent = it.code;
            row.querySelector('.item-category').textContent = it.category;
            row.querySelector('.item-issued').textContent = issueForm.dataset.issuedText;      // issue date and time (the time the page was opened; the exact time is saved when the issue is confirmed)
            row.querySelector('input[name="equipment_id[]"]').value = it.id;
            const qtyBox = row.querySelector('input[name="qty[]"]');
            qtyBox.max   = it.max;
            qtyBox.value = qty;
            // The + button greys out at the limit, so the limit is only a hover tip on the Qty box
            // (on the box, not the button: a greyed-out button shows no tip). A reserved item also says how many were reserved.
            row.querySelector('.qty-stepper').title = 'Up to ' + it.max + (it.max === 1 ? ' unit' : ' units') + ' can be issued';
            const maxNote = row.querySelector('.item-max');
            if (it.reserved > 0) maxNote.textContent = it.reserved + ' reserved';
            else maxNote.remove();
            bindStepper(row.querySelector('.qty-stepper'));                    // the - / + buttons (same as the Reserve pop-up)
            qtyBox.addEventListener('input', syncLimit);                       // keep the total within the limit for one issue
            row.title = 'Default: ' + it.days + ' day' + (it.days === 1 ? '' : 's') + ' · Maximum: ' + fmtDate(latest);   // hover hint: default and latest due date
            itemList.append(row);

            const dueBox = row.querySelector('input[type="date"]');
            dueBox.min   = issueForm.dataset.today;
            dueBox.max   = latest;
            dueBox.value = due || addDays(issueForm.dataset.today, it.days);
            if (window.enhanceDateField) window.enhanceDateField(dueBox);     // the "22 Nov 2026" box with the calendar button

            row.querySelector('.select-card-clear').addEventListener('click', function () {
                row.remove();                                                  // X: take this item off the list
                equipmentError.classList.remove('d-block');
                refreshCount();
                syncLimit();
            });
            refreshCount();
            syncLimit();
        }

        // --- Equipment search: filter the Available items by name or code as the staff member types ---
        function showEquipment() {
            const term = equipmentInput.value.trim().toLowerCase();
            const taken = chosenIds();
            equipmentResults.innerHTML = '';
            // Nothing typed = every available item that is not in the list yet; otherwise the matches by name or code
            const found = equipmentItems.filter(function (it) {
                return !taken.includes(String(it.id)) &&
                       (term === '' || it.name.toLowerCase().includes(term) || it.code.toLowerCase().includes(term));
            });
            if (found.length === 0) {
                const none = document.createElement('div');
                none.className = 'lookup-empty';
                none.textContent = 'No available equipment found.';
                equipmentResults.append(none);
            }
            found.forEach(function (it) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'lookup-item';
                setLookupItem(btn, it.name, it.code);        // name on the left, code on the right
                btn.addEventListener('click', function () {
                    addItem(it);
                    equipmentInput.value = '';
                    equipmentResults.hidden = true;
                });
                equipmentResults.append(btn);
            });
            equipmentResults.hidden = false;
        }
        equipmentInput.addEventListener('input', showEquipment);
        equipmentInput.addEventListener('focus', showEquipment);          // opening the box shows the whole list
        equipmentInput.addEventListener('click', showEquipment);

        // The page may open with items already chosen (after a failed save): put them back with the dates that were typed
        JSON.parse(issueForm.dataset.selected || '[]').forEach(function (saved) {
            const it = equipmentItems.find(function (x) { return x.id === saved.id; });
            if (it) addItem(it, saved.due || '', saved.qty || 1);
        });
        refreshCount();
        updateBorrowerNotice();
        syncLimit();

        // --- Submit: check the fields, then ask the staff member to confirm (NFR06) ---
        const confirmModal = document.getElementById('issueConfirmModal');
        issueForm.addEventListener('submit', function (event) {
            event.preventDefault();
            const hasBorrower  = borrowerChosen();                             // the hidden field starts as "0" when nobody is chosen
            const rows         = Array.from(itemList.children);
            const hasEquipment = rows.length > 0;
            borrowerError.classList.toggle('d-block', !hasBorrower);
            if (hasBorrower && atBorrowerLimit()) {                           // nothing can be issued: show only the red box under the borrower
                updateBorrowerNotice();
                dueError.classList.remove('d-block');
                return;
            }
            equipmentError.textContent = 'Please select the equipment to issue.';
            equipmentError.classList.toggle('d-block', !hasEquipment);

            // Quantity: every row needs 1 up to its free units, and all rows together at most maxItems
            let qtyProblem = '';
            rows.forEach(function (row) {
                const box = row.querySelector('input[name="qty[]"]');
                if (!qtyProblem && !box.validity.valid) {
                    qtyProblem = box.validity.rangeOverflow
                        ? 'Only ' + box.max + ' unit' + (box.max === '1' ? '' : 's') + ' of ' + row.dataset.name + ' can be issued now.'
                        : 'Enter a quantity of 1 or more for ' + row.dataset.name + '.';
                }
            });
            if (!qtyProblem && totalUnits() > maxItems()) qtyProblem = limitMessage();
            if (qtyProblem) {
                equipmentError.textContent = qtyProblem;
                equipmentError.classList.add('d-block');
            }

            // Plain-language message under the list when a due date is missing, too early or too far ahead
            let dueProblem = '';
            rows.forEach(function (row) {
                const box = row.querySelector('input[type="date"]');
                if (dueProblem || box.validity.valid) return;
                if (box.validity.valueMissing)        dueProblem = 'Please choose a due date for every item.';
                else if (box.validity.rangeUnderflow) dueProblem = 'Due date cannot be earlier than the issue date.';
                else if (box.validity.rangeOverflow)  dueProblem = 'Due date is too far ahead for ' + row.dataset.name + '. The latest allowed date is ' + fmtDate(box.max) + '.';
            });
            if (dueProblem) dueError.textContent = dueProblem;
            dueError.classList.toggle('d-block', dueProblem !== '');
            updateHelp();
            if (!hasBorrower || !hasEquipment || qtyProblem || dueProblem) return;

            bootstrap.Modal.getOrCreateInstance(confirmModal).show();
        });

        document.getElementById('confirm-issue-btn').addEventListener('click', function () {
            // Confirmed: send the form once (the button is disabled to stop a double submit)
            this.disabled = true;
            this.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Please wait...';
            issueForm.submit();
        });
    }

    // ===== SECTION 6: LOAN DETAILS PAGE =====
    // One Return pop-up and one Renew pop-up are shared by every equipment row; the row's button fills them in
    const returnModalEl = document.getElementById('returnModal');
    if (returnModalEl) {
        const returnForm  = returnModalEl.querySelector('form');
        const dateBox     = document.getElementById('return_date');
        const conditionBox = document.getElementById('condition_status');
        const dateNote    = document.getElementById('return-date-feedback');

        returnModalEl.addEventListener('show.bs.modal', function (event) {
            // Fill in the item that was chosen: loan number, name, the earliest return date (the issue date) and today as the default
            const t = event.relatedTarget;
            if (!t) return;
            document.getElementById('return-loan-id').value = t.dataset.loanId;
            document.getElementById('return-label').textContent = t.dataset.label;
            // Return All: one return date and condition for every item still out (the server works out which loans)
            const all = t.dataset.returnAll === '1';
            document.getElementById('return-all').value = all ? '1' : '0';
            document.getElementById('return-all-note').hidden = !all;
            document.getElementById('returnModalLabel').textContent = all ? 'Return All Equipment' : 'Return Equipment';
            dateBox.min   = t.dataset.issueDate;
            dateBox.value = returnForm.dataset.today;
            if (dateBox.syncDisplay) dateBox.syncDisplay();
            conditionBox.value = t.dataset.condition;
            returnForm.classList.remove('was-validated');
            const submit = document.getElementById('return-submit');
            submit.disabled = false;
            submit.textContent = all ? 'Return All' : 'Return Equipment';
        });
        returnModalEl.addEventListener('shown.bs.modal', function () {
            window.dispatchEvent(new Event('resize'));            // the date box is placed now that the pop-up is visible
        });

        returnForm.addEventListener('submit', function (event) {
            // Check the fields (plain-language message next to the return date), then send once
            returnForm.classList.add('was-validated');
            if (!dateBox.validity.valid) {
                if (dateBox.validity.valueMissing)        dateNote.textContent = 'Please choose the return date.';
                else if (dateBox.validity.rangeUnderflow) dateNote.textContent = 'Return date cannot be earlier than the issue date.';
                else if (dateBox.validity.rangeOverflow)  dateNote.textContent = 'Return date cannot be later than today.';
            }
            if (!returnForm.checkValidity()) { event.preventDefault(); return; }
            const submit = document.getElementById('return-submit');
            submit.disabled = true;
            submit.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Please wait...';
        });
    }

    const renewModalEl = document.getElementById('renewModal');
    if (renewModalEl) {
        renewModalEl.addEventListener('show.bs.modal', function (event) {
            // Remember which loan is being renewed and show its new due date
            const t = event.relatedTarget;
            if (!t) return;
            document.getElementById('renew-loan-id').value = t.dataset.loanId;
            document.getElementById('renew-due').textContent = t.dataset.nextDue;     // the due date after the renewal
            const submit = document.getElementById('renew-submit');
            submit.disabled = false;
            submit.textContent = 'Confirm';
        });
        renewModalEl.querySelector('form').addEventListener('submit', function () {
            const submit = document.getElementById('renew-submit');       // stop a double click from renewing twice
            submit.disabled = true;
            submit.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Please wait...';
        });
    }

    // Forms marked js-once (e.g. Renew All): stop a double click from sending the form twice
    document.querySelectorAll('form.js-once').forEach(function (form) {
        form.addEventListener('submit', function () {
            const submit = form.querySelector('[type="submit"]');
            submit.disabled = true;
            submit.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Please wait...';
        });
    });

    // ===== SECTION 7: SEND REMINDER POP-UP (staff dashboard) =====
    const reminderModal = document.getElementById('reminderModal');
    if (reminderModal) {
        reminderModal.addEventListener('show.bs.modal', function (event) {
            // Fill in the borrower and the items of the clicked row's "Send Reminder" button (one email for all of them)
            const t = event.relatedTarget;
            const already = t.dataset.already === '1';          // a reminder was already Sent today for one of these items (FR20)
            document.getElementById('reminder-loan-ids').value     = t.dataset.loanIds;
            document.getElementById('reminder-type').value         = t.dataset.type;
            document.getElementById('reminder-name').textContent   = t.dataset.name;
            document.getElementById('reminder-to').textContent     = t.dataset.email;
            document.getElementById('reminder-items').textContent = t.dataset.items;   // "Loan-046 – 048, Loan-050"
            // Issue No line: hidden for old loans issued before Issue Nos
            const issues = document.getElementById('reminder-issues');
            issues.textContent = t.dataset.issues || '';
            issues.hidden = document.getElementById('reminder-issues-label').hidden = !t.dataset.issues;
            document.getElementById('reminder-due').textContent    = t.dataset.due;
            const days = document.getElementById('reminder-days');
            days.textContent = t.dataset.days;                                  // "45 days overdue" or "Due tomorrow"
            days.className   = 'status-pill ms-2 ' + t.dataset.pill;            // red for overdue, yellow for due soon
            if (already) document.getElementById('reminder-warning-text').textContent = t.dataset.alreadyText;
            document.getElementById('reminder-warning').hidden     = !already;
            document.getElementById('reminder-confirm').value      = already ? '1' : '0';
            const button = document.getElementById('reminder-submit');
            button.textContent = already ? 'Send Anyway' : 'Confirm';
            button.disabled = false;
        });
        reminderModal.querySelector('form').addEventListener('submit', function () {
            // Stop a double click from sending two emails
            const button = document.getElementById('reminder-submit');
            button.disabled = true;
            button.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Sending...';
        });
    }
    // ===== SECTION 7b: LOANS TO FOLLOW UP TABS (staff dashboard) =====
    const attention = document.getElementById('follow-up');
    if (attention) {
        const openTab = function (id) {
            const tab = document.getElementById(id);
            if (tab) bootstrap.Tab.getOrCreateInstance(tab).show();
        };
        // Come back to the same tab after a reminder is sent (the page reloads)
        const savedTab = sessionStorage.getItem('dashTab');
        if (savedTab) {
            sessionStorage.removeItem('dashTab');
            openTab(savedTab);
        }
        document.querySelector('#reminderModal form').addEventListener('submit', function () {
            sessionStorage.setItem('dashTab', attention.querySelector('.filter-pill.active').id);
            const pager = document.querySelector('.tab-pane.active [data-pager]');
            if (pager) sessionStorage.setItem('dashPage', pager.dataset.page || '1');   // and the same page
        });
        // Click a borrower's row (or press Enter / Space on it): show or hide that borrower's loans under the row
        document.querySelectorAll('tr[data-follow-toggle]').forEach(function (row) {
            const toggle = function () {
                const open = row.getAttribute('aria-expanded') !== 'true';
                row.setAttribute('aria-expanded', open ? 'true' : 'false');
                document.getElementById(row.dataset.followToggle).hidden = !open;
            };
            row.addEventListener('click', function (event) {
                if (event.target.closest('a, button')) return;   // the borrower name link and Send Reminder do their own thing
                toggle();
            });
            row.addEventListener('keydown', function (event) {
                if (event.target !== row || (event.key !== 'Enter' && event.key !== ' ')) return;
                event.preventDefault();
                toggle();
            });
        });
        // The Due Soon and Overdue tiles open the matching tab
        document.querySelectorAll('[data-open-tab]').forEach(function (tile) {
            tile.addEventListener('click', function () { openTab(tile.dataset.openTab); });
        });
        // Page numbers under each table: "Showing 1-5 of 20" + Previous / 1 2 3 / Next (same look as the other lists)
        const savedPage = parseInt(sessionStorage.getItem('dashPage') || '1', 10);
        sessionStorage.removeItem('dashPage');
        document.querySelectorAll('[data-pager]').forEach(function (pager) {
            const rows    = Array.from(pager.closest('.table-card').querySelectorAll('tbody tr.follow-row'));
            const perPage = parseInt(pager.dataset.perPage, 10);
            const pages   = Math.max(1, Math.ceil(rows.length / perPage));
            const info    = pager.querySelector('[data-pager-info]');
            const list    = pager.querySelector('[data-pager-pages]');

            const item = function (label, page, state) {
                // One page button; state is 'active', 'disabled' or ''
                const li = document.createElement('li');
                li.className = 'page-item' + (state ? ' ' + state : '');
                const a = document.createElement(page ? 'a' : 'span');
                a.className = 'page-link';
                a.textContent = label;
                if (page) {
                    a.href = '#';
                    a.addEventListener('click', function (event) { event.preventDefault(); if (!state) show(page); });
                }
                li.appendChild(a);
                list.appendChild(li);
            };
            const show = function (page) {
                page = Math.min(Math.max(1, page), pages);
                pager.dataset.page = page;
                const from = (page - 1) * perPage;
                rows.forEach(function (row, i) {
                    row.hidden = i < from || i >= from + perPage;
                    const detail = row.nextElementSibling;                          // the row's item list (Loans to Follow Up)
                    if (detail && detail.classList.contains('follow-detail')) {
                        detail.hidden = row.hidden || row.getAttribute('aria-expanded') !== 'true';
                    }
                });
                info.textContent = 'Showing ' + (from + 1) + '–' + Math.min(from + perPage, rows.length) + ' of ' + rows.length;

                // At most 5 page numbers around the current page, with 1 and the last page at the ends
                list.innerHTML = '';
                if (pages === 1) return;
                const first = Math.max(1, page - 2), last = Math.min(pages, page + 2);
                item('Previous', page - 1, page === 1 ? 'disabled' : '');
                if (first > 1) { item('1', 1, ''); if (first > 2) item('…', 0, 'disabled'); }
                for (let p = first; p <= last; p++) item(String(p), p, p === page ? 'active' : '');
                if (last < pages) { if (last < pages - 1) item('…', 0, 'disabled'); item(String(pages), pages, ''); }
                item('Next', page + 1, page === pages ? 'disabled' : '');
            };
            show(pager.closest('.tab-pane').classList.contains('active') ? savedPage : 1);
        });
    }
    // ===== SECTION 8: CLICKABLE ROWS (Notifications, Reports, Dashboard) =====
    document.querySelectorAll('tr[data-href]').forEach(function (row) {
        // Clicking anywhere on the row opens that loan's details
        row.addEventListener('click', function (event) {
            if (event.target.closest('a, button')) return;   // buttons inside the row (e.g. Send Reminder) do their own thing
            window.location.href = row.dataset.href;
        });
    });

    // ===== SECTION 9: DELETE EQUIPMENT POP-UP (Manage Equipment page) =====
    const deleteModal = document.getElementById('deleteModal');
    if (deleteModal) {
        deleteModal.addEventListener('show.bs.modal', function (event) {
            // Fill in which item is being deleted
            const t = event.relatedTarget;
            document.getElementById('delete-equipment-id').value        = t.dataset.id;
            document.getElementById('delete-submit').disabled = false;
        });
        deleteModal.querySelector('form').addEventListener('submit', function () {
            // Stop a double click from sending the delete twice
            document.getElementById('delete-submit').disabled = true;
        });
    }

    // ===== SECTION 10: DELETE BORROWER POP-UP (Manage Borrowers page) =====
    const deleteBorrowerModal = document.getElementById('deleteBorrowerModal');
    if (deleteBorrowerModal) {
        deleteBorrowerModal.addEventListener('show.bs.modal', function (event) {
            // Fill in which borrower is being deleted
            const t = event.relatedTarget;
            document.getElementById('delete-borrower-id').value         = t.dataset.id;
            document.getElementById('delete-borrower-submit').disabled  = false;
        });
        deleteBorrowerModal.querySelector('form').addEventListener('submit', function () {
            // Stop a double click from sending the delete twice
            document.getElementById('delete-borrower-submit').disabled = true;
        });
    }

    // ===== SECTION 10b: RESERVE / CANCEL RESERVATION POP-UPS (student pages and staff Reservations page) =====
    // The button that opens the pop-up carries data-id, data-name, ...; each [data-fill="name"] inside gets that value
    // Quantity - / + buttons (Reserve pop-up): keep the number between its min and max, and grey out a button at the limit
    function updateSteppers(scope) {
        scope.querySelectorAll(".qty-stepper").forEach(function (group) {
            const box = group.querySelector("input");
            const n = parseInt(box.value, 10) || 1, min = parseInt(box.min, 10) || 1, max = parseInt(box.max, 10) || 1;
            group.querySelector('[data-qty-step="-1"]').disabled = n <= min;
            group.querySelector('[data-qty-step="1"]').disabled  = n >= max;
        });
    }
    function bindStepper(group) {
        // Wire one - / + group (also used by the rows added on the Issue Equipment page).
        // Only once per group: rows the Issue page fills in on load already exist when the page-wide loop below runs,
        // and wiring them twice made one + click add 2 and re-enabled + above the issue limit.
        if (group.dataset.stepperBound) return;
        group.dataset.stepperBound = '1';
        const box = group.querySelector("input");
        group.querySelectorAll("[data-qty-step]").forEach(function (btn) {
            btn.addEventListener("click", function () {
                const min = parseInt(box.min, 10) || 1, max = parseInt(box.max, 10) || 1;
                box.value = Math.min(max, Math.max(min, (parseInt(box.value, 10) || 1) + parseInt(btn.dataset.qtyStep, 10)));
                box.dispatchEvent(new Event("input", { bubbles: true }));     // the same checks as typing a number
            });
        });
        box.addEventListener("input", function () { updateSteppers(group.parentNode); });
        updateSteppers(group.parentNode);
    }
    document.querySelectorAll(".qty-stepper").forEach(bindStepper);

    document.querySelectorAll(".js-fill-modal").forEach(function (modal) {
        modal.addEventListener("show.bs.modal", function (event) {
            const t = event.relatedTarget;
            modal.querySelectorAll("[data-fill]").forEach(function (el) {
                const value = t.dataset[el.dataset.fill] || "";
                if (el.tagName === "INPUT") el.value = value; else el.textContent = value;
            });
            // Coloured labels: the class comes from the button (e.g. data-pill="pill-overdue")
            modal.querySelectorAll("[data-fill-class]").forEach(function (el) {
                if (!el.dataset.baseClass) el.dataset.baseClass = el.className;
                el.className = el.dataset.baseClass + " " + (t.dataset[el.dataset.fillClass] || "");
            });
            // Lines with nothing to show are hidden (e.g. Returned On for a loan still out)
            modal.querySelectorAll("[data-hide-if-empty]").forEach(function (el) {
                el.hidden = !(t.dataset[el.dataset.hideIfEmpty] || "");
            });
            // Number boxes with a limit from the clicked button (e.g. Reserve quantity: 1 up to the units the student can take)
            modal.querySelectorAll("[data-fill-max]").forEach(function (el) {
                el.max   = t.dataset[el.dataset.fillMax] || "1";
                el.value = el.dataset.fillStart === "max" ? el.max : "1";      // Cancel starts at all units, Reserve at 1
                updateSteppers(modal);
            });
            // Parts that only matter when the line holds more than 1 unit (e.g. "Units to cancel")
            modal.querySelectorAll("[data-show-if-many]").forEach(function (el) {
                el.hidden = (parseInt(t.dataset.qty, 10) || 1) <= 1;
            });
            modal.querySelectorAll("[data-submit-once]").forEach(function (b) { b.disabled = false; });
        });
        const form = modal.querySelector("form");             // view-only pop-ups (My Loans details) have no form
        if (form) form.addEventListener("submit", function () {
            // Stop a double click from sending the form twice
            modal.querySelectorAll("[data-submit-once]").forEach(function (b) { b.disabled = true; });
        });
    });

    // ===== SECTION 10b: ISSUE GROUPS (My Loans, Borrower History) - click an Issue heading to show or hide its loans =====
    (function () {
        const setOpen = function (head, open) {
            head.setAttribute('aria-expanded', open ? 'true' : 'false');
            const table = head.closest('table');
            table.querySelectorAll('[data-issue-line="' + head.dataset.issueToggle + '"]').forEach(function (row) { row.hidden = !open; });
        };
        document.querySelectorAll('[data-issue-toggle]').forEach(function (head) {
            const toggle = function () { setOpen(head, head.getAttribute('aria-expanded') !== 'true'); };
            head.addEventListener('click', toggle);
            head.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); toggle(); }
            });
        });
        document.querySelectorAll('[data-issues-all]').forEach(function (button) {
            button.addEventListener('click', function () {
                const box = document.getElementById(button.dataset.issuesTable);
                if (box) box.querySelectorAll('[data-issue-toggle]').forEach(function (head) { setOpen(head, button.dataset.issuesAll === 'open'); });
            });
        });
    })();

    // My Loans opened from a Collected reservation: bring the loan into view and highlight it briefly
    const focusRow = document.getElementById('focus-loan');
    if (focusRow) {
        focusRow.classList.add('loan-focus');
        const bring = function () {                                   // after the page (styles, fonts) has its final height
            focusRow.scrollIntoView({ block: 'center' });
            setTimeout(function () { focusRow.classList.remove('loan-focus'); }, 2500);
        };
        if (document.readyState === 'complete') bring(); else window.addEventListener('load', bring);
    }

    // ===== SECTION 11: SUCCESS / WARNING POP-UP (all staff and admin pages) =====
    // The page's green (success) or red (error) message is shown as a centred pop-up instead of a bar.
    // If something goes wrong here, the normal alert stays on the page.
    const flashModalEl = document.getElementById('flashModal');
    if (flashModalEl && window.bootstrap) {
        const flashAlerts = document.querySelectorAll('.app-content .alert-dismissible.alert-success, .app-content .alert-dismissible.alert-danger');
        if (flashAlerts.length) {
            // If there is both an error and a success, show the error
            let shown = flashAlerts[0];
            flashAlerts.forEach(function (a) { if (a.classList.contains('alert-danger')) shown = a; });
            const isSuccess = shown.classList.contains('alert-success');

            const textEl = shown.querySelector('span');
            document.getElementById('flash-message').textContent = textEl ? textEl.textContent.trim() : shown.textContent.trim();
            document.getElementById('flash-title').textContent   = isSuccess ? 'Success!' : 'Warning!';
            document.getElementById('flash-icon').className      = 'flash-icon ' + (isSuccess ? 'flash-success' : 'flash-warning');
            document.getElementById('flash-svg-success').classList.toggle('d-none', !isSuccess);
            document.getElementById('flash-svg-warning').classList.toggle('d-none', isSuccess);

            // A message with a link (e.g. "View Loan #12") keeps that link as a second button
            const link  = shown.querySelector('a');
            const extra = document.getElementById('flash-extra');
            if (link) {
                extra.href = link.getAttribute('href');
                extra.textContent = link.textContent.trim();
                if (link.target) { extra.target = link.target; extra.rel = 'noopener'; }       // e.g. Print Slip opens in a new tab
                extra.classList.remove('d-none');
            }

            flashAlerts.forEach(function (a) { a.remove(); });      // the pop-up replaces the bar
            const flashModal = new bootstrap.Modal(flashModalEl);
            flashModalEl.addEventListener('shown.bs.modal', function () {
                document.getElementById('flash-ok').focus();
            });
            flashModal.show();
        }
    }

    // ===== SECTION 12: ADD / EDIT USER POP-UP (Administrator dashboard) =====
    const staffModal = document.getElementById('staffModal');
    if (staffModal) {
        const staffForm     = staffModal.querySelector('form');
        const passwordWrap  = document.getElementById('staff-password-wrap');
        const passwordInput = document.getElementById('password');
        const roleWrap      = document.getElementById('staff-role-wrap');
        const roleSelect    = document.getElementById('role');

        // Add mode shows the Initial Password box; Edit mode hides and switches it off
        const setStaffMode = function (editing) {
            document.getElementById('staff-modal-title').textContent = editing ? 'Edit User Account' : 'Add User Account';
            passwordWrap.classList.toggle('d-none', editing);
            passwordInput.disabled = editing;
            roleWrap.classList.toggle('d-none', editing);
            roleSelect.disabled = editing;
        };

        staffModal.addEventListener('show.bs.modal', function (event) {
            const t = event.relatedTarget;
            if (!t) return;                                   // opened by the server after a failed save: keep what is shown

            // Opened by the Add button or an Edit icon: start from a clean form
            const editing = t.dataset.mode === 'edit';
            staffForm.classList.remove('was-validated');
            staffForm.querySelectorAll('.is-invalid').forEach(function (f) { f.classList.remove('is-invalid'); });
            document.getElementById('staff-user-id').value = editing ? t.dataset.userId : '0';
            document.getElementById('full_name').value     = editing ? t.dataset.userName : '';
            document.getElementById('email').value         = editing ? t.dataset.userEmail : '';
            roleSelect.value = 'LaboratoryStaff';           // new accounts start as Laboratory Staff
            passwordInput.value = '';
            setStaffMode(editing);
        });

        staffModal.addEventListener('shown.bs.modal', function () {
            document.getElementById('full_name').focus();
        });

        // The server asks for the pop-up to be open (after a failed save, or an old ?add=1 / ?edit=ID link)
        setStaffMode(staffModal.dataset.edit === '1');
        if (staffModal.dataset.open === '1' && window.bootstrap) {
            new bootstrap.Modal(staffModal).show();
        }
    }

    // ===== SECTION 13: REGISTER / EDIT BORROWER POP-UP (Manage Borrowers page) =====
    const borrowerModal = document.getElementById('borrowerModal');
    if (borrowerModal) {
        const borrowerForm = borrowerModal.querySelector('form');
        const registeredWrap = document.getElementById('borrower-registered-wrap');
        const updatedWrap = document.getElementById('borrower-updated-wrap');

        // Register mode hides "Registered By" and "Last Updated By"; Edit mode shows them
        const setBorrowerMode = function (editing) {
            document.getElementById('borrower-modal-title').textContent = editing ? 'Edit Borrower' : 'Register Borrower';
            registeredWrap.classList.toggle('d-none', !editing);
            if (updatedWrap) updatedWrap.classList.toggle('d-none', !editing);
        };

        borrowerModal.addEventListener('show.bs.modal', function (event) {
            const t = event.relatedTarget;
            if (!t) return;                                   // opened by the server after a failed save: keep what is shown

            // Opened by the Register button or an Edit icon: start from a clean form
            const editing = t.dataset.mode === 'edit';
            borrowerForm.classList.remove('was-validated');
            borrowerForm.querySelectorAll('.is-invalid').forEach(function (f) { f.classList.remove('is-invalid'); });
            document.getElementById('borrower-id').value      = editing ? t.dataset.id : '0';
            document.getElementById('student_staff_id').value = editing ? t.dataset.studentId : '';
            document.getElementById('full_name').value        = editing ? t.dataset.name : '';
            document.getElementById('email').value            = editing ? t.dataset.email : '';
            document.getElementById('contact_number').value   = editing ? t.dataset.contact : '';
            document.getElementById('registered_by').value    = (editing && t.dataset.registeredBy) ? t.dataset.registeredBy : 'Not recorded';
            const borrowerUpdated = document.getElementById('updated_by');
            if (borrowerUpdated) borrowerUpdated.value = (editing && t.dataset.updated) ? t.dataset.updated : 'No edits recorded';
            setBorrowerMode(editing);
        });

        borrowerModal.addEventListener('shown.bs.modal', function () {
            document.getElementById('student_staff_id').focus();
        });

        // The server asks for the pop-up to be open (after a failed save, or an old ?add=1 / ?edit=ID link)
        setBorrowerMode(borrowerModal.dataset.edit === '1');
        if (borrowerModal.dataset.open === '1' && window.bootstrap) {
            new bootstrap.Modal(borrowerModal).show();
        }
    }

    // ===== SECTION 14: REGISTER / EDIT EQUIPMENT POP-UP (Manage Equipment page) =====
    const equipmentModal = document.getElementById('equipmentModal');
    if (equipmentModal) {
        const equipmentForm = equipmentModal.querySelector('form');
        const equipmentRegisteredWrap = document.getElementById('equipment-registered-wrap');

        // Register mode hides "Registered By"; Edit mode shows it
        const setEquipmentMode = function (editing) {
            document.getElementById('equipment-modal-title').textContent = editing ? 'Edit Equipment' : 'Register Equipment';
            equipmentRegisteredWrap.classList.toggle('d-none', !editing);
            document.getElementById('equipment-availability-wrap').classList.toggle('d-none', !editing);
        };

        equipmentModal.addEventListener('show.bs.modal', function (event) {
            const t = event.relatedTarget;
            if (!t) return;                                   // opened by the server (failed save / duplicate warning): keep what is shown

            // Opened by the Register button or an Edit icon: start from a clean form
            const editing = t.dataset.mode === 'edit';
            equipmentForm.classList.remove('was-validated');
            equipmentForm.querySelectorAll('.is-invalid').forEach(function (f) { f.classList.remove('is-invalid'); });

            // Drop any duplicate warning left over from an earlier attempt
            const warning = document.getElementById('equipment-warning');
            if (warning) warning.remove();
            document.getElementById('equipment-submit').textContent = 'Save';

            document.getElementById('equipment-id').value           = editing ? t.dataset.id : '0';
            document.getElementById('equipment_code').value         = editing ? t.dataset.code : equipmentModal.dataset.nextCode;   // new item: suggest the next code (can be changed)
            document.getElementById('name').value                   = editing ? t.dataset.name : '';
            document.getElementById('category').value               = editing ? t.dataset.category : '';
            document.getElementById('quantity').value               = editing ? t.dataset.quantity : '1';
            document.getElementById('damaged_qty').value            = editing ? t.dataset.damaged : '0';
            document.getElementById('condition_status').value       = editing ? t.dataset.condition : 'Good';
            document.getElementById('default_loan_days').value      = editing ? t.dataset.days : '7';
            document.getElementById('availability_view').value      = editing ? t.dataset.inUse : '';   // e.g. "3 available · 1 on loan"
            document.getElementById('registered_by').value          = (editing && t.dataset.registeredBy) ? t.dataset.registeredBy : 'Not recorded';
            const equipmentUpdated = document.getElementById('updated_by');
            if (equipmentUpdated) equipmentUpdated.value = (editing && t.dataset.updated) ? t.dataset.updated : 'No edits recorded';
            setEquipmentMode(editing);
        });

        equipmentModal.addEventListener('shown.bs.modal', function () {
            document.getElementById('equipment_code').focus();
        });

        // The server asks for the pop-up to be open (after a failed save, a duplicate warning, or an old ?add=1 / ?edit=ID link)
        setEquipmentMode(equipmentModal.dataset.edit === '1');
        if (equipmentModal.dataset.open === '1' && window.bootstrap) {
            new bootstrap.Modal(equipmentModal).show();
        }
    }

    // ===== SECTION 3: LOGIN + ADMIN FORMS =====
    // Bootstrap client-side validation for any form with .needs-validation
    document.querySelectorAll('form.needs-validation').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
            } else {
                // Prevent double submission
                const button = form.querySelector('button[type="submit"]');
                if (button) {
                    button.disabled = true;
                    button.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Please wait...';
                }
            }
            form.classList.add('was-validated');
        });

        // A field the server marked as wrong (red border + message) clears itself as soon as the typed value is valid
        form.querySelectorAll('.is-invalid').forEach(function (field) {
            const clearWhenValid = function () {
                if (field.checkValidity()) {
                    field.classList.remove('is-invalid');
                }
            };
            field.addEventListener('input', clearWhenValid);
            field.addEventListener('change', clearWhenValid);
        });
    });

    // ===== SECTION 15: BORROWER HISTORY PAGE =====
    // The search box opens a drop-down of borrowers (all of them when empty, the matches while typing); picking one opens that history
    const historyLookup = document.getElementById('history-lookup');
    if (historyLookup) {
        const historyInput   = historyLookup.querySelector('input');
        const historyResults = historyLookup.querySelector('.lookup-results');
        let   historyTimer;
        const showHistoryList = function () {
            const term = historyInput.value.trim();
            if (term.length === 1) { historyResults.hidden = true; return; }
            fetch(historyInput.dataset.url + '?q=' + encodeURIComponent(term), { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.json(); })
                .then(function (rows) {
                    historyResults.innerHTML = '';
                    if (rows.length === 0) {
                        const none = document.createElement('div');
                        none.className = 'lookup-empty';
                        none.textContent = 'No borrower found.';
                        historyResults.append(none);
                    }
                    rows.forEach(function (row) {
                        const item = document.createElement('a');
                        item.className = 'lookup-item text-decoration-none';
                        item.href = historyInput.dataset.historyUrl + '?borrower=' + encodeURIComponent(row.borrower_id);
                        setLookupItem(item, row.full_name, row.student_staff_id);   // name on the left, ID on the right
                        historyResults.append(item);
                    });
                    historyResults.hidden = false;
                })
                .catch(function () { historyResults.hidden = true; });
        };
        historyInput.addEventListener('focus', showHistoryList);
        historyInput.addEventListener('click', showHistoryList);
        historyInput.addEventListener('input', function () {
            clearTimeout(historyTimer);
            historyTimer = setTimeout(showHistoryList, 300);
        });
        document.addEventListener('click', function (event) {
            if (!historyLookup.contains(event.target)) historyResults.hidden = true;
        });
    }

    // ===== SECTION 16: EQUIPMENT LOAN DETAILS LIST (search as you type) =====
    // The list searches by itself about 0.4 s after typing stops (Enter and the Search button still work too)
    const recordsSearch = document.getElementById('records-search');
    if (recordsSearch) {
        let recordsTimer;
        recordsSearch.addEventListener('input', function () {
            clearTimeout(recordsTimer);
            recordsTimer = setTimeout(function () { recordsSearch.form.submit(); }, 400);
        });
        // After a search the page reloads: put the cursor back at the end of the text so typing can continue
        if (recordsSearch.value !== '') {
            recordsSearch.focus();
            recordsSearch.setSelectionRange(recordsSearch.value.length, recordsSearch.value.length);
        }
    }

    // ===== SECTION 17: RESERVATION RULES POP-UP (student Equipment page) =====
    // Opens by itself only the first time on this browser (remembered in localStorage), so it does not come back on later visits.
    // OK, the X, Esc or a click outside closes it. The "How reservations work" link opens it again at any time.
    const rulesModal = document.getElementById('rulesModal');
    if (rulesModal) {
        let seen = false;
        try { seen = localStorage.getItem('reserveRulesSeen') === '1'; } catch (err) { /* storage blocked: just show it */ }
        // Skip it this time if another pop-up (e.g. a success message) is already open
        if (!seen && !document.body.classList.contains('modal-open')) {
            bootstrap.Modal.getOrCreateInstance(rulesModal).show();
            try { localStorage.setItem('reserveRulesSeen', '1'); } catch (err) { /* ignore */ }
        }
    }

    // ===== SECTION 18: REPORTS PAGE - Report Category -> Report -> the dates that report uses =====
    // Each report option carries data-group (its category) and data-input = asof / range / none.
    const reportGroup = document.getElementById('report-group');
    const reportType  = document.getElementById('report-type');
    if (reportGroup && reportType) {
        const placeholder = reportType.options[0];
        const allReports  = Array.from(reportType.options).slice(1);   // kept aside; the list is rebuilt per category

        const showInputs = function () {
            const opt  = reportType.options[reportType.selectedIndex];
            const kind = opt && opt.value ? opt.dataset.input : '';
            document.querySelectorAll('[data-report-input]').forEach(function (box) {
                box.hidden = box.dataset.reportInput !== kind;
            });
            reportType.classList.remove('is-invalid');
        };

        const fillReports = function (keepChoice) {
            // Only the chosen category's reports; a new category starts at "Select a report"
            const chosen = keepChoice ? reportType.value : '';
            reportType.innerHTML = '';
            reportType.appendChild(placeholder);
            allReports.forEach(function (o) {
                if (o.dataset.group === reportGroup.value) reportType.appendChild(o);
            });
            reportType.value = chosen;
            if (!reportType.value) placeholder.selected = true;
            reportType.disabled = !reportGroup.value;
            showInputs();
        };

        const clearOld = function () {
            // A different category or report was chosen: take the old report away until Generate is clicked
            const result = document.getElementById('report-result');
            const hint   = document.getElementById('report-hint');
            const start  = document.getElementById('report-start');
            if (result) result.remove();
            if (start) start.hidden = true;
            if (hint) {
                hint.textContent = reportType.value ? 'Click Generate to see this report.' : 'Choose a report and click Generate.';
                hint.hidden = false;
            }
        };

        // From / To: To cannot be before From, From cannot be after To (and neither after today: max set in the page)
        const fromBox = document.getElementById('from');
        const toBox   = document.getElementById('to');
        if (fromBox && toBox) {
            const today = toBox.max;
            const limit = function () {
                toBox.min   = fromBox.value;
                fromBox.max = toBox.value && toBox.value < today ? toBox.value : today;
                [fromBox, toBox].forEach(function (box) { box.classList.remove('is-invalid'); });
            };
            const check = function (event) {
                // A typed or pasted date outside the limits is caught here as well
                const box = event.target;
                if (box.value && ((box.max && box.value > box.max) || (box.min && box.value < box.min))) {
                    event.preventDefault();
                    box.classList.add('is-invalid');
                    const msg = box.parentElement.querySelector('.field-error');
                    if (msg) msg.textContent = box.value > today ? 'Please choose today or an earlier date.'
                        : (box === toBox ? 'End date cannot be earlier than the start date.' : 'Start date cannot be later than the end date.');
                }
            };
            fromBox.addEventListener('change', limit);
            toBox.addEventListener('change', limit);
            fromBox.addEventListener('invalid', check);
            toBox.addEventListener('invalid', check);
        }

        // Due From / To (Due for return): today or later, and Due To cannot be before Due From
        const dueFrom = document.getElementById('due-from');
        const dueTo   = document.getElementById('due-to');
        if (dueFrom && dueTo) {
            const firstDay = dueFrom.min;   // today
            dueFrom.addEventListener('change', function () {
                dueTo.min = dueFrom.value && dueFrom.value > firstDay ? dueFrom.value : firstDay;
                [dueFrom, dueTo].forEach(function (box) { box.classList.remove('is-invalid'); });
            });
            dueTo.addEventListener('change', function () { dueTo.classList.remove('is-invalid'); });
            [dueFrom, dueTo].forEach(function (box) {
                box.addEventListener('invalid', function (event) {
                    // A typed or pasted date before the limit is caught here as well
                    if (box.value && box.min && box.value < box.min) {
                        event.preventDefault();
                        box.classList.add('is-invalid');
                        box.parentElement.querySelector('.field-error').textContent = box === dueTo && box.value >= firstDay
                            ? 'End date cannot be earlier than the start date.'
                            : 'Please choose today or a later date. Items due earlier are in the Overdue report.';
                    }
                });
            });
        }

        reportGroup.addEventListener('change', function () { fillReports(false); clearOld(); });
        reportType.addEventListener('change', function () { showInputs(); clearOld(); });
        fillReports(true);   // on page load: keep the report that was generated
    }

});
