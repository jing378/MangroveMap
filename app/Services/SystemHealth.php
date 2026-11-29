<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Whether the pieces MangroveMap needs outside PHP are in place (queue workers, GDAL/QGIS, the Python ML
 * environment and model files, Roboflow, device push, mail, disk). Read-only; secrets are never returned,
 * only whether they are set. Shown in full on System Status and as a problem list on the super admin console.
 */
class SystemHealth
{
    /** A job waiting this long means no worker is taking jobs from its queue. */
    private const STUCK_JOB_MINUTES = 10;

    /** Free disk below this is a warning (drone mosaics and tiles are large). */
    private const LOW_DISK_GB = 10;

    public function __construct(private MangroveSegmentationService $segmentation) {}

    /**
     * Checks grouped by area, each ['label', 'state' ok|warn|fail|info, 'value', 'note'].
     *
     * @return array<string, array<int, array{label: string, state: string, value: string, note: string}>>
     */
    public function groups(): array
    {
        $segmentation = $this->segmentation;
        $queues = $this->queues();
        $failedJobs = $this->failedJobs();

        return [
            'Background work' => [
                ...array_map(fn (array $queue) => $queue['check'], $queues),
                $this->check(
                    'Failed jobs',
                    $failedJobs['count'] === 0 ? 'ok' : 'warn',
                    $failedJobs['count'] === 0 ? 'None' : $failedJobs['count'].' failed '.str('job')->plural($failedJobs['count']),
                    'Listed below. Retry with php artisan queue:retry all once the cause is fixed.',
                ),
            ],
            'Drone imagery and AI' => [
                $this->fileCheck('GDAL (QGIS environment)', (string) config('gdal.qgis_env'), 'GDAL_QGIS_ENV', 'Drone imagery cannot be processed without it.'),
                $this->fileCheck('Python for the AI models', (string) config('ml.python'), 'ML_PYTHON', 'Uses ml/.venv when it exists.', allowCommand: true),
                $this->fileCheck('Mangrove area model (U-Net)', (string) config('ml.model_path'), 'ML_MODEL_PATH', 'Default file used when no uploaded model is active.'),
                $this->genusCheck($segmentation),
                $this->check(
                    'Mangrove area detection',
                    'ok',
                    $this->extentModelLabel($segmentation->extentModel()),
                    'Set by ML_DRONE_EXTENT_MODEL; falls back to the U-Net when a run fails.',
                ),
                $this->check(
                    'Roboflow API key',
                    filled(config('ml.roboflow.api_key')) ? 'ok' : 'info',
                    filled(config('ml.roboflow.api_key')) ? 'Set' : 'Not set',
                    'ROBOFLOW_API_KEY. Only needed for the hosted Roboflow workflows.',
                ),
            ],
            'Notifications' => [
                $this->check(
                    'Device notifications (Web Push)',
                    filled(config('webpush.vapid.public_key')) && filled(config('webpush.vapid.private_key')) ? 'ok' : 'warn',
                    filled(config('webpush.vapid.public_key')) && filled(config('webpush.vapid.private_key')) ? 'VAPID keys set' : 'VAPID keys missing',
                    'Without them, notifications reach only the bell and email.',
                ),
                $this->check(
                    'Email',
                    in_array(config('mail.default'), ['log', 'array'], true) ? 'warn' : 'ok',
                    'Mailer: '.config('mail.default'),
                    in_array(config('mail.default'), ['log', 'array'], true) ? 'Emails are written to the log, not sent.' : 'From '.config('mail.from.address'),
                ),
            ],
            'Server' => [
                $this->check('PHP', 'ok', PHP_VERSION, 'Laravel '.app()->version()),
                $this->check(
                    'Environment',
                    app()->isProduction() && config('app.debug') ? 'fail' : 'ok',
                    app()->environment().(config('app.debug') ? ', debug on' : ''),
                    app()->isProduction() && config('app.debug') ? 'Turn APP_DEBUG off: error pages show internal details to visitors.' : 'Site address: '.config('app.url'),
                ),
                $this->check('Drivers', 'ok', 'Queue: '.config('queue.default').', session: '.config('session.driver').', cache: '.config('cache.default'), 'Database: '.config('database.default')),
                $this->diskCheck(),
            ],
        ];
    }

    /** Checks that need a look (problems first, then warnings). */
    public function problems(): Collection
    {
        return collect($this->groups())
            ->flatMap(fn (array $checks, string $group) => array_map(fn (array $check) => [...$check, 'group' => $group], $checks))
            ->whereIn('state', ['fail', 'warn'])
            ->sortBy(fn (array $check) => $check['state'] === 'fail' ? 0 : 1)
            ->values();
    }

    /** One row per database queue: jobs waiting, and whether the oldest has waited too long for a worker. */
    private function queues(): array
    {
        $known = [
            'default' => ['Main queue (emails, notifications)', 'composer dev, or php artisan queue:work'],
            'drone-imagery' => ['Drone imagery queue', 'php artisan queue:work drone_imagery --queue=drone-imagery --timeout=7200 --tries=1'],
        ];

        if (! Schema::hasTable('jobs')) {
            return [['check' => $this->check('Queue', 'info', 'Queue: '.config('queue.default'), 'Not a database queue, so waiting jobs cannot be counted here.')]];
        }

        try {
            $rows = DB::table('jobs')
                ->selectRaw('queue, count(*) as waiting, min(available_at) as oldest, sum(case when reserved_at is not null then 1 else 0 end) as running')
                ->groupBy('queue')
                ->get()
                ->keyBy('queue');
        } catch (Throwable) {
            $rows = collect();
        }

        $queues = [];
        foreach ($known as $name => [$label, $command]) {
            $row = $rows->get($name);
            $waiting = (int) ($row->waiting ?? 0);
            $running = (int) ($row->running ?? 0);
            $oldest = $row?->oldest ? Carbon::createFromTimestamp((int) $row->oldest) : null;
            $stuck = $oldest !== null && $running === 0 && $oldest->lt(now()->subMinutes(self::STUCK_JOB_MINUTES));

            $queues[] = ['check' => $this->check(
                $label,
                $stuck ? 'fail' : 'ok',
                $waiting === 0 ? 'Nothing waiting' : $waiting.' waiting'.($running ? ', '.$running.' running' : ''),
                $stuck
                    ? 'The oldest job has waited since '.$oldest->diffForHumans().'. Start the worker: '.$command
                    : 'Worker: '.$command,
            )];
        }

        return $queues;
    }

    /** @return array{count: int, latest: Collection} */
    public function failedJobs(): array
    {
        if (! Schema::hasTable('failed_jobs')) {
            return ['count' => 0, 'latest' => collect()];
        }

        return [
            'count' => DB::table('failed_jobs')->count(),
            'latest' => DB::table('failed_jobs')->latest('failed_at')->limit(5)->get(['id', 'queue', 'payload', 'exception', 'failed_at'])
                ->map(fn ($job) => [
                    'queue' => $job->queue,
                    'job' => class_basename((string) (json_decode((string) $job->payload, true)['displayName'] ?? 'Job')),
                    // First line only: the trace stays in the database.
                    'error' => str((string) strtok((string) $job->exception, "\n"))->limit(240)->toString(),
                    'failed_at' => Carbon::parse($job->failed_at),
                ]),
        ];
    }

    private function genusCheck(MangroveSegmentationService $segmentation): array
    {
        if (! config('ml.genus.enabled', true)) {
            return $this->check('Genus detection', 'info', 'Turned off', 'ML_GENUS_SUGGEST is off.');
        }

        if ($segmentation->genusModel() === 'roboflow') {
            return $this->check('Genus detection', 'ok', 'Roboflow workflow', (string) config('ml.roboflow.genus_workflow'));
        }

        $path = $segmentation->genusWeightsPath();

        return $this->check(
            'Genus detection',
            $path !== null ? 'ok' : 'warn',
            $path !== null ? basename($path) : 'No genus model file',
            $path !== null ? 'YOLO genus model' : 'Upload one on AI Models, or set ML_GENUS_MODEL_PATH.',
        );
    }

    private function extentModelLabel(string $model): string
    {
        return match ($model) {
            'roboflow' => 'Roboflow workflow',
            'yolo' => 'YOLO canopy model',
            default => 'U-Net',
        };
    }

    private function diskCheck(): array
    {
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());

        if ($free === false || $total === false || $total <= 0) {
            return $this->check('Disk space', 'info', 'Unknown', 'Could not read the storage drive.');
        }

        $freeGb = $free / 1024 ** 3;

        return $this->check(
            'Disk space',
            $freeGb < self::LOW_DISK_GB ? 'warn' : 'ok',
            number_format($freeGb, 1).' GB free of '.number_format($total / 1024 ** 3, 0).' GB',
            'Drive holding storage/ (drone uploads, mosaics and tiles).',
        );
    }

    /** A file path, or (allowCommand) a bare command name found on PATH such as "python". */
    private function fileCheck(string $label, string $path, string $env, string $note, bool $allowCommand = false): array
    {
        $isBareCommand = $allowCommand && $path !== '' && ! str_contains($path, '/') && ! str_contains($path, '\\');

        if ($isBareCommand) {
            return $this->check($label, 'warn', $path.' (from PATH)', 'Set '.$env.' to a full path so the web server finds the same Python. '.$note);
        }

        return $this->check(
            $label,
            $path !== '' && is_file($path) ? 'ok' : 'fail',
            $path !== '' && is_file($path) ? 'Found' : 'Missing',
            ($path !== '' ? basename($path) : 'Not configured').' · '.$env.'. '.$note,
        );
    }

    /** @param  'ok'|'warn'|'fail'|'info'  $state */
    private function check(string $label, string $state, string $value, string $note = ''): array
    {
        return compact('label', 'state', 'value', 'note');
    }
}
