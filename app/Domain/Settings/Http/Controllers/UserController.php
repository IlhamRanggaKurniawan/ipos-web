<?php

namespace App\Domain\Settings\Http\Controllers;

use App\Domain\Settings\Actions\AcceptInvitation;
use App\Domain\Settings\Actions\SaveUser;
use App\Domain\Settings\Models\Invitation;
use App\Domain\Settings\SettingsMenu;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Tenancy\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function __construct(private SaveUser $action, private AcceptInvitation $invitations) {}

    public function index(Request $request): Response
    {
        Gate::authorize('settings.user.view');

        $search = trim((string) $request->query('search', ''));

        $users = User::query()->ofCompany((int) CurrentCompany::id())->with('roles:id,name')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'ilike', "%{$search}%")
                ->orWhere('email', 'ilike', "%{$search}%")->orWhere('username', 'ilike', "%{$search}%")))
            ->orderBy('name')->paginate(15)->withQueryString()
            ->through(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'username' => $u->username, 'email' => $u->email,
                'role' => $u->roles->pluck('name')->implode(', '), 'status' => $u->status,
                'last_login' => $u->last_login_at?->format('Y-m-d H:i'), 'is_self' => $u->id === auth()->id(),
            ]);

        return Inertia::render('Settings/Users/Index', [
            'entities' => SettingsMenu::tabs(),
            'users' => $users,
            'filters' => ['search' => $search],
            'invitations' => Invitation::query()->whereNull('used_at')->where('expires_at', '>', now())->orderByDesc('id')->get()
                ->map(fn (Invitation $i) => ['id' => $i->id, 'role' => $i->role_name, 'email' => $i->email, 'expires_at' => $i->expires_at->format('Y-m-d H:i')]),
            'roles' => $this->roleNames(),
            'inviteLink' => session('invite_link'),
            'can' => [
                'create' => Gate::allows('settings.user.create'),
                'update' => Gate::allows('settings.user.update'),
                'delete' => Gate::allows('settings.user.delete'),
            ],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('settings.user.create');

        return $this->form(null);
    }

    public function edit(int $id): Response
    {
        Gate::authorize('settings.user.update');

        $u = $this->find($id);

        return $this->form([
            'id' => $u->id, 'name' => $u->name, 'username' => $u->username, 'email' => $u->email,
            'role' => $u->roles->pluck('name')->first() ?? '', 'status' => $u->status, 'password' => '',
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('settings.user.create');

        $this->action->handle($request->validate($this->rules(null, true)));

        return redirect()->route('settings.users.index')->with('success', 'Pengguna disimpan.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        Gate::authorize('settings.user.update');

        $user = $this->find($id);
        $this->action->handle($request->validate($this->rules($user->id, false)), $user);

        return redirect()->route('settings.users.index')->with('success', 'Pengguna diperbarui.');
    }

    public function destroy(int $id): RedirectResponse
    {
        Gate::authorize('settings.user.delete');

        $this->action->delete($this->find($id), auth()->id());

        return back()->with('success', 'Pengguna dihapus.');
    }

    public function invite(Request $request): RedirectResponse
    {
        Gate::authorize('settings.user.create');

        $data = $request->validate([
            'role' => ['required', Rule::in($this->roleNames())],
            'email' => ['nullable', 'email', 'max:255'],
        ]);

        [, $token] = $this->invitations->create($data['role'], $data['email'] ?? null);

        return back()->with('invite_link', route('invitation.show', $token))
            ->with('success', 'Undangan dibuat. Salin tautannya sekarang; tautan tidak ditampilkan lagi.');
    }

    public function revokeInvitation(int $id): RedirectResponse
    {
        Gate::authorize('settings.user.delete');

        Invitation::query()->whereNull('used_at')->findOrFail($id)->delete();

        return back()->with('success', 'Undangan dicabut.');
    }

    private function find(int $id): User
    {
        return User::query()->ofCompany((int) CurrentCompany::id())->with('roles:id,name')->findOrFail($id);
    }

    private function roleNames(): array
    {
        return Role::query()->where('company_id', CurrentCompany::id())->orderBy('name')->pluck('name')->all();
    }

    private function rules(?int $ignoreId, bool $passwordRequired): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('users', 'username')->ignore($ignoreId)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($ignoreId)],
            'role' => ['required', Rule::in($this->roleNames())],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'password' => [$passwordRequired ? 'required' : 'nullable', 'string', Password::defaults(), 'max:100'],
        ];
    }

    private function form(?array $user): Response
    {
        return Inertia::render('Settings/Users/Form', [
            'entities' => SettingsMenu::tabs(),
            'user' => $user,
            'roles' => $this->roleNames(),
        ]);
    }
}
