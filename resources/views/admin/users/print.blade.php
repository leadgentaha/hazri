@extends('layouts.print', [
    'title' => 'User & Access Management Report',
    'subtitle' => $users->count().' user account(s)',
    'orientation' => 'portrait',
])

@section('content')
    <table>
        <thead>
            <tr>
                <th>Name</th>
                <th>Email</th>
                <th>Roles</th>
                <th>Branches</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($users as $u)
                <tr>
                    <td><strong>{{ $u->name }}</strong></td>
                    <td class="mono">{{ $u->email }}</td>
                    <td>{{ $u->roles->pluck('name')->implode(', ') ?: '—' }}</td>
                    <td>{{ $u->branches->pluck('name')->implode(', ') ?: 'All / None' }}</td>
                    <td>{{ $u->is_active ? 'Active' : 'Inactive' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted" style="text-align:center;padding:16px;">No users match the current filters.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
