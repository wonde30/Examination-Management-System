<?php

declare(strict_types=1);

namespace Tests\Feature;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\BatchTwoTestCase;
use Tests\Support\DeliveryFixture;

/**
 * AUD-05 regression test.
 *
 * GradingController::show() used to call GradeBook::question() once per question
 * (four queries each, plus a per-matching-question settings lookup). The UAT run
 * measured 75 queries for a five-question script. The script now loads the pinned
 * question identities in one batch, so the cost must not grow with paper size.
 */
class GradingScriptQueryCountTest extends BatchTwoTestCase
{
    /** @return array<string, mixed> */
    private function closed(int $questions, string $tag): array
    {
        $this->travelTo(Carbon::parse('2026-03-01 10:00:00', 'UTC'));
        $f = DeliveryFixture::create($tag, 2, 'random', [], $questions);
        $this->browser($f['student']);
        $attempt = $this->postJson('/api/v1/student/examinations/'.$f['examination'].'/attempts', ['expected_attempt_count' => 0])->assertOk()->json('data.attempt');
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

        return $f + ['attempt' => $attempt['id']];
    }

    private function countQueries(int $attempt): array
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $data = $this->getJson('/api/v1/grading/attempts/'.$attempt)->assertOk()->json('data');
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();
        DB::flushQueryLog();

        return [$count, $data];
    }

    public function test_grading_script_query_count_does_not_scale_with_paper_size(): void
    {
        $five = $this->closed(5, 'N5');
        [$small, $script] = $this->countQueries($five['attempt']);
        $this->assertCount(5, $script['questions']);

        $fifteen = $this->closed(15, 'N15');
        [$large, $wide] = $this->countQueries($fifteen['attempt']);
        $this->assertCount(15, $wide['questions']);

        $this->assertSame($small, $large, "Grading script must use a constant query count; got {$small} for 5 questions and {$large} for 15.");
        // The UAT run recorded 75 queries for this five-question script before the fix.
        $this->assertLessThan(75, $small, "Five-question grading script issued {$small} queries; the recorded N+1 baseline was 75.");
        // Fixed cost: presenter batches, response/grade batches, pinned-identity batch and the
        // per-permission authorization scope resolution. Headroom stays below the old baseline.
        $this->assertLessThanOrEqual(70, $small);
    }

    public function test_grading_script_still_exposes_pinned_identity_and_grading_mode(): void
    {
        $f = $this->closed(5, 'N5C');
        [, $script] = $this->countQueries($f['attempt']);

        $modes = [];
        foreach ($script['questions'] as $q) {
            $this->assertIsInt($q['question_id']);
            $this->assertIsInt($q['question_version_id']);
            // Automatically graded questions carry the submission grade; manual ones do not.
            $this->assertSame($q['grading_mode'] === 'automatic' ? 1 : 0, $q['expected_grade_revision'], $q['type']);
            $this->assertTrue($q['capabilities']['keys'] === false || $q['capabilities']['keys'] === true);
            $modes[$q['type']] = $q['grading_mode'];
        }
        $this->assertSame('automatic', $modes['mcq']);
        $this->assertSame('automatic', $modes['true_false']);
        $this->assertSame('manual', $modes['short_answer']);
        $this->assertSame('manual', $modes['essay']);
        $this->assertContains($modes['matching'], ['per_pair', 'all_or_nothing', 'manual']);
    }
}
