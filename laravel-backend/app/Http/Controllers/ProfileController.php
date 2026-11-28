<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\InAppNotice;
use App\Support\Input;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Account self-service for every role, plus the admin-assisted password reset
 * that replaces an emailed reset link (the system uses no external services).
 */
class ProfileController extends Controller
{
    private const MIN_PASSWORD = 8;
    private const MAX_PASSWORD_BYTES = 72;

    private function userPayload(User $user): array
    {
        return [
            'user_id' => $user->user_id,
            'full_name' => $user->full_name,
            'email' => $user->email,
            'role' => $user->role,
        ];
    }

    /** Returns an error message or null. Requires a letter and a number. */
    public static function passwordProblem(string $password): ?string
    {
        if (strlen($password) < self::MIN_PASSWORD || strlen($password) > self::MAX_PASSWORD_BYTES) {
            return 'Passwords must be 8 to 72 characters long.';
        }
        if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
            return 'Passwords must include at least one letter and one number.';
        }

        return null;
    }

    public function updateProfile(Request $request)
    {
        $fullName = Input::text($request->input('full_name'));

        if ($fullName === null || strlen($fullName) < 2 || strlen($fullName) > 120) {
            return response()->json(['error' => 'Enter a name between 2 and 120 characters.'], 400);
        }

        $user = $request->user();
        $user->full_name = $fullName;
        $user->save();

        return response()->json(['message' => 'Profile updated.', 'user' => $this->userPayload($user)]);
    }

    public function changePassword(Request $request)
    {
        $current = $request->input('current_password');
        $new = $request->input('new_password');
        $user = $request->user();

        if (!is_string($current) || !password_verify($current, $user->password_hash)) {
            return response()->json(['error' => 'Your current password is incorrect.'], 400);
        }
        if (!is_string($new) || ($problem = self::passwordProblem($new))) {
            return response()->json(['error' => $problem ?? 'Enter a new password.'], 400);
        }
        if (password_verify($new, $user->password_hash)) {
            return response()->json(['error' => 'Choose a password different from your current one.'], 400);
        }

        DB::transaction(function () use ($user, $new) {
            $user->password_hash = Hash::make($new);
            $user->save();

            // Keep this session; sign out every other session using the old password.
            $currentTokenId = $user->currentAccessToken()?->id;
            $user->tokens()->when($currentTokenId, fn ($q) => $q->where('id', '!=', $currentTokenId))->delete();
        });

        return response()->json(['message' => 'Password changed. Other sessions were signed out.']);
    }

    /**
     * Admin sets a one-time temporary password for a user who forgot theirs.
     * The temporary password is returned once so the admin can hand it over,
     * and all of the user's sessions are signed out.
     */
    public function adminResetPassword(Request $request, $id)
    {
        $user = User::find($id);
        if (!$user) {
            return response()->json(['error' => 'User not found.'], 404);
        }
        if ((int) $user->user_id === (int) $request->user()->user_id) {
            return response()->json(['error' => 'Use Account settings to change your own password.'], 400);
        }

        $temporary = 'Ce' . Str::lower(Str::random(6)) . random_int(10, 99);

        DB::transaction(function () use ($user, $temporary) {
            $user->password_hash = Hash::make($temporary);
            $user->save();
            $user->tokens()->delete();
        });

        $user->notify(new InAppNotice([
            'kind' => 'password_reset',
            'title' => 'Your password was reset',
            'message' => 'An administrator reset your password. Change it from your account settings after you sign in.',
            'link' => $user->role === 'customer' ? '/account' : '/staff/account',
        ]));

        return response()->json([
            'message' => 'Temporary password created. Share it with the user privately; it is shown only once.',
            'temporary_password' => $temporary,
        ]);
    }
}
