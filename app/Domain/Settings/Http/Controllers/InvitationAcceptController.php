<?php

namespace App\Domain\Settings\Http\Controllers;

use App\Domain\Settings\Actions\AcceptInvitation;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** Halaman publik penerima undangan staf (tanpa login). */
class InvitationAcceptController extends Controller
{
    public function show(string $token): Response
    {
        $invitation = AcceptInvitation::find($token);

        return Inertia::render('Auth/AcceptInvitation', [
            'token' => $token,
            'valid' => $invitation !== null,
            'email' => $invitation?->email,
            'company' => $invitation?->company()->first()?->name,
        ]);
    }

    public function store(Request $request, string $token, AcceptInvitation $action): RedirectResponse
    {
        $invitation = AcceptInvitation::find($token);
        abort_if($invitation === null, 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('users', 'username')],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'confirmed', Password::defaults(), 'max:100'],
        ]);

        if ($invitation->email && mb_strtolower($data['email']) !== $invitation->email) {
            return back()->withErrors(['email' => 'Undangan ini untuk email '.$invitation->email.'.']);
        }

        Auth::login($action->handle($token, $data));
        $request->session()->regenerate();

        return redirect('/');
    }
}
