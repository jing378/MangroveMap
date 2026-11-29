<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Super admins: a role above admin that manages admin accounts, sees System status, and approves the
 * regular admins' decisions (deleting users, changing roles, deleting map records, AI model changes),
 * which wait in admin_action_requests until a super admin approves or rejects them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->enum('role', ['super_admin', 'admin', 'end_user', 'expert'])->default('end_user')->change();
        });

        Schema::create('admin_action_requests', function (Blueprint $table): void {
            $table->id();
            // App\Services\AdminActions::ACTIONS (user.delete, user.role, delineation.delete, ...)
            $table->string('action', 40);
            $table->string('target_type', 40);
            $table->unsignedBigInteger('target_id');
            // Name of the record when requested, so the history still reads after it is deleted.
            $table->string('target_label');
            $table->json('payload')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            // pending | approved | rejected | cancelled
            $table->string('status', 16)->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 1000)->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['action', 'target_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_action_requests');

        DB::table('users')->where('role', 'super_admin')->update(['role' => 'admin']);

        Schema::table('users', function (Blueprint $table): void {
            $table->enum('role', ['admin', 'end_user', 'expert'])->default('end_user')->change();
        });
    }
};
