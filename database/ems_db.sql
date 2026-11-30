-- =====================================================================
--  Employee Management System (EMS) v2 - MySQL Database
--  Department of Computer Science & Engineering, DYP ATU Talsande
--  Import this file in phpMyAdmin (XAMPP) or run:
--      mysql -u root -p < ems_db.sql
--  NOTE: this DROPS and recreates the ems_db database.
-- =====================================================================

DROP DATABASE IF EXISTS ems_db;
CREATE DATABASE ems_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ems_db;

-- 1. ADMIN (Admin Login Module) ---------------------------------------
CREATE TABLE admin (
    admin_id     INT AUTO_INCREMENT PRIMARY KEY,
    username     VARCHAR(50)  NOT NULL UNIQUE,
    password     VARCHAR(255) NOT NULL,                 -- bcrypt hash
    full_name    VARCHAR(100) NOT NULL,
    email        VARCHAR(100) NULL,
    role         ENUM('Admin','HR') NOT NULL DEFAULT 'Admin',
    last_login   DATETIME NULL,
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. DEPARTMENT --------------------------------------------------------
CREATE TABLE department (
    dept_id      INT AUTO_INCREMENT PRIMARY KEY,
    dept_name    VARCHAR(100) NOT NULL UNIQUE,
    description  VARCHAR(255),
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 3. EMPLOYEE (Registration / Management / Search / Self-service) -----
CREATE TABLE employee (
    emp_id        INT AUTO_INCREMENT PRIMARY KEY,
    emp_code      VARCHAR(20)  NOT NULL UNIQUE,
    first_name    VARCHAR(50)  NOT NULL,
    last_name     VARCHAR(50)  NOT NULL,
    gender        ENUM('Male','Female','Other') NOT NULL,
    dob           DATE,
    email         VARCHAR(100) NOT NULL UNIQUE,
    phone         VARCHAR(15)  NOT NULL,
    address       VARCHAR(255),
    dept_id       INT,
    designation   VARCHAR(100) NOT NULL,
    date_joined   DATE NOT NULL,
    basic_salary  DECIMAL(10,2) NOT NULL DEFAULT 0,
    photo         VARCHAR(255) NULL,                    -- file in uploads/employees/
    password      VARCHAR(255) NULL,                    -- employee portal login (bcrypt)
    qr_token      CHAR(16) NOT NULL,                    -- secret printed in ID-card QR code
    last_login    DATETIME NULL,
    status        ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_emp_dept FOREIGN KEY (dept_id)
        REFERENCES department(dept_id) ON DELETE SET NULL ON UPDATE CASCADE,
    INDEX idx_emp_name (first_name, last_name)
) ENGINE=InnoDB;

-- 4. ATTENDANCE --------------------------------------------------------
CREATE TABLE attendance (
    att_id      INT AUTO_INCREMENT PRIMARY KEY,
    emp_id      INT  NOT NULL,
    att_date    DATE NOT NULL,
    status      ENUM('Present','Absent','Half Day','Leave') NOT NULL,
    check_in    TIME NULL,
    check_out   TIME NULL,
    method      ENUM('Manual','QR','Face') NOT NULL DEFAULT 'Manual',
    remarks     VARCHAR(255),
    CONSTRAINT fk_att_emp FOREIGN KEY (emp_id) REFERENCES employee(emp_id) ON DELETE CASCADE,
    UNIQUE KEY uq_emp_date (emp_id, att_date)
) ENGINE=InnoDB;

-- 5. SALARY (with automatic loss-of-pay from attendance) ---------------
CREATE TABLE salary (
    salary_id      INT AUTO_INCREMENT PRIMARY KEY,
    emp_id         INT NOT NULL,
    salary_month   CHAR(7) NOT NULL,                    -- YYYY-MM
    basic          DECIMAL(10,2) NOT NULL,
    allowances     DECIMAL(10,2) NOT NULL DEFAULT 0,
    deductions     DECIMAL(10,2) NOT NULL DEFAULT 0,    -- PF / tax / other
    working_days   TINYINT NOT NULL DEFAULT 0,
    lop_days       DECIMAL(4,1) NOT NULL DEFAULT 0,     -- loss-of-pay days
    lop_amount     DECIMAL(10,2) NOT NULL DEFAULT 0,
    net_salary     DECIMAL(10,2) AS (basic + allowances - deductions - lop_amount) STORED,
    payment_date   DATE NULL,
    payment_status ENUM('Pending','Paid') NOT NULL DEFAULT 'Pending',
    CONSTRAINT fk_sal_emp FOREIGN KEY (emp_id) REFERENCES employee(emp_id) ON DELETE CASCADE,
    UNIQUE KEY uq_emp_month (emp_id, salary_month)
) ENGINE=InnoDB;

-- 6. LEAVE REQUEST -----------------------------------------------------
CREATE TABLE leave_request (
    leave_id     INT AUTO_INCREMENT PRIMARY KEY,
    emp_id       INT NOT NULL,
    leave_type   ENUM('Casual','Sick','Earned','Unpaid') NOT NULL,
    from_date    DATE NOT NULL,
    to_date      DATE NOT NULL,
    reason       VARCHAR(255),
    status       ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending',
    applied_by   ENUM('Admin','Employee') NOT NULL DEFAULT 'Admin',
    applied_on   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_leave_emp FOREIGN KEY (emp_id) REFERENCES employee(emp_id) ON DELETE CASCADE,
    CONSTRAINT chk_leave_dates CHECK (to_date >= from_date)
) ENGINE=InnoDB;

-- 7. PERFORMANCE -------------------------------------------------------
CREATE TABLE performance (
    perf_id       INT AUTO_INCREMENT PRIMARY KEY,
    emp_id        INT NOT NULL,
    review_period VARCHAR(20) NOT NULL,
    rating        TINYINT NOT NULL,
    comments      VARCHAR(255),
    reviewed_on   DATE NOT NULL,
    CONSTRAINT fk_perf_emp FOREIGN KEY (emp_id) REFERENCES employee(emp_id) ON DELETE CASCADE,
    CONSTRAINT chk_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB;

-- 8. HOLIDAY (calendar + working-day calculation) ----------------------
CREATE TABLE holiday (
    holiday_id   INT AUTO_INCREMENT PRIMARY KEY,
    holiday_date DATE NOT NULL UNIQUE,
    name         VARCHAR(100) NOT NULL
) ENGINE=InnoDB;

-- 9. NOTIFICATION (bell icon; emp_id NULL = for admins) ----------------
CREATE TABLE notification (
    notif_id    INT AUTO_INCREMENT PRIMARY KEY,
    emp_id      INT NULL,
    message     VARCHAR(255) NOT NULL,
    link        VARCHAR(255) NULL,
    is_read     TINYINT(1) NOT NULL DEFAULT 0,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notif_emp FOREIGN KEY (emp_id) REFERENCES employee(emp_id) ON DELETE CASCADE,
    INDEX idx_notif (emp_id, is_read)
) ENGINE=InnoDB;

-- 10. ACTIVITY LOG (audit trail) ---------------------------------------
CREATE TABLE activity_log (
    log_id      INT AUTO_INCREMENT PRIMARY KEY,
    user_type   ENUM('Admin','Employee','System','Public') NOT NULL,
    user_name   VARCHAR(100) NOT NULL,
    action      VARCHAR(50)  NOT NULL,
    details     VARCHAR(255),
    ip_address  VARCHAR(45),
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_log_date (created_at)
) ENGINE=InnoDB;

-- 11. RECRUITMENT ------------------------------------------------------
CREATE TABLE job_opening (
    job_id       INT AUTO_INCREMENT PRIMARY KEY,
    title        VARCHAR(100) NOT NULL,
    dept_id      INT NULL,
    location     VARCHAR(100) NOT NULL DEFAULT 'Kolhapur',
    job_type     ENUM('Full-time','Part-time','Internship') NOT NULL DEFAULT 'Full-time',
    vacancies    TINYINT NOT NULL DEFAULT 1,
    description  TEXT,
    status       ENUM('Open','Closed') NOT NULL DEFAULT 'Open',
    created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_job_dept FOREIGN KEY (dept_id) REFERENCES department(dept_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE applicant (
    app_id         INT AUTO_INCREMENT PRIMARY KEY,
    job_id         INT NOT NULL,
    full_name      VARCHAR(100) NOT NULL,
    email          VARCHAR(100) NOT NULL,
    phone          VARCHAR(15)  NOT NULL,
    resume         VARCHAR(255) NULL,                   -- file in uploads/resumes/
    cover_note     VARCHAR(500),
    status         ENUM('Applied','Shortlisted','Interview','Selected','Rejected','Hired') NOT NULL DEFAULT 'Applied',
    interview_date DATETIME NULL,
    applied_on     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_app_job FOREIGN KEY (job_id) REFERENCES job_opening(job_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- VIEW used by reports -------------------------------------------------
CREATE VIEW v_employee_details AS
SELECT e.emp_id, e.emp_code, CONCAT(e.first_name,' ',e.last_name) AS full_name,
       e.gender, e.email, e.phone, e.designation, e.date_joined,
       e.basic_salary, e.status, d.dept_name
FROM employee e LEFT JOIN department d ON d.dept_id = e.dept_id;

-- =====================================================================
--  SAMPLE DATA
-- =====================================================================
-- Admin login    ->  admin / admin123
-- Employee login ->  EMP001 (or email) / emp123   (same for all sample employees)
INSERT INTO admin (username, password, full_name, email, role) VALUES
('admin', '$2y$10$Ykd/Nymq.2YH/UwpiSGpT.Z9i8c154AdqwwW1IP27AohIiwM4KL26', 'System Administrator', 'admin@ems.com', 'Admin');

INSERT INTO department (dept_name, description) VALUES
('Human Resources', 'Recruitment, payroll and employee relations'),
('Information Technology', 'Software development and IT support'),
('Finance', 'Accounts and financial planning'),
('Marketing', 'Branding, promotion and sales support'),
('Operations', 'Day-to-day business operations');

SET @emp_pw = '$2y$10$3URbGZ1ib/2i15l7mPcF5eo1kOVxBsf/LFej7XS2G.zomdWFg5wLC';
INSERT INTO employee (emp_code, first_name, last_name, gender, dob, email, phone, address, dept_id, designation, date_joined, basic_salary, password, qr_token) VALUES
('EMP001','Rahul','Deshmukh','Male','1990-04-12','rahul.d@ems.com','9876543210','Kolhapur, Maharashtra',2,'Software Engineer','2022-06-01',45000,@emp_pw,'a1b2c3d4e5f60001'),
('EMP002','Priya','Kulkarni','Female','1993-08-25','priya.k@ems.com','9823456710','Sangli, Maharashtra',1,'HR Executive','2021-03-15',38000,@emp_pw,'a1b2c3d4e5f60002'),
('EMP003','Amit','Jadhav','Male','1988-11-02','amit.j@ems.com','9765432109','Pune, Maharashtra',3,'Accountant','2020-01-10',42000,@emp_pw,'a1b2c3d4e5f60003'),
('EMP004','Sneha','Shinde','Female','1995-12-17','sneha.s@ems.com','9812345678','Satara, Maharashtra',4,'Marketing Analyst','2023-07-20',36000,@emp_pw,'a1b2c3d4e5f60004'),
('EMP005','Rohan','Mane','Male','1992-09-30','rohan.m@ems.com','9898989898','Kolhapur, Maharashtra',2,'Web Developer','2023-01-05',40000,@emp_pw,'a1b2c3d4e5f60005'),
('EMP006','Pooja','Chavan','Female','1994-12-08','pooja.c@ems.com','9870011223','Ichalkaranji, Maharashtra',5,'Operations Manager','2019-09-12',55000,@emp_pw,'a1b2c3d4e5f60006'),
('EMP007','Kiran','Pawar','Male','1991-05-21','kiran.p@ems.com','9001122334','Miraj, Maharashtra',2,'Team Lead','2018-11-01',65000,@emp_pw,'a1b2c3d4e5f60007'),
('EMP008','Neha','Patil','Female','1996-07-14','neha.p@ems.com','9112233445','Talsande, Maharashtra',1,'Recruiter','2024-02-01',32000,@emp_pw,'a1b2c3d4e5f60008');

INSERT INTO attendance (emp_id, att_date, status, check_in, check_out) VALUES
(1,'2026-11-24','Present','09:05','18:00'),(2,'2026-11-24','Present','09:10','18:05'),
(3,'2026-11-24','Absent',NULL,NULL),      (4,'2026-11-24','Present','09:00','17:55'),
(5,'2026-11-24','Half Day','09:15','13:30'),(6,'2026-11-24','Present','08:55','18:10'),
(7,'2026-11-24','Present','09:02','18:30'),(8,'2026-11-24','Leave',NULL,NULL),
(1,'2026-11-25','Present','09:00','18:00'),(2,'2026-11-25','Absent',NULL,NULL),
(3,'2026-11-25','Present','09:20','18:00'),(4,'2026-11-25','Present','09:05','18:00'),
(5,'2026-11-25','Present','09:00','18:00'),(6,'2026-11-25','Present','09:00','18:00'),
(7,'2026-11-25','Present','09:00','18:00'),(8,'2026-11-25','Leave',NULL,NULL),
(1,'2026-11-26','Present','09:01','18:00'),(2,'2026-11-26','Present','09:12','18:00'),
(3,'2026-11-26','Present','09:00','18:00'),(4,'2026-11-26','Absent',NULL,NULL),
(5,'2026-11-26','Present','09:00','18:00'),(6,'2026-11-26','Present','09:00','18:00'),
(7,'2026-11-26','Half Day','09:00','13:00'),(8,'2026-11-26','Leave',NULL,NULL),
(1,'2026-11-27','Present','09:03','18:00'),(2,'2026-11-27','Present','09:00','18:00'),
(3,'2026-11-27','Present','09:10','18:00'),(4,'2026-11-27','Present','09:00','18:00'),
(5,'2026-11-27','Absent',NULL,NULL),      (6,'2026-11-27','Present','09:00','18:00'),
(7,'2026-11-27','Present','09:00','18:00'),(8,'2026-11-27','Present','09:30','18:00');

INSERT INTO salary (emp_id, salary_month, basic, allowances, deductions, working_days, lop_days, lop_amount, payment_date, payment_status) VALUES
(1,'2026-09',45000,4500,2250,26,0,0,'2026-09-30','Paid'),
(2,'2026-09',38000,3800,1900,26,1,1461.54,'2026-09-30','Paid'),
(3,'2026-09',42000,4200,2100,26,0,0,'2026-09-30','Paid'),
(4,'2026-09',36000,3600,1800,26,0,0,'2026-09-30','Paid'),
(5,'2026-09',40000,4000,2000,26,0,0,'2026-09-30','Paid'),
(6,'2026-09',55000,5500,2750,26,0,0,'2026-09-30','Paid'),
(7,'2026-09',65000,6500,3250,26,0,0,'2026-09-30','Paid'),
(8,'2026-09',32000,3200,1600,26,0,0,'2026-09-30','Paid'),
(1,'2026-10',45000,4500,2250,25,0,0,'2026-10-31','Paid'),
(2,'2026-10',38000,3800,1900,25,0,0,'2026-10-31','Paid'),
(3,'2026-10',42000,4200,2100,25,2,3360.00,'2026-10-31','Paid'),
(4,'2026-10',36000,3600,1800,25,0,0,'2026-10-31','Paid'),
(5,'2026-10',40000,4000,2000,25,0.5,800.00,'2026-10-31','Paid'),
(6,'2026-10',55000,5500,2750,25,0,0,'2026-10-31','Paid'),
(7,'2026-10',65000,6500,3250,25,0,0,'2026-10-31','Paid'),
(8,'2026-10',32000,3200,1600,25,0,0,'2026-10-31','Paid');

INSERT INTO leave_request (emp_id, leave_type, from_date, to_date, reason, status, applied_by) VALUES
(8,'Sick','2026-11-24','2026-11-26','Fever','Approved','Employee'),
(3,'Casual','2026-12-02','2026-12-03','Family function','Pending','Employee'),
(5,'Earned','2026-12-15','2026-12-20','Vacation','Pending','Employee'),
(2,'Casual','2026-11-10','2026-11-10','Personal work','Rejected','Admin'),
(1,'Casual','2026-10-06','2026-10-07','Travel','Approved','Employee');

INSERT INTO performance (emp_id, review_period, rating, comments, reviewed_on) VALUES
(1,'2026-Q3',4,'Consistent delivery on sprint goals','2026-10-05'),
(7,'2026-Q3',5,'Excellent leadership','2026-10-05'),
(4,'2026-Q3',3,'Good, needs to improve reporting','2026-10-06'),
(6,'2026-Q3',4,'Streamlined operations workflow','2026-10-06');

INSERT INTO holiday (holiday_date, name) VALUES
('2026-01-26','Republic Day'), ('2026-03-04','Holi'), ('2026-05-01','Maharashtra Day'),
('2026-08-15','Independence Day'), ('2026-09-14','Ganesh Chaturthi'), ('2026-10-02','Gandhi Jayanti'),
('2026-10-20','Dussehra'), ('2026-11-09','Diwali (Lakshmi Puja)'), ('2026-11-10','Diwali (Balipratipada)'),
('2026-12-25','Christmas');

INSERT INTO notification (emp_id, message, link) VALUES
(NULL, 'Amit Jadhav applied for Casual leave (02 Dec – 03 Dec)', 'leaves.php?filter=Pending'),
(NULL, 'Rohan Mane applied for Earned leave (15 Dec – 20 Dec)', 'leaves.php?filter=Pending'),
(8, 'Your Sick leave (24 Nov – 26 Nov) was approved', 'my_leaves.php'),
(1, 'Your payslip for October 2026 is ready', 'my_payslips.php');

INSERT INTO job_opening (title, dept_id, location, job_type, vacancies, description, status) VALUES
('PHP Developer', 2, 'Kolhapur', 'Full-time', 2, 'Build and maintain web applications using PHP, MySQL and Bootstrap. 1-3 years experience.', 'Open'),
('HR Intern', 1, 'Talsande', 'Internship', 1, 'Assist with recruitment, onboarding and employee records. Final-year students welcome.', 'Open'),
('Digital Marketing Executive', 4, 'Pune', 'Full-time', 1, 'Run social media campaigns and SEO.', 'Closed');

INSERT INTO applicant (job_id, full_name, email, phone, cover_note, status, interview_date) VALUES
(1, 'Sagar Kamble', 'sagar.k@example.com', '9822011122', 'Two years of Laravel experience.', 'Interview', '2026-12-03 11:00:00'),
(1, 'Anjali Desai', 'anjali.d@example.com', '9822033344', 'Fresher with strong PHP projects.', 'Shortlisted', NULL),
(1, 'Vikram Joshi', 'vikram.j@example.com', '9822055566', NULL, 'Applied', NULL),
(2, 'Meera Salunkhe', 'meera.s@example.com', '9822077788', 'MBA HR final year.', 'Selected', NULL);

INSERT INTO activity_log (user_type, user_name, action, details, ip_address) VALUES
('System', 'Installer', 'Setup', 'Database created with sample data', '127.0.0.1');
