<?php

namespace App\Services;

use App\Models\AdminActionRequest;
use App\Models\AIModel;
use App\Models\Delineation;
use App\Models\DroneImageryLayer;
use App\Models\User;
use App\Models\UserActivity;
use App\Notifications\AdminAlert;
use App\Notifications\DelineationModerated;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The admin decisions that need a super admin. A super admin's own decision runs at once; a regular
 * admin's becomes an AdminActionRequest that runs only when a super admin approves it. Each action is
 * checked when it is asked for and again when it runs, because the record may have changed meanwhile.
 *
 * submit()/approve()/reject()/cancel() return ['status' => done|requested|error, 'message' => string].
 */
class AdminActions
{
    public const DELETE_USER = 'user.delete';

    public const CHANGE_ROLE = 'user.role';

    public const DELETE_DELINEATION = 'delineation.delete';

    public const DELETE_DRONE_LAYER = 'drone_layer.delete';

    public const ACTIVATE_MODEL = 'model.activate';

    public const DEACTIVATE_MODEL = 'model.deactivate';

    public const DELETE_MODEL = 'model.delete';

    /** Action => label (the approvals page's filter and column). */
    public const ACTIONS = [
        self::DELETE_USER => 'Delete user',
        self::CHANGE_ROLE => 'Change role',
        self::DELETE_DELINEATION => 'Delete delineation',
        self::DELETE_DRONE_LAYER => 'Delete drone survey',
        self::ACTIVATE_MODEL => 'Activate AI model',
        self::DEACTIVATE_MODEL => 'Deactivate AI model',
        self::DELETE_MODEL => 'Delete AI model',
    ];

    /** Action => target type stored on the request (and the model class it loads). */
    public const TARGETS = [
        self::DELETE_USER => 'user',
        self::CHANGE_ROLE => 'user',
        self::DELETE_DELINEATION => 'delineation',
        self::DELETE_DRONE_LAYER => 'drone_layer',
        self::ACTIVATE_MODEL => 'ai_model',
        self::DEACTIVATE_MODEL => 'ai_model',
        self::DELETE_MODEL => 'ai_model',
    ];

    private const TARGET_CLASSES = [
        'user' => User::class,
        'delineation' => Delineation::class,
        'drone_layer' => DroneImageryLayer::class,
        'ai_model' => AIModel::class,
    ];

    private const MODULE = 'Approvals';

    /** Run the action (super admin) or ask a super admin to approve it (regular admin). */
    public function submit(User $actor, string $action, Model $target, array $payload = []): array
    {
        if (($blocker = $this->check($action, $target, $payload, $actor)) !== null) {
            return ['status' => 'error', 'message' => $blocker];
        }

        if ($actor->decidesAlone()) {
            return $this->run($action, $target, $payload, $actor);
        }

        $label = self::targetLabel($target);

        if ($existing = AdminActionRequest::pendingFor($action, (int) $target->getKey())) {
            return ['status' => 'requested', 'message' => '"'.$existing->summary().'" is already waiting for a super administrator.'];
        }

        $request = AdminActionRequest::create([
            'action' => $action,
            'target_type' => self::TARGETS[$action],
            'target_id' => (int) $target->getKey(),
            'target_label' => $label,
            'payload' => $payload ?: null,
            'requested_by' => $actor->id,
            'status' => AdminActionRequest::PENDING,
        ]);

        UserActivity::record($actor, 'Asked for approval: '.$request->summary(), self::MODULE, 'pending', $target);
        $this->notifySuperAdmins($request, $actor);

        $message = '"'.$request->summary().'" was sent to a super administrator for approval. Nothing changes until it is approved.';
        if (! User::superAdmins()->exists()) {
            $message .= ' There is no super administrator yet, so it will wait until one is set up.';
        }

        return ['status' => 'requested', 'message' => $message];
    }

    public function approve(AdminActionRequest $request, User $superAdmin, ?string $note = null): array
    {
        if (! $request->isPending()) {
            return ['status' => 'error', 'message' => 'This request was already '.strtolower($request->statusLabel()).'.'];
        }

        $target = $this->loadTarget($request);
        if ($target === null) {
            $this->close($request, AdminActionRequest::CANCELLED, $superAdmin, 'The record no longer exists.');

            return ['status' => 'error', 'message' => '"'.$request->target_label.'" no longer exists, so the request was closed.'];
        }

        $payload = $request->payload ?? [];
        if (($blocker = $this->check($request->action, $target, $payload, $superAdmin)) !== null) {
            // Left pending: the reason is often temporary (e.g. a drone survey still processing).
            return ['status' => 'error', 'message' => $blocker];
        }

        $result = $this->run($request->action, $target, $payload, $superAdmin);
        if ($result['status'] !== 'done') {
            return $result;
        }

        $this->close($request, AdminActionRequest::APPROVED, $superAdmin, $note);
        UserActivity::record($superAdmin, 'Approved request from '.($request->requester?->name ?? 'a deleted admin').': '.$request->summary(), self::MODULE, 'success');
        $this->notifyRequester($request, true);

        return $result;
    }

    public function reject(AdminActionRequest $request, User $superAdmin, ?string $note = null): array
    {
        if (! $request->isPending()) {
            return ['status' => 'error', 'message' => 'This request was already '.strtolower($request->statusLabel()).'.'];
        }

        $this->close($request, AdminActionRequest::REJECTED, $superAdmin, $note);
        UserActivity::record($superAdmin, 'Rejected request from '.($request->requester?->name ?? 'a deleted admin').': '.$request->summary(), self::MODULE, 'rejected');
        $this->notifyRequester($request, false);

        return ['status' => 'done', 'message' => 'Request rejected: '.$request->summary().'. Nothing was changed.'];
    }

    /** The requester withdraws their own pending request. */
    public function cancel(AdminActionRequest $request, User $requester): array
    {
        if (! $request->isPending()) {
            return ['status' => 'error', 'message' => 'This request was already '.strtolower($request->statusLabel()).'.'];
        }

        $this->close($request, AdminActionRequest::CANCELLED, $requester, 'Withdrawn by the requester.');
        UserActivity::record($requester, 'Withdrew request: '.$request->summary(), self::MODULE, 'success');

        return ['status' => 'done', 'message' => 'Request withdrawn: '.$request->summary().'.'];
    }

    /** Why the actor may not do this now, or null when they may. */
    public function check(string $action, Model $target, array $payload, User $actor): ?string
    {
        if (! array_key_exists($action, self::ACTIONS) || ! $target instanceof (self::TARGET_CLASSES[self::TARGETS[$action]])) {
            return 'Unknown action.';
        }

        return match ($action) {
            self::DELETE_USER => $this->checkDeleteUser($target, $actor),
            self::CHANGE_ROLE => $this->checkRoleChange($target, (string) ($payload['role'] ?? ''), $actor),
            self::DELETE_DRONE_LAYER => $target->isProcessing() || $target->isRunningAi()
                ? 'Wait until processing and AI detection finish before deleting this layer.'
                : null,
            self::ACTIVATE_MODEL => $this->checkActivateModel($target),
            self::DEACTIVATE_MODEL => $target->is_active ? null : $target->name.' is not active.',
            default => null,
        };
    }

    /**
     * Who may manage this account: anyone with admin access for residents, experts and their own account,
     * super admins for other admins. (Deleting or re-roling yourself is refused separately.)
     */
    public static function canManageUser(User $actor, User $target): bool
    {
        return $actor->decidesAlone() || ($actor->isAdmin() && (! $target->isAdmin() || $target->is($actor)));
    }

    /** Roles the actor may give someone. */
    public static function assignableRoles(User $actor): array
    {
        if ($actor->isSuperAdmin() && User::superAdminEnabled()) {
            return array_keys(User::ROLE_LABELS);
        }

        // While the super admin layer is off, any admin may give the admin role, but nobody the super admin one.
        return $actor->decidesAlone()
            ? [User::ROLE_RESIDENT, User::ROLE_EXPERT, User::ROLE_ADMIN]
            : [User::ROLE_RESIDENT, User::ROLE_EXPERT];
    }

    public static function describe(string $action, string $label, array $payload = []): string
    {
        return match ($action) {
            self::DELETE_USER => 'Delete user '.$label,
            self::CHANGE_ROLE => 'Change '.$label.'\'s role: '.User::roleLabelFor($payload['from'] ?? null).' → '.User::roleLabelFor($payload['role'] ?? null),
            self::DELETE_DELINEATION => 'Delete delineation "'.$label.'"',
            self::DELETE_DRONE_LAYER => 'Delete drone survey "'.$label.'" and its delineation',
            self::ACTIVATE_MODEL => 'Activate AI model '.$label,
            self::DEACTIVATE_MODEL => 'Deactivate AI model '.$label,
            self::DELETE_MODEL => 'Delete AI model '.$label,
            default => $action.': '.$label,
        };
    }

    /** The model file on disk (absolute, or relative to the private storage disk), or null when missing. */
    public static function modelArtifactPath(?string $path): ?string
    {
        if (! is_string($path) || $path === '') {
            return null;
        }

        if (is_file($path)) {
            return $path;
        }

        $privatePath = Storage::disk('local')->path($path);

        return is_file($privatePath) ? $privatePath : null;
    }

    private function checkDeleteUser(User $target, User $actor): ?string
    {
        if ($target->is($actor)) {
            return 'You cannot delete your own account.';
        }

        if (! self::canManageUser($actor, $target)) {
            return 'Only a super administrator can delete an administrator account.';
        }

        return null;
    }

    private function checkRoleChange(User $target, string $role, User $actor): ?string
    {
        if (! array_key_exists($role, User::ROLE_LABELS)) {
            return 'Choose a valid role.';
        }

        if ($target->role === $role) {
            return $target->name.' is already '.User::roleLabelFor($role).'.';
        }

        if ($target->is($actor)) {
            return 'You cannot change your own role.';
        }

        if (! self::canManageUser($actor, $target) || ! in_array($role, self::assignableRoles($actor), true)) {
            return 'Only a super administrator can give or take away administrator access.';
        }

        if ($target->isSuperAdmin() && User::superAdmins()->count() <= 1) {
            return 'At least one super administrator account must remain.';
        }

        return null;
    }

    private function checkActivateModel(AIModel $model): ?string
    {
        $path = self::modelArtifactPath($model->model_path);

        if ($path === null || ! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), AIModel::runnableExtensions($model->model_type), true)) {
            return 'This model cannot be activated: its file is missing or is not a supported checkpoint.';
        }

        return $model->is_active ? $model->name.' is already the active model.' : null;
    }

    private function run(string $action, Model $target, array $payload, User $actor): array
    {
        try {
            return match ($action) {
                self::DELETE_USER => $this->deleteUser($target, $actor),
                self::CHANGE_ROLE => $this->changeRole($target, (string) $payload['role'], $actor),
                self::DELETE_DELINEATION => $this->deleteDelineation($target, $actor),
                self::DELETE_DRONE_LAYER => $this->deleteDroneLayer($target, $actor),
                self::ACTIVATE_MODEL => $this->activateModel($target, $actor),
                self::DEACTIVATE_MODEL => $this->deactivateModel($target, $actor),
                self::DELETE_MODEL => $this->deleteModel($target, $actor),
            };
        } catch (Throwable $exception) {
            report($exception);

            return ['status' => 'error', 'message' => self::describe($action, self::targetLabel($target), $payload).' failed: '.$exception->getMessage()];
        }
    }

    private function deleteUser(User $user, User $actor): array
    {
        $name = $user->name;
        UserActivity::record($actor, 'Deleted user: '.$name, 'User Management', 'success', $user);
        $user->delete();

        return $this->done('User '.$name.' deleted.');
    }

    private function changeRole(User $user, string $role, User $actor): array
    {
        $from = $user->role;
        $user->role = $role;

        // Making an applicant an expert by hand settles their pending application too.
        if ($role === User::ROLE_EXPERT && $user->hasPendingExpertApplication()) {
            $user->forceFill([
                'expert_application_status' => User::EXPERT_APPLICATION_APPROVED,
                'expert_reviewed_at' => now(),
                'expert_reviewed_by' => $actor->id,
            ]);
            $user->deleteExpertApplicationNotifications();
        }

        $user->save();
        UserActivity::record($actor, 'Changed role of '.$user->name.': '.User::roleLabelFor($from).' → '.User::roleLabelFor($role), 'User Management', 'success', $user);

        return $this->done($user->name.' is now '.User::roleLabelFor($role).'.');
    }

    private function deleteDelineation(Delineation $delineation, User $actor): array
    {
        $name = $delineation->name;
        $owner = $delineation->user;

        // Logged before deleting so the entry can still name the record; the subject link then shows "deleted".
        UserActivity::record($actor, 'Deleted delineation: '.$name, 'Map Layers', 'success', $delineation);
        $delineation->delete();

        if ($owner && (int) $owner->id !== (int) $actor->id) {
            $owner->notify(new DelineationModerated('deleted', $name));
        }

        return $this->done('Delineation "'.$name.'" deleted.');
    }

    private function deleteDroneLayer(DroneImageryLayer $layer, User $actor): array
    {
        $name = $layer->name;
        // A drone survey's delineation goes with its imagery (as when the owner deletes the layer), so no
        // delineation is left claiming a drone survey with nothing to show.
        $delineation = $layer->delineation;
        UserActivity::record($actor, 'Deleted drone imagery: '.$name, 'Map Layers', 'success', $layer);
        if ($delineation !== null) {
            $owner = $delineation->user;
            UserActivity::record($actor, 'Deleted delineation: '.$delineation->name, 'Map Layers', 'success', $delineation);
            $delineation->delete();
            if ($owner && (int) $owner->id !== (int) $actor->id) {
                $owner->notify(new DelineationModerated('deleted', $delineation->name));
            }
        }
        $layer->deleteWithStoredFiles();

        return $this->done('Drone survey "'.$name.'" and its files were deleted'
            .($delineation !== null ? ', with its delineation "'.$delineation->name.'".' : '.'));
    }

    private function activateModel(AIModel $model, User $actor): array
    {
        DB::transaction(function () use ($model): void {
            AIModel::query()
                ->where('model_type', $model->model_type)
                ->where('is_active', true)
                ->update(['is_active' => false]);
            $model->forceFill(['is_active' => true])->save();
        });

        UserActivity::record($actor, 'Activated AI model: '.$model->name, 'AI Models', 'success', $model);

        return $this->done($model->name.' is now the active '
            .($model->model_type === 'classification' ? 'genus suggestion' : 'segmentation').' model.');
    }

    /**
     * With no active model of its type, the pipeline uses the default file in ml/models
     * (MangroveSegmentationService); it can be activated again any time.
     */
    private function deactivateModel(AIModel $model, User $actor): array
    {
        $model->forceFill(['is_active' => false])->save();
        UserActivity::record($actor, 'Deactivated AI model: '.$model->name, 'AI Models', 'success', $model);

        $kind = $model->model_type === 'classification' ? 'genus' : 'segmentation';

        return $this->done($model->name.' is no longer active. New AI runs use the default '.$kind.' model file until you activate a model.');
    }

    /**
     * Only files in the upload folder (storage models/) are deleted; a record pointing anywhere else
     * (e.g. the default files in ml/models) loses only its registry entry.
     */
    private function deleteModel(AIModel $model, User $actor): array
    {
        $name = $model->name;
        $wasActive = (bool) $model->is_active;
        $file = self::modelArtifactPath($model->model_path);
        $uploadsDir = realpath(Storage::disk('local')->path('models'));
        $realFile = $file !== null ? realpath($file) : false;
        $isUpload = $realFile !== false && $uploadsDir !== false
            && str_starts_with(strtolower($realFile), strtolower($uploadsDir.DIRECTORY_SEPARATOR));

        // A running AI job may hold the file open (Windows refuses to delete it then): keep the record and say so.
        if ($isUpload && ! @unlink($realFile)) {
            return ['status' => 'error', 'message' => 'The file of '.$name.' could not be deleted, probably because an AI job is using it. Try again when it finishes.'];
        }

        UserActivity::record($actor, 'Deleted AI model: '.$name, 'AI Models', 'success', $model);
        $model->delete();

        $kind = $model->model_type === 'classification' ? 'genus' : 'segmentation';

        return $this->done($name.' was deleted'
            .($wasActive ? '. New AI runs use the default '.$kind.' model file until you activate another one.' : '.'));
    }

    private function done(string $message): array
    {
        return ['status' => 'done', 'message' => $message];
    }

    private function close(AdminActionRequest $request, string $status, User $decider, ?string $note): void
    {
        $note = trim((string) $note);

        $request->forceFill([
            'status' => $status,
            'decided_by' => $decider->id,
            'decided_at' => now(),
            'decision_note' => $note === '' ? null : mb_substr($note, 0, 1000),
        ])->save();

        $request->deleteRequestNotifications();
    }

    private function loadTarget(AdminActionRequest $request): ?Model
    {
        $class = self::TARGET_CLASSES[$request->target_type] ?? null;

        return $class ? $class::query()->find($request->target_id) : null;
    }

    private static function targetLabel(Model $target): string
    {
        return (string) ($target->getAttribute('name') ?: '#'.$target->getKey());
    }

    private function notifySuperAdmins(AdminActionRequest $request, User $requester): void
    {
        try {
            Notification::send(User::superAdmins()->get(), new AdminAlert(
                'Approval needed: '.$request->actionLabel(),
                $requester->name.' asked to: '.$request->summary().'. Nothing changes until you approve it.',
                'approval_request',
                route('admin.approvals.index', [], false),
                'Review',
                details: [
                    // Lets the notification be removed once the request is decided.
                    'request_id' => $request->id,
                    'requested_by' => $requester->name,
                ],
            ));
        } catch (Throwable $exception) {
            // The request is saved either way; super admins still see it on the Approvals page.
            logger()->error('Failed to notify super admins of an approval request', [
                'request_id' => $request->id,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    private function notifyRequester(AdminActionRequest $request, bool $approved): void
    {
        $requester = $request->requester;
        if ($requester === null) {
            return;
        }

        try {
            $requester->notify(new AdminAlert(
                ($approved ? 'Request approved: ' : 'Request rejected: ').$request->actionLabel(),
                ($approved ? 'Approved and done: ' : 'Not approved, nothing was changed: ').$request->summary().'.'
                    .($request->decision_note ? ' Note: '.$request->decision_note : ''),
                'approval_decided',
                route('admin.approvals.index', [], false),
                'View',
                $approved ? 'bi-shield-check' : 'bi-shield-x',
                // decision: lets the notifications page colour it (green approved, red rejected).
                details: ['decided_by' => $request->decider?->name, 'decision' => $approved ? 'approved' : 'rejected'],
            ));
        } catch (Throwable $exception) {
            logger()->error('Failed to notify the requester of an approval decision', [
                'request_id' => $request->id,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
