<?php
/**
 * Route table: URL + HTTP method => Controller@method
 */

// ===== LOGIN PAGE (AuthController) - UC01 login, UC03 logout =====
$router->get('',        'AuthController@showLogin');
$router->get('login',   'AuthController@showLogin');
$router->post('login',  'AuthController@login');
$router->post('logout', 'AuthController@logout');
$router->get('profile', 'ProfileController@index');   // Profile page (any logged-in user)
$router->post('profile/change-password', 'ProfileController@changePassword');   // Change own password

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


// ===== MANAGE EQUIPMENT PAGE (EquipmentController) - UC06, UC07, FR06-FR08 =====
$router->get('staff/equipment',       'EquipmentController@index');
$router->post('staff/equipment/save', 'EquipmentController@save');
$router->post('staff/equipment/delete', 'EquipmentController@delete');

// ===== ISSUE LOAN PAGE (LoanController) - FR09-FR11, UC06 =====
$router->get('staff/issue-loan',           'LoanController@issueForm');
$router->post('staff/issue-loan/save',     'LoanController@issueSave');
$router->get('staff/issue-loan/borrowers', 'LoanController@borrowerLookup');
$router->get('staff/issue-slip',           'LoanController@slip');
$router->get('staff/issue-records',        'LoanController@records');

// ===== LOAN DETAILS PAGE (LoanController) - UC07 return, UC08 renew, FR12-FR16 =====
$router->get('staff/loan',          'LoanController@details');
$router->post('staff/loan/return',  'LoanController@processReturn');
$router->post('staff/loan/renew',   'LoanController@renew');
$router->post('staff/api/loan/return', 'LoanController@apiReturn');   // JSON API: return a loan

// ===== SEND REMINDER pop-up on the dashboard (ReminderController) - UC10, FR19-FR21 =====
$router->post('staff/reminder/send', 'ReminderController@send');

// ===== BORROWER HISTORY PAGE (HistoryController) - UC12, FR23 =====
$router->get('staff/history', 'HistoryController@index');

// ===== NOTIFICATIONS PAGE (NotificationController) - UC11, FR22 =====
$router->get('staff/notifications', 'NotificationController@index');

// ===== REPORTS PAGE (ReportController) - UC13, FR24 =====
$router->get('staff/reports', 'ReportController@index');


