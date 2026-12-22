<?php

namespace App\Http\Requests\Api\Auth;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // User ter-soft-delete dengan identitas sama akan dipulihkan (restore),
        // bukan ditolak validasi unique atau dibuat sebagai akun duplikat.
        $trashedUser = User::findTrashedByIdentity($this->input('username'), $this->input('email'), $this->input('nik'));

        return [
            'name' => 'required|string|max:255',
            'username' => ['nullable', 'string', 'max:255', Rule::unique('users', 'username')->ignore($trashedUser?->id)],
            'email' => ['required', 'string', 'max:255', Rule::unique('users', 'email')->ignore($trashedUser?->id)],
            'password' => 'required|string|min:3|confirmed',
            'password_confirmation' => 'required|string',
            'phone' => 'nullable|string|max:20',
            'position' => 'nullable|exists:positions,code',
            'role' => ['nullable', 'string', Rule::exists('roles', 'slug')],
            'department' => 'nullable|exists:departments,code',
        ];
    }
}
