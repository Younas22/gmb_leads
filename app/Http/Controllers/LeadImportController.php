<?php

namespace App\Http\Controllers;

use App\Services\Leads\LeadImportException;
use App\Services\Leads\LeadImportSample;
use App\Services\Leads\LeadImportService;
use App\Services\Leads\LeadSheetReader;
use App\Support\LeadImportColumns;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** My Leads → Import: sample file, column check, import. The upload is read and never stored. */
class LeadImportController extends Controller
{
    private const FILE_RULES = ['required', 'file', 'max:5120', 'extensions:xlsx,xls,csv'];

    public function sample(LeadImportSample $sample)
    {
        return response()->streamDownload(
            fn () => $sample->save('php://output'),
            LeadImportSample::FILENAME,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    /** Which of our columns the file has, so the user can uncheck the missing ones. */
    public function preview(Request $request, LeadSheetReader $reader): JsonResponse
    {
        $request->validate(['file' => self::FILE_RULES]);

        return $this->guarded(function () use ($request, $reader) {
            $sheet = $reader->read($request->file('file'));

            return [
                'rows' => count($sheet['rows']),
                'unknown' => $sheet['unknown'],
                'columns' => array_map(fn ($key) => [
                    'key' => $key,
                    'label' => LeadImportColumns::label($key),
                    'required' => in_array($key, LeadImportColumns::REQUIRED, true),
                    'found' => isset($sheet['found'][$key]),
                ], LeadImportColumns::keys()),
            ];
        });
    }

    public function store(Request $request, LeadSheetReader $reader, LeadImportService $importer): JsonResponse
    {
        $request->validate([
            'file' => self::FILE_RULES,
            'columns' => ['required', 'array'],
            'columns.*' => ['string', 'distinct', Rule::in(LeadImportColumns::keys())],
        ]);

        return $this->guarded(fn () => $importer->import(
            $request->user(),
            $reader->read($request->file('file')),
            array_values($request->input('columns'))
        ));
    }

    private function guarded(callable $work): JsonResponse
    {
        try {
            return response()->json(['success' => true] + $work());
        } catch (LeadImportException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }
}
