<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeLetter;
use App\Models\HrLetterTemplate;
use App\Support\LetterPlaceholders;
use App\Support\Toast;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HrLetterController extends Controller
{
    public const STATUSES = ['issued', 'revoked'];

    private const SORTS = ['newest', 'oldest', 'employee', 'number'];

    /*
     * Issued letters register.
     */

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('letters.view'), 403);
        $user = $request->user();
        $filters = $this->letterFilters($request);

        $base = $this->visibleLetters($request);
        $monthStart = now()->startOfMonth()->toDateString();
        $counts = (clone $base)->toBase()
            ->selectRaw('count(*) as total')
            ->selectRaw("sum(case when status = 'issued' then 1 else 0 end) as active")
            ->selectRaw("sum(case when status = 'revoked' then 1 else 0 end) as revoked")
            ->selectRaw('sum(case when issued_on >= ? then 1 else 0 end) as this_month', [$monthStart])
            ->first();

        $letters = $this->filteredLetters($request, $filters)
            ->with(['employee:id,employee_code,full_name,branch_id', 'employee.branch:id,name', 'template:id,name,version,letter_type', 'issuer:id,name', 'revoker:id,name'])
            ->paginate(20)
            ->withQueryString();

        $canIssue = $user->can('letters.issue');
        $templates = $this->latestTemplates();

        return view('letters.index', [
            'letters' => $letters,
            'filters' => $filters,
            'counts' => [
                'total' => (int) ($counts->total ?? 0),
                'active' => (int) ($counts->active ?? 0),
                'revoked' => (int) ($counts->revoked ?? 0),
                'this_month' => (int) ($counts->this_month ?? 0),
            ],
            'templateNames' => $templates->pluck('name')->sort()->values(),
            'canIssue' => $canIssue,
            'issueTemplates' => $canIssue ? $templates->where('is_active', true)->values() : collect(),
            'employees' => $canIssue
                ? Employee::query()->visibleTo($user)->whereNull('archived_at')
                    ->with(['branch:id,name', 'designation:id,name'])
                    ->orderBy('full_name')
                    ->get(['id', 'employee_code', 'full_name', 'branch_id', 'designation_id'])
                : collect(),
            'nextNumbers' => $canIssue ? $this->nextDocumentNumbers() : [],
            'canSeeSalary' => $user->can('employees.salary.view') && $user->can('employees.salary.print'),
        ]);
    }

    public function printRegister(Request $request): View
    {
        abort_unless($request->user()->can('letters.view') && $request->user()->can('letters.download'), 403);
        $filters = $this->letterFilters($request);
        $letterIds = array_values(array_unique(array_map('intval', $request->validate([
            'letter_ids' => ['nullable', 'array', 'max:200'],
            'letter_ids.*' => ['integer'],
        ])['letter_ids'] ?? [])));

        $query = $this->filteredLetters($request, $filters)
            ->when($letterIds !== [], fn (Builder $q) => $q->whereIn('id', $letterIds))
            ->with(['employee:id,employee_code,full_name,branch_id', 'employee.branch:id,name', 'template:id,name,version,letter_type', 'issuer:id,name']);

        $totalMatching = (clone $query)->count();
        $letters = $query->limit(300)->get();

        return view('letters.print-register', [
            'letters' => $letters,
            'truncated' => $totalMatching > 300,
            'totalMatching' => $totalMatching,
            'appliedFilters' => array_filter([
                'Type' => ! empty($filters['type']) ? HrLetterTemplate::typeLabel($filters['type']) : null,
                'Template' => $filters['template'] ?: null,
                'Status' => $filters['status'] ? ucfirst($filters['status']) : null,
                'Search' => $filters['search'] ?: null,
                'Selected' => $letterIds !== [] ? count($letterIds).' letter(s)' : null,
            ]),
            'backUrl' => route('letters.index', $request->except(['page', 'letter_ids'])),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        abort_unless($request->user()->can('letters.view'), 403);
        $filters = $this->letterFilters($request);
        $query = $this->filteredLetters($request, $filters)
            ->with(['employee:id,employee_code,full_name,branch_id', 'employee.branch:id,name', 'template:id,letter_type', 'issuer:id,name']);

        $this->audit($request, 'letter.register_exported', $request->user(), ['filters' => array_filter($filters)]);

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Document number', 'Letter', 'Type', 'Template version', 'Employee code', 'Employee', 'Branch', 'Issued on', 'Issued by', 'Status', 'Revoked on']);
            $query->chunk(500, function ($letters) use ($out): void {
                foreach ($letters as $letter) {
                    fputcsv($out, array_map(fn (mixed $value): string => $this->csvSafe($value), [
                        $letter->document_number,
                        $letter->title,
                        HrLetterTemplate::typeLabel($letter->template?->letter_type),
                        $letter->template_version ? 'v'.$letter->template_version : '',
                        $letter->employee?->employee_code,
                        $letter->employee?->full_name,
                        $letter->employee?->branch?->name,
                        $letter->issued_on?->format('Y-m-d'),
                        $letter->issuer?->name,
                        $letter->status,
                        $letter->revoked_at?->format('Y-m-d'),
                    ]));
                }
            });
            fclose($out);
        }, 'hr-letters-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /*
     * Templates.
     */

    public function templates(Request $request): View
    {
        abort_unless($request->user()->can('letters.view'), 403);
        $search = trim((string) $request->query('search', ''));
        $type = in_array($request->query('type'), array_keys(HrLetterTemplate::TYPES), true) ? $request->query('type') : null;
        $state = in_array($request->query('state'), ['active', 'archived'], true) ? $request->query('state') : null;

        $all = HrLetterTemplate::query()
            ->withCount('issuedLetters')
            ->with('creator:id,name')
            ->orderBy('name')
            ->orderByDesc('version')
            ->get();

        $families = $all->groupBy('name')->map(function (Collection $versions): array {
            $latest = $versions->first();

            return [
                'latest' => $latest,
                'versions' => $versions,
                'issued' => $versions->sum('issued_letters_count'),
                'active' => (bool) $latest->is_active,
            ];
        })->values();

        $filtered = $families
            ->when($search !== '', fn ($c) => $c->filter(fn (array $f): bool => str_contains(mb_strtolower($f['latest']->name), mb_strtolower($search))))
            ->when($type, fn ($c) => $c->filter(fn (array $f): bool => $f['latest']->letter_type === $type))
            ->when($state, fn ($c) => $c->filter(fn (array $f): bool => $f['active'] === ($state === 'active')))
            ->values();

        return view('letters.templates', [
            'families' => $filtered,
            'totalFamilies' => $families->count(),
            'filters' => ['search' => $search, 'type' => $type, 'state' => $state],
            'placeholders' => LetterPlaceholders::all(),
            'editing' => $request->integer('edit') ? $all->firstWhere('id', $request->integer('edit')) : null,
        ]);
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('letters.create'), 403);
        $data = $request->validateWithBag('template', [
            'name' => ['required', 'string', 'max:255'],
            'letter_type' => ['required', Rule::in(array_keys(HrLetterTemplate::TYPES))],
            'body' => ['required', 'string', 'max:30000'],
            'signatory_name' => ['nullable', 'string', 'max:255'],
            'signatory_title' => ['nullable', 'string', 'max:255'],
        ]);
        $unknown = LetterPlaceholders::unknown($data['body']);
        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'body' => 'Unsupported placeholders: '.implode(', ', array_map(fn (string $key): string => '{{'.$key.'}}', $unknown)),
            ])->errorBag('template');
        }

        $template = DB::transaction(function () use ($request, $data): HrLetterTemplate {
            $name = trim($data['name']);
            $version = ((int) HrLetterTemplate::query()
                ->where('name', $name)
                ->lockForUpdate()
                ->max('version')) + 1;
            // Only the newest version of a template can be issued.
            HrLetterTemplate::query()->where('name', $name)->update(['is_active' => false]);
            $template = HrLetterTemplate::query()->create([
                ...$data,
                'name' => $name,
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

        $title = $template->version === 1 ? 'Template created' : 'Version '.$template->version.' saved';
        $body = $template->version === 1
            ? '“'.$template->name.'” is ready to issue.'
            : 'New letters use version '.$template->version.'. Letters already issued keep their wording.';
        $action = $request->user()->can('letters.issue')
            ? ['label' => 'Issue a letter with it', 'url' => route('letters.index', ['issue' => 1, 'template' => $template->id])]
            : null;

        return redirect()->route('letters.templates')->with('toast', Toast::success($title, $body, $action));
    }

    public function updateTemplateStatus(Request $request, HrLetterTemplate $template): RedirectResponse
    {
        abort_unless($request->user()->can('letters.create'), 403);
        $data = $request->validate(['active' => ['required', 'boolean']]);
        $active = (bool) $data['active'];

        DB::transaction(function () use ($request, $template, $active): void {
            $versions = HrLetterTemplate::query()->where('name', $template->name)->lockForUpdate()->orderByDesc('version')->get();
            HrLetterTemplate::query()->where('name', $template->name)->update(['is_active' => false]);
            if ($active) {
                $versions->first()->update(['is_active' => true]);
            }
            $this->audit($request, $active ? 'letter.template_restored' : 'letter.template_archived', $versions->first(), [
                'template_name' => $template->name,
            ]);
        });

        return back()->with('toast', $active
            ? Toast::success('Template restored', '“'.$template->name.'” can be issued again.')
            : Toast::info('Template archived', '“'.$template->name.'” is hidden from the issue form. Issued letters are not affected.'));
    }

    public function destroyTemplate(Request $request, HrLetterTemplate $template): RedirectResponse
    {
        abort_unless($request->user()->can('letters.create'), 403);
        $name = $template->name;

        DB::transaction(function () use ($request, $template, $name): void {
            $versionsCount = HrLetterTemplate::query()->where('name', $name)->count();
            $this->audit($request, 'letter.template_deleted', $template, [
                'template_name' => $name,
                'versions_deleted' => $versionsCount,
            ]);
            HrLetterTemplate::query()->where('name', $name)->delete();
        });

        return back()->with('toast', Toast::info('Template deleted', '“'.$name.'” was removed. Previously issued letters remain intact.'));
    }

    /*
     * Issuing.
     */

    public function preview(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('letters.issue'), 403);
        $data = $request->validate([
            'employee_id' => ['required', 'integer'],
            'template_id' => ['required', 'integer'],
            'issued_on' => ['required', 'date_format:Y-m-d'],
            'document_number' => ['nullable', 'string', 'max:100'],
        ]);
        $employee = $this->issuableEmployee($request, (int) $data['employee_id']);
        $template = HrLetterTemplate::query()->where('is_active', true)->findOrFail($data['template_id']);
        $number = trim((string) ($data['document_number'] ?? '')) ?: $this->nextDocumentNumber($template->letter_type);

        $rendered = $this->render($request, $employee, $template, $data['issued_on'], $number, 'employee.salary_viewed_for_letter_preview');

        $previous = EmployeeLetter::query()
            ->where('employee_id', $employee->id)
            ->where('template_name', $template->name)
            ->where('status', 'issued')
            ->orderByDesc('issued_on')
            ->limit(3)
            ->get(['document_number', 'issued_on']);

        return response()->json([
            'title' => $template->name,
            'body' => $rendered['body'],
            'document_number' => $number,
            'issued_on' => CarbonImmutable::parse($data['issued_on'])->format('j F Y'),
            'employee' => $employee->full_name.' · '.$employee->employee_code,
            'signatory_name' => $template->signatory_name,
            'signatory_title' => $template->signatory_title,
            'contains_salary' => $rendered['contains_salary'],
            'previous' => $previous->map(fn (EmployeeLetter $letter): string => $letter->document_number.' on '.$letter->issued_on->format('j M Y'))->all(),
        ]);
    }

    public function issue(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('letters.issue'), 403);
        $data = $request->validateWithBag('issue', [
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'template_id' => ['required', 'integer', 'exists:hr_letter_templates,id'],
            'document_number' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:employee_letters,document_number'],
            'issued_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now()->addYear()->toDateString()],
        ], [
            'document_number.regex' => 'Use only letters, numbers, dots, dashes and underscores.',
            'document_number.unique' => 'This document number is already used. Leave it blank to number the letter automatically.',
            'employee_id.required' => 'Choose the employee this letter is for.',
            'template_id.required' => 'Choose a template.',
        ]);
        $employee = $this->issuableEmployee($request, (int) $data['employee_id']);
        $template = HrLetterTemplate::query()->where('is_active', true)->find($data['template_id']);
        if (! $template) {
            throw ValidationException::withMessages(['template_id' => 'This template was archived or replaced by a newer version.'])->errorBag('issue');
        }

        $manualNumber = trim((string) ($data['document_number'] ?? ''));
        $letter = null;
        for ($attempt = 0; $attempt < 3 && ! $letter; $attempt++) {
            $number = $manualNumber !== '' ? $manualNumber : $this->nextDocumentNumber($template->letter_type);
            try {
                $letter = DB::transaction(function () use ($request, $employee, $template, $data, $number): EmployeeLetter {
                    $rendered = $this->render($request, $employee, $template, $data['issued_on'], $number, 'employee.salary_viewed_for_letter');
                    $letter = EmployeeLetter::query()->create([
                        'employee_id' => $employee->id,
                        'template_id' => $template->id,
                        'template_name' => $template->name,
                        'template_version' => $template->version,
                        'document_number' => $number,
                        'title' => $template->name,
                        'rendered_body' => $rendered['body'],
                        'contains_salary' => $rendered['contains_salary'],
                        'issued_on' => $data['issued_on'],
                        'status' => 'issued',
                        'issued_by' => $request->user()->id,
                    ]);
                    $this->audit($request, 'letter.issued', $letter, [
                        'employee_id' => $employee->id,
                        'template_id' => $template->id,
                        'template_version' => $template->version,
                    ]);

                    return $letter;
                });
            } catch (UniqueConstraintViolationException $exception) {
                if ($manualNumber !== '') {
                    throw ValidationException::withMessages(['document_number' => 'This document number is already used.'])->errorBag('issue');
                }
            }
        }
        abort_unless($letter, 409, 'Could not allocate a document number. Please try again.');

        return redirect()->route('letters.print', $letter)
            ->with('letter_issued', true);
    }

    /*
     * Viewing, downloading and revoking.
     */

    public function print(Request $request, EmployeeLetter $letter): View
    {
        $letter = $this->downloadableLetter($request, $letter);
        $this->audit($request, 'letter.downloaded', $letter, ['employee_id' => $letter->employee_id]);

        return view('letters.print', ['letter' => $letter, 'forPdf' => false]);
    }

    public function downloadPdf(Request $request, EmployeeLetter $letter): Response
    {
        $letter = $this->downloadableLetter($request, $letter);
        $this->audit($request, 'letter.pdf_downloaded', $letter, ['employee_id' => $letter->employee_id]);

        return Pdf::loadView('letters.print', ['letter' => $letter, 'forPdf' => true])
            ->setPaper('a4')
            ->setOptions(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false])
            ->download($letter->document_number.'.pdf');
    }

    public function revoke(Request $request, EmployeeLetter $letter): RedirectResponse
    {
        abort_unless($request->user()->can('letters.revoke'), 403);
        $letter = $this->visibleLetters($request)->whereKey($letter->id)->firstOrFail();
        $data = $request->validateWithBag('revoke', [
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
        ], ['reason.required' => 'Give a reason so the record explains why this letter was withdrawn.']);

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

        $back = url()->previous();
        $target = str_contains($back, '/print') ? route('letters.index') : $back;

        return redirect()->to($target)->with('toast', Toast::info(
            'Letter '.$letter->document_number.' revoked',
            'It can no longer be printed or downloaded. Its snapshot and audit history are kept.',
        ));
    }

    /*
     * Helpers.
     */

    /**
     * @return array{search: string, status: ?string, type: ?string, template: ?string, sort: string}
     */
    private function letterFilters(Request $request): array
    {
        $status = $request->query('status');
        $type = $request->query('type');
        $sort = $request->query('sort');

        return [
            'search' => mb_substr(trim((string) $request->query('search', '')), 0, 100),
            'status' => in_array($status, self::STATUSES, true) ? $status : null,
            'type' => in_array($type, array_keys(HrLetterTemplate::TYPES), true) ? $type : null,
            'template' => is_string($request->query('template_name')) && $request->query('template_name') !== '' ? $request->query('template_name') : null,
            'sort' => in_array($sort, self::SORTS, true) ? $sort : 'newest',
        ];
    }

    private function visibleLetters(Request $request): Builder
    {
        return EmployeeLetter::query()
            ->whereHas('employee', fn (Builder $query) => $query->visibleTo($request->user()));
    }

    /**
     * @param  array{search: string, status: ?string, type: ?string, template: ?string, sort: string}  $filters
     */
    private function filteredLetters(Request $request, array $filters): Builder
    {
        $query = $this->visibleLetters($request)
            ->when($filters['status'], fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($filters['type'], fn (Builder $q, string $type) => $q->whereHas('template', fn (Builder $t) => $t->where('letter_type', $type)))
            ->when($filters['template'], fn (Builder $q, string $name) => $q->where('template_name', $name))
            ->when($filters['search'] !== '', function (Builder $q) use ($filters): void {
                $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $filters['search']).'%';
                $q->where(fn (Builder $inner) => $inner
                    ->where('document_number', 'like', $term)
                    ->orWhere('title', 'like', $term)
                    ->orWhereHas('employee', fn (Builder $e) => $e->where('full_name', 'like', $term)->orWhere('employee_code', 'like', $term)));
            });

        return match ($filters['sort']) {
            'oldest' => $query->orderBy('issued_on')->orderBy('id'),
            'employee' => $query->orderBy(Employee::select('full_name')->whereColumn('employees.id', 'employee_letters.employee_id'))->orderByDesc('issued_on'),
            'number' => $query->orderBy('document_number'),
            default => $query->orderByDesc('issued_on')->orderByDesc('id'),
        };
    }

    /** The newest version of every template name. */
    private function latestTemplates(): Collection
    {
        return HrLetterTemplate::query()
            ->orderBy('name')
            ->orderByDesc('version')
            ->get(['id', 'name', 'letter_type', 'version', 'is_active', 'body', 'signatory_name', 'signatory_title'])
            ->unique('name')
            ->values();
    }

    private function issuableEmployee(Request $request, int $id): Employee
    {
        return Employee::query()->visibleTo($request->user())
            ->whereNull('archived_at')
            ->with(['branch', 'department', 'designation'])
            ->findOrFail($id);
    }

    private function downloadableLetter(Request $request, EmployeeLetter $letter): EmployeeLetter
    {
        abort_unless($request->user()->can('letters.download'), 403);
        $letter = $this->visibleLetters($request)
            ->whereKey($letter->id)
            ->with(['employee.branch', 'employee.department', 'employee.designation', 'issuer:id,name', 'template:id,signatory_name,signatory_title,letter_type'])
            ->firstOrFail();
        abort_if($letter->status !== 'issued', 404);
        if ($letter->contains_salary) {
            abort_unless(
                $request->user()->can('employees.salary.view') && $request->user()->can('employees.salary.print'),
                403
            );
        }

        return $letter;
    }

    /**
     * Fill a template for one employee.
     *
     * @return array{body: string, contains_salary: bool}
     */
    private function render(Request $request, Employee $employee, HrLetterTemplate $template, string $issuedOn, string $number, string $salaryAuditEvent): array
    {
        $body = $template->body;
        if (LetterPlaceholders::unknown($body) !== []) {
            throw ValidationException::withMessages(['template_id' => 'The template contains unsupported placeholders.'])->errorBag('issue');
        }

        $containsSalary = LetterPlaceholders::needsSalary($body);
        $salary = null;
        if ($containsSalary) {
            abort_unless(
                $request->user()->can('employees.salary.view') && $request->user()->can('employees.salary.print'),
                403,
                'This template shows salary. You need salary view and print permissions to use it.'
            );
            $salary = $employee->compensationRecords()
                ->whereDate('effective_from', '<=', $issuedOn)
                ->where(fn ($query) => $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $issuedOn))
                ->orderByDesc('effective_from')
                ->first();
            if (! $salary) {
                throw ValidationException::withMessages(['template_id' => $employee->full_name.' has no salary record effective on the issue date.'])->errorBag('issue');
            }
            $this->audit($request, $salaryAuditEvent, $employee, ['compensation_record_id' => $salary->id]);
        }

        $issued = CarbonImmutable::parse($issuedOn);
        $values = [
            'employee_name' => $employee->full_name,
            'employee_code' => $employee->employee_code,
            'designation' => $employee->designation?->name ?? '',
            'department' => $employee->department?->name ?? '',
            'branch' => $employee->branch?->name ?? '',
            'employment_type' => (string) $employee->employment_type,
            'joining_date' => $employee->joining_date?->format('j F Y') ?? '',
            'service_length' => $employee->joining_date ? $this->serviceLength(CarbonImmutable::parse($employee->joining_date), $issued) : '',
            'issue_date' => $issued->format('j F Y'),
            'document_number' => $number,
            'organization_name' => (string) config('app.name'),
            'salary' => $salary ? number_format((float) $salary->basic_salary, 2) : '',
            'currency_code' => $salary?->currency_code ?? '',
            'signatory_name' => $template->signatory_name ?? '',
            'signatory_title' => $template->signatory_title ?? '',
        ];

        return ['body' => LetterPlaceholders::fill($body, $values), 'contains_salary' => $containsSalary];
    }

    private function serviceLength(CarbonImmutable $from, CarbonImmutable $to): string
    {
        if ($to->lessThan($from)) {
            return 'not yet started';
        }
        $diff = $from->diff($to);
        $parts = [];
        if ($diff->y > 0) {
            $parts[] = $diff->y.' '.($diff->y === 1 ? 'year' : 'years');
        }
        if ($diff->m > 0) {
            $parts[] = $diff->m.' '.($diff->m === 1 ? 'month' : 'months');
        }

        return $parts === [] ? 'less than a month' : implode(' and ', $parts);
    }

    /** @return array<string, string> Next free number for each letter type. */
    private function nextDocumentNumbers(): array
    {
        return collect(array_keys(HrLetterTemplate::TYPES))
            ->mapWithKeys(fn (string $type): array => [$type => $this->nextDocumentNumber($type)])
            ->all();
    }

    private function nextDocumentNumber(?string $type): string
    {
        $prefix = HrLetterTemplate::typePrefix($type).'-'.now()->year.'-';
        $highest = EmployeeLetter::query()
            ->where('document_number', 'like', $prefix.'%')
            ->pluck('document_number')
            ->map(fn (string $number): int => (int) (preg_match('/^'.preg_quote($prefix, '/').'(\d+)$/', $number, $m) ? $m[1] : 0))
            ->max() ?? 0;

        return $prefix.str_pad((string) ($highest + 1), 4, '0', STR_PAD_LEFT);
    }

    private function csvSafe(mixed $value): string
    {
        $value = (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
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
