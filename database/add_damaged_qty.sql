-- ============================================================================
-- EQUIPMENT QUANTITY - step 2: damaged count, and availability worked out by the system
--
-- After this script an equipment record keeps COUNTS instead of one status:
--   quantity     = units the lab owns            (added in add_equipment_quantity.sql)
--   damaged_qty  = units that are damaged        (added here)
-- The system works out the rest from the loans and reservations tables:
--   on loan   = Active / Overdue loans of the item (one loan row per unit)
--   reserved  = Reserved reservations of the item  (one reservation row per unit)
--   available = quantity - damaged_qty - on loan - reserved
-- so availability_status is no longer needed and is removed.
--
-- Run ONCE, after add_equipment_quantity.sql, together with the updated code
-- (phpMyAdmin > lab_lending > SQL). Export a backup first.
-- ============================================================================
USE lab_lending;

-- 1. New column: how many units are damaged
ALTER TABLE equipment
    ADD COLUMN damaged_qty INT NOT NULL DEFAULT 0 AFTER quantity;

-- 2. Items marked Damaged so far: all their units count as damaged; condition now describes the usable units
UPDATE equipment SET damaged_qty = quantity, condition_status = 'Good' WHERE condition_status = 'Damaged';

-- 3. Condition is now only Good or Fair (damage is counted in damaged_qty)
ALTER TABLE equipment
    MODIFY condition_status ENUM('Good', 'Fair') NOT NULL DEFAULT 'Good',
    ADD CONSTRAINT chk_equipment_damaged CHECK (damaged_qty BETWEEN 0 AND quantity);

-- 4. Availability is worked out from loans and reservations, so the stored status is removed
ALTER TABLE equipment
    DROP COLUMN availability_status;
