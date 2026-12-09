<?php

declare(strict_types=1);

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\BatchTwoTestCase;
use Tests\Support\DeliveryFixture;

/**
 * AUD-06 regression test.
 *
 * StudentResultController::present() ran a publication count, three lookups and the
 * full ResultMath::forVersion() per row, measuring 14–17 queries for a one-row list.
 * Presentation is now batched, so one row and several rows cost the same.
 */
class StudentResultsQueryCountTest extends BatchTwoTestCase
{
    /** Closes and publishes one attempt, returning the published result version. */
    private function publish(array $f, int $attemptsSoFar): array
    {
        $this->browser($f['student']);
        $attempt = $this->postJson('/api/v1/student/examinations/'.$f['examination'].'/attempts', ['expected_attempt_count' => $attemptsSoFar])->assertOk()->json('data.attempt');
        $live = $this->getJson('/api/v1/student/attempts/'.$attempt['id'])->assertOk()->json('data.questions');
        $answers = [];
        foreach ($live as $q) {
            $answers[] = ['attempt_question_id' => $q['attempt_question_id'], 'expected_save_revision' => 0, 'answer' => match ($q['type']) {
                'mcq' => [$q['options'][0]['id']],
                'true_false' => false,
                'matching' => [['left_item_id' => $q['left'][0]['id'], 'right_item_id' => $q['right'][1]['id']]],
                default => 'Synthetic short answer',
            }];
        }
        $this->putJson('/api/v1/student/attempts/'.$attempt['id'].'/answers', ['answers' => $answers])->assertOk();
        $this->postJson('/api/v1/student/attempts/'.$attempt['id'].'/submit')->assertOk();

        $this->browser($f['instructor']);
        $script = $this->getJson('/api/v1/grading/attempts/'.$attempt['id'])->assertOk()->json('data');
        foreach ($script['questions'] as $q) {
            if ($q['grading_mode'] !== 'automatic') {
                $this->postJson('/api/v1/grading/attempts/'.$attempt['id'].'/manual', ['attempt_question_id' => $q['attempt_question_id'], 'expected_grade_revision' => 0, 'score' => '6.0000'])->assertCreated();
            }
        }
        $version = $this->postJson('/api/v1/grading/attempts/'.$attempt['id'].'/result-versions', ['expected_version_no' => 0])->assertOk()->json('data');
        $this->postJson('/api/v1/result-versions/'.$version['id'].'/submit', ['expected_status' => 'draft'])->assertOk();
        $this->browser($f['reviewer']);
        $this->postJson('/api/v1/result-versions/'.$version['id'].'/review', ['expected_status' => 'in_review', 'decision' => 'approve'])->assertOk();
        $this->postJson('/api/v1/result-versions/'.$version['id'].'/publish', ['expected_status' => 'approved'])->assertOk();

        return $version;
    }

    private function measure(object $student): array
    {
        $this->browser($student);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $rows = $this->getJson('/api/v1/student/results?per_page=20')->assertOk()->json('data');
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();
        DB::flushQueryLog();

        return [$count, $rows];
    }

    public function test_student_results_query_count_does_not_grow_with_page_rows(): void
    {
        $this->travelTo(Carbon::parse('2026-03-01 10:00:00', 'UTC'));

        $one = DeliveryFixture::create('R1');
        $this->publish($one, 0);
        [$single, $singleRows] = $this->measure($one['student']);
        $this->assertCount(1, $singleRows);

        $two = DeliveryFixture::create('R2');
        $this->publish($two, 0);
        $this->publish($two, 1);
        [$double, $doubleRows] = $this->measure($two['student']);
        $this->assertCount(2, $doubleRows);

        $this->assertSame($single, $double, "Student results must use a constant query count; got {$single} for 1 row and {$double} for 2 rows.");
        $this->assertLessThan(14, $single, "One-row student result list issued {$single} queries; the recorded baseline was 14–17.");
        $this->assertLessThanOrEqual(12, $single);
    }

    public function test_student_results_keep_the_published_shape_and_totals(): void
    {
        $this->travelTo(Carbon::parse('2026-03-01 10:00:00', 'UTC'));
        $f = DeliveryFixture::create('R3');
        $version = $this->publish($f, 0);

        [$count, $rows] = $this->measure($f['student']);
        $this->assertLessThanOrEqual(12, $count);
        $row = $rows[0];
        $this->assertSame($version['result_id'], $row['id']);
        $this->assertSame('R3-EXAM', $row['examination_code']);
        $this->assertSame('Synthetic delivery paper', $row['title']);
        $this->assertSame(1, $row['attempt_no']);
        $this->assertSame($version['raw_score'], $row['raw_score']);
        $this->assertSame($version['total_possible'], $row['total_possible']);
        $this->assertSame($version['percentage'], $row['percentage']);
        $this->assertSame($version['weighted_score'], $row['weighted_score']);
        $this->assertSame('50.0000', $row['total_possible']);
        $this->assertArrayNotHasKey('source_grades_current', $row);
        $this->assertArrayNotHasKey('capabilities', $row);
    }
}
