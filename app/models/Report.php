<?php
/**
 * MODEL: Report - the staff Reports page (FR24, UC13). Read-only: it only runs SELECT queries.
 *
 * Each report answers one question staff or the lab head ask, e.g. "what is available on a date?",
 * "who has overdue equipment?", "which items are used most?". Reports are listed in TYPES (grouped for the
 * drop-down); run() builds one and returns the same shape for every report, so the page, Print and
 * Export to CSV all use the same data:
 *
 *   ['columns' => [['label' => 'Qty', 'align' => 'center'], ...],
 *    'rows'    => [['cells' => ['Microscope' or ['main' => 'Microscope', 'sub' => 'EQ-001'], ...], 'link' => 'staff/loan?id=7'], ...],
 *    'tiles'   => [['label' => 'Units issued', 'value' => '12'], ...]   (summary reports only)
 *    'note'    => 'text shown under the table' or '']
 *
 * Sections: 1. report list   2. run() + date helpers   3. equipment reports   4. borrower reports
 *           5. loan reports (action lists)   6. summary reports
 *
 * One loan row = one unit, so loan lines that match (same issue, item and dates) are grouped with a Qty.
 * "Late" = returned after the due date; "overdue" = not returned and the due date has passed.
 */
class Report
{
    private PDO $db;

    const DUE_SOON_DAYS = 3;       // "Due soon" = due from today up to this many days ahead
    const MAX_ROWS      = 1000;    // safety limit for one report
    const LOW_USE_PCT   = 25;      // "Least used" = items in use less than this % of the time in the period (or never lent)

    /* =====================================================================
     * SECTION 1: REPORT LIST - key => [group, label, input, description]
     * input: 'asof' = one "As of" date, 'range' = optional From / To, 'none' = no dates (it is about now)
     * ===================================================================== */
    const TYPES = [
        'all_equipment'    => ['Equipment', 'All equipment',                    'none',  'Every item the lab has: total quantity, damaged, available now, condition and default loan days.'],
        'availability'     => ['Equipment', 'Equipment availability on a date', 'asof',  'Units of each item: total, damaged, on loan, reserved and available on the chosen date.'],
        'most_borrowed'    => ['Equipment', 'Most borrowed equipment',          'range', 'Items lent the most in the period, with how many borrowers and how long they were kept.'],
        'least_used'       => ['Equipment', 'Least used equipment',             'range', 'Items in use less than ' . self::LOW_USE_PCT . '% of the time in the period (or never lent), least used first.'],
        'damaged'          => ['Equipment', 'Damaged equipment',                'none',  'Items that have damaged units now, and when a unit was last returned damaged.'],
        'all_borrowers'    => ['Borrowers', 'All borrowers',                    'none',  'Every registered borrower: contact details, online account, registered date and items borrowed now.'],
        'active_borrowers' => ['Borrowers', 'Active borrowers',                 'none',  'Borrowers who have equipment out now, with items borrowed, overdue items and the next due date.'],
        'top_borrowers'    => ['Borrowers', 'Most frequent borrowers',          'range', 'Borrowers who borrowed the most items in the period.'],
        'late_borrowers'   => ['Borrowers', 'Late returners',                   'range', 'Borrowers with items due in the period that are still overdue or were returned late.'],
        'overdue_now'      => ['Loans',     'Overdue now',                      'none',  'Equipment not returned after the due date, with the borrower\'s contact number, to follow up.'],
        'due_soon'         => ['Loans',     'Due soon',                         'none',  'Equipment due back from today up to ' . self::DUE_SOON_DAYS . ' days ahead.'],
        'late_returns'     => ['Loans',     'Late returns',                     'range', 'Equipment returned after its due date in the period (by return date).'],
        'renewals'         => ['Loans',     'Renewals',                         'range', 'Loans renewed in the period: old and new due dates and who renewed them.'],
        'period_summary'   => ['Summary',   'Loan summary for a period',        'range', 'Totals for the period: issued, returned, on time, late and renewed, then day by day.'],
        'reservations'     => ['Summary',   'Reservations summary',             'range', 'Online reservations in the period: collected, cancelled, expired and the collection rate.'],
    ];

    // Search box of each report: what it searches (shown in the box) and which columns it looks in (0 = first column).
    // A two-line cell (name + code / ID) is searched on both lines.
    const SEARCH = [
        'all_equipment'    => ['Search by equipment name, code or category', [0, 1]],
        'availability'     => ['Search by equipment name, code or category', [0, 1]],
        'most_borrowed'    => ['Search by equipment name, code or category', [1, 2]],
        'least_used'       => ['Search by equipment name, code or category', [0, 1]],
        'damaged'          => ['Search by equipment name, code or category', [0, 1]],
        'all_borrowers'    => ['Search by name, ID, email or phone', [0, 1, 2]],
        'active_borrowers' => ['Search by borrower name, ID or contact number', [0, 1]],
        'top_borrowers'    => ['Search by borrower name or ID', [1]],
        'late_borrowers'   => ['Search by borrower name, ID or contact number', [0, 1]],
        'overdue_now'      => ['Search by borrower, contact number or equipment', [0, 1, 2]],
        'due_soon'         => ['Search by borrower, contact number or equipment', [0, 1, 2]],
        'late_returns'     => ['Search by borrower name, ID or equipment', [0, 1]],
        'renewals'         => ['Search by borrower, equipment or renewed by', [0, 1, 6]],
        'period_summary'   => ['Search by day, e.g. 28 Dec', [0]],
        'reservations'     => ['Search by equipment name or code', [0]],
    ];

    public function __construct()
    {
        $this->db = Database::connect();
    }

    public static function grouped(): array
    {
        // For the drop-down: ['Equipment' => ['availability' => 'Equipment availability on a date', ...], ...]
        $out = [];
        foreach (self::TYPES as $key => [$group, $label]) {
            $out[$group][$key] = $label;
        }
        return $out;
    }

    /* =====================================================================
     * SECTION 2: RUN ONE REPORT + date helpers
     * ===================================================================== */

    public function run(string $key, string $asOf, string $from, string $to): array
    {
        // $key is checked against TYPES by the controller, so only these fixed methods can run
        $method = 'r_' . $key;
        $result = $this->$method($asOf, $from, $to) + ['tiles' => [], 'note' => ''];
        $result['rows'] = array_slice($result['rows'], 0, self::MAX_ROWS);
        return $result;
    }

    private function range(string $column, string $from, string $to): array
    {
        // The optional From / To dates on one date column: [extra SQL, values]. Values are bound, never pasted in.
        $sql = '';
        $params = [];
        if ($from !== '') { $sql .= " AND DATE($column) >= ?"; $params[] = $from; }
        if ($to !== '')   { $sql .= " AND DATE($column) <= ?"; $params[] = $to; }
        return [$sql, $params];
    }

    private function rows(string $sql, array $params = []): array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    private static function who(array $r): array
    {
        // Borrower cell: name with the student / staff ID under it
        return ['main' => $r['full_name'], 'sub' => $r['student_staff_id']];
    }

    private static function item(array $r): array
    {
        // Equipment cell: name with the code under it
        return ['main' => $r['name'], 'sub' => $r['equipment_code']];
    }

    private static function days(int $n): string
    {
        return $n . ($n === 1 ? ' day' : ' days');
    }

    private static function kept($avgDays): string
    {
        // Average time kept: "Same day" when the units came back on the day they were issued
        $n = (int) round((float) $avgDays);
        return $n === 0 ? 'Same day' : self::days($n);
    }

    private function usage(string $from, string $to): array
    {
        // How much each item was out on loan in the period. Returns [days in the period, [equipment_id => unit-days]].
        // A unit-day = one unit out on loan for one day; a loan counts from its issue day to its return day (or today),
        // only the part inside the period. No From = since the first loan; no To = today.
        $today = date('Y-m-d');
        $end   = $to !== '' && $to < $today ? $to : $today;
        $start = $from !== '' ? $from : ($this->rows('SELECT DATE(MIN(issue_date)) AS d FROM loans')[0]['d'] ?? $today);
        if ($start > $end) { $start = $end; }
        $days  = (int) ((strtotime($end) - strtotime($start)) / 86400) + 1;

        $map = [];
        foreach ($this->rows(
            "SELECT equipment_id,
                    SUM(DATEDIFF(LEAST(IFNULL(DATE(return_date), ?), ?), GREATEST(DATE(issue_date), ?)) + 1) AS unit_days
             FROM loans
             WHERE DATE(issue_date) <= ? AND (return_date IS NULL OR DATE(return_date) >= ?)
             GROUP BY equipment_id",
            [$today, $end, $start, $end, $start]
        ) as $r) {
            $map[(int) $r['equipment_id']] = (int) $r['unit_days'];
        }
        return [$days, $map];
    }

    private static function inUse(int $unitDays, int $owned, int $days): float
    {
        // Time in use as a % of what the item could have been used: unit-days ÷ (units owned × days), at most 100
        return $owned > 0 && $days > 0 ? min(100, $unitDays * 100 / ($owned * $days)) : 0.0;
    }

    private static function pct(float $p): string
    {
        return ($p > 0 && $p < 1 ? '<1' : (string) (int) round($p)) . '%';
    }

    private static function cols(array $spec): array
    {
        // ['Equipment', 'Qty:c'] -> column list; ":c" = centred (numbers)
        return array_map(function ($c) {
            [$label, $align] = array_pad(explode(':', $c), 2, '');
            return ['label' => $label, 'align' => $align === 'c' ? 'center' : ''];
        }, $spec);
    }

    /* =====================================================================
     * SECTION 3: EQUIPMENT REPORTS
     * ===================================================================== */

    private function r_availability(string $asOf, string $from, string $to): array
    {
        // On the chosen date (end of that day): a unit is on loan if it was issued by then and not yet returned,
        // and reserved if it was reserved by then and the reservation was still open. Damaged = today's number
        // (the system keeps no history of the damaged count).
        $end  = $asOf . ' 23:59:59';
        $data = $this->rows(
            "SELECT e.equipment_code, e.name, e.category, e.quantity, e.damaged_qty,
                    (SELECT COUNT(*) FROM loans l WHERE l.equipment_id = e.equipment_id
                        AND l.issue_date <= ? AND (l.return_date IS NULL OR l.return_date > ?)) AS on_loan,
                    (SELECT COUNT(*) FROM reservations r WHERE r.equipment_id = e.equipment_id
                        AND r.reserved_at <= ? AND (r.closed_at IS NULL OR r.closed_at > ?)
                        AND (r.status = 'Reserved' OR r.closed_at IS NOT NULL)) AS reserved
             FROM equipment e
             ORDER BY e.name, e.equipment_code",
            [$end, $end, $end, $end]
        );
        $rows = [];
        $sum  = ['quantity' => 0, 'damaged_qty' => 0, 'on_loan' => 0, 'reserved' => 0, 'available' => 0];
        foreach ($data as $r) {
            $r['available'] = max(0, $r['quantity'] - $r['damaged_qty'] - $r['on_loan'] - $r['reserved']);
            foreach ($sum as $k => $v) { $sum[$k] += (int) $r[$k]; }
            $rows[] = ['cells' => [self::item($r), $r['category'], (int) $r['quantity'], (int) $r['damaged_qty'], (int) $r['on_loan'], (int) $r['reserved'], (int) $r['available']]];
        }
        return [
            'columns' => self::cols(['Equipment', 'Category', 'Total:c', 'Damaged:c', 'On Loan:c', 'Reserved:c', 'Available:c']),
            'rows'    => $rows,
            'tiles'   => [
                ['label' => 'Total units',     'value' => $sum['quantity']],
                ['label' => 'On loan',         'value' => $sum['on_loan']],
                ['label' => 'Reserved',        'value' => $sum['reserved']],
                ['label' => 'Damaged',         'value' => $sum['damaged_qty']],
                ['label' => 'Available',       'value' => $sum['available']],
            ],
            'note'    => $asOf < date('Y-m-d') ? 'For a past date, the damaged numbers are today\'s numbers, because the system does not keep a history of damaged units.' : '',
        ];
    }

    private function r_most_borrowed(string $asOf, string $from, string $to): array
    {
        // Items lent the most in the period (by issue date), with how many people borrowed them and how busy they were
        [$range, $params] = $this->range('l.issue_date', $from, $to);
        $data = $this->rows(
            "SELECT e.equipment_id, e.equipment_code, e.name, e.category, e.quantity,
                    COUNT(*) AS units, COUNT(DISTINCT l.borrower_id) AS borrowers
             FROM loans l JOIN equipment e ON e.equipment_id = l.equipment_id
             WHERE 1 = 1 $range
             GROUP BY e.equipment_id, e.equipment_code, e.name, e.category, e.quantity
             ORDER BY units DESC, e.name",
            $params
        );
        [$days, $use] = $this->usage($from, $to);
        $rows = [];
        foreach ($data as $i => $r) {
            $owned = (int) $r['quantity'];
            $rows[] = ['cells' => [$i + 1, self::item($r), $r['category'], $owned, (int) $r['units'], (int) $r['borrowers'],
                                   self::pct(self::inUse($use[(int) $r['equipment_id']] ?? 0, $owned, $days))]];
        }
        return [
            'columns' => self::cols(['#:c', 'Equipment', 'Category', 'Total Quantity:c', 'Times Lent:c', 'Borrowers:c', 'Time in Use:c']),
            'rows'    => $rows,
            'note'    => 'Time in use = how much of the period the units were out on loan.',
        ];
    }

    private function r_least_used(string $asOf, string $from, string $to): array
    {
        // Items in use less than LOW_USE_PCT % of the time in the period, or never lent: least used first.
        // Ranked by time in use (not by times lent), so an item with only 1 unit that is always out does not show here.
        [$range, $params] = $this->range('l.issue_date', $from, $to);
        $data = $this->rows(
            "SELECT e.equipment_id, e.equipment_code, e.name, e.category, e.quantity,
                    COUNT(l.loan_id) AS units,
                    (SELECT MAX(l2.issue_date) FROM loans l2 WHERE l2.equipment_id = e.equipment_id) AS last_lent
             FROM equipment e
             LEFT JOIN loans l ON l.equipment_id = e.equipment_id $range
             GROUP BY e.equipment_id, e.equipment_code, e.name, e.category, e.quantity",
            $params
        );
        [$days, $use] = $this->usage($from, $to);

        $list  = [];
        $total = 0.0;
        $never = 0;
        foreach ($data as $r) {
            $r['pct'] = self::inUse($use[(int) $r['equipment_id']] ?? 0, (int) $r['quantity'], $days);
            $total += $r['pct'];
            if ($r['pct'] == 0) { $never++; }                     // not out on loan at all in the period
            if ($r['pct'] < self::LOW_USE_PCT) { $list[] = $r; }
        }
        // Least used first; equal use: the one lent longest ago (or never) first
        usort($list, fn($a, $b) => [$a['pct'], $a['last_lent'] !== null, $a['last_lent'], $a['name']]
                               <=> [$b['pct'], $b['last_lent'] !== null, $b['last_lent'], $b['name']]);

        $rows = [];
        foreach ($list as $r) {
            $owned = (int) $r['quantity'];
            $rows[] = ['cells' => [self::item($r), $r['category'], $owned, (int) $r['units'],
                                   self::pct($r['pct']), $r['last_lent'] ? fmt_date($r['last_lent']) : 'Never']];
        }
        return [
            'columns' => self::cols(['Equipment', 'Category', 'Total Quantity:c', 'Times Lent:c', 'Time in Use:c', 'Last Lent']),
            'rows'    => $rows,
            'tiles'   => [
                ['label' => 'Used less than ' . self::LOW_USE_PCT . '%', 'value' => count($rows)],
                ['label' => 'Not used at all', 'value' => $never],
                ['label' => 'Avg. time in use', 'value' => self::pct($data ? $total / count($data) : 0)],
            ],
            'note'    => 'Shows items in use less than ' . self::LOW_USE_PCT . '% of the period. Time in use = how much of the period the units were out on loan.',
        ];
    }

    private function r_all_equipment(string $asOf, string $from, string $to): array
    {
        // The full equipment list (inventory), by category then name. Available now = owned - damaged - on loan - reserved.
        $data = $this->rows(
            "SELECT e.equipment_code, e.name, e.category, e.quantity, e.damaged_qty, e.condition_status, e.default_loan_days,
                    (SELECT COUNT(*) FROM loans l WHERE l.equipment_id = e.equipment_id AND l.status IN ('Active', 'Overdue')) AS on_loan,
                    (SELECT COUNT(*) FROM reservations r WHERE r.equipment_id = e.equipment_id AND r.status = 'Reserved') AS reserved
             FROM equipment e
             ORDER BY e.category, e.name"
        );
        $rows = [];
        $units = 0;
        foreach ($data as $r) {
            $units += (int) $r['quantity'];
            $free = max(0, $r['quantity'] - $r['damaged_qty'] - $r['on_loan'] - $r['reserved']);
            $rows[] = ['cells' => [self::item($r), $r['category'], (int) $r['quantity'], (int) $r['damaged_qty'], $free,
                                   $r['condition_status'], (int) $r['default_loan_days']],
                       'link' => 'staff/equipment?q=' . rawurlencode($r['equipment_code'])];
        }
        return [
            'columns' => self::cols(['Equipment', 'Category', 'Total Quantity:c', 'Damaged:c', 'Available Now:c', 'Condition', 'Default Loan Days:c']),
            'rows'    => $rows,
            'tiles'   => [
                ['label' => 'Items', 'value' => count($rows)],
                ['label' => 'Total units', 'value' => $units],
                ['label' => 'Categories', 'value' => count(array_unique(array_column($data, 'category')))],
            ],
        ];
    }

    private function r_damaged(string $asOf, string $from, string $to): array
    {
        $data = $this->rows(
            // Reported Damaged = the latest return marked Damaged, with the borrower who returned it
            "SELECT e.equipment_code, e.name, e.category, e.quantity, e.damaged_qty,
                    l.return_date AS damaged_on, b.full_name, b.student_staff_id
             FROM equipment e
             LEFT JOIN loans l ON l.loan_id = (
                 SELECT l2.loan_id FROM loans l2
                 WHERE l2.equipment_id = e.equipment_id AND l2.return_condition = 'Damaged'
                 ORDER BY l2.return_date DESC, l2.loan_id DESC LIMIT 1)
             LEFT JOIN borrowers b ON b.borrower_id = l.borrower_id
             WHERE e.damaged_qty > 0
             ORDER BY e.damaged_qty DESC, e.name"
        );
        $rows = [];
        foreach ($data as $r) {
            $reported = $r['damaged_on']
                ? ['main' => fmt_date($r['damaged_on']), 'sub' => $r['full_name'] . ' (' . $r['student_staff_id'] . ')']
                : 'Entered by staff';
            $rows[] = ['cells' => [self::item($r), $r['category'], (int) $r['quantity'], (int) $r['damaged_qty'],
                                   max(0, $r['quantity'] - $r['damaged_qty']), $reported],
                       'link' => 'staff/equipment?q=' . rawurlencode($r['equipment_code'])];
        }
        return [
            'columns' => self::cols(['Equipment', 'Category', 'Total:c', 'Damaged:c', 'Usable:c', 'Reported Damaged']),
            'rows'    => $rows,
            'note'    => 'When a unit is fixed, use Mark repaired on the Equipment page.',
        ];
    }

    /* =====================================================================
     * SECTION 4: BORROWER REPORTS
     * ===================================================================== */

    private function r_all_borrowers(string $asOf, string $from, string $to): array
    {
        // Every registered student / staff borrower, by name. Online account = has set a password to log in.
        $data = $this->rows(
            "SELECT b.borrower_id, b.full_name, b.student_staff_id, b.email, b.contact_number, b.registered_at,
                    b.password_hash IS NOT NULL AS online,
                    (SELECT COUNT(*) FROM loans l WHERE l.borrower_id = b.borrower_id AND l.status IN ('Active', 'Overdue')) AS on_loan
             FROM borrowers b
             ORDER BY b.full_name"
        );
        $rows = [];
        $online = $borrowing = 0;
        foreach ($data as $r) {
            $online    += (int) $r['online'];
            $borrowing += (int) $r['on_loan'] > 0 ? 1 : 0;
            $rows[] = ['cells' => [self::who($r), $r['email'], $r['contact_number'], fmt_date($r['registered_at']),
                                   $r['online'] ? 'Yes' : 'No', (int) $r['on_loan']],
                       'link' => 'staff/history?borrower=' . (int) $r['borrower_id']];
        }
        return [
            'columns' => self::cols(['Borrower', 'Email', 'Contact Number', 'Registered On', 'Online Account:c', 'Items Borrowed Now:c']),
            'rows'    => $rows,
            'tiles'   => [
                ['label' => 'Borrowers', 'value' => count($rows)],
                ['label' => 'With online account', 'value' => $online],
                ['label' => 'Borrowing now', 'value' => $borrowing],
            ],
            'note'    => 'Online account = the borrower has set a password and can log in to reserve equipment.',
        ];
    }

    private function r_active_borrowers(string $asOf, string $from, string $to): array
    {
        $data = $this->rows(
            "SELECT b.borrower_id, b.full_name, b.student_staff_id, b.contact_number,
                    COUNT(*) AS units, SUM(l.due_date < CURDATE()) AS overdue, MIN(l.due_date) AS next_due
             FROM loans l JOIN borrowers b ON b.borrower_id = l.borrower_id
             WHERE l.status IN ('Active', 'Overdue')
             GROUP BY b.borrower_id, b.full_name, b.student_staff_id, b.contact_number
             ORDER BY overdue DESC, next_due ASC, b.full_name"
        );
        $rows = [];
        $units = 0;
        foreach ($data as $r) {
            $units += (int) $r['units'];
            $rows[] = ['cells' => [self::who($r), $r['contact_number'], (int) $r['units'], (int) $r['overdue'], fmt_date($r['next_due'])],
                       'link' => 'staff/history?borrower=' . (int) $r['borrower_id']];
        }
        return [
            'columns' => self::cols(['Borrower', 'Contact', 'Items Borrowed:c', 'Overdue:c', 'Next Due']),
            'rows'    => $rows,
            'tiles'   => [['label' => 'Active borrowers', 'value' => count($rows)], ['label' => 'Items borrowed', 'value' => $units]],
        ];
    }

    private function r_top_borrowers(string $asOf, string $from, string $to): array
    {
        [$range, $params] = $this->range('l.issue_date', $from, $to);
        $data = $this->rows(
            "SELECT b.borrower_id, b.full_name, b.student_staff_id,
                    COUNT(*) AS units, COUNT(DISTINCT l.equipment_id) AS items,
                    SUM(l.return_date IS NOT NULL AND DATE(l.return_date) > l.due_date) AS late,
                    SUM(l.status IN ('Active', 'Overdue')) AS out_now
             FROM loans l JOIN borrowers b ON b.borrower_id = l.borrower_id
             WHERE 1 = 1 $range
             GROUP BY b.borrower_id, b.full_name, b.student_staff_id
             ORDER BY units DESC, b.full_name",
            $params
        );
        $rows = [];
        foreach ($data as $i => $r) {
            $rows[] = ['cells' => [$i + 1, self::who($r), (int) $r['units'], (int) $r['items'], (int) $r['late'], (int) $r['out_now']],
                       'link' => 'staff/history?borrower=' . (int) $r['borrower_id']];
        }
        return [
            'columns' => self::cols(['#:c', 'Borrower', 'Items Borrowed:c', 'Different Equipment:c', 'Late Returns:c', 'Still on Loan:c']),
            'rows'    => $rows,
            'note'    => 'Counted by issue date.',
        ];
    }

    private function r_late_borrowers(string $asOf, string $from, string $to): array
    {
        // Items DUE in the period that were late: still out past the due date, or returned after it.
        // Days late = return date (or today if still out) - due date.
        [$range, $params] = $this->range('l.due_date', $from, $to);
        $data = $this->rows(
            "SELECT b.borrower_id, b.full_name, b.student_staff_id, b.contact_number,
                    SUM(l.status IN ('Active', 'Overdue')) AS still_out,
                    SUM(l.status = 'Returned') AS returned_late,
                    MAX(DATEDIFF(IFNULL(DATE(l.return_date), CURDATE()), l.due_date)) AS most_late
             FROM loans l
             JOIN borrowers b ON b.borrower_id = l.borrower_id
             WHERE ((l.status IN ('Active', 'Overdue') AND l.due_date < CURDATE())
                 OR (l.status = 'Returned' AND DATE(l.return_date) > l.due_date)) $range
             GROUP BY b.borrower_id, b.full_name, b.student_staff_id, b.contact_number
             ORDER BY still_out DESC, returned_late DESC, most_late DESC, b.full_name",
            $params
        );
        $rows = [];
        $still = $back = 0;
        foreach ($data as $r) {
            $still += (int) $r['still_out'];
            $back  += (int) $r['returned_late'];
            $rows[] = ['cells' => [self::who($r), $r['contact_number'], (int) $r['still_out'], (int) $r['returned_late'],
                                   self::days((int) $r['most_late'])],
                       'link' => 'staff/history?borrower=' . (int) $r['borrower_id']];
        }
        return [
            'columns' => self::cols(['Borrower', 'Contact', 'Still Overdue:c', 'Returned Late:c', 'Most Days Late:c']),
            'rows'    => $rows,
            'tiles'   => [
                ['label' => 'Late returners', 'value' => count($rows)],
                ['label' => 'Still overdue', 'value' => $still],
                ['label' => 'Returned late', 'value' => $back],
            ],
            'note'    => 'Counts items due in the period that were late. Days late is counted up to the return date, or up to today if the item is still out.',
        ];
    }

    /* =====================================================================
     * SECTION 5: LOAN REPORTS (action lists) - matching units grouped with a Qty
     * ===================================================================== */

    // Group key for loan lines: same issue (or the loan alone), item and due date
    const LINE_GROUP = "IFNULL(l.batch_id, CONCAT('L', l.loan_id)), l.equipment_id, l.due_date";

    private function r_overdue_now(string $asOf, string $from, string $to): array
    {
        $data = $this->rows(
            "SELECT b.full_name, b.student_staff_id, b.contact_number, e.name, e.equipment_code,
                    COUNT(*) AS qty, l.due_date, MIN(l.issue_date) AS issue_date, MIN(l.loan_id) AS loan_id,
                    DATEDIFF(CURDATE(), l.due_date) AS days_over
             FROM loans l
             JOIN borrowers b ON b.borrower_id = l.borrower_id
             JOIN equipment e ON e.equipment_id = l.equipment_id
             WHERE l.status IN ('Active', 'Overdue') AND l.due_date < CURDATE()
             GROUP BY " . self::LINE_GROUP . ", b.full_name, b.student_staff_id, b.contact_number, e.name, e.equipment_code
             ORDER BY days_over DESC, b.full_name"
        );
        $rows = [];
        $units = 0;
        foreach ($data as $r) {
            $units += (int) $r['qty'];
            $rows[] = ['cells' => [self::who($r), $r['contact_number'], self::item($r), (int) $r['qty'],
                                   fmt_due($r['due_date'], $r['issue_date']), self::days((int) $r['days_over'])],
                       'link' => 'staff/loan?id=' . (int) $r['loan_id']];
        }
        return [
            'columns' => self::cols(['Borrower', 'Contact', 'Equipment', 'Qty:c', 'Due Date', 'Days Overdue:c']),
            'rows'    => $rows,
            'tiles'   => [['label' => 'Overdue items', 'value' => $units], ['label' => 'Borrowers', 'value' => count(array_unique(array_map(fn($r) => $r['student_staff_id'], $data)))]],
        ];
    }

    private function r_due_soon(string $asOf, string $from, string $to): array
    {
        $data = $this->rows(
            "SELECT b.full_name, b.student_staff_id, b.contact_number, e.name, e.equipment_code,
                    COUNT(*) AS qty, l.due_date, MIN(l.issue_date) AS issue_date, MIN(l.loan_id) AS loan_id,
                    DATEDIFF(l.due_date, CURDATE()) AS days_left
             FROM loans l
             JOIN borrowers b ON b.borrower_id = l.borrower_id
             JOIN equipment e ON e.equipment_id = l.equipment_id
             WHERE l.status = 'Active' AND l.due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL " . self::DUE_SOON_DAYS . " DAY)
             GROUP BY " . self::LINE_GROUP . ", b.full_name, b.student_staff_id, b.contact_number, e.name, e.equipment_code
             ORDER BY l.due_date, b.full_name"
        );
        $rows = [];
        foreach ($data as $r) {
            $left = (int) $r['days_left'];
            $rows[] = ['cells' => [self::who($r), $r['contact_number'], self::item($r), (int) $r['qty'],
                                   fmt_due($r['due_date'], $r['issue_date']), $left === 0 ? 'Today' : ($left === 1 ? 'Tomorrow' : 'In ' . self::days($left))],
                       'link' => 'staff/loan?id=' . (int) $r['loan_id']];
        }
        return [
            'columns' => self::cols(['Borrower', 'Contact', 'Equipment', 'Qty:c', 'Due Date', 'Due:c']),
            'rows'    => $rows,
        ];
    }

    private function r_late_returns(string $asOf, string $from, string $to): array
    {
        [$range, $params] = $this->range('l.return_date', $from, $to);
        $data = $this->rows(
            "SELECT b.full_name, b.student_staff_id, e.name, e.equipment_code,
                    COUNT(*) AS qty, l.due_date, MIN(l.issue_date) AS issue_date, l.return_date, MIN(l.loan_id) AS loan_id,
                    DATEDIFF(DATE(l.return_date), l.due_date) AS days_late
             FROM loans l
             JOIN borrowers b ON b.borrower_id = l.borrower_id
             JOIN equipment e ON e.equipment_id = l.equipment_id
             WHERE l.return_date IS NOT NULL AND DATE(l.return_date) > l.due_date $range
             GROUP BY " . self::LINE_GROUP . ", l.return_date, b.full_name, b.student_staff_id, e.name, e.equipment_code
             ORDER BY l.return_date DESC",
            $params
        );
        $rows = [];
        foreach ($data as $r) {
            $rows[] = ['cells' => [self::who($r), self::item($r), (int) $r['qty'], fmt_due($r['due_date'], $r['issue_date']),
                                   fmt_date_time($r['return_date']), self::days((int) $r['days_late'])],
                       'link' => 'staff/loan?id=' . (int) $r['loan_id']];
        }
        return [
            'columns' => self::cols(['Borrower', 'Equipment', 'Qty:c', 'Due Date', 'Returned On', 'Days Late:c']),
            'rows'    => $rows,
            'note'    => 'Counted by return date.',
        ];
    }

    private function r_renewals(string $asOf, string $from, string $to): array
    {
        // Renew All renews several units at the same moment: those are one line with a Qty
        [$range, $params] = $this->range('rn.renewal_date', $from, $to);
        $data = $this->rows(
            "SELECT b.full_name, b.student_staff_id, e.name, e.equipment_code, COUNT(*) AS qty,
                    rn.previous_due_date, rn.revised_due_date, rn.renewal_date, u.full_name AS renewed_by,
                    MIN(l.issue_date) AS issue_date, MIN(l.loan_id) AS loan_id
             FROM renewals rn
             JOIN loans l ON l.loan_id = rn.loan_id
             JOIN borrowers b ON b.borrower_id = l.borrower_id
             JOIN equipment e ON e.equipment_id = l.equipment_id
             JOIN users u ON u.user_id = rn.renewed_by
             WHERE 1 = 1 $range
             GROUP BY IFNULL(l.batch_id, CONCAT('L', l.loan_id)), l.equipment_id, rn.previous_due_date, rn.revised_due_date,
                      rn.renewal_date, u.full_name, b.full_name, b.student_staff_id, e.name, e.equipment_code
             ORDER BY rn.renewal_date DESC",
            $params
        );
        $rows = [];
        foreach ($data as $r) {
            $rows[] = ['cells' => [self::who($r), self::item($r), (int) $r['qty'], fmt_due($r['previous_due_date'], $r['issue_date']),
                                   fmt_due($r['revised_due_date'], $r['issue_date']), fmt_date_time($r['renewal_date']), $r['renewed_by']],
                       'link' => 'staff/loan?id=' . (int) $r['loan_id']];
        }
        return [
            'columns' => self::cols(['Borrower', 'Equipment', 'Qty:c', 'Old Due Date', 'New Due Date', 'Renewed On', 'Renewed By']),
            'rows'    => $rows,
            'note'    => 'Counted by renewal date.',
        ];
    }

    /* =====================================================================
     * SECTION 6: SUMMARY REPORTS - tiles on top, then a table
     * ===================================================================== */

    private function r_period_summary(string $asOf, string $from, string $to): array
    {
        [$ri, $pi] = $this->range('issue_date', $from, $to);
        [$rr, $pr] = $this->range('return_date', $from, $to);
        [$rn, $pn] = $this->range('renewal_date', $from, $to);

        $issued = $this->rows("SELECT COUNT(*) AS n, COUNT(DISTINCT borrower_id) AS borrowers FROM loans WHERE 1 = 1 $ri", $pi)[0];
        $back   = $this->rows(
            "SELECT COUNT(*) AS n, SUM(DATE(return_date) > due_date) AS late, AVG(DATEDIFF(return_date, issue_date)) AS avg_days,
                    SUM(return_condition = 'Damaged') AS damaged
             FROM loans WHERE return_date IS NOT NULL $rr", $pr)[0];
        $renew  = (int) $this->rows("SELECT COUNT(*) AS n FROM renewals WHERE 1 = 1 $rn", $pn)[0]['n'];
        $overdueNow = (int) $this->db->query("SELECT COUNT(*) FROM loans WHERE status IN ('Active', 'Overdue') AND due_date < CURDATE()")->fetchColumn();

        $returned = (int) $back['n'];
        $late     = (int) $back['late'];
        $onTime   = $returned > 0 ? round(100 * ($returned - $late) / $returned) . '%' : '—';

        // Day by day: only the days that had activity, newest first
        $byDay = [];
        foreach ($this->rows("SELECT DATE(issue_date) AS d, COUNT(*) AS n FROM loans WHERE 1 = 1 $ri GROUP BY DATE(issue_date)", $pi) as $r) { $byDay[$r['d']]['issued'] = (int) $r['n']; }
        foreach ($this->rows("SELECT DATE(return_date) AS d, COUNT(*) AS n, SUM(DATE(return_date) > due_date) AS late FROM loans WHERE return_date IS NOT NULL $rr GROUP BY DATE(return_date)", $pr) as $r) {
            $byDay[$r['d']]['returned'] = (int) $r['n'];
            $byDay[$r['d']]['late']     = (int) $r['late'];
        }
        foreach ($this->rows("SELECT DATE(renewal_date) AS d, COUNT(*) AS n FROM renewals WHERE 1 = 1 $rn GROUP BY DATE(renewal_date)", $pn) as $r) { $byDay[$r['d']]['renewed'] = (int) $r['n']; }
        krsort($byDay);
        $rows = [];
        foreach ($byDay as $d => $v) {
            $rows[] = ['cells' => [date('D j M Y', strtotime($d)), $v['issued'] ?? 0, $v['returned'] ?? 0, $v['late'] ?? 0, $v['renewed'] ?? 0]];
        }

        return [
            'columns' => self::cols(['Day', 'Issued:c', 'Returned:c', 'Returned Late:c', 'Renewed:c']),
            'rows'    => $rows,
            'tiles'   => [
                ['label' => 'Units issued',       'value' => (int) $issued['n']],
                ['label' => 'Different borrowers', 'value' => (int) $issued['borrowers']],
                ['label' => 'Units returned',     'value' => $returned],
                ['label' => 'Returned on time',   'value' => $onTime],
                ['label' => 'Returned late',      'value' => $late],
                ['label' => 'Returned damaged',   'value' => (int) $back['damaged']],
                ['label' => 'Renewals',           'value' => $renew],
                ['label' => 'Avg. time kept',     'value' => $back['avg_days'] === null ? '—' : self::kept($back['avg_days'])],
                ['label' => 'Overdue now',        'value' => $overdueNow],
            ],
            'note'    => 'Issued is counted by issue date, returned by return date, renewals by renewal date. Overdue now is as of today.',
        ];
    }

    private function r_reservations(string $asOf, string $from, string $to): array
    {
        [$range, $params] = $this->range('r.reserved_at', $from, $to);
        $data = $this->rows(
            "SELECT e.equipment_code, e.name, COUNT(*) AS total,
                    SUM(r.status = 'Collected') AS collected, SUM(r.status = 'Cancelled') AS cancelled,
                    SUM(r.status = 'Expired') AS expired, SUM(r.status = 'Reserved') AS open_now
             FROM reservations r JOIN equipment e ON e.equipment_id = r.equipment_id
             WHERE 1 = 1 $range
             GROUP BY e.equipment_id, e.equipment_code, e.name
             ORDER BY total DESC, e.name",
            $params
        );
        $sum  = ['total' => 0, 'collected' => 0, 'cancelled' => 0, 'expired' => 0, 'open_now' => 0];
        $rows = [];
        foreach ($data as $r) {
            foreach ($sum as $k => $v) { $sum[$k] += (int) $r[$k]; }
            $rows[] = ['cells' => [self::item($r), (int) $r['total'], (int) $r['collected'], (int) $r['cancelled'], (int) $r['expired'], (int) $r['open_now']]];
        }
        // Collection rate: of the reservations that are finished (not still open), how many were collected
        $closed = $sum['total'] - $sum['open_now'];
        return [
            'columns' => self::cols(['Equipment', 'Units Reserved:c', 'Collected:c', 'Cancelled:c', 'Expired (not collected):c', 'Still Reserved:c']),
            'rows'    => $rows,
            'tiles'   => [
                ['label' => 'Units reserved',  'value' => $sum['total']],
                ['label' => 'Collected',       'value' => $sum['collected']],
                ['label' => 'Cancelled',       'value' => $sum['cancelled']],
                ['label' => 'Expired',         'value' => $sum['expired']],
                ['label' => 'Collection rate', 'value' => $closed > 0 ? round(100 * $sum['collected'] / $closed) . '%' : '—'],
            ],
            'note'    => 'Counted by the date the units were reserved. Collection rate = collected out of the finished reservations (not the ones still reserved).',
        ];
    }
}
