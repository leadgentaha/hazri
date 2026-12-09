<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Candidate;
use App\Models\CandidateDocument;
use App\Models\CandidateInterview;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeEmploymentEvent;
use App\Models\HiringBudget;
use App\Models\HiringBudgetExpense;
use App\Models\User;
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

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user->can('hiring.view') || $user->can('hiring-budget.view'), 403);
        $branchIds = $this->visibleBranchIds($user);

        $candidateQuery = Candidate::query()->whereIn('branch_id', $branchIds)
            ->with(['branch:id,name', 'department:id,name', 'designation:id,name', 'interviews', 'documents' => fn ($query) => $query->whereNull('archived_at')])
            ->orderByDesc('applied_on')->orderByDesc('id');
        if ($request->user()->can('hiring.view')) {
            $candidates = $candidateQuery->paginate(15, ['*'], 'candidates')->withQueryString();
            foreach ($candidates as $candidate) {
                $this->audit($request, 'hiring.candidate_viewed', $candidate, ['branch_id' => $candidate->branch_id]);
            }
        } else {
            $candidates = null;
        }

        $budgets = $user->can('hiring-budget.view')
            ? HiringBudget::query()->whereIn('branch_id', $branchIds)
                ->with(['branch:id,name', 'department:id,name', 'designation:id,name', 'expenses'])
                ->orderByDesc('period_starts_on')->paginate(15, ['*'], 'budgets')->withQueryString()
            : null;

        return view('hiring.index', [
            'branches' => Branch::query()->whereIn('id', $branchIds)->orderBy('name')->get(),
            'departments' => Department::query()->whereIn('branch_id', $branchIds)->where('is_active', true)->with('branch:id,name')->orderBy('name')->get(),
            'designations' => Designation::query()->where('is_active', true)->orderBy('name')->get(),
            'candidates' => $candidates,
            'budgets' => $budgets,
            'canViewSensitive' => $user->can('hiring.sensitive.view'),
            'canViewDocuments' => $user->can('hiring.documents.view'),
        ]);
    }

    public function storeCandidate(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('hiring.manage'), 403);
        $data = $request->validate([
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
            throw ValidationException::withMessages(['department_id' => 'The department must belong to the selected branch.']);
        }

        $candidate = Candidate::query()->create([
            ...$data,
            'email' => isset($data['email']) ? Str::lower(trim($data['email'])) : null,
            'currency_code' => isset($data['currency_code']) ? Str::upper($data['currency_code']) : null,
            'status' => 'applied',
            'created_by' => $request->user()->id,
        ]);
        $this->audit($request, 'hiring.candidate_created', $candidate, ['branch_id' => $candidate->branch_id]);

        return back()->with('status', 'Candidate added to the recruitment pipeline.');
    }

    public function updateCandidateStatus(Request $request, Candidate $candidate): RedirectResponse
    {
        abort_unless($request->user()->can('hiring.manage'), 403);
        $candidate = $this->visibleCandidate($request->user(), $candidate->id);
        abort_if($candidate->converted_employee_id, 404);
        $data = $request->validate([
            'status' => ['required', Rule::in(['applied', 'screening', 'interview', 'offer', 'rejected', 'withdrawn'])],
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

        return back()->with('status', 'Candidate pipeline status updated.');
    }

    public function storeInterview(Request $request, Candidate $candidate): RedirectResponse
    {
        abort_unless($request->user()->can('hiring.manage'), 403);
        $candidate = $this->visibleCandidate($request->user(), $candidate->id);
        $data = $request->validate([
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

        return back()->with('status', 'Interview stage recorded.');
    }

    public function uploadCandidateDocument(Request $request, Candidate $candidate): RedirectResponse
    {
        abort_unless($request->user()->can('hiring.documents.manage'), 403);
        $candidate = $this->visibleCandidate($request->user(), $candidate->id);
        abort_if($candidate->converted_employee_id, 404);
        $data = $request->validate([
            'category' => ['required', 'string', 'max:64'],
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'extensions:pdf,jpg,jpeg,png,doc,docx'],
        ]);
        $file = $request->file('file');
        $extension = $file->guessExtension();
        if (! in_array($extension, ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'], true)) {
            throw ValidationException::withMessages(['file' => 'Upload a PDF, JPG, PNG, DOC or DOCX file.']);
        }
        $mimeType = $file->getMimeType();
        if (! is_string($mimeType)) {
            throw ValidationException::withMessages(['file' => 'The document type could not be verified.']);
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

        return back()->with('status', 'Candidate document uploaded to private storage.');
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
        $data = $request->validate([
            'employee_code' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/', 'unique:employees,employee_code'],
            'joining_date' => ['required', 'date_format:Y-m-d'],
            'employment_type' => ['required', 'string', 'max:64'],
        ]);

        $employee = DB::transaction(function () use ($request, $candidate, $data): Employee {
            $candidate = Candidate::query()->whereKey($candidate->id)->lockForUpdate()->firstOrFail();
            if ($candidate->status !== 'offer' || $candidate->converted_employee_id !== null) {
                throw ValidationException::withMessages(['status' => 'Only an unconverted candidate with an offer can be hired.']);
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

        return redirect()->route('employees.show', $employee)->with('status', 'Candidate converted to an employee; recruitment history is retained.');
    }

    public function storeBudget(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('hiring-budget.manage'), 403);
        $data = $request->validate([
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
            throw ValidationException::withMessages(['department_id' => 'The department must belong to the selected branch.']);
        }
        if ($data['designation_id'] && ! Designation::query()->whereKey($data['designation_id'])->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['designation_id' => 'Select an active designation.']);
        }

        $budget = HiringBudget::query()->create([
            ...$data,
            'currency_code' => Str::upper($data['currency_code']),
            'status' => 'pending',
            'created_by' => $request->user()->id,
        ]);
        $this->audit($request, 'hiring_budget.submitted', $budget, ['branch_id' => $budget->branch_id]);

        return back()->with('status', 'Hiring budget submitted for approval.');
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

        return back()->with('status', 'Hiring budget decision recorded.');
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

        return back()->with('status', 'Budget entry submitted for approval.');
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

        return back()->with('status', 'Budget entry decision recorded.');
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

    private function authorizeBranch(User $user, int $branchId): void
    {
        abort_unless(in_array($branchId, $this->visibleBranchIds($user), true), 404);
    }

    private function visibleCandidate(User $user, int $candidateId): Candidate
    {
        return Candidate::query()->whereIn('branch_id', $this->visibleBranchIds($user))->findOrFail($candidateId);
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
