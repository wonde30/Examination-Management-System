<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ExaminationReferenceSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            DB::table('roles')->updateOrInsert(['code' => 'system_administrator'], ['name' => 'System Administrator']);
            DB::table('roles')->updateOrInsert(['code' => 'examination_officer'], ['name' => 'Examination Officer']);
            DB::table('roles')->updateOrInsert(['code' => 'department_head'], ['name' => 'Department Head']);
            DB::table('roles')->updateOrInsert(['code' => 'instructor'], ['name' => 'Instructor/Lecturer']);
            DB::table('roles')->updateOrInsert(['code' => 'student'], ['name' => 'Student']);
            DB::table('roles')->updateOrInsert(['code' => 'academic_dean'], ['name' => 'College/Academic Dean']);
            DB::table('roles')->updateOrInsert(['code' => 'ict_support_officer'], ['name' => 'ICT Support Officer']);
            DB::table('roles')->updateOrInsert(['code' => 'auditor_quality_assurance'], ['name' => 'Auditor/Quality Assurance Officer']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_01'], ['description' => 'User Authentication']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_02'], ['description' => 'User Management']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_03'], ['description' => 'Role-Based Access Control']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_04'], ['description' => 'Student Management']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_05'], ['description' => 'Instructor Management']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_06'], ['description' => 'Department and Program Management']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_07'], ['description' => 'Course Management']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_08'], ['description' => 'Examination Scheduling']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_09'], ['description' => 'Examination Creation']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_10'], ['description' => 'Question Bank Management']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_11'], ['description' => 'Question Type Management']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_12'], ['description' => 'Examination Paper Preparation']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_13'], ['description' => 'Examination Configuration']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_14'], ['description' => 'Student Examination Eligibility']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_15'], ['description' => 'Examination Publication']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_16'], ['description' => 'Student Examination Access']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_17'], ['description' => 'Online Examination Delivery']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_18'], ['description' => 'Examination Timer']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_19'], ['description' => 'Answer Submission']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_20'], ['description' => 'Automatic Answer Saving']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_21'], ['description' => 'Examination Attempt Management']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_22'], ['description' => 'Automatic Objective Grading']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_23'], ['description' => 'Manual Answer Grading']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_24'], ['description' => 'Result Calculation']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_25'], ['description' => 'Result Review and Approval']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_26'], ['description' => 'Result Publication']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_27'], ['description' => 'Student Result Access']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_28'], ['description' => 'Examination Reports']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_29'], ['description' => 'Student Participation Tracking']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_30'], ['description' => 'Notifications and Announcements']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_31'], ['description' => 'Examination Record Management']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_32'], ['description' => 'Audit Trail Management']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_33'], ['description' => 'Examination Security Management']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_34'], ['description' => 'Backup and Recovery Management']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_35'], ['description' => 'Dashboard Management']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_36'], ['description' => 'Data Export']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_37'], ['description' => 'Examination History']);
            DB::table('permissions')->updateOrInsert(['code' => 'fr_38'], ['description' => 'System Configuration']);
            DB::table('permissions')->updateOrInsert(['code' => 'examination_review'], ['description' => 'Examination review and approval from the original functional scope']);
            DB::table('question_types')->updateOrInsert(['code' => 'mcq'], ['name' => 'Multiple choice']);
            DB::table('question_types')->updateOrInsert(['code' => 'true_false'], ['name' => 'True/false']);
            DB::table('question_types')->updateOrInsert(['code' => 'matching'], ['name' => 'Matching']);
            DB::table('question_types')->updateOrInsert(['code' => 'short_answer'], ['name' => 'Short answer']);
            DB::table('question_types')->updateOrInsert(['code' => 'essay'], ['name' => 'Essay']);
            DB::table('academic_unit_types')->updateOrInsert(['code' => 'college'], ['name' => 'College']);
            DB::table('academic_unit_types')->updateOrInsert(['code' => 'department'], ['name' => 'Department']);
        });
    }
}
