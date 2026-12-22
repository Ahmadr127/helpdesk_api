<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'nik')) {
                $table->string('nik')->nullable()->index();
            }
            if (! Schema::hasColumn('users', 'sso_id')) {
                $table->unsignedBigInteger('sso_id')->nullable()->index();
            }
            if (! Schema::hasColumn('users', 'sso_sync_version')) {
                $table->unsignedBigInteger('sso_sync_version')->nullable();
            }
            if (! Schema::hasColumn('users', 'sso_synced_at')) {
                $table->timestamp('sso_synced_at')->nullable();
            }
            if (! Schema::hasColumn('users', 'deleted_at')) {
                $table->softDeletes();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'sso_id')) {
                $table->dropColumn('sso_id');
            }
            if (Schema::hasColumn('users', 'sso_sync_version')) {
                $table->dropColumn('sso_sync_version');
            }
            if (Schema::hasColumn('users', 'sso_synced_at')) {
                $table->dropColumn('sso_synced_at');
            }
            if (Schema::hasColumn('users', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
            // nik dibiarkan (bisa sudah dipakai); aman kalau mau di-drop manual.
        });
    }
};
