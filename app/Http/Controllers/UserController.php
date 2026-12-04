<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public const ROLES = [
        'superadmin' => 'Superadmin',
        'project' => 'Project',
        'production' => 'Production',
        'store' => 'Store',
    ];

    public function index(Request $request): View
    {
        $users = User::query()
            ->when($request->q, fn ($query, $q) => $query->where('username', 'like', "%{$q}%"))
            ->orderBy('username')
            ->paginate(15)
            ->withQueryString();

        return view('users.index', [
            'users' => $users,
            'roles' => self::ROLES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:50', 'alpha_dash', 'unique:users,username'],
            'role' => ['required', Rule::in(array_keys(self::ROLES))],
            'password' => ['required', 'string', 'min:8'],
        ]);

        User::create([
            'username' => $data['username'],
            'role' => $data['role'],
            'password' => Hash::make($data['password']),
        ]);

        return redirect('/users')->with('success', 'User berhasil ditambahkan.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('users', 'username')->ignore($user->id)],
            'role' => ['required', Rule::in(array_keys(self::ROLES))],
            'password' => ['nullable', 'string', 'min:8'],
        ]);

        // Cegah superadmin menurunkan role dirinya sendiri
        if ($user->id === Auth::id() && $data['role'] !== 'superadmin') {
            return back()->withInput()->withErrors(['role' => 'Anda tidak bisa mengubah role akun Anda sendiri.']);
        }

        $user->username = $data['username'];
        $user->role = $data['role'];

        // Password hanya diganti kalau diisi
        if (! empty($data['password'])) {
            $user->password = Hash::make($data['password']);
        }

        $user->save();

        return redirect('/users')->with('success', 'User berhasil diperbarui.');
    }

    public function destroy(User $user): RedirectResponse
    {
        if ($user->id === Auth::id()) {
            return back()->with('error', 'Anda tidak bisa menghapus akun Anda sendiri.');
        }

        if ($user->materialRequests()->exists()) {
            return back()->with('error', 'User sudah pernah membuat Material Request, tidak bisa dihapus.');
        }

        $user->delete();

        return redirect('/users')->with('success', 'User berhasil dihapus.');
    }
}
