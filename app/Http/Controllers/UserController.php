<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Kelola pengguna, khusus Owner (design.md §8.9).
 * Email hanya dikirim ke halaman-halaman ini. Pengguna tidak dihapus, cukup dinonaktifkan.
 */
class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', User::class);

        $me = $request->user();

        return Inertia::render('Users/Index', [
            'users' => User::where('is_system', false)->orderBy('name')->get()->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role->value,
                'role_label' => $u->role->label(),
                'is_active' => $u->is_active,
                'last_login_at' => $u->last_login_at?->toIso8601String(),
                'is_me' => $u->is($me),
            ]),
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', User::class);

        return Inertia::render('Users/Create', ['roles' => $this->roles()]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $user = new User($request->safe()->only(['name', 'email', 'password']));
        // Peran diisi eksplisit, bukan lewat mass assignment (tech.md §8 S10)
        $user->role = Role::from($request->validated('role'));
        $user->is_active = true;
        $user->save();

        return to_route('users.index')->with('success', "Pengguna {$user->name} ditambahkan sebagai {$user->role->label()}.");
    }

    public function edit(Request $request, User $user): Response
    {
        $this->authorize('update', $user);

        return Inertia::render('Users/Edit', [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'is_active' => $user->is_active,
            ],
            'roles' => $this->roles(),
            'canChangeRole' => $request->user()->can('changeRole', $user),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $role = Role::from($request->validated('role'));

        if ($role !== $user->role && $request->user()->cannot('changeRole', $user)) {
            throw ValidationException::withMessages(['role' => 'Anda tidak bisa mengubah peran akun Anda sendiri.']);
        }

        $user->name = $request->validated('name');
        $user->role = $role;
        $user->save();

        return to_route('users.index')->with('success', "Data {$user->name} disimpan.");
    }

    public function deactivate(Request $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        if ($request->user()->cannot('deactivate', $user)) {
            return back()->with('error', 'Anda tidak bisa menonaktifkan akun Anda sendiri.');
        }

        $user->is_active = false;
        $user->save();

        // Putus semua sesi aktifnya (bila sesi disimpan di database)
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }

        return back()->with('success', "{$user->name} dinonaktifkan. Akun ini tidak bisa masuk lagi.");
    }

    public function activate(User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $user->is_active = true;
        $user->save();

        return back()->with('success', "{$user->name} diaktifkan kembali.");
    }

    /** @return list<array{value: string, label: string}> */
    private function roles(): array
    {
        return array_map(fn (Role $r) => ['value' => $r->value, 'label' => $r->label()], Role::cases());
    }
}
