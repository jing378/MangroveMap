<div class="table-container layer-table-container">
    <table class="table layer-table">
        <thead>
            <tr>
                <th>Layer</th>
                <th>Uploaded by</th>
                <th>Stage</th>
                <th>AI segmentation</th>
                <th>Uploaded</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse($layers as $layer)
            @php
            $stage = $layer->stage();
            $waitingSince = $stage === 'waiting_owner' ? $layer->waitingForOwnerSince() : null;
            $staleDraft = $waitingSince?->lt(now()->subDays(\App\Models\DroneImageryLayer::STALE_DRAFT_DAYS));
            $segmentationClass = match ($layer->segmentation_status) {
                'ready' => 'success',
                'failed' => 'rejected',
                'queued', 'processing' => 'pending',
                default => 'secondary',
            };
            // Map tiles once ready, the review image while it awaits its owner's review, else nothing to preview.
            $imagery = \App\Http\Controllers\MapLayerController::imageryPreviewAttributes($layer);
            @endphp
            {{-- Clicking the row shows it on the preview map (map-layers-scripts). Relative URLs: absolute ones can
                 come out as http:// behind the https tunnel and get blocked. --}}
            <tr class="layer-row" data-layer-id="i{{ $layer->id }}"
                @if($imagery !== [])
                data-preview tabindex="0" title="Show on the preview map"
                data-kind="imagery"
                data-name="{{ $layer->name }}"
                @foreach($imagery as $attribute => $value) data-{{ $attribute }}="{{ $value }}" @endforeach
                @if($layerDelineation = $layer->delineation)
                {{-- The delineation submitted from this imagery, drawn on it (its status colour). --}}
                data-features='@json(\App\Http\Controllers\EndUserController::sanitizeFeaturesForMap($layerDelineation->features))'
                data-delineation-status="{{ \App\Http\Controllers\MapLayerController::delineationStatus($layerDelineation)[0] }}"
                @if($layerDelineation->is_rejected && ! $layerDelineation->is_approved) data-rejected @endif
                @elseif($layer->segmentation_status === 'ready')
                data-segmentation-url="{{ route('drone-imagery.segmentation.show', $layer->id, false) }}"
                @endif
                @endif>
                <td class="cell-title">
                    <div class="user-name">{{ $layer->name }}</div>
                    <div class="muted">{{ $layer->files_count }} {{ \Illuminate\Support\Str::plural('file', $layer->files_count) }} · {{ \App\Http\Controllers\MapLayerController::formatBytes((int) $layer->files_sum_file_size) }} · {{ $layer->source_type === 'batch' ? 'Survey batch' : 'Single GeoTIFF' }}</div>
                    <div class="muted linked-record">
                        @if($layer->delineation)
                        @php [$linkedLabel, $linkedClass] = \App\Http\Controllers\MapLayerController::delineationStatus($layer->delineation); @endphp
                        <a class="cross-link" href="{{ route('admin.map-layers.index', ['delineation' => $layer->delineation->id]) }}"
                            title="Open the delineation submitted from this imagery"><i class="bi bi-bounding-box"></i> Delineation</a>
                        <span class="badge {{ $linkedClass }}">{{ $linkedLabel }}</span>
                        @else
                        <i class="bi bi-bounding-box"></i> No delineation yet
                        @endif
                    </div>
                </td>
                <td data-label="Owner" class="cell-owner">
                    <div class="cell-value">
                        <div>{{ $layer->user?->name ?? 'Deleted user' }}</div>
                        <div class="muted">{{ $layer->user?->roleLabel() }}</div>
                    </div>
                </td>
                <td data-label="Stage" class="cell-status">
                    <div class="cell-value">
                        <span class="badge {{ \App\Http\Controllers\MapLayerController::STAGE_BADGES[$stage] }}">{{ \App\Models\DroneImageryLayer::STAGES[$stage] }}</span>
                        @if($waitingSince)
                        {{-- The AI's areas are only a draft until the owner corrects and confirms them on Drone Upload. --}}
                        <div class="muted {{ $staleDraft ? 'status-stale' : '' }}" title="The owner has not confirmed the mangrove areas yet">
                            {{ $layer->segmentation_status === 'ready' ? 'AI draft ready' : 'No AI draft, processed' }} {{ $waitingSince->diffForHumans() }}
                        </div>
                        @endif
                        @if($layer->status === 'failed' && $layer->error_message)
                        <div class="muted clamp status-note" title="{{ $layer->error_message }}">{{ $layer->error_message }}</div>
                        @endif
                    </div>
                </td>
                <td data-label="AI" class="cell-meta">
                    <div class="cell-value">
                        <span class="badge {{ $segmentationClass }}">{{ $layer->segmentation_status ? ucfirst($layer->segmentation_status) : 'Not run' }}</span>
                        @if($layer->segmentation_status === 'failed' && $layer->segmentation_error)
                        <div class="muted clamp status-note" title="{{ $layer->segmentation_error }}">{{ $layer->segmentation_error }}</div>
                        @endif
                        @php
                        $topGenus = \App\Http\Controllers\MapLayerController::topGenus($layer);
                        $canopies = $layer->classification_stats['canopy_count'] ?? null;
                        @endphp
                        @if($topGenus || $canopies !== null)
                        <div class="muted">
                            {{ $topGenus ? 'Genus: '.$topGenus : '' }}{{ $topGenus && $canopies !== null ? ' · ' : '' }}{{ $canopies !== null ? number_format($canopies).' '.\Illuminate\Support\Str::plural('canopy', $canopies) : '' }}
                        </div>
                        @elseif($layer->classification_status === 'failed')
                        <div class="muted status-note">Genus detection failed</div>
                        @endif
                    </div>
                </td>
                <td data-label="Uploaded" class="cell-area nowrap">{{ $layer->created_at?->format('M j, Y') ?? '—' }}</td>
                <td class="cell-actions">
                    <div class="row-actions">
                        @if($stage === 'waiting_owner' && $layer->user)
                        {{-- Waiting for its owner: remind them to confirm the AI's mangrove areas. --}}
                        @include('admin.partials.reminder-bell', [
                            'kind' => \App\Models\AdminReminder::DRONE_LAYER,
                            'target' => $layer->id,
                            'title' => 'Remind the owner to confirm the areas',
                            'who' => $layer->user->name.' is reminded to check and confirm the mangrove areas of "'.$layer->name.'".',
                            'recent' => $reminders[$layer->id] ?? null,
                        ])
                        @endif
                        @if($layer->status === 'failed')
                        <form method="POST" action="{{ route('admin.map-layers.imagery.reprocess', $layer) }}"
                            data-confirm="Retry processing?" data-confirm-message="&quot;{{ $layer->name }}&quot; is processed again in the background."
                            data-confirm-label="Retry" data-busy-label="Retrying...">
                            @csrf
                            <button type="submit" class="action-btn" title="Retry processing"><i class="bi bi-arrow-repeat"></i></button>
                        </form>
                        @endif
                        @php($waiting = $approvalRequests->get($layer->id))
                        @if($waiting)
                        @include('admin.partials.awaiting-approval', ['requests' => $waiting])
                        @elseif(! ($layer->isProcessing() || $layer->isSegmenting()))
                        {{-- A regular admin's delete waits for a super admin (AdminActions). --}}
                        <form method="POST" action="{{ route('admin.map-layers.imagery.destroy', $layer) }}"
                            data-confirm="{{ $needsApproval ? 'Ask to delete this record?' : 'Delete this record?' }}"
                            data-confirm-message="{{ $needsApproval ? 'A super administrator must approve this first; nothing changes until then. Once approved, ' : '' }}&quot;{{ $layer->name }}&quot; and all of its uploaded TIFFs and tiles are deleted. This cannot be undone.{{ $layer->delineation ? ' Its delineation "'.$layer->delineation->name.'" is deleted with it, and the owner is notified.' : '' }}"
                            data-confirm-label="{{ $needsApproval ? 'Send for approval' : 'Delete' }}" data-confirm-tone="danger" data-busy-label="{{ $needsApproval ? 'Sending...' : 'Deleting...' }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="action-btn delete" title="{{ $needsApproval ? 'Ask to delete (needs approval)' : 'Delete' }}"><i class="bi bi-trash"></i></button>
                        </form>
                        @endif
                    </div>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="6" class="empty-row">No drone imagery layers match these filters.</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>

@include('admin.partials.map-layers-pagination', ['paginator' => $layers, 'noun' => 'layer'])
