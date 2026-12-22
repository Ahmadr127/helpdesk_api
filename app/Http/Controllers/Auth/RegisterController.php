<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Position;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class RegisterController extends Controller
{
    public function showRegistrationForm()
    {
        $positions = Position::where('status', true)
            ->orderBy('name')
            ->get()
            ->pluck('name', 'code');

        return view('auth.register', compact('positions'));
    }

    public function register(Request $request)
    {
        // User yang pernah dihapus (soft delete) dipulihkan (restore) dan
        // diperbarui, bukan ditolak validasi unique atau dibuat akun duplikat.
        $trashedUser = User::findTrashedByIdentity($request->username, $request->email, $request->nik);

        $request->validate([
            'name' => 'required|string|max:255',
            'username' => ['nullable', 'string', 'max:255', Rule::unique('users', 'username')->ignore($trashedUser?->id)],
            'email' => ['required', 'string', 'max:255', Rule::unique('users', 'email')->ignore($trashedUser?->id)],
            'password' => 'required|string|min:3|confirmed',
            'phone' => 'required|string|max:255',
            'position' => 'required|exists:positions,code',
        ]);

        // Generate username if not provided: from email prefix
        $username = $request->username;
        if (empty($username)) {
            $username = User::generateUsernameFromEmail((string) $request->email, $trashedUser?->id);
        }

        $data = [
            'name' => $request->name,
            'username' => $username,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'phone' => $request->phone,
            'position' => $request->position,
            'role' => 'user',      // Set default role
            'status' => 1,          // Set active by default (1)
        ];

        if ($trashedUser) {
            // Departemen lama dipertahankan karena tidak ada di form register.
            $trashedUser->restore();
            $trashedUser->update($data);
            $user = $trashedUser->fresh();
        } else {
            $data['department_id'] = 1;  // Set default department
            $user = User::create($data);
        }

        auth()->login($user);

        return redirect()->route('user.dashboard');
    }
}
