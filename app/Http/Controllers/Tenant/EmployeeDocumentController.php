<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StoreEmployeeDocumentRequest;
use App\Models\Tenant\Employee;
use App\Models\Tenant\EmployeeDocument;
use App\Services\Tenant\EmployeeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class EmployeeDocumentController extends Controller
{
    public function __construct(
        protected EmployeeService $employeeService
    ) {}

    /**
     * Store a newly uploaded document in the employee's vault.
     */
    public function store(StoreEmployeeDocumentRequest $request, Employee $employee): RedirectResponse
    {
        $file = $request->file('document_file');

        if (! $file) {
            return back()->withErrors(['document_file' => 'No file was received by the server.']);
        }

        try {
            $this->employeeService->uploadDocument($employee, $file, $request->validated());
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['document_file' => $e->getMessage()]);
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->withErrors([
                'document_file' => 'The document could not be saved. Please retry or contact the administrator.',
            ]);
        }

        return back()->with('success', 'Document uploaded successfully.')->withFragment('documents');
    }

    /**
     * Download a stored document from the employee vault with tenant isolation.
     */
    public function download(Employee $employee, EmployeeDocument $document): StreamedResponse|RedirectResponse
    {
        $this->authorizeDocumentAccess($employee);

        // Enforce document ownership
        if ($document->employee_id !== $employee->id) {
            abort(403, 'Unauthorized access to document.');
        }

        if (! Storage::disk('local')->exists($document->file_path)) {
            return back()->with('error', 'The requested file does not exist on storage.');
        }

        return Storage::disk('local')->download($document->file_path, $document->file_name);
    }

    /**
     * Soft delete a document from the vault.
     */
    public function destroy(Employee $employee, EmployeeDocument $document): RedirectResponse
    {
        $this->authorizeDocumentAccess($employee, requireManagement: true);

        if ($document->employee_id !== $employee->id) {
            abort(403, 'Unauthorized access to document.');
        }

        $document->delete();

        return back()->with('success', 'Document removed from vault successfully.');
    }

    private function authorizeDocumentAccess(Employee $employee, bool $requireManagement = false): void
    {
        $user = auth()->user();
        $isOwner = $user?->employee_id === $employee->id;
        $canManage = $user?->hasPermission('edit_employees') || $user?->hasPermission('manage_employees') || $user?->hasRole('Company Admin');
        $canDelete = $canManage || $user?->hasPermission('delete_employees');

        abort_unless($requireManagement ? $canDelete : ($canManage || $isOwner), 403);
    }
}
