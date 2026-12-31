-- Migration: record when each equipment item was registered (borrowers already have registered_at).
-- Run once on an existing lab_lending database (back it up first with Export).
-- Two steps on purpose: items registered before this change keep registered_at = NULL (their real date is not known,
-- so the Edit pop-up shows only the name), and every item registered from now on gets the date and time automatically.
USE lab_lending;

ALTER TABLE equipment
    ADD COLUMN registered_at DATETIME NULL AFTER default_loan_days;

ALTER TABLE equipment
    MODIFY COLUMN registered_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP;
