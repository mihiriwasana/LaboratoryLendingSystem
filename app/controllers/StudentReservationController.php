<?php
/**
 * STUDENT RESERVATIONS controller - a logged-in student reserves equipment online and sees or cancels their reservations.
 *
 * Pages: POST /student/reserve, GET /student/reservations, POST /student/reservations/cancel
 * View:  app/views/student/reservations.php (inside layouts/student.php)
 * Rules: Reservation model (at most 3 reserved, none while an item is overdue, collect by the next working day 5:00 PM).
 */
class StudentReservationController extends Controller
{
    public function reserve(): void
    {
        // Reserve one or more units of an available item, email a confirmation, then show My Reservations
        $student = $this->requireStudent();
        if (!verify_csrf()) {
            $this->back('student/home', 'error', 'Your session has expired. Please try again.');
        }

        $qty     = filter_var($_POST['quantity'] ?? '1', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => Reservation::MAX_PER_STUDENT]]);
        if ($qty === false) {
            $this->back('student/home', 'error', 'Please choose a quantity from 1 to ' . Reservation::MAX_PER_STUDENT . '.');
        }
        $saved   = null;
        $problem = (new Reservation())->reserve((int) $student['id'], (int) ($_POST['equipment_id'] ?? 0), $qty, $saved);
        if ($problem !== null) {
            $this->back('student/home', 'error', $problem);
        }

        $note = $this->emailConfirmation($student, $saved) ? '' : ' (We could not send the confirmation email, but your reservation is saved.)';
        $this->back('student/reservations', 'success',
            'Equipment reserved successfully. Please collect ' . ($qty === 1 ? 'it' : 'them') . ' from the lab by ' . fmt_collect_by($saved['collect_by']) . '.' . $note);
    }

    public function index(): void
    {
        // My Reservations: reserved ones (with Cancel) and past ones
        $student = $this->requireStudent();

        // Filters: status (blank = all) and Reserved On From / To. A wrong value is ignored; a future date is not allowed.
        $statuses = ['Reserved', 'Collected', 'Cancelled', 'Expired'];
        $status   = in_array($_GET['status'] ?? '', $statuses, true) ? $_GET['status'] : '';
        $today    = date('Y-m-d');
        $date     = function (string $key) use ($today): string {
            $v = trim($_GET[$key] ?? '');
            $d = DateTime::createFromFormat('Y-m-d', $v);
            return ($d && $d->format('Y-m-d') === $v && $v <= $today) ? $v : '';
        };
        $from = $date('from');
        $to   = $date('to');
        if ($from !== '' && $to !== '' && $to < $from) {
            [$from, $to] = [$to, $from];                         // dates typed the wrong way round: swap them
        }

        $model = new Reservation();
        $pager = paginate($model->countForStudent((int) $student['id'], $status, $from, $to), (int) ($_GET['page'] ?? 1));
        $this->view('student/reservations', [
            'title'        => 'My Reservations',
            'active'       => 'reservations',
            'student'      => $student,
            'reservations' => $model->listForStudent((int) $student['id'], $status, $from, $to, $pager['perPage'], $pager['offset']),
            'pager'        => $pager,
            'reservedNow'  => $model->reservedCountForStudent((int) $student['id']),
            'statuses'     => $statuses,
            'status'       => $status,
            'from'         => $from,
            'to'           => $to,
            'today'        => $today,
            'maxReserved'  => Reservation::MAX_PER_STUDENT,
            'error'        => flash('error'),
            'success'      => flash('success'),
        ], 'student');
    }

    public function cancel(): void
    {
        // Cancel one of the student's own reservation lines (every unit in it)
        $student = $this->requireStudent();
        if (!verify_csrf()) {
            $this->back('student/reservations', 'error', 'Your session has expired. Please try again.');
        }
        $ids = Reservation::idsFromPost();
        $qty = Reservation::cancelQtyFromPost();                 // units to cancel (all when not sent)
        $problem = (new Reservation())->cancel($ids, (int) $student['id'], $qty);
        $this->back('student/reservations', $problem ? 'error' : 'success', $problem ?? Reservation::cancelMessage(count($ids), $qty));
    }

    private function back(string $path, string $type, string $message): void
    {
        flash($type, $message);
        $this->redirect($path);
    }

    private function emailConfirmation(array $student, array $item): bool
    {
        // Confirmation email to the address the student registered with. It is sent after the page has reached the
        // browser (Mailer::later), so reserving is not slowed down by the mail server; a failed send goes to the error log.
        // Returns false only when it cannot be sent at all (no borrower record or no valid email address).
        $borrower = (new Borrower())->findById((int) $student['id']);
        if (!$borrower || !filter_var(trim((string) $borrower['email']), FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $qty  = (int) ($item['qty'] ?? 1);
        $body = 'Dear ' . $borrower['full_name'] . ",\n\n"
              . "You have reserved this equipment:\n\n"
              . '    ' . $item['name'] . ' (' . $item['equipment_code'] . ')' . ($qty > 1 ? ' x ' . $qty : '') . "\n\n"
              . 'Please collect ' . ($qty > 1 ? 'them' : 'it') . ' from the laboratory by ' . fmt_collect_by($item['collect_by']) . ".\n"
              . "Bring your student ID card. If you do not collect it by then, the reservation is cancelled automatically.\n\n"
              . "If you no longer need it, please cancel it on the My Reservations page so another student can use it.\n\n"
              . "Thank you,\nUniversity Laboratory";
        Mailer::later($borrower['email'], $borrower['full_name'], 'Reservation Confirmation: Laboratory Equipment – ' . $item['name'], $body);
        return true;
    }
}
