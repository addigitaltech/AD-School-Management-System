<?php

namespace Tests\Feature;

use App\Domain\Results\Services\RecordingSheetService;
use App\Domain\Results\Services\ResultSheetService;
use App\Domain\Results\Services\XlsxReader;
use App\Domain\Results\Services\XlsxWriter;
use App\Models\AcademicSession;
use App\Models\AcademicTerm;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RecordingSheetTest extends TestCase
{
    use RefreshDatabase;

    private AcademicTerm $term;
    private SchoolClass $class;
    private Subject $maths;
    private Student $ada;
    private Student $chidi;
    private User $teacher;
    private TeacherAssignment $assignment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        $this->withoutVite();
        $this->seed();

        $session = AcademicSession::query()->create(['name' => '2026/2027', 'is_active' => true]);
        $this->term = AcademicTerm::query()->create(['academic_session_id' => $session->id, 'name' => 'First Term', 'sequence' => 1, 'is_current' => true]);
        $this->class = SchoolClass::query()->create(['name' => 'JSS1', 'is_active' => true]);
        $this->maths = Subject::query()->create(['name' => 'Mathematics', 'status' => 'active']);
        $this->ada = Student::query()->create(['student_number' => 'S1', 'first_name' => 'Ada', 'last_name' => 'Okoro', 'school_class_id' => $this->class->id, 'status' => 'active']);
        $this->chidi = Student::query()->create(['student_number' => 'S3', 'first_name' => 'Chidi', 'last_name' => 'Eze', 'school_class_id' => $this->class->id, 'status' => 'active']);

        $this->teacher = User::factory()->create();
        $this->teacher->assignRole('Teacher');
        $profile = Teacher::query()->create(['user_id' => $this->teacher->id, 'first_name' => 'Tola', 'last_name' => 'Bello', 'status' => 'active']);
        $this->assignment = TeacherAssignment::query()->create(['teacher_id' => $profile->id, 'school_class_id' => $this->class->id, 'arm_id' => null, 'subject_id' => $this->maths->id]);
    }

    private function maxima(): array
    {
        return app(ResultSheetService::class)->maxima((int) $this->term->academic_session_id, (int) $this->term->id, $this->class->id, (int) $this->maths->id);
    }

    /** @param list<array{0: string, 1: mixed, 2: mixed, 3: mixed, 4: mixed, 5?: string}> $studentRows */
    private function sheet(array $studentRows, ?string $code = null, ?AcademicTerm $term = null): UploadedFile
    {
        $term ??= $this->term;
        $code ??= app(RecordingSheetService::class)->code($this->assignment, $term);
        $rows = [
            ['Recording sheet'],
            ['info'],
            ['Sheet code', $code],
            ['No.', 'Student ID', 'Student name', 'CA 1', 'CA 2', 'CA 3', 'Exam', 'Subject offered (Yes/No)', 'Status'],
        ];
        foreach ($studentRows as $index => $row) {
            $rows[] = [$index + 1, $row[0], 'name', $row[1], $row[2], $row[3], $row[4], $row[5] ?? 'Yes', ''];
        }
        $path = XlsxWriter::write('Scores', $rows);

        return new UploadedFile($path, 'sheet.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function upload(User $user, UploadedFile $file, ?AcademicTerm $term = null)
    {
        return $this->actingAs($user)->post(route('staff.results.subject.upload', $this->assignment), [
            'term_id' => ($term ?? $this->term)->id,
            'sheet' => $file,
        ]);
    }

    private function otherTeacher(): User
    {
        $user = User::factory()->create();
        $user->assignRole('Teacher');
        Teacher::query()->create(['user_id' => $user->id, 'first_name' => 'Uche', 'last_name' => 'Nwosu', 'status' => 'active']);

        return $user;
    }

    #[Test]
    public function a_teacher_can_download_an_excel_sheet_listing_the_class(): void
    {
        $response = $this->actingAs($this->teacher)->get(route('staff.results.subject.xlsx', ['assignment' => $this->assignment->id, 'term' => $this->term->id]));

        $response->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('Content-Type'));
        $grid = XlsxReader::read($response->baseResponse->getFile()->getPathname());
        $this->assertSame('Student ID', $grid[4][2]);
        $this->assertEqualsCanonicalizing(['S1', 'S3'], [$grid[5][2], $grid[6][2]]);
        $this->assertSame(app(RecordingSheetService::class)->code($this->assignment, $this->term), $grid[3][2]);
    }

    #[Test]
    public function a_teacher_can_download_a_printable_pdf(): void
    {
        $response = $this->actingAs($this->teacher)->get(route('staff.results.subject.pdf', ['assignment' => $this->assignment->id, 'term' => $this->term->id]));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('Content-Type'));
    }

    #[Test]
    public function another_teacher_cannot_download_or_upload_for_this_assignment(): void
    {
        $intruder = $this->otherTeacher();

        $this->actingAs($intruder)->get(route('staff.results.subject.xlsx', ['assignment' => $this->assignment->id, 'term' => $this->term->id]))->assertForbidden();
        $this->upload($intruder, $this->sheet([['S1', 1, null, null, 1]]))->assertForbidden();
        $this->assertSame(0, Result::query()->count());
    }

    #[Test]
    public function a_completed_sheet_saves_pending_scores(): void
    {
        $max = $this->maxima();

        $response = $this->upload($this->teacher, $this->sheet([['S1', $max['ca1'], null, null, $max['exam']]]));

        $response->assertRedirect();
        $response->assertSessionMissing('sheet_errors');
        $result = Result::query()->where('student_id', $this->ada->id)->where('subject_id', $this->maths->id)->firstOrFail();
        $this->assertSame('pending', $result->status);
        $this->assertEquals($max['ca1'], (float) $result->ca1_score);
        $this->assertEquals($max['exam'], (float) $result->exam_score);
        $this->assertSame(1, Result::query()->count());
    }

    #[Test]
    public function a_sheet_for_a_different_assignment_or_term_is_rejected(): void
    {
        $response = $this->upload($this->teacher, $this->sheet([['S1', 1, null, null, 1]], 'NOTTHERIGHTCODE'));

        $response->assertSessionHas('sheet_errors');
        $this->assertSame(0, Result::query()->count());
    }

    #[Test]
    public function one_bad_row_means_nothing_is_saved(): void
    {
        $max = $this->maxima();

        $response = $this->upload($this->teacher, $this->sheet([
            ['S1', 1, null, null, 1],
            ['S3', $max['ca1'] + 1, null, null, 1],
        ]));

        $response->assertSessionHas('sheet_errors');
        $this->assertSame(0, Result::query()->count());
    }

    #[Test]
    public function unknown_students_and_non_numeric_scores_are_reported(): void
    {
        $response = $this->upload($this->teacher, $this->sheet([
            ['NOPE', 1, null, null, 1],
            ['S1', 'abc', null, null, 1],
        ]));

        $response->assertSessionHas('sheet_errors');
        $this->assertSame(0, Result::query()->count());
    }

    #[Test]
    public function published_results_are_never_overwritten_by_an_upload(): void
    {
        $max = $this->maxima();
        $this->upload($this->teacher, $this->sheet([['S1', $max['ca1'], null, null, 1]]))->assertSessionMissing('sheet_errors');
        Result::query()->where('student_id', $this->ada->id)->update(['status' => 'published']);

        $this->upload($this->teacher, $this->sheet([['S1', 0, null, null, 0], ['S3', 1, null, null, 1]]))->assertSessionMissing('sheet_errors');

        $this->assertEquals($max['ca1'], (float) Result::query()->where('student_id', $this->ada->id)->value('ca1_score'));
        $this->assertTrue(Result::query()->where('student_id', $this->chidi->id)->exists());
    }

    #[Test]
    public function a_teacher_cannot_upload_scores_for_a_term_that_is_not_current(): void
    {
        $oldTerm = AcademicTerm::query()->create(['academic_session_id' => $this->term->academic_session_id, 'name' => 'Second Term', 'sequence' => 2, 'is_current' => false]);

        $response = $this->upload($this->teacher, $this->sheet([['S1', 1, null, null, 1]], null, $oldTerm), $oldTerm);

        $response->assertSessionHas('sheet_errors');
        $this->assertSame(0, Result::query()->count());
    }

    #[Test]
    public function a_file_that_is_not_an_excel_workbook_is_refused(): void
    {
        $file = UploadedFile::fake()->createWithContent('scores.xlsx', 'not really a workbook');

        $response = $this->upload($this->teacher, $file);

        $response->assertSessionHas('sheet_errors');
        $this->assertSame(0, Result::query()->count());
    }
}
