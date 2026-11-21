-- Migration: record which staff member registered each borrower and each equipment item.
-- Run once on an existing lab_lending database (new installs get these columns from schema.sql).
-- Old rows keep NULL (shown as "Not recorded"). If the staff account is ever deleted, the value becomes NULL.
USE lab_lending;

ALTER TABLE borrowers
    ADD COLUMN created_by INT NULL,
    ADD CONSTRAINT fk_borrowers_created_by FOREIGN KEY (created_by) REFERENCES users (user_id) ON DELETE SET NULL;

ALTER TABLE equipment
    ADD COLUMN created_by INT NULL,
    ADD CONSTRAINT fk_equipment_created_by FOREIGN KEY (created_by) REFERENCES users (user_id) ON DELETE SET NULL;
