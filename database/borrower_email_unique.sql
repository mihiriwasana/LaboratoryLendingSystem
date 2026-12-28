-- ============================================================================
-- ONE LOGIN PAGE FOR EVERYONE (email + password)
-- Staff accounts stay in `users` (Administrator, LaboratoryStaff).
-- Students log in with the email and password in their `borrowers` row (role Student).
-- The login page checks users first, then borrowers, so an email must point to one person:
--   * unique inside each table (this script adds it for borrowers; users already has it)
--   * not used in both tables (checked by the application when saving)
--
-- Run once on the existing database (phpMyAdmin > lab_lending > SQL, or the mysql command line).
-- If it fails with "Duplicate entry", two borrowers share an email: change one in Manage Borrowers, then run it again.
-- ============================================================================
USE lab_lending;

ALTER TABLE borrowers
    ADD CONSTRAINT uq_borrowers_email UNIQUE (email);
