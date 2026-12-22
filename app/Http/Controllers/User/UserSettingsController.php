<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Position;
use App\Services\SsoPasswordService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class UserSettingsController extends Controller
{
    public function __construct(protected SsoPasswordService $passwords)
    {
    }

    public function index()
    {
        $departments = Department::orderBy('name')->get();
        $positions = Position::where('status', true)
            ->orderBy('name')
            ->get()
            ->pluck('name', 'code');

        return view('user.settings', [
            'user' => Auth::user(),
            'departments' => $departments,
            'positions' => $positions,
        ]);
    }

    public function update(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'string', 'max:255', function ($attribute, $value, $fail) {
                // Check if email is unique except for current user
                if (\App\Models\User::where('email', $value)
                    ->where('id', '!=', Auth::id())
                    ->exists()) {
                    $fail('The email has already been taken.');
                }
            }],
            'phone' => 'required|string|max:15',
            'position' => 'nullable|exists:positions,code',
            'department' => ['nullable', 'string', 'max:255', function ($attr, $val, $fail) {
                if (! empty($val) && ! \App\Models\Department::where('code', $val)->orWhere('name', $val)->exists()) {
                    $fail('Department tidak valid.');
                }
            }],
            'new_password' => 'nullable|min:6|confirmed',
            'current_password' => 'nullable|required_with:new_password|string',
        ]);

        $user = Auth::user();

        // Password diubah TERPUSAT di SSO (K2) sebelum menyimpan field lain,
        // agar kegagalan SSO tidak meninggalkan perubahan setengah jadi.
        if ($request->filled('new_password')) {
            $result = $this->passwords->change(
                $user,
                (string) $request->input('current_password'),
                (string) $request->input('new_password'),
            );

            if (! $result['ok']) {
                $errors = $result['errors'] ?? [];

                if (empty($errors)) {
                    $errors = ['new_password' => [$result['message'] ?? 'Gagal mengubah password.']];
                }

                return back()->withErrors($errors)->withInput();
            }

            $user->refresh();
        }

        $user->name = $request->name;
        $user->email = $request->email;
        $user->phone = $request->phone;
        $user->position = $request->position;
        $user->department = $request->department;
        $user->save();

        return back()->with('success', 'Profile updated successfully.');
    }
}
