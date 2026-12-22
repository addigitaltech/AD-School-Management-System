<x-filament-panels::page>
    @php
        $r = $this->report();
        $bar = fn ($value, $color = '#0d6b35') => '<div style="background:rgba(120,120,120,.2);border-radius:4px;height:9px;min-width:70px"><div style="width:'.max(0, min(100, (float) $value)).'%;background:'.$color.';height:9px;border-radius:4px"></div></div>';
    @endphp

    <div style="display:flex;flex-wrap:wrap;gap:.75rem;align-items:center">
        <label style="font-size:.85rem">Term
            <select wire:model.live="termId" style="margin-left:.4rem;padding:.45rem .6rem;border:1px solid rgba(120,120,120,.4);border-radius:8px;background:transparent;color:inherit">
                @foreach($this->termOptions() as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach
            </select>
        </label>
        <label style="font-size:.85rem">Class
            <select wire:model.live="classId" style="margin-left:.4rem;padding:.45rem .6rem;border:1px solid rgba(120,120,120,.4);border-radius:8px;background:transparent;color:inherit">
                <option value="">All classes</option>
                @foreach($this->classOptions() as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach
            </select>
        </label>
    </div>

    @if(! $r['hasData'])
        <x-filament::section heading="No published results for this selection" description="These figures use published results only, the same results parents and students see on report cards. Publish results first, or choose another term or class."></x-filament::section>
    @else
        <p style="font-size:.85rem;opacity:.75;margin:0">{{ $r['term'] }} · pass mark {{ rtrim(rtrim(number_format($r['passMark'], 1), '0'), '.') }}% · published results only</p>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:.75rem">
            @foreach([
                ['Students assessed', number_format($r['overall']['students'])],
                ['Result lines', number_format($r['overall']['lines'])],
                ['Average score', $r['overall']['average'].'%'],
                ['Pass rate', $r['overall']['pass_rate'].'%'],
            ] as [$label, $value])
                <div style="border:1px solid rgba(120,120,120,.3);border-radius:12px;padding:.8rem 1rem"><div style="font-size:.78rem;opacity:.7">{{ $label }}</div><div style="font-size:1.6rem;font-weight:700">{{ $value }}</div></div>
            @endforeach
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:1rem">
            <x-filament::section heading="Most-performing subjects" description="Highest average score. Subjects with fewer than {{ $r['minLines'] }} scored lines are left out.">
                @forelse($r['top'] as $subject)
                    <div style="padding:.45rem 0;border-bottom:1px solid rgba(120,120,120,.18)">
                        <div style="display:flex;justify-content:space-between;gap:.5rem"><strong>{{ $loop->iteration }}. {{ $subject['name'] }}</strong><span>{{ $subject['average'] }}%</span></div>
                        {!! $bar($subject['average']) !!}
                        <div style="font-size:.78rem;opacity:.7;margin-top:.2rem">Pass rate {{ $subject['pass_rate'] }}% · {{ $subject['lines'] }} students</div>
                    </div>
                @empty
                    <p style="opacity:.7">Not enough scored lines to rank subjects yet.</p>
                @endforelse
            </x-filament::section>

            <x-filament::section heading="Subjects needing support" description="Lowest average score.">
                @forelse($r['bottom'] as $subject)
                    <div style="padding:.45rem 0;border-bottom:1px solid rgba(120,120,120,.18)">
                        <div style="display:flex;justify-content:space-between;gap:.5rem"><strong>{{ $subject['name'] }}</strong><span>{{ $subject['average'] }}%</span></div>
                        {!! $bar($subject['average'], '#b45309') !!}
                        <div style="font-size:.78rem;opacity:.7;margin-top:.2rem">Pass rate {{ $subject['pass_rate'] }}% · {{ $subject['lines'] }} students</div>
                    </div>
                @empty
                    <p style="opacity:.7">Nothing to flag yet.</p>
                @endforelse
            </x-filament::section>
        </div>

        <x-filament::section heading="Classes compared" description="Average score and pass rate for every class in this term.">
            <div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;font-size:.9rem">
                <thead><tr style="text-align:left;opacity:.7"><th style="padding:.4rem">Class</th><th style="padding:.4rem">Students</th><th style="padding:.4rem">Average</th><th style="padding:.4rem;min-width:120px"></th><th style="padding:.4rem">Pass rate</th></tr></thead>
                <tbody>@foreach($r['classes'] as $class)
                    <tr style="border-top:1px solid rgba(120,120,120,.18)"><td style="padding:.4rem"><strong>{{ $class['name'] }}</strong></td><td style="padding:.4rem">{{ $class['students'] }}</td><td style="padding:.4rem">{{ $class['average'] }}%</td><td style="padding:.4rem">{!! $bar($class['average'], '#102744') !!}</td><td style="padding:.4rem">{{ $class['pass_rate'] }}%</td></tr>
                @endforeach</tbody>
            </table></div>
        </x-filament::section>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:1rem">
            <x-filament::section heading="Grade distribution">
                @foreach($r['grades'] as $grade)
                    <div style="display:flex;align-items:center;gap:.6rem;padding:.25rem 0"><strong style="width:2.4rem">{{ $grade['grade'] }}</strong><div style="flex:1">{!! $bar($grade['percent'], '#e2a52c') !!}</div><span style="width:6.5rem;text-align:right;font-size:.85rem">{{ $grade['count'] }} ({{ $grade['percent'] }}%)</span></div>
                @endforeach
            </x-filament::section>

            <x-filament::section heading="Term by term" description="The last six terms with published results.">
                <table style="width:100%;border-collapse:collapse;font-size:.9rem">
                    <thead><tr style="text-align:left;opacity:.7"><th style="padding:.4rem">Term</th><th style="padding:.4rem">Average</th><th style="padding:.4rem">Pass rate</th></tr></thead>
                    <tbody>@foreach($r['trend'] as $row)
                        <tr style="border-top:1px solid rgba(120,120,120,.18)"><td style="padding:.4rem">{{ $row['term'] }}</td><td style="padding:.4rem">{{ $row['average'] }}%</td><td style="padding:.4rem">{{ $row['pass_rate'] }}%</td></tr>
                    @endforeach</tbody>
                </table>
            </x-filament::section>
        </div>
    @endif
</x-filament-panels::page>
