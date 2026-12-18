<?php

namespace App\Support;

/**
 * The fields an HR letter template may use, written as {{key}} in the body.
 *
 * Each entry has a label for the editor, a sample value for the live preview
 * and a group. Salary fields need salary view and print permissions both to
 * preview and to issue.
 */
final class LetterPlaceholders
{
    public const SALARY_KEYS = ['salary', 'currency_code'];

    /**
     * @return array<string, array{label: string, sample: string, group: string}>
     */
    public static function all(): array
    {
        return [
            'employee_name' => ['label' => 'Employee name', 'sample' => 'Ayesha Khan', 'group' => 'Employee'],
            'employee_code' => ['label' => 'Employee code', 'sample' => 'LHR-0042', 'group' => 'Employee'],
            'designation' => ['label' => 'Designation', 'sample' => 'Senior Accountant', 'group' => 'Employee'],
            'department' => ['label' => 'Department', 'sample' => 'Finance', 'group' => 'Employee'],
            'branch' => ['label' => 'Branch', 'sample' => 'Lahore Gulberg', 'group' => 'Employee'],
            'employment_type' => ['label' => 'Employment type', 'sample' => 'Full time', 'group' => 'Employee'],
            'joining_date' => ['label' => 'Joining date', 'sample' => '3 March 2021', 'group' => 'Employee'],
            'service_length' => ['label' => 'Length of service', 'sample' => '3 years and 9 months', 'group' => 'Employee'],
            'salary' => ['label' => 'Basic salary', 'sample' => '185,000.00', 'group' => 'Salary'],
            'currency_code' => ['label' => 'Currency', 'sample' => 'PKR', 'group' => 'Salary'],
            'issue_date' => ['label' => 'Issue date', 'sample' => now()->format('j F Y'), 'group' => 'Letter'],
            'document_number' => ['label' => 'Document number', 'sample' => 'EXP-'.now()->year.'-0001', 'group' => 'Letter'],
            'organization_name' => ['label' => 'Organization', 'sample' => (string) config('app.name'), 'group' => 'Letter'],
            'signatory_name' => ['label' => 'Signatory name', 'sample' => 'Taha Faisal', 'group' => 'Letter'],
            'signatory_title' => ['label' => 'Signatory title', 'sample' => 'HR Manager', 'group' => 'Letter'],
        ];
    }

    /**
     * Starting wording for each letter type, offered when creating a template.
     *
     * @return array<string, array{name: string, body: string}>
     */
    public static function starters(): array
    {
        return [
            'experience' => [
                'name' => 'Experience letter',
                'body' => "TO WHOM IT MAY CONCERN\n\nThis is to certify that {{employee_name}} (employee code {{employee_code}}) has been working with {{organization_name}} since {{joining_date}}, and is currently serving as {{designation}} in the {{department}} department at our {{branch}} branch.\n\nDuring {{service_length}} of service, we have found them to be dedicated, honest and hardworking. We wish them every success in the future.\n\nThis letter is issued on request and carries no liability on the part of the organization.",
            ],
            'salary' => [
                'name' => 'Salary certificate',
                'body' => "TO WHOM IT MAY CONCERN\n\nThis is to certify that {{employee_name}} (employee code {{employee_code}}) is employed with {{organization_name}} as {{designation}} at our {{branch}} branch since {{joining_date}}.\n\nTheir current monthly basic salary is {{currency_code}} {{salary}}.\n\nThis certificate is issued on the employee's request for whatever purpose it may serve.",
            ],
            'employment' => [
                'name' => 'Employment certificate',
                'body' => "TO WHOM IT MAY CONCERN\n\nThis is to confirm that {{employee_name}} (employee code {{employee_code}}) is a {{employment_type}} employee of {{organization_name}}, working as {{designation}} in the {{department}} department since {{joining_date}}.\n\nThis certificate is issued on request.",
            ],
            'appointment' => [
                'name' => 'Appointment letter',
                'body' => "Dear {{employee_name}},\n\nWe are pleased to confirm your appointment as {{designation}} in the {{department}} department at our {{branch}} branch, effective {{joining_date}}.\n\nYour employee code is {{employee_code}}. Your terms of employment, including working hours, leave and benefits, follow the policies of {{organization_name}} as amended from time to time.\n\nWe welcome you to the team and look forward to working with you.",
            ],
            'other' => [
                'name' => '',
                'body' => "Dear {{employee_name}},\n\n\n",
            ],
        ];
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    /**
     * Placeholders used in a body, in order of first use.
     *
     * @return list<string>
     */
    public static function used(string $body): array
    {
        preg_match_all('/\{\{\s*([a-z_]+)\s*\}\}/', $body, $matches);

        return array_values(array_unique($matches[1]));
    }

    /** @return list<string> */
    public static function unknown(string $body): array
    {
        return array_values(array_diff(self::used($body), self::keys()));
    }

    public static function needsSalary(string $body): bool
    {
        return array_intersect(self::used($body), self::SALARY_KEYS) !== [];
    }

    /**
     * @param  array<string, string>  $values
     */
    public static function fill(string $body, array $values): string
    {
        return (string) preg_replace_callback(
            '/\{\{\s*([a-z_]+)\s*\}\}/',
            fn (array $match): string => array_key_exists($match[1], $values) ? $values[$match[1]] : $match[0],
            $body,
        );
    }
}
