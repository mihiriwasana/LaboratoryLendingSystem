-- Migration: return receipt and renewal confirmation emails are logged in notifications too.
-- Run once on an existing lab_lending database (back it up first with Export).
-- Existing rows are not changed.
USE lab_lending;

ALTER TABLE notifications
    MODIFY reminder_type ENUM('Overdue', 'DueSoon', 'Return', 'Renewal') NOT NULL DEFAULT 'Overdue';
