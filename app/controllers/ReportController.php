<?php
/**
 * REPORTS controller - Laboratory Staff only.
 *
 * Pages: GET /staff/reports         (choose a report, see it, print it)
 *        GET /staff/reports/export  (the same report as a CSV file for Excel)
 * View:  app/views/staff/reports.php   Model: app/models/Report.php
 * Covers: FR24 reports with a date range; UC13.
 */
class ReportController extends Controller
{
    /* =====================================================================
     * SHARED: read and check the filters (UC13 step 4)
     * ===================================================================== */

    private function filters(): array
    {
        // Returns [report key, as-of date, from, to, errors, days overdue]. The key must be one of Report::TYPES.
        $t     = $_GET['type'] ?? '';
        $type  = (is_string($t) && isset(Report::TYPES[$t])) ? $t : '';
        $asOf  = trim((string) ($_GET['asof'] ?? ''));
        $from  = trim((string) ($_GET['from'] ?? ''));
        $to    = trim((string) ($_GET['to'] ?? ''));
        $input = $type ? Report::TYPES[$type][2] : '';
        // Days Overdue (Overdue report): only one of the fixed choices, anything else = all
        $d     = (int) ($_GET['days'] ?? 0);
        $days  = ($input === 'days' && in_array($d, Report::OVERDUE_DAYS, true)) ? $d : 0;

        $errors = [];
        if ($type === '') {
            $errors['type'] = 'Please select a report.';
        }
        $valid = function (string $value): bool {
            $d = DateTime::createFromFormat('Y-m-d', $value);
            return $d && $d->format('Y-m-d') === $value;
        };

        if ($input === 'asof') {
            if ($asOf === '') {
                $asOf = date('Y-m-d');                                         // no date chosen: today
            } elseif (!$valid($asOf)) {
                $errors['asof'] = 'Please enter a valid date.';
            } elseif ($asOf > date('Y-m-d')) {
                $errors['asof'] = 'Please choose today or an earlier date.';
            }
        }
        if ($input === 'range') {
            foreach (['from' => $from, 'to' => $to] as $field => $value) {
                if ($value !== '' && !$valid($value)) {
                    $errors[$field] = 'Please enter a valid date.';
                } elseif ($value > date('Y-m-d')) {
                    $errors[$field] = 'Please choose today or an earlier date.';
                }
            }
            if (!$errors && $from !== '' && $to !== '' && $to < $from) {
                $errors['to'] = 'End date cannot be earlier than the start date.';     // UC13 4a
            }
        }
        if ($input === 'future') {
            // Due for return: From / To from today onwards (own boxes, due_from / due_to). Empty = today up to 3 days ahead.
            $today = date('Y-m-d');
            $from  = trim((string) ($_GET['due_from'] ?? '')) ?: $today;
            $to    = trim((string) ($_GET['due_to'] ?? '')) ?: date('Y-m-d', strtotime('+' . Report::DUE_SOON_DAYS . ' days'));
            if (!$valid($from)) {
                $errors['due_from'] = 'Please enter a valid date.';
            } elseif ($from < $today) {
                $errors['due_from'] = 'Please choose today or a later date. Items due earlier are in the Overdue report.';
            }
            if (!$valid($to)) {
                $errors['due_to'] = 'Please enter a valid date.';
            } elseif (!isset($errors['due_from']) && $to < $from) {
                $errors['due_to'] = 'End date cannot be earlier than the start date.';
            }
        }
        // Dates a report does not use are dropped, so they do not show in the title or the file
        if ($input !== 'asof')  { $asOf = ''; }
        if ($input !== 'range' && $input !== 'future') { $from = $to = ''; }
        return [$type, $asOf, $from, $to, $errors, $days];
    }

    private static function period(string $type, string $asOf, string $from, string $to, int $days = 0): string
    {
        // The dates line under the report title, e.g. "1 Dec 2026 to 31 Dec 2026"
        $input = Report::TYPES[$type][2];
        if ($input === 'asof') {
            return 'As of ' . fmt_date($asOf);
        }
        if ($input === 'future') {
            return $from === $to ? 'Due on ' . fmt_date($from) : 'Due from ' . fmt_date($from) . ' to ' . fmt_date($to);
        }
        if ($input === 'days') {
            return 'As of today, ' . fmt_date(date('Y-m-d')) . ($days > 0 ? ' · More than ' . $days . ' days overdue' : '');
        }
        if ($input === 'none') {
            return 'As of today, ' . fmt_date(date('Y-m-d'));
        }
        if ($from === '' && $to === '') {
            return 'All dates';
        }
        if ($from !== '' && $to !== '') {
            return fmt_date($from) . ' to ' . fmt_date($to);
        }
        return $from !== '' ? 'From ' . fmt_date($from) : 'Up to ' . fmt_date($to);
    }

    private static function search(string $type, array $rows, string $q): array
    {
        // Keep only the rows where one of the report's search columns (Report::SEARCH) contains the text, case ignored
        if ($q === '') {
            return $rows;
        }
        $cols = Report::SEARCH[$type][1];
        return array_values(array_filter($rows, function (array $row) use ($q, $cols): bool {
            foreach (array_intersect_key($row['cells'], array_flip($cols)) as $cell) {
                $text = is_array($cell) ? $cell['main'] . ' ' . $cell['sub'] : (string) $cell;
                if (mb_stripos($text, $q) !== false) {
                    return true;
                }
            }
            return false;
        }));
    }

    private static function totals(array $report): ?array
    {
        // Total row (reports that list columns in 'total'): the sum of those columns over the rows shown, so it also
        // matches a search. Returns the cells, with "Total" in the first column, or null.
        if (empty($report['total'])) {
            return null;
        }
        $cells = array_fill(0, count($report['columns']), '');
        $cells[0] = 'Total';
        foreach ($report['total'] as $i) {
            $cells[$i] = array_sum(array_map(fn($row) => (int) $row['cells'][$i], $report['rows']));
        }
        return $cells;
    }

    /* =====================================================================
     * REPORTS PAGE
     * ===================================================================== */

    const PER_PAGE = 10;   // report rows shown per page (Print still prints them all)

    public function index(): void
    {
        $this->requireRole(User::ROLE_STAFF);

        $generated = isset($_GET['type']);               // false on the first visit: only the filters are shown
        [$type, $asOf, $from, $to, $errors, $days] = $this->filters();
        if (!$generated) {
            $errors = [];
        }

        $q      = trim((string) ($_GET['q'] ?? ''));
        $report = null;
        $pager  = null;
        if ($generated && !$errors) {
            (new Loan())->refreshoverdueStatus();         // so overdue figures are up to date (FR18)
            $report = (new Report())->run($type, $asOf, $from, $to, $days);
            $report['period'] = self::period($type, $asOf, $from, $to, $days);
            $report['rows']   = self::search($type, $report['rows'], $q);
            $report['totals'] = $report['rows'] ? self::totals($report) : null;
            $pager = paginate(count($report['rows']), (int) ($_GET['page'] ?? 1), self::PER_PAGE);
        }

        $this->view('staff/reports', [
            'title'   => 'Reports',
            'crumb'   => 'Reports',
            'active'  => 'reports',
            'user'    => Auth::user(),
            'groups'  => Report::grouped(),
            'types'   => Report::TYPES,
            'type'    => $type,
            'asOf'    => $asOf,
            'from'    => $from,
            'to'      => $to,
            'days'    => $days,
            'errors'  => $errors,
            'q'       => $q,
            'report'  => $report,
            'pager'   => $pager,
            'error'   => flash('error'),
        ], 'staff');
    }

    /* =====================================================================
     * EXPORT TO CSV - the whole report as a file that opens in Excel
     * ===================================================================== */

    public function export(): void
    {
        $this->requireRole(User::ROLE_STAFF);

        [$type, $asOf, $from, $to, $errors, $days] = $this->filters();
        if ($errors) {
            flash('error', 'The report could not be exported. ' . reset($errors));
            $this->redirect('staff/reports');
        }
        (new Loan())->refreshoverdueStatus();
        $report = (new Report())->run($type, $asOf, $from, $to, $days);
        $q      = trim((string) ($_GET['q'] ?? ''));
        $report['rows'] = self::search($type, $report['rows'], $q);   // the file has the same rows as the screen

        $name = 'report-' . str_replace('_', '-', $type) . '-' . date('Y-m-d') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");                    // tells Excel the file is UTF-8

        // Title lines, then the summary figures (if any), then the table
        $user = Auth::user();
        fputcsv($out, [Report::TYPES[$type][1]]);
        fputcsv($out, [self::period($type, $asOf, $from, $to, $days)]);
        fputcsv($out, ['Generated ' . date('j M Y, g:i A') . ' by ' . ($user['name'] ?? '')]);
        if ($q !== '') {
            fputcsv($out, ['Search: ' . $q]);
        }
        fputcsv($out, []);
        if ($report['tiles']) {
            foreach ($report['tiles'] as $tile) {
                fputcsv($out, array_merge([$tile['label'], $tile['value']], isset($tile['sub']) ? [$tile['sub']] : []));
            }
            fputcsv($out, []);
        }
        fputcsv($out, array_column($report['columns'], 'label'));
        foreach ($report['rows'] as $row) {
            // A two-line cell (name + code) becomes "Microscope (EQ-001)"
            fputcsv($out, array_map(fn($c) => is_array($c) ? $c['main'] . ((string) $c['sub'] !== '' ? ' (' . $c['sub'] . ')' : '') : $c, $row['cells']));
        }
        if ($report['rows'] && ($totals = self::totals($report))) {
            fputcsv($out, $totals);
        }
        if ($report['note'] !== '') {
            fputcsv($out, []);
            fputcsv($out, ['Note: ' . $report['note']]);
        }
        fclose($out);
        exit;
    }
}
