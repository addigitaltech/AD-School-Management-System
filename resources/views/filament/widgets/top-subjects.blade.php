<x-filament-widgets::widget>
    @php($r = $this->getReport())
    <x-filament::section heading="Most-performing subjects" :description="$r['hasData'] ? $r['term'].' · published results' : 'Appears once results are published'">
        @forelse($r['top'] as $subject)
            <div style="padding:.4rem 0;border-bottom:1px solid rgba(120,120,120,.18)">
                <div style="display:flex;justify-content:space-between;gap:.5rem"><strong>{{ $loop->iteration }}. {{ $subject['name'] }}</strong><span>{{ $subject['average'] }}%</span></div>
                <div style="background:rgba(120,120,120,.2);border-radius:4px;height:8px;margin-top:.25rem"><div style="width:{{ max(0, min(100, $subject['average'])) }}%;background:#0d6b35;height:8px;border-radius:4px"></div></div>
            </div>
        @empty
            <p style="opacity:.7;margin:0">No subjects can be ranked yet.</p>
        @endforelse
        @if($r['hasData'])
            <p style="margin:.7rem 0 0;font-size:.85rem"><a href="{{ \App\Filament\Pages\PerformanceAnalytics::getUrl() }}" style="text-decoration:underline">Open full performance analytics</a></p>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
