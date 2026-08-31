CREATE DATABASE IF NOT EXISTS tgme_timekeeping;
USE tgme_timekeeping;

-- Admin / staff users who can log in to the system
CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) UNIQUE NOT NULL,
  password VARCHAR(255) NOT NULL,
  recovery_pin VARCHAR(20) DEFAULT '123456',
  full_name VARCHAR(100) NOT NULL,
  role VARCHAR(50) DEFAULT 'TGME Admin - Full Access',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Company / schedule settings 
CREATE TABLE IF NOT EXISTS settings (
  id INT PRIMARY KEY DEFAULT 1,
  company_name VARCHAR(150) DEFAULT 'TGME Construction and Supply',
  branch_location VARCHAR(150) DEFAULT '',
  work_start_time TIME DEFAULT '08:00:00',
  work_end_time TIME DEFAULT '17:00:00',
  grace_minutes INT DEFAULT 10,
  break_minutes INT DEFAULT 60,
  work_days VARCHAR(50) DEFAULT 'Monday to Saturday',
  late_deduction_per_minute DECIMAL(6,2) DEFAULT 0,
  kiosk_token VARCHAR(64) DEFAULT NULL
);
INSERT IGNORE INTO settings (id) VALUES (1);

-- Employees
CREATE TABLE IF NOT EXISTS employees (
  id INT AUTO_INCREMENT PRIMARY KEY,
  emp_no VARCHAR(10) UNIQUE NOT NULL,
  last_name VARCHAR(50) NOT NULL,
  first_name VARCHAR(50) NOT NULL,
  department VARCHAR(50),
  position VARCHAR(50),
  contact VARCHAR(20),
  daily_rate DECIMAL(10,2) DEFAULT 610.00,
  status ENUM('Active','Inactive') DEFAULT 'Active',
  qr_token VARCHAR(64) UNIQUE NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Attendance 
CREATE TABLE IF NOT EXISTS attendance (
  id INT AUTO_INCREMENT PRIMARY KEY,
  emp_id INT NOT NULL,
  att_date DATE NOT NULL,
  time_in TIME NULL,
  time_out TIME NULL,
  hours_worked DECIMAL(5,2) DEFAULT 0,
  status ENUM('Present','Late','Absent','On Leave','Half Day') DEFAULT 'Present',
  late_minutes INT DEFAULT 0,
  FOREIGN KEY (emp_id) REFERENCES employees(id) ON DELETE CASCADE,
  UNIQUE KEY uniq_emp_date (emp_id, att_date)
);

-- For payroll to runs the Salary Computation history
CREATE TABLE IF NOT EXISTS payroll (
  id INT AUTO_INCREMENT PRIMARY KEY,
  emp_id INT NOT NULL,
  period_start DATE NOT NULL,
  period_end DATE NOT NULL,
  days_present INT DEFAULT 0,
  days_late INT DEFAULT 0,
  days_absent INT DEFAULT 0,
  total_hours DECIMAL(7,2) DEFAULT 0,
  daily_rate DECIMAL(10,2) DEFAULT 0,
  gross_pay DECIMAL(10,2) DEFAULT 0,
  late_deduction DECIMAL(10,2) DEFAULT 0,
  sss_deduction DECIMAL(10,2) DEFAULT 0,
  philhealth_deduction DECIMAL(10,2) DEFAULT 0,
  pagibig_deduction DECIMAL(10,2) DEFAULT 0,
  other_deduction DECIMAL(10,2) DEFAULT 0,
  adjustment DECIMAL(10,2) DEFAULT 0,
  adjustment_note VARCHAR(255) DEFAULT NULL,
  net_pay DECIMAL(10,2) DEFAULT 0,
  generated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (emp_id) REFERENCES employees(id) ON DELETE CASCADE,
  UNIQUE KEY uniq_emp_period (emp_id, period_start, period_end)
);
