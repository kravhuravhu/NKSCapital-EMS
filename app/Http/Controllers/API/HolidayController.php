<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\PublicHoliday;
use App\Services\AuditService;
use App\Services\WorkingDayService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class HolidayController extends Controller
{
    /**
     * GET /api/v1/holidays?year=2026
     * Statutory holidays plus company additions, for every signed-in user.
     */
    public function index(Request $request, WorkingDayService $days)
    {
        $year = (int) ($request->query('year') ?: now()->year);

        $list = [];
        foreach ($days->detailsForYear($year) as $date => $h) {
            $list[] = ['date' => $date, 'name' => $h['name'], 'source' => $h['source']];
        }

        $custom = PublicHoliday::whereBetween('holiday_date', ["{$year}-01-01", "{$year}-12-31"])->get()->keyBy(fn ($r) => $r->holiday_date->format('Y-m-d'));

        foreach ($list as &$row) {
            $row['id'] = $row['source'] === 'company' ? ($custom[$row['date']]->id ?? null) : null;
        }

        return response()->json(['status' => 'success', 'data' => ['year' => $year, 'holidays' => $list]], 200);
    }

    /**
     * POST /api/v1/holidays
     * Add a one-off declared holiday or a company closure day.
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'date' => 'required|date',
            'name' => 'required|string|max:120',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 'error', 'message' => 'Validation failed', 'errors' => $validator->errors()], 422);
        }

        $date = \Carbon\Carbon::parse($request->date)->format('Y-m-d');

        $holiday = PublicHoliday::updateOrCreate(
            ['holiday_date' => $date],
            ['name' => $request->name, 'kind' => 'company', 'is_active' => true, 'created_by' => Auth::id()]
        );

        WorkingDayService::flush();

        AuditService::log(
            action: 'HOLIDAY_ADDED',
            tableName: 'public_holidays',
            recordId: $holiday->id,
            newValues: ['date' => $date, 'name' => $request->name]
        );

        return response()->json([
            'status' => 'success',
            'message' => 'Holiday added. Timesheets and leave use it from now on; existing approved leave is not recalculated.',
            'data' => $holiday,
        ], 201);
    }

    /**
     * DELETE /api/v1/holidays/{id}
     * Only company additions can be removed. Statutory holidays are law.
     */
    public function destroy($id)
    {
        $holiday = PublicHoliday::findOrFail($id);
        $holiday->delete();

        WorkingDayService::flush();

        AuditService::log(
            action: 'HOLIDAY_REMOVED',
            tableName: 'public_holidays',
            recordId: (int) $id,
            oldValues: ['date' => $holiday->holiday_date->format('Y-m-d'), 'name' => $holiday->name]
        );

        return response()->json(['status' => 'success', 'message' => 'Holiday removed'], 200);
    }
}
