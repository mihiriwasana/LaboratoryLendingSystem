<?php
/*  Loan model - all db access for the loan tables
 * sections in this file : 
 * 1. Staff Dashboard- overdue and due loans counts
 * 2. Issue Loan page - issue() creates a loan in one transaction (FR09-FR11)
 * 3. Loan Details page - find, renewal history, process return, renew (FR12-FR16)
 * 4. Borrower History page - historyForBorrower() (FR23)
 * 5. Reports page - countReport(), report() (FR24)
*/
class Loan
{
    private PDO $db;

    public function __construct()
    {
        //Get the shared database connection 
        $this->db = Database::connect();
    }

/** 1. section 1 : Staff Dashboard- used by staffDashboardController/ */
public function refreshoverdueStatus(): void
{
    //Any active loan whose due data has passed become overdue 
    $this->db->exec(
        "UPDATE loans SET status = 'Overdue' WHERE status='Active' And due_date < CURDaTE()"
    );
}

public function countByStatus(string $status): int
{
    // Number of loans with this status (used for the Overdue card)
    $stmt = $this->db->prepare('SELECT COUNT(*) FROM loans WHERE status = ?');
    $stmt->execute([$status]);
    return (int) $stmt->fetchcolumn();
}

    public function countDueSoon(int $days): int
    {
        // Number of Active loans due from today up to $days days ahead (Due Soon card)
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM loans
             WHERE status = 'Active'
               AND due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL ? DAY)"
        );
        $stmt->execute([$days]);
        return (int) $stmt->fetchColumn();
    }

    public function overdueList(): array
    {
        // Rows for the Overdue Loans table, oldest due date first, with days overdue worked out
        $sql = "SELECT l.loan_id, b.full_name, b.student_staff_id, b.email, b.contact_number,
                       e.name AS equipment_name, e.equipment_code, l.due_date, l.issue_date,
                       DATEDIFF(CURDATE(), l.due_date) AS days_overdue
                FROM loans l
                JOIN borrowers b ON b.borrower_id = l.borrower_id
                JOIN equipment e ON e.equipment_id = l.equipment_id
                WHERE l.status = 'Overdue'
                ORDER BY l.due_date ASC";
        return $this->db->query($sql)->fetchAll();
    }

    public function activityLastDays(int $days): array
    {
        // Dashboard bar chart: how many loans were issued and returned on each of the last $days days (oldest first)
        $from   = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
        $issued = $this->db->prepare('SELECT DATE(issue_date) AS d, COUNT(*) AS n FROM loans WHERE DATE(issue_date) >= ? GROUP BY DATE(issue_date)');
        $issued->execute([$from]);
        $issued = $issued->fetchAll(PDO::FETCH_KEY_PAIR);
        $back   = $this->db->prepare('SELECT DATE(return_date) AS d, COUNT(*) AS n FROM loans WHERE return_date IS NOT NULL AND DATE(return_date) >= ? GROUP BY DATE(return_date)');
        $back->execute([$from]);
        $back = $back->fetchAll(PDO::FETCH_KEY_PAIR);

        $rows = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $day    = date('Y-m-d', strtotime('-' . $i . ' days'));
            $rows[] = ['day' => $day, 'issued' => (int) ($issued[$day] ?? 0), 'returned' => (int) ($back[$day] ?? 0)];
        }
        return $rows;
    }

    public function dueSoonList(int $days): array
    {
        // Rows for the Due Soon table: Active loans due within the next $days days (FR17)
        $stmt = $this->db->prepare(
            "SELECT l.loan_id, b.full_name, b.student_staff_id, b.email, b.contact_number,
                    e.name AS equipment_name, e.equipment_code, l.due_date, l.issue_date
             FROM loans l
             JOIN borrowers b ON b.borrower_id = l.borrower_id
             JOIN equipment e ON e.equipment_id = l.equipment_id
             WHERE l.status = 'Active'
               AND l.due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL ? DAY)
             ORDER BY l.due_date ASC"
        );
        $stmt->execute([$days]);
        return $stmt->fetchAll();
    }

    public function needingDueReminder(): array
    {
        // Loan IDs for the daily email: Active, due today or tomorrow, and no Sent reminder since the day before the due date
        $sql = "SELECT l.loan_id FROM loans l
                WHERE l.status = 'Active'
                  AND l.due_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 1 DAY)
                  AND NOT EXISTS (
                      SELECT 1 FROM notifications n
                      WHERE n.loan_id = l.loan_id AND n.reminder_type = 'DueSoon' AND n.delivery_status = 'Sent'
                        AND n.due_date = l.due_date AND n.sent_at >= DATE_SUB(l.due_date, INTERVAL 1 DAY))
                ORDER BY l.due_date, l.loan_id";
        return array_map('intval', $this->db->query($sql)->fetchAll(PDO::FETCH_COLUMN));
    }

    /** 2. section 2 : Issue Equipment page - used by LoanController */
    const MAX_ITEMS_PER_ISSUE = 5;     // most items that can be issued in one Issue Equipment action
    const MAX_LOANS_PER_BORROWER = 5;  // most items one borrower can hold (Active or Overdue) at the same time

    public function activeCountForBorrower(int $borrowerId): int
    {
        // How many items this borrower currently holds (loans not yet returned)
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM loans WHERE borrower_id = ? AND status IN ('Active', 'Overdue')");
        $stmt->execute([$borrowerId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array<int,array{due:string,qty:int}> $items  equipment_id => ['due' => YYYY-MM-DD, 'qty' => units], one entry per item
     * @param int[] $loanIds  filled with the new loan numbers (one per unit, same order as $items)
     */
    public function issueMany(int $borrowerId, array $items, int $staffId, array &$loanIds = []): ?string
    {
        // FR09-FR11 / NFR09: create one loan per UNIT for every item, as ONE transaction (all or nothing).
        // Availability is worked out from the loans themselves, so nothing else in the equipment table changes.
        // Returns null when saved, or a plain-language error message when blocked.
        $loanIds = [];
        $units   = array_sum(array_map(fn($it) => (int) $it['qty'], $items));
        if (count($items) < 1 || $units < 1) {
            return 'Issue failed. Please select the equipment to issue.';
        }
        if ($units > self::MAX_ITEMS_PER_ISSUE) {
            return 'Issue failed. You can issue at most ' . self::MAX_ITEMS_PER_ISSUE . ' units at a time.';
        }

        $this->db->beginTransaction();
        try {
            // Per-borrower limit: units they already hold plus the new ones (the borrower row is locked so two staff cannot both pass)
            $this->db->prepare('SELECT borrower_id FROM borrowers WHERE borrower_id = ? FOR UPDATE')->execute([$borrowerId]);
            if ($this->activeCountForBorrower($borrowerId) + $units > self::MAX_LOANS_PER_BORROWER) {
                $this->db->rollBack();
                return 'Issue failed. A borrower can have at most ' . self::MAX_LOANS_PER_BORROWER . ' items on loan.';
            }

            // One batch for everything issued in this action ("Issue-004")
            $this->db->exec('INSERT INTO issue_batches () VALUES ()');
            $batchId = (int) $this->db->lastInsertId();
            $now     = date('Y-m-d H:i:s');

            foreach ($items as $equipmentId => $it) {
                $qty = (int) $it['qty'];
                // Lock this equipment row (nobody else can issue or reserve it at the same moment) and count its free units
                $item = Equipment::lockAndCount($this->db, (int) $equipmentId);
                if (!$item) {
                    $this->db->rollBack();
                    return 'Issue failed. This equipment could not be found.';
                }

                // Units this borrower reserved online are theirs to take; the rest must come from the free units (FR10)
                $stmt = $this->db->prepare("SELECT reservation_id FROM reservations WHERE equipment_id = ? AND borrower_id = ? AND status = 'Reserved' ORDER BY reserved_at FOR UPDATE");
                $stmt->execute([(int) $equipmentId, $borrowerId]);
                $mine = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
                $canTake = $item['available_qty'] + count($mine);
                if ($qty > $canTake) {
                    $this->db->rollBack();
                    return $canTake === 0
                        ? 'Issue failed. ' . $item['name'] . ' is no longer available.'                               // UC08 5a
                        : 'Issue failed. Only ' . $canTake . ' unit' . ($canTake === 1 ? ' of ' : 's of ') . $item['name'] . ' can be issued now.';
                }

                for ($n = 0; $n < $qty; $n++) {
                    // FR09 / FR11: issue date = now, status Active, renewal count 0, record who issued it
                    $stmt = $this->db->prepare(
                        "INSERT INTO loans (batch_id, borrower_id, equipment_id, issued_by, issue_date, due_date, renewal_count, status)
                         VALUES (?, ?, ?, ?, ?, ?, 0, 'Active')"
                    );
                    $stmt->execute([$batchId, $borrowerId, (int) $equipmentId, $staffId, $now, $it['due']]);
                    $loanId = (int) $this->db->lastInsertId();
                    $this->db->prepare('UPDATE loans SET loan_code = ? WHERE loan_id = ?')->execute([loan_ref($loanId), $loanId]);   // e.g. Loan-010
                    $loanIds[] = $loanId;

                    // The student collected one of their reserved units: link that reservation to the new loan
                    if (isset($mine[$n])) {
                        $this->db->prepare("UPDATE reservations SET status = 'Collected', closed_at = ?, loan_id = ? WHERE reservation_id = ?")
                                 ->execute([$now, $loanId, $mine[$n]]);
                    }
                }
            }

            $this->db->commit();
            return null;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();     // nothing is half-saved
            }
            $loanIds = [];
            error_log('Issue loan failed: ' . $e->getMessage());
            return 'Issue failed. Please try again.';
        }
    }

    /** Issue Records page: one row per Issue Equipment action (loans issued before batches existed count as one issue each). */
    private function issueGroupSql(): string
    {
        // The same expression groups the rows and counts them: Issue-004 (a batch) or a single old loan
        return "IF(l.batch_id IS NULL, CONCAT('L', l.loan_id), CONCAT('B', l.batch_id))";
    }

    private function issueSearchSql(string $term): array
    {
        // Optional search by borrower name or ID, equipment name or code, the issue number (Issue-004) or a loan number (Loan-021).
        // It is a HAVING on the grouped issue, so an issue that matches through ONE of its items still lists ALL its items.
        if ($term === '') {
            return ['', []];
        }
        $like = '%' . addcslashes($term, '%_\\') . '%';
        return [" HAVING SUM(b.full_name LIKE ? OR b.student_staff_id LIKE ? OR e.name LIKE ? OR e.equipment_code LIKE ?
                          OR l.loan_code LIKE ? OR CONCAT('Issue-', LPAD(l.batch_id, 3, '0')) LIKE ?) > 0",
                [$like, $like, $like, $like, $like, $like]];
    }

    public function countIssueRecords(string $term): int
    {
        // Number of issues (for the page numbers)
        [$having, $params] = $this->issueSearchSql($term);
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM (
                SELECT ' . $this->issueGroupSql() . ' AS grp
                FROM loans l
                JOIN borrowers b ON b.borrower_id = l.borrower_id
                JOIN equipment e ON e.equipment_id = l.equipment_id
                GROUP BY grp' . $having . '
             ) AS issues'
        );
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function issueRecords(string $term, int $limit, int $offset): array
    {
        // One page of issues, newest first: borrower, number of items, the item names and how many are Active / Overdue / Returned
        [$having, $params] = $this->issueSearchSql($term);
        $stmt = $this->db->prepare(
            "SELECT " . $this->issueGroupSql() . " AS grp, MAX(l.batch_id) AS batch_id, MIN(l.loan_id) AS first_loan_id,
                    b.full_name, b.student_staff_id, MIN(l.issue_date) AS issue_date,
                    COUNT(*) AS items,
                    SUM(l.status = 'Active') AS active, SUM(l.status = 'Overdue') AS overdue, SUM(l.status = 'Returned') AS returned,
                    GROUP_CONCAT(e.name ORDER BY l.loan_id SEPARATOR ', ') AS names
             FROM loans l
             JOIN borrowers b ON b.borrower_id = l.borrower_id
             JOIN equipment e ON e.equipment_id = l.equipment_id
             GROUP BY grp, b.borrower_id, b.full_name, b.student_staff_id" . $having . "
             ORDER BY issue_date DESC, first_loan_id DESC
             LIMIT " . (int) $limit . " OFFSET " . (int) $offset
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function batchMates(?int $batchId, int $exceptLoanId): array
    {
        // Other loans issued in the same action (Loan Details shows them as "Issued Together")
        if (!$batchId) {
            return [];
        }
        $stmt = $this->db->prepare(
            'SELECT l.loan_id, e.name AS equipment_name FROM loans l
             JOIN equipment e ON e.equipment_id = l.equipment_id
             WHERE l.batch_id = ? AND l.loan_id <> ? ORDER BY l.loan_id'
        );
        $stmt->execute([$batchId, $exceptLoanId]);
        return $stmt->fetchAll();
    }

    public function overdueCountForBorrower(int $borrowerId): int
    {
        // Issue Loan warning: how many loans of this borrower are overdue (or Active but past their due date)
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM loans
             WHERE borrower_id = ? AND (status = 'Overdue' OR (status = 'Active' AND due_date < CURDATE()))"
        );
        $stmt->execute([$borrowerId]);
        return (int) $stmt->fetchColumn();
    }

    /** 3. section 3 : Loan Details page (return + renew) - used by LoanController */
    const MAX_RENEWALS = 2;          // FR14: a loan can be renewed at most twice
    const MAX_EXTENSION_DAYS = 30;   // UC08: the due date can be at most the item's loan period + this many days

    public function findDetails(int $loanId): ?array
    {
        // One loan with its borrower, equipment, issuing staff member and days overdue (Loan Details summary)
        $stmt = $this->db->prepare(
            "SELECT l.*, b.full_name AS borrower_name, b.student_staff_id, b.email AS borrower_email,
                    e.name AS equipment_name, e.equipment_code, e.default_loan_days,
                    e.condition_status AS equipment_condition,
                    u.full_name AS issued_by_name,
                    DATEDIFF(CURDATE(), l.due_date) AS days_overdue
             FROM loans l
             JOIN borrowers b ON b.borrower_id = l.borrower_id
             JOIN equipment e ON e.equipment_id = l.equipment_id
             JOIN users u ON u.user_id = l.issued_by
             WHERE l.loan_id = ?"
        );
        $stmt->execute([$loanId]);
        return $stmt->fetch() ?: null;
    }

    public function batchLoans(int $batchId): array
    {
        // Every loan issued in the same action (Loan Details lists them as the equipment rows), same columns as findDetails
        $stmt = $this->db->prepare(
            "SELECT l.*, b.full_name AS borrower_name, b.student_staff_id, b.email AS borrower_email,
                    e.name AS equipment_name, e.equipment_code, e.default_loan_days,
                    e.condition_status AS equipment_condition,
                    u.full_name AS issued_by_name,
                    DATEDIFF(CURDATE(), l.due_date) AS days_overdue
             FROM loans l
             JOIN borrowers b ON b.borrower_id = l.borrower_id
             JOIN equipment e ON e.equipment_id = l.equipment_id
             JOIN users u ON u.user_id = l.issued_by
             WHERE l.batch_id = ?
             ORDER BY l.loan_id"
        );
        $stmt->execute([$batchId]);
        return $stmt->fetchAll();
    }

    public function renewalsForLoans(array $loanIds): array
    {
        // FR16: the renewals of several loans together (Renewal History on Loan Details), oldest first
        if (!$loanIds) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($loanIds), '?'));
        $stmt = $this->db->prepare(
            "SELECT r.loan_id, r.previous_due_date, r.revised_due_date, r.renewal_date, u.full_name AS renewed_by_name, l.issue_date,
                    e.name AS equipment_name, e.equipment_code
             FROM renewals r
             JOIN users u ON u.user_id = r.renewed_by
             JOIN loans l ON l.loan_id = r.loan_id
             JOIN equipment e ON e.equipment_id = l.equipment_id
             WHERE r.loan_id IN ($marks)
             ORDER BY r.renewal_id"
        );
        $stmt->execute(array_map('intval', $loanIds));
        return $stmt->fetchAll();
    }

    public function renewalHistory(int $loanId): array
    {
        // FR16: every renewal of this loan, oldest first, with the staff member who processed it
        $stmt = $this->db->prepare(
            "SELECT r.previous_due_date, r.revised_due_date, r.renewal_date, u.full_name AS renewed_by_name
             FROM renewals r
             JOIN users u ON u.user_id = r.renewed_by
             WHERE r.loan_id = ?
             ORDER BY r.renewal_id"
        );
        $stmt->execute([$loanId]);
        return $stmt->fetchAll();
    }

    public function renewBlockReason(array $loan): ?string
    {
        // FR14/FR15: why this loan cannot be renewed (null = it can be renewed)
        if ($loan['status'] === 'Returned') {
            return 'This equipment has already been returned.';
        }
        if ($loan['status'] === 'Overdue' || $loan['due_date'] < date('Y-m-d')) {
            return 'Overdue equipment cannot be renewed.';
        }
        if ((int) $loan['renewal_count'] >= self::MAX_RENEWALS) {
            return 'The renewal limit has been reached.';
        }
        return null;
    }

    public function processReturn(int $loanId, string $returnDate, string $condition): ?string
    {
        // Return one item (the Return button on one row)
        return $this->processReturnMany([$loanId], $returnDate, $condition);
    }

    public function processReturnMany(array $loanIds, string $returnDate, string $condition): ?string
    {
        // FR12/FR13/NFR09: close the loans (one item, or several items of the same issue) as ONE transaction:
        // either every item is returned, or none is. Returns null when saved, or a plain-language error message.
        $loanIds = array_values(array_unique(array_filter(array_map('intval', $loanIds))));
        if (!$loanIds) {
            return 'This loan could not be found.';
        }
        $this->db->beginTransaction();
        try {
            $lock   = $this->db->prepare('SELECT equipment_id, issue_date, status FROM loans WHERE loan_id = ? FOR UPDATE');
            $close  = $this->db->prepare("UPDATE loans SET status = 'Returned', return_date = ?, return_condition = ? WHERE loan_id = ?");
            $damage = $this->db->prepare('UPDATE equipment SET damaged_qty = LEAST(quantity, damaged_qty + 1) WHERE equipment_id = ?');
            $when   = $returnDate . ' ' . date('H:i:s');

            foreach ($loanIds as $loanId) {
                // Lock the loan row so it cannot be returned twice at the same moment
                $lock->execute([$loanId]);
                $loan = $lock->fetch();
                if (!$loan) {
                    $this->db->rollBack();
                    return 'This loan could not be found.';
                }
                if ($loan['status'] === 'Returned') {
                    $this->db->rollBack();
                    return count($loanIds) === 1
                        ? 'Return failed. This equipment has already been returned.'             // UC07 2a
                        : 'Return failed. One of these items has already been returned. Please refresh the page.';
                }
                if ($returnDate < substr($loan['issue_date'], 0, 10)) {
                    $this->db->rollBack();
                    return 'Return failed. Return date cannot be earlier than the issue date.';   // UC07 3a
                }

                // FR13: loan becomes Returned, with the return date and the condition it came back in
                $close->execute([$when, $condition, $loanId]);

                // FR08/FR13 + UC07 4a: closing the loan frees the unit by itself (availability is worked out from open loans).
                // A unit that comes back Damaged is added to the item's damaged count, so it is not lent again until repaired.
                if ($condition === 'Damaged') {
                    $damage->execute([$loan['equipment_id']]);
                }
            }

            $this->db->commit();
            return null;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Process return failed: ' . $e->getMessage());
            return 'Return failed. Please try again.';
        }
    }

    public function renew(int $loanId, int $staffId): ?string
    {
        // FR14-FR16/NFR09: extend the due date, count the renewal and log it as ONE transaction.
        // Returns null when saved, or a plain-language error message.
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                'SELECT l.status, l.due_date, l.renewal_count, e.default_loan_days
                 FROM loans l JOIN equipment e ON e.equipment_id = l.equipment_id
                 WHERE l.loan_id = ? FOR UPDATE'
            );
            $stmt->execute([$loanId]);
            $loan = $stmt->fetch();

            if (!$loan) {
                $this->db->rollBack();
                return 'This loan could not be found.';
            }
            $problem = $this->renewBlockReason($loan);          // returned / overdue / limit reached
            if ($problem !== null) {
                $this->db->rollBack();
                return 'Renewal failed. ' . $problem;
            }

            // UC08 step 4: new due date = current due date + the equipment's default loan period
            $newDue = (new DateTime($loan['due_date']))->modify('+' . (int) $loan['default_loan_days'] . ' days')->format('Y-m-d');

            // FR16: keep the renewal history
            $stmt = $this->db->prepare(
                'INSERT INTO renewals (loan_id, previous_due_date, revised_due_date, renewal_date, renewed_by)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$loanId, $loan['due_date'], $newDue, date('Y-m-d H:i:s'), $staffId]);

            // UC08 step 6: new due date and one more renewal used
            $stmt = $this->db->prepare('UPDATE loans SET due_date = ?, renewal_count = renewal_count + 1 WHERE loan_id = ?');
            $stmt->execute([$newDue, $loanId]);

            $this->db->commit();
            return null;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            error_log('Renew loan failed: ' . $e->getMessage());
            return 'Renewal failed. Please try again.';
        }
    }

    /** 4. section 4 : Borrower History page - used by HistoryController */
    public function historyForBorrower(int $borrowerId, string $filter): array
    {
        // FR23: all loans of one borrower, newest first; $filter = all / current / overdue / returned / renewed
        $extra = [
            'current'  => " AND l.status = 'Active'",
            'overdue'  => " AND l.status = 'Overdue'",
            'returned' => " AND l.status = 'Returned'",
            'renewed'  => ' AND l.renewal_count > 0',
        ][$filter] ?? '';                                        // only these fixed conditions can be added to the SQL

        $stmt = $this->db->prepare(
            "SELECT l.loan_id, l.batch_id, l.equipment_id, l.issue_date, l.due_date, l.return_date, l.status, l.renewal_count,
                    e.name AS equipment_name, e.equipment_code
             FROM loans l
             JOIN equipment e ON e.equipment_id = l.equipment_id
             WHERE l.borrower_id = ?" . $extra . "
             ORDER BY l.issue_date DESC, l.loan_id DESC"
        );
        $stmt->execute([$borrowerId]);
        return $stmt->fetchAll();
    }

    /** 5. section 5 : Reports page - used by ReportController */
    private function reportParts(string $type): ?array
    {
        // [columns, tables + base condition, date column the range applies to, sort order] for each report type.
        // $type is checked against this fixed list, so nothing typed by the user goes into the SQL.
        $loanTables = ' FROM loans l
                        JOIN borrowers b ON b.borrower_id = l.borrower_id
                        JOIN equipment e ON e.equipment_id = l.equipment_id';
        $loanCols   = 'l.loan_id, b.full_name, b.student_staff_id, e.name AS equipment_name, e.equipment_code,
                       l.issue_date, l.due_date, l.return_date, l.status, l.renewal_count';

        switch ($type) {
            case 'all':
                return [$loanCols, $loanTables . ' WHERE 1 = 1', 'l.issue_date', 'l.issue_date DESC, l.loan_id DESC'];
            case 'active':
                return [$loanCols, $loanTables . " WHERE l.status = 'Active'", 'l.issue_date', 'l.due_date ASC'];
            case 'overdue':
                return [$loanCols, $loanTables . " WHERE l.status = 'Overdue'", 'l.due_date', 'l.due_date ASC'];
            case 'returned':
                return [$loanCols, $loanTables . " WHERE l.status = 'Returned'", 'l.return_date', 'l.return_date DESC, l.loan_id DESC'];
            case 'renewals':
                return ['l.loan_id, b.full_name, b.student_staff_id, e.name AS equipment_name, e.equipment_code,
                         r.previous_due_date, r.revised_due_date, r.renewal_date, u.full_name AS renewed_by_name, l.issue_date',
                        ' FROM renewals r
                          JOIN loans l ON l.loan_id = r.loan_id
                          JOIN borrowers b ON b.borrower_id = l.borrower_id
                          JOIN equipment e ON e.equipment_id = l.equipment_id
                          JOIN users u ON u.user_id = r.renewed_by
                          WHERE 1 = 1',
                        'r.renewal_date', 'r.renewal_date DESC, r.renewal_id DESC'];
        }
        return null;
    }

    private function reportRange(string $dateColumn, string $from, string $to): array
    {
        // The optional date range (FR24): [extra SQL, values]
        $sql = '';
        $params = [];
        if ($from !== '') { $sql .= ' AND DATE(' . $dateColumn . ') >= ?'; $params[] = $from; }
        if ($to !== '')   { $sql .= ' AND DATE(' . $dateColumn . ') <= ?'; $params[] = $to; }
        return [$sql, $params];
    }

    public function countReport(string $type, string $from, string $to): int
    {
        // Number of rows in the report (for the pager)
        $parts = $this->reportParts($type);
        if (!$parts) {
            return 0;
        }
        [$range, $params] = $this->reportRange($parts[2], $from, $to);
        $stmt = $this->db->prepare('SELECT COUNT(*)' . $parts[1] . $range);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function report(string $type, string $from, string $to, int $limit, int $offset): array
    {
        // FR24: ONE PAGE of the chosen report, with the optional date range
        $parts = $this->reportParts($type);
        if (!$parts) {
            return [];
        }
        [$range, $params] = $this->reportRange($parts[2], $from, $to);
        // $limit and $offset are cast to int, so they are safe to place straight into the SQL
        $sql = 'SELECT ' . $parts[0] . $parts[1] . $range . ' ORDER BY ' . $parts[3]
             . ' LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}