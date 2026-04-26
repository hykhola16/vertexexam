<?php

namespace App\Services;

class WhatsAppTemplateCatalog
{
    protected const DEFINITIONS = [
        'vertex_otp_register' => [
            'name' => 'vertex_otp_register',
            'category' => 'authentication',
            'description' => 'OTP verification for registration only.',
            'variables' => [
                '1' => 'OTP',
            ],
            'body' => '{{1}} is your Vertex Exam verification code for registration. Do not share this code with anyone.',
        ],
        'vertex_result_ready' => [
            'name' => 'vertex_result_ready',
            'category' => 'utility',
            'description' => 'Result-ready notification after a mock submission is processed.',
            'variables' => [
                '1' => 'Name',
                '2' => 'Score',
                '3' => 'Total Marks',
            ],
            'body' => 'Hi {{1}}, your mock test result is ready. Score: {{2}}/{{3}}. Please open the Vertex Exam app to view details.',
        ],
        'vertex_trial_ending' => [
            'name' => 'vertex_trial_ending',
            'category' => 'utility',
            'description' => 'Reminder that a student trial is close to expiry.',
            'variables' => [
                '1' => 'Name',
                '2' => 'Days Left',
            ],
            'body' => 'Hi {{1}}, your Vertex Exam trial will expire in {{2}} days. Please upgrade your plan to continue access.',
        ],
        'vertex_plan_expiry' => [
            'name' => 'vertex_plan_expiry',
            'category' => 'utility',
            'description' => 'Premium expiry reminder before access ends.',
            'variables' => [
                '1' => 'Name',
                '2' => 'Expiry Date',
            ],
            'body' => 'Hi {{1}}, your Vertex Exam plan will expire on {{2}}. Please renew your plan to continue services.',
        ],
        'vertex_payment_success' => [
            'name' => 'vertex_payment_success',
            'category' => 'utility',
            'description' => 'Payment success confirmation after plan activation.',
            'variables' => [
                '1' => 'Name',
                '2' => 'Plan Name',
            ],
            'body' => 'Hi {{1}}, your payment has been successfully processed. Your {{2}} plan is now active on Vertex Exam.',
        ],
        'vertex_admin_notice' => [
            'name' => 'vertex_admin_notice',
            'category' => 'utility',
            'description' => 'Operational notice from admin to the student.',
            'variables' => [
                '1' => 'Name',
                '2' => 'Notice Title',
            ],
            'body' => 'Hi {{1}}, a new update is available: {{2}}. Please check the Vertex Exam app for more details.',
        ],
    ];

    public function definitions(string $language = 'en_US'): array
    {
        return array_map(function (array $template) use ($language) {
            $template['language'] = $language;
            $template['variable_count'] = count($template['variables']);
            $template['variable_labels'] = array_values($template['variables']);

            return $template;
        }, self::DEFINITIONS);
    }

    public function names(): array
    {
        return array_keys(self::DEFINITIONS);
    }

    public function categories(): array
    {
        return array_values(array_unique(array_map(
            fn (array $template) => $template['category'],
            self::DEFINITIONS
        )));
    }

    public function render(string $templateName, array $bindings): ?string
    {
        $template = self::DEFINITIONS[$templateName] ?? null;

        if (! $template) {
            return null;
        }

        $body = $template['body'];

        foreach ($template['variables'] as $position => $label) {
            $body = str_replace('{{'.$position.'}}', (string) ($bindings[$position] ?? ''), $body);
        }

        return $body;
    }
}
