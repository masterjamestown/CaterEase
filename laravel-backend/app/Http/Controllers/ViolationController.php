<?php

namespace App\Http\Controllers;

use App\Models\AccountViolation;
use App\Models\User;
use App\Services\AccountStanding;
use App\Support\Input;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;

class ViolationController extends Controller
{
    private const RELATIONS = ['user', 'reviewer', 'lifter', 'appealReviewer'];

    public function index(Request $request)
    {
        $query = AccountViolation::with(self::RELATIONS)->orderByDesc('violation_id');

        if (($status = $request->query('status')) && is_string($status)) {
            if ($status === 'appeals') {
                $query->where('appeal_status', 'pending');
            } elseif ($status === 'active') {
                $query->activeRestriction();
            } else {
                $query->where('status', $status);
            }
        }

        if ($userId = Input::positiveInt($request->query('user_id'))) {
            $query->where('user_id', $userId);
        }

        $violations = $query->limit(200)->get();

        $readState = DatabaseNotification::whereIn('id', $violations->pluck('notification_id')->filter())
            ->pluck('read_at', 'id');

        return response()->json([
            'counts' => [
                'total' => AccountViolation::count(),
                'confirmed' => AccountViolation::where('status', 'confirmed')->count(),
                'dismissed' => AccountViolation::where('status', 'dismissed')->count(),
                'suspected' => AccountViolation::where('status', 'suspected')->count(),
                'appeals' => AccountViolation::where('appeal_status', 'pending')->count(),
                'active' => AccountViolation::activeRestriction()->count(),
            ],
            'violations' => $violations->map(function ($v) use ($readState) {
                $data = AccountController::formatViolation($v, true);
                $data['notification_read'] = $v->notification_id
                    ? ($readState[$v->notification_id] ?? null) !== null
                    : null;
                return $data;
            }),
        ]);
    }

    private function validateLevel(Request $request): ?array
    {
        $level = Input::positiveInt($request->input('level'));
        $reason = Input::text($request->input('reason'));
        $daysInput = $request->input('restriction_days');
        $days = Input::blank($daysInput) ? null : Input::positiveInt($daysInput);

        if ($level === null || !array_key_exists($level, AccountViolation::LEVEL_ACTIONS)) {
            return ['error' => 'Choose a warning level from 1 to 4.'];
        }
        if ($reason === null || strlen($reason) < 5 || strlen($reason) > 1000) {
            return ['error' => 'Record a reason of 5 to 1000 characters for this action.'];
        }
        if (!Input::blank($daysInput) && ($days === null || $days > 90)) {
            return ['error' => 'Temporary restrictions must last between 1 and 90 days.'];
        }

        return ['level' => $level, 'reason' => $reason, 'days' => $days];
    }

    public function store(Request $request)
    {
        $customerId = Input::positiveInt($request->input('user_id'));
        $customer = $customerId ? User::find($customerId) : null;
        if (!$customer || $customer->role !== 'customer') {
            return response()->json(['error' => 'Select a customer account.'], 400);
        }

        $category = $request->input('category');
        $severity = $request->input('severity', 'low');
        $description = Input::text($request->input('description'));

        if (!is_string($category) || !array_key_exists($category, AccountViolation::CATEGORIES)) {
            return response()->json(['error' => 'Choose a valid violation category.'], 400);
        }
        if (!in_array($severity, AccountViolation::SEVERITIES, true)) {
            return response()->json(['error' => 'Choose a valid severity.'], 400);
        }
        if ($description === null || strlen($description) < 5 || strlen($description) > 2000) {
            return response()->json(['error' => 'Describe the violation in 5 to 2000 characters.'], 400);
        }

        $level = $this->validateLevel($request);
        if (isset($level['error'])) {
            return response()->json($level, 400);
        }

        $violation = AccountStanding::issueManual($request->user(), $customer, [
            'category' => $category,
            'severity' => $severity,
            'description' => $description,
            'level' => $level['level'],
            'reason' => $level['reason'],
            'restriction_days' => $level['days'],
        ]);

        return response()->json([
            'message' => 'Warning issued and the customer was notified.',
            'violation' => AccountController::formatViolation($violation->fresh(self::RELATIONS), true),
        ], 201);
    }

    public function review(Request $request, $id)
    {
        $decision = $request->input('decision');
        if (!in_array($decision, ['confirm', 'dismiss'], true)) {
            return response()->json(['error' => 'Choose to confirm or dismiss this violation.'], 400);
        }

        $level = null;
        $reason = null;

        if ($decision === 'confirm') {
            $level = $this->validateLevel($request);
            if (isset($level['error'])) {
                return response()->json($level, 400);
            }
        } else {
            $reason = Input::text($request->input('reason'));
            if ($reason === null || strlen($reason) < 5 || strlen($reason) > 1000) {
                return response()->json(['error' => 'Record a reason of 5 to 1000 characters for this action.'], 400);
            }
        }

        return DB::transaction(function () use ($request, $id, $decision, $level, $reason) {
            $violation = AccountViolation::lockForUpdate()->find($id);
            if (!$violation) {
                return response()->json(['error' => 'Violation not found.'], 404);
            }
            if ($violation->status !== 'suspected') {
                return response()->json(['error' => 'Only suspected violations can be reviewed.'], 400);
            }

            $violation = $decision === 'confirm'
                ? AccountStanding::confirm($request->user(), $violation, $level['level'], $level['reason'], $level['days'])
                : AccountStanding::dismiss($request->user(), $violation, $reason);

            return response()->json([
                'message' => $decision === 'confirm' ? 'Violation confirmed and the customer was notified.' : 'Violation dismissed.',
                'violation' => AccountController::formatViolation($violation->fresh(self::RELATIONS), true),
            ]);
        });
    }

    public function lift(Request $request, $id)
    {
        $reason = Input::text($request->input('reason'));
        if ($reason === null || strlen($reason) < 5 || strlen($reason) > 1000) {
            return response()->json(['error' => 'Record a reason of 5 to 1000 characters for lifting the restriction.'], 400);
        }

        return DB::transaction(function () use ($request, $id, $reason) {
            $violation = AccountViolation::lockForUpdate()->find($id);
            if (!$violation) {
                return response()->json(['error' => 'Violation not found.'], 404);
            }
            if (!$violation->isActiveRestriction()) {
                return response()->json(['error' => 'This violation has no active restriction.'], 400);
            }

            $violation = AccountStanding::lift($request->user(), $violation, $reason);

            return response()->json([
                'message' => 'Restriction lifted and the customer was notified.',
                'violation' => AccountController::formatViolation($violation->fresh(self::RELATIONS), true),
            ]);
        });
    }

    public function reviewAppeal(Request $request, $id)
    {
        $decision = $request->input('decision');
        $response = Input::text($request->input('response'));

        if (!in_array($decision, ['accept', 'reject'], true)) {
            return response()->json(['error' => 'Choose to accept or reject the appeal.'], 400);
        }
        if ($response === null || strlen($response) < 5 || strlen($response) > 2000) {
            return response()->json(['error' => 'Write a response of 5 to 2000 characters for the customer.'], 400);
        }

        return DB::transaction(function () use ($request, $id, $decision, $response) {
            $violation = AccountViolation::lockForUpdate()->find($id);
            if (!$violation) {
                return response()->json(['error' => 'Violation not found.'], 404);
            }
            if ($violation->appeal_status !== 'pending') {
                return response()->json(['error' => 'There is no pending appeal for this violation.'], 400);
            }

            $violation = AccountStanding::reviewAppeal($request->user(), $violation, $decision === 'accept', $response);

            return response()->json([
                'message' => 'Appeal ' . ($decision === 'accept' ? 'accepted' : 'rejected') . ' and the customer was notified.',
                'violation' => AccountController::formatViolation($violation->fresh(self::RELATIONS), true),
            ]);
        });
    }
}
