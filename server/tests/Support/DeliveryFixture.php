<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\User;
use App\Services\ExaminationAuthoring;
use App\Services\QuestionBank;
use Illuminate\Support\Facades\DB;

final class DeliveryFixture
{
    public static function create(string $tag = 'D', int $limit = 2, string $order = 'random', array $window = [], int $questionCount = 5): array
    {
        $f = AcademicFixture::create($tag);
        if ($window) {
            DB::table('semesters')->where('id', $f['semester'])->update(['ends_on' => substr($window['ends_at'], 0, 10)]);
        }
        foreach ([[$f['instructor'], 'instructor', 'assigned'], [$f['student'], 'student', 'self']] as [$u,$role,$mode]) {
            DB::table('role_user')->insert(['user_id' => $u->id, 'role_id' => DB::table('roles')->where('code', $role)->value('id'), 'scope_mode' => $mode]);
        }
        $category = DB::table('question_categories')->insertGetId(['course_id' => $f['course'], 'name' => $tag.' category']);
        $questions = [];
        $types = ['mcq', 'true_false', 'matching', 'short_answer', 'essay'];
        foreach (range(0, max(4, $questionCount - 1)) as $index) {
            $type = $types[$index % 5];
            $d = ['question_category_id' => $category, 'type' => $type, 'prompt' => 'Private fixture '.$type.($index >= 5 ? ' '.$index : ''), 'explanation' => 'NeverDeliverRestrictedExplanation'];
            $d += match ($type) {
                'mcq' => ['options' => [['body' => 'First', 'is_correct' => true], ['body' => 'Second', 'is_correct' => false]]],'true_false' => ['correct_answer' => false],'matching' => ['left' => ['L1', 'L2'], 'right' => ['R1', 'R2'], 'pairs' => [['left' => 1, 'right' => 2], ['left' => 2, 'right' => 1]]],default => []
            };
            $questions[] = app(QuestionBank::class)->revise($f['instructor'], $d);
        }
        $type = DB::table('examination_types')->insertGetId(['code' => $tag.'-TYPE', 'name' => 'Synthetic delivery type']);
        $author = app(ExaminationAuthoring::class);
        $exam = $author->create($f['instructor'], ['course_offering_id' => $f['offering'], 'code' => $tag.'-EXAM', 'title' => 'Synthetic delivery paper', 'instructions' => 'Synthetic only', 'examination_type_id' => $type, 'starts_at' => $window['starts_at'] ?? '2026-03-01T10:00:00Z', 'ends_at' => $window['ends_at'] ?? '2026-03-01T12:00:00Z', 'duration_seconds' => $window['duration_seconds'] ?? 3600, 'attempt_limit' => $limit, 'question_order' => $order, 'weight_percent' => '30.0000', 'rounding_places' => 2]);
        $v = $author->paper($f['instructor'], $exam['revision']['id'], ['expected_updated_at' => $exam['revision']['updated_at'], 'questions' => array_map(fn ($q) => ['question_version_id' => $q['version_id'], 'max_mark' => '10.0000'], $questions)]);
        $v = $author->transition($f['instructor'], $v['id'], 'submit', ['expected_updated_at' => $v['updated_at']]);
        $reviewer = User::factory()->create();
        DB::table('role_user')->insert(['user_id' => $reviewer->id, 'role_id' => DB::table('roles')->where('code', 'system_administrator')->value('id'), 'scope_mode' => 'global']);
        $v = $author->transition($reviewer, $v['id'], 'review', ['expected_updated_at' => $v['updated_at'], 'decision' => 'approve']);
        $v = $author->transition($reviewer, $v['id'], 'publish', ['expected_updated_at' => $v['updated_at']]);
        $eligibility = $author->eligibility($f['instructor'], $exam['examination_id'], ['course_enrollment_id' => $f['enrollment'], 'status' => 'eligible']);

        return [...$f, 'examination' => $exam['examination_id'], 'revision' => $v['id'], 'eligibility' => $eligibility['id'], 'questions' => $questions, 'reviewer' => $reviewer];
    }
}
