<?php

namespace App\Notifications;

use App\Models\Delineation;
use App\Models\User;
use App\Support\NotificationChannels;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Notification;

/**
 * Sent to experts when a resident adds field photos to their own delineation: every expert while it is pending,
 * the expert who rejected or approved it otherwise (all experts when that is not recorded).
 * Photos go up one per request, so a batch from the same person on the same area within GROUP_MINUTES updates
 * the expert's unread notification ("added 5 field photos") instead of sending one per photo.
 */
class DelineationPhotosAdded extends Notification
{
    use Queueable;

    public const TYPE = 'delineation_photos_added';

    /** Photos added within this many minutes of the first are counted in the same unread notification. */
    public const GROUP_MINUTES = 30;

    public function __construct(
        public Delineation $delineation,
        public User $uploader,
        public int $count = 1,
    ) {}

    /** Notify the experts concerned. A failed notification never fails the upload. */
    public static function notifyExperts(Delineation $delineation, User $uploader): void
    {
        if ($uploader->isExpert() || $delineation->user_id !== $uploader->id) {
            return; // experts' own photos, or someone else's area: nobody needs telling
        }

        $reviewer = match (true) {
            (bool) $delineation->is_rejected => $delineation->rejected_by,
            (bool) $delineation->is_approved => $delineation->approved_by,
            default => null,
        };
        $experts = User::where('role', User::ROLE_EXPERT)
            ->when($reviewer, fn ($query) => $query->whereKey($reviewer))
            ->get();
        if ($experts->isEmpty() && $reviewer) {
            $experts = User::where('role', User::ROLE_EXPERT)->get();
        }

        $experts->each(function (User $expert) use ($delineation, $uploader) {
            try {
                if (! self::addToRecent($expert, $delineation, $uploader)) {
                    $expert->notify(new self($delineation, $uploader));
                }
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    /** Counts the photo in the expert's unread notification for this upload batch, if there is one. */
    private static function addToRecent(User $expert, Delineation $delineation, User $uploader): bool
    {
        /** @var DatabaseNotification|null $recent */
        $recent = $expert->unreadNotifications()
            ->where('type', self::class)
            ->where('data->delineation_id', $delineation->id)
            ->where('data->uploaded_by_id', $uploader->id)
            ->where('created_at', '>=', now()->subMinutes(self::GROUP_MINUTES))
            ->latest()
            ->first();
        if (! $recent) {
            return false;
        }

        $count = (int) ($recent->data['photo_count'] ?? 1) + 1;
        $recent->data = (new self($delineation, $uploader, $count))->toArray($expert);
        $recent->save();

        return true;
    }

    public function via(object $notifiable): array
    {
        return ['database', ...NotificationChannels::push($notifiable)];
    }

    public function toArray(object $notifiable): array
    {
        $name = $this->delineation->name ?: 'Delineation '.$this->delineation->id;
        $photos = $this->count === 1 ? 'a field photo' : $this->count.' field photos';
        $state = match (true) {
            (bool) $this->delineation->is_rejected => ' It was rejected; the photos may help with its revision.',
            (bool) $this->delineation->is_approved => '',
            default => ' It is waiting for review.',
        };

        return [
            'title' => 'Field photos added',
            'message' => "{$this->uploader->name} added {$photos} to \"{$name}\".{$state}",
            'type' => self::TYPE,
            'icon' => 'bi-camera',
            'delineation_id' => $this->delineation->id,
            'delineation_name' => $this->delineation->name,
            'photo_count' => $this->count,
            'uploaded_by' => $this->uploader->name,
            'uploaded_by_id' => $this->uploader->id,
            'url' => $this->delineation->delineateUrlFor($notifiable),
            'actionLabel' => 'View photos',
        ];
    }
}
