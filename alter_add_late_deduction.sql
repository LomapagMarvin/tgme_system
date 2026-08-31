-- =========================================================
-- Run this ONCE in phpMyAdmin if columns are missing.
-- Fresh installs via install.php already have these.
-- Ignore any "Duplicate column name" errors.
-- =========================================================

ALTER TABLE attendance ADD COLUMN late_minutes INT DEFAULT 0 AFTER status;
ALTER TABLE settings ADD COLUMN late_deduction_per_minute DECIMAL(6,2) DEFAULT 0;
ALTER TABLE settings ADD COLUMN kiosk_token VARCHAR(64) DEFAULT NULL;
ALTER TABLE payroll ADD COLUMN late_deduction DECIMAL(10,2) DEFAULT 0 AFTER gross_pay;

-- Prevent duplicate payroll rows for same employee + period (ignore if already exists)
ALTER TABLE payroll ADD UNIQUE KEY uniq_emp_period (emp_id, period_start, period_end);

UPDATE attendance a
JOIN settings s ON s.id = 1
SET a.late_minutes = GREATEST(0, TIMESTAMPDIFF(MINUTE, s.work_start_time, a.time_in))
WHERE a.status = 'Late' AND a.time_in IS NOT NULL AND (a.late_minutes IS NULL OR a.late_minutes = 0);
