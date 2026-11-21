-- Migration: renewals.renewal_date becomes DATETIME (date and time of the renewal).
-- Run once on an existing lab_lending database (new installs get this from schema.sql).
-- Earlier renewals keep their date with the time 00:00:00, which the pages show as the date only.
USE lab_lending;

ALTER TABLE renewals MODIFY renewal_date DATETIME NOT NULL;
