<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Certificate {{ $certificate->number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #1e293b; text-align: center; }
        .frame { border: 6px double #4338ca; padding: 40px 30px; margin: 10px; }
        h1 { font-size: 30px; margin: 10px 0 4px; letter-spacing: 3px; text-transform: uppercase; color: #4338ca; }
        .muted { color: #64748b; font-size: 12px; }
        .name { font-size: 28px; font-weight: bold; margin: 18px 0 6px; }
        .program { font-size: 20px; font-weight: bold; margin: 12px 0; }
        .meta { margin-top: 36px; font-size: 11px; color: #475569; }
    </style>
</head>
<body>
    <div class="frame">
        <div class="muted">{{ $company->name }}</div>
        <h1>Certificate of Completion</h1>
        <p class="muted">This is to certify that</p>
        <div class="name">{{ $employee->full_name }}</div>
        <p class="muted">({{ $employee->employee_code }}) has successfully completed</p>
        <div class="program">{{ $program->title }}</div>
        <p class="muted">{{ $program->start_date->format('d M Y') }} – {{ $program->end_date->format('d M Y') }}@if($program->trainer) · Trainer: {{ $program->trainer->name }}@endif</p>
        @if($enrollment->score !== null)<p class="muted">Score: {{ rtrim(rtrim(number_format($enrollment->score, 2), '0'), '.') }}</p>@endif
        <p class="meta">Certificate No. {{ $certificate->number }} · Issued on {{ $certificate->issued_on->format('d M Y') }}</p>
    </div>
</body>
</html>
