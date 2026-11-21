-- Migration: store the loan reference ("Loan-007") in the loans table.
-- The app fills it when a loan is issued (Loan::issue). Run once on an existing lab_lending database
-- (new installs get this column from schema.sql). Existing loans are filled in below.
USE lab_lending;

ALTER TABLE loans
    ADD COLUMN loan_code VARCHAR(12) NULL AFTER loan_id,
    ADD UNIQUE KEY uq_loans_loan_code (loan_code);

UPDATE loans SET loan_code = CONCAT('Loan-', LPAD(loan_id, 3, '0'));
