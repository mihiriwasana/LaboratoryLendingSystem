<?php
/**
 * Route table: URL + HTTP method => Controller@method
 */

// ===== LOGIN PAGE (AuthController) - UC01 login, UC03 logout (Administrator, Laboratory Staff and Students) =====
$router->get('',        'AuthController@showLogin');
$router->get('login',   'AuthController@showLogin');
$router->post('login',  'AuthController@login');
$router->post('logout', 'AuthController@logout');
$router->get('profile', 'ProfileController@index');   // Profile page (any logged-in user)
$router->post('profile/change-password', 'ProfileController@changePassword');   // Change own password

// ===== STUDENT ACCOUNTS (StudentAuthController) - register, activate, forgot password, equipment page =====
// (students log in on the same login page as staff; the old student login address opens it)
$router->get('student/login',     'AuthController@showLogin');
$router->get('student/register',  'StudentAuthController@showRegister');
$router->post('student/register', 'StudentAuthController@register');
$router->get('student/setup',     'StudentAuthController@showSetup');
$router->post('student/setup',    'StudentAuthController@setup');
$router->get('forgot-password',   'StudentAuthController@showForgot');
$router->post('forgot-password',  'StudentAuthController@forgot');
$router->get('student/verify',    'StudentAuthController@showVerify');
$router->post('student/verify',   'StudentAuthController@verify');
$router->post('student/verify/resend', 'StudentAuthController@resend');
$router->get('student/home',      'StudentAuthController@home');

// ===== STUDENT RESERVATIONS (StudentReservationController) - reserve online, My Reservations, cancel =====
$router->post('student/reserve',              'StudentReservationController@reserve');
$router->get('student/reservations',          'StudentReservationController@index');
$router->get('student/loans',                 'StudentLoanController@index');
$router->post('student/reservations/cancel',  'StudentReservationController@cancel');

// ===== ADMIN PAGE (AdminController) - Manage Staff Accounts =====
$router->get('admin/dashboard', 'AdminController@dashboard');
$router->post('admin/staff/save', 'AdminController@saveStaff');
$router->post('admin/staff/status', 'AdminController@toggleStatus');
$router->post('admin/staff/reset-password', 'AdminController@resetPassword');

// ===== STAFF DASHBOARD PAGE (StaffDashboardController) =====
$router->get('staff/dashboard', 'StaffDashboardController@dashboard');

// ===== MANAGE BORROWERS PAGE (BorrowerController) - FR05-FR08 =====
$router->get('staff/borrowers',       'BorrowerController@index');
$router->post('staff/borrowers/save', 'BorrowerController@save');
$router->post('staff/borrowers/delete', 'BorrowerController@delete');
$router->post('staff/borrowers/status', 'BorrowerController@toggleStatus');


// ===== MANAGE EQUIPMENT PAGE (EquipmentController) - UC06, UC07, FR06-FR08 =====
$router->get('staff/equipment',       'EquipmentController@index');
$router->post('staff/equipment/save', 'EquipmentController@save');
$router->post('staff/equipment/delete', 'EquipmentController@delete');
$router->post('staff/equipment/repaired', 'EquipmentController@repaired');   // one damaged unit is fixed

// ===== ISSUE LOAN PAGE (LoanController) - FR09-FR11, UC06 =====
$router->get('staff/issue-loan',           'LoanController@issueForm');
$router->post('staff/issue-loan/save',     'LoanController@issueSave');
$router->get('staff/issue-loan/borrowers', 'LoanController@borrowerLookup');
$router->get('staff/issue-slip',           'LoanController@slip');
$router->get('staff/issue-records',        'LoanController@records');

// ===== RESERVATIONS PAGE (ReservationController) - equipment students reserved online =====
$router->get('staff/reservations',         'ReservationController@index');
$router->post('staff/reservations/cancel', 'ReservationController@cancel');

// ===== LOAN DETAILS PAGE (LoanController) - UC07 return, UC08 renew, FR12-FR16 =====
$router->get('staff/loan',          'LoanController@details');
$router->post('staff/loan/return',  'LoanController@processReturn');
$router->post('staff/loan/renew',   'LoanController@renew');
$router->post('staff/loan/renew-all', 'LoanController@renewAll');   // renew every renewable unit of one issue
$router->post('staff/api/loan/return', 'LoanController@apiReturn');   // JSON API: return a loan

// ===== SEND REMINDER pop-up on the dashboard (ReminderController) - UC10, FR19-FR21 =====
$router->post('staff/reminder/send', 'ReminderController@send');

// ===== BORROWER HISTORY PAGE (HistoryController) - UC12, FR23 =====
$router->get('staff/history', 'HistoryController@index');

// ===== NOTIFICATIONS PAGE (NotificationController) - UC11, FR22 =====
$router->get('staff/notifications', 'NotificationController@index');

// ===== REPORTS PAGE (ReportController) - UC13, FR24 =====
$router->get('staff/reports', 'ReportController@index');
$router->get('staff/reports/export', 'ReportController@export');


