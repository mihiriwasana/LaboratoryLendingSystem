-- University Laboratory Equipment Lending Management System
-- Relational schema (MySQL 8 / MariaDB 10.4+ as shipped with XAMPP)

CREATE DATABASE IF NOT EXISTS lab_lending
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE lab_lending;

CREATE TABLE users (
    user_id        INT AUTO_INCREMENT PRIMARY KEY,
    full_name      VARCHAR(100) NOT NULL,
    email          VARCHAR(150) NOT NULL UNIQUE,
    password_hash  VARCHAR(255) NOT NULL,
    role           ENUM('Administrator', 'LaboratoryStaff') NOT NULL,
    is_active      BOOLEAN NOT NULL DEFAULT TRUE,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE = InnoDB;

CREATE TABLE borrowers (
    borrower_id       INT AUTO_INCREMENT PRIMARY KEY,
    student_staff_id  VARCHAR(20) NOT NULL UNIQUE,
    full_name         VARCHAR(100) NOT NULL,
    email             VARCHAR(150) NOT NULL UNIQUE,   -- students log in with it (never the same as a staff email in users)
    contact_number    VARCHAR(20) NOT NULL,
    password_hash     VARCHAR(255) NULL,              -- student login password (NULL = no online account yet)
    is_active         BOOLEAN NOT NULL DEFAULT TRUE,  -- Inactive = no new loans, reservations or login (current loans stay)
    registered_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_by        INT NULL,                       -- staff member who registered the borrower
    updated_by        INT NULL,                       -- staff member who last edited the borrower (NULL = never edited)
    updated_at        DATETIME NULL,                  -- when that last edit was made
    CONSTRAINT fk_borrowers_created_by FOREIGN KEY (created_by) REFERENCES users (user_id) ON DELETE SET NULL,
    CONSTRAINT fk_borrowers_updated_by FOREIGN KEY (updated_by) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE = InnoDB;

CREATE TABLE equipment (
    equipment_id         INT AUTO_INCREMENT PRIMARY KEY,
    equipment_code       VARCHAR(30) NOT NULL UNIQUE,
    name                 VARCHAR(100) NOT NULL,
    category             VARCHAR(50) NOT NULL,
    quantity             INT NOT NULL DEFAULT 1,      -- how many identical units of this item the lab has
    damaged_qty          INT NOT NULL DEFAULT 0,      -- how many of those units are damaged (cannot be lent)
    condition_status     ENUM('Good', 'Fair') NOT NULL DEFAULT 'Good',   -- general condition of the usable units
    -- Availability is not stored: available = quantity - damaged_qty - units on loan - units reserved (see Equipment model)
    default_loan_days    INT NOT NULL,
    registered_at        DATETIME NULL DEFAULT CURRENT_TIMESTAMP,   -- when it was registered (NULL = registered before this was recorded)
    created_by           INT NULL,                    -- staff member who registered the equipment
    updated_by           INT NULL,                    -- staff member who last edited it or marked a unit repaired (NULL = never)
    updated_at           DATETIME NULL,               -- when that last change was made
    CONSTRAINT chk_equipment_loan_days CHECK (default_loan_days > 0),
    CONSTRAINT chk_equipment_quantity  CHECK (quantity >= 1),
    CONSTRAINT chk_equipment_damaged   CHECK (damaged_qty BETWEEN 0 AND quantity),
    CONSTRAINT fk_equipment_created_by FOREIGN KEY (created_by) REFERENCES users (user_id) ON DELETE SET NULL,
    CONSTRAINT fk_equipment_updated_by FOREIGN KEY (updated_by) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE = InnoDB;

-- One Issue Equipment action = one batch; each item in it is its own loan (loans issued before batches existed have batch_id NULL)
CREATE TABLE issue_batches (
    batch_id    INT AUTO_INCREMENT PRIMARY KEY,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE = InnoDB;

CREATE TABLE loans (
    loan_id           INT AUTO_INCREMENT PRIMARY KEY,
    loan_code         VARCHAR(12) NULL,        -- reference shown to people, e.g. Loan-007 (set by the app when the loan is issued)
    batch_id          INT NULL,                -- the issue this loan was created in (items issued together share one batch)
    borrower_id       INT NOT NULL,
    equipment_id      INT NOT NULL,
    issued_by         INT NOT NULL,
    issue_date        DATETIME NOT NULL,       -- date and time the equipment was issued
    due_date          DATE NOT NULL,
    return_date       DATETIME NULL,           -- date and time of the return
    return_condition  ENUM('Good', 'Fair', 'Damaged') NULL,
    returned_by       INT NULL,                -- staff member who received the return (NULL while on loan)
    renewal_count     TINYINT NOT NULL DEFAULT 0,
    status            ENUM('Active', 'Overdue', 'Returned') NOT NULL DEFAULT 'Active',
    CONSTRAINT fk_loans_borrower  FOREIGN KEY (borrower_id)  REFERENCES borrowers (borrower_id),
    CONSTRAINT fk_loans_equipment FOREIGN KEY (equipment_id) REFERENCES equipment (equipment_id),
    CONSTRAINT fk_loans_issued_by FOREIGN KEY (issued_by)    REFERENCES users (user_id),
    CONSTRAINT fk_loans_returned_by FOREIGN KEY (returned_by) REFERENCES users (user_id),
    CONSTRAINT fk_loans_batch     FOREIGN KEY (batch_id)     REFERENCES issue_batches (batch_id),
    CONSTRAINT chk_loans_due_date      CHECK (due_date >= DATE(issue_date)),
    CONSTRAINT chk_loans_return_date   CHECK (return_date IS NULL OR DATE(return_date) >= DATE(issue_date)),
    CONSTRAINT chk_loans_renewal_count CHECK (renewal_count BETWEEN 0 AND 2),
    UNIQUE KEY uq_loans_loan_code (loan_code),
    INDEX idx_loans_status_due (status, due_date),
    INDEX idx_loans_equipment_status (equipment_id, status),
    INDEX idx_loans_batch (batch_id)
) ENGINE = InnoDB;

CREATE TABLE renewals (
    renewal_id         INT AUTO_INCREMENT PRIMARY KEY,
    loan_id            INT NOT NULL,
    previous_due_date  DATE NOT NULL,
    revised_due_date   DATE NOT NULL,
    renewal_date       DATETIME NOT NULL,
    renewed_by         INT NOT NULL,
    CONSTRAINT fk_renewals_loan       FOREIGN KEY (loan_id)    REFERENCES loans (loan_id),
    CONSTRAINT fk_renewals_renewed_by FOREIGN KEY (renewed_by) REFERENCES users (user_id),
    CONSTRAINT chk_renewals_dates CHECK (revised_due_date > previous_due_date)
) ENGINE = InnoDB;

CREATE TABLE notifications (
    notification_id  INT AUTO_INCREMENT PRIMARY KEY,
    loan_id          INT NOT NULL,
    sent_by          INT NULL,                        -- NULL = sent automatically by the system
    reminder_type    ENUM('Overdue', 'DueSoon', 'Return', 'Renewal') NOT NULL DEFAULT 'Overdue',
    due_date         DATE NULL,                       -- the due date this email was about
    recipient_email  VARCHAR(150) NOT NULL,
    sent_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    delivery_status  ENUM('Sent', 'Failed') NOT NULL,
    CONSTRAINT fk_notifications_loan    FOREIGN KEY (loan_id) REFERENCES loans (loan_id),
    CONSTRAINT fk_notifications_sent_by FOREIGN KEY (sent_by) REFERENCES users (user_id),
    INDEX idx_notifications_loan_status_sent (loan_id, delivery_status, sent_at)
) ENGINE = InnoDB;

-- Student reservations: an item reserved online stays Reserved until staff issue it, or until collect_by passes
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

-- The first Administrator account is created by a one-time PHP setup script,
-- because the password must be hashed with password_hash() before it is stored.
-- Run:  C:\xampp\php\php.exe database\setup_admin.php "Full Name" admin@university.lk "Password"
