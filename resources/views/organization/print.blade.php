@extends('layouts.print', [
    'title' => 'Organization Directory',
    'subtitle' => 'Branches, departments & designations',
    'orientation' => 'portrait',
])

@section('content')
    <h2>Branches ({{ $branches->count() }})</h2>
    <table>
        <thead><tr><th>Code</th><th>Branch</th><th class="num">Departments</th><th class="num">Employees</th><th>Status</th></tr></thead>
        <tbody>
            @foreach ($branches as $branch)
                <tr>
                    <td class="mono">{{ $branch->code }}</td>
                    <td><strong>{{ $branch->name }}</strong></td>
                    <td class="num">{{ $branch->departments_count }}</td>
                    <td class="num">{{ $branch->employees_count }}</td>
                    <td>{{ $branch->is_active ? 'Active' : 'Inactive' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>Departments ({{ $departments->count() }})</h2>
    <table>
        <thead><tr><th>Department</th><th>Branch</th><th class="num">Employees</th><th>Status</th></tr></thead>
        <tbody>
            @foreach ($departments as $dept)
                <tr>
                    <td><strong>{{ $dept->name }}</strong></td>
                    <td>{{ $dept->branch?->name ?? '—' }}</td>
                    <td class="num">{{ $dept->employees_count }}</td>
                    <td>{{ $dept->is_active ? 'Active' : 'Inactive' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>Designations ({{ $designations->count() }})</h2>
    <table>
        <thead><tr><th>Designation</th><th class="num">Employees</th><th>Status</th></tr></thead>
        <tbody>
            @foreach ($designations as $des)
                <tr>
                    <td><strong>{{ $des->name }}</strong></td>
                    <td class="num">{{ $des->employees_count }}</td>
                    <td>{{ $des->is_active ? 'Active' : 'Inactive' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection
