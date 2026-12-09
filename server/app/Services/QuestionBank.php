<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Question;
use App\Models\QuestionCategory;
use App\Models\User;
use App\Support\AuthoringInput as Input;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class QuestionBank
{
    public function __construct(private ExaminationAccess $access, private ControlPlane $control, private AuditService $audit) {}

    public function category(User $u, array $d, ?int $id = null): object
    {
        app(AccessControl::class)->require($u, 'question_bank.manage');
        $d = Input::data($d, ['course_id' => ($id ? 'prohibited' : 'required|integer|exists:courses,id'), 'name' => 'required|string|max:120', 'parent_id' => 'nullable|integer|exists:question_categories,id']);

        return $this->control->run($u, 'question_bank.manage', function ($actor) use ($d, $id) {
            $old = $id ? $this->access->category($actor, 'question_bank.manage', $id) : null;
            $course = $old?->course_id ?? (int) $d['course_id'];
            $this->access->query($actor, 'question_bank.manage', 'courses')->where('id', $course)->firstOrFail();
            if (! DB::table('courses')->where('id', $course)->value('is_active')) {
                Input::fail('course_id', 'The course is inactive.');
            }
            $selectedParent = array_key_exists('parent_id', $d) ? $d['parent_id'] : $old?->parent_id;
            $parent = $selectedParent;
            $seen = $id ? [$id] : [];
            while ($parent !== null) {
                if (in_array($parent, $seen)) {
                    Input::fail('parent_id', 'Category hierarchy would contain a cycle.');
                }
                $p = DB::table('question_categories')->where('id', $parent)->firstOrFail();
                if ($p->course_id !== $course) {
                    Input::fail('parent_id', 'Parent category must belong to the same course.');
                }
                $seen[] = $parent;
                $parent = $p->parent_id;
            }
            $values = ['name' => $d['name'], 'parent_id' => $selectedParent];
            if ($id) {
                DB::table('question_categories')->where('id', $id)->update($values);
            } else {
                $id = DB::table('question_categories')->insertGetId(['course_id' => $course, ...$values]);
            }
            $m = QuestionCategory::query()->findOrFail($id);
            $this->audit->record('question_categories.'.($old ? 'updated' : 'created'), $m, $actor, $old ? (array) $old : [], $m->getAttributes());

            return (object) $m->getAttributes();
        });
    }

    public function revise(User $u, array $d, ?int $questionId = null): array
    {
        app(AccessControl::class)->require($u, 'question_bank.manage');
        $rules = ['question_category_id' => $questionId ? 'prohibited' : 'required|integer|exists:question_categories,id',
            'expected_version_no' => $questionId ? 'required|integer|min:1' : 'prohibited',
            'type' => 'required|in:mcq,true_false,matching,short_answer,essay', 'prompt' => 'required|string|max:30000', 'explanation' => 'nullable|string|max:30000',
            'options' => 'sometimes|array|min:2|max:20', 'options.*' => 'required|array:body,is_correct', 'options.*.body' => 'required|string|max:10000', 'options.*.is_correct' => 'required|boolean',
            'allow_multiple' => 'sometimes|boolean', 'correct_answer' => 'sometimes|required|boolean',
            'left' => 'sometimes|array|min:2|max:50', 'left.*' => 'required|string|max:10000', 'right' => 'sometimes|array|min:2|max:50', 'right.*' => 'required|string|max:10000',
            'pairs' => 'sometimes|array|min:2|max:50', 'pairs.*' => 'required|array:left,right', 'pairs.*.left' => 'required|integer|min:1', 'pairs.*.right' => 'required|integer|min:1',
            'allow_right_reuse' => 'sometimes|boolean', 'grading_method' => ['sometimes', Rule::in(['manual', 'exact_pairs', 'per_pair'])]];
        $d = Input::data($d, $rules);
        $specific = match ($d['type']) {
            'mcq' => ['options', 'allow_multiple'],'true_false' => ['correct_answer'],'matching' => ['left', 'right', 'pairs', 'allow_right_reuse', 'grading_method'],default => []
        };
        foreach (['options', 'allow_multiple', 'correct_answer', 'left', 'right', 'pairs', 'allow_right_reuse', 'grading_method'] as $key) {
            if (array_key_exists($key, $d) && ! in_array($key, $specific, true)) {
                Input::fail($key, 'This field is incompatible with the selected type.');
            }
        }
        if ($d['type'] === 'mcq') {
            if (! isset($d['options']) || ! array_is_list($d['options'])) {
                Input::fail('options', 'Provide an ordered option list.');
            }
            $n = count(array_filter($d['options'], fn ($o) => (bool) $o['is_correct']));
            if ($n < 1 || (! (bool) ($d['allow_multiple'] ?? false) && $n !== 1)) {
                Input::fail('options', 'Select exactly one correct option, or enable multiple answers.');
            }
        }
        if ($d['type'] === 'true_false' && ! array_key_exists('correct_answer', $d)) {
            Input::fail('correct_answer', 'A boolean key is required.');
        }
        if ($d['type'] === 'matching') {
            foreach (['left', 'right', 'pairs'] as $key) {
                if (! isset($d[$key]) || ! array_is_list($d[$key])) {
                    Input::fail($key, 'Provide an ordered list.');
                }
            }
            $left = [];
            $right = [];
            foreach ($d['pairs'] as $pair) {
                if ($pair['left'] > count($d['left']) || $pair['right'] > count($d['right']) || in_array($pair['left'], $left)) {
                    Input::fail('pairs', 'Every left item needs exactly one valid right item.');
                }
                $left[] = $pair['left'];
                $right[] = $pair['right'];
            }
            if (count($left) !== count($d['left'])) {
                Input::fail('pairs', 'Map every left item.');
            }
            if (! ($d['allow_right_reuse'] ?? false) && count(array_unique($right)) !== count($right)) {
                Input::fail('pairs', 'Repeated right items require allow_right_reuse.');
            }
        }

        return $this->control->run($u, 'question_bank.manage', function ($actor) use ($d, $questionId) {
            $q = $questionId ? $this->access->question($actor, 'question_bank.manage', $questionId, true) : null;
            if ($q && $q->status !== 'active') {
                abort(409, 'Archived questions cannot receive new revisions.');
            }
            $cat = $this->access->category($actor, 'question_bank.manage', $q?->question_category_id ?? $d['question_category_id']);
            if (! DB::table('courses')->where('id', $cat->course_id)->value('is_active')) {
                Input::fail('question_category_id', 'The course is inactive.');
            }
            $version = $q ? (int) DB::table('question_versions')->where('question_id', $q->id)->max('version_no') : 0;
            if ($q && $version !== (int) $d['expected_version_no']) {
                abort(409, 'The question has a newer version. Reload before saving.');
            }
            if (! $q) {
                $questionId = DB::table('questions')->insertGetId(['question_category_id' => $cat->id, 'author_id' => $actor->id, 'created_at' => now(), 'updated_at' => now()]);
            }
            $id = DB::table('question_versions')->insertGetId(['question_id' => $questionId, 'version_no' => $version + 1, 'question_type_id' => DB::table('question_types')->where('code', $d['type'])->value('id'), 'prompt' => $d['prompt'], 'explanation' => $d['explanation'] ?? null, 'created_at' => now()]);
            if ($d['type'] === 'mcq') {
                DB::table('question_choice_settings')->insert(['question_version_id' => $id, 'allow_multiple' => (bool) ($d['allow_multiple'] ?? false), 'grading_method' => 'exact_set']);
                foreach ($d['options'] as $i => $option) {
                    $oid = DB::table('question_options')->insertGetId(['question_version_id' => $id, 'position' => $i + 1, 'body' => $option['body']]);
                    if ($option['is_correct']) {
                        DB::table('question_choice_keys')->insert(['question_option_id' => $oid]);
                    }
                }
            }
            if ($d['type'] === 'true_false') {
                DB::table('question_boolean_keys')->insert(['question_version_id' => $id, 'correct_answer' => (bool) $d['correct_answer']]);
            }
            if ($d['type'] === 'matching') {
                DB::table('question_matching_settings')->insert(['question_version_id' => $id, 'allow_right_reuse' => (bool) ($d['allow_right_reuse'] ?? false), 'grading_method' => $d['grading_method'] ?? 'manual']);
                $ids = [];
                foreach (['left', 'right'] as $side) {
                    foreach ($d[$side] as $i => $body) {
                        $ids[$side][$i + 1] = DB::table('matching_'.$side.'_items')->insertGetId(['question_version_id' => $id, 'position' => $i + 1, 'body' => $body]);
                    }
                }
                foreach ($d['pairs'] as $pair) {
                    DB::table('matching_keys')->insert(['left_item_id' => $ids['left'][$pair['left']], 'right_item_id' => $ids['right'][$pair['right']]]);
                }
            }
            DB::table('questions')->where('id', $questionId)->update(['updated_at' => now()]);
            $this->audit->record('questions.version_created', Question::query()->findOrFail($questionId), $actor, [], ['question_id' => $questionId, 'version_id' => $id, 'version_no' => $version + 1, 'type' => $d['type']]);

            return ['question_id' => $questionId, 'version_id' => $id, 'version_no' => $version + 1];
        });
    }

    public function archive(User $u, int $id): void
    {
        $this->control->run($u, 'question_bank.manage', function ($actor) use ($id) {
            $this->access->question($actor, 'question_bank.manage', $id, true);
            DB::table('questions')->where('id', $id)->update(['status' => 'archived', 'updated_at' => now()]);
            $this->audit->record('questions.archived', Question::query()->findOrFail($id), $actor, [], ['status' => 'archived']);
        });
    }

    /** Reject malformed legacy/imported key graphs before they enter a new reviewed paper. */
    public function assertComplete(int $id): void
    {
        $v = DB::table('question_versions')->where('id', $id)->firstOrFail();
        $type = DB::table('question_types')->where('id', $v->question_type_id)->value('code');
        if (trim($v->prompt) === '') {
            Input::fail('questions', 'A selected question has no prompt.');
        }
        $choice = DB::table('question_choice_settings')->where('question_version_id', $id)->first();
        $boolean = DB::table('question_boolean_keys')->where('question_version_id', $id)->first();
        $matching = DB::table('question_matching_settings')->where('question_version_id', $id)->first();
        if (($type !== 'mcq' && $choice) || ($type !== 'true_false' && $boolean) || ($type !== 'matching' && $matching)) {
            Input::fail('questions', 'A question has incompatible type-specific records.');
        }
        if ($type === 'mcq') {
            $options = DB::table('question_options')->where('question_version_id', $id)->pluck('id');
            $keys = DB::table('question_choice_keys')->whereIn('question_option_id', $options)->count();
            if (! $choice || $options->count() < 2 || $keys < 1 || (! $choice->allow_multiple && $keys !== 1)) {
                Input::fail('questions', 'A selected MCQ has incomplete options or keys.');
            }
        } elseif ($type === 'true_false') {
            if (! $boolean) {
                Input::fail('questions', 'A selected true/false question has no key.');
            }
        } elseif ($type === 'matching') {
            $left = DB::table('matching_left_items')->where('question_version_id', $id)->pluck('id');
            $right = DB::table('matching_right_items')->where('question_version_id', $id)->pluck('id');
            $pairs = DB::table('matching_keys')->whereIn('left_item_id', $left)->get();
            if (! $matching || $left->count() < 2 || $right->count() < 2 || $pairs->count() !== $left->count() || $pairs->contains(fn ($p) => ! $right->contains($p->right_item_id)) || (! $matching->allow_right_reuse && $pairs->pluck('right_item_id')->unique()->count() !== $pairs->count())) {
                Input::fail('questions', 'A selected matching question has invalid or incomplete pairs.');
            }
        } elseif (! in_array($type, ['short_answer', 'essay'], true)) {
            Input::fail('questions', 'The question type is unsupported.');
        }
    }

    /** Explicit DTO. Never serialize Eloquent keys or matching relationships automatically. */
    public function version(int $id, bool $keys = false): array
    {
        $v = DB::table('question_versions')->where('id', $id)->firstOrFail();
        $d = ['id' => $v->id, 'question_id' => $v->question_id, 'version_no' => $v->version_no, 'type' => DB::table('question_types')->where('id', $v->question_type_id)->value('code'), 'prompt' => $v->prompt, 'created_at' => $v->created_at];
        if ($keys) {
            $d['explanation'] = $v->explanation;
        }
        if ($d['type'] === 'mcq') {
            $d['settings'] = (array) DB::table('question_choice_settings')->where('question_version_id', $id)->first();
            $d['options'] = DB::table('question_options')->where('question_version_id', $id)->orderBy('position')->get(['id', 'position', 'body'])->map(function ($o) use ($keys) {
                $a = (array) $o;
                if ($keys) {
                    $a['is_correct'] = DB::table('question_choice_keys')->where('question_option_id', $o->id)->exists();
                }

                return $a;
            })->all();
        }
        if ($d['type'] === 'true_false' && $keys) {
            $d['correct_answer'] = (bool) DB::table('question_boolean_keys')->where('question_version_id', $id)->value('correct_answer');
        }
        if ($d['type'] === 'matching') {
            $d['settings'] = (array) DB::table('question_matching_settings')->where('question_version_id', $id)->first();
            foreach (['left', 'right'] as $side) {
                $d[$side] = DB::table('matching_'.$side.'_items')->where('question_version_id', $id)->orderBy('position')->get(['id', 'position', 'body'])->all();
            }
            if ($keys) {
                $d['pairs'] = DB::table('matching_keys')->whereIn('left_item_id', array_column($d['left'], 'id'))->get()->all();
            }
        }

        return $d;
    }
}
