<?php

namespace App\Http\Controllers\Api\User;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Api\ChangePasswordRequest;
use App\Http\Requests\Api\UpdateProfileRequest;
use App\Http\Resources\Api\UserResource;
use App\Services\SsoPasswordService;

class ProfileController extends BaseApiController
{
    public function __construct(protected SsoPasswordService $passwords)
    {
    }

    public function update(UpdateProfileRequest $request)
    {
        $user = $request->user();
        $data = $request->validated();
        $user->update([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? $user->phone,
            'position' => $data['position'] ?? $user->position,
            'department' => $data['department'] ?? $user->department,
        ]);
        return $this->success(new UserResource($user->fresh()), 'Profile berhasil diperbarui');
    }

    public function changePassword(ChangePasswordRequest $request)
    {
        $user = $request->user();

        // Password diubah TERPUSAT di SSO (K2): jangan Hash::make lokal.
        $result = $this->passwords->change(
            $user,
            (string) $request->input('current_password'),
            (string) $request->input('new_password'),
        );

        if (! $result['ok']) {
            $errors = $result['errors'] ?? null;

            return $this->error(
                $result['message'] ?? 'Gagal mengubah password.',
                $result['code'] === 'invalid_current_password' || $result['code'] === 'validation_failed' ? 422 : 400,
                $errors ?: null,
            );
        }

        return $this->success(null, 'Password berhasil diubah');
    }
}
