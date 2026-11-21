-- Migration: group the loans created by one Issue Equipment action ("Issue-004").
-- One issue can contain several items; each item is still its own loan, and all of them share one batch.
-- Run once on an existing lab_lending database (new installs get this from schema.sql).
-- Loans issued before this change keep batch_id = NULL (they were issued one at a time).
USE lab_lending;

CREATE TABLE issue_batches (
    batch_id    INT AUTO_INCREMENT PRIMARY KEY,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE = InnoDB;

ALTER TABLE loans
    ADD COLUMN batch_id INT NULL AFTER loan_code,
    ADD CONSTRAINT fk_loans_batch FOREIGN KEY (batch_id) REFERENCES issue_batches (batch_id),
    ADD INDEX idx_loans_batch (batch_id);
