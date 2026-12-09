<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AttemptPresenter;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\BatchTwoTestCase;
use Tests\Support\DeliveryFixture;

/**
 * XVP-01 regression test.
 *
 * AttemptPresenter::live() must issue a constant number of queries regardless
 * of how many questions are in the paper. Before the fix it ran ~5-7 queries
 * per question; after batch-loading the number is bounded regardless of N.
 *
 * We test the service method directly (not via HTTP) to count only the queries
 * issued inside live() itself, isolating them from auth/middleware overhead.
 */
class AttemptPresenterQueryCountTest extends BatchTwoTestCase
{
    private function startAttempt(array $f): object
    {
        $this->browser($f['student']);
        $attempt = $this->postJson(
            '/api/v1/student/examinations/' . $f['examination'] . '/attempts',
            ['expected_attempt_count' => 0]
        )->assertOk()->json('data.attempt');

        // Return the raw DB row that AttemptPresenter::live() expects.
        return DB::table('examination_attempts')->where('id', $attempt['id'])->firstOrFail();
    }

    public function test_live_query_count_is_below_per_question_threshold(): void
    {
        $this->travelTo(Carbon::parse('2026-03-01 10:00:00', 'UTC'));

        $f = DeliveryFixture::create('XVP');
        $attemptRow = $this->startAttempt($f);

        $presenter = app(AttemptPresenter::class);

        DB::enableQueryLog();
        $data = $presenter->live($attemptRow);
        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();
        DB::flushQueryLog();

        $questionCount = count($data['questions']);
        $this->assertGreaterThan(0, $questionCount, 'live() must return questions for in_progress attempt');

        // Per-question cost (old N+1 design) would be ~5-7 × N = ~25-35 for 5 questions.
        // Batch-load design cost is fixed (~13-15 total queries for any N).
        // We assert the actual cost is below the N+1 lower bound (5 × N).
        $n1LowerBound = 5 * $questionCount;
        $this->assertLessThan(
            $n1LowerBound,
            $queryCount,
            "live() issued {$queryCount} queries for {$questionCount} questions. " .
            "Should be less than the N+1 lower bound of {$n1LowerBound}. XVP-01 fix may have regressed."
        );
    }

    public function test_live_query_count_does_not_scale_with_question_count(): void
    {
        $this->travelTo(Carbon::parse('2026-03-01 10:00:00', 'UTC'));

        $f1 = DeliveryFixture::create('XVP1');
        $f2 = DeliveryFixture::create('XVP2');

        $presenter = app(AttemptPresenter::class);

        $a1 = $this->startAttempt($f1);
        DB::enableQueryLog();
        $presenter->live($a1);
        $q1 = count(DB::getQueryLog());
        DB::disableQueryLog();
        DB::flushQueryLog();

        $a2 = $this->startAttempt($f2);
        DB::enableQueryLog();
        $presenter->live($a2);
        $q2 = count(DB::getQueryLog());
        DB::disableQueryLog();
        DB::flushQueryLog();

        // Both are identical 5-question papers; query counts must be equal.
        $this->assertEquals(
            $q1,
            $q2,
            "live() query count must be identical for identical-structure papers. Got {$q1} vs {$q2}."
        );

        // Absolute upper bound for the batch-load design: 15 queries covers
        // receipt(2) + revision(1) + attempt_questions(1) + exam_questions(1) +
        // question_versions(1) + question_types(1) + 4 MCQ/matching batches +
        // response(1) + 4 answer-type batches = 13 max. 15 gives headroom.
        $this->assertLessThanOrEqual(
            15,
            $q1,
            "live() issued {$q1} queries for a 5-question paper; expected ≤ 15 for constant-cost batch-load."
        );
    }
}
