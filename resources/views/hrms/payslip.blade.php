<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Payslip {{ $payslip->number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1e293b; }
        h1 { font-size: 16px; margin: 0; }
        h2 { font-size: 12px; margin: 18px 0 6px; text-transform: uppercase; color: #475569; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 5px 6px; border-bottom: 1px solid #e2e8f0; text-align: left; vertical-align: top; }
        th { background: #f1f5f9; }
        .right { text-align: right; }
        .muted { color: #64748b; }
        .total td { font-weight: bold; border-top: 2px solid #94a3b8; }
        .net { margin-top: 14px; padding: 10px; background: #f1f5f9; font-size: 14px; font-weight: bold; }
    </style>
</head>
<body>
    <h1>{{ $company->name }}</h1>
    <p class="muted">Payslip for {{ $item->period->format('F Y') }} &middot; {{ $payslip->number }}</p>

    <table>
        <tr><td class="muted">Employee</td><td>{{ $employee->full_name }} ({{ $employee->employee_code }})</td><td class="muted">Department</td><td>{{ $employee->department?->name ?? '-' }}</td></tr>
        <tr><td class="muted">Designation</td><td>{{ $employee->designation?->name ?? '-' }}</td><td class="muted">Date of joining</td><td>{{ $employee->joining_date->format('d M Y') }}</td></tr>
        <tr><td class="muted">Paid days</td><td>{{ rtrim(rtrim(number_format($item->payable_days, 2), '0'), '.') }} of {{ $item->calendar_days }}</td><td class="muted">Loss of pay days</td><td>{{ rtrim(rtrim(number_format($item->lop_days, 2), '0'), '.') }}</td></tr>
        @if ($bankAccount)
            <tr><td class="muted">Bank account</td><td>{{ $bankAccount }}</td><td class="muted">Bank</td><td>{{ $employee->bankDetail?->bank_name }}</td></tr>
        @endif
    </table>

    <h2>Earnings</h2>
    <table>
        <tr><th>Component</th><th class="right">Amount</th></tr>
        @foreach ($item->earnings as $row)
            <tr><td>{{ $row['name'] }}</td><td class="right">{{ number_format($row['amount'], 2) }}</td></tr>
        @endforeach
        <tr class="total"><td>Gross earnings</td><td class="right">{{ number_format($item->gross, 2) }}</td></tr>
    </table>

    <h2>Deductions</h2>
    <table>
        <tr><th>Component</th><th class="right">Amount</th></tr>
        @forelse ($item->deductions as $row)
            <tr><td>{{ $row['name'] }}</td><td class="right">{{ number_format($row['amount'], 2) }}</td></tr>
        @empty
            <tr><td class="muted" colspan="2">No deductions</td></tr>
        @endforelse
        @if ($item->manual_adjustment != 0)
            <tr><td>Correction: {{ $item->adjustment_reason }}</td><td class="right">{{ number_format($item->manual_adjustment, 2) }}</td></tr>
        @endif
        <tr class="total"><td>Total deductions</td><td class="right">{{ number_format($item->total_deductions, 2) }}</td></tr>
    </table>

    <div class="net">Net pay: {{ number_format($item->net, 2) }}</div>
    <p class="muted">This is a system-generated payslip.</p>
</body>
</html>
