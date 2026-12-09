<?php

namespace App\Http\Controllers;

use App\Http\Requests\UploadEmployeeDocumentRequest;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeDocumentController extends Controller
{
    private const DISK = 'employee_private';

    private const ALLOWED_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png'];

    public function store(UploadEmployeeDocumentRequest $request, Employee $employee): RedirectResponse
    {
        $employee = $this->findVisibleEmployee($request->user(), $employee->id);
        abort_if($employee->archived_at, 404);

        $file = $request->file('file');
        $extension = $file->guessExtension();

        if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            throw ValidationException::withMessages([
                'file' => 'Upload a PDF, JPG, JPEG, or PNG document.',
            ]);
        }

        $mimeType = $file->getMimeType();

        if (! is_string($mimeType)) {
            throw ValidationException::withMessages([
                'file' => 'The uploaded document type could not be verified.',
            ]);
        }

        $path = $file->storeAs(
            (string) $employee->id,
            Str::uuid().'.'.$extension,
            self::DISK,
        );

        if (! is_string($path)) {
            throw new \RuntimeException('The employee document could not be stored.');
        }

        $originalName = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        $originalName = mb_substr($originalName, 0, 255);

        $document = DB::transaction(function () use ($request, $employee, $path, $originalName, $mimeType, $file): EmployeeDocument {
            $document = EmployeeDocument::query()->create([
                'employee_id' => $employee->id,
                'category' => trim($request->validated('category')),
                'original_name' => $originalName,
                'storage_path' => $path,
                'mime_type' => $mimeType,
                'size_bytes' => $file->getSize(),
                'uploaded_by' => $request->user()->id,
            ]);

            $this->recordAudit($request, 'employee.document.uploaded', $document, [
                'employee_id' => $employee->id,
                'category' => $document->category,
                'mime_type' => $mimeType,
                'size_bytes' => $document->size_bytes,
            ]);

            return $document;
        });

        return redirect()->route('employees.show', $employee)
            ->with('status', 'Employee document uploaded.');
    }

    public function download(Request $request, Employee $employee, EmployeeDocument $document): StreamedResponse
    {
        $employee = $this->findVisibleEmployee($request->user(), $employee->id);
        $document = $this->findActiveDocument($employee, $document->id);
        $disk = Storage::disk(self::DISK);
        abort_unless($disk->exists($document->storage_path), 404);

        $this->recordAudit($request, 'employee.document.downloaded', $document, [
            'employee_id' => $employee->id,
        ]);

        return $disk->download($document->storage_path, $document->original_name, [
            'Content-Type' => $document->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function archive(Request $request, Employee $employee, EmployeeDocument $document): RedirectResponse
    {
        $employee = $this->findVisibleEmployee($request->user(), $employee->id);
        $document = $this->findActiveDocument($employee, $document->id);

        DB::transaction(function () use ($request, $employee, $document): void {
            $document->update(['archived_at' => now()]);
            $this->recordAudit($request, 'employee.document.archived', $document, [
                'employee_id' => $employee->id,
            ]);
        });

        return redirect()->route('employees.show', $employee)
            ->with('status', 'Employee document archived. Its history has been retained.');
    }

    private function findVisibleEmployee(User $user, int $employeeId): Employee
    {
        return Employee::query()
            ->visibleTo($user)
            ->findOrFail($employeeId);
    }

    private function findActiveDocument(Employee $employee, int $documentId): EmployeeDocument
    {
        return $employee->documents()
            ->whereNull('archived_at')
            ->findOrFail($documentId);
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function recordAudit(Request $request, string $event, EmployeeDocument $document, array $properties = []): void
    {
        AuditLog::query()->create([
            'actor_id' => $request->user()->id,
            'event' => $event,
            'subject_type' => EmployeeDocument::class,
            'subject_id' => $document->id,
            'properties' => $properties,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
