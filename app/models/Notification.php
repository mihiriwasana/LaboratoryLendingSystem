<?php
/**
 * Notification model - all database access for the notifications table (log of overdue reminder emails).
 *
 * Sections in this file:
 *   1. SEND REMINDER PAGE/POP-UP - duplicate check and logging each attempt (FR20, FR21)
 *   2. NOTIFICATIONS PAGE        - history list, most recent first (FR22)
 */
class Notification
{
    private PDO $db;

    public function __construct()
    {
        // Get the shared database connection
        $this->db = Database::connect();
    }

    /* =====================================================================
     * SECTION 1: SEND REMINDER  (used by ReminderController and the dashboard)
     * ===================================================================== */

    public function statusByLoan(string $type): array
    {
        // Reminder status of each loan for its CURRENT due date (a renewed loan starts again): loan_id => row.
        // last_sent_by / last_try_by = who sent the latest Sent email / the latest attempt: the staff name, or "System" for the
        // daily automatic email (same wording as the Notifications page). GROUP_CONCAT newest first, then the first name is kept.
        $stmt = $this->db->prepare(
            "SELECT n.loan_id,
                    SUM(n.delivery_status = 'Sent') AS sent_count,
                    MAX(CASE WHEN n.delivery_status = 'Sent' THEN n.sent_at END) AS last_sent,
                    MAX(n.sent_at) AS last_try,
                    SUBSTRING_INDEX(GROUP_CONCAT(CASE WHEN n.delivery_status = 'Sent' THEN COALESCE(u.full_name, 'System') END
                                                 ORDER BY n.sent_at DESC, n.notification_id DESC SEPARATOR '|'), '|', 1) AS last_sent_by,
                    SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(u.full_name, 'System')
                                                 ORDER BY n.sent_at DESC, n.notification_id DESC SEPARATOR '|'), '|', 1) AS last_try_by
             FROM notifications n
             JOIN loans l ON l.loan_id = n.loan_id
             LEFT JOIN users u ON u.user_id = n.sent_by
             WHERE n.reminder_type = ? AND (n.due_date IS NULL OR n.due_date = l.due_date)
             GROUP BY n.loan_id"
        );
        $stmt->execute([$type]);
        return array_column($stmt->fetchAll(), null, 'loan_id');
    }

    public function log(int $loanId, ?int $staffId, string $type, string $dueDate, string $email, string $status): void
    {
        // FR21: record every attempt with the recipient, loan, staff member (null = automatic), type, time and Sent/Failed status
        $stmt = $this->db->prepare(
            'INSERT INTO notifications (loan_id, sent_by, reminder_type, due_date, recipient_email, sent_at, delivery_status)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$loanId, $staffId, $type, $dueDate, $email, date('Y-m-d H:i:s'), $status]);
    }

    /* =====================================================================
     * SECTION 2: NOTIFICATIONS PAGE  (used by NotificationController)
     * ===================================================================== */

    public function countAll(): int
    {
        // Total number of reminder attempts (for the pager)
        return (int) $this->db->query('SELECT COUNT(*) FROM notifications')->fetchColumn();
    }

    public function page(int $limit, int $offset): array
    {
        // FR22: ONE PAGE of reminder attempts, most recent first, with the loan, equipment and staff member
        // LEFT JOIN users: automatic emails have no staff member, so they show as "System"
        // $limit and $offset are cast to int, so they are safe to place straight into the SQL
        $sql = "SELECT n.sent_at, n.recipient_email, n.delivery_status, n.reminder_type, n.loan_id,
                       e.name AS equipment_name, e.equipment_code, COALESCE(u.full_name, 'System') AS sent_by_name,
                       b.full_name AS borrower_name, b.student_staff_id, l.due_date
                FROM notifications n
                JOIN loans l ON l.loan_id = n.loan_id
                JOIN borrowers b ON b.borrower_id = l.borrower_id
                JOIN equipment e ON e.equipment_id = l.equipment_id
                LEFT JOIN users u ON u.user_id = n.sent_by
                ORDER BY n.sent_at DESC, n.notification_id DESC
                LIMIT " . (int) $limit . ' OFFSET ' . (int) $offset;
        return $this->db->query($sql)->fetchAll();
    }
}
