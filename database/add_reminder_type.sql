-- Migration: due-soon reminders. Run once on an existing lab_lending database.
-- Existing rows are kept and become type 'Overdue'.
USE lab_lending;

ALTER TABLE notifications
    MODIFY sent_by INT NULL,                          -- NULL = sent automatically by the system
    ADD reminder_type ENUM('Overdue', 'DueSoon') NOT NULL DEFAULT 'Overdue' AFTER sent_by,
    ADD due_date DATE NULL AFTER reminder_type;       -- the due date this email was about
