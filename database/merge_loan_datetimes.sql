-- Migration: issue_date and return_date become DATETIME (date + time in ONE column each).
-- Run once on an existing lab_lending database (new installs get this from schema.sql).
-- Loans created before this keep their date with the time 00:00:00, which the pages show as the date only.
USE lab_lending;

ALTER TABLE loans
    DROP CONSTRAINT chk_loans_due_date,
    DROP CONSTRAINT chk_loans_return_date;

ALTER TABLE loans
    MODIFY issue_date  DATETIME NOT NULL,
    MODIFY return_date DATETIME NULL;

-- Copy the times recorded by the earlier issued_at / returned_at columns (if that migration was run)
UPDATE loans SET issue_date  = issued_at WHERE issued_at IS NOT NULL;
UPDATE loans SET return_date = CONCAT(DATE(return_date), ' ', TIME(returned_at)) WHERE returned_at IS NOT NULL;

ALTER TABLE loans
    DROP COLUMN issued_at,
    DROP COLUMN returned_at,
    ADD CONSTRAINT chk_loans_due_date    CHECK (due_date >= DATE(issue_date)),
    ADD CONSTRAINT chk_loans_return_date CHECK (return_date IS NULL OR DATE(return_date) >= DATE(issue_date));
