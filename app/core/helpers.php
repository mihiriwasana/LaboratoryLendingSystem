<?php
/**
 * CORE: Small global helper functions used in controllers and views.
 *
 * Sections: HTML output, URLs, flash messages, CSRF protection, pagination.
 */

/** Escape output for HTML. */
function e(?string $value): string
{
    // Make text safe to print in HTML (prevents XSS)
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/** Build an application URL, e.g. url('login'). */
function url(string $path = ''): string
{
    // Full link to a page, e.g. url('login')
    return BASE_URL . '/' . ltrim($path, '/');
}

/** Build a URL to a file in public/assets. */
function asset(string $path): string
{
    // Link to a CSS / JS file inside public/assets; the file's last-changed time is added (?v=...) so the browser always loads the newest version
    $url  = BASE_URL . '/assets/' . ltrim($path, '/');
    $file = dirname(APP_ROOT) . '/public/assets/' . ltrim($path, '/');
    return is_file($file) ? $url . '?v=' . filemtime($file) : $url;
}

/** Set a one-time message, or read (and clear) it when $message is null. */
function flash(string $key, ?string $message = null): ?string
{
    // Save a one-time message for the next page (e.g. "Staff account created"), or read and clear it
    if ($message !== null) {
        $_SESSION['flash'][$key] = $message;
        return null;
    }
    $value = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $value;
}

/* ---------- CSRF protection ---------- */

function csrf_token(): string
{
    // Create (once per session) the secret token that proves a form came from our site
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    // Hidden input that goes inside every POST form
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

function verify_csrf(): bool
{
    // Check the submitted token matches the one stored in the session
    return isset($_POST['csrf_token'])
        && hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token']);
}


/* ---------- Dates ---------- */

function fmt_date(?string $value): string
{
    // One date style everywhere on screen: 2026-11-21 becomes "21 Nov 2026" (empty or invalid values give "")
    $time = $value ? strtotime($value) : false;
    return $time ? date('j M Y', $time) : '';
}

function fmt_datetime(?string $value): string
{
    // Date and time in the same style: "21 Nov 2026, 2:05 PM"
    $time = $value ? strtotime($value) : false;
    return $time ? date('j M Y, g:i A', $time) : '';
}

function loan_ref(int $id): string
{
    // Loan number shown to people: 7 becomes "Loan-007" (the database keeps the plain number)
    return 'Loan-' . str_pad((string) $id, 3, '0', STR_PAD_LEFT);
}

function fmt_collect_by(?string $value): string
{
    // Reservation deadline with the weekday, so students notice it: "Tue 19 Dec 2026, 5:00 PM"
    $time = $value ? strtotime($value) : false;
    return $time ? date('D j M Y, g:i A', $time) : '';
}

function fmt_time(?string $value): string
{
    // Just the time ("8:57 PM"); empty when no time was recorded (00:00:00)
    $time = $value ? strtotime($value) : false;
    return ($time && date('His', $time) !== '000000') ? date('g:i A', $time) : '';
}

function fmt_date_time(?string $value): string
{
    // Date with the time ("21 Nov 2026, 2:05 PM"); a time of exactly 00:00:00 means "not recorded", so only the date shows
    $time = $value ? strtotime($value) : false;
    if (!$time) {
        return '';
    }
    return date('His', $time) === '000000' ? date('j M Y', $time) : date('j M Y, g:i A', $time);
}

/* ---------- Record details in the Edit pop-ups ("Registered By" and "Last Updated By") ----------
   Both boxes use ONE format: "Name · 31 Dec 2026, 3:15 PM". */

function record_stamp(?string $name, ?string $at, string $noName = 'Not recorded'): string
{
    // Who and when in one line. No name gives $noName; no date (older records) gives the name only - a date is never invented
    $who = ($name ?? '') !== '' ? $name : $noName;
    return $at ? $who . ' · ' . fmt_datetime($at) : $who;
}

function registered_stamp(?string $name, ?string $at, bool $online = false): string
{
    // "Registered By": the staff member and date; a student who registered on the website has no staff member
    return record_stamp($name, $at, $online ? 'Self-registered online' : 'Not recorded');
}

function last_updated(?string $name, ?string $at): string
{
    // "Last Updated By": never edited (or edited before this was recorded) gives "No edits recorded"
    return $at ? record_stamp($name, $at) : 'No edits recorded';
}

function borrower_registered(array $b): string
{
    // Registered By for a borrower row. No staff member + a login password = they registered online
    // (staff accounts are only deactivated, never deleted, so created_by is not emptied later; the same rule as the Profile page)
    $online = empty($b['created_by']) && !empty($b['password_hash']);
    return registered_stamp($b['registered_by_name'] ?? null, $b['registered_at'] ?? null, $online);
}

function equipment_registered(array $e): string
{
    // Registered By for an equipment row (items registered before registered_at existed show the name only)
    return registered_stamp($e['registered_by_name'] ?? null, $e['registered_at'] ?? null);
}


/* ---------- Pagination ---------- */

function paginate(int $total, int $page, int $perPage = 10): array
{
    // Work out the page count and SQL offset for a list of $total rows (used by every list page)
    $pages  = max(1, (int) ceil($total / $perPage));
    $page   = min(max(1, $page), $pages);            // keep the page number inside 1..$pages
    $offset = ($page - 1) * $perPage;

    return [
        'total'   => $total,
        'page'    => $page,
        'pages'   => $pages,
        'perPage' => $perPage,
        'offset'  => $offset,
        'from'    => $total ? $offset + 1 : 0,        // first row number shown, e.g. 11
        'to'      => min($offset + $perPage, $total), // last row number shown, e.g. 20
    ];
}


/* ---------- Icons ---------- */

function avatar_html(string $name, string $imageBase): string
{
    // Avatar content: the role's picture (public/assets/img/avatars/<base>.svg/png/jpg/jpeg/webp) when it exists,
    // otherwise the person's initials (first letter of the first two words: "Mihiri Wijerathne" = MW)
    foreach (['svg', 'png', 'jpg', 'jpeg', 'webp'] as $ext) {
        if (is_file(dirname(APP_ROOT) . '/public/assets/img/avatars/' . $imageBase . '.' . $ext)) {
            return '<img src="' . e(asset('img/avatars/' . $imageBase . '.' . $ext)) . '" alt="">';
        }
    }
    $parts = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY);
    $initials = count($parts) >= 2
        ? mb_substr($parts[0], 0, 1) . mb_substr($parts[1], 0, 1)
        : mb_substr($parts[0] ?? '?', 0, 2);            // single-word name: first two letters
    return e(mb_strtoupper($initials));
}

function icon(string $name): string
{
    // Small inline picture (SVG) for action links, e.g. icon('pencil'). It takes the colour of the link text.
    $paths = [
        'pencil'  => '<path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z"/>',
        'eye'     => '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off' => '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>',
        'history' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'mail'    => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
        'key'     => '<circle cx="8" cy="15" r="4"/><path d="M10.8 12.2L20 3"/><path d="M16 7l3 3"/>',
        'power'   => '<path d="M12 3v9"/><path d="M6.4 6.4a8 8 0 1 0 11.2 0"/>',
        'check'   => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
        'return'  => '<polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"/>',
        'profile' => '<circle cx="9" cy="7" r="4"/><path d="M2 21v-2a4 4 0 0 1 4-4h5"/><path d="M16.5 14.5a1.4 1.4 0 0 1 2 2L14 21l-3 .8.8-3z"/>',
        'logout'  => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'phone'   => '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/>',
        'trash'   =>'<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M6 6l1 14h10l1-14"/><path d="M10 11v6M14 11v6"/>',
    ];
    return '<svg class="action-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" '
         . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}



function batch_ref(int $id): string
{
    // Issue number shown to people: items issued together share one, e.g. 4 becomes "Issue-004"
    return 'Issue-' . str_pad((string) $id, 3, '0', STR_PAD_LEFT);
}

function loan_nos(array $codes): string
{
    // Loan numbers of one line: "Loan-061", "Loan-061 – 063" when they follow each other, else "Loan-061, Loan-065"
    sort($codes);
    if (count($codes) <= 1) {
        return (string) ($codes[0] ?? '');
    }
    $last = end($codes);
    $n1   = (int) preg_replace('/\D/', '', $codes[0]);
    $n2   = (int) preg_replace('/\D/', '', $last);
    return ($n2 - $n1 === count($codes) - 1) ? $codes[0] . ' – ' . preg_replace('/^\D+/', '', $last) : implode(', ', $codes);
}

function fmt_due(?string $dueDate, ?string $issueDate): string
{
    // Due date for display: "27 Nov 2026, 3:32 AM" = the due date plus the time of day the loan was issued.
    // The time is a label only; overdue and due-soon are still worked out from the date alone.
    $date = fmt_date($dueDate);
    $time = fmt_time($issueDate);
    return $time === '' ? $date : $date . ', ' . $time;
}


/* ---------- Reminder status (staff dashboard) ---------- */

function reminded_today(?array $r): bool
{
    // True when a reminder was already Sent for this loan today (FR20 duplicate warning)
    return !empty($r['last_sent']) && date('Y-m-d', strtotime($r['last_sent'])) === date('Y-m-d');
}

function reminder_note(?array $r): string
{
    // "Last Reminder" cell: the date, and below it the time and who sent it ("9:30 AM · System" for the daily automatic email,
    // "6:27 PM · wathma shalani" for one sent by staff), plus how often. Failed: "Failed on ..." with the same line.
    // $r is the loan's row from Notification::statusByLoan(), or null
    if (!$r) {
        return '<span class="cell-sub">Not sent</span>';
    }
    $by = fn(?string $name) => ($name ?? '') !== '' ? ' · ' . $name : '';
    if (!$r['last_sent'] || $r['last_try'] > $r['last_sent']) {
        return '<div class="fw-semibold text-danger">Failed on ' . e(fmt_date($r['last_try'])) . '</div><div class="cell-sub">'
             . e(fmt_time($r['last_try']) . $by($r['last_try_by'] ?? null)) . '</div>';
    }
    $count = (int) $r['sent_count'];
    $time  = fmt_time($r['last_sent']) . $by($r['last_sent_by'] ?? null) . ($count > 1 ? ' (' . $count . ' times)' : '');
    return '<div class="fw-semibold">' . e(fmt_date($r['last_sent'])) . '</div><div class="cell-sub">' . e($time) . '</div>';
}
