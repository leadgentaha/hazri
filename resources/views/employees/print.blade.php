<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Employee profile · {{ $employee->employee_code }}</title>
    <style>
        body { color: #0f172a; font: 14px/1.5 system-ui, sans-serif; margin: 2rem auto; max-width: 760px; padding: 0 1rem; }
        h1, h2 { margin: 0; }
        h2 { font-size: 1rem; margin-top: 1.5rem; }
        dl { display: grid; gap: .5rem 1rem; grid-template-columns: 12rem 1fr; }
        dt { color: #475569; }
        dd { margin: 0; }
        .toolbar { margin-bottom: 1.5rem; }
        @media print { body { margin: 0; max-width: none; padding: 0; } .toolbar { display: none; } }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">Print profile</button>
        <a href="{{ route('employees.show', $employee) }}">Back to profile</a>
    </div>
    <header>
        <p>{{ $employee->employee_code }}</p>
        <h1>{{ $employee->full_name }}</h1>
        <p>{{ $employee->designation->name }} · {{ $employee->branch->name }}</p>
    </header>
    <section>
        <h2>Employment</h2>
        <dl>
            <dt>Employment status</dt><dd>{{ ucfirst($employee->status) }}</dd>
            <dt>Employment type</dt><dd>{{ $employee->employment_type }}</dd>
            <dt>Joining date</dt><dd>{{ $employee->joining_date->format('M j, Y') }}</dd>
            <dt>Branch</dt><dd>{{ $employee->branch->name }}</dd>
            <dt>Department</dt><dd>{{ $employee->department?->name ?? 'Not assigned' }}</dd>
            <dt>Reporting manager</dt><dd>{{ $employee->reportingManager?->full_name ?? 'Not assigned' }}</dd>
        </dl>
    </section>
    @if ($canPrintSensitive)
        <section>
            <h2>Personal contact</h2>
            <dl>
                <dt>Email</dt><dd>{{ $employee->email ?? 'Not provided' }}</dd>
                <dt>Phone</dt><dd>{{ $employee->phone ?? 'Not provided' }}</dd>
                <dt>Address</dt><dd>{{ $employee->address ?? 'Not provided' }}</dd>
                <dt>Emergency contact</dt><dd>{{ $employee->emergency_contact_name ?? 'Not provided' }}</dd>
                <dt>Emergency phone</dt><dd>{{ $employee->emergency_contact_phone ?? 'Not provided' }}</dd>
            </dl>
        </section>
    @else
        <p>Personal and emergency contact fields are restricted from print view.</p>
    @endif
    @if ($canPrintSalary)
        <section>
            <h2>Compensation history</h2>
            @forelse ($compensationRecords as $compensation)
                <dl>
                    <dt>Effective period</dt><dd>{{ $compensation->effective_from->format('M j, Y') }} – {{ $compensation->effective_until?->format('M j, Y') ?? 'Current' }}</dd>
                    <dt>Basic salary</dt><dd>{{ $compensation->currency_code }} {{ number_format((float) $compensation->basic_salary, 2) }}</dd>
                    @foreach ($compensation->allowances as $allowance)
                        <dt>{{ $allowance['name'] }}</dt><dd>{{ $compensation->currency_code }} {{ number_format((float) $allowance['amount'], 2) }}</dd>
                    @endforeach
                </dl>
            @empty
                <p>No compensation history recorded.</p>
            @endforelse
        </section>
    @endif
    @if ($canPrintBank)
        <section>
            <h2>Bank details</h2>
            @forelse ($bankDetails as $bankDetail)
                <dl>
                    <dt>Effective period</dt><dd>{{ $bankDetail->effective_from->format('M j, Y') }} – {{ $bankDetail->effective_until?->format('M j, Y') ?? 'Current' }}</dd>
                    <dt>Bank</dt><dd>{{ $bankDetail->bank_name }}</dd>
                    <dt>Account holder</dt><dd>{{ $bankDetail->account_holder }}</dd>
                    <dt>Account number</dt><dd>{{ $bankDetail->account_number }}</dd>
                    <dt>IBAN</dt><dd>{{ $bankDetail->iban ?? 'Not provided' }}</dd>
                </dl>
            @empty
                <p>No bank details recorded.</p>
            @endforelse
        </section>
    @endif
</body>
</html>
