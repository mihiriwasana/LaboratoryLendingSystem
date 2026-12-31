<?php
/**
 * MODEL: Reservation - equipment a student reserves online before collecting it at the lab.
 *
 * Life of a reservation:
 *   Reserved  -> Collected  (staff issue it: a normal loan is created, see Loan::issueMany)
 *             -> Cancelled  (the student or staff cancel it)
 *             -> Expired    (not collected by collect_by; see expireOld)
 * One reservation row = one unit (reserving 2 Multimeters makes 2 rows). While a row is Reserved, that unit is counted
 * as reserved by the Equipment model, so nobody else can borrow it; closing the row frees the unit by itself.
 *
 * Used by: StudentReservationController (student pages), ReservationController (staff page),
 *          LoanController / Loan (issuing reserved items), public/index.php (expiry check).
 */
class Reservation
{
    const MAX_PER_STUDENT = 3;          // most items one student can have reserved at the same time
    const COLLECT_TIME    = '17:00:00'; // reserved items must be collected by this time on the next working day

    private PDO $db;

    public function __construct()
    {
        $this->db = Database::connect();
    }

    /* =====================================================================
     * SECTION 1: RULES AND EXPIRY
     * ===================================================================== */

    public static function collectBy(string $now): string
    {
        // End of the next working day (Monday to Friday) at 5:00 PM: reserved Friday or at the weekend = collect by Monday
        $day = new DateTime($now);
        do {
            $day->modify('+1 day');
        } while ((int) $day->format('N') >= 6);
        return $day->format('Y-m-d') . ' ' . self::COLLECT_TIME;
    }

    public function expireOld(): void
    {
        // Reservations not collected in time are marked Expired, which frees their units again.
        // Runs at the start of every request (public/index.php), so no scheduled task is needed.
        $now = date('Y-m-d H:i:s');
        $this->db->prepare(
            "UPDATE reservations SET status = 'Expired', closed_at = collect_by WHERE status = 'Reserved' AND collect_by < ?"
        )->execute([$now]);
    }

    /* =====================================================================
     * SECTION 2: STUDENT ACTIONS
     * ===================================================================== */

    public function reserve(int $borrowerId, int $equipmentId, int $qty = 1, ?array &$saved = null): ?string
    {
        // Reserve $qty units of one item for a student (one reservation row per unit).
        // Returns null when saved (and fills $saved), or a plain-language reason.
        if ($qty < 1) {
            return 'Please choose how many units to reserve.';
        }
        $this->db->beginTransaction();
        try {
            // Lock the student's row so two quick clicks cannot both pass the limits below
            $lock = $this->db->prepare('SELECT is_active FROM borrowers WHERE borrower_id = ? FOR UPDATE');
            $lock->execute([$borrowerId]);
            $active = $lock->fetchColumn();
            if ($active !== false && (int) $active === 0) {
                // Deactivated while still logged in: no new reservations
                return $this->stop('Your account is inactive. Please contact the laboratory.');
            }

            if ((new Loan())->overdueCountForBorrower($borrowerId) > 0) {
                return $this->stop('You have an overdue item. Please return it to the lab before reserving more equipment.');
            }
            // Limits count units: at most 3 reserved, and at most 5 on loan and reserved together
            $reserved = $this->activeCountForStudent($borrowerId);
            if ($reserved + $qty > self::MAX_PER_STUDENT) {
                $left = self::MAX_PER_STUDENT - $reserved;
                return $this->stop($left <= 0
                    ? 'You can reserve at most ' . self::MAX_PER_STUDENT . ' items at a time.'
                    : 'You can reserve at most ' . self::MAX_PER_STUDENT . ' items at a time, so you can reserve ' . $left . ' more.');
            }
            if ((new Loan())->activeCountForBorrower($borrowerId) + $reserved + $qty > Loan::MAX_LOANS_PER_BORROWER) {
                return $this->stop('You already have the most items allowed (' . Loan::MAX_LOANS_PER_BORROWER . ' on loan and reserved together).');
            }

            // Lock the item so nobody else can reserve or issue it at the same moment, then count its free units
            $item = Equipment::lockAndCount($this->db, $equipmentId);
            if (!$item) {
                return $this->stop('This equipment could not be found.');
            }
            if ($item['available_qty'] < 1) {
                return $this->stop('Sorry, ' . $item['name'] . ' is no longer available.');
            }
            if ($qty > $item['available_qty']) {
                return $this->stop('Sorry, only ' . $item['available_qty'] . ' unit' . ($item['available_qty'] === 1 ? ' of ' : 's of ') . $item['name'] . ' can be reserved now.');
            }

            $now       = date('Y-m-d H:i:s');
            $collectBy = self::collectBy($now);
            $stmt = $this->db->prepare('INSERT INTO reservations (borrower_id, equipment_id, reserved_at, collect_by) VALUES (?, ?, ?, ?)');
            for ($n = 0; $n < $qty; $n++) {
                $stmt->execute([$borrowerId, $equipmentId, $now, $collectBy]);      // one row per unit
            }
            $this->db->commit();

            $saved = $item + ['reserved_at' => $now, 'collect_by' => $collectBy, 'qty' => $qty];
            return null;
        } catch (Throwable $e) {
            error_log('Reserve failed: ' . $e->getMessage());
            return $this->stop('Reservation failed. Please try again.');
        }
    }

    public static function cancelQtyFromPost(): ?int
    {
        // "Units to cancel" from the Cancel pop-up; null = not sent (cancel the whole line)
        $raw = $_POST['cancel_qty'] ?? '';
        $n = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $n === false ? null : $n;
    }

    public static function cancelMessage(int $lineUnits, ?int $qty): string
    {
        // Success message: the whole line, or only some of its units
        if ($qty !== null && $qty < $lineUnits) {
            $left = $lineUnits - $qty;
            return $qty . ' unit' . ($qty === 1 ? '' : 's') . ' cancelled. ' . $left . ' unit' . ($left === 1 ? ' is' : 's are') . ' still reserved.';
        }
        return 'Reservation cancelled successfully.';
    }

    public static function idsFromPost(): array
    {
        // The Cancel button sends the ids of every unit in a grouped line, e.g. "12,13" (reservation_ids),
        // or one id (reservation_id, the older single-unit form). Returns whole positive numbers only.
        $raw = (string) ($_POST['reservation_ids'] ?? ($_POST['reservation_id'] ?? ''));
        return array_values(array_unique(array_filter(array_map('intval', explode(',', $raw)), fn($id) => $id > 0)));
    }

    public function cancel(array $reservationIds, ?int $borrowerId = null, ?int $limit = null): ?string
    {
        // Cancel one grouped line: every unit in it that is still Reserved (those units are free again straight away).
        // $limit = cancel only that many units (the most recently reserved ones); null = all of them.
        // A student ($borrowerId given) can cancel only their own; staff (null) can cancel any.
        $ids = array_values(array_filter(array_map('intval', $reservationIds), fn($id) => $id > 0));
        if (!$ids || count($ids) > 50) {
            return 'This reservation could not be found.';
        }
        $this->db->beginTransaction();
        try {
            $in   = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $this->db->prepare("SELECT reservation_id, borrower_id, status FROM reservations WHERE reservation_id IN ($in) FOR UPDATE");
            $stmt->execute($ids);
            $rows = $stmt->fetchAll();
            if (count($rows) !== count($ids)) {
                return $this->stop('This reservation could not be found.');
            }
            foreach ($rows as $r) {
                if ($borrowerId !== null && (int) $r['borrower_id'] !== $borrowerId) {
                    return $this->stop('This reservation could not be found.');
                }
            }
            // Only units still Reserved are cancelled (a unit issued a moment ago stays Collected)
            $open = array_values(array_map(fn($r) => (int) $r['reservation_id'], array_filter($rows, fn($r) => $r['status'] === 'Reserved')));
            if (!$open) {
                return $this->stop('This reservation is already ' . strtolower($rows[0]['status']) . '.');
            }
            if ($limit !== null && $limit > 0 && $limit < count($open)) {
                rsort($open);
                $open = array_slice($open, 0, $limit);
            }
            $in = implode(',', array_fill(0, count($open), '?'));
            $this->db->prepare("UPDATE reservations SET status = 'Cancelled', closed_at = ? WHERE reservation_id IN ($in)")
                     ->execute(array_merge([date('Y-m-d H:i:s')], $open));
            $this->db->commit();
            return null;
        } catch (Throwable $e) {
            error_log('Cancel reservation failed: ' . $e->getMessage());
            return $this->stop('Cancel failed. Please try again.');
        }
    }

    private function stop(string $message): string
    {
        // Undo the open transaction and pass the message back
        if ($this->db->inTransaction()) {
            $this->db->rollBack();
        }
        return $message;
    }

    /* =====================================================================
     * SECTION 3: LISTS
     * ===================================================================== */

    public function activeCountForStudent(int $borrowerId): int
    {
        // Items this student has reserved and not yet collected
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM reservations WHERE borrower_id = ? AND status = 'Reserved'");
        $stmt->execute([$borrowerId]);
        return (int) $stmt->fetchColumn();
    }

    /*
     * GROUPED LINES: one reservation row is one unit, but the pages show one LINE per
     * student + item + status + collect-by time, with the number of units (qty).
     * e.g. 2 Biker rows reserved together -> "Biker 500 ml, Qty 2". The ids of the rows go to the Cancel button.
     * Reserved lines also merge two reservations of the same item with the same deadline (one thing to collect);
     * closed lines (Collected / Cancelled / Expired) stay apart per reservation action (reserved_at), so the history is true.
     */
    const GROUP_SQL = "r.borrower_id, r.equipment_id, r.status, r.collect_by, IF(r.status = 'Reserved', NULL, r.reserved_at)";
    const LINE_SQL  = "MIN(r.reservation_id) AS reservation_id, GROUP_CONCAT(r.reservation_id ORDER BY r.reservation_id) AS reservation_ids,
                       COUNT(*) AS qty, MIN(r.reserved_at) AS reserved_at, MAX(r.closed_at) AS closed_at,
                       r.borrower_id, r.equipment_id, r.status, r.collect_by";
    const LINE_ORDER = "ORDER BY r.status = 'Reserved' DESC, IF(r.status = 'Reserved', r.collect_by, NULL), MIN(r.reserved_at) DESC";
    // Staff page: the same order, but each student's reserved lines stay together (the student with the soonest
    // deadline first), so the view can show them under one student heading with one Issue button.
    const STAFF_ORDER = "ORDER BY r.status = 'Reserved' DESC,
                         IF(r.status = 'Reserved', (SELECT MIN(r2.collect_by) FROM reservations r2
                                                    WHERE r2.borrower_id = r.borrower_id AND r2.status = 'Reserved'), NULL),
                         IF(r.status = 'Reserved', r.borrower_id, NULL),
                         IF(r.status = 'Reserved', r.collect_by, NULL), MIN(r.reserved_at) DESC";

    private function studentWhere(int $borrowerId, string $status, string $from, string $to): array
    {
        // My Reservations filters: one status, and a Reserved On date range (From / To, both inclusive)
        $where  = 'r.borrower_id = ?';
        $params = [$borrowerId];
        if ($status !== '') { $where .= ' AND r.status = ?';            $params[] = $status; }
        if ($from !== '')   { $where .= ' AND DATE(r.reserved_at) >= ?'; $params[] = $from; }
        if ($to !== '')     { $where .= ' AND DATE(r.reserved_at) <= ?'; $params[] = $to; }
        return [$where, $params];
    }

    public function countForStudent(int $borrowerId, string $status = '', string $from = '', string $to = ''): int
    {
        // Number of grouped lines My Reservations would show with these filters (for the page numbers)
        [$where, $params] = $this->studentWhere($borrowerId, $status, $from, $to);
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM (
                 SELECT 1 FROM reservations r
                 JOIN equipment e ON e.equipment_id = r.equipment_id
                 WHERE ' . $where . '
                 GROUP BY ' . self::GROUP_SQL . ', e.equipment_code, e.name, e.category
             ) t'
        );
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function listForStudent(int $borrowerId, string $status = '', string $from = '', string $to = '', int $limit = 10, int $offset = 0): array
    {
        // My Reservations page (grouped lines): reserved ones first (soonest deadline first), then the rest, newest first
        // One page of lines at a time ($limit lines from $offset)
        [$where, $params] = $this->studentWhere($borrowerId, $status, $from, $to);
        $stmt = $this->db->prepare(
            'SELECT ' . self::LINE_SQL . ', MIN(r.loan_id) AS loan_id, e.equipment_code, e.name, e.category
             FROM reservations r
             JOIN equipment e ON e.equipment_id = r.equipment_id
             WHERE ' . $where . '
             GROUP BY ' . self::GROUP_SQL . ', e.equipment_code, e.name, e.category
             ' . self::LINE_ORDER . '
             LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset)
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function reservedCountForStudent(int $borrowerId): int
    {
        // Units the student has reserved now (for "You have 2 of 3 items reserved", whatever the filters show)
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM reservations WHERE borrower_id = ? AND status = 'Reserved'");
        $stmt->execute([$borrowerId]);
        return (int) $stmt->fetchColumn();
    }

    public function reservedItemsForBorrower(int $borrowerId): array
    {
        // Issue Equipment page: the items to fill in when staff issue a student's reservations (an id appears once per reserved unit)
        $stmt = $this->db->prepare(
            "SELECT e.equipment_id FROM reservations r
             JOIN equipment e ON e.equipment_id = r.equipment_id
             WHERE r.borrower_id = ? AND r.status = 'Reserved'
             ORDER BY r.reserved_at"
        );
        $stmt->execute([$borrowerId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public function countReserved(): int
    {
        // Number of reservations not yet collected (status Reserved)
        return (int) $this->db->query("SELECT COUNT(*) FROM reservations WHERE status = 'Reserved'")->fetchColumn();
    }

    private function staffFilterSql(string $term, string $status): array
    {
        // Staff Reservations page: search by student or equipment, and filter by status ('' = all)
        $where  = ' WHERE (b.full_name LIKE ? OR b.student_staff_id LIKE ? OR e.name LIKE ? OR e.equipment_code LIKE ?)';
        $params = array_fill(0, 4, '%' . $term . '%');
        if ($status !== '') {
            $where   .= ' AND r.status = ?';
            $params[] = $status;
        }
        return [$where, $params];
    }

    public function countForStaff(string $term, string $status): int
    {
        // Number of grouped LINES that match (for the pager), not the number of unit rows
        [$where, $params] = $this->staffFilterSql($term, $status);
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM (
                 SELECT 1 FROM reservations r
                 JOIN borrowers b ON b.borrower_id = r.borrower_id
                 JOIN equipment e ON e.equipment_id = r.equipment_id' . $where . '
                 GROUP BY ' . self::GROUP_SQL . '
             ) lines_found'
        );
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function listForStaff(string $term, string $status, int $limit, int $offset): array
    {
        // Grouped lines: reserved ones by deadline (soonest first); closed ones newest first.
        // Collected lines carry the loans they became ("Loan-015,Loan-016" and their ids) for links.
        [$where, $params] = $this->staffFilterSql($term, $status);
        $stmt = $this->db->prepare(
            'SELECT ' . self::LINE_SQL . ', b.full_name, b.student_staff_id, e.equipment_code, e.name,
                    GROUP_CONCAT(l.loan_code ORDER BY l.loan_id) AS loan_codes, GROUP_CONCAT(l.loan_id ORDER BY l.loan_id) AS loan_ids
             FROM reservations r
             JOIN borrowers b ON b.borrower_id = r.borrower_id
             JOIN equipment e ON e.equipment_id = r.equipment_id
             LEFT JOIN loans l ON l.loan_id = r.loan_id' . $where . '
             GROUP BY ' . self::GROUP_SQL . ', b.full_name, b.student_staff_id, e.equipment_code, e.name
             ' . self::STAFF_ORDER . '
             LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
