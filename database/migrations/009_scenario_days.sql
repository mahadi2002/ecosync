-- SCRUM-82: adds the UIU exam-week and holiday scenario days to an existing database.
-- Safe to run twice and keeps all data. A fresh schema.sql + seed.sql import already has them.
-- Needs 003 (the scenarios table). The clock stays on the scenario it was on.

SET NAMES utf8mb4;

INSERT IGNORE INTO scenarios (name, csv_path) VALUES
('UIU exam week', 'uiu-exam-week.csv'),
('UIU holiday',   'uiu-holiday.csv');
