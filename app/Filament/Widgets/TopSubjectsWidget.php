<?php

namespace App\Filament\Widgets;

use App\Domain\Analytics\PerformanceReport;
use Filament\Widgets\Widget;

/** Dashboard card: the five most-performing subjects this term, from published results only. */
class TopSubjectsWidget extends Widget
{
    protected static string $view = 'filament.widgets.top-subjects';

    protected static ?int $sort = 3;

    // Render with the page (not in a second request) so the card is there immediately and in the first HTML.
    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 1;

    public static function canView(): bool
    {
        $user = auth()->user();

        return (bool) ($user && ($user->hasRole('Super Admin') || $user->can('manage results')));
    }

    /** @return array<string, mixed> */
    public function getReport(): array
    {
        $analytics = app(PerformanceReport::class);

        return $analytics->report($analytics->defaultTermId());
    }
}
