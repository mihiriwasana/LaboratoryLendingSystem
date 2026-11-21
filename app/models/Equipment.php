<?php
/**
 * Equipment model - all database access for the equipment table.
 *
 * Sections in this file:
 *   1. STAFF DASHBOARD       - counts for the Available / On Loan cards
 *   2. MANAGE EQUIPMENT PAGE - list, filter, find, create, update (FR06-FR08, UC06-UC07)
 */


class Equipment
{   
    private PDO $db;

    public function __construct()
    {
        // Get the shared database connection
        $this->db = Database::connect();
    }

/** 1. section 1 : Staff Dashboard- used by staffDashboardController/ */
    public function countByAvailability(string $status): int
    {
        //howmany equip,ent ites are available
        $stmt = $this->db->prepare('SELECT count(*) from equipment where availability_status = ?');
        $stmt->execute([$status]);
        return (int) $stmt->fetchcolumn();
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
        if ($availability === 'Overdue') {
            // UC07 step 3: equipment linked to an overdue loan (the loan columns come from the join below)
            $where .= " AND l.status = 'Overdue'";
        } elseif ($availability !== '') {
            $where .= ' AND e.availability_status = ?';
            $params[] = $availability;
        }
        return [$where, $params];
    }

    public function countSearch(string $term, string $category, string $availability): int
    {
        // Total number of equipment rows that match the filters (for the pager)
        [$where, $params] = $this->filterSql($term, $category, $availability);
        // The loans join lets the Overdue filter work; an item has at most one Active/Overdue loan, so no row is counted twice
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM equipment e
             LEFT JOIN loans l ON l.equipment_id = e.equipment_id AND l.status IN ('Active', 'Overdue')" . $where
        );
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function search(string $term, string $category, string $availability, int $limit, int $offset): array
    {
        // FR06/FR07: ONE PAGE of equipment (filtered), with the current borrower for items on loan
        [$where, $params] = $this->filterSql($term, $category, $availability);

        // $limit and $offset are cast to int, so they are safe to place straight into the SQL
        $sql = "SELECT e.*, l.loan_id, l.issue_date, l.due_date, l.status AS loan_status,
                       b.full_name AS holder_name, b.student_staff_id AS holder_id,
                       r.full_name AS registered_by_name
                FROM equipment e
                LEFT JOIN loans l ON l.equipment_id = e.equipment_id AND l.status IN ('Active', 'Overdue')
                LEFT JOIN borrowers b ON b.borrower_id = l.borrower_id
                LEFT JOIN users r ON r.user_id = e.created_by"
             . $where
             . ' ORDER BY e.equipment_code LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }


    public function findById(int $id): ?array
    {
        // Get one equipment item for the Edit form (null if not found), with the name of the staff member who registered it
        $stmt = $this->db->prepare(
            'SELECT e.*, u.full_name AS registered_by_name
             FROM equipment e LEFT JOIN users u ON u.user_id = e.created_by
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
        // Permanently remove an equipment item (the controller checks first that it has no loan history)
        $stmt = $this->db->prepare('DELETE FROM equipment WHERE equipment_id = ?');
        $stmt->execute([$id]);
    }

    public function countSameName(string $name, string $category): int
    {
        // Soft duplicate check: how many items already have this name in this category (not case-sensitive)
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM equipment WHERE name = ? AND category = ?');
        $stmt->execute([$name, $category]);
        return (int) $stmt->fetchColumn();
    }

    public function create(string $code, string $name, string $category, string $condition, int $days, int $createdBy): void
    {
        // FR06: register new equipment, remembering which staff member registered it (availability starts as Available - set by the system, FR08)
        $stmt = $this->db->prepare(
            'INSERT INTO equipment (equipment_code, name, category, condition_status, default_loan_days, created_by)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$code, $name, $category, $condition, $days, $createdBy]);
    }

    public function update(int $id, string $code, string $name, string $category, string $condition, int $days): void
    {
        // FR06: edit an equipment item (availability is NOT changed here - only issue/return change it)
        $stmt = $this->db->prepare(
            'UPDATE equipment
             SET equipment_code = ?, name = ?, category = ?, condition_status = ?, default_loan_days = ?
             WHERE equipment_id = ?'
        );
        $stmt->execute([$code, $name, $category, $condition, $days, $id]);
    }

    public function availableList(): array
    {
        // UC08 step 3: equipment that can be issued (status Available and not Damaged), for the Issue Loan drop-down
        return $this->db->query(
            "SELECT equipment_id, equipment_code, name, category, condition_status, default_loan_days
             FROM equipment
             WHERE availability_status = 'Available' AND condition_status <> 'Damaged'
             ORDER BY name, equipment_code"
        )->fetchAll();
    }



}