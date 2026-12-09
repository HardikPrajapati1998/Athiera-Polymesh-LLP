<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Relieving Letter</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #1e293b; line-height: 1.7; }
        h1 { font-size: 18px; margin: 0; }
        .muted { color: #64748b; }
        .title { text-align: center; font-size: 15px; font-weight: bold; margin: 36px 0 22px; text-transform: uppercase; letter-spacing: 1px; }
        .sign { margin-top: 70px; }
    </style>
</head>
<body>
    <h1>{{ $company->name }}</h1>
    <div class="muted">Ref: {{ $separation->relieving_letter_no }} · Date: {{ $separation->completed_at->format('d M Y') }}</div>
    <div class="title">Relieving Letter</div>
    <p>To whom it may concern,</p>
    <p>This is to confirm that <strong>{{ $employee->full_name }}</strong> (Employee ID {{ $employee->employee_code }}), who joined {{ $company->name }} on {{ $employee->joining_date->format('d M Y') }} as <strong>{{ $employee->designation?->name ?? 'Employee' }}</strong> in the {{ $employee->department?->name ?? 'organisation' }} department, has been relieved from duties with effect from the close of business on <strong>{{ $separation->approved_last_day->format('d M Y') }}</strong>.</p>
    <p>All dues have been cleared and the final settlement has been processed. We thank {{ $employee->first_name }} for the contribution to the company and wish them success in the future.</p>
    <div class="sign">Authorised signatory<br><span class="muted">Human Resources, {{ $company->name }}</span></div>
</body>
</html>
