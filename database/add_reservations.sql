-- ============================================================================
-- STUDENT RESERVATIONS
-- A student reserves an available item online; it stays "Reserved" (not On Loan)
-- until staff issue it at the lab. If it is not collected by the end of the next
-- working day (5:00 PM), the reservation expires and the item is Available again.
--
-- Run once on the existing database (phpMyAdmin > lab_lending > SQL, or the mysql command line).
-- ============================================================================
USE lab_lending;

-- 1. Equipment can now also be Reserved
ALTER TABLE equipment
    MODIFY availability_status ENUM('Available', 'OnLoan', 'Reserved') NOT NULL DEFAULT 'Available';

-- 2. One row per reserved item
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
