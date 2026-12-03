<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guest session ids (sha256) whose order links were revoked on login/logout.
 * Checked when the link is used, so an order committed after the revocation
 * (a checkout that outlived the session lock) is revoked too.
 *
 * New table only: the previous release never reads or writes it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('revoked_guest_sessions', function (Blueprint $table): void {
            $table->string('session_hash', 64)->primary();
            $table->timestamp('revoked_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revoked_guest_sessions');
    }
};
