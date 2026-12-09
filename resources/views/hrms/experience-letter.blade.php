<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Experience Certificate</title>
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
    <div class="muted">Ref: {{ $separation->experience_letter_no }} · Date: {{ $separation->completed_at->format('d M Y') }}</div>
    <div class="title">Experience Certificate</div>
    <p>This is to certify that <strong>{{ $employee->full_name }}</strong> (Employee ID {{ $employee->employee_code }}) was employed with {{ $company->name }} from <strong>{{ $employee->joining_date->format('d M Y') }}</strong> to <strong>{{ $separation->approved_last_day->format('d M Y') }}</strong> as <strong>{{ $employee->designation?->name ?? 'Employee' }}</strong> in the {{ $employee->department?->name ?? 'organisation' }} department.</p>
    <p>During this period the conduct of {{ $employee->first_name }} was found to be satisfactory. We wish {{ $employee->first_name }} all the best in future endeavours.</p>
    <div class="sign">Authorised signatory<br><span class="muted">Human Resources, {{ $company->name }}</span></div>
</body>
</html>
