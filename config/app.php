<?php
/**
 * Application settings – change these to suit your organization.
 */
define('APP_NAME', 'Employee Management System');
define('COMPANY_NAME', 'DYP Technologies Pvt. Ltd.');
define('COMPANY_ADDRESS', 'Talsande, Kolhapur, Maharashtra 416112');

date_default_timezone_set('Asia/Kolkata');

// Default password given to new employees for the employee portal
define('DEFAULT_EMP_PASSWORD', 'emp123');

// Payroll
define('ALLOWANCE_PERCENT', 10);   // HRA / allowances as % of basic
define('DEDUCTION_PERCENT', 5);    // PF / tax as % of basic
define('WEEKLY_OFF', [0]);         // days off: 0 = Sunday, 6 = Saturday  e.g. [0, 6]

// Yearly leave quota per employee (Unpaid has no limit and causes loss of pay)
define('LEAVE_QUOTA', ['Casual' => 12, 'Sick' => 8, 'Earned' => 15]);

// Office timing (used to mark late check-ins)
define('OFFICE_START', '09:30');
