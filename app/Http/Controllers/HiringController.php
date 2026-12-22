<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Candidate;
use App\Models\CandidateDocument;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeEmploymentEvent;
use App\Models\HiringBudget;
use App\Models\HiringBudgetExpense;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HiringController extends Controller
{
    private const PRIVATE_DISK = 'employee_private';

    public function print(Request $request): View
    {
        $user = $request->user();
        $canViewCandidates = $user->can('hiring.view');
        $canViewBudgets = $user->can('hiring-budget.view');
        abort_unless($canViewCandidates || $canViewBudgets, 403);
        $branchIds = $user->visibleBranchIds();
        $filters = $this->candidateFilters($request);

        $candidates = $canViewCandidates
            ? $this->filteredCandidates($request, $branchIds, $filters)->limit(400)->get()
            : collect();
        $budgets = $canViewBudgets
            ? HiringBudget::query()->whereIn('branch_id', $branchIds)->with(['branch:id,name', 'department:id,name', 'designation:id,name'])->orderByDesc('id')->limit(200)->get()
            : collect();

        return view('hiring.print', [
            'candidates' => $candidates,
            'budgets' => $budgets,
            'appliedFilters' => array_filter([
                'Branch' => ! empty($filters['branch_id']) ? Branch::find($filters['branch_id'])?->name : null,
                'Stage' => ! empty($filters['status']) ? ucfirst($filters['status']) : null,
                'Search' => ! empty($filters['search']) ? $filters['search'] : null,
            ]),
            'backUrl' => route('hiring.index', $request->except('page')),
        ]);
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $canViewCandidates = $user->can('hiring.view');
        $canViewBudgets = $user->can('hiring-budget.view');
        abort_unless($canViewCandidates || $canViewBudgets, 403);

        $branchIds = $user->visibleBranchIds();
        $requestedTab = (string) $request->query('tab', '');
        $tab = match (true) {
            $canViewCandidates && $canViewBudgets && in_array($requestedTab, ['all', 'candidates', 'budgets'], true) => $requestedTab,
            $canViewCandidates && $canViewBudgets => 'all',
            $canViewCandidates => 'candidates',
            default => 'budgets',
        };

        $filters = $this->candidateFilters($request);
        $candidates = null;
        $candidateStats = ['total' => 0, 'active' => 0, 'interview_offer' => 0, 'hired' => 0];

        if ($canViewCandidates) {
            $rawCounts = Candidate::query()
                ->whereIn('branch_id', $branchIds)
                ->selectRaw('status, count(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status');

            $candidateStats = [
                'total' => (int) $rawCounts->sum(),
                'active' => (int) collect(Candidate::ACTIVE_STAGES)->sum(fn (string $stage): int => (int) ($rawCounts[$stage] ?? 0)),
                'interview_offer' => (int) (($rawCounts['interview'] ?? 0) + ($rawCounts['offer'] ?? 0)),
                'hired' => (int) ($rawCounts['hired'] ?? 0),
            ];

            $candidates = $this->filteredCandidates($request, $branchIds, $filters)
                ->with([
                    'branch:id,name',
                    'department:id,name',
                    'designation:id,name',
                    'interviews',
                    'documents' => fn ($query) => $query->whereNull('archived_at'),
                    'convertedEmployee:id,employee_code,full_name',
                ])
                ->paginate(15, ['*'], 'candidates')
                ->withQueryString();
        }

        $budgetFilters = [
            'budget_status' => in_array($request->query('budget_status'), ['pending', 'approved', 'rejected'], true) ? (string) $request->query('budget_status') : '',
            'budget_branch_id' => $request->filled('budget_branch_id') ? (int) $request->query('budget_branch_id') : null,
        ];
        $budgets = null;
        $budgetStats = ['total' => 0, 'pending' => 0, 'approved' => 0];

        if ($canViewBudgets) {
            $rawBudgetCounts = HiringBudget::query()
                ->whereIn('branch_id', $branchIds)
                ->selectRaw('status, count(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status');

            $budgetStats = [
                'total' => (int) $rawBudgetCounts->sum(),
                'pending' => (int) ($rawBudgetCounts['pending'] ?? 0),
                'approved' => (int) ($rawBudgetCounts['approved'] ?? 0),
            ];

            $budgets = HiringBudget::query()
                ->whereIn('branch_id', $branchIds)
                ->when($budgetFilters['budget_status'] !== '', fn (Builder $q) => $q->where('status', $budgetFilters['budget_status']))
                ->when($budgetFilters['budget_branch_id'], fn (Builder $q, int $branchId) => $q->where('branch_id', $branchId))
                ->with(['branch:id,name', 'department:id,name', 'designation:id,name', 'expenses'])
                ->orderByDesc('period_starts_on')
                ->orderByDesc('id')
                ->paginate(15, ['*'], 'budgets')
                ->withQueryString();
        }

        $openCandidate = null;
        $openCandidateId = (int) (session('open_candidate_id') ?: $request->integer('candidate'));
        if ($canViewCandidates && $openCandidateId > 0) {
            $openCandidate = Candidate::query()
                ->whereIn('branch_id', $branchIds)
                ->with([
                    'branch:id,name',
                    'department:id,name',
                    'designation:id,name',
                    'interviews.interviewer:id,name',
                    'documents' => fn ($query) => $query->whereNull('archived_at'),
                    'convertedEmployee:id,employee_code,full_name',
                ])
                ->find($openCandidateId);
        }

        return view('hiring.index', [
            'tab' => $tab,
            'canViewCandidates' => $canViewCandidates,
            'canViewBudgets' => $canViewBudgets,
            'branches' => Branch::query()->whereIn('id', $branchIds)->orderBy('name')->get(),
            'departments' => Department::query()->whereIn('branch_id', $branchIds)->where('is_active', true)->with('branch:id,name')->orderBy('name')->get(),
            'designations' => Designation::query()->where('is_active', true)->orderBy('name')->get(),
            'candidates' => $candidates,
            'candidateStats' => $candidateStats,
            'filters' => $filters,
            'budgets' => $budgets,
            'budgetStats' => $budgetStats,
            'budgetFilters' => $budgetFilters,
            'openCandidate' => $openCandidate,
            'canViewSensitive' => $user->can('hiring.sensitive.view'),
            'canViewDocuments' => $user->can('hiring.documents.view'),
        ]);
    }

    public function showCandidate(Request $request, Candidate $candidate): View
    {
        $user = $request->user();
        abort_unless($user->can('hiring.view'), 403);
        $candidate = $this->visibleCandidate($user, $candidate->id);
        $candidate->load([
            'branch:id,name',
            'department:id,name',
            'designation:id,name',
            'interviews.interviewer:id,name',
            'documents' => fn ($query) => $query->whereNull('archived_at'),
            'convertedEmployee:id,employee_code,full_name',
        ]);
        $this->audit($request, 'hiring.candidate_viewed', $candidate, ['branch_id' => $candidate->branch_id]);

        $branchIds = $user->visibleBranchIds();

        return view('hiring.partials.candidate-drawer-body', [
            'candidate' => $candidate,
            'branches' => Branch::query()->whereIn('id', $branchIds)->orderBy('name')->get(),
            'departments' => Department::query()->whereIn('branch_id', $branchIds)->where('is_active', true)->with('branch:id,name')->orderBy('name')->get(),
            'designations' => Designation::query()->where('is_active', true)->orderBy('name')->get(),
            'canViewSensitive' => $user->can('hiring.sensitive.view'),
            'canViewDocuments' => $user->can('hiring.documents.view'),
        ]);
    }

    public function storeCandidate(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('hiring.manage'), 403);
        $data = $request->validateWithBag('candidate', [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('branch_id', $request->input('branch_id'))->where('is_active', true)],
            'designation_id' => ['required', 'integer', Rule::exists('designations', 'id')->where('is_active', true)],
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'applied_on' => ['required', 'date_format:Y-m-d'],
            'source' => ['nullable', 'string', 'max:100'],
            'experience_years' => ['nullable', 'numeric', 'min:0', 'max:99.99', 'decimal:0,2'],
            'expected_salary' => ['nullable', 'numeric', 'gt:0', 'max:999999999999.99', 'decimal:0,2'],
            'currency_code' => ['nullable', 'required_with:expected_salary', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        if (! $request->user()->can('hiring.sensitive.view')
            && collect(['email', 'phone', 'expected_salary', 'currency_code', 'notes'])
                ->contains(fn (string $field): bool => $request->filled($field))) {
            abort(403);
        }
        $this->authorizeBranch($request->user(), (int) $data['branch_id']);
        if ($data['department_id'] && Department::query()->whereKey($data['department_id'])->value('branch_id') !== (int) $data['branch_id']) {
            throw ValidationException::withMessages(['department_id' => 'The department must belong to the selected branch.'])->errorBag('candidate');
        }

        $candidate = Candidate::query()->create([
            ...$data,
            'email' => isset($data['email']) ? Str::lower(trim($data['email'])) : null,
            'currency_code' => isset($data['currency_code']) ? Str::upper($data['currency_code']) : null,
            'status' => 'applied',
            'created_by' => $request->user()->id,
        ]);
        $this->audit($request, 'hiring.candidate_created', $candidate, ['branch_id' => $candidate->branch_id]);

        return back()->with('toast', Toast::success('Candidate added', $candidate->full_name.' added to the pipeline.'));
    }

    public function updateCandidate(Request $request, Candidate $candidate): RedirectResponse
    {
        abort_unless($request->user()->can('hiring.manage'), 403);
        $candidate = $this->visibleCandidate($request->user(), $candidate->id);
        abort_if($candidate->converted_employee_id, 404);

        $data = $request->validateWithBag('candidateEdit', [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('branch_id', $request->input('branch_id'))->where('is_active', true)],
            'designation_id' => ['required', 'integer', Rule::exists('designations', 'id')->where('is_active', true)],
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'applied_on' => ['required', 'date_format:Y-m-d'],
            'source' => ['nullable', 'string', 'max:100'],
            'experience_years' => ['nullable', 'numeric', 'min:0', 'max:99.99', 'decimal:0,2'],
            'expected_salary' => ['nullable', 'numeric', 'gt:0', 'max:999999999999.99', 'decimal:0,2'],
            'currency_code' => ['nullable', 'required_with:expected_salary', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        if (! $request->user()->can('hiring.sensitive.view')
            && collect(['email', 'phone', 'expected_salary', 'currency_code', 'notes'])
                ->contains(fn (string $field): bool => $request->filled($field))) {
            abort(403);
        }
        $this->authorizeBranch($request->user(), (int) $data['branch_id']);
        if ($data['department_id'] && Department::query()->whereKey($data['department_id'])->value('branch_id') !== (int) $data['branch_id']) {
            throw ValidationException::withMessages(['department_id' => 'The department must belong to the selected branch.'])->errorBag('candidateEdit');
        }

        $payload = [
            'branch_id' => $data['branch_id'],
            'department_id' => $data['department_id'],
            'designation_id' => $data['designation_id'],
            'full_name' => $data['full_name'],
            'applied_on' => $data['applied_on'],
            'source' => $data['source'] ?? null,
            'experience_years' => $data['experience_years'] ?? null,
        ];
        if ($request->user()->can('hiring.sensitive.view')) {
            $payload['email'] = isset($data['email']) ? Str::lower(trim($data['email'])) : null;
            $payload['phone'] = $data['phone'] ?? null;
            $payload['expected_salary'] = $data['expected_salary'] ?? null;
            $payload['currency_code'] = isset($data['currency_code']) ? Str::upper($data['currency_code']) : null;
            $payload['notes'] = $data['notes'] ?? null;
        }

        $candidate->update($payload);
        $this->audit($request, 'hiring.candidate_updated', $candidate, ['branch_id' => $candidate->branch_id]);

        return back()
            ->with('open_candidate_id', $candidate->id)
            ->with('toast', Toast::success('Candidate updated', $candidate->full_name.' details saved.'));
    }

    public function updateCandidateStatus(Request $request, Candidate $candidate): RedirectResponse
    {
        abort_unless($request->user()->can('hiring.manage'), 403);
        $candidate = $this->visibleCandidate($request->user(), $candidate->id);
        abort_if($candidate->converted_employee_id, 404);
        $data = $request->validate([
            'status' => ['required', Rule::in(Candidate::MANUAL_STAGES)],
        ]);

        DB::transaction(function () use ($request, $candidate, $data): void {
            $locked = Candidate::query()->whereKey($candidate->id)->lockForUpdate()->firstOrFail();
            if ($locked->converted_employee_id !== null) {
                throw ValidationException::withMessages(['status' => 'A converted candidate cannot change pipeline status.']);
            }
            $previous = $locked->status;
            $locked->update(['status' => $data['status']]);
            $this->audit($request, 'hiring.candidate_status_changed', $locked, [
                'previous_status' => $previous,
                'status' => $locked->status,
            ]);
        });

        return back()
            ->with('open_candidate_id', $candidate->id)
            ->with('toast', Toast::success('Stage updated', $candidate->full_name.' moved to '.Candidate::STAGES[$data['status']].'.'));
    }

    public function bulkCandidates(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('hiring.manage'), 403);
        $data = $request->validate([
            'candidate_ids' => ['required', 'array', 'min:1', 'max:200'],
            'candidate_ids.*' => ['required', 'integer', 'distinct'],
            'status' => ['required', Rule::in(Candidate::MANUAL_STAGES)],
        ]);

        $ids = array_map('intval', $data['candidate_ids']);
        $branchIds = $request->user()->visibleBranchIds();
        $visibleCount = Candidate::query()->whereIn('branch_id', $branchIds)->whereIn('id', $ids)->count();
        abort_unless($visibleCount === count($ids), 404);

        $updatedCount = 0;
        $skipped = [];

        DB::transaction(function () use ($request, $ids, $data, &$updatedCount, &$skipped): void {
            $lockedRows = Candidate::query()
                ->whereIn('id', $ids)
                ->lockForUpdate()
                ->get();

            foreach ($lockedRows as $locked) {
                if ($locked->converted_employee_id !== null) {
                    $skipped[] = ['label' => $locked->full_name, 'text' => 'Already hired and converted to an employee'];

                    continue;
                }
                if ($locked->status === $data['status']) {
                    continue;
                }
                $previous = $locked->status;
                $locked->update(['status' => $data['status']]);
                $this->audit($request, 'hiring.candidate_status_changed', $locked, [
                    'previous_status' => $previous,
                    'status' => $locked->status,
                    'bulk' => true,
                ]);
                $updatedCount++;
            }
        });

        $stageLabel = Candidate::STAGES[$data['status']];
        if ($skipped !== []) {
            $toast = Toast::warning(
                "Updated {$updatedCount} ".Str::plural('candidate', $updatedCount)." to {$stageLabel}",
                count($skipped).' '.Str::plural('candidate', count($skipped)).' could not be updated:',
                $skipped
            );
        } else {
            $toast = Toast::success(
                "Updated {$updatedCount} ".Str::plural('candidate', $updatedCount),
                "Pipeline stage set to {$stageLabel}."
            );
        }

        return back()->with('toast', $toast);
    }

    public function exportCandidates(Request $request): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user->can('hiring.view'), 403);
        $branchIds = $user->visibleBranchIds();
        $filters = $this->candidateFilters($request);
        $canViewSensitive = $user->can('hiring.sensitive.view');

        $selectedIds = collect(
            is_array($request->query('ids'))
                ? $request->query('ids')
                : explode(',', (string) $request->query('ids', ''))
        )
            ->map(fn (string $v): int => (int) trim($v))
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        $query = $this->filteredCandidates($request, $branchIds, $filters)
            ->when($selectedIds !== [], fn (Builder $q) => $q->whereIn('id', $selectedIds))
            ->with(['branch:id,name', 'department:id,name', 'designation:id,name', 'convertedEmployee:id,employee_code'])
            ->withCount(['interviews', 'documents' => fn (Builder $q) => $q->whereNull('archived_at')]);

        $this->audit($request, 'hiring.candidates_exported', $user, [
            'filters' => array_filter($filters),
            'selected_count' => count($selectedIds),
        ]);

        return response()->streamDownload(function () use ($query, $canViewSensitive): void {
            $out = fopen('php://output', 'w');
            $headers = ['Code', 'Full name', 'Stage', 'Designation', 'Branch', 'Department', 'Applied on', 'Source', 'Experience (years)', 'Interviews', 'Documents', 'Converted employee'];
            if ($canViewSensitive) {
                array_push($headers, 'Email', 'Phone', 'Expected salary', 'Currency', 'Notes');
            }
            fputcsv($out, $headers);

            $query->chunk(500, function ($candidates) use ($out, $canViewSensitive): void {
                foreach ($candidates as $candidate) {
                    $row = [
                        'CAND-'.str_pad((string) $candidate->id, 4, '0', STR_PAD_LEFT),
                        $candidate->full_name,
                        Candidate::STAGES[$candidate->status] ?? $candidate->status,
                        $candidate->designation?->name,
                        $candidate->branch?->name,
                        $candidate->department?->name,
                        $candidate->applied_on?->format('Y-m-d'),
                        $candidate->source,
                        $candidate->experience_years,
                        $candidate->interviews_count,
                        $candidate->documents_count,
                        $candidate->convertedEmployee?->employee_code,
                    ];
                    if ($canViewSensitive) {
                        array_push(
                            $row,
                            $candidate->email,
                            $candidate->phone,
                            $candidate->expected_salary,
                            $candidate->currency_code,
                            $candidate->notes
                        );
                    }
                    fputcsv($out, array_map(fn (mixed $value): string => $this->csvSafe($value), $row));
                }
            });
            fclose($out);
        }, 'hiring-candidates-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function storeInterview(Request $request, Candidate $candidate): RedirectResponse
    {
        abort_unless($request->user()->can('hiring.manage'), 403);
        $candidate = $this->visibleCandidate($request->user(), $candidate->id);
        $data = $request->validateWithBag('interview', [
            'stage' => ['required', 'string', 'max:100'],
            'scheduled_at' => ['nullable', 'date'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'outcome' => ['nullable', Rule::in(['pending', 'pass', 'fail'])],
            'interviewer_id' => ['nullable', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        if (! $request->user()->can('hiring.sensitive.view') && $request->filled('notes')) {
            abort(403);
        }

        $interview = $candidate->interviews()->create([
            ...$data,
            'created_by' => $request->user()->id,
        ]);
        $this->audit($request, 'hiring.interview_recorded', $interview, ['candidate_id' => $candidate->id]);

        return back()
            ->with('open_candidate_id', $candidate->id)
            ->with('toast', Toast::success('Interview recorded', $interview->stage.' saved for '.$candidate->full_name.'.'));
    }

    public function uploadCandidateDocument(Request $request, Candidate $candidate): RedirectResponse
    {
        abort_unless($request->user()->can('hiring.documents.manage'), 403);
        $candidate = $this->visibleCandidate($request->user(), $candidate->id);
        abort_if($candidate->converted_employee_id, 404);
        $data = $request->validateWithBag('document', [
            'category' => ['required', 'string', 'max:64'],
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'extensions:pdf,jpg,jpeg,png,doc,docx'],
        ]);
        $file = $request->file('file');
        $extension = $file->guessExtension();
        if (! in_array($extension, ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'], true)) {
            throw ValidationException::withMessages(['file' => 'Upload a PDF, JPG, PNG, DOC or DOCX file.'])->errorBag('document');
        }
        $mimeType = $file->getMimeType();
        if (! is_string($mimeType)) {
            throw ValidationException::withMessages(['file' => 'The document type could not be verified.'])->errorBag('document');
        }
        $path = $file->storeAs('hiring/'.$candidate->id, Str::uuid().'.'.$extension, self::PRIVATE_DISK);
        if (! is_string($path)) {
            throw new \RuntimeException('The candidate document could not be stored.');
        }
        $document = $candidate->documents()->create([
            'category' => trim($data['category']),
            'original_name' => mb_substr(basename(str_replace('\\', '/', $file->getClientOriginalName())), 0, 255),
            'storage_path' => $path,
            'mime_type' => $mimeType,
            'size_bytes' => $file->getSize(),
            'uploaded_by' => $request->user()->id,
        ]);
        $this->audit($request, 'hiring.candidate_document_uploaded', $document, ['candidate_id' => $candidate->id]);

        return back()
            ->with('open_candidate_id', $candidate->id)
            ->with('toast', Toast::success('Document uploaded', $document->original_name.' stored privately.'));
    }

    public function downloadCandidateDocument(Request $request, Candidate $candidate, CandidateDocument $document): StreamedResponse
    {
        abort_unless($request->user()->can('hiring.documents.view'), 403);
        $candidate = $this->visibleCandidate($request->user(), $candidate->id);
        $document = $candidate->documents()->whereNull('archived_at')->findOrFail($document->id);
        $disk = Storage::disk(self::PRIVATE_DISK);
        abort_unless($disk->exists($document->storage_path), 404);
        $this->audit($request, 'hiring.candidate_document_downloaded', $document, ['candidate_id' => $candidate->id]);

        return $disk->download($document->storage_path, $document->original_name, [
            'Content-Type' => $document->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function convertCandidate(Request $request, Candidate $candidate): RedirectResponse
    {
        abort_unless($request->user()->can('hiring.manage') && $request->user()->can('employees.create'), 403);
        $candidate = $this->visibleCandidate($request->user(), $candidate->id);
        abort_unless($request->user()->can('hiring.sensitive.view'), 403);
        $data = $request->validateWithBag('convert', [
            'employee_code' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/', 'unique:employees,employee_code'],
            'joining_date' => ['required', 'date_format:Y-m-d'],
            'employment_type' => ['required', 'string', 'max:64'],
        ]);

        $employee = DB::transaction(function () use ($request, $candidate, $data): Employee {
            $candidate = Candidate::query()->whereKey($candidate->id)->lockForUpdate()->firstOrFail();
            if ($candidate->status !== 'offer' || $candidate->converted_employee_id !== null) {
                throw ValidationException::withMessages(['status' => 'Only an unconverted candidate with an offer can be hired.'])->errorBag('convert');
            }
            $branch = Branch::query()->whereKey($candidate->branch_id)->where('is_active', true)->firstOrFail();
            $departmentId = $candidate->department_id;
            if ($departmentId !== null) {
                Department::query()->whereKey($departmentId)->where('branch_id', $branch->id)->where('is_active', true)->firstOrFail();
            }

            $employee = Employee::query()->create([
                'employee_code' => Str::upper($data['employee_code']),
                'full_name' => $candidate->full_name,
                'email' => $candidate->email,
                'phone' => $candidate->phone,
                'joining_date' => $data['joining_date'],
                'employment_type' => $data['employment_type'],
                'status' => 'active',
                'branch_id' => $branch->id,
                'department_id' => $departmentId,
                'designation_id' => $candidate->designation_id,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
            EmployeeEmploymentEvent::query()->create([
                'employee_id' => $employee->id,
                'event_type' => 'hired',
                'effective_date' => $data['joining_date'],
                'details' => ['source' => 'recruitment', 'candidate_id' => $candidate->id],
                'created_by' => $request->user()->id,
                'created_at' => now(),
            ]);
            $candidate->update([
                'status' => 'hired',
                'converted_employee_id' => $employee->id,
            ]);
            $this->audit($request, 'hiring.candidate_converted', $candidate, ['employee_id' => $employee->id]);

            return $employee;
        });

        return redirect()->route('employees.show', $employee)
            ->with('toast', Toast::success('Candidate hired', $employee->full_name.' converted to employee '.$employee->employee_code.'.'));
    }

    public function storeBudget(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('hiring-budget.manage'), 403);
        $data = $request->validateWithBag('budget', [
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'designation_id' => ['nullable', 'integer', Rule::exists('designations', 'id')->where('is_active', true)],
            'period_starts_on' => ['required', 'date_format:Y-m-d'],
            'period_ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_starts_on'],
            'requested_amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.99', 'decimal:0,2'],
            'currency_code' => ['required', 'string', 'regex:/^[A-Za-z]{3}$/'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $this->authorizeBranch($request->user(), (int) $data['branch_id']);
        if ($data['department_id'] && Department::query()->whereKey($data['department_id'])->value('branch_id') !== (int) $data['branch_id']) {
            throw ValidationException::withMessages(['department_id' => 'The department must belong to the selected branch.'])->errorBag('budget');
        }
        if (($data['designation_id'] ?? null) && ! Designation::query()->whereKey($data['designation_id'])->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['designation_id' => 'Select an active designation.'])->errorBag('budget');
        }

        $budget = HiringBudget::query()->create([
            ...$data,
            'currency_code' => Str::upper($data['currency_code']),
            'status' => 'pending',
            'created_by' => $request->user()->id,
        ]);
        $this->audit($request, 'hiring_budget.submitted', $budget, ['branch_id' => $budget->branch_id]);

        return back()->with('toast', Toast::success('Budget submitted', 'Hiring budget submitted for approval.'));
    }

    public function decideBudget(Request $request, HiringBudget $budget): RedirectResponse
    {
        abort_unless($request->user()->can('hiring-budget.approve'), 403);
        $this->authorizeBranch($request->user(), $budget->branch_id);
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'approved_amount' => ['required_if:decision,approved', 'nullable', 'numeric', 'gt:0', 'max:999999999999.99', 'decimal:0,2'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        if ($data['decision'] === 'approved' && $this->minorUnits($data['approved_amount']) > $this->minorUnits($budget->requested_amount)) {
            throw ValidationException::withMessages(['approved_amount' => 'Approved budget cannot exceed the requested budget.']);
        }

        DB::transaction(function () use ($request, $budget, $data): void {
            $locked = HiringBudget::query()->whereKey($budget->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['decision' => 'Only pending budgets can be decided.']);
            }
            $locked->update([
                'status' => $data['decision'],
                'approved_amount' => $data['decision'] === 'approved' ? $data['approved_amount'] : null,
                'decided_by' => $request->user()->id,
                'decided_at' => now(),
                'notes' => trim(($locked->notes ?? '').(isset($data['note']) ? "\n".$data['note'] : '')),
            ]);
            $this->audit($request, 'hiring_budget.'.$data['decision'], $locked, ['branch_id' => $locked->branch_id]);
        });

        return back()->with('toast', Toast::success('Budget '.$data['decision'], 'Hiring budget decision recorded.'));
    }

    public function storeBudgetExpense(Request $request, HiringBudget $budget): RedirectResponse
    {
        abort_unless($request->user()->can('hiring-budget.manage'), 403);
        $this->authorizeBranch($request->user(), $budget->branch_id);
        if ($budget->status !== 'approved') {
            throw ValidationException::withMessages(['budget' => 'Budget entries require an approved budget.']);
        }
        $data = $request->validate([
            'entry_type' => ['required', Rule::in(['committed', 'actual'])],
            'category' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.99', 'decimal:0,2'],
            'incurred_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$budget->period_starts_on->format('Y-m-d'), 'before_or_equal:'.$budget->period_ends_on->format('Y-m-d')],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $expense = $budget->expenses()->create([
            ...$data,
            'status' => 'pending',
            'created_by' => $request->user()->id,
        ]);
        $this->audit($request, 'hiring_budget.expense_submitted', $expense, ['budget_id' => $budget->id]);

        return back()->with('toast', Toast::success('Expense entry submitted', $expense->category.' submitted for approval.'));
    }

    public function decideBudgetExpense(Request $request, HiringBudget $budget, HiringBudgetExpense $expense): RedirectResponse
    {
        abort_unless($request->user()->can('hiring-budget.approve'), 403);
        $this->authorizeBranch($request->user(), $budget->branch_id);
        abort_unless($expense->budget_id === $budget->id, 404);
        $data = $request->validate(['decision' => ['required', Rule::in(['approved', 'rejected'])]]);

        DB::transaction(function () use ($request, $budget, $expense, $data): void {
            $locked = HiringBudgetExpense::query()->whereKey($expense->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['decision' => 'Only pending budget entries can be decided.']);
            }
            $locked->update([
                'status' => $data['decision'],
                'decided_by' => $request->user()->id,
                'decided_at' => now(),
            ]);
            $this->audit($request, 'hiring_budget.expense_'.$data['decision'], $locked, ['budget_id' => $budget->id]);
        });

        return back()->with('toast', Toast::success('Expense '.$data['decision'], 'Budget entry decision recorded.'));
    }

    /**
     * @return array{search: string, status: string, branch_id: ?int, department_id: ?int, designation_id: ?int, sort: string}
     */
    private function candidateFilters(Request $request): array
    {
        $status = (string) $request->query('status', '');
        $validStatuses = array_merge(['active'], array_keys(Candidate::STAGES));
        $sort = (string) $request->query('sort', 'newest');

        return [
            'search' => mb_substr(trim((string) $request->query('search', '')), 0, 100),
            'status' => in_array($status, $validStatuses, true) ? $status : '',
            'branch_id' => $request->filled('branch_id') ? (int) $request->query('branch_id') : null,
            'department_id' => $request->filled('department_id') ? (int) $request->query('department_id') : null,
            'designation_id' => $request->filled('designation_id') ? (int) $request->query('designation_id') : null,
            'sort' => in_array($sort, ['newest', 'oldest', 'name', 'stage'], true) ? $sort : 'newest',
        ];
    }

    /**
     * @param  array<int>  $branchIds
     * @param  array{search: string, status: string, branch_id: ?int, department_id: ?int, designation_id: ?int, sort: string}  $filters
     */
    private function filteredCandidates(Request $request, array $branchIds, array $filters): Builder
    {
        $query = Candidate::query()->whereIn('branch_id', $branchIds);

        if ($filters['search'] !== '') {
            $search = $filters['search'];
            $like = '%'.addcslashes($search, '%_\\').'%';
            $numericId = preg_match('/^(?:CAND-?|#)?(\d+)$/i', $search, $matches) ? (int) $matches[1] : null;
            $emailMatchedIds = [];

            if ($request->user()->can('hiring.sensitive.view') && str_contains($search, '@')) {
                $needle = Str::lower($search);
                $emailMatchedIds = Candidate::query()
                    ->whereIn('branch_id', $branchIds)
                    ->whereNotNull('email')
                    ->limit(500)
                    ->get(['id', 'email'])
                    ->filter(fn (Candidate $candidate): bool => str_contains(Str::lower((string) $candidate->email), $needle))
                    ->pluck('id')
                    ->all();
            }

            $query->where(function (Builder $sub) use ($like, $numericId, $emailMatchedIds): void {
                $sub->where('full_name', 'like', $like)
                    ->orWhere('source', 'like', $like)
                    ->orWhereHas('designation', fn (Builder $q) => $q->where('name', 'like', $like))
                    ->orWhereHas('department', fn (Builder $q) => $q->where('name', 'like', $like))
                    ->orWhereHas('branch', fn (Builder $q) => $q->where('name', 'like', $like));

                if ($numericId !== null) {
                    $sub->orWhere('id', $numericId);
                }
                if ($emailMatchedIds !== []) {
                    $sub->orWhereIn('id', $emailMatchedIds);
                }
            });
        }

        if ($filters['status'] === 'active') {
            $query->whereIn('status', Candidate::ACTIVE_STAGES);
        } elseif ($filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        if ($filters['branch_id']) {
            $query->where('branch_id', $filters['branch_id']);
        }
        if ($filters['department_id']) {
            $query->where('department_id', $filters['department_id']);
        }
        if ($filters['designation_id']) {
            $query->where('designation_id', $filters['designation_id']);
        }

        return match ($filters['sort']) {
            'oldest' => $query->orderBy('applied_on')->orderBy('id'),
            'name' => $query->orderBy('full_name')->orderBy('id'),
            'stage' => $query->orderByRaw("CASE status WHEN 'applied' THEN 1 WHEN 'screening' THEN 2 WHEN 'interview' THEN 3 WHEN 'offer' THEN 4 WHEN 'hired' THEN 5 WHEN 'rejected' THEN 6 WHEN 'withdrawn' THEN 7 ELSE 8 END")
                ->orderByDesc('applied_on')
                ->orderByDesc('id'),
            default => $query->orderByDesc('applied_on')->orderByDesc('id'),
        };
    }

    private function authorizeBranch(User $user, int $branchId): void
    {
        abort_unless(in_array($branchId, $user->visibleBranchIds(), true), 404);
    }

    private function visibleCandidate(User $user, int $candidateId): Candidate
    {
        return Candidate::query()->whereIn('branch_id', $user->visibleBranchIds())->findOrFail($candidateId);
    }

    private function minorUnits(string|int|float|null $amount): int
    {
        $value = trim((string) $amount);
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $value)) {
            throw new \InvalidArgumentException('Amount must be a non-negative decimal with at most two places.');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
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
