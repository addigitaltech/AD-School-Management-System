<?php

namespace App\Http\Controllers;

use App\Domain\Results\Services\RecordingSheetService;
use App\Domain\Results\Services\ResultSheetService;
use App\Models\AcademicTerm;
use App\Models\TeacherAssignment;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/** Downloadable Excel and PDF recording sheets, and upload of a completed Excel sheet. */
class RecordingSheetController extends Controller
{
    public function __construct(private readonly ResultSheetService $sheets, private readonly RecordingSheetService $recording)
    {
    }

    public function xlsx(Request $request, TeacherAssignment $assignment): Response
    {
        $this->authorise($request->user(), $assignment);
        $term = $this->term($request);
        if (! $term) {
            return redirect()->route('staff.results')->withErrors(['term' => 'Create an academic session and term first.']);
        }
        $path = $this->recording->xlsx($assignment, $term);

        return response()->download($path, $this->recording->downloadName($assignment, $term, 'xlsx'), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store',
        ])->deleteFileAfterSend(true);
    }

    public function pdf(Request $request, TeacherAssignment $assignment): Response
    {
        $this->authorise($request->user(), $assignment);
        $term = $this->term($request);
        if (! $term) {
            return redirect()->route('staff.results')->withErrors(['term' => 'Create an academic session and term first.']);
        }

        return Pdf::loadView('portal.staff.recording-sheet-pdf', $this->recording->context($assignment, $term))
            ->setPaper('a4', 'landscape')
            ->download($this->recording->downloadName($assignment, $term, 'pdf'));
    }

    public function upload(Request $request, TeacherAssignment $assignment): RedirectResponse
    {
        $user = $request->user();
        $this->authorise($user, $assignment);
        $data = $request->validate([
            'term_id' => ['required', 'integer', 'exists:academic_terms,id'],
            'sheet' => ['required', 'file', 'max:2048', 'extensions:xlsx'],
        ]);
        $term = AcademicTerm::query()->with('session')->findOrFail((int) $data['term_id']);
        $back = redirect()->route('staff.results.subject', ['assignment' => $assignment->id, 'term' => $term->id]);

        try {
            $report = $this->recording->import($user, $assignment, $term, $request->file('sheet')->getRealPath(), $request->file('sheet')->getClientOriginalName());
        } catch (ValidationException $exception) {
            return $back->with('sheet_errors', collect($exception->errors())->flatten()->take(25)->values()->all());
        }

        if ($report['errors'] !== []) {
            return $back->with('sheet_errors', $report['errors']);
        }

        $message = $report['saved'].' score line(s) saved from the uploaded sheet.';
        if ($report['skipped_published'] > 0) {
            $message .= ' '.$report['skipped_published'].' already-published line(s) were left unchanged.';
        }
        if ($report['blank_rows'] > 0) {
            $message .= ' '.$report['blank_rows'].' blank line(s) were ignored.';
        }

        return $back->with('success', $message.' Saved scores stay pending until a results administrator publishes them.');
    }

    private function authorise(User $user, TeacherAssignment $assignment): void
    {
        if ($this->sheets->isAdmin($user)) {
            return;
        }
        abort_unless($user->hasRole('Teacher') && (int) $assignment->teacher_id === (int) $this->sheets->teacherId($user), 403);
    }

    private function term(Request $request): ?AcademicTerm
    {
        $id = (int) $request->query('term', $request->input('term_id', 0));
        $term = $id ? AcademicTerm::query()->with('session')->find($id) : null;

        return $term
            ?? AcademicTerm::query()->with('session')->where('is_current', true)->first()
            ?? AcademicTerm::query()->with('session')->orderByDesc('academic_session_id')->orderByDesc('sequence')->first();
    }
}
