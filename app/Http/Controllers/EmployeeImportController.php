<?php

namespace App\Http\Controllers;

use App\Http\Requests\PreviewEmployeeImportRequest;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Employee;
use App\Models\EmployeeEmploymentEvent;
use App\Models\EmployeeImportBatch;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeImportController extends Controller
{
    private const MAX_ROWS = 250;

    private const REQUIRED_HEADERS = [
        'employee_code',
        'full_name',
        'branch_code',
        'department',
        'designation',
        'joining_date',
        'employment_type',
    ];

    private const ALLOWED_HEADERS = [
        ...self::REQUIRED_HEADERS,
        'branch',
        'status',
        'email',
        'phone',
    ];

    public function create(): View
    {
        return view('employees.imports.create');
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                throw new \RuntimeException('Unable to open the employee import template stream.');
            }

            if (fputcsv($output, self::REQUIRED_HEADERS, ',', '"', '') === false) {
                throw new \RuntimeException('Unable to write the employee import template.');
            }
            fclose($output);
        }, 'employee-import-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function preview(PreviewEmployeeImportRequest $request): RedirectResponse
    {
        $file = $request->file('file');
        if (strtolower($file->getClientOriginalExtension()) !== 'csv') {
            throw ValidationException::withMessages([
                'file' => 'Upload a CSV file.',
            ]);
        }

        $stream = fopen($file->getRealPath(), 'r');
        if ($stream === false) {
            throw new \RuntimeException('Unable to read the uploaded employee CSV.');
        }

        try {
            $headers = fgetcsv($stream, null, ',', '"', '');
            if (! is_array($headers) || $headers === []) {
                throw ValidationException::withMessages(['file' => 'The CSV file is empty.']);
            }

            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
            $headers = array_map(fn ($header): string => strtolower(trim((string) $header)), $headers);
            if (count($headers) !== count(array_unique($headers))
                || array_diff(self::REQUIRED_HEADERS, $headers) !== []
                || array_diff($headers, self::ALLOWED_HEADERS) !== []) {
                throw ValidationException::withMessages([
                    'file' => 'CSV headers must include employee_code, full_name, branch_code, department, designation, joining_date, and employment_type. Only email and phone may be additional columns; those values are ignored during import.',
                ]);
            }

            $branches = Branch::query()
                ->whereIn('id', $this->visibleBranchIds($request->user()))
                ->where('is_active', true)
                ->get(['id', 'code'])
                ->keyBy(fn (Branch $branch): string => strtoupper($branch->code));
            $departments = Department::query()
                ->whereIn('branch_id', $branches->pluck('id'))
                ->where('is_active', true)
                ->get(['id', 'branch_id', 'name'])
                ->keyBy(fn (Department $department): string => $department->branch_id.':'.mb_strtolower(trim($department->name)));
            $designations = Designation::query()
                ->where('is_active', true)
                ->get(['id', 'name'])
                ->keyBy(fn (Designation $designation): string => mb_strtolower(trim($designation->name)));

            $errors = [];
            $csvRows = [];
            $rowCount = 0;
            $line = 1;

            while (($values = fgetcsv($stream, null, ',', '"', '')) !== false) {
                $line++;
                if ($values === [null] || $values === []) {
                    continue;
                }
                $rowCount++;
                if ($rowCount > self::MAX_ROWS) {
                    throw ValidationException::withMessages([
                        'file' => 'A single import is limited to 250 non-empty data rows.',
                    ]);
                }
                if (count($values) !== count($headers)) {
                    $errors[] = ['line' => $line, 'messages' => ['The number of CSV values does not match the header.']];

                    continue;
                }

                $csvRows[] = [
                    'line' => $line,
                    'values' => array_combine($headers, array_map(
                        fn ($value): string => trim((string) $value),
                        $values,
                    )),
                ];
            }

            $codesToCheck = array_values(array_unique(array_filter(array_map(
                fn (array $record): string => Str::upper($record['values']['employee_code']),
                $csvRows,
            ))));
            $existingCodes = Employee::query()
                ->whereIn('employee_code', $codesToCheck)
                ->pluck('employee_code')
                ->flip()
                ->all();
            $validRows = [];
            $codesInFile = [];

            foreach ($csvRows as $record) {
                $line = $record['line'];
                $row = $record['values'];
                $data = [
                    'employee_code' => Str::upper($row['employee_code']),
                    'full_name' => $row['full_name'],
                    'branch_code' => Str::upper($row['branch_code']),
                    'department' => $row['department'],
                    'designation' => $row['designation'],
                    'joining_date' => $row['joining_date'],
                    'employment_type' => $row['employment_type'],
                ];
                $validation = Validator::make($data, [
                    'employee_code' => ['required', 'string', 'max:64'],
                    'full_name' => ['required', 'string', 'max:255'],
                    'branch_code' => ['required', 'string', 'max:64'],
                    'department' => ['nullable', 'string', 'max:255'],
                    'designation' => ['required', 'string', 'max:255'],
                    'joining_date' => ['required', 'date_format:Y-m-d'],
                    'employment_type' => ['required', 'string', 'max:64'],
                ]);
                $messages = array_values($validation->errors()->all());
                $code = $data['employee_code'];

                if (isset($existingCodes[$code])) {
                    $messages[] = 'This employee code already exists.';
                }
                if (isset($codesInFile[$code])) {
                    $messages[] = 'This employee code is repeated in the uploaded file.';
                }
                $codesInFile[$code] = true;

                $branch = $branches->get($data['branch_code']);
                if (! $branch) {
                    $messages[] = 'Branch code is unknown, inactive, or outside your assigned branches.';
                }

                $department = null;
                if ($branch && $data['department'] !== '') {
                    $department = $departments->get($branch->id.':'.mb_strtolower($data['department']));
                    if (! $department) {
                        $messages[] = 'Department was not found as an active department in this branch.';
                    }
                }

                $designation = $designations->get(mb_strtolower($data['designation']));
                if (! $designation) {
                    $messages[] = 'Designation was not found or is inactive.';
                }

                if ($messages !== []) {
                    $errors[] = ['line' => $line, 'messages' => array_values(array_unique($messages))];

                    continue;
                }

                $validRows[] = [
                    'line' => $line,
                    'employee' => [
                        'employee_code' => $code,
                        'full_name' => $data['full_name'],
                        'joining_date' => $data['joining_date'],
                        'employment_type' => $data['employment_type'],
                        'branch_id' => $branch->id,
                        'department_id' => $department?->id,
                        'designation_id' => $designation->id,
                    ],
                ];
            }
        } finally {
            fclose($stream);
        }

        if ($validRows === [] && $errors === []) {
            throw ValidationException::withMessages(['file' => 'The CSV contains no employee rows.']);
        }

        $batch = EmployeeImportBatch::query()->create([
            'created_by' => $request->user()->id,
            'status' => 'previewed',
            'valid_row_count' => count($validRows),
            'error_row_count' => count($errors),
            'payload' => ['valid_rows' => $validRows, 'errors' => $errors],
        ]);
        $this->recordBatchAudit($request, 'employee.import_previewed', $batch, [
            'valid_rows' => count($validRows),
            'error_rows' => count($errors),
        ]);

        return redirect()->route('employees.imports.show', $batch)
            ->with('status', 'Import preview ready. No employee records have been created yet.');
    }

    public function show(Request $request, EmployeeImportBatch $batch): View
    {
        $batch = $this->ownedBatch($request, $batch);

        return view('employees.imports.show', [
            'batch' => $batch,
            'validRows' => $batch->payload['valid_rows'],
            'rowErrors' => $batch->payload['errors'],
        ]);
    }

    public function errors(Request $request, EmployeeImportBatch $batch): StreamedResponse
    {
        $batch = $this->ownedBatch($request, $batch);
        $errors = $batch->payload['errors'];

        return response()->streamDownload(function () use ($errors): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                throw new \RuntimeException('Unable to open the import error report stream.');
            }

            if (fputcsv($output, ['row_number', 'errors'], ',', '"', '') === false) {
                throw new \RuntimeException('Unable to write the import error report header.');
            }
            foreach ($errors as $error) {
                if (fputcsv($output, [
                    $error['line'],
                    implode('; ', $error['messages']),
                ], ',', '"', '') === false) {
                    throw new \RuntimeException('Unable to write an import error report row.');
                }
            }
            fclose($output);
        }, 'employee-import-errors.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function commit(Request $request, EmployeeImportBatch $batch): RedirectResponse
    {
        $batch = $this->ownedBatch($request, $batch);
        abort_unless($batch->status === 'previewed', 409, 'This import batch has already been processed.');

        $rows = $batch->payload['valid_rows'];
        if ($rows === []) {
            throw ValidationException::withMessages(['import' => 'There are no valid employee rows to import.']);
        }

        DB::transaction(function () use ($request, $batch): void {
            $batch = EmployeeImportBatch::query()
                ->whereKey($batch->id)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($batch->status === 'previewed', 409, 'This import batch has already been processed.');

            $employeeData = array_column($batch->payload['valid_rows'], 'employee');
            $branchIds = array_values(array_unique(array_column($employeeData, 'branch_id')));
            abort_unless(
                array_diff($branchIds, $this->visibleBranchIds($request->user())) === [],
                403,
                'Your branch access changed after the import preview. Create a new preview.',
            );
            $activeBranchIds = Branch::query()
                ->whereIn('id', $branchIds)
                ->where('is_active', true)
                ->lockForUpdate()
                ->pluck('id')
                ->all();
            abort_unless(
                count($activeBranchIds) === count($branchIds),
                409,
                'A branch from this preview is no longer active. Create a new preview.',
            );
            $departmentIds = array_values(array_unique(array_filter(array_column($employeeData, 'department_id'))));
            $activeDepartments = Department::query()
                ->whereIn('id', $departmentIds)
                ->where('is_active', true)
                ->lockForUpdate()
                ->get(['id', 'branch_id'])
                ->keyBy('id');
            foreach ($employeeData as $data) {
                if ($data['department_id'] !== null
                    && $activeDepartments->get($data['department_id'])?->branch_id !== $data['branch_id']) {
                    abort(409, 'A department from this preview is no longer available for its branch.');
                }
            }
            $designationIds = array_values(array_unique(array_column($employeeData, 'designation_id')));
            $activeDesignationIds = Designation::query()
                ->whereIn('id', $designationIds)
                ->where('is_active', true)
                ->lockForUpdate()
                ->pluck('id')
                ->all();
            abort_unless(
                count($activeDesignationIds) === count($designationIds),
                409,
                'A designation from this preview is no longer active. Create a new preview.',
            );
            $codes = array_column($employeeData, 'employee_code');
            if (Employee::query()->whereIn('employee_code', $codes)->exists()) {
                throw ValidationException::withMessages([
                    'import' => 'An employee code from this preview has since been used. Create a new preview before importing.',
                ]);
            }

            foreach ($employeeData as $data) {
                $employee = Employee::query()->create([
                    ...$data,
                    'status' => 'active',
                    'created_by' => $request->user()->id,
                    'updated_by' => $request->user()->id,
                ]);
                EmployeeEmploymentEvent::query()->create([
                    'employee_id' => $employee->id,
                    'event_type' => 'hired',
                    'effective_date' => $employee->joining_date,
                    'details' => ['employment' => [
                        'employee_code' => $employee->employee_code,
                        'joining_date' => $employee->joining_date->format('Y-m-d'),
                        'employment_type' => $employee->employment_type,
                        'branch_id' => $employee->branch_id,
                        'department_id' => $employee->department_id,
                        'designation_id' => $employee->designation_id,
                        'reporting_manager_id' => null,
                    ]],
                    'created_by' => $request->user()->id,
                    'created_at' => now(),
                ]);
                AuditLog::query()->create([
                    'actor_id' => $request->user()->id,
                    'event' => 'employee.created',
                    'subject_type' => Employee::class,
                    'subject_id' => $employee->id,
                    'properties' => ['source' => 'csv_import', 'fields' => array_keys($data)],
                    'ip_address' => $request->ip(),
                    'created_at' => now(),
                ]);
            }

            $batch->update([
                'status' => 'completed',
                'completed_at' => now(),
            ]);
            $this->recordBatchAudit($request, 'employee.imported', $batch, [
                'created_rows' => count($employeeData),
                'error_rows' => $batch->error_row_count,
            ]);
        });

        return redirect()->route('employees.imports.show', $batch)
            ->with('status', "{$batch->valid_row_count} employee records imported. Rows with validation errors were skipped.");
    }

    /**
     * @return list<int>
     */
    private function visibleBranchIds(User $user): array
    {
        if ($user->hasAnyRole(['super-admin', 'hr-admin'])) {
            return Branch::query()->pluck('id')->all();
        }

        return $user->branches()->pluck('branches.id')->all();
    }

    private function ownedBatch(Request $request, EmployeeImportBatch $batch): EmployeeImportBatch
    {
        abort_unless($batch->created_by === $request->user()->id, 404);

        return $batch;
    }

    /**
     * @param  array<string, int>  $properties
     */
    private function recordBatchAudit(
        Request $request,
        string $event,
        EmployeeImportBatch $batch,
        array $properties,
    ): void {
        AuditLog::query()->create([
            'actor_id' => $request->user()->id,
            'event' => $event,
            'subject_type' => EmployeeImportBatch::class,
            'subject_id' => $batch->id,
            'properties' => $properties,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
