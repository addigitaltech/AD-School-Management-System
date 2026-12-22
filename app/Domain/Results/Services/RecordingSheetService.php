<?php

namespace App\Domain\Results\Services;

use App\Models\AcademicTerm;
use App\Models\AuditLog;
use App\Models\Result;
use App\Models\SchoolSettings;
use App\Models\Student;
use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Builds downloadable recording sheets (Excel and printable PDF data) and imports completed Excel sheets.
 * Every score goes through ResultSheetService::save(), so permissions, the open-term rule, score ranges,
 * grading and "published results are never overwritten" apply exactly as on the on-screen score sheet.
 */
final class RecordingSheetService
{
    public const HEADER_ROW = 4;
    public const FIRST_ROW = 5;
    public const CODE_ROW = 3;      // sheet code sits in column B of this row
    private const MAX_ERRORS = 25;

    private const SCORE_COLUMNS = [4 => 'ca1', 5 => 'ca2', 6 => 'ca3', 7 => 'exam'];
    private const LABELS = ['ca1' => 'CA 1', 'ca2' => 'CA 2', 'ca3' => 'CA 3', 'exam' => 'Exam'];
    private const OFFERED_COLUMN = 8;

    public function __construct(private readonly ResultSheetService $sheets)
    {
    }

    /** Ties a downloaded sheet to one class, arm, subject and term. Without it a sheet cannot be uploaded. */
    public function code(TeacherAssignment $assignment, AcademicTerm $term): string
    {
        $payload = implode('|', ['recording-sheet', $assignment->id, $assignment->school_class_id, $assignment->arm_id ?? 0, $assignment->subject_id, $term->id]);

        return strtoupper(substr(hash_hmac('sha256', $payload, (string) config('app.key')), 0, 20));
    }

    /** @return Collection<int, Student> */
    public function roster(TeacherAssignment $assignment): Collection
    {
        return Student::query()
            ->where('status', 'active')
            ->where('school_class_id', $assignment->school_class_id)
            ->when($assignment->arm_id, fn ($query) => $query->where('arm_id', $assignment->arm_id))
            ->orderBy('last_name')->orderBy('first_name')
            ->limit(500)
            ->get();
    }

    /** @return array<string, mixed> everything a sheet (Excel or PDF) needs */
    public function context(TeacherAssignment $assignment, AcademicTerm $term): array
    {
        $assignment->loadMissing(['schoolClass', 'arm', 'subject', 'teacher']);
        $term->loadMissing('session');
        $students = $this->roster($assignment);
        $results = Result::query()
            ->where('subject_id', $assignment->subject_id)
            ->where('academic_session_id', $term->academic_session_id)
            ->where('academic_term_id', $term->id)
            ->whereIn('student_id', $students->modelKeys())
            ->get()->keyBy('student_id');

        return [
            'settings' => SchoolSettings::current(),
            'assignment' => $assignment,
            'term' => $term,
            'students' => $students,
            'results' => $results,
            'maxima' => $this->sheets->maxima((int) $term->academic_session_id, (int) $term->id, $assignment->school_class_id, (int) $assignment->subject_id),
            'code' => $this->code($assignment, $term),
            'teacherName' => $assignment->teacher?->fullName() ?? '',
            'classLabel' => ($assignment->schoolClass?->name ?? '').($assignment->arm ? ' ('.$assignment->arm->name.')' : ''),
        ];
    }

    /** @return string path of a temporary .xlsx file; the caller deletes it after sending */
    public function xlsx(TeacherAssignment $assignment, AcademicTerm $term): string
    {
        $c = $this->context($assignment, $term);
        $maxima = $c['maxima'];

        $rows = [];
        $rows[] = [[$c['settings']->school_name.' - Score recording sheet', XlsxWriter::STYLE_TITLE]];
        $rows[] = [$c['classLabel'].' | '.($assignment->subject?->name ?? '').' | '.($term->session?->name ?? '').' '.$term->name];
        $rows[] = ['Sheet code', [$c['code'], XlsxWriter::STYLE_BOX], 'Fill only the yellow cells. Leave a score blank if it has not been taken yet. Do not change the sheet code, columns A to C, or the column order.'];

        $header = [['No.', XlsxWriter::STYLE_HEADER], ['Student ID', XlsxWriter::STYLE_HEADER], ['Student name', XlsxWriter::STYLE_HEADER]];
        foreach (self::SCORE_COLUMNS as $key) {
            $header[] = [$maxima[$key] > 0 ? self::LABELS[$key].' (max '.$maxima[$key].')' : self::LABELS[$key].' (not used)', XlsxWriter::STYLE_HEADER];
        }
        $header[] = ['Subject offered (Yes/No)', XlsxWriter::STYLE_HEADER];
        $header[] = ['Status', XlsxWriter::STYLE_HEADER];
        $rows[] = $header;

        foreach ($c['students'] as $index => $student) {
            $result = $c['results']->get($student->id);
            $published = $result && $result->status === 'published';
            $offered = $result ? (bool) $result->is_offered : true;
            $columns = ['ca1' => 'ca1_score', 'ca2' => 'ca2_score', 'ca3' => 'ca3_score', 'exam' => 'exam_score'];

            $line = [[$index + 1, XlsxWriter::STYLE_BOX], [(string) $student->student_number, XlsxWriter::STYLE_BOX], [strtoupper((string) $student->last_name).', '.trim($student->first_name.' '.$student->other_names), XlsxWriter::STYLE_BOX]];
            foreach (self::SCORE_COLUMNS as $key) {
                $editable = $maxima[$key] > 0 && ! $published;
                $value = ($result && $offered && $maxima[$key] > 0) ? round((float) $result->{$columns[$key]}, 2) : null;
                $line[] = [$value, $editable ? XlsxWriter::STYLE_INPUT : XlsxWriter::STYLE_BOX];
            }
            $line[] = [$offered ? 'Yes' : 'No', $published ? XlsxWriter::STYLE_BOX : XlsxWriter::STYLE_INPUT];
            $line[] = [$result ? ucfirst((string) $result->status) : 'Not entered', XlsxWriter::STYLE_BOX];
            $rows[] = $line;
        }

        $last = self::FIRST_ROW + max(0, $c['students']->count() - 1);
        $validations = [];
        foreach (self::SCORE_COLUMNS as $number => $key) {
            if ($maxima[$key] > 0 && $c['students']->isNotEmpty()) {
                $letter = XlsxWriter::column($number);
                $validations[] = ['range' => $letter.self::FIRST_ROW.':'.$letter.$last, 'type' => 'decimal', 'max' => $maxima[$key], 'message' => 'Enter a number from 0 to '.$maxima[$key].'.'];
            }
        }
        if ($c['students']->isNotEmpty()) {
            $letter = XlsxWriter::column(self::OFFERED_COLUMN);
            $validations[] = ['range' => $letter.self::FIRST_ROW.':'.$letter.$last, 'type' => 'list', 'items' => 'Yes,No', 'message' => 'Choose Yes or No.'];
        }

        return XlsxWriter::write('Scores', $rows, [1 => 6, 2 => 18, 3 => 36, 4 => 14, 5 => 14, 6 => 14, 7 => 14, 8 => 16, 9 => 14], $validations, self::HEADER_ROW);
    }

    public function downloadName(TeacherAssignment $assignment, AcademicTerm $term, string $extension): string
    {
        $assignment->loadMissing(['schoolClass', 'arm', 'subject']);
        $base = Str::slug(($assignment->subject?->name ?? 'subject').' '.($assignment->schoolClass?->name ?? 'class').' '.($assignment->arm?->name ?? '').' '.$term->name);

        return ($base !== '' ? $base : 'recording-sheet').'-recording-sheet.'.$extension;
    }

    /**
     * Validates the whole sheet first and saves only when every row is valid, so a teacher never ends up with half a sheet saved.
     *
     * @return array{saved: int, skipped_published: int, blank_rows: int, errors: list<string>}
     */
    public function import(User $actor, TeacherAssignment $assignment, AcademicTerm $term, string $path, ?string $originalName = null): array
    {
        $this->sheets->assertTermOpen($actor, $term);
        $assignment->loadMissing(['subject', 'schoolClass', 'arm']);

        try {
            $grid = XlsxReader::read($path);
        } catch (InvalidArgumentException $exception) {
            return $this->failed([$exception->getMessage()]);
        }

        $code = trim((string) ($grid[self::CODE_ROW][2] ?? ''));
        if (! hash_equals($this->code($assignment, $term), strtoupper($code))) {
            return $this->failed(['This sheet was not downloaded for this class, subject and term. Download a fresh sheet from this page and try again.']);
        }
        if (strtolower(trim((string) ($grid[self::HEADER_ROW][2] ?? ''))) !== 'student id') {
            return $this->failed(['The Student ID column is missing or has been moved. Download a fresh sheet and copy your scores into it.']);
        }

        $roster = $this->roster($assignment)->keyBy(fn (Student $student) => strtoupper(trim((string) $student->student_number)));
        $maxima = $this->sheets->maxima((int) $term->academic_session_id, (int) $term->id, $assignment->school_class_id, (int) $assignment->subject_id);
        $existing = Result::query()
            ->where('subject_id', $assignment->subject_id)
            ->where('academic_session_id', $term->academic_session_id)
            ->where('academic_term_id', $term->id)
            ->whereIn('student_id', $roster->pluck('id')->all())
            ->get()->keyBy('student_id');

        $errors = [];
        $plan = [];
        $seen = [];
        $blankRows = 0;
        $skippedPublished = 0;

        foreach ($grid as $rowNumber => $cells) {
            if ($rowNumber < self::FIRST_ROW) {
                continue;
            }
            $studentId = strtoupper(trim((string) ($cells[2] ?? '')));
            if ($studentId === '') {
                if ($this->hasScores($cells)) {
                    $errors[] = "Row {$rowNumber}: there are scores but the Student ID is empty.";
                }
                continue;
            }
            $student = $roster->get($studentId);
            if (! $student) {
                $errors[] = "Row {$rowNumber}: Student ID {$studentId} is not an active student in this class.";
                continue;
            }
            if (isset($seen[$studentId])) {
                $errors[] = "Row {$rowNumber}: Student ID {$studentId} appears more than once.";
                continue;
            }
            $seen[$studentId] = true;

            $name = $student->fullName();
            $offeredText = strtolower(trim((string) ($cells[self::OFFERED_COLUMN] ?? 'yes')));
            $offered = ! in_array($offeredText, ['no', 'n', 'not offered', 'false', '0'], true);

            $scores = [];
            $filled = false;
            $rowValid = true;
            foreach (self::SCORE_COLUMNS as $column => $key) {
                $raw = trim((string) ($cells[$column] ?? ''));
                if ($raw === '') {
                    $scores[$key] = null;
                    continue;
                }
                $normalised = str_replace(',', '.', $raw);
                if (! is_numeric($normalised) || ! is_finite((float) $normalised)) {
                    $errors[] = "Row {$rowNumber} ({$name}): {$this->label($key)} \"{$raw}\" is not a number.";
                    $rowValid = false;
                    continue;
                }
                $value = round((float) $normalised, 2);
                if ($value < 0 || $value > $maxima[$key]) {
                    $errors[] = "Row {$rowNumber} ({$name}): {$this->label($key)} must be between 0 and {$maxima[$key]}.";
                    $rowValid = false;
                    continue;
                }
                $scores[$key] = $value;
                $filled = true;
            }
            if (! $rowValid) {
                continue;
            }

            $current = $existing->get($student->id);
            if ($current && $current->status === 'published') {
                $skippedPublished++;
                continue;
            }
            if ($offered && ! $filled) {
                $blankRows++; // an untouched blank line must not create a row of zeros
                continue;
            }
            $plan[] = [$student, $scores, $offered];
        }

        if ($errors !== []) {
            return $this->failed($errors);
        }

        $saved = 0;
        DB::transaction(function () use ($plan, $actor, $assignment, $term, &$saved): void {
            foreach ($plan as [$student, $scores, $offered]) {
                $this->sheets->save($actor, $student, $assignment->subject, $term, $scores, $offered);
                $saved++;
            }
        });

        AuditLog::record($actor, 'results.sheet_uploaded', $assignment, [
            'term_id' => $term->id,
            'file' => Str::limit(basename((string) $originalName), 80, ''),
            'saved' => $saved,
            'skipped_published' => $skippedPublished,
            'blank_rows' => $blankRows,
        ]);

        return ['saved' => $saved, 'skipped_published' => $skippedPublished, 'blank_rows' => $blankRows, 'errors' => []];
    }

    private function hasScores(array $cells): bool
    {
        foreach (array_keys(self::SCORE_COLUMNS) as $column) {
            if (trim((string) ($cells[$column] ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }

    private function label(string $key): string
    {
        return self::LABELS[$key] ?? $key;
    }

    /**
     * @param  list<string>  $errors
     * @return array{saved: int, skipped_published: int, blank_rows: int, errors: list<string>}
     */
    private function failed(array $errors): array
    {
        $extra = count($errors) - self::MAX_ERRORS;
        $errors = array_slice($errors, 0, self::MAX_ERRORS);
        if ($extra > 0) {
            $errors[] = "...and {$extra} more problem(s). Nothing was saved. Fix these and upload again.";
        } else {
            $errors[] = 'Nothing was saved. Fix the problems above and upload the sheet again.';
        }

        return ['saved' => 0, 'skipped_published' => 0, 'blank_rows' => 0, 'errors' => $errors];
    }
}
