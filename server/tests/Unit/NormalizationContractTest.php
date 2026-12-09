<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class NormalizationContractTest extends TestCase
{
    public function test_canonical_schema_has_no_comma_separated_answer_or_duplicated_student_fields(): void
    {
        $tables = json_decode(file_get_contents(dirname(__DIR__, 2).'/database/schema_manifest.json'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertContains('question_option_id', $tables['response_choices']);
        $this->assertContains('left_item_id', $tables['response_matches']);
        $this->assertNotContains('answer_payload', $tables['responses']);
        $this->assertNotContains('student_id', $tables['examination_attempts']);
        $this->assertNotContains('course_id', $tables['results']);
        $this->assertNotContains('raw_score', $tables['result_versions']);
        $this->assertContains('grade_revision_id', $tables['result_version_grades']);
    }
}
