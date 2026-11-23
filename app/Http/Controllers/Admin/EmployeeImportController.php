<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\EmployeeImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EmployeeImportController extends Controller
{
    public function index(): InertiaResponse
    {
        return Inertia::render('admin/EmployeesImport', [
            'companies' => DB::table('companies')
                ->where('active', true)
                ->orderBy('legal_name')
                ->get(['id', 'legal_name']),
        ]);
    }

    public function store(Request $request, EmployeeImportService $importer): RedirectResponse
    {
        $validated = $request->validate([
            'company_id' => [
                'required',
                'integer',
                Rule::exists('companies', 'id')->where(fn ($query) => $query->where('active', true)),
            ],
            'file' => ['required', 'file', 'mimes:xlsx', 'max:10240'],
        ]);

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $count = $importer->import($request->file('file'), (int) $validated['company_id'], $actor);

        return to_route('admin.employees.import')->with('success', "Cantidad de empleados importados: {$count}.");
    }

    public function template(): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'employee-template-');
        if ($path === false) {
            throw new RuntimeException('An XLSX template could not be created.');
        }
        $xlsxPath = $path.'.xlsx';
        if (! rename($path, $xlsxPath)) {
            @unlink($path);

            throw new RuntimeException('An XLSX template could not be created.');
        }

        try {
            $writer = new Writer;
            $writer->openToFile($xlsxPath);
            $writer->addRow(Row::fromValues(EmployeeImportService::COLUMNS));
            $writer->close();
        } catch (\Throwable $exception) {
            @unlink($xlsxPath);

            throw $exception;
        }

        return response()->download($xlsxPath, 'employee-import-template.xlsx')->deleteFileAfterSend(true);
    }
}
