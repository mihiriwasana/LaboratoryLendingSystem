<?php
/**
 * Equipment model - all database access for the equipment table.
 *
 * One equipment record can stand for several identical units (quantity). The table keeps COUNTS:
 *   quantity    = units the lab owns
 *   damaged_qty = units that are damaged (cannot be lent)
 * The rest is worked out from the other tables, so it can never be out of date:
 *   on loan   = Active / Overdue loans of the item (one loan row per unit)
 *   reserved  = Reserved reservations of the item  (one reservation row per unit)
 *   available = quantity - damaged_qty - on loan - reserved
 *
 * Sections in this file:
 *   1. STAFF DASHBOARD       - unit counts for the tiles and the Equipment Status chart
 *   2. MANAGE EQUIPMENT PAGE - list, filter, find, create, update, delete (FR06-FR08, UC06-UC07)
 *   3. STUDENT PORTAL        - available equipment for students
 */


class Equipment
{
    // SQL pieces that count the units of item "e" that are out (used in several queries below)
    const ON_LOAN_SQL  = "(SELECT COUNT(*) FROM loans lq WHERE lq.equipment_id = e.equipment_id AND lq.status IN ('Active', 'Overdue'))";
    const OVERDUE_SQL  = "(SELECT COUNT(*) FROM loans lq WHERE lq.equipment_id = e.equipment_id AND lq.status = 'Overdue')";
    const RESERVED_SQL = "(SELECT COUNT(*) FROM reservations rq WHERE rq.equipment_id = e.equipment_id AND rq.status = 'Reserved')";
    // Units that can be issued or reserved right now
    const AVAILABLE_SQL = '(e.quantity - e.damaged_qty - ' . self::ON_LOAN_SQL . ' - ' . self::RESERVED_SQL . ')';
    // All the counts for one item, for SELECT lists
    const COUNTS_SQL = self::ON_LOAN_SQL . ' AS on_loan_qty, ' . self::OVERDUE_SQL . ' AS overdue_qty, '
                     . self::RESERVED_SQL . ' AS reserved_qty, ' . self::AVAILABLE_SQL . ' AS available_qty';

    private PDO $db;

    public function __construct()
    {
        // Get the shared database connection
        $this->db = Database::connect();
    }

    /* =====================================================================
     * SECTION 1: STAFF DASHBOARD  (used by StaffDashboardController)
     * ===================================================================== */

    public function unitTotals(): array
    {
        // Units across all equipment: available, on loan, reserved and damaged (they add up to the total owned)
        $row = $this->db->query(
            'SELECT COALESCE(SUM(e.quantity), 0) AS total, COALESCE(SUM(e.damaged_qty), 0) AS damaged,
                    COALESCE(SUM(' . self::AVAILABLE_SQL . '), 0) AS available
             FROM equipment e'
        )->fetch();
        $onLoan   = (int) $this->db->query("SELECT COUNT(*) FROM loans WHERE status IN ('Active', 'Overdue')")->fetchColumn();
        $reserved = (int) $this->db->query("SELECT COUNT(*) FROM reservations WHERE status = 'Reserved'")->fetchColumn();
        return ['total' => (int) $row['total'], 'available' => max(0, (int) $row['available']), 'on_loan' => $onLoan,
                'reserved' => $reserved, 'damaged' => (int) $row['damaged']];
    }

    /* =====================================================================
     * SECTION 2: MANAGE EQUIPMENT PAGE  (used by EquipmentController)
     * ===================================================================== */

    private function filterSql(string $term, string $category, string $availability): array
    {
        // Build the WHERE part (and its values) once, so the row count and the list use the same filters
        $where  = ' WHERE 1 = 1';
        $params = [];

        if ($term !== '') {
            $where .= ' AND (e.equipment_code LIKE ? OR e.name LIKE ?)';
            $params[] = '%' . $term . '%';
            $params[] = '%' . $term . '%';
        }
        if ($category !== '') {
            $where .= ' AND e.category = ?';
            $params[] = $category;
        }
        // Each filter shows the items that have at least one unit in that state
        $where .= [
            'Available' => ' AND ' . self::AVAILABLE_SQL . ' > 0',
            'OnLoan'    => ' AND ' . self::ON_LOAN_SQL . ' > 0',
            'Reserved'  => ' AND ' . self::RESERVED_SQL . ' > 0',
            'Overdue'   => ' AND ' . self::OVERDUE_SQL . ' > 0',     // UC07 step 3: equipment linked to an overdue loan
            'Damaged'   => ' AND e.damaged_qty > 0',
        ][$availability] ?? '';
        return [$where, $params];
    }

    public function countSearch(string $term, string $category, string $availability): int
    {
        // Total number of equipment records that match the filters (for the pager)
        [$where, $params] = $this->filterSql($term, $category, $availability);
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM equipment e' . $where);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function search(string $term, string $category, string $availability, int $limit, int $offset): array
    {
        // FR06/FR07: ONE PAGE of equipment (filtered), with the unit counts of each item
        [$where, $params] = $this->filterSql($term, $category, $availability);

        // $limit and $offset are cast to int, so they are safe to place straight into the SQL
        $sql = 'SELECT e.*, r.full_name AS registered_by_name, ub.full_name AS updated_by_name, ' . self::COUNTS_SQL . '
                FROM equipment e
                LEFT JOIN users r ON r.user_id = e.created_by
                LEFT JOIN users ub ON ub.user_id = e.updated_by'
             . $where
             . ' ORDER BY e.equipment_code LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function holdersFor(array $equipmentIds): array
    {
        // FR07: who has each item now - its open loans and reservations, grouped by equipment id (for the "Who has it" pop-up)
        $ids = array_values(array_filter(array_map('intval', $equipmentIds)));
        if (!$ids) {
            return [];
        }
        $in   = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare(
            "SELECT l.equipment_id, 'loan' AS kind, l.loan_id, l.loan_code, l.status, l.issue_date, l.due_date, NULL AS collect_by,
                    b.full_name, b.student_staff_id
             FROM loans l JOIN borrowers b ON b.borrower_id = l.borrower_id
             WHERE l.equipment_id IN ($in) AND l.status IN ('Active', 'Overdue')
             UNION ALL
             SELECT r.equipment_id, 'reservation', NULL, NULL, r.status, r.reserved_at, NULL, r.collect_by,
                    b.full_name, b.student_staff_id
             FROM reservations r JOIN borrowers b ON b.borrower_id = r.borrower_id
             WHERE r.equipment_id IN ($in) AND r.status = 'Reserved'
             ORDER BY 1, 2, 7, 8"
        );
        $stmt->execute(array_merge($ids, $ids));
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int) $row['equipment_id']][] = $row;
        }
        return $out;
    }

    public function findById(int $id): ?array
    {
        // Get one equipment item (null if not found), with its unit counts and the names of the staff who registered and last edited it
        $stmt = $this->db->prepare(
            'SELECT e.*, u.full_name AS registered_by_name, ub.full_name AS updated_by_name, ' . self::COUNTS_SQL . '
             FROM equipment e LEFT JOIN users u ON u.user_id = e.created_by
             LEFT JOIN users ub ON ub.user_id = e.updated_by
             WHERE e.equipment_id = ?'
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function nextCode(): string
    {
        // Suggested code for the next item: one more than the highest "EQ-nnn" number in use (e.g. EQ-027 gives EQ-028)
        $highest = (int) $this->db->query("SELECT MAX(CAST(SUBSTRING(equipment_code, 4) AS UNSIGNED)) FROM equipment WHERE equipment_code REGEXP '^EQ-[0-9]+$'")->fetchColumn();
        return 'EQ-' . str_pad((string) ($highest + 1), 3, '0', STR_PAD_LEFT);
    }

    public function codeTaken(string $code, int $exceptId = 0): bool
    {
        // UC06 5a: is this equipment code already used by ANOTHER item? (uniqueness check)
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM equipment WHERE equipment_code = ? AND equipment_id <> ?'
        );
        $stmt->execute([$code, $exceptId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function hasLoans(int $id): bool
    {
        // Does this item have ANY loan record (current or past)? Items with loan history must be kept
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM loans WHERE equipment_id = ?');
        $stmt->execute([$id]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function delete(int $id): void
    {
        // Permanently remove an equipment item (the controller checks first that it has no loans or reservations)
        $stmt = $this->db->prepare('DELETE FROM equipment WHERE equipment_id = ?');
        $stmt->execute([$id]);
    }

    public function findSameName(string $name, string $category): ?array
    {
        // Soft duplicate check: an item with this name already in this category (not case-sensitive)
        $stmt = $this->db->prepare('SELECT equipment_code, quantity FROM equipment WHERE name = ? AND category = ? ORDER BY equipment_code LIMIT 1');
        $stmt->execute([$name, $category]);
        return $stmt->fetch() ?: null;
    }

    public function create(string $code, string $name, string $category, int $quantity, int $damaged, string $condition, int $days, int $createdBy): void
    {
        // FR06: register new equipment with its number of units, remembering which staff member registered it
        $stmt = $this->db->prepare(
            'INSERT INTO equipment (equipment_code, name, category, quantity, damaged_qty, condition_status, default_loan_days, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$code, $name, $category, $quantity, $damaged, $condition, $days, $createdBy]);
    }

    public function update(int $id, string $code, string $name, string $category, int $quantity, int $damaged, string $condition, int $days, int $updatedBy): void
    {
        // FR06: edit an equipment item (units on loan / reserved are not changed here - only issue, return and reservations change them).
        // updated_by / updated_at remember which staff member made the edit and when
        $stmt = $this->db->prepare(
            'UPDATE equipment
             SET equipment_code = ?, name = ?, category = ?, quantity = ?, damaged_qty = ?, condition_status = ?, default_loan_days = ?,
                 updated_by = ?, updated_at = NOW()
             WHERE equipment_id = ?'
        );
        $stmt->execute([$code, $name, $category, $quantity, $damaged, $condition, $days, $updatedBy, $id]);
    }

    public function availableList(int $borrowerId = 0): array
    {
        // UC08 step 3: equipment that can be issued, for the Issue Equipment search list, with how many units can be issued.
        // When a borrower is chosen, the units that borrower reserved online count as theirs to take.
        $stmt = $this->db->prepare(
            'SELECT * FROM (
                 SELECT e.equipment_id, e.equipment_code, e.name, e.category, e.condition_status, e.default_loan_days,
                        ' . self::AVAILABLE_SQL . " AS available_qty,
                        (SELECT COUNT(*) FROM reservations rm WHERE rm.equipment_id = e.equipment_id AND rm.borrower_id = ? AND rm.status = 'Reserved') AS mine_qty
                 FROM equipment e
             ) x
             WHERE available_qty + mine_qty > 0
             ORDER BY name, equipment_code"
        );
        $stmt->execute([$borrowerId]);
        return $stmt->fetchAll();
    }

    /* =====================================================================
     * SECTION 3: STUDENT PORTAL  (used by StudentAuthController)
     * ===================================================================== */

    private function studentFilterSql(string $term, string $category): array
    {
        // Students see only items with at least one unit free to reserve (damaged units are never counted)
        $where  = ' WHERE ' . self::AVAILABLE_SQL . ' > 0 AND (e.equipment_code LIKE ? OR e.name LIKE ?)';
        $params = ['%' . $term . '%', '%' . $term . '%'];
        if ($category !== '') {
            $where .= ' AND e.category = ?';
            $params[] = $category;
        }
        return [$where, $params];
    }

    public function countForStudents(string $term, string $category): int
    {
        // Number of matching items (for the pager)
        [$where, $params] = $this->studentFilterSql($term, $category);
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM equipment e' . $where);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function listForStudents(string $term, string $category, int $limit, int $offset): array
    {
        // One page of equipment with the number of free units; who is borrowing an item is never included here
        [$where, $params] = $this->studentFilterSql($term, $category);
        $stmt = $this->db->prepare(
            'SELECT e.equipment_id, e.equipment_code, e.name, e.category, e.condition_status, e.default_loan_days, '
            . self::AVAILABLE_SQL . ' AS available_qty
             FROM equipment e' . $where . ' ORDER BY e.name, e.equipment_code LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /* =====================================================================
     * SHARED: free units of one item, inside a transaction (Loan::issueMany, Reservation::reserve)
     * ===================================================================== */

    public static function lockAndCount(PDO $db, int $equipmentId): ?array
    {
        // Lock the item row so nobody else can issue or reserve it at the same moment, then count its free units.
        // Returns the item with available_qty, or null if it does not exist.
        $stmt = $db->prepare('SELECT equipment_id, equipment_code, name, quantity, damaged_qty FROM equipment WHERE equipment_id = ? FOR UPDATE');
        $stmt->execute([$equipmentId]);
        $item = $stmt->fetch();
        if (!$item) {
            return null;
        }
        $stmt = $db->prepare('SELECT ' . self::AVAILABLE_SQL . ' FROM equipment e WHERE e.equipment_id = ?');
        $stmt->execute([$equipmentId]);
        $item['available_qty'] = max(0, (int) $stmt->fetchColumn());
        return $item;
    }

    public function markRepaired(int $id, int $updatedBy): bool
    {
        // One damaged unit is repaired: lower the damaged count by 1 (never below 0) and remember who did it. false = it had no damaged units.
        $stmt = $this->db->prepare(
            'UPDATE equipment SET damaged_qty = damaged_qty - 1, updated_by = ?, updated_at = NOW() WHERE equipment_id = ? AND damaged_qty > 0'
        );
        $stmt->execute([$updatedBy, $id]);
        return $stmt->rowCount() === 1;
    }
}
