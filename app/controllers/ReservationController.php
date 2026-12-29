<?php
/**
 * RESERVATIONS controller (staff) - see the equipment students reserved online, issue it or cancel it.
 *
 * Pages: GET /staff/reservations, POST /staff/reservations/cancel
 * View:  app/views/staff/reservations.php (inside layouts/staff.php)
 * Issue: the Issue button opens /staff/issue-loan?borrower=ID with the student's reserved items filled in (LoanController).
 */
class ReservationController extends Controller
{
    const STATUSES = ['Reserved', 'Collected', 'Cancelled', 'Expired'];

    public function index(): void
    {
        // List reservations: reserved (not yet collected) ones by default, with search and a status filter
        $this->requireRole(User::ROLE_STAFF);

        $q      = trim($_GET['q'] ?? '');
        $status = $_GET['status'] ?? 'Reserved';
        $status = ($status === 'all') ? '' : (in_array($status, self::STATUSES, true) ? $status : 'Reserved');

        $model = new Reservation();
        $pager = paginate($model->countForStaff($q, $status), (int) ($_GET['page'] ?? 1));

        $this->view('staff/reservations', [
            'title'        => 'Reservations',
            'crumb'        => 'Reservations',
            'active'       => 'reservations',
            'user'         => Auth::user(),
            'reservations' => $model->listForStaff($q, $status, $pager['perPage'], $pager['offset']),
            'pager'        => $pager,
            'q'            => $q,
            'status'       => $status,
            'statuses'     => self::STATUSES,
            'success'      => flash('success'),
            'error'        => flash('error'),
        ], 'staff');
    }

    public function cancel(): void
    {
        // Cancel a reservation line, every unit in it (for example, the student said they no longer need it)
        $this->requireRole(User::ROLE_STAFF);
        if (!verify_csrf()) {
            flash('error', 'Your session has expired. Please try again.');
            $this->redirect('staff/reservations');
        }
        $ids = Reservation::idsFromPost();
        $qty = Reservation::cancelQtyFromPost();                 // units to cancel (all when not sent)
        $problem = (new Reservation())->cancel($ids, null, $qty);
        flash($problem ? 'error' : 'success', $problem ?? Reservation::cancelMessage(count($ids), $qty));
        $this->redirect('staff/reservations');
    }
}
