<?php

namespace App\Http\Controllers;

use App\Http\Requests\UploadEmployeePhotoRequest;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EmployeePhotoController extends Controller
{
    private const DISK = 'employee_private';

    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png'];

    public function show(Request $request, Employee $employee): BinaryFileResponse
    {
        $employee = $this->findVisibleEmployee($request->user(), $employee->id);
        abort_unless($employee->photo_path && $employee->photo_mime_type, 404);

        $disk = Storage::disk(self::DISK);
        abort_unless($disk->exists($employee->photo_path), 404);

        AuditLog::query()->create([
            'actor_id' => $request->user()->id,
            'event' => 'employee.photo.viewed',
            'subject_type' => Employee::class,
            'subject_id' => $employee->id,
            'properties' => ['field' => 'photo'],
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        $response = response()->file($disk->path($employee->photo_path), [
            'Content-Type' => $employee->photo_mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function store(UploadEmployeePhotoRequest $request, Employee $employee): RedirectResponse
    {
        $employee = $this->findVisibleEmployee($request->user(), $employee->id);
        abort_if($employee->archived_at, 404);

        $file = $request->file('photo');
        $extension = $file->guessExtension();
        $mimeType = $file->getMimeType();

        if (! in_array($extension, self::ALLOWED_EXTENSIONS, true) || ! is_string($mimeType)) {
            throw ValidationException::withMessages([
                'photo' => 'Upload a valid JPG or PNG image.',
            ]);
        }

        $disk = Storage::disk(self::DISK);
        $path = $file->storeAs(
            'employee-photos/'.$employee->id,
            Str::uuid().'.'.$extension,
            self::DISK,
        );

        if (! is_string($path)) {
            throw new \RuntimeException('The employee photo could not be stored.');
        }

        $previousPath = $employee->photo_path;

        DB::transaction(function () use ($request, $employee, $path, $mimeType, $file): void {
            $employee->update([
                'photo_path' => $path,
                'photo_mime_type' => $mimeType,
                'photo_size_bytes' => $file->getSize(),
                'updated_by' => $request->user()->id,
            ]);

            AuditLog::query()->create([
                'actor_id' => $request->user()->id,
                'event' => 'employee.photo.updated',
                'subject_type' => Employee::class,
                'subject_id' => $employee->id,
                'properties' => ['mime_type' => $mimeType, 'size_bytes' => $file->getSize()],
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);
        });

        if ($previousPath && $previousPath !== $path) {
            $disk->delete($previousPath);
        }

        return redirect()->route('employees.show', $employee)
            ->with('status', 'Employee photo updated.');
    }

    private function findVisibleEmployee(User $user, int $employeeId): Employee
    {
        return Employee::query()
            ->visibleTo($user)
            ->select(['id', 'photo_path', 'photo_mime_type', 'archived_at'])
            ->findOrFail($employeeId);
    }
}
