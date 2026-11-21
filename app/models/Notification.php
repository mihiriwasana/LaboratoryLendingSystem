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

    public function sentToday(int $loanId): bool
    {
        // FR20: has a reminder with status Sent already gone out for this loan today? (Failed attempts do not count)
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM notifications
             WHERE loan_id = ? AND delivery_status = 'Sent' AND DATE(sent_at) = ?"
        );
        $stmt->execute([$loanId, date('Y-m-d')]);
        return (int) $stmt->fetchColumn() > 0;
    }

    public function sentTodayLoanIds(): array
    {
        // IDs of loans that already have a Sent reminder today (the dashboard uses this to show the duplicate warning)
        $stmt = $this->db->prepare(
            "SELECT DISTINCT loan_id FROM notifications WHERE delivery_status = 'Sent' AND DATE(sent_at) = ?"
        );
        $stmt->execute([date('Y-m-d')]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public function log(int $loanId, int $staffId, string $email, string $status): void
    {
        // FR21: record every attempt with the recipient, loan, staff member, time and Sent/Failed status
        $stmt = $this->db->prepare(
            'INSERT INTO notifications (loan_id, sent_by, recipient_email, sent_at, delivery_status)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$loanId, $staffId, $email, date('Y-m-d H:i:s'), $status]);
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
        // $limit and $offset are cast to int, so they are safe to place straight into the SQL
        $sql = 'SELECT n.sent_at, n.recipient_email, n.delivery_status, n.loan_id,
                       e.name AS equipment_name, e.equipment_code, u.full_name AS sent_by_name,
                       b.full_name AS borrower_name, b.student_staff_id, l.due_date
                FROM notifications n
                JOIN loans l ON l.loan_id = n.loan_id
                JOIN borrowers b ON b.borrower_id = l.borrower_id
                JOIN equipment e ON e.equipment_id = l.equipment_id
                JOIN users u ON u.user_id = n.sent_by
                ORDER BY n.sent_at DESC, n.notification_id DESC
                LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
        return $this->db->query($sql)->fetchAll();
    }
}
