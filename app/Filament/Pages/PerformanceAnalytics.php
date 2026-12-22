<?php

namespace App\Filament\Pages;

use App\Domain\Analytics\PerformanceReport;
use App\Models\AcademicTerm;
use App\Models\SchoolClass;
use Filament\Pages\Page;

/** Results Admin and Super Admin: how the school is performing, from published results only. */
class PerformanceAnalytics extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-chart-bar';
    protected static ?string $navigationGroup = 'Results';
    protected static ?string $navigationLabel = 'Performance analytics';
    protected static ?int $navigationSort = 9;
    protected static ?string $title = 'Performance analytics';
    protected static ?string $slug = 'performance-analytics';
    protected static string $view = 'filament.pages.performance-analytics';

    // Untyped on purpose: a select can send an empty string, which a typed ?int property would refuse.
    public $termId = null;
    public $classId = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) ($user && ($user->hasRole('Super Admin') || $user->can('manage results')));
    }

    public function mount(): void
    {
        $this->termId = app(PerformanceReport::class)->defaultTermId();
    }

    /** @return array<string, mixed> */
    public function report(): array
    {
        return app(PerformanceReport::class)->report(
            filled($this->termId) ? (int) $this->termId : null,
            filled($this->classId) ? (int) $this->classId : null,
        );
    }

    /** @return array<int, string> */
    public function termOptions(): array
    {
        return AcademicTerm::query()->with('session')->orderByDesc('academic_session_id')->orderByDesc('sequence')->get()
            ->mapWithKeys(fn (AcademicTerm $term) => [$term->id => trim(($term->session?->name ?? '').' · '.$term->name, ' ·')])->all();
    }

    /** @return array<int, string> */
    public function classOptions(): array
    {
        return SchoolClass::query()->orderBy('name')->pluck('name', 'id')->all();
    }
}
