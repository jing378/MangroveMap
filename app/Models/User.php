<?php

namespace App\Models;

use App\Notifications\AdminAlert;
use Carbon\CarbonInterface;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use NotificationChannels\WebPush\HasPushSubscriptions;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, HasPushSubscriptions, MustVerifyEmailTrait, Notifiable;

    protected $fillable = [
        'name',
        'first_name',
        'middle_name',
        'last_name',
        'suffix',
        'email',
        'password',
        'role',
        'organization',
        'phone',
        'profile_image',
        'last_login_at',
        'expert_application_status',
        'expert_qualifications',
        'expert_certificate_path',
        'expert_certificate_name',
        'expert_applied_at',
        'expert_reviewed_at',
        'expert_reviewed_by',
        'expert_rejection_notes',
    ];

    /** Manages admin accounts, sees System status and approves the regular admins' decisions. */
    public const ROLE_SUPER_ADMIN = 'super_admin';

    public const ROLE_ADMIN = 'admin';

    public const ROLE_EXPERT = 'expert';

    public const ROLE_RESIDENT = 'end_user';

    /** Display label for each stored role value; residents are stored as end_user. */
    public const ROLE_LABELS = [
        self::ROLE_RESIDENT => 'Resident',
        self::ROLE_EXPERT => 'Expert',
        self::ROLE_ADMIN => 'Administrator',
        self::ROLE_SUPER_ADMIN => 'Super Administrator',
    ];

    /** Roles that open the admin pages (isAdmin()). */
    public const ADMIN_ROLES = [self::ROLE_ADMIN, self::ROLE_SUPER_ADMIN];

    public const EXPERT_APPLICATION_PENDING = 'pending';

    public const EXPERT_APPLICATION_APPROVED = 'approved';

    public const EXPERT_APPLICATION_REJECTED = 'rejected';

    /** Private local disk folder for expert application certificates. */
    public const EXPERT_CERTIFICATE_DIRECTORY = 'expert-certificates';

    /** Accepted certificate types and the size limit (in KB) shared by the form and the server. */
    public const EXPERT_CERTIFICATE_MIMES = ['pdf', 'jpg', 'jpeg', 'png'];

    public const EXPERT_CERTIFICATE_MAX_KB = 5120;

    /**
     * Times on the admin pages use the local calendar day (the app stores UTC). On those pages "Active"
     * means logged in right now (a live session, loggedInNowIds); past visits are "Last seen".
     */
    public const ACTIVITY_TIMEZONE = 'Asia/Manila';

    /** last_seen_at is written at most this often per user. */
    public const PRESENCE_WRITE_SECONDS = 60;

    public static function todayStart(): CarbonInterface
    {
        return now(self::ACTIVITY_TIMEZONE)->startOfDay()->utc();
    }

    /** When the user was last on the site: the later of their last visit and their last login. */
    public function lastSeenAt(): ?CarbonInterface
    {
        $times = array_filter([$this->last_seen_at, $this->last_login_at]);

        return $times ? max($times) : null;
    }

    /** Logged in or used the site today (local day), whether or not they are still logged in. */
    public function wasSeenToday(): bool
    {
        return (bool) $this->lastSeenAt()?->gte(self::todayStart());
    }

    /** @param  Builder<User>  $query */
    public function scopeSeenToday($query)
    {
        $start = self::todayStart();

        return $query->where(fn ($inner) => $inner
            ->where('last_seen_at', '>=', $start)
            ->orWhere('last_login_at', '>=', $start));
    }

    /**
     * Record that the user is on the site now (TrackUserPresence). Skipped when written in the last
     * minute; does not touch updated_at or fire model events.
     */
    public function markSeen(): void
    {
        if ($this->last_seen_at !== null
            && $this->last_seen_at->gt(now()->subSeconds(self::PRESENCE_WRITE_SECONDS))) {
            return;
        }

        $this->forceFill(['last_seen_at' => now()]);
        static::withoutTimestamps(fn () => $this->saveQuietly());
    }

    /**
     * Ids of the users logged in right now: they have a session (database session driver) that has not
     * expired. Logging out deletes the session, so they drop off straight away; a user who just closes the
     * browser stays until the session expires (config session.lifetime). Empty with other session drivers.
     *
     * @return array<int, int>
     */
    public static function loggedInNowIds(): array
    {
        if (config('session.driver') !== 'database') {
            return [];
        }

        return DB::table(config('session.table', 'sessions'))
            ->whereNotNull('user_id')
            ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime', 120))->getTimestamp())
            ->distinct()
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** Logged in right now: "Active · logged in 3:40 PM" (the time of their latest login). */
    public function activeNowLabel(): string
    {
        $login = $this->last_login_at?->copy()->timezone(self::ACTIVITY_TIMEZONE);
        if (! $login) {
            return 'Active';
        }

        return 'Active · logged in '.$login->format($login->isToday() ? 'g:i A' : 'M j, g:i A');
    }

    /** Not logged in now: "Last seen today, 1:15 PM", "Last seen 3 days ago" or "Never logged in". */
    public function lastSeenLabel(): string
    {
        $lastSeen = $this->lastSeenAt();
        if (! $lastSeen) {
            return 'Never logged in';
        }

        return $this->wasSeenToday()
            ? 'Last seen today, '.$lastSeen->copy()->timezone(self::ACTIVITY_TIMEZONE)->format('g:i A')
            : 'Last seen '.$lastSeen->diffForHumans();
    }

    /** The admin pages' login status line: active (logged in now) or when last seen. */
    public function loginStatusLabel(bool $loggedInNow): string
    {
        return $loggedInNow ? $this->activeNowLabel() : $this->lastSeenLabel();
    }

    protected $hidden = [
        'password',
        'remember_token',
        'expert_certificate_path',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_login_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'onboarded_at' => 'datetime',
        'expert_applied_at' => 'datetime',
        'expert_reviewed_at' => 'datetime',
        'password' => 'hashed',
    ];

    protected static function booted(): void
    {
        // Anyone created without a valid role (sign-ups, factories, imports) is a resident.
        // Experts are promoted by an admin, and admin accounts are only ever set explicitly.
        static::creating(function (User $user) {
            if (! array_key_exists((string) $user->role, self::ROLE_LABELS)) {
                $user->role = self::ROLE_RESIDENT;
            }
        });

        static::deleted(function (User $user) {
            $user->deleteExpertApplicationNotifications();

            if ($user->expert_certificate_path) {
                Storage::disk('local')->delete($user->expert_certificate_path);
            }
        });

        // name stays the full display name used across the app ("Juan D. Dela Cruz Jr.");
        // first/middle/last/suffix are the editable parts.
        static::saving(function (User $user) {
            if ($user->isDirty(['first_name', 'middle_name', 'last_name', 'suffix'])) {
                $user->first_name = trim((string) $user->first_name);
                $user->middle_name = trim((string) $user->middle_name) ?: null;
                $user->last_name = trim((string) $user->last_name);
                $user->suffix = self::normalizeSuffix($user->suffix);
                $user->name = self::displayName($user->first_name, $user->middle_name, $user->last_name, $user->suffix);
            } elseif ($user->isDirty('name')) {
                $parts = self::parseName((string) $user->name);
                $user->first_name = $parts['first_name'];
                $user->middle_name = $parts['middle_name'];
                $user->last_name = $parts['last_name'];
                $user->suffix = $parts['suffix'];
            }
        });
    }

    /** Generational suffixes, keyed by their lowercase form without dots. */
    private const NAME_SUFFIXES = ['jr' => 'Jr.', 'sr' => 'Sr.', 'ii' => 'II', 'iii' => 'III', 'iv' => 'IV', 'v' => 'V', 'vi' => 'VI'];

    /** "jr" => "Jr.", "iii" => "III"; anything else is kept as typed. Empty becomes null. */
    public static function normalizeSuffix(?string $suffix): ?string
    {
        $suffix = trim((string) $suffix);

        if ($suffix === '') {
            return null;
        }

        return self::NAME_SUFFIXES[strtolower(rtrim($suffix, '.'))] ?? $suffix;
    }

    /** "Dela Paz" => "D." */
    public static function middleInitial(?string $middleName): ?string
    {
        $middleName = trim((string) $middleName);

        return $middleName === '' ? null : mb_strtoupper(mb_substr($middleName, 0, 1)).'.';
    }

    /** Full name as shown in the app: first name, middle initial, last name, suffix. */
    public static function displayName(?string $first, ?string $middle, ?string $last, ?string $suffix): string
    {
        $parts = [trim((string) $first), self::middleInitial($middle), trim((string) $last), self::normalizeSuffix($suffix)];

        return implode(' ', array_filter($parts, fn ($part) => $part !== null && $part !== ''));
    }

    /**
     * Best-effort split of a full name typed as one string (old accounts, admin edits).
     * "Juan D. Dela Cruz Jr." => first Juan, middle D, last Dela Cruz, suffix Jr.
     *
     * @return array{first_name: string, middle_name: ?string, last_name: string, suffix: ?string}
     */
    public static function parseName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY);

        $suffix = null;
        if (count($parts) >= 3 && isset(self::NAME_SUFFIXES[strtolower(rtrim(end($parts), '.'))])) {
            $suffix = self::normalizeSuffix(array_pop($parts));
        }

        [$first, $last] = self::splitName(implode(' ', $parts));

        // A lone initial right before the surname is the middle initial.
        $middle = null;
        $firstParts = preg_split('/\s+/', $first, -1, PREG_SPLIT_NO_EMPTY);
        if (count($firstParts) >= 2 && preg_match('/^(\p{L})\.?$/u', end($firstParts), $match)) {
            array_pop($firstParts);
            $middle = mb_strtoupper($match[1]);
            $first = implode(' ', $firstParts);
        }

        return ['first_name' => $first, 'middle_name' => $middle, 'last_name' => $last, 'suffix' => $suffix];
    }

    /** Lowercase words that begin a compound surname, e.g. "Dela Cruz", "De los Santos". */
    private const SURNAME_PARTICLES = ['de', 'del', 'dela', 'delos', 'della', 'di', 'da', 'des', 'du', 'la', 'las', 'los', 'san', 'santa', 'sta', 'sto', 'van', 'von', 'y'];

    /**
     * Split a full name into [first, last]. The last word is the surname, together with any
     * particles in front of it ("Juan Dela Cruz" => ["Juan", "Dela Cruz"]).
     *
     * @return array{0: string, 1: string}
     */
    public static function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY);

        if (count($parts) <= 1) {
            return [$parts[0] ?? '', ''];
        }

        $lastStart = count($parts) - 1;
        // A dotted single letter ("Y.") is a middle initial, not the particle "y".
        while ($lastStart > 1
            && ! preg_match('/^\p{L}\.$/u', $parts[$lastStart - 1])
            && in_array(strtolower(rtrim($parts[$lastStart - 1], '.')), self::SURNAME_PARTICLES, true)) {
            $lastStart--;
        }

        return [
            implode(' ', array_slice($parts, 0, $lastStart)),
            implode(' ', array_slice($parts, $lastStart)),
        ];
    }

    public static function roleLabelFor(?string $role): string
    {
        // While the super admin layer is off, super admins are shown as plain administrators.
        if ($role === self::ROLE_SUPER_ADMIN && ! self::superAdminEnabled()) {
            return self::ROLE_LABELS[self::ROLE_ADMIN];
        }

        return self::ROLE_LABELS[$role] ?? self::ROLE_LABELS[self::ROLE_RESIDENT];
    }

    public function roleLabel(): string
    {
        return self::roleLabelFor($this->role);
    }

    public function expertReviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'expert_reviewed_by');
    }

    public function scopePendingExpertApplications($query)
    {
        return $query->where('expert_application_status', self::EXPERT_APPLICATION_PENDING);
    }

    public function hasPendingExpertApplication(): bool
    {
        return $this->expert_application_status === self::EXPERT_APPLICATION_PENDING;
    }

    /** A resident whose expert application was rejected can send a new one from their profile. */
    public function canReapplyAsExpert(): bool
    {
        return $this->role === self::ROLE_RESIDENT
            && $this->expert_application_status === self::EXPERT_APPLICATION_REJECTED;
    }

    /**
     * Mark this user's unread admin alerts of these types as read. The page that handles them calls it
     * (Approvals, Feedback, Users), so the bell doesn't keep repeating what that page's badge already shows.
     */
    public function markAlertsRead(string ...$types): void
    {
        $this->unreadNotifications()
            ->where('type', AdminAlert::class)
            ->whereIn('data->type', $types)
            ->update(['read_at' => now()]);
    }

    /** Tells the admins (User::workAlertRecipients) that this user's expert application is waiting for review. */
    public function notifyAdminsOfExpertApplication(bool $resubmitted = false): void
    {
        try {
            Notification::send(
                self::workAlertRecipients(),
                new AdminAlert(
                    $resubmitted ? 'Expert application resubmitted' : 'New expert account application',
                    $resubmitted
                        ? 'A previously rejected applicant sent a new expert account application for your review.'
                        : 'A new expert account application is waiting for your review.',
                    'expert_application',
                    // Relative, so the link keeps working if the site's address changes.
                    route('admin.users', [], false).'#expert-applications',
                    'Review',
                    details: [
                        // Lets the notification be removed once the application is reviewed.
                        'applicant_id' => $this->id,
                        'applicant_name' => $this->name,
                        'organization' => $this->organization,
                    ],
                ),
            );
        } catch (\Throwable $exception) {
            // The application is saved either way; admins still see it on the Users page.
            logger()->error('Failed to notify admins of expert application', [
                'user_id' => $this->id,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Remove the admins' "New expert account application" notifications for this applicant, once the
     * application is reviewed or the account deleted (nothing is left to review). Older notifications
     * have no applicant_id, so those are matched by the applicant's name.
     */
    public function deleteExpertApplicationNotifications(): void
    {
        DB::table('notifications')
            ->where('type', AdminAlert::class)
            ->where('data->type', 'expert_application')
            ->where(function ($query) {
                $query->where('data->applicant_id', $this->id)
                    ->orWhere(function ($legacy) {
                        $legacy->whereNull('data->applicant_id')
                            ->where('data->applicant_name', $this->getOriginal('name') ?: $this->name);
                    });
            })
            ->delete();
    }

    public function activities(): HasMany
    {
        return $this->hasMany(UserActivity::class);
    }

    public function delineations(): HasMany
    {
        return $this->hasMany(Delineation::class);
    }

    public function plantingRecommendations(): HasMany
    {
        return $this->hasMany(PlantingRecommendation::class);
    }

    /** Admins and super admins: both open the admin pages. */
    public function isAdmin(): bool
    {
        return in_array($this->role, self::ADMIN_ROLES, true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    /** Whether the super admin layer (console, System Status, Approvals) is switched on (config/admin.php). */
    public static function superAdminEnabled(): bool
    {
        return (bool) config('admin.super_admin_enabled', false);
    }

    /** A super admin while the super admin layer is on: gets the console and decides approvals. */
    public function actsAsSuperAdmin(): bool
    {
        return self::superAdminEnabled() && $this->isSuperAdmin();
    }

    /**
     * Whether this account's admin decisions run at once: super admins always, and every admin while the
     * super admin layer is off (nothing waits for approval then).
     */
    public function decidesAlone(): bool
    {
        return $this->isSuperAdmin() || ($this->isAdmin() && ! self::superAdminEnabled());
    }

    public function scopeAdmins($query)
    {
        return $query->whereIn('role', self::ADMIN_ROLES);
    }

    public function scopeSuperAdmins($query)
    {
        return $query->where('role', self::ROLE_SUPER_ADMIN);
    }

    /**
     * Who gets the admins' day-to-day alerts (expert applications, feedback): regular admins only, since
     * super admins' notifications are about running the system (approval requests). While there is no
     * regular admin, the super admins get them, so nothing goes unseen.
     *
     * @return Collection<int, self>
     */
    public static function workAlertRecipients()
    {
        if (! self::superAdminEnabled()) {
            return self::admins()->get();
        }

        $admins = self::query()->where('role', self::ROLE_ADMIN)->get();

        return $admins->isNotEmpty() ? $admins : self::superAdmins()->get();
    }

    public function isEndUser(): bool
    {
        return $this->role === self::ROLE_RESIDENT;
    }

    public function isExpert(): bool
    {
        return $this->role === self::ROLE_EXPERT;
    }

    public function isResident(): bool
    {
        return $this->isEndUser();
    }

    public function homeRoute(): string
    {
        return match ($this->role) {
            'super_admin' => self::superAdminEnabled() ? route('super-admin.console') : route('admin.dashboard'),
            'admin' => route('admin.dashboard'),
            'expert' => route('expert.dashboard'),
            default => route('dashboard'),
        };
    }

    public function hasVerifiedEmail(): bool
    {
        return $this->email_verified_at !== null;
    }
}
