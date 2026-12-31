-- Migration: record which staff member last edited a borrower or an equipment item, and when (audit, like created_by).
-- Run once on an existing lab_lending database (back it up first with Export).
-- Rows never edited after this change keep updated_by / updated_at = NULL (shown as "No edits recorded").
-- Only Edit and Mark repaired set these columns; issue, return, reservations and password changes do not.
USE lab_lending;

ALTER TABLE borrowers
    ADD COLUMN updated_by INT NULL AFTER created_by,
    ADD COLUMN updated_at DATETIME NULL AFTER updated_by,
    ADD CONSTRAINT fk_borrowers_updated_by FOREIGN KEY (updated_by) REFERENCES users (user_id) ON DELETE SET NULL;

ALTER TABLE equipment
    ADD COLUMN updated_by INT NULL AFTER created_by,
    ADD COLUMN updated_at DATETIME NULL AFTER updated_by,
    ADD CONSTRAINT fk_equipment_updated_by FOREIGN KEY (updated_by) REFERENCES users (user_id) ON DELETE SET NULL;
