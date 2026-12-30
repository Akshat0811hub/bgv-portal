<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Cases;
use App\Models\ExcelImportBatch;
use Illuminate\Http\Request;

class HistoryController extends Controller
{
    public function index(Request $request)
    {
        Cases::ensureSchemaColumns();

        $importBatches = ExcelImportBatch::with(['clientOrganization', 'importedBy'])
            ->withCount('cases')
            ->withSum('cases', 'total_price_paise')
            ->latest()
            ->limit(30)
            ->get();

        $query = ActivityLog::with('user')->latest();

        $filter = (string) $request->input('action', '');
        if ($filter === 'imports') {
            $query->where('action', 'bulk_imported');
        } elseif ($filter === 'created') {
            $query->where('action', 'case_created');
        } elseif ($filter === 'deleted') {
            $query->whereIn('action', ['case_deleted', 'bulk_deleted', 'batch_deleted']);
        }

        $logs = $query->paginate(25)->withQueryString();

        return view('admin.history.index', compact('importBatches', 'logs', 'filter'));
    }
}
