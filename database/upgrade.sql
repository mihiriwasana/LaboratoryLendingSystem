-- ============================================================================
-- University Laboratory Equipment Lending Management System
-- UPGRADE SCRIPT: brings an OLD lab_lending database up to the structure in schema.sql
--
-- New install?  Do NOT run this file. Import schema.sql only; it already has every change below.
-- Old database? 1. Export a backup first.
--               2. Run only the steps your database does not have yet, in this order
--                  (a database made from the very first schema needs all of them).
--               Each step can run only once: a repeated step stops with an error such as "Duplicate column name".
--
-- Future changes: update schema.sql AND add a new dated step at the bottom of this file.
-- ============================================================================
USE lab_lending;


-- ===== STEP 1 (2026-11-21): loan issue and return dates also store the time =====
-- Older loans keep their date with the time 00:00:00, which the pages show as the date only.
ALTER TABLE loans
    DROP CONSTRAINT chk_loans_due_date,
    DROP CONSTRAINT chk_loans_return_date;

ALTER TABLE loans
    MODIFY issue_date  DATETIME NOT NULL,
    MODIFY return_date DATETIME NULL;

ALTER TABLE loans
    ADD CONSTRAINT chk_loans_due_date    CHECK (due_date >= DATE(issue_date)),
    ADD CONSTRAINT chk_loans_return_date CHECK (return_date IS NULL OR DATE(return_date) >= DATE(issue_date));


-- ===== STEP 2 (2026-11-21): renewal date also stores the time =====
ALTER TABLE renewals MODIFY renewal_date DATETIME NOT NULL;


-- ===== STEP 3 (2026-11-21): loan reference, e.g. Loan-007 =====
-- The app fills it when a loan is issued; existing loans are filled in here.
ALTER TABLE loans
    ADD COLUMN loan_code VARCHAR(12) NULL AFTER loan_id,
    ADD UNIQUE KEY uq_loans_loan_code (loan_code);

UPDATE loans SET loan_code = CONCAT('Loan-', LPAD(loan_id, 3, '0'));


-- ===== STEP 4 (2026-11-21): staff member who registered each borrower and equipment item =====
-- Old rows keep NULL (shown as "Not recorded").
ALTER TABLE borrowers
    ADD COLUMN created_by INT NULL,
    ADD CONSTRAINT fk_borrowers_created_by FOREIGN KEY (created_by) REFERENCES users (user_id) ON DELETE SET NULL;

ALTER TABLE equipment
    ADD COLUMN created_by INT NULL,
    ADD CONSTRAINT fk_equipment_created_by FOREIGN KEY (created_by) REFERENCES users (user_id) ON DELETE SET NULL;


-- ===== STEP 5 (2026-11-21): group the loans created by one Issue Equipment action =====
-- Each item is still its own loan. Loans issued before this change keep batch_id = NULL.
CREATE TABLE issue_batches (
    batch_id    INT AUTO_INCREMENT PRIMARY KEY,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE = InnoDB;

ALTER TABLE loans
    ADD COLUMN batch_id INT NULL AFTER loan_code,
    ADD CONSTRAINT fk_loans_batch FOREIGN KEY (batch_id) REFERENCES issue_batches (batch_id),
    ADD INDEX idx_loans_batch (batch_id);


-- ===== STEP 6 (2026-12-17): due-soon reminders and automatic emails =====
-- Existing rows become type 'Overdue'.
ALTER TABLE notifications
    MODIFY sent_by INT NULL,                          -- NULL = sent automatically by the system
    ADD reminder_type ENUM('Overdue', 'DueSoon') NOT NULL DEFAULT 'Overdue' AFTER sent_by,
    ADD due_date DATE NULL AFTER reminder_type;       -- the due date this email was about


-- ===== STEP 7 (2026-12-28): student login =====
ALTER TABLE borrowers
    ADD password_hash VARCHAR(255) NULL AFTER contact_number;   -- NULL = has not set an online password yet


-- ===== STEP 8 (2026-12-28): one login page, so each borrower email must be unique =====
-- If this fails with "Duplicate entry", two borrowers share an email: change one in Manage Borrowers,
-- then continue from this step.
ALTER TABLE borrowers
    ADD CONSTRAINT uq_borrowers_email UNIQUE (email);


-- ===== STEP 9 (2026-12-28): student reservations =====
-- An item stays Reserved until staff issue it, or until collect_by passes.
ALTER TABLE equipment
    MODIFY availability_status ENUM('Available', 'OnLoan', 'Reserved') NOT NULL DEFAULT 'Available';

CREATE TABLE reservations (
    reservation_id  INT AUTO_INCREMENT PRIMARY KEY,
    borrower_id     INT NOT NULL,                       -- the student who reserved it
    equipment_id    INT NOT NULL,
    reserved_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    collect_by      DATETIME NOT NULL,                  -- end of the next working day, 5:00 PM
    status          ENUM('Reserved', 'Collected', 'Cancelled', 'Expired') NOT NULL DEFAULT 'Reserved',
    closed_at       DATETIME NULL,                      -- when it was collected, cancelled or expired
    loan_id         INT NULL,                           -- the loan created when staff issued it
    CONSTRAINT fk_reservations_borrower  FOREIGN KEY (borrower_id)  REFERENCES borrowers (borrower_id) ON DELETE CASCADE,
    CONSTRAINT fk_reservations_equipment FOREIGN KEY (equipment_id) REFERENCES equipment (equipment_id) ON DELETE CASCADE,
    CONSTRAINT fk_reservations_loan      FOREIGN KEY (loan_id)      REFERENCES loans (loan_id),
    CONSTRAINT chk_reservations_collect_by CHECK (collect_by > reserved_at),
    INDEX idx_reservations_status_collect (status, collect_by),
    INDEX idx_reservations_borrower_status (borrower_id, status),
    INDEX idx_reservations_equipment_status (equipment_id, status)
) ENGINE = InnoDB;


-- ===== STEP 10 (2026-12-28): equipment quantity =====
-- One equipment record can stand for several identical units. Every existing item gets quantity 1.
ALTER TABLE equipment
    ADD COLUMN quantity INT NOT NULL DEFAULT 1 AFTER category,
    ADD CONSTRAINT chk_equipment_quantity CHECK (quantity >= 1);


-- ===== STEP 11 (2026-12-28): damaged count; availability is worked out by the system =====
-- available = quantity - damaged_qty - units on loan - units reserved
ALTER TABLE equipment
    ADD COLUMN damaged_qty INT NOT NULL DEFAULT 0 AFTER quantity;

-- Items marked Damaged so far: all their units count as damaged; condition now describes the usable units
UPDATE equipment SET damaged_qty = quantity, condition_status = 'Good' WHERE condition_status = 'Damaged';

ALTER TABLE equipment
    MODIFY condition_status ENUM('Good', 'Fair') NOT NULL DEFAULT 'Good',
    ADD CONSTRAINT chk_equipment_damaged CHECK (damaged_qty BETWEEN 0 AND quantity);

ALTER TABLE equipment
    DROP COLUMN availability_status;


-- ===== STEP 12 (2026-12-30): log return receipt and renewal confirmation emails =====
ALTER TABLE notifications
    MODIFY reminder_type ENUM('Overdue', 'DueSoon', 'Return', 'Renewal') NOT NULL DEFAULT 'Overdue';


-- ===== STEP 13 (2026-12-31): staff member who received each return =====
-- Loans returned before this change keep NULL (shown as "Not recorded").
ALTER TABLE loans
    ADD COLUMN returned_by INT NULL AFTER return_condition,
    ADD CONSTRAINT fk_loans_returned_by FOREIGN KEY (returned_by) REFERENCES users (user_id);


-- ===== STEP 14 (2026-12-31): borrower Active / Inactive status =====
-- Every existing borrower becomes Active.
ALTER TABLE borrowers
    ADD COLUMN is_active BOOLEAN NOT NULL DEFAULT TRUE AFTER password_hash;


-- ===== STEP 15 (2026-12-31): when each equipment item was registered =====
-- Two statements on purpose: existing items keep NULL (their real date is not known),
-- and items registered from now on get the date and time automatically.
ALTER TABLE equipment
    ADD COLUMN registered_at DATETIME NULL AFTER default_loan_days;

ALTER TABLE equipment
    MODIFY COLUMN registered_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP;


-- ===== STEP 16 (2026-12-31): staff member who last edited a borrower or equipment item, and when =====
-- Rows not edited after this change keep NULL (shown as "No edits recorded").
ALTER TABLE borrowers
    ADD COLUMN updated_by INT NULL AFTER created_by,
    ADD COLUMN updated_at DATETIME NULL AFTER updated_by,
    ADD CONSTRAINT fk_borrowers_updated_by FOREIGN KEY (updated_by) REFERENCES users (user_id) ON DELETE SET NULL;

ALTER TABLE equipment
    ADD COLUMN updated_by INT NULL AFTER created_by,
    ADD COLUMN updated_at DATETIME NULL AFTER updated_by,
    ADD CONSTRAINT fk_equipment_updated_by FOREIGN KEY (updated_by) REFERENCES users (user_id) ON DELETE SET NULL;
