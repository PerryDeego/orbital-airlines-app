<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Audit;
use App\Core\Controller;
use App\Core\Database;
use App\Models\Booking;
use App\Services\BookingException;
use App\Services\BookingService;
use App\Services\CheckInService;
use App\Services\NotificationService;
use App\Services\RefundService;

/**
 * Booking administration, customer-service cancellations/refunds and refund queue.
 * Accessible to administrators and support agents.
 */
final class BookingAdminController extends Controller
{
    protected string $layout = 'admin/layouts/main';

    public function index(): void
    {
        $filters = [
            'q'      => trim((string) ($_GET['q'] ?? '')),
            'status' => (string) ($_GET['status'] ?? ''),
        ];
        $this->view('admin/bookings/index', [
            'title'    => 'Bookings',
            'bookings' => Booking::adminList($filters),
            'filters'  => $filters,
            'stats'    => Booking::stats(),
        ]);
    }

    public function show(string $id): void
    {
        $details = Booking::details((int) $id);
        if (!$details) {
            flash('error', 'Booking not found.');
            $this->redirect('/admin/bookings');
        }
        $segments = CheckInService::segmentStatus($details);
        $paxCount = count($details['passengers']);
        $canCancel = in_array($details['status'], ['confirmed', 'checked_in'], true) && empty($details['boarding_passes'])
            && ($details['segments'][0]['departure_at'] ?? '') > gmdate('Y-m-d H:i:s');
        $quoteOriginal = $canCancel ? RefundService::quote($details, $details['segments'], $paxCount, 'original') : null;
        $quoteVoucher = $canCancel ? RefundService::quote($details, $details['segments'], $paxCount, 'voucher') : null;
        $audit = Database::fetchAll('SELECT * FROM audit_logs WHERE entity_type = "booking" AND entity_id = ? ORDER BY id DESC LIMIT 30', [$details['pnr']]);
        $this->view('admin/bookings/show', [
            'title'         => 'Booking ' . $details['pnr'],
            'booking'       => $details,
            'segments'      => $segments,
            'canCancel'     => $canCancel,
            'quoteOriginal' => $quoteOriginal,
            'quoteVoucher'  => $quoteVoucher,
            'paxCount'      => $paxCount,
            'audit'         => $audit,
        ]);
    }

    public function cancel(string $id): void
    {
        $booking = Booking::find((int) $id);
        if (!$booking) {
            flash('error', 'Booking not found.');
            $this->redirect('/admin/bookings');
        }
        if (!$this->input('confirm_cancel')) {
            flash('error', 'Tick the confirmation box to cancel the booking.');
            $this->redirect('/admin/bookings/' . (int) $id);
        }
        $method = (string) $this->input('refund_method', 'original');
        $reason = trim((string) $this->input('reason', ''));
        $actor = $this->currentUser();
        try {
            $result = BookingService::cancel((int) $id, $method, 'Staff cancellation: ' . $reason, (string) ($actor['email'] ?? 'staff'));
            $refund = $result['refund'];
            flash('success', sprintf(
                'Booking %s cancelled. Refund $%s processed (%s)%s.',
                $booking['pnr'],
                number_format($refund['refund_cents'] / 100, 2),
                $refund['rule_applied'],
                $result['voucher_code'] ? ' — voucher ' . $result['voucher_code'] : ''
            ));
        } catch (BookingException $e) {
            flash('error', $e->getMessage());
        }
        $this->redirect('/admin/bookings/' . (int) $id);
    }

    public function resend(string $id): void
    {
        $booking = Booking::find((int) $id);
        if (!$booking) {
            flash('error', 'Booking not found.');
            $this->redirect('/admin/bookings');
        }
        $details = Booking::details((int) $id);
        if ($booking['status'] === 'cancelled') {
            $refunds = $details['refunds'];
            $refund = $refunds[0] ?? ['refund_cents' => 0, 'breakdown' => [], 'rule_applied' => '', 'explanation' => ''];
            $refund['refund_cents'] = (int) round(((float) ($refund['amount'] ?? 0)) * 100);
            NotificationService::sendCancellation($details, $refund);
        } else {
            NotificationService::sendBookingConfirmation($details);
        }
        Audit::log('booking.confirmation_resent', 'booking', $booking['pnr'], null, ['email' => $booking['contact_email']]);
        flash('success', 'Confirmation email queued to ' . $booking['contact_email'] . ' (see storage/outbox).');
        $this->redirect('/admin/bookings/' . (int) $id);
    }

    public function refunds(): void
    {
        $status = in_array($_GET['status'] ?? '', ['pending', 'approved', 'rejected', 'processed'], true) ? (string) $_GET['status'] : '';
        $sql = 'SELECT rf.*, b.pnr, b.contact_email, b.status AS booking_status, b.grand_total
                FROM refunds rf JOIN bookings b ON b.id = rf.booking_id';
        $params = [];
        if ($status !== '') {
            $sql .= ' WHERE rf.status = ?';
            $params[] = $status;
        }
        $sql .= ' ORDER BY rf.created_at DESC LIMIT 200';
        $this->view('admin/refunds/index', [
            'title'   => 'Refunds',
            'refunds' => Database::fetchAll($sql, $params),
            'status'  => $status,
        ]);
    }

    public function processRefund(string $id): void
    {
        $refund = Database::fetch('SELECT rf.*, b.pnr FROM refunds rf JOIN bookings b ON b.id = rf.booking_id WHERE rf.id = ?', [(int) $id]);
        if (!$refund) {
            flash('error', 'Refund request not found.');
            $this->redirect('/admin/refunds');
        }
        $action = (string) $this->input('action', 'process');
        if (!in_array($action, ['approve', 'reject', 'process'], true)) {
            $action = 'process';
        }
        if (!in_array($refund['status'], ['pending', 'approved'], true) && $action !== 'reject') {
            flash('info', 'This refund has already been finalised.');
            $this->redirect('/admin/refunds');
        }
        $newStatus = $action === 'reject' ? 'rejected' : 'processed';
        $actor = $this->currentUser();
        Database::update('refunds', [
            'status'       => $newStatus,
            'approved_by'  => $newStatus === 'rejected' ? null : (int) ($actor['id'] ?? 0),
            'processed_at' => gmdate('Y-m-d H:i:s'),
        ], 'id = ?', [(int) $id]);
        Audit::log('refund.' . $newStatus, 'refund', (int) $id, ['status' => $refund['status']], ['status' => $newStatus, 'booking' => $refund['pnr'], 'amount' => (float) $refund['amount']]);
        flash('success', "Refund #{$id} for booking {$refund['pnr']} marked as {$newStatus}.");
        $this->redirect('/admin/refunds');
    }
}
