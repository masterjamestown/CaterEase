<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\FeedbackReport;
use App\Models\FeedbackReportAction;
use App\Models\User;
use App\Notifications\InAppNotice;
use App\Support\Input;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FeedbackReportController extends Controller
{
    private function format(FeedbackReport $r, bool $includeInternal): array
    {
        $actions = $r->relationLoaded('actions') ? $r->actions : collect();
        if (!$includeInternal) {
            $actions = $actions->where('is_internal', false)->values();
        }

        return [
            'report_id' => $r->report_id,
            'category' => $r->category,
            'rating' => $r->rating,
            'subject' => $r->subject,
            'message' => $r->message,
            'status' => $r->status,
            'booking_id' => $r->booking_id,
            'booking' => $r->booking ? [
                'booking_id' => $r->booking->booking_id,
                'event_date' => $r->booking->event_date,
                'package_name' => $r->booking->package?->name,
            ] : null,
            'admin_response' => $r->admin_response,
            'responded_at' => $r->responded_at?->toIso8601String(),
            'customer' => $includeInternal && $r->customer ? [
                'user_id' => $r->customer->user_id,
                'full_name' => $r->customer->full_name,
                'email' => $r->customer->email,
            ] : null,
            'assigned_to' => $includeInternal && $r->assignee ? [
                'user_id' => $r->assignee->user_id,
                'full_name' => $r->assignee->full_name,
            ] : null,
            'history' => $actions->map(fn (FeedbackReportAction $a) => [
                'action' => $a->action,
                'from_status' => $a->from_status,
                'to_status' => $a->to_status,
                'note' => $a->note,
                'is_internal' => $a->is_internal,
                'actor' => $a->actor ? ['full_name' => $a->actor->full_name, 'role' => $a->actor->role] : null,
                'created_at' => $a->created_at?->toIso8601String(),
            ])->values(),
            'created_at' => $r->created_at?->toIso8601String(),
            'updated_at' => $r->updated_at?->toIso8601String(),
        ];
    }

    private function log(FeedbackReport $report, User $actor, string $action, array $extra = []): void
    {
        FeedbackReportAction::create(array_merge([
            'report_id' => $report->report_id,
            'user_id' => $actor->user_id,
            'action' => $action,
            'is_internal' => false,
        ], $extra));
    }

    private function notifyCustomer(FeedbackReport $report, string $title, string $message): void
    {
        $report->customer?->notify(new InAppNotice([
            'kind' => 'report_update',
            'title' => $title,
            'message' => $message,
            'report_id' => $report->report_id,
            'status' => $report->status,
            'link' => '/feedback',
        ]));
    }

    private function relations(): array
    {
        return ['actions.actor', 'customer', 'assignee', 'booking.package'];
    }

    // ---- Public -----------------------------------------------------------

    /**
     * Landing-page "What they say?" quotes: real customer feedback rated 4+
     * stars that an admin has marked resolved. Resolving is the approval step,
     * so nothing a customer submits appears publicly before an admin reads it.
     * Customers appear as first name plus last initial only; no email or other
     * contact details are exposed.
     */
    public function testimonials()
    {
        $reports = FeedbackReport::with(['customer', 'booking.package'])
            ->where('category', 'feedback')
            ->where('rating', '>=', 4)
            ->where('status', 'resolved')
            ->orderByDesc('rating')
            ->orderByDesc('report_id')
            ->limit(9)
            ->get();

        return response()->json($reports->map(function (FeedbackReport $r) {
            $parts = preg_split('/\s+/', trim((string) $r->customer?->full_name), -1, PREG_SPLIT_NO_EMPTY);
            $author = $parts ? $parts[0] . (count($parts) > 1 ? ' ' . mb_strtoupper(mb_substr(end($parts), 0, 1)) . '.' : '') : 'CaterEase customer';

            return [
                'report_id' => $r->report_id,
                'headline' => $r->subject,
                'review' => $r->message,
                'rating' => $r->rating,
                'author' => $author,
                'package_id' => $r->booking?->package_id,
                'package_name' => $r->booking?->package?->name,
            ];
        })->values());
    }

    // ---- Customer ---------------------------------------------------------

    public function store(Request $request)
    {
        $user = $request->user();
        $category = $request->input('category');
        $subject = Input::text($request->input('subject'));
        $message = Input::text($request->input('message'));
        $ratingInput = $request->input('rating');
        $bookingInput = $request->input('booking_id');

        if (!in_array($category, FeedbackReport::CATEGORIES, true)) {
            return response()->json(['error' => 'Choose a valid category.'], 400);
        }
        if ($subject === null || strlen($subject) < 3 || strlen($subject) > 150) {
            return response()->json(['error' => 'The subject must be 3 to 150 characters.'], 400);
        }
        if ($message === null || strlen($message) < 10 || strlen($message) > 3000) {
            return response()->json(['error' => 'The message must be 10 to 3000 characters.'], 400);
        }

        // Whole stars only: "4.5", "4abc" or a list are rejected rather than rounded.
        $rating = Input::blank($ratingInput) ? null : Input::positiveInt($ratingInput);
        if (!Input::blank($ratingInput) && ($rating === null || $rating > 5)) {
            return response()->json(['error' => 'Ratings must be between 1 and 5.'], 400);
        }
        if ($category === 'feedback' && $rating === null) {
            return response()->json(['error' => 'Please include a rating with your feedback.'], 400);
        }

        $bookingId = null;
        if (!Input::blank($bookingInput)) {
            $bookingId = Input::positiveInt($bookingInput);
            $booking = $bookingId ? Booking::find($bookingId) : null;
            if (!$booking || (int) $booking->customer_id !== (int) $user->user_id) {
                return response()->json(['error' => 'Select one of your own bookings.'], 400);
            }
        } elseif ($category === 'booking_issue') {
            return response()->json(['error' => 'Select the booking this problem is about.'], 400);
        }

        $report = DB::transaction(function () use ($user, $category, $subject, $message, $rating, $bookingId) {
            $report = FeedbackReport::create([
                'customer_id' => $user->user_id,
                'booking_id' => $bookingId,
                'category' => $category,
                'rating' => $rating,
                'subject' => $subject,
                'message' => $message,
                'status' => 'pending',
            ]);
            $this->log($report, $user, 'submitted', ['to_status' => 'pending']);

            return $report;
        });

        foreach (User::where('role', 'admin')->get() as $admin) {
            $admin->notify(new InAppNotice([
                'kind' => 'report_submitted',
                'title' => 'New ' . str_replace('_', ' ', $category) . ' submitted',
                'message' => $user->full_name . ': ' . $subject,
                'report_id' => $report->report_id,
                'link' => '/admin/reports',
            ]));
        }

        return response()->json([
            'message' => 'Thank you! Your submission was received.',
            'report' => $this->format($report->load($this->relations()), false),
        ], 201);
    }

    public function mine(Request $request)
    {
        $reports = FeedbackReport::with($this->relations())
            ->where('customer_id', $request->user()->user_id)
            ->orderByDesc('report_id')
            ->get();

        return response()->json($reports->map(fn ($r) => $this->format($r, false)));
    }

    // ---- Admin ------------------------------------------------------------

    public function adminIndex(Request $request)
    {
        $query = FeedbackReport::with($this->relations())->orderByDesc('report_id');

        if (($category = $request->query('category')) && in_array($category, FeedbackReport::CATEGORIES, true)) {
            $query->where('category', $category);
        }
        if (($status = $request->query('status')) && in_array($status, FeedbackReport::STATUSES, true)) {
            $query->where('status', $status);
        }
        if (($from = $request->query('from')) && is_string($from) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
            $query->where('created_at', '>=', $from . ' 00:00:00');
        }
        if (($to = $request->query('to')) && is_string($to) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            $query->where('created_at', '<=', $to . ' 23:59:59');
        }

        $staff = User::where('role', 'staff')->orderBy('full_name')->get(['user_id', 'full_name']);
        $ratingStats = FeedbackReport::whereNotNull('rating')
            ->selectRaw('AVG(rating) as average, COUNT(*) as total')
            ->first();

        return response()->json([
            'reports' => $query->limit(300)->get()->map(fn ($r) => $this->format($r, true)),
            'staff' => $staff,
            'counts' => FeedbackReport::select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->pluck('total', 'status'),
            'rating_summary' => [
                'average' => $ratingStats && $ratingStats->total > 0 ? round((float) $ratingStats->average, 2) : null,
                'count' => (int) ($ratingStats->total ?? 0),
            ],
        ]);
    }

    public function adminUpdate(Request $request, $id)
    {
        $admin = $request->user();
        $status = $request->input('status');
        $responseInput = $request->has('response') ? Input::text($request->input('response')) : false;
        $response = $responseInput === false ? null : $responseInput;
        $note = Input::text($request->input('note'));
        $assignTo = $request->has('assigned_to') ? $request->input('assigned_to') : false;

        if ($status !== null && !in_array($status, FeedbackReport::STATUSES, true)) {
            return response()->json(['error' => 'Choose a valid status.'], 400);
        }
        if ($responseInput !== false && ($response === null || $response === '' || strlen($response) > 3000)) {
            return response()->json(['error' => 'The response must be 1 to 3000 characters.'], 400);
        }
        if ($note === null || strlen($note) > 2000) {
            return response()->json(['error' => 'Internal notes are limited to 2000 characters.'], 400);
        }

        $assignee = null;
        if ($assignTo !== false && !Input::blank($assignTo)) {
            $assigneeId = Input::positiveInt($assignTo);
            $assignee = $assigneeId ? User::find($assigneeId) : null;
            if (!$assignee || $assignee->role !== 'staff') {
                return response()->json(['error' => 'Reports can only be assigned to staff accounts.'], 400);
            }
        }

        if ($status === null && $response === null && $note === '' && $assignTo === false) {
            return response()->json(['error' => 'Nothing to update.'], 400);
        }

        return DB::transaction(function () use ($admin, $id, $status, $response, $note, $assignTo, $assignee) {
            $report = FeedbackReport::lockForUpdate()->find($id);
            if (!$report) {
                return response()->json(['error' => 'Report not found.'], 404);
            }

            $customerMessages = [];

            if ($assignTo !== false) {
                $newAssignee = $assignee?->user_id;
                if ((int) $report->assigned_to !== (int) $newAssignee) {
                    $report->assigned_to = $newAssignee;
                    $this->log($report, $admin, $newAssignee ? 'assigned' : 'unassigned', [
                        'note' => $assignee ? 'Assigned to ' . $assignee->full_name : 'Assignment removed',
                        'is_internal' => true,
                    ]);
                    $assignee?->notify(new InAppNotice([
                        'kind' => 'report_assigned',
                        'title' => 'Report assigned to you',
                        'message' => 'Report #' . $report->report_id . ': ' . $report->subject,
                        'report_id' => $report->report_id,
                        'link' => '/staff/reports',
                    ]));
                }
            }

            if ($status !== null && $status !== $report->status) {
                $this->log($report, $admin, 'status_changed', ['from_status' => $report->status, 'to_status' => $status]);
                $report->status = $status;
                $customerMessages[] = 'Status changed to ' . str_replace('_', ' ', $status) . '.';
            }

            if ($response !== null) {
                $report->admin_response = $response;
                $report->responded_at = now();
                $this->log($report, $admin, 'responded', ['note' => $response]);
                $customerMessages[] = 'An administrator responded to your submission.';
            }

            if ($note !== '') {
                $this->log($report, $admin, 'internal_note', ['note' => $note, 'is_internal' => true]);
            }

            $report->save();

            if ($customerMessages) {
                $this->notifyCustomer($report, 'Update on "' . $report->subject . '"', implode(' ', $customerMessages));
            }

            return response()->json([
                'message' => 'Report updated.',
                'report' => $this->format($report->fresh($this->relations()), true),
            ]);
        });
    }

    // ---- Staff ------------------------------------------------------------

    public function staffIndex(Request $request)
    {
        $reports = FeedbackReport::with($this->relations())
            ->where('assigned_to', $request->user()->user_id)
            ->orderByRaw("CASE WHEN status IN ('resolved', 'rejected') THEN 1 ELSE 0 END")
            ->orderByDesc('report_id')
            ->get();

        return response()->json($reports->map(fn ($r) => $this->format($r, true)));
    }

    public function staffUpdate(Request $request, $id)
    {
        $staff = $request->user();
        $status = $request->input('status');
        $note = Input::text($request->input('note'));

        if ($status !== null && !in_array($status, FeedbackReport::STAFF_STATUSES, true)) {
            return response()->json(['error' => 'Staff can set a report to under review, in progress, or resolved.'], 400);
        }
        if ($note === null || strlen($note) > 2000) {
            return response()->json(['error' => 'Internal notes are limited to 2000 characters.'], 400);
        }
        if ($status === null && $note === '') {
            return response()->json(['error' => 'Add a status change or an internal update.'], 400);
        }

        return DB::transaction(function () use ($staff, $id, $status, $note) {
            $report = FeedbackReport::lockForUpdate()->find($id);
            if (!$report || (int) $report->assigned_to !== (int) $staff->user_id) {
                return response()->json(['error' => 'Report not found.'], 404);
            }
            if (in_array($report->status, FeedbackReport::FINAL_STATUSES, true)) {
                return response()->json(['error' => 'This report is closed. Ask an administrator to reopen it.'], 400);
            }

            if ($status !== null && $status !== $report->status) {
                $this->log($report, $staff, 'status_changed', ['from_status' => $report->status, 'to_status' => $status]);
                $report->status = $status;
                $report->save();
                $this->notifyCustomer($report, 'Update on "' . $report->subject . '"', 'Status changed to ' . str_replace('_', ' ', $status) . '.');
            }

            if ($note !== '') {
                $this->log($report, $staff, 'internal_note', ['note' => $note, 'is_internal' => true]);
            }

            return response()->json([
                'message' => 'Report updated.',
                'report' => $this->format($report->fresh($this->relations()), true),
            ]);
        });
    }
}
