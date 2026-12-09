<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <title>Payslip · {{ $item->employee->employee_code }}</title>
    <style>
        body { color: #0f172a; font: 14px/1.6 DejaVu Sans, sans-serif; margin: 2rem; }
        h1 { font-size: 22px; }
        table { border-collapse: collapse; width: 100%; margin-top: 1.5rem; }
        th, td { border-bottom: 1px solid #cbd5e1; padding: 8px; text-align: left; }
        .amount { text-align: right; }
        .total { font-weight: bold; }
    </style>
</head>
<body>
    <h1>Payroll statement</h1>
    <p>{{ $item->employee_snapshot['full_name'] ?? $item->employee->full_name }} · {{ $item->employee_snapshot['employee_code'] ?? $item->employee->employee_code }} · {{ $item->employee_snapshot['branch_name'] ?? $item->employee->branch->name }}</p>
    <p>Period: {{ $run->period_starts_on->format('M j, Y') }} – {{ $run->period_ends_on->format('M j, Y') }}</p>
    <table>
        <thead><tr><th>Component</th><th>Type</th><th class="amount">Amount ({{ $item->currency_code }})</th></tr></thead>
        <tbody>
            @foreach ($item->components as $component)
                <tr><td>{{ $component->name }}</td><td>{{ ucfirst($component->component_type) }}</td><td class="amount">{{ number_format((float) $component->amount, 2) }}</td></tr>
            @endforeach
            <tr class="total"><td colspan="2">Earnings</td><td class="amount">{{ number_format((float) $item->earnings_total, 2) }}</td></tr>
            <tr class="total"><td colspan="2">Deductions</td><td class="amount">{{ number_format((float) $item->deductions_total, 2) }}</td></tr>
            <tr class="total"><td colspan="2">Net amount</td><td class="amount">{{ number_format((float) $item->net_total, 2) }}</td></tr>
        </tbody>
    </table>
    @if ($item->adjustments->isNotEmpty())
        <h2>Recorded adjustments (not included in this finalized run)</h2>
        <table><thead><tr><th>Reason</th><th class="amount">Amount ({{ $item->currency_code }})</th></tr></thead><tbody>
            @foreach ($item->adjustments as $adjustment)
                <tr><td>{{ $adjustment->reason }}</td><td class="amount">{{ number_format((float) $adjustment->amount, 2) }}</td></tr>
            @endforeach
        </tbody></table>
    @endif
</body>
</html>
