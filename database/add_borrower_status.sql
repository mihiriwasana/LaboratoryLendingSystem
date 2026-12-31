-- Migration: borrower Active / Inactive status (e.g. a student who has left the university).
-- Run once on an existing lab_lending database (back it up first with Export).
-- Every existing borrower becomes Active (DEFAULT 1), so nothing changes until staff deactivate someone.
-- Inactive borrowers: no new loans, no reservations, no login. Their current loans stay and must still be returned.
USE lab_lending;

ALTER TABLE borrowers
    ADD COLUMN is_active BOOLEAN NOT NULL DEFAULT TRUE AFTER password_hash;
