<?php

namespace App\Http\Controllers;

use App\Models\AccountViolation;
use App\Services\AccountStanding;
use App\Services\BookingAllowance;
use App\Support\Input;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccountController extends Controller
{
    public static function formatViolation(AccountViolation $v, bool $forAdmin = false): array
    {
        $data = [
            'violation_id' => $v->violation_id,
            'category' => $v->category,
            'category_label' => $v->categoryLabel(),
            'description' => $v->description,
            'severity' => $v->severity,
            'level' => $v->level,
            'source' => $v->source,
            'status' => $v->status,
            'action' => $v->action,
            'action_reason' => $v->action_reason,
            'restriction_expires_at' => $v->restriction_expires_at?->toIso8601String(),
            'restriction_lifted_at' => $v->restriction_lifted_at?->toIso8601String(),
            'lift_reason' => $v->lift_reason,
            'is_active_restriction' => $v->isActiveRestriction(),
            'appeal_message' => $v->appeal_message,
            'appeal_status' => $v->appeal_status,
            'appeal_submitted_at' => $v->appeal_submitted_at?->toIso8601String(),
            'appeal_response' => $v->appeal_response,
            'appeal_reviewed_at' => $v->appeal_reviewed_at?->toIso8601String(),
            'reviewed_at' => $v->reviewed_at?->toIso8601String(),
            'created_at' => $v->created_at?->toIso8601String(),
            'can_appeal' => $v->status !== 'dismissed' && $v->appeal_status === null,
        ];

        if ($forAdmin) {
            $data['customer'] = $v->user ? [
                'user_id' => $v->user->user_id,
                'full_name' => $v->user->full_name,
                'email' => $v->user->email,
            ] : null;
            $data['reviewer'] = $v->reviewer?->full_name;
            $data['lifted_by'] = $v->lifter?->full_name;
            $data['appeal_reviewed_by'] = $v->appealReviewer?->full_name;
        }

        return $data;
    }

    public function status(Request $request)
    {
        $userId = $request->user()->user_id;

        $violations = AccountViolation::where('user_id', $userId)
            ->orderByDesc('violation_id')
            ->get();

        return response()->json([
            'standing' => AccountStanding::summary($userId),
            'allowance' => BookingAllowance::forCustomer($userId),
            'violations' => $violations->map(fn ($v) => self::formatViolation($v)),
            'support_email' => config('caterease.support_email'),
            'guidance' => AccountStanding::GUIDANCE,
        ]);
    }

    public function appeal(Request $request, $id)
    {
        $message = Input::text($request->input('message'));

        if ($message === null || strlen($message) < 10 || strlen($message) > 2000) {
            return response()->json(['error' => 'Please explain your appeal in 10 to 2000 characters.'], 400);
        }

        return DB::transaction(function () use ($request, $id, $message) {
            $violation = AccountViolation::lockForUpdate()->find($id);

            if (!$violation || (int) $violation->user_id !== (int) $request->user()->user_id) {
                return response()->json(['error' => 'Warning not found.'], 404);
            }

            if ($violation->status === 'dismissed') {
                return response()->json(['error' => 'This notice was already dismissed.'], 400);
            }

            if ($violation->appeal_status !== null) {
                return response()->json(['error' => 'You have already appealed this warning.'], 400);
            }

            AccountStanding::submitAppeal($violation, $message);

            return response()->json(['message' => 'Your appeal was submitted. An administrator will review it.']);
        });
    }
}
