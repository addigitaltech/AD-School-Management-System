<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Score recording sheet</title>
    <style>
        @page{size:A4 landscape;margin:10mm}*{box-sizing:border-box}body{font-family:DejaVu Sans,Arial,sans-serif;color:#172033;font-size:9px;margin:0}
        h1{font-size:15px;margin:0 0 3px;color:#102744}p{margin:2px 0 7px;color:#475569}
        .sheet{width:100%;border-collapse:collapse}.sheet th,.sheet td{border:1px solid #94a3b8;padding:3px 4px;text-align:center;vertical-align:middle}
        .sheet th{background:#102744;color:#fff;font-weight:bold}.sheet td{height:19px}.sheet td.name{text-align:left}.sheet td.id{font-size:8px}
        .sheet small{font-weight:normal;font-size:7px}
        .sign{width:100%;border-collapse:collapse;margin-top:16px}.sign td{width:33%;padding:0 12px;text-align:center;font-size:8px;color:#475569}
        .sign .line{border-bottom:1px solid #172033;height:26px}
        .foot{font-size:7px;color:#64748b;margin-top:8px}
    </style>
</head>
<body>
@php
    $labels = ['ca1' => 'CA 1', 'ca2' => 'CA 2', 'ca3' => 'CA 3', 'exam' => 'Exam'];
    $used = array_keys(array_filter($maxima, fn ($max) => $max > 0));
@endphp
    <h1>{{ $settings->school_name }} — Score recording sheet</h1>
    <p><strong>{{ $assignment->subject?->name }}</strong> &nbsp;|&nbsp; {{ $classLabel }} &nbsp;|&nbsp; {{ $term->session?->name }} · {{ $term->name }}@if($teacherName) &nbsp;|&nbsp; Teacher: {{ $teacherName }}@endif</p>
    <table class="sheet">
        <thead>
            <tr>
                <th style="width:26px">No.</th><th style="width:90px">Student ID</th><th>Student name</th>
                @foreach($used as $key)<th style="width:52px">{{ $labels[$key] }}<br><small>/ {{ $maxima[$key] }}</small></th>@endforeach
                <th style="width:48px">Total<br><small>/ 100</small></th><th style="width:40px">Grade</th><th style="width:110px">Remark / absent / not offered</th>
            </tr>
        </thead>
        <tbody>
        @forelse($students as $student)
            <tr>
                <td>{{ $loop->iteration }}</td>
                <td class="id">{{ $student->student_number }}</td>
                <td class="name">{{ strtoupper($student->last_name) }}, {{ trim($student->first_name.' '.$student->other_names) }}</td>
                @foreach($used as $key)<td></td>@endforeach
                <td></td><td></td><td></td>
            </tr>
        @empty
            <tr><td colspan="{{ 6 + count($used) }}">No active students are in this class yet.</td></tr>
        @endforelse
        </tbody>
    </table>
    <table class="sign"><tr>
        <td><div class="line"></div>Subject teacher (name, signature, date)</td>
        <td><div class="line"></div>Class teacher / Head of department</td>
        <td><div class="line"></div>Proprietor / Head of school</td>
    </tr></table>
    <p class="foot">Sheet code {{ $code }} · Printed {{ now()->format('d M Y') }}. Marks written here must be entered on the school portal or uploaded using the Excel sheet.</p>
</body>
</html>
