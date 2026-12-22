<?php

namespace Tests\Feature;

use App\Domain\Analytics\PerformanceReport;
use App\Models\AcademicSession;
use App\Models\AcademicTerm;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PerformanceAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private AcademicSession $session;
    private AcademicTerm $term;
    private SchoolClass $class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed();

        $this->session = AcademicSession::query()->create(['name' => '2026/2027', 'is_active' => true]);
        $this->term = AcademicTerm::query()->create(['academic_session_id' => $this->session->id, 'name' => 'First Term', 'sequence' => 1, 'is_current' => true]);
        $this->class = SchoolClass::query()->create(['name' => 'JSS1', 'is_active' => true]);

        $students = [];
        foreach ([['S1', 'Ada', 'Okoro'], ['S2', 'Chidi', 'Eze'], ['S3', 'Bola', 'Ajayi'], ['S4', 'Tunde', 'Bello']] as [$number, $first, $last]) {
            $students[$number] = Student::query()->create(['student_number' => $number, 'first_name' => $first, 'last_name' => $last, 'school_class_id' => $this->class->id, 'status' => 'active']);
        }

        $this->scores('Mathematics', [$students['S1'], $students['S2'], $students['S3']], [90, 80, 70], 'A');
        $this->scores('English', [$students['S1'], $students['S2'], $students['S3']], [20, 10, 5], 'F');
        $this->scores('Science', [$students['S1'], $students['S2'], $students['S3']], [60, 60, 60], 'C');
        $this->scores('Art', [$students['S1'], $students['S2']], [55, 45], 'C'); // only two lines: too few to rank
        // These must NOT be counted: unpublished, or not offered.
        $this->scores('Mathematics', [$students['S4']], [0], 'F', status: 'pending');
        $this->scores('Science', [$students['S4']], [100], 'A', offered: false);
    }

    /** @param list<Student> $students @param list<int|float> $totals */
    private function scores(string $subjectName, array $students, array $totals, string $grade, string $status = 'published', bool $offered = true): void
    {
        $subject = Subject::query()->firstOrCreate(['name' => $subjectName], ['status' => 'active']);
        foreach ($students as $index => $student) {
            Result::query()->create([
                'student_id' => $student->id, 'subject_id' => $subject->id, 'school_class_id' => $this->class->id,
                'academic_session_id' => $this->session->id, 'academic_term_id' => $this->term->id,
                'total_score' => $totals[$index], 'grade' => $grade, 'is_offered' => $offered,
                'status' => $status, 'published_at' => $status === 'published' ? now()->subMinute() : null,
            ]);
        }
    }

    #[Test]
    public function overall_figures_count_only_published_offered_scored_lines(): void
    {
        $report = app(PerformanceReport::class)->report($this->term->id);

        $this->assertTrue($report['hasData']);
        $this->assertSame(11, $report['overall']['lines']);
        $this->assertSame(3, $report['overall']['students']);
        $this->assertEquals(50.5, $report['overall']['average']);
    }

    #[Test]
    public function subjects_are_ranked_and_small_samples_are_left_out(): void
    {
        $report = app(PerformanceReport::class)->report($this->term->id);

        $this->assertSame(['Mathematics', 'Science', 'English'], array_column($report['subjects'], 'name'));
        $this->assertSame(['Mathematics', 'Science'], array_column($report['top'], 'name'));
        $this->assertSame(['English'], array_column($report['bottom'], 'name'));
        $this->assertEquals(80.0, $report['top'][0]['average']);
        $this->assertEquals(100.0, $report['top'][0]['pass_rate']);
        $this->assertEquals(11.7, $report['bottom'][0]['average']);
        $this->assertEquals(0.0, $report['bottom'][0]['pass_rate']);
    }

    #[Test]
    public function classes_grades_and_trend_are_reported(): void
    {
        $report = app(PerformanceReport::class)->report($this->term->id);

        $this->assertSame(['JSS1'], array_column($report['classes'], 'name'));
        $this->assertSame(11, array_sum(array_column($report['grades'], 'count')));
        $this->assertCount(1, $report['trend']);
        $this->assertSame(11, $report['trend'][0]['lines']);
    }

    #[Test]
    public function filtering_by_another_class_gives_an_empty_report(): void
    {
        $other = SchoolClass::query()->create(['name' => 'JSS2', 'is_active' => true]);

        $report = app(PerformanceReport::class)->report($this->term->id, $other->id);

        $this->assertFalse($report['hasData']);
        $this->assertSame([], $report['top']);
    }

    #[Test]
    public function the_default_term_is_the_current_term_with_published_results(): void
    {
        $this->assertSame($this->term->id, app(PerformanceReport::class)->defaultTermId());
    }

    #[Test]
    public function an_admin_sees_the_analytics_page_and_the_dashboard_card(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');

        $this->actingAs($admin)->get('/admin/performance-analytics')
            ->assertOk()
            ->assertSee('Most-performing subjects')
            ->assertSee('Mathematics')
            ->assertSee('Subjects needing support')
            ->assertSee('English');

        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertSee('Most-performing subjects');
    }

    #[Test]
    public function people_without_results_access_cannot_open_the_analytics_page(): void
    {
        $editor = User::factory()->create();
        $editor->assignRole('Content Editor');

        $this->actingAs($editor)->get('/admin/performance-analytics')->assertForbidden();
    }
}
