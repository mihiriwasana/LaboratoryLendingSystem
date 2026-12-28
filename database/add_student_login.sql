-- Migration: student login. Run once on an existing lab_lending database.
-- Existing borrowers are kept; their password stays NULL until they set one online.
USE lab_lending;

ALTER TABLE borrowers
    ADD password_hash VARCHAR(255) NULL AFTER contact_number;   -- NULL = has not set an online password yet
