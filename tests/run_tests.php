<?php
/**
 * TESTS: unit and integration tests for the core business rules (no framework needed).
 *
 * Run from the project folder:   C:\xampp\php\php.exe tests\run_tests.php
 *
 * SAFE: it never touches the real database. Each run builds a fresh, separate database called
 * lab_lending_test from database/schema.sql, fills it with a little sample data, runs the tests and prints
 * PASS / FAIL for each one plus a summary per area. The exit code is 0 when everything passed.
 *
 *   Unit tests        - single functions with no database: helpers and the rule functions
 *   Integration tests - the models working with a real MySQL database: issue, return, renew, reserve,
 *                       transactions, constraints and cascade rules
 */
if (PHP_SAPI !== 'cli') {
    exit('Run the tests from the command line.');
}

define('APP_ROOT', dirname(__DIR__) . '/app');
require_once APP_ROOT . '/config/config.php';
require_once APP_ROOT . '/core/helpers.php';
spl_autoload_register(function ($class) {
    foreach (['core', 'models'] as $folder) {
        if (is_file($file = APP_ROOT . "/$folder/$class.php")) {
            require_once $file;
            return;
        }
    }
});

const TEST_DB = 'lab_lending_test';

/* =====================================================================
 * SECTION 1: A TINY TEST RUNNER
 * ===================================================================== */

$results = [];   // area => [passed, failed]

function check(string $area, string $id, string $name, bool $ok, string $detail = ''): void
{
    global $results;
    $results[$area] ??= [0, 0];
    $results[$area][$ok ? 0 : 1]++;
    printf("  %-4s %-5s %s%s\n", $ok ? 'PASS' : 'FAIL', $id, $name, $ok || $detail === '' ? '' : "  -> $detail");
}

/** Runs $fn and returns the exception it throws (null if none), for the "the database refuses this" tests. */
function throws(callable $fn): ?Throwable
{
    try {
        $fn();
        return null;
    } catch (Throwable $e) {
        return $e;
    }
}

/* =====================================================================
 * SECTION 2: BUILD THE SEPARATE TEST DATABASE
 * ===================================================================== */

function buildTestDatabase(): PDO
{
    $server = new PDO('mysql:host=' . DB_HOST . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $server->exec('DROP DATABASE IF EXISTS ' . TEST_DB);

    // The same schema as the real system, only the database name is changed
    $sql = file_get_contents(dirname(__DIR__) . '/database/schema.sql');
    $sql = preg_replace('/\blab_lending\b/', TEST_DB, $sql);
    if (str_contains($sql, 'USE lab_lending;')) {
        exit("Safety stop: the schema still points at the real database.\n");
    }
    foreach (array_filter(array_map('trim', explode(';', preg_replace('/^\s*--.*$/m', '', $sql)))) as $statement) {
        $server->exec($statement);
    }

    $db = new PDO('mysql:host=' . DB_HOST . ';dbname=' . TEST_DB . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    // Every model now uses the test database (Database keeps one shared connection)
    $prop = new ReflectionProperty(Database::class, 'connection');
    $prop->setAccessible(true);
    $prop->setValue(null, $db);

    // Sample data: 2 staff, 3 borrowers, 4 equipment items
    $db->exec("INSERT INTO users (user_id, full_name, email, password_hash, role) VALUES
        (1, 'Test Staff', 'staff@test.local', '" . password_hash('x', PASSWORD_DEFAULT) . "', 'LaboratoryStaff'),
        (2, 'Leaving Staff', 'leaving@test.local', '" . password_hash('x', PASSWORD_DEFAULT) . "', 'LaboratoryStaff')");
    $db->exec("INSERT INTO borrowers (borrower_id, student_staff_id, full_name, email, contact_number, created_by) VALUES
        (1, 'S001', 'Amal Perera', 'amal@test.local', '0771111111', 1),
        (2, 'S002', 'Nimali Silva', 'nimali@test.local', '0772222222', 2),
        (3, 'S003', 'Kasun Fernando', 'kasun@test.local', '0773333333', 1)");
    $db->exec("INSERT INTO equipment (equipment_id, equipment_code, name, category, quantity, damaged_qty, default_loan_days, created_by) VALUES
        (1, 'EQ-001', 'Digital Multimeter', 'Electronics', 3, 0, 7, 1),
        (2, 'EQ-002', 'Arduino Kit', 'Electronics', 10, 0, 14, 1),
        (3, 'EQ-003', 'Microscope', 'Optics', 1, 0, 7, 1),
        (4, 'EQ-004', 'Burette', 'Glassware', 2, 0, 7, 1)");
    return $db;
}

function available(PDO $db, int $equipmentId): int
{
    return Equipment::lockAndCount($db, $equipmentId)['available_qty'];
}

function loanRow(PDO $db, int $loanId): array
{
    $stmt = $db->prepare('SELECT * FROM loans WHERE loan_id = ?');
    $stmt->execute([$loanId]);
    return $stmt->fetch();
}

/* =====================================================================
 * SECTION 3: UNIT TESTS (no database)
 * ===================================================================== */

echo "\nUnit tests\n";
$U = 'Unit: helpers and rules';
check($U, 'U01', 'e() escapes HTML so <script> is shown as text', e('<script>x</script>') === '&lt;script&gt;x&lt;/script&gt;');
check($U, 'U02', 'loan_ref(7) gives Loan-007', loan_ref(7) === 'Loan-007');
check($U, 'U03', 'batch_ref(4) gives Issue-004', batch_ref(4) === 'Issue-004');
check($U, 'U04', 'loan_nos joins numbers that follow each other', loan_nos(['Loan-063', 'Loan-061', 'Loan-062']) === 'Loan-061 – 063');
$p = paginate(25, 3, 10);
check($U, 'U05', 'paginate: 25 rows, page 3 shows rows 21-25', $p['pages'] === 3 && $p['offset'] === 20 && $p['from'] === 21 && $p['to'] === 25);
check($U, 'U06', 'paginate: a page number past the end is kept on the last page', paginate(25, 99, 10)['page'] === 3);
check($U, 'U07', 'paginate: no rows still gives 1 page', paginate(0, 1, 10)['pages'] === 1 && paginate(0, 1, 10)['from'] === 0);
check($U, 'U08', 'collectBy: reserved on Friday must be collected Monday 5 PM', Reservation::collectBy('2026-12-25 10:00:00') === '2026-12-28 17:00:00');
check($U, 'U09', 'collectBy: reserved on Tuesday must be collected Wednesday 5 PM', Reservation::collectBy('2026-12-29 09:00:00') === '2026-12-30 17:00:00');
check($U, 'U10', 'password_hash stores a hash, and password_verify checks it', ($h = password_hash('Secret-1', PASSWORD_DEFAULT)) !== 'Secret-1' && password_verify('Secret-1', $h) && !password_verify('wrong', $h));
check($U, 'U15', 'last_updated: never edited shows "No edits recorded", else name and time', last_updated(null, null) === 'No edits recorded' && last_updated('Test Staff', '2026-12-31 15:15:00') === 'Test Staff · 31 Dec 2026, 3:15 PM');
check($U, 'U16', 'Record stamps: name and time; no date gives the name only; online sign-up and missing name are labelled', record_stamp('Test Staff', '2026-12-12 15:05:00') === 'Test Staff · 12 Dec 2026, 3:05 PM' && record_stamp('Test Staff', null) === 'Test Staff' && registered_stamp(null, '2026-12-17 21:41:00', true) === 'Self-registered online · 17 Dec 2026, 9:41 PM' && registered_stamp(null, null) === 'Not recorded');

$db   = buildTestDatabase();
$loan = new Loan();
$future = date('Y-m-d', strtotime('+7 days'));
check($U, 'U11', 'Renewal rule: a returned loan cannot be renewed', $loan->renewBlockReason(['status' => 'Returned', 'due_date' => $future, 'renewal_count' => 0]) !== null);
check($U, 'U12', 'Renewal rule: an overdue loan cannot be renewed', $loan->renewBlockReason(['status' => 'Active', 'due_date' => date('Y-m-d', strtotime('-1 day')), 'renewal_count' => 0]) !== null);
check($U, 'U13', 'Renewal rule: the 3rd renewal is refused (limit 2)', $loan->renewBlockReason(['status' => 'Active', 'due_date' => $future, 'renewal_count' => 2]) !== null);
check($U, 'U14', 'Renewal rule: an active loan with 1 renewal can be renewed', $loan->renewBlockReason(['status' => 'Active', 'due_date' => $future, 'renewal_count' => 1]) === null);

/* =====================================================================
 * SECTION 4: INTEGRATION TESTS (models + test database)
 * ===================================================================== */

echo "\nIntegration tests: issue\n";
$I = 'Integration: issue';
$ids = [];
$problem = $loan->issueMany(1, [1 => ['due' => $future, 'qty' => 2]], 1, $ids);
check($I, 'I01', 'Issue 2 Multimeters: 2 Active loans in one issue', $problem === null && count($ids) === 2 && loanRow($db, $ids[0])['batch_id'] === loanRow($db, $ids[1])['batch_id'], (string) $problem);
check($I, 'I02', 'Each loan gets its Loan No and records who issued it', loanRow($db, $ids[0])['loan_code'] === loan_ref($ids[0]) && (int) loanRow($db, $ids[0])['issued_by'] === 1);
check($I, 'I03', 'Availability falls from 3 to 1', available($db, 1) === 1);
$before = (int) $db->query('SELECT COUNT(*) FROM loans')->fetchColumn();
check($I, 'I04', 'Issue more units than are free is refused', $loan->issueMany(2, [1 => ['due' => $future, 'qty' => 2]], 1) !== null);
check($I, 'I05', 'Issue 6 units in one action is refused (limit 5)', $loan->issueMany(2, [2 => ['due' => $future, 'qty' => 6]], 1) !== null);
$loan->issueMany(3, [2 => ['due' => $future, 'qty' => 4]], 1);
check($I, 'I06', 'Borrower holding 4 items cannot take 2 more (limit 5)', $loan->issueMany(3, [2 => ['due' => $future, 'qty' => 2]], 1) !== null);
$afterRefused = (int) $db->query('SELECT COUNT(*) FROM loans')->fetchColumn();
check($I, 'I07', 'Transaction: two items, the 2nd unavailable, so neither is issued', $loan->issueMany(2, [2 => ['due' => $future, 'qty' => 1], 1 => ['due' => $future, 'qty' => 3]], 1) !== null
    && (int) $db->query('SELECT COUNT(*) FROM loans')->fetchColumn() === $afterRefused);
$found = (new Borrower())->lookup('S003');
check($I, 'I08', 'Borrower search gives the items held now, so the page can stop the selection early', count($found) === 1 && (int) $found[0]['held_count'] === 4);
$msg = (string) $loan->issueMany(3, [2 => ['due' => $future, 'qty' => 2]], 1);
check($I, 'I09', 'The refusal says how many the borrower has and how many more can be issued', str_contains($msg, 'already has 4') && str_contains($msg, '1 more'), $msg);

echo "\nIntegration tests: return\n";
$R = 'Integration: return';
$problem = $loan->processReturn($ids[0], date('Y-m-d'), 'Good', 1);
$row = loanRow($db, $ids[0]);
check($R, 'R01', 'Return: loan becomes Returned with date, condition and who received it', $problem === null && $row['status'] === 'Returned' && $row['return_condition'] === 'Good' && (int) $row['returned_by'] === 1, (string) $problem);
check($R, 'R02', 'Returned unit is available again (1 -> 2)', available($db, 1) === 2);
check($R, 'R03', 'Returning the same loan twice is refused', $loan->processReturn($ids[0], date('Y-m-d'), 'Good', 1) !== null);
check($R, 'R04', 'Return date before the issue date is refused', $loan->processReturn($ids[1], date('Y-m-d', strtotime('-5 days')), 'Good', 1) !== null && loanRow($db, $ids[1])['status'] === 'Active');
check($R, 'R05', 'Transaction: Return All with one already returned changes nothing', $loan->processReturnMany([$ids[1], $ids[0]], date('Y-m-d'), 'Good', 1) !== null && loanRow($db, $ids[1])['status'] === 'Active');
$loan->processReturn($ids[1], date('Y-m-d'), 'Damaged', 1);
check($R, 'R06', 'A Damaged return adds 1 to the damaged count, so it is not lent again', (int) $db->query('SELECT damaged_qty FROM equipment WHERE equipment_id = 1')->fetchColumn() === 1 && available($db, 1) === 2);

echo "\nIntegration tests: renew and overdue\n";
$N = 'Integration: renew and overdue';
$ids = [];
$loan->issueMany(2, [4 => ['due' => $future, 'qty' => 1]], 1, $ids);
$problem = $loan->renew($ids[0], 1);
$expected = date('Y-m-d', strtotime($future . ' +7 days'));
check($N, 'N01', 'Renew: due date moves by the loan period (7 days)', $problem === null && loanRow($db, $ids[0])['due_date'] === $expected, (string) $problem);
check($N, 'N02', 'Renew: renewal history row records old date, new date and staff', (int) $db->query("SELECT COUNT(*) FROM renewals WHERE loan_id = {$ids[0]} AND previous_due_date = '$future' AND revised_due_date = '$expected' AND renewed_by = 1")->fetchColumn() === 1);
$loan->renew($ids[0], 1);
check($N, 'N03', 'A 3rd renewal is refused and the due date does not change', $loan->renew($ids[0], 1) !== null && (int) loanRow($db, $ids[0])['renewal_count'] === 2);
$db->exec("UPDATE loans SET due_date = DATE_SUB(CURDATE(), INTERVAL 1 DAY), issue_date = DATE_SUB(NOW(), INTERVAL 10 DAY) WHERE loan_id = {$ids[0]}");
$loan->refreshoverdueStatus();
check($N, 'N04', 'A loan past its due date is marked Overdue automatically', loanRow($db, $ids[0])['status'] === 'Overdue');
check($N, 'N05', 'An overdue loan cannot be renewed', $loan->renew($ids[0], 1) !== null);

echo "\nIntegration tests: reservations\n";
$V = 'Integration: reservations';
$res = new Reservation();
check($V, 'V01', 'A borrower with an overdue item cannot reserve', $res->reserve(2, 2, 1) !== null);
$problem = $res->reserve(1, 3, 1);
check($V, 'V02', 'Reserve the only Microscope: it is no longer available', $problem === null && available($db, 3) === 0, (string) $problem);
check($V, 'V03', 'Another student cannot reserve it', $res->reserve(3, 3, 1) !== null);
check($V, 'V04', 'Reserving 4 items is refused (limit 3)', $res->reserve(1, 2, 4) !== null);
$rid = (int) $db->query("SELECT reservation_id FROM reservations WHERE equipment_id = 3 AND status = 'Reserved'")->fetchColumn();
check($V, 'V05', 'Cancel: the Microscope is available again', $res->cancel([$rid], 1) === null && available($db, 3) === 1);
$res->reserve(1, 3, 1);
$db->exec("UPDATE reservations SET reserved_at = DATE_SUB(NOW(), INTERVAL 3 DAY), collect_by = DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE status = 'Reserved'");
$res->expireOld();
check($V, 'V06', 'A reservation not collected in time becomes Expired', (int) $db->query("SELECT COUNT(*) FROM reservations WHERE status = 'Reserved'")->fetchColumn() === 0 && available($db, 3) === 1);
$res->reserve(1, 2, 1);
$ids = [];
$loan->issueMany(1, [2 => ['due' => $future, 'qty' => 1]], 1, $ids);
check($V, 'V07', 'Issuing a reserved item marks the reservation Collected and links the loan', (int) $db->query("SELECT loan_id FROM reservations WHERE status = 'Collected'")->fetchColumn() === $ids[0]);

echo "\nIntegration tests: database rules\n";
$D = 'Integration: database rules';
check($D, 'D01', 'UNIQUE: a second borrower with the same email is refused', throws(fn() => $db->exec("INSERT INTO borrowers (student_staff_id, full_name, email, contact_number) VALUES ('S009', 'Copy', 'amal@test.local', '0')")) instanceof PDOException);
check($D, 'D02', 'UNIQUE: a second item with the same equipment code is refused', throws(fn() => $db->exec("INSERT INTO equipment (equipment_code, name, category, default_loan_days) VALUES ('EQ-001', 'Copy', 'X', 7)")) instanceof PDOException);
check($D, 'D03', 'CHECK: a renewal count of 3 is refused', throws(fn() => $db->exec("UPDATE loans SET renewal_count = 3 WHERE loan_id = 1")) instanceof PDOException);
check($D, 'D04', 'CHECK: damaged units cannot be more than the quantity', throws(fn() => $db->exec("UPDATE equipment SET damaged_qty = 5 WHERE equipment_id = 4")) instanceof PDOException);
check($D, 'D05', 'FOREIGN KEY: equipment with loans cannot be deleted', throws(fn() => $db->exec('DELETE FROM equipment WHERE equipment_id = 1')) instanceof PDOException);
$db->exec("INSERT INTO equipment (equipment_id, equipment_code, name, category, quantity, default_loan_days) VALUES (9, 'EQ-009', 'Old Balance', 'Measuring', 1, 7)");
$res->reserve(3, 9, 1);
$db->exec("UPDATE reservations SET status = 'Cancelled' WHERE equipment_id = 9");
$db->exec('DELETE FROM equipment WHERE equipment_id = 9');
check($D, 'D06', 'CASCADE: deleting equipment deletes its old reservations', (int) $db->query('SELECT COUNT(*) FROM reservations WHERE equipment_id = 9')->fetchColumn() === 0);
$db->exec('DELETE FROM users WHERE user_id = 2');
check($D, 'D07', 'SET NULL: deleting a staff account keeps their borrowers (created_by NULL)', $db->query('SELECT created_by FROM borrowers WHERE borrower_id = 2')->fetchColumn() === null);
$search = (new Borrower())->search("' OR '1'='1", 10, 0);
check($D, 'D08', "SQL injection: searching ' OR '1'='1 finds nothing (prepared statement)", $search === []);

echo "\nIntegration tests: edit audit\n";
$A = 'Integration: edit audit';
$auditRow = fn(string $table, string $key, int $id) => $db->query("SELECT updated_by, updated_at FROM $table WHERE $key = $id")->fetch();
check($A, 'A01', 'A new borrower starts with no edit recorded', $auditRow('borrowers', 'borrower_id', 3)['updated_at'] === null);
(new Borrower())->update(3, 'S003', 'Kasun Fernando', 'kasun@test.local', '0779999999', 1);
$row = $auditRow('borrowers', 'borrower_id', 3);
check($A, 'A02', 'Editing a borrower records who edited it and when', (int) $row['updated_by'] === 1 && $row['updated_at'] !== null);
$eq = new Equipment();
$eq->update(4, 'EQ-004', 'Burette', 'Glassware', 2, 1, 'Good', 7, 1);
$row = $auditRow('equipment', 'equipment_id', 4);
check($A, 'A03', 'Editing equipment records who edited it and when', (int) $row['updated_by'] === 1 && $row['updated_at'] !== null);
$db->exec('UPDATE equipment SET updated_by = NULL, updated_at = NULL WHERE equipment_id = 4');
check($A, 'A04', 'Mark repaired records who did it (damaged 1 -> 0)', $eq->markRepaired(4, 1) && (int) $auditRow('equipment', 'equipment_id', 4)['updated_by'] === 1 && (int) $db->query('SELECT damaged_qty FROM equipment WHERE equipment_id = 4')->fetchColumn() === 0);
$found = $eq->findById(4);
check($A, 'A05', 'The Edit pop-up data includes the editor name', ($found['updated_by_name'] ?? '') === 'Test Staff');
$db->exec("INSERT INTO equipment (equipment_id, equipment_code, name, category, quantity, default_loan_days, created_by) VALUES (20, 'EQ-020', 'Lux Meter', 'Physics', 2, 3, 1)");
check($A, 'A06', 'A newly registered item gets its registration date and time automatically', $db->query('SELECT registered_at FROM equipment WHERE equipment_id = 20')->fetchColumn() !== null && str_starts_with(equipment_registered($eq->findById(20)), 'Test Staff · '));
$newId = (new Borrower())->registerOnline('S020', 'Online Student', 'online@test.local', '0770000000', 'Secret-1');
check($A, 'A07', 'A student who registered online shows "Self-registered online" with the date', str_starts_with(borrower_registered((new Borrower())->findById($newId)), 'Self-registered online · '));
$rl = loanRow($db, $ids[0]); $nt = new Notification();
$nt->log($ids[0], null, 'DueSoon', $rl['due_date'], 'amal@test.local', 'Sent');
$nt->log($ids[0], 1, 'DueSoon', $rl['due_date'], 'amal@test.local', 'Sent');
$nt->log($ids[0], null, 'DueSoon', $rl['due_date'], 'amal@test.local', 'Failed');
$db->exec("UPDATE notifications SET sent_at = DATE_ADD(sent_at, INTERVAL 1 MINUTE) WHERE loan_id = " . (int) $ids[0] . " AND delivery_status = 'Failed'");   // the failed try came a minute later
$st = $nt->statusByLoan('DueSoon')[$ids[0]] ?? [];
check($A, 'A08', 'Last Reminder knows who sent it: the latest Sent by staff, the latest attempt by System (automatic)', ($st['last_sent_by'] ?? '') === 'Test Staff' && ($st['last_try_by'] ?? '') === 'System' && str_contains(reminder_note($st), 'Failed on') && str_contains(reminder_note($st), ' · System'));

echo "\nIntegration tests: borrower status\n";
$B = 'Integration: borrower status';
$bm = new Borrower();
check($B, 'B01', 'Every borrower starts Active (existing borrowers are not affected)', (int) $db->query('SELECT COUNT(*) FROM borrowers WHERE is_active = 0')->fetchColumn() === 0);
$bm->setActive(3, false, 1);
$row = $db->query('SELECT is_active, updated_by FROM borrowers WHERE borrower_id = 3')->fetch();
check($B, 'B02', 'Deactivate a borrower: Inactive, and recorded as an edit (who made it)', (int) $row['is_active'] === 0 && (int) $row['updated_by'] === 1);
$before = (int) $db->query('SELECT COUNT(*) FROM loans')->fetchColumn();
$msg = (string) $loan->issueMany(3, [1 => ['due' => $future, 'qty' => 1]], 1);
check($B, 'B03', 'No new loan for an inactive borrower, and nothing is saved', str_contains($msg, 'inactive') && (int) $db->query('SELECT COUNT(*) FROM loans')->fetchColumn() === $before, $msg);
$msg = (string) $res->reserve(3, 1, 1);
check($B, 'B04', 'An inactive borrower cannot reserve', str_contains($msg, 'inactive'), $msg);
$heldIds = $db->query("SELECT loan_id FROM loans WHERE borrower_id = 3 AND status = 'Active' ORDER BY loan_id")->fetchAll(PDO::FETCH_COLUMN);
check($B, 'B05', 'Loans the borrower already has stay Active and can still be returned', count($heldIds) === 4 && $loan->processReturn((int) $heldIds[0], date('Y-m-d'), 'Good', 1) === null);
$found = $bm->lookup('S003');
check($B, 'B06', 'Status filter finds the inactive borrower; Issue page search marks them inactive', $bm->countSearch('', 'inactive') === 1 && $bm->countSearch('', 'active') === 3 && (int) $found[0]['is_active'] === 0);
$msg = (string) $loan->renew((int) $heldIds[1], 1);
$details = $loan->findDetails((int) $heldIds[1]);
check($B, 'B07', 'An inactive borrower\'s loan cannot be renewed (Renew button off on Loan Details), due date unchanged', str_contains($msg, 'inactive') && (int) loanRow($db, (int) $heldIds[1])['renewal_count'] === 0
    && str_contains((string) $loan->renewBlockReason($details), 'inactive'), $msg);
$bm->setActive(3, true, 1);
check($B, 'B08', 'Activate again: the borrower can borrow again', $loan->issueMany(3, [1 => ['due' => $future, 'qty' => 1]], 1) === null && $bm->isActive(3));

/* =====================================================================
 * SECTION 5: SUMMARY
 * ===================================================================== */

echo "\nSummary\n";
$allPassed = $allFailed = 0;
foreach ($results as $area => [$passed, $failed]) {
    printf("  %-34s %2d passed, %d failed\n", $area, $passed, $failed);
    $allPassed += $passed;
    $allFailed += $failed;
}
printf("  %-34s %2d passed, %d failed\n\n", 'TOTAL', $allPassed, $allFailed);

$db->exec('DROP DATABASE ' . TEST_DB);   // leave nothing behind
exit($allFailed === 0 ? 0 : 1);
