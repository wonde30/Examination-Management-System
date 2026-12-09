<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\AuthoringInput as Input;
use Illuminate\Support\Facades\DB;

final class AttemptAnswers
{
    public function normalize(int $version, string $type, mixed $answer): mixed
    {
        if ($type === 'mcq') {
            if ($answer === null) {
                return [];
            }
            if (! is_array($answer) || ! array_is_list($answer) || count($answer) > 20) {
                Input::fail('answers', 'MCQ answer must be an ordered option-ID list.');
            }
            $d = Input::data(['ids' => $answer], ['ids' => 'array', 'ids.*' => 'required|integer|min:1|distinct']);
            $ids = array_map('intval', $d['ids']);
            sort($ids, SORT_NUMERIC);
            if (DB::table('question_options')->where('question_version_id', $version)->whereIn('id', $ids)->count() !== count($ids)) {
                Input::fail('answers', 'An option does not belong to the displayed question.');
            }
            if (count($ids) > 1 && ! DB::table('question_choice_settings')->where('question_version_id', $version)->value('allow_multiple')) {
                Input::fail('answers', 'This question permits only one option.');
            }

            return $ids;
        }
        if ($type === 'true_false') {
            if ($answer !== null && ! is_bool($answer)) {
                Input::fail('answers', 'A true/false answer must be a JSON boolean or null.');
            }

            return $answer;
        }
        if (in_array($type, ['short_answer', 'essay'], true)) {
            if ($answer === null || $answer === '') {
                return null;
            }
            if (! is_string($answer) || mb_strlen($answer) > 100000) {
                Input::fail('answers', 'Text answer must contain at most 100000 characters.');
            }

            return $answer;
        }
        if ($type === 'matching') {
            if ($answer === null) {
                return [];
            }
            if (! is_array($answer) || ! array_is_list($answer) || count($answer) > 50) {
                Input::fail('answers', 'Matching answer must be an item-pair list.');
            }
            $d = Input::data(['pairs' => $answer], ['pairs' => 'array', 'pairs.*' => 'required|array:left_item_id,right_item_id', 'pairs.*.left_item_id' => 'required|integer|min:1|distinct', 'pairs.*.right_item_id' => 'required|integer|min:1']);
            $pairs = [];
            foreach ($d['pairs'] as $pair) {
                if (! DB::table('matching_left_items')->where('question_version_id', $version)->where('id', $pair['left_item_id'])->exists() || ! DB::table('matching_right_items')->where('question_version_id', $version)->where('id', $pair['right_item_id'])->exists()) {
                    Input::fail('answers', 'Matching items must belong to the displayed question.');
                }
                $pairs[] = ['left_item_id' => (int) $pair['left_item_id'], 'right_item_id' => (int) $pair['right_item_id']];
            }
            $right = array_column($pairs, 'right_item_id');
            if (count(array_unique($right)) !== count($right) && ! DB::table('question_matching_settings')->where('question_version_id', $version)->value('allow_right_reuse')) {
                Input::fail('answers', 'This question does not permit repeated right items.');
            }
            usort($pairs, fn ($a, $b) => $a['left_item_id'] <=> $b['left_item_id']);

            return $pairs;
        }
        Input::fail('answers', 'Unsupported question type.');
    }

    public function write(int $id, string $type, mixed $answer): void
    {
        foreach (['response_choices', 'response_booleans', 'response_texts', 'response_matches'] as $table) {
            DB::table($table)->where('response_id', $id)->delete();
        }
        if ($type === 'mcq') {
            foreach ($answer as $option) {
                DB::table('response_choices')->insert(['response_id' => $id, 'question_option_id' => $option]);
            }
        }
        if ($type === 'true_false' && $answer !== null) {
            DB::table('response_booleans')->insert(['response_id' => $id, 'answer' => $answer]);
        }
        if (in_array($type, ['short_answer', 'essay'], true) && $answer !== null) {
            DB::table('response_texts')->insert(['response_id' => $id, 'answer' => $answer]);
        }
        if ($type === 'matching') {
            foreach ($answer as $pair) {
                DB::table('response_matches')->insert(['response_id' => $id, ...$pair]);
            }
        }
    }
}
