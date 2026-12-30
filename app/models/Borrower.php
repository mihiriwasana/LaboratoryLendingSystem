<?php
/**
 * Borrower model - all database access for the borrowers table.
 *
 * Sections in this file:
 *   1. MANAGE BORROWERS PAGE - list, search, find, create, update (FR05-FR08)
 */
class Borrower
{
    private PDO $db;

    public function __construct()
    {
        // Get the shared database connection
        $this->db = Database::connect();
    }

    /* =====================================================================
     * SECTION 1: MANAGE BORROWERS PAGE  (used by BorrowerController)
     * ===================================================================== */

        private function filterSql(string $term): array
    {
        // Build the WHERE part once, so the row count and the list use the same filter
        if ($term === '') {
            return ['', []];
        }
        $like = '%' . $term . '%';
        return [' WHERE b.full_name LIKE ? OR b.student_staff_id LIKE ?', [$like, $like]];
    }

    public function countSearch(string $term = ''): int
    {
        // Total number of borrowers that match the search (for the pager)
        [$where, $params] = $this->filterSql($term);
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM borrowers b' . $where);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function search(string $term, int $limit, int $offset): array
    {
        // FR06/FR07: ONE PAGE of borrowers; if a term is given, match name or student/staff ID
        [$where, $params] = $this->filterSql($term);

        // $limit and $offset are cast to int, so they are safe to place straight into the SQL
        // LEFT JOIN gives the "Registered By" name shown in the Edit pop-up
        $sql = 'SELECT b.*, u.full_name AS registered_by_name
                FROM borrowers b LEFT JOIN users u ON u.user_id = b.created_by' . $where
             . ' ORDER BY b.full_name LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }


    public function findById(int $id): ?array
    {
        // Get one borrower for the Edit form (null if not found), with the name of the staff member who registered them
        $stmt = $this->db->prepare(
            'SELECT b.*, u.full_name AS registered_by_name
             FROM borrowers b LEFT JOIN users u ON u.user_id = b.created_by
             WHERE b.borrower_id = ?'
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function idTaken(string $studentStaffId, int $exceptId = 0): bool
    {
        // FR05: is this student/staff ID already used by ANOTHER borrower? (uniqueness check)
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM borrowers WHERE student_staff_id = ? AND borrower_id <> ?'
        );
        $stmt->execute([$studentStaffId, $exceptId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function create(string $studentStaffId, string $name, string $email, string $contact, int $createdBy): void
    {
        // FR05: register a new borrower, remembering which staff member registered them
        $stmt = $this->db->prepare(
            'INSERT INTO borrowers (student_staff_id, full_name, email, contact_number, created_by) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$studentStaffId, $name, $email, $contact, $createdBy]);
    }

    public function hasLoans(int $id): bool
    {
        // Does this borrower have ANY loan record (current or past)? Borrowers with loan history must be kept
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM loans WHERE borrower_id = ?');
        $stmt->execute([$id]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function delete(int $id): void
    {
        // Permanently remove a borrower (the controller checks first that they have no loan history)
        $stmt = $this->db->prepare('DELETE FROM borrowers WHERE borrower_id = ?');
        $stmt->execute([$id]);
    }

    public function update(int $id, string $studentStaffId, string $name, string $email, string $contact): void
    {
        // FR08: edit an existing borrower
        $stmt = $this->db->prepare(
            'UPDATE borrowers
             SET student_staff_id = ?, full_name = ?, email = ?, contact_number = ?
             WHERE borrower_id = ?'
        );
        $stmt->execute([$studentStaffId, $name, $email, $contact, $id]);
    }

    public function lookup(string $term, int $limit = 8): array
    {
        // Issue Loan type-ahead: up to $limit borrowers whose name or student/staff ID matches
        $like = '%' . $term . '%';
        $stmt = $this->db->prepare(
            "SELECT b.borrower_id, b.student_staff_id, b.full_name,
                    (SELECT COUNT(*) FROM loans l WHERE l.borrower_id = b.borrower_id
                       AND (l.status = 'Overdue' OR (l.status = 'Active' AND l.due_date < CURDATE()))) AS overdue_count
             FROM borrowers b
             WHERE b.full_name LIKE ? OR b.student_staff_id LIKE ?
             ORDER BY b.full_name LIMIT " . (int) $limit
        );
        $stmt->execute([$like, $like]);
        return $stmt->fetchAll();
    }
    
    /* Borrower History page, before a borrower is chosen: every borrower with a summary of their loans,
       the one with the most recent issue first (borrowers with no loans at the end). $term filters by name or student/staff ID. */

    public function countWithLoanSummary(string $term = ''): int
    {
        // How many borrowers the list has (for the page numbers)
        $like = '%' . $term . '%';
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM borrowers b WHERE b.full_name LIKE ? OR b.student_staff_id LIKE ?');
        $stmt->execute([$like, $like]);
        return (int) $stmt->fetchColumn();
    }

    public function withLoanSummary(string $term, int $limit, int $offset): array
    {
        // One row per borrower: loan counts (units), the latest issue date and the Issue No / Loan No of that latest loan
        $like = '%' . $term . '%';
        $stmt = $this->db->prepare(
            "SELECT b.borrower_id, b.student_staff_id, b.full_name, b.email, b.contact_number,
                    COUNT(l.loan_id)                       AS total,
                    COALESCE(SUM(l.status = 'Active'), 0)   AS active,
                    COALESCE(SUM(l.status = 'Overdue'), 0)  AS overdue,
                    COALESCE(SUM(l.status = 'Returned'), 0) AS returned,
                    MAX(l.issue_date)                      AS last_issue,
                    (SELECT l2.batch_id FROM loans l2 WHERE l2.borrower_id = b.borrower_id
                      ORDER BY l2.issue_date DESC, l2.loan_id DESC LIMIT 1) AS last_batch,
                    (SELECT l2.loan_code FROM loans l2 WHERE l2.borrower_id = b.borrower_id
                      ORDER BY l2.issue_date DESC, l2.loan_id DESC LIMIT 1) AS last_loan_code
             FROM borrowers b
             LEFT JOIN loans l ON l.borrower_id = b.borrower_id
             WHERE b.full_name LIKE ? OR b.student_staff_id LIKE ?
             GROUP BY b.borrower_id, b.student_staff_id, b.full_name, b.email, b.contact_number
             ORDER BY MAX(l.issue_date) IS NULL, MAX(l.issue_date) DESC, b.full_name
             LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset)
        );
        $stmt->execute([$like, $like]);
        return $stmt->fetchAll();
    }

    /* =====================================================================
     * SECTION 2: STUDENT ACCOUNTS  (used by AuthController and StudentAuthController)
     * A student logs in with the email and password stored in their borrowers row.
     * ===================================================================== */

    public function findByStudentId(string $studentStaffId): ?array
    {
        // Find a borrower by student/staff ID (null if not found)
        $stmt = $this->db->prepare('SELECT * FROM borrowers WHERE student_staff_id = ?');
        $stmt->execute([$studentStaffId]);
        return $stmt->fetch() ?: null;
    }

    public function findByEmail(string $email): ?array
    {
        // Login and Forgot Password: the borrower with this email (null if none)
        $stmt = $this->db->prepare('SELECT * FROM borrowers WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        return $stmt->fetch() ?: null;
    }

    public function emailTaken(string $email, int $exceptId = 0): bool
    {
        // Is this email already used by ANOTHER borrower? (emails are unique: students log in with them)
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM borrowers WHERE email = ? AND borrower_id <> ?');
        $stmt->execute([$email, $exceptId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function registerOnline(string $studentStaffId, string $name, string $email, string $contact, string $password): int
    {
        // A student registered online: no staff member, so created_by stays NULL. Returns the new borrower_id
        $stmt = $this->db->prepare(
            'INSERT INTO borrowers (student_staff_id, full_name, email, contact_number, password_hash) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$studentStaffId, $name, $email, $contact, password_hash($password, PASSWORD_DEFAULT)]);
        return (int) $this->db->lastInsertId();
    }

    public function passwordMatches(int $id, string $password): bool
    {
        // Profile > Change Password: does the typed current password match this student's stored hash?
        $stmt = $this->db->prepare('SELECT password_hash FROM borrowers WHERE borrower_id = ?');
        $stmt->execute([$id]);
        $hash = $stmt->fetchColumn();
        return is_string($hash) && password_verify($password, $hash);
    }

    public function setPassword(int $id, string $password): void
    {
        // Save a student's login password (only the hash is stored)
        $stmt = $this->db->prepare('UPDATE borrowers SET password_hash = ? WHERE borrower_id = ?');
        $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
    }
}

