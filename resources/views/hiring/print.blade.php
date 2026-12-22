@extends('layouts.print', [
    'title' => 'Hiring & Requisitions Report',
    'subtitle' => 'Candidate pipeline and branch hiring budgets',
    'orientation' => 'portrait',
])

@section('content')
    @if ($candidates->isNotEmpty())
        <h2>Candidates ({{ $candidates->count() }})</h2>
        <table>
            <thead><tr><th>Name</th><th>Branch</th><th>Designation</th><th>Stage</th><th>Applied</th></tr></thead>
            <tbody>
                @foreach ($candidates as $c)
                    <tr>
                        <td><strong>{{ $c->full_name }}</strong></td>
                        <td>{{ $c->branch?->name ?? '—' }}</td>
                        <td>{{ $c->designation?->name ?? '—' }}</td>
                        <td>{{ ucfirst($c->status) }}</td>
                        <td class="mono">{{ $c->created_at?->format('Y-m-d') ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($budgets->isNotEmpty())
        <h2>Hiring Budgets ({{ $budgets->count() }})</h2>
        <table>
            <thead><tr><th>Branch</th><th>Department</th><th>Designation</th><th class="num">Headcount</th><th>Status</th></tr></thead>
            <tbody>
                @foreach ($budgets as $b)
                    <tr>
                        <td>{{ $b->branch?->name ?? '—' }}</td>
                        <td>{{ $b->department?->name ?? '—' }}</td>
                        <td>{{ $b->designation?->name ?? '—' }}</td>
                        <td class="num">{{ $b->headcount_limit ?? '—' }}</td>
                        <td>{{ ucfirst($b->status) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endsection
