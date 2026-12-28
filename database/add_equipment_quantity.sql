-- ============================================================================
-- EQUIPMENT QUANTITY (step 1 of the quantity change)
-- One equipment record can now stand for several identical units,
-- e.g. EQ-007 Bikers, quantity 5. Each borrowed unit is still its own loan.
--
-- This step only ADDS the column. Every existing item gets quantity 1,
-- so the system keeps working exactly as before until the code is updated.
--
-- Run once on the existing database (phpMyAdmin > lab_lending > SQL).
-- Export a backup first.
-- ============================================================================
USE lab_lending;

ALTER TABLE equipment
    ADD COLUMN quantity INT NOT NULL DEFAULT 1 AFTER category,      -- how many units of this item the lab has
    ADD CONSTRAINT chk_equipment_quantity CHECK (quantity >= 1);
