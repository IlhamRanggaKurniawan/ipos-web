<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Settings\Actions\RegisterCompany;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterCompanyRequest;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    public function create(): Response
    {
        abort_unless(config('app.registration_enabled'), 404);

        return Inertia::render('Auth/Register');
    }

    public function store(RegisterCompanyRequest $request, RegisterCompany $action): RedirectResponse
    {
        abort_unless(config('app.registration_enabled'), 404);

        $user = $action->handle($request->validated());

        event(new Registered($user));
        Auth::login($user);

        return redirect(route('dashboard', absolute: false));
    }
}