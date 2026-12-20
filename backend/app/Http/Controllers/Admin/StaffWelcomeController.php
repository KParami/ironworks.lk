<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Staff\Services\StaffInviteService;
use App\Http\Controllers\Controller;
use App\Support\Api\DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** New staff member opens their one-time set-up link and chooses a password (IW-138). MFA follows at sign-in. */
class StaffWelcomeController extends Controller
{
    public function show(string $token, StaffInviteService $invites): View
    {
        $invite = $invites->find($token);

        return view('admin.auth.welcome', ['valid' => $invite !== null, 'token' => $token]);
    }

    public function store(Request $request, string $token, StaffInviteService $invites): RedirectResponse
    {
        $data = $request->validate(['password' => ['required', 'string', 'confirmed']]);
        try {
            $invites->redeem($token, $data['password']);
        } catch (ValidationException $e) {
            return back()->withErrors(['password' => $e->validator->errors()->first('password')]);
        } catch (DomainException) {
            return back()->withErrors(['password' => __('errors.staff_invite.invalid')]);
        }

        return redirect()->route('admin.login')->with('status', __('admin.st_welcome_done'));
    }
}
