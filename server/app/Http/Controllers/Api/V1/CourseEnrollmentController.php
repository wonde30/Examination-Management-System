<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Models\CourseOffering;
use App\Services\AccessControl;
use App\Services\AcademicIntegrity;
use App\Services\AuditService;
use App\Services\ControlPlane;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CourseEnrollmentController extends AcademicController
{
    protected string $resource = 'course-enrollments';

    /**
     * Validated CSV roster import for one course offering (FR-07).
     * Columns: student_id OR email, plus optional section_code. Duplicate rows and
     * existing enrollments are skipped and reported; row-level failures are returned
     * without aborting the whole import. One audit entry records the summary.
     */
    public function import(Request $r, AccessControl $access, int $courseOffering): JsonResponse
    {
        $access->require($r->user(), 'course_enrollments.manage');
        $r->validate(['file' => ['required', 'file', 'max:2048']]);
        $offering = $access->scope($r->user(), 'course_enrollments.manage', 'course-offerings', CourseOffering::query())->find($courseOffering);
        abort_unless($offering !== null, 403, 'This course offering is outside your enrollment-management scope.');

        $sectionCode = (string) DB::table('sections')->where('id', $offering->section_id)->value('code');
        $rows = $this->rows((string) $r->file('file')->getContent());

        return ApiResponse::success(DB::transaction(function () use ($r, $rows, $offering, $sectionCode) {
            return app(ControlPlane::class)->run($r->user(), 'course_enrollments.manage', function ($actor) use ($rows, $offering, $sectionCode): array {
                $summary = ['imported' => [], 'skipped' => [], 'errors' => []];
                $seen = [];
                foreach ($rows as $row) {
                    $studentId = $this->studentId($row);
                    if ($studentId === null) {
                        $summary['errors'][] = ['row' => $row['line'], 'error' => 'Provide exactly one of student_id or email matching an active student profile.'];

                        continue;
                    }
                    if (isset($row['section_code']) && $row['section_code'] !== $sectionCode) {
                        $summary['errors'][] = ['row' => $row['line'], 'error' => 'section_code does not match the offering section.'];

                        continue;
                    }
                    if (isset($seen[$studentId]) || DB::table('course_enrollments')->where('course_offering_id', $offering->id)->where('student_id', $studentId)->exists()) {
                        $summary['skipped'][] = $studentId;
                        $seen[$studentId] = true;

                        continue;
                    }
                    try {
                        app(AcademicIntegrity::class)->validate('course-enrollments', ['course_offering_id' => $offering->id, 'student_id' => $studentId, 'status' => 'active'], null, $actor, 'course_enrollments.manage');
                    } catch (ValidationException $e) {
                        $summary['errors'][] = ['row' => $row['line'], 'error' => implode(' ', $e->validator->errors()->all())];

                        continue;
                    }
                    DB::table('course_enrollments')->insert(['course_offering_id' => $offering->id, 'student_id' => $studentId, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
                    $seen[$studentId] = true;
                    $summary['imported'][] = $studentId;
                }
                app(AuditService::class)->record('course-enrollments.imported', CourseOffering::query()->findOrFail($offering->id), $actor, [], [], ['imported' => count($summary['imported']), 'skipped' => count($summary['skipped']), 'errors' => count($summary['errors'])]);

                return $summary;
            });
        }), 'Roster import processed.');
    }

    /** Parses header + data rows from the uploaded CSV; header must use only student_id, email and section_code. */
    private function rows(string $content): array
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $content)), fn ($line) => $line !== ''));
        if ($lines === []) {
            throw ValidationException::withMessages(['file' => ['The uploaded roster is empty.']]);
        }
        $header = array_map(fn ($cell) => strtolower(trim((string) $cell)), str_getcsv(array_shift($lines)));
        $allowed = ['student_id', 'email', 'section_code'];
        $counts = array_count_values($header);
        if (array_diff($header, $allowed) !== [] || (($counts['student_id'] ?? 0) + ($counts['email'] ?? 0)) === 0) {
            throw ValidationException::withMessages(['file' => ['The roster header must use student_id and/or email, optionally section_code.']]);
        }
        $rows = [];
        foreach ($lines as $index => $line) {
            $cells = str_getcsv($line);
            $row = ['line' => $index + 2];
            foreach ($header as $position => $column) {
                $value = trim((string) ($cells[$position] ?? ''));
                if ($value !== '') {
                    $row[$column] = $value;
                }
            }
            $rows[] = $row;
        }

        return $rows;
    }

    private function studentId(array $row): ?int
    {
        $byId = null;
        $byEmail = null;
        if (isset($row['student_id']) && preg_match('/^\d{1,12}$/D', $row['student_id'])) {
            $hit = DB::table('student_profiles')->join('users', 'users.id', '=', 'student_profiles.user_id')->where('student_profiles.user_id', (int) $row['student_id'])->where('users.is_active', true)->value('user_id');
            $byId = $hit === null ? null : (int) $hit;
        }
        if (isset($row['email'])) {
            $hit = DB::table('student_profiles')->join('users', 'users.id', '=', 'student_profiles.user_id')->where('users.email', mb_strtolower($row['email']))->where('users.is_active', true)->value('user_id');
            $byEmail = $hit === null ? null : (int) $hit;
        }
        if ($byId !== null && $byEmail !== null && $byId !== $byEmail) {
            return null;
        }

        return $byId ?? $byEmail;
    }
}
