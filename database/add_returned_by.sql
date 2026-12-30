-- Migration: record which staff member received each return (audit, like issued_by and renewed_by).
-- Run once on an existing lab_lending database (back it up first with Export).
-- Loans returned before this change keep returned_by = NULL (shown as "Not recorded").
USE lab_lending;

ALTER TABLE loans
    ADD COLUMN returned_by INT NULL AFTER return_condition,
    ADD CONSTRAINT fk_loans_returned_by FOREIGN KEY (returned_by) REFERENCES users (user_id);
