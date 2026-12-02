<?php

namespace App\Models;

use App\Notifications\AdminAlert;
use App\Services\AdminActions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A regular admin's decision waiting for a super admin (App\Services\AdminActions): deleting a user,
 * changing a role, deleting a delineation or drone survey, or an AI model change. Nothing happens until
 * a super admin approves it; the requester may cancel it while it is pending.
 */
class AdminActionRequest extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    /** Withdrawn by the requester, or closed because the record no longer exists. */
    public const CANCELLED = 'cancelled';

    public const STATUSES = [
        self::PENDING => 'Waiting for approval',
        self::APPROVED => 'Approved',
        self::REJECTED => 'Rejected',
        self::CANCELLED => 'Cancelled',
    ];

    protected $fillable = [
        'action', 'target_type', 'target_id', 'target_label', 'payload',
        'requested_by', 'status', 'decided_by', 'decided_at', 'decision_note',
    ];

    protected $casts = [
        'payload' => 'array',
        'target_id' => 'integer',
        'decided_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // The super admins' "waiting for approval" bell items go with the request.
        static::deleting(fn (self $request) => $request->deleteRequestNotifications());
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::PENDING);
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    /** The pending request for this action on this record, if there is one. */
    public static function pendingFor(string $action, int $targetId): ?self
    {
        return self::query()->pending()->where('action', $action)->where('target_id', $targetId)->first();
    }

    /**
     * Pending requests for these records of one target type, keyed by target id, so list pages can show
     * "Waiting for approval" in place of the action buttons.
     *
     * @param  array<int, int>  $targetIds
     * @return Collection<int, Collection<int, self>>
     */
    public static function pendingByTarget(string $targetType, array $targetIds)
    {
        // No 'Awaiting approval' pills while the super admin layer is off: admins act directly then.
        if ($targetIds === [] || ! config('admin.super_admin_enabled')) {
            return collect();
        }

        return self::query()->pending()
            ->where('target_type', $targetType)
            ->whereIn('target_id', $targetIds)
            ->get()
            ->groupBy('target_id');
    }

    /** What the request asks for, e.g. "Delete user Juan Dela Cruz" or "Change role: Resident → Expert". */
    public function summary(): string
    {
        return AdminActions::describe($this->action, $this->target_label, $this->payload ?? []);
    }

    public function actionLabel(): string
    {
        return AdminActions::ACTIONS[$this->action] ?? $this->action;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    /** Remove the super admins' bell items for this request once it is decided (nothing left to do). */
    public function deleteRequestNotifications(): void
    {
        DB::table('notifications')
            ->where('type', AdminAlert::class)
            ->where('data->type', 'approval_request')
            ->where('data->request_id', $this->id)
            ->delete();
    }
}
