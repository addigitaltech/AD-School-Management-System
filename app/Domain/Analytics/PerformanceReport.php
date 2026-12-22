<?php

namespace App\Domain\Analytics;

use App\Models\AcademicTerm;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\SchoolSettings;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Builder;

/**
 * Academic performance figures for administrators. Only PUBLISHED, offered result lines with a score are counted,
 * so the numbers match what parents and students can see on report cards. Everything here is read-only.
 */
final class PerformanceReport
{
    /** A subject needs at least this many scored lines before it can be ranked, so tiny samples do not mislead. */
    public const MIN_LINES = 3;

    private const GRADE_ORDER = ['A1', 'B2', 'B3', 'C4', 'C5', 'C6', 'D7', 'E8', 'F9', 'A', 'B', 'C', 'D', 'E', 'F'];

    /** The current term if it already has published results, otherwise the latest term that does. */
    public function defaultTermId(): ?int
    {
        $withResults = Result::query()->published()->distinct()->pluck('academic_term_id');
        if ($withResults->isEmpty()) {
            return null;
        }
        $current = AcademicTerm::query()->where('is_current', true)->whereIn('id', $withResults)->value('id');

        return $current ?? AcademicTerm::query()->whereIn('id', $withResults)->orderByDesc('academic_session_id')->orderByDesc('sequence')->value('id');
    }

    /**
     * @return array{
     *   hasData: bool, term: ?string, passMark: float, minLines: int,
     *   overall: array{lines: int, students: int, average: float, pass_rate: float},
     *   top: list<array<string, mixed>>, bottom: list<array<string, mixed>>, subjects: list<array<string, mixed>>,
     *   classes: list<array<string, mixed>>, grades: list<array{grade: string, count: int, percent: float}>,
     *   trend: list<array{term: string, lines: int, average: float, pass_rate: float}>
     * }
     */
    public function report(?int $termId, ?int $classId = null): array
    {
        $passMark = (float) (SchoolSettings::current()->pass_percentage ?? 40);
        $term = $termId ? AcademicTerm::query()->with('session')->find($termId) : null;
        $empty = [
            'hasData' => false, 'term' => $term ? $this->termLabel($term) : null, 'passMark' => $passMark, 'minLines' => self::MIN_LINES,
            'overall' => ['lines' => 0, 'students' => 0, 'average' => 0.0, 'pass_rate' => 0.0],
            'top' => [], 'bottom' => [], 'subjects' => [], 'classes' => [], 'grades' => [], 'trend' => [],
        ];
        if (! $term) {
            return $empty;
        }

        $overall = $this->base($term->id, $classId)
            ->selectRaw('count(*) as lines, count(distinct student_id) as students, avg(total_score) as average, sum(case when total_score >= ? then 1 else 0 end) as passes', [$passMark])
            ->first();
        $lines = (int) ($overall->lines ?? 0);
        if ($lines === 0) {
            return $empty;
        }

        $subjectRows = $this->base($term->id, $classId)
            ->selectRaw('subject_id, count(*) as lines, avg(total_score) as average, max(total_score) as highest, min(total_score) as lowest, sum(case when total_score >= ? then 1 else 0 end) as passes', [$passMark])
            ->groupBy('subject_id')->get();
        $subjectNames = Subject::query()->whereIn('id', $subjectRows->pluck('subject_id'))->pluck('name', 'id');
        $subjects = $subjectRows
            ->map(fn ($row) => [
                'id' => (int) $row->subject_id,
                'name' => (string) ($subjectNames[$row->subject_id] ?? 'Unknown subject'),
                'lines' => (int) $row->lines,
                'average' => round((float) $row->average, 1),
                'highest' => round((float) $row->highest, 1),
                'lowest' => round((float) $row->lowest, 1),
                'pass_rate' => $this->percent((int) $row->passes, (int) $row->lines),
            ])
            ->filter(fn (array $subject) => $subject['lines'] >= self::MIN_LINES)
            ->sortByDesc('average')->values();
        // Split the ranked subjects so "top" and "needing support" never overlap, even when there are only a few subjects.
        $topCount = min(5, (int) ceil($subjects->count() / 2));
        $bottomCount = min(5, intdiv($subjects->count(), 2));
        $top = $subjects->take($topCount)->values();
        $bottom = $bottomCount > 0 ? $subjects->take(-$bottomCount)->reverse()->values() : collect();

        $classRows = $this->base($term->id, null)
            ->selectRaw('school_class_id, count(*) as lines, count(distinct student_id) as students, avg(total_score) as average, sum(case when total_score >= ? then 1 else 0 end) as passes', [$passMark])
            ->whereNotNull('school_class_id')->groupBy('school_class_id')->get();
        $classNames = SchoolClass::query()->whereIn('id', $classRows->pluck('school_class_id'))->pluck('name', 'id');
        $classes = $classRows
            ->map(fn ($row) => [
                'id' => (int) $row->school_class_id,
                'name' => (string) ($classNames[$row->school_class_id] ?? 'Unknown class'),
                'students' => (int) $row->students,
                'average' => round((float) $row->average, 1),
                'pass_rate' => $this->percent((int) $row->passes, (int) $row->lines),
            ])
            ->sortByDesc('average')->values();

        $gradeRows = $this->base($term->id, $classId)->selectRaw('grade, count(*) as total')->whereNotNull('grade')->groupBy('grade')->pluck('total', 'grade');
        $grades = $gradeRows->keys()
            ->sortBy(fn ($grade) => (($position = array_search(strtoupper((string) $grade), self::GRADE_ORDER, true)) === false) ? 99 : $position)
            ->map(fn ($grade) => ['grade' => (string) $grade, 'count' => (int) $gradeRows[$grade], 'percent' => $this->percent((int) $gradeRows[$grade], $lines)])
            ->values()->all();

        return [
            'hasData' => true,
            'term' => $this->termLabel($term),
            'passMark' => $passMark,
            'minLines' => self::MIN_LINES,
            'overall' => [
                'lines' => $lines,
                'students' => (int) $overall->students,
                'average' => round((float) $overall->average, 1),
                'pass_rate' => $this->percent((int) $overall->passes, $lines),
            ],
            'top' => $top->all(),
            'bottom' => $bottom->all(),
            'subjects' => $subjects->all(),
            'classes' => $classes->all(),
            'grades' => $grades,
            'trend' => $this->trend($classId, $passMark),
        ];
    }

    /** @return list<array{term: string, lines: int, average: float, pass_rate: float}> the last six terms that have published results */
    private function trend(?int $classId, float $passMark): array
    {
        $rows = Result::query()->published()
            ->where('is_offered', true)->whereNotNull('total_score')
            ->when($classId, fn (Builder $query) => $query->where('school_class_id', $classId))
            ->selectRaw('academic_term_id, count(*) as lines, avg(total_score) as average, sum(case when total_score >= ? then 1 else 0 end) as passes', [$passMark])
            ->groupBy('academic_term_id')->get()->keyBy('academic_term_id');

        return AcademicTerm::query()->with('session')->whereIn('id', $rows->keys())
            ->orderBy('academic_session_id')->orderBy('sequence')->get()->take(-6)
            ->map(fn (AcademicTerm $term) => [
                'term' => $this->termLabel($term),
                'lines' => (int) $rows[$term->id]->lines,
                'average' => round((float) $rows[$term->id]->average, 1),
                'pass_rate' => $this->percent((int) $rows[$term->id]->passes, (int) $rows[$term->id]->lines),
            ])->values()->all();
    }

    private function base(int $termId, ?int $classId): Builder
    {
        return Result::query()->published()
            ->where('academic_term_id', $termId)
            ->where('is_offered', true)->whereNotNull('total_score')
            ->when($classId, fn (Builder $query) => $query->where('school_class_id', $classId));
    }

    private function percent(int $part, int $whole): float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : 0.0;
    }

    private function termLabel(AcademicTerm $term): string
    {
        return trim(($term->session?->name ?? '').' · '.$term->name, ' ·');
    }
}
