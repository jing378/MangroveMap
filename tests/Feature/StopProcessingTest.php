<?php

namespace Tests\Feature;

use App\Exceptions\ProcessingStopped;
use App\Jobs\FinalizeDroneImagery;
use App\Jobs\GenerateTiles;
use App\Jobs\SegmentDroneImagery;
use App\Models\DroneImageryLayer;
use App\Models\TileSource;
use App\Models\User;
use App\Support\ProcessingStop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** "Stop processing" on Drone Upload and the Tile Explorer (App\Support\ProcessingStop). */
class StopProcessingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Queue::fake();
    }

    private function layer(User $owner, array $attributes = []): DroneImageryLayer
    {
        return DroneImageryLayer::create(array_merge([
            'user_id' => $owner->id,
            'name' => 'Coastal survey',
            'status' => 'queued',
            'source_type' => 'batch',
        ], $attributes));
    }

    /** Pretends a worker is running a job on $key right now (its heartbeat). */
    private function markRunning(string $key): void
    {
        Cache::put("processing-stop:{$key}:running", true, 60);
    }

    public function test_stopping_a_queued_upload_removes_it_and_its_files(): void
    {
        $owner = User::factory()->create();
        $layer = $this->layer($owner);
        Storage::disk('local')->put("drone-imagery/uploads/{$layer->id}/a.tif", 'tif');

        $this->actingAs($owner)->postJson(route('drone-imagery.stop', $layer->id))
            ->assertOk()
            ->assertJson(['state' => 'deleted']);

        $this->assertModelMissing($layer);
        Storage::disk('local')->assertMissing("drone-imagery/uploads/{$layer->id}/a.tif");
    }

    public function test_a_running_job_is_asked_to_stop_and_the_page_sees_stopping(): void
    {
        $owner = User::factory()->create();
        $layer = $this->layer($owner, ['status' => 'processing']);
        $key = ProcessingStop::droneKey($layer->id);
        $this->markRunning($key);

        $this->actingAs($owner)->postJson(route('drone-imagery.stop', $layer->id))
            ->assertStatus(202)
            ->assertJson(['state' => 'stopping']);

        // The job does the clean-up when it notices; until then the layer stays and shows "Stopping…".
        $this->assertModelExists($layer);
        $this->assertTrue(ProcessingStop::requested($key));
        $this->actingAs($owner)->getJson(route('drone-imagery.index'))
            ->assertJsonPath('layers.0.stopping', true);
    }

    public function test_stopping_a_queued_finalize_keeps_the_layer_to_confirm_again(): void
    {
        $owner = User::factory()->create();
        $layer = $this->layer($owner, ['status' => 'finalizing']);

        $this->actingAs($owner)->postJson(route('drone-imagery.stop', $layer->id))
            ->assertOk()
            ->assertJson(['state' => 'stopped']);

        $layer->refresh();
        $this->assertSame('failed', $layer->status);
        $this->assertSame(FinalizeDroneImagery::STOPPED_MESSAGE, $layer->error_message);
    }

    public function test_stopping_the_ai_marks_only_that_step(): void
    {
        $owner = User::factory()->create();
        $layer = $this->layer($owner, ['status' => 'awaiting_review', 'segmentation_status' => 'queued']);

        $this->actingAs($owner)->postJson(route('drone-imagery.stop', $layer->id))->assertOk();

        $layer->refresh();
        $this->assertSame('awaiting_review', $layer->status);
        $this->assertSame('failed', $layer->segmentation_status);
        $this->assertSame(ProcessingStopped::MESSAGE, $layer->segmentation_error);
    }

    public function test_only_the_owner_can_stop_and_only_while_busy(): void
    {
        $owner = User::factory()->create();
        $layer = $this->layer($owner);

        $this->actingAs(User::factory()->create(['role' => 'expert']))
            ->postJson(route('drone-imagery.stop', $layer->id))
            ->assertNotFound();

        $layer->update(['status' => 'awaiting_review']);
        $this->actingAs($owner)->postJson(route('drone-imagery.stop', $layer->id))->assertStatus(409);
    }

    public function test_a_job_stopped_while_queued_skips_itself(): void
    {
        $owner = User::factory()->create();
        $layer = $this->layer($owner, ['status' => 'awaiting_review', 'segmentation_status' => 'failed', 'segmentation_error' => ProcessingStopped::MESSAGE]);
        ProcessingStop::request(ProcessingStop::droneKey($layer->id));

        app()->call([new SegmentDroneImagery($layer->id), 'handle']);

        // Untouched (it would have set "processing"), and the request is used up.
        $this->assertSame('failed', $layer->fresh()->segmentation_status);
        $this->assertFalse(ProcessingStop::requested(ProcessingStop::droneKey($layer->id)));
    }

    public function test_tile_explorer_stop_marks_queued_sizes_and_asks_running_ones(): void
    {
        $owner = User::factory()->create();
        $source = TileSource::create([
            'user_id' => $owner->id,
            'name' => 'Brgy survey',
            'original_name' => 'survey.tif',
            'stored_path' => 'tile-explorer/1/source.tif',
            'file_size' => 6,
        ]);
        $queued = $source->tileSets()->create(['tile_size' => 640, 'status' => 'queued']);
        $running = $source->tileSets()->create(['tile_size' => 1024, 'status' => 'processing']);
        $ready = $source->tileSets()->create(['tile_size' => 256, 'status' => 'ready']);
        $this->markRunning(ProcessingStop::tilesKey($running->id));

        $this->actingAs($owner)->postJson(route('tile-explorer.sources.stop', $source->id))
            ->assertStatus(202);

        $this->assertSame('failed', $queued->fresh()->status);
        $this->assertSame(ProcessingStopped::MESSAGE, $queued->fresh()->error_message);
        $this->assertSame('processing', $running->fresh()->status); // the worker finishes the stop
        $this->assertTrue(ProcessingStop::requested(ProcessingStop::tilesKey($running->id)));
        $this->assertSame('ready', $ready->fresh()->status);

        // The queued job, when its turn comes, does nothing.
        app()->call([new GenerateTiles($queued->id), 'handle']);
        $this->assertSame('failed', $queued->fresh()->status);
    }
}
