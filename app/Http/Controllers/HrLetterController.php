<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\EmployeeLetter;
use App\Models\HrLetterTemplate;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class HrLetterController extends Controller
{
    private const PLACEHOLDERS = [
        'employee_name',
        'employee_code',
        'designation',
        'department',
        'branch',
        'joining_date',
        'issue_date',
        'salary',
        'currency_code',
        'signatory_name',
        'signatory_title',
    ];

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('letters.view'), 403);
        $user = $request->user();
        $branchIds = $this->visibleBranchIds($user);

        return view('letters.index', [
            'templates' => HrLetterTemplate::query()->orderBy('name')->orderByDesc('version')->get(),
            'employees' => Employee::query()->visibleTo($user)->whereNull('archived_at')
                ->with(['branch:id,name', 'department:id,name', 'designation:id,name'])
                ->orderBy('employee_code')->get(),
            'letters' => EmployeeLetter::query()
                ->whereHas('employee', fn ($query) => $query->whereIn('branch_id', $branchIds))
                ->with(['employee:id,employee_code,full_name', 'template:id,name,version'])
                ->orderByDesc('issued_on')->paginate(20)->withQueryString(),
        ]);
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('letters.create'), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'letter_type' => ['required', Rule::in(['experience', 'salary', 'employment', 'appointment', 'other'])],
            'body' => ['required', 'string', 'max:30000'],
            'signatory_name' => ['nullable', 'string', 'max:255'],
            'signatory_title' => ['nullable', 'string', 'max:255'],
        ]);
        $unknown = $this->unknownPlaceholders($data['body']);
        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'body' => 'Unsupported placeholders: '.implode(', ', $unknown),
            ]);
        }

        $template = DB::transaction(function () use ($request, $data): HrLetterTemplate {
            $version = ((int) HrLetterTemplate::query()
                ->where('name', trim($data['name']))
                ->lockForUpdate()
                ->max('version')) + 1;
            $template = HrLetterTemplate::query()->create([
                ...$data,
                'name' => trim($data['name']),
                'version' => $version,
                'is_active' => true,
                'created_by' => $request->user()->id,
            ]);
            $this->audit($request, 'letter.template_created', $template, [
                'template_name' => $template->name,
                'version' => $template->version,
            ]);

            return $template;
        });

        return back()->with('status', 'Letter template version '.$template->version.' saved.');
    }

    public function issue(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('letters.issue'), 403);
        $data = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'template_id' => ['required', 'integer', 'exists:hr_letter_templates,id'],
            'document_number' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:employee_letters,document_number'],
            'issued_on' => ['required', 'date_format:Y-m-d'],
        ]);
        $employee = Employee::query()->visibleTo($request->user())
            ->whereNull('archived_at')->with(['branch', 'department', 'designation'])
            ->findOrFail($data['employee_id']);
        $template = HrLetterTemplate::query()->where('is_active', true)->findOrFail($data['template_id']);
        $templateBody = $template->body;
        $unknown = $this->unknownPlaceholders($templateBody);
        if ($unknown !== []) {
            throw ValidationException::withMessages(['template_id' => 'The template contains unsupported placeholders.']);
        }

        $usedPlaceholders = $this->placeholders($templateBody);
        $salary = null;
        if (in_array('salary', $usedPlaceholders, true) || in_array('currency_code', $usedPlaceholders, true)) {
            abort_unless(
                $request->user()->can('employees.salary.view') && $request->user()->can('employees.salary.print'),
                403
            );
            $salary = $employee->compensationRecords()
                ->whereDate('effective_from', '<=', $data['issued_on'])
                ->where(fn ($query) => $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $data['issued_on']))
                ->orderByDesc('effective_from')
                ->first();
            if (! $salary) {
                throw ValidationException::withMessages(['template_id' => 'No compensation record is effective on the issue date.']);
            }
            $this->audit($request, 'employee.salary_viewed_for_letter', $employee, [
                'compensation_record_id' => $salary->id,
            ]);
        }

        $values = [
            'employee_name' => $employee->full_name,
            'employee_code' => $employee->employee_code,
            'designation' => $employee->designation->name,
            'department' => $employee->department?->name ?? '',
            'branch' => $employee->branch->name,
            'joining_date' => $employee->joining_date->format('Y-m-d'),
            'issue_date' => $data['issued_on'],
            'salary' => $salary?->basic_salary ?? '',
            'currency_code' => $salary?->currency_code ?? '',
            'signatory_name' => $template->signatory_name ?? '',
            'signatory_title' => $template->signatory_title ?? '',
        ];
        $body = str_replace(
            array_map(fn (string $key): string => '{{'.$key.'}}', array_keys($values)),
            array_values($values),
            $templateBody,
        );

        $letter = EmployeeLetter::query()->create([
            'employee_id' => $employee->id,
            'template_id' => $template->id,
            'template_name' => $template->name,
            'template_version' => $template->version,
            'document_number' => trim($data['document_number']),
            'title' => $template->name,
            'rendered_body' => $body,
            'contains_salary' => in_array('salary', $usedPlaceholders, true) || in_array('currency_code', $usedPlaceholders, true),
            'issued_on' => $data['issued_on'],
            'status' => 'issued',
            'issued_by' => $request->user()->id,
        ]);
        $this->audit($request, 'letter.issued', $letter, [
            'employee_id' => $employee->id,
            'template_id' => $template->id,
            'template_version' => $template->version,
        ]);

        return redirect()->route('letters.print', $letter)->with('status', 'HR letter issued and retained as an encrypted snapshot.');
    }

    public function print(Request $request, EmployeeLetter $letter): View
    {
        abort_unless($request->user()->can('letters.download'), 403);
        $letter = EmployeeLetter::query()
            ->whereKey($letter->id)
            ->whereHas('employee', fn ($query) => $query->visibleTo($request->user()))
            ->with(['employee.branch', 'employee.department', 'employee.designation'])
            ->firstOrFail();
        abort_if($letter->status !== 'issued', 404);
        if ($letter->contains_salary) {
            abort_unless(
                $request->user()->can('employees.salary.view') && $request->user()->can('employees.salary.print'),
                403
            );
        }
        $this->audit($request, 'letter.downloaded', $letter, ['employee_id' => $letter->employee_id]);

        return view('letters.print', ['letter' => $letter]);
    }

    public function downloadPdf(Request $request, EmployeeLetter $letter): Response
    {
        abort_unless($request->user()->can('letters.download'), 403);
        $letter = EmployeeLetter::query()
            ->whereKey($letter->id)
            ->whereHas('employee', fn ($query) => $query->visibleTo($request->user()))
            ->with(['employee.branch', 'employee.department', 'employee.designation'])
            ->firstOrFail();
        abort_if($letter->status !== 'issued', 404);
        if ($letter->contains_salary) {
            abort_unless(
                $request->user()->can('employees.salary.view') && $request->user()->can('employees.salary.print'),
                403
            );
        }
        $this->audit($request, 'letter.pdf_downloaded', $letter, ['employee_id' => $letter->employee_id]);

        return Pdf::loadView('letters.print', ['letter' => $letter])
            ->setPaper('a4')
            ->setOptions(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false])
            ->download($letter->document_number.'.pdf');
    }

    public function revoke(Request $request, EmployeeLetter $letter): RedirectResponse
    {
        abort_unless($request->user()->can('letters.revoke'), 403);
        $letter = EmployeeLetter::query()
            ->whereKey($letter->id)
            ->whereHas('employee', fn ($query) => $query->visibleTo($request->user()))
            ->firstOrFail();
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($request, $letter, $data): void {
            $locked = EmployeeLetter::query()->whereKey($letter->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'issued') {
                throw ValidationException::withMessages(['status' => 'Only active letters can be revoked.']);
            }
            $locked->update([
                'status' => 'revoked',
                'revoked_by' => $request->user()->id,
                'revoked_at' => now(),
                'revocation_reason' => trim($data['reason']),
            ]);
            $this->audit($request, 'letter.revoked', $locked, ['employee_id' => $locked->employee_id]);
        });

        return back()->with('status', 'Letter revoked. Its encrypted snapshot and audit history are retained.');
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $content): array
    {
        preg_match_all('/\{\{([a-z_]+)\}\}/', $content, $matches);

        return array_values(array_unique($matches[1]));
    }

    /**
     * @return list<string>
     */
    private function unknownPlaceholders(string $content): array
    {
        return array_values(array_diff($this->placeholders($content), self::PLACEHOLDERS));
    }

    /**
     * @return array<int>
     */
    private function visibleBranchIds(User $user): array
    {
        if ($user->hasAnyRole(['super-admin', 'hr-admin'])) {
            return Branch::query()->pluck('id')->all();
        }

        return $user->branches()->pluck('branches.id')->all();
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function audit(Request $request, string $event, object $subject, array $properties = []): void
    {
        AuditLog::query()->create([
            'actor_id' => $request->user()->id,
            'event' => $event,
            'subject_type' => $subject::class,
            'subject_id' => $subject->id,
            'properties' => $properties,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
