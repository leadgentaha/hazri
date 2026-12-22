@extends('layouts.print', [
    'title' => 'HR Letters Register',
    'subtitle' => $letters->count().' issued letter(s)',
    'orientation' => 'portrait',
])

@section('content')
    @if ($truncated)
        <p class="trunc-note">Showing the first 300 of {{ number_format($totalMatching) }} letters.</p>
    @endif

    <table>
        <thead>
            <tr>
                <th>Document #</th>
                <th>Title</th>
                <th>Employee</th>
                <th>Branch</th>
                <th>Issued on</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($letters as $letter)
                <tr>
                    <td class="mono">{{ $letter->document_number }}</td>
                    <td><strong>{{ $letter->title }}</strong></td>
                    <td>{{ $letter->employee->employee_code }} · {{ $letter->employee->full_name }}</td>
                    <td>{{ $letter->employee->branch?->name ?? '—' }}</td>
                    <td class="mono">{{ $letter->issued_on?->format('Y-m-d') ?? '—' }}</td>
                    <td>{{ ucfirst($letter->status) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted" style="text-align:center;padding:16px;">No letters match the current filters.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
