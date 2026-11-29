{{-- "Awaiting approval" pill for a record with decisions waiting for a super admin (App\Services\AdminActions).
     $requests: the record's pending AdminActionRequests (a collection, may be empty or null). --}}
@if (($requests ?? null) && $requests->isNotEmpty())
<a href="{{ route('admin.approvals.index') }}" class="approval-pill" title="{{ $requests->map->summary()->join(' · ') }}">
    <i class="bi bi-hourglass-split" aria-hidden="true"></i> Awaiting approval
</a>
@endif
