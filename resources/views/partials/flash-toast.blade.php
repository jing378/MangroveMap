{{-- Shows the session's success/info/error flash (and, if asked, the first validation error) with the
     shared toast from partials.action-feedback. Include it in a page's scripts section.
     "info" is a regular admin's decision sent to a super admin for approval (App\Services\AdminActions). --}}
@php($flashError = session('error') ?? (($withValidationErrors ?? false) && $errors->any() ? $errors->first() : null))
@if (session('success') || session('info') || $flashError)
<script>
    @if (session('success'))
    window.AppActions?.notify(@json(session('success')));
    @endif
    @if (session('info'))
    window.AppActions?.notify(@json(session('info')), 'success', {
        title: 'Sent for approval',
        icon: 'bi-hourglass-split',
        timeout: 9000,
        action: { href: @json(route('admin.approvals.index')), label: 'View requests' },
    });
    @endif
    @if ($flashError)
    window.AppActions?.notify(@json($flashError), 'error');
    @endif
</script>
@endif
