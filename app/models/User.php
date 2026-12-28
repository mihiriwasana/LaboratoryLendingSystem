<?php
/**
 * User model - all database access for the users table.
 *
 * Sections in this file:
 *   1. LOGIN             - find a user by email so the login can check the password
 *   2. ADMIN PAGE        - manage Laboratory Staff accounts (list, add, edit, activate, reset password)
 *   3. SETUP             - used by the one-time admin setup script
 */
class User
{
    // The two staff roles stored in users.role
    const ROLE_ADMIN = 'Administrator';
    const ROLE_STAFF = 'LaboratoryStaff';
    // The third role: students are not in users; anyone who logs in with a borrowers account gets this role (see Auth::loginStudent)
    const ROLE_STUDENT = 'Student';

    private PDO $db;

    public function __construct()
    {
        // Get the shared database connection
        $this->db = Database::connect();
    }

    /* =====================================================================
     * SECTION 1: LOGIN  (used by AuthController)
     * ===================================================================== */

    public function findByEmail(string $email): ?array
    {
        // Look up one user by email; returns the row, or null if not found
        $stmt = $this->db->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        return $stmt->fetch() ?: null;
    }

    /* =====================================================================
     * SECTION 2: ADMIN PAGE - Manage User Accounts  (used by AdminController)
     * ===================================================================== */

    /** User accounts the administrator manages (everyone except the Administrator), optionally filtered by name or email. */
    public function listUsers(string $search = ''): array
    {
        // Rows for the staff table; the search box adds a LIKE filter on name/email
        $sql = 'SELECT user_id, full_name, email, role, is_active FROM users WHERE role <> ?';
        $params = [self::ROLE_ADMIN];
        if ($search !== '') {
            $sql .= ' AND (full_name LIKE ? OR email LIKE ?)';
            $like = '%' . addcslashes($search, '%_\\') . '%';
            array_push($params, $like, $like);
        }
        $stmt = $this->db->prepare($sql . ' ORDER BY role ASC, full_name');
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** @return array{total:int, active:int, inactive:int} */
    public function userCounts(): array
    {
        // Numbers for the three summary cards (Total / Active / Inactive)
        $stmt = $this->db->prepare('SELECT COUNT(*) AS total, COALESCE(SUM(is_active), 0) AS active FROM users WHERE role <> ?');
        $stmt->execute([self::ROLE_ADMIN]);
        $row = $stmt->fetch();
        $total = (int) $row['total'];
        $active = (int) $row['active'];
        return ['total' => $total, 'active' => $active, 'inactive' => $total - $active];
    }

    public function findManagedById(int $id): ?array
    {
        // Get one managed account (not the Administrator) by ID, for the Edit form and the admin actions; null if not found
        $stmt = $this->db->prepare(
            'SELECT user_id, full_name, email, role, is_active FROM users WHERE user_id = ? AND role <> ?'
        );
        $stmt->execute([$id, self::ROLE_ADMIN]);
        return $stmt->fetch() ?: null;
    }

    public function findById(int $id): ?array
    {
        // Get one account (any role) for the Profile page; the password hash is never selected
        $stmt = $this->db->prepare(
            'SELECT user_id, full_name, email, role, is_active, created_at FROM users WHERE user_id = ?'
        );
        $stmt->execute([$id]);
        return $stmt->fetch() ?: null;
    }

    public function emailTaken(string $email, int $excludeId = 0): bool
    {
        // True if another user already has this email (excludeId skips the user being edited)
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM users WHERE email = ? AND user_id <> ?');
        $stmt->execute([$email, $excludeId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function create(string $fullName, string $email, string $password, string $role): int
    {
        // Insert a new user; the password is hashed, never stored as plain text
        $stmt = $this->db->prepare(
            'INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$fullName, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
        return (int) $this->db->lastInsertId();
    }

    public function updateUser(int $id, string $fullName, string $email): void
    {
        // Save changes from the Edit form (name and email only)
        $stmt = $this->db->prepare('UPDATE users SET full_name = ?, email = ? WHERE user_id = ?');
        $stmt->execute([$fullName, $email, $id]);
    }

    public function setActive(int $id, bool $active): void
    {
        // Activate (true) or deactivate (false) a user account
        $stmt = $this->db->prepare('UPDATE users SET is_active = ? WHERE user_id = ?');
        $stmt->execute([$active ? 1 : 0, $id]);
    }

    public function resetPassword(int $id, string $password): void
    {
        // Replace a user's password with a new hashed one
        $stmt = $this->db->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?');
        $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
    }

    public function passwordMatches(int $id, string $password): bool
    {
        // True if the given plain password matches this user's stored hash (used by Change Password)
        $stmt = $this->db->prepare('SELECT password_hash FROM users WHERE user_id = ?');
        $stmt->execute([$id]);
        $hash = $stmt->fetchColumn();
        return $hash !== false && password_verify($password, (string) $hash);
    }

    public function activeAdminCount(): int
    {
        // How many Administrator accounts are active (the last one must never be deactivated)
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM users WHERE role = ? AND is_active = 1');
        $stmt->execute([self::ROLE_ADMIN]);
        return (int) $stmt->fetchColumn();
    }

    /* =====================================================================
     * SECTION 3: SETUP  (used by database/setup_admin.php)
     * ===================================================================== */

    public function adminExists(): bool
    {
        // True if an Administrator account already exists (so setup is not run twice)
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM users WHERE role = ?');
        $stmt->execute([self::ROLE_ADMIN]);
        return (int) $stmt->fetchColumn() > 0;
    }
}
