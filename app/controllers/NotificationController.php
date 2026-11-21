<?php
/**
 * NOTIFICATIONS controller - Laboratory Staff only.
 *
 * Page: /staff/notifications   View: app/views/staff/notifications.php
 * Covers: FR22 view notification history; UC11; NFR02/NFR04 security.
 */
class NotificationController extends Controller
{
    const PER_PAGE = 10;   // rows shown per page

    /* =====================================================================
     * NOTIFICATIONS PAGE - history of overdue reminder attempts
     * ===================================================================== */

    public function index(): void
    {
        // Show the reminder history, most recent first, 10 per page
        $this->requireRole(User::ROLE_STAFF);

        $model = new Notification();
        $pager = paginate($model->countAll(), (int) ($_GET['page'] ?? 1), self::PER_PAGE);

        $this->view('staff/notifications', [
            'title'         => 'Notifications',
            'crumb'         => 'Notifications',
            'active'        => 'notify',
            'user'          => Auth::user(),
            'notifications' => $model->page($pager['perPage'], $pager['offset']),
            'pager'         => $pager,
        ], 'staff');
    }
}
