<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Http\Requests\PeriodRequest;
use App\Modules\Reporting\Exports\ReportExport;
use App\Modules\Reporting\Services\ReportBuilder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->isStaff(), 403);

        return response()->json(['data' => collect(ReportBuilder::TYPES)->map(fn ($label, $type) => ['type' => $type, 'label' => $label])->values()]);
    }

    public function show(PeriodRequest $request, string $type, ReportBuilder $builder): JsonResponse
    {
        abort_unless($request->user()->isStaff(), 403);
        abort_unless(array_key_exists($type, ReportBuilder::TYPES), 404);
        [$from, $to] = $this->range($request, $type);

        return response()->json(['data' => $builder->build($type, $from, $to, $request->filters())->toArray()]);
    }

    /** Lien signé (15 min) vers le fichier PDF ou Excel, à ouvrir dans le navigateur. */
    public function link(PeriodRequest $request, string $type): JsonResponse
    {
        abort_unless($request->user()->isStaff(), 403);
        abort_unless(array_key_exists($type, ReportBuilder::TYPES), 404);
        $format = $request->validate(['format' => ['required', 'in:pdf,xlsx']])['format'];
        [$from, $to] = $this->range($request, $type);

        return response()->json(['url' => URL::temporarySignedRoute('reports.download', now()->addMinutes(15), [
            'type' => $type, 'format' => $format, 'from' => $from, 'to' => $to, ...$request->filters(),
        ])]);
    }

    public function download(Request $request, string $type, ReportBuilder $builder): Response
    {
        abort_unless(array_key_exists($type, ReportBuilder::TYPES), 404);
        $filters = array_filter(['vehicle_id' => $request->integer('vehicle_id') ?: null, 'driver_id' => $request->integer('driver_id') ?: null]);
        $table = $builder->build($type, $request->input('from'), $request->input('to'), $filters);
        $name = Str::slug($table->title).'-'.$request->input('from');

        return $request->input('format') === 'xlsx'
            ? Excel::download(new ReportExport($table), "{$name}.xlsx")
            : Pdf::loadView('pdf.report', ['table' => $table])->setPaper('a4', count($table->columns) > 6 ? 'landscape' : 'portrait')->download("{$name}.pdf");
    }

    /** Rapport annuel : toute l'année de la période demandée. */
    private function range(PeriodRequest $request, string $type): array
    {
        [$from, $to] = $request->range();
        if ($type === 'annual') {
            $year = substr($from, 0, 4);

            return ["{$year}-01-01", "{$year}-12-31"];
        }

        return [$from, $to];
    }
}
