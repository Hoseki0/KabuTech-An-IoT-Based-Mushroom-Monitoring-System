<?php

namespace App\Http\Controllers;

use App\Models\HarvestLog;
use App\Models\SensorData;
use App\Services\MushroomSpeciesCatalog;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    private function buildSensorQuery(Request $request): Builder
    {
        $boxId     = $request->query('box_id');
        $startDate = $request->query('start_date');
        $endDate   = $request->query('end_date');
        $source    = strtolower((string) $request->query('source', 'all'));

        $query = SensorData::orderBy('recorded_at', 'desc');

        if ($boxId && $boxId !== 'all') {
            $normalized = BoxSettingController::normalizeBoxId($boxId);
            if ($normalized === 'box_a') {
                $query->where(function ($q) {
                    $q->where('box_id', 'box_a')->orWhereNull('box_id');
                });
            } else {
                $query->where('box_id', $normalized);
            }
        }

        if ($source === 'manual') {
            $query->where('misting_reason', 'manual_entry');
        } elseif ($source === 'auto' || $source === 'automatic') {
            $query->where(function ($q) {
                $q->whereNull('misting_reason')->orWhere('misting_reason', '!=', 'manual_entry');
            });
        }

        if ($startDate) {
            $query->where('recorded_at', '>=', $startDate . ' 00:00:00');
        }
        if ($endDate) {
            $query->where('recorded_at', '<=', $endDate . ' 23:59:59');
        }

        return $query;
    }

    private function buildHarvestQuery(Request $request): Builder
    {
        $startDate = $request->query('start_date');
        $endDate   = $request->query('end_date');
        $species   = $request->query('mushroom_type');
        $boxId     = $request->query('box_id');
        $farmer    = trim((string) $request->query('farmer_name', ''));
        $flush     = $request->query('flush_number');
        $search    = trim((string) $request->query('search', ''));
        $tempMin   = $request->query('temp_min');
        $tempMax   = $request->query('temp_max');
        $humMin    = $request->query('hum_min');
        $humMax    = $request->query('hum_max');
        $quality   = trim((string) $request->query('quality', ''));

        $query = HarvestLog::orderBy('harvested_at', 'desc');

        if ($startDate) {
            $query->where('harvested_at', '>=', $startDate . ' 00:00:00');
        }
        if ($endDate) {
            $query->where('harvested_at', '<=', $endDate . ' 23:59:59');
        }
        if ($species && $species !== 'all') {
            $query->where('mushroom_type', $species);
        }
        if ($boxId && $boxId !== 'all') {
            $normalized = BoxSettingController::normalizeBoxId($boxId);
            if ($normalized === 'box_a') {
                $query->where(function ($q) {
                    $q->whereIn('incubator', ['box_a', 'incubator_a'])->orWhereNull('incubator');
                });
            } else {
                $query->where('incubator', $normalized);
            }
        }
        if ($farmer !== '' && $farmer !== 'all') {
            $query->where('farmer_name', $farmer);
        }
        if ($flush && $flush !== 'all') {
            if ($flush === '3+') {
                $query->where('flush_number', '>=', 3);
            } else {
                $query->where('flush_number', (int) $flush);
            }
        }
        if ($search !== '') {
            $query->where('batch_name', 'like', '%' . $search . '%');
        }
        if ($tempMin !== null && $tempMin !== '') {
            $query->where('temperature', '>=', (float) $tempMin);
        }
        if ($tempMax !== null && $tempMax !== '') {
            $query->where('temperature', '<=', (float) $tempMax);
        }
        if ($humMin !== null && $humMin !== '') {
            $query->where('humidity', '>=', (float) $humMin);
        }
        if ($humMax !== null && $humMax !== '') {
            $query->where('humidity', '<=', (float) $humMax);
        }
        if ($quality !== '' && $quality !== 'all') {
            $query->where('quality', $quality);
        }

        return $query;
    }

    private function filterLabel(Request $request, bool $isSensor = false): string
    {
        $parts = [];
        $box = $request->query('box_id', 'all');
        $parts[] = 'Greenhouse: ' . ($box === 'all' || !$box ? 'All (A, B, C)' : MushroomSpeciesCatalog::greenhouseCode($box));

        if ($isSensor) {
            $source = strtolower((string) $request->query('source', 'all'));
            $parts[] = 'Source: ' . ($source === 'manual' ? 'Manual Entries' : (($source === 'auto' || $source === 'automatic') ? 'Automatic' : 'All Readings'));
        } else {
            $species = $request->query('mushroom_type', 'all');
            if ($species && $species !== 'all') {
                $parts[] = 'Mushroom: ' . (MushroomSpeciesCatalog::profile($species)['label'] ?? $species);
            }
            $farmer = trim((string) $request->query('farmer_name', ''));
            if ($farmer !== '' && $farmer !== 'all') {
                $parts[] = 'Farmer: ' . $farmer;
            }
        }

        $start = $request->query('start_date');
        $end   = $request->query('end_date');
        $parts[] = ($start || $end)
            ? 'Date: ' . ($start ?: 'Start') . ' to ' . ($end ?: 'Present')
            : 'Date: All Records';

        return implode(' | ', $parts);
    }

    private function streamSpreadsheet(string $title, array $headers, array $rows, string $filename): StreamedResponse
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(substr($title, 0, 31));

        $sheet->fromArray($headers, null, 'A1');
        if (!empty($rows)) {
            $sheet->fromArray($rows, null, 'A2');
        }

        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '065F46']],
        ]);

        for ($i = 1; $i <= count($headers); $i++) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i);
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /** Export sensor readings as CSV */
    public function exportSensorData(Request $request): StreamedResponse
    {
        $query = $this->buildSensorQuery($request);
        $filename = 'kabutech_sensor_data_' . date('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'ID',
                'Greenhouse',
                'Reading Source',
                'Temperature (°C)',
                'Humidity (%)',
                'Misting Active',
                'Mode',
                'Recorded At'
            ]);

            $query->chunk(1000, function ($rows) use ($handle) {
                foreach ($rows as $row) {
                    fputcsv($handle, [
                        $row->id,
                        MushroomSpeciesCatalog::greenhouseLabel($row->box_id),
                        $row->misting_reason === 'manual_entry' ? 'Manual Entry' : 'Automatic',
                        $row->temperature,
                        $row->humidity,
                        $row->misting_system ? 'YES' : 'NO',
                        $row->misting_source ?? 'auto',
                        $row->recorded_at ? $row->recorded_at->timezone('Asia/Manila')->toDateTimeString() : ''
                    ]);
                }
            });

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /** Export sensor readings as Excel (.xlsx) */
    public function exportSensorExcel(Request $request): StreamedResponse
    {
        $records = $this->buildSensorQuery($request)->limit(2000)->get();

        $headers = ['ID', 'Greenhouse', 'Reading Source', 'Temperature (°C)', 'Humidity (%)', 'Misting', 'Ventilation Fan', 'Mode', 'Recorded At (PH)'];
        $rows = $records->map(fn ($r) => [
            $r->id,
            MushroomSpeciesCatalog::greenhouseLabel($r->box_id),
            $r->misting_reason === 'manual_entry' ? 'Manual Entry' : 'Automatic',
            $r->temperature !== null ? round((float) $r->temperature, 2) : null,
            $r->humidity !== null ? round((float) $r->humidity, 2) : null,
            $r->misting_system ? 'ON' : 'OFF',
            $r->fan_system ? 'ON' : 'OFF',
            $r->misting_source ?? 'auto',
            $r->recorded_at ? $r->recorded_at->timezone('Asia/Manila')->format('Y-m-d H:i:s') : '',
        ])->all();

        return $this->streamSpreadsheet(
            'Sensor Readings',
            $headers,
            $rows,
            'kabutech_sensor_report_' . date('Ymd_His') . '.xlsx'
        );
    }

    /** Export sensor readings report as PDF */
    public function exportSensorPdf(Request $request)
    {
        $records = $this->buildSensorQuery($request)->limit(200)->get();

        $avgTemp = $records->whereNotNull('temperature')->avg('temperature');
        $avgHum  = $records->whereNotNull('humidity')->avg('humidity');
        $minTemp = $records->whereNotNull('temperature')->min('temperature');
        $maxTemp = $records->whereNotNull('temperature')->max('temperature');

        $summaryCards = [
            ['label' => 'Records Included', 'value' => (string) $records->count()],
            ['label' => 'Avg Temperature', 'value' => $avgTemp !== null ? number_format((float) $avgTemp, 1) . ' °C' : '--'],
            ['label' => 'Avg Humidity', 'value' => $avgHum !== null ? number_format((float) $avgHum, 1) . ' %' : '--'],
            ['label' => 'Temp Min / Max', 'value' => ($minTemp !== null && $maxTemp !== null) ? number_format((float) $minTemp, 1) . ' / ' . number_format((float) $maxTemp, 1) . ' °C' : '--'],
        ];

        $columns = ['Time (PH)', 'Greenhouse', 'Source', 'Temp (°C)', 'Humidity (%)', 'Misting', 'Fan'];
        $rows = $records->map(fn ($r) => [
            $r->recorded_at ? $r->recorded_at->timezone('Asia/Manila')->format('M d, Y g:i A') : '--',
            MushroomSpeciesCatalog::greenhouseLabel($r->box_id),
            $r->misting_reason === 'manual_entry' ? 'Manual' : 'Automatic',
            $r->temperature !== null ? number_format((float) $r->temperature, 1) : '--',
            $r->humidity !== null ? number_format((float) $r->humidity, 1) : '--',
            $r->misting_system ? 'ON' : 'OFF',
            $r->fan_system ? 'ON' : 'OFF',
        ])->all();

        $pdf = Pdf::loadView('reports.pdf', [
            'title'        => 'Greenhouse Sensor Readings Report',
            'generatedAt'  => now('Asia/Manila')->format('M d, Y g:i A'),
            'filterLabel'  => $this->filterLabel($request, true),
            'summaryCards' => $summaryCards,
            'columns'      => $columns,
            'rows'         => $rows,
        ])->setPaper('a4', 'portrait');

        return $pdf->stream('kabutech_sensor_report_' . date('Ymd_His') . '.pdf');
    }

    /** Export harvest yield logs as CSV */
    public function exportHarvestLogs(Request $request): StreamedResponse
    {
        $query = $this->buildHarvestQuery($request);
        $filename = 'kabutech_harvest_logs_' . date('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'ID',
                'Batch Code',
                'Fruiting Bag Group (Batch)',
                'Mushroom Variety',
                'Greenhouse',
                'Farmer (Magsasaka)',
                'Pitas / Flush #',
                'Fresh Weight (g)',
                'Fruiting Bag Weight (g)',
                'Yield Efficiency BE (%)',
                'Avg Temp (°C)',
                'Avg Humidity (%)',
                'Notes',
                'Harvested At'
            ]);

            $query->chunk(500, function ($rows) use ($handle) {
                foreach ($rows as $row) {
                    $profile = MushroomSpeciesCatalog::profile($row->mushroom_type)
                        ?? MushroomSpeciesCatalog::profile(MushroomSpeciesCatalog::defaultKey());

                    fputcsv($handle, [
                        $row->id,
                        $row->batch_id,
                        $row->batch_name,
                        $profile['label'] ?? $row->mushroom_type,
                        MushroomSpeciesCatalog::greenhouseLabel($row->incubator),
                        $row->farmer_name ?: 'Farm Grower',
                        $row->flush_number,
                        $row->weight_grams,
                        $row->substrate_weight_grams,
                        $row->biological_efficiency,
                        $row->temperature !== null ? $row->temperature : '--',
                        $row->humidity !== null ? $row->humidity : '--',
                        $row->notes,
                        $row->harvested_at ? $row->harvested_at->format('Y-m-d') : ''
                    ]);
                }
            });

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /** Export harvest yield logs as Excel (.xlsx) */
    public function exportHarvestExcel(Request $request): StreamedResponse
    {
        $records = $this->buildHarvestQuery($request)->get();

        $headers = ['ID', 'Fruiting Bag Group', 'Mushroom Variety', 'Greenhouse', 'Farmer', 'Pitas #', 'Fresh Weight (g)', 'Bag Weight (g)', 'BE (%)', 'Avg Temp (°C)', 'Avg Hum (%)', 'Quality', 'Harvested Date'];
        $rows = $records->map(fn ($r) => [
            $r->id,
            $r->batch_name,
            MushroomSpeciesCatalog::profile($r->mushroom_type)['label'] ?? $r->mushroom_type,
            MushroomSpeciesCatalog::greenhouseLabel($r->incubator),
            $r->farmer_name ?: 'Farm Grower',
            $r->flush_number,
            round((float) $r->weight_grams, 2),
            $r->substrate_weight_grams !== null ? round((float) $r->substrate_weight_grams, 2) : null,
            $r->biological_efficiency !== null ? round((float) $r->biological_efficiency, 2) : null,
            $r->temperature !== null ? round((float) $r->temperature, 1) : null,
            $r->humidity !== null ? round((float) $r->humidity, 1) : null,
            $r->quality ?? 'Klase A',
            $r->harvested_at ? $r->harvested_at->format('Y-m-d') : '',
        ])->all();

        return $this->streamSpreadsheet(
            'Harvest Yield Report',
            $headers,
            $rows,
            'kabutech_harvest_report_' . date('Ymd_His') . '.xlsx'
        );
    }

    /** Export harvest yield report as PDF */
    public function exportHarvestPdf(Request $request)
    {
        $records = $this->buildHarvestQuery($request)->get();

        $totalGrams = (float) $records->sum('weight_grams');
        $avgBe = $records->whereNotNull('biological_efficiency')->avg('biological_efficiency');

        $summaryCards = [
            ['label' => 'Total Pitas / Flushes', 'value' => (string) $records->count()],
            ['label' => 'Total Harvest Yield', 'value' => number_format($totalGrams / 1000, 2) . ' kg (' . number_format($totalGrams, 0) . ' g)'],
            ['label' => 'Avg Efficiency (BE%)', 'value' => $avgBe !== null ? number_format((float) $avgBe, 1) . '%' : '--'],
            ['label' => 'Farmers Included', 'value' => (string) max(1, $records->pluck('farmer_name')->filter()->unique()->count())],
        ];

        $allCols = [
            'date'       => ['Date', fn ($r) => $r->harvested_at ? $r->harvested_at->format('M d, Y') : '--'],
            'batch'      => ['Batch', fn ($r) => $r->batch_name],
            'variety'    => ['Variety', fn ($r) => MushroomSpeciesCatalog::profile($r->mushroom_type)['label'] ?? $r->mushroom_type],
            'greenhouse' => ['Greenhouse', fn ($r) => MushroomSpeciesCatalog::greenhouseCode($r->incubator)],
            'farmer'     => ['Farmer', fn ($r) => $r->farmer_name ?: 'Farm Grower'],
            'pitas'      => ['Pitas', fn ($r) => '#' . $r->flush_number],
            'weight'     => ['Weight (g)', fn ($r) => number_format((float) $r->weight_grams, 1)],
            'be'         => ['BE %', fn ($r) => $r->biological_efficiency !== null ? number_format((float) $r->biological_efficiency, 1) . '%' : '--'],
            'climate'    => ['Climate', fn ($r) => ($r->temperature !== null ? number_format((float) $r->temperature, 1) . '°C' : '--') . ' / ' . ($r->humidity !== null ? number_format((float) $r->humidity, 0) . '%' : '--')],
        ];
        $reqCols = array_filter(array_map('trim', explode(',', (string) $request->query('columns', ''))));
        $selectedKeys = !empty($reqCols) ? array_values(array_intersect(array_keys($allCols), $reqCols)) : array_keys($allCols);
        if (empty($selectedKeys)) {
            $selectedKeys = array_keys($allCols);
        }

        $columns = array_map(fn ($k) => $allCols[$k][0], $selectedKeys);
        $rows = $records->map(function ($r) use ($selectedKeys, $allCols) {
            return array_map(fn ($k) => $allCols[$k][1]($r), $selectedKeys);
        })->all();

        $pdf = Pdf::loadView('reports.pdf', [
            'title'        => 'Mushroom Harvest & Yield Report',
            'generatedAt'  => now('Asia/Manila')->format('M d, Y g:i A'),
            'filterLabel'  => $this->filterLabel($request, false),
            'summaryCards' => $summaryCards,
            'columns'      => $columns,
            'rows'         => $rows,
        ])->setPaper('a4', 'landscape');

        return $pdf->stream('kabutech_harvest_report_' . date('Ymd_His') . '.pdf');
    }

    /** Get yield vs environmental correlation analysis */
    public function getCorrelationAnalytics(Request $request): JsonResponse
    {
        $harvests = HarvestLog::orderBy('harvested_at', 'asc')->get();

        $correlationData = $harvests->map(function ($harvest) {
            $harvestDate = \Carbon\Carbon::parse($harvest->harvested_at);
            $windowStart = $harvestDate->copy()->subDays(7);

            $boxId = BoxSettingController::normalizeBoxId($harvest->incubator);
            $avgQuery = SensorData::whereBetween('recorded_at', [$windowStart, $harvestDate]);

            if ($boxId === 'box_a') {
                $avgQuery->where(function ($q) {
                    $q->where('box_id', 'box_a')->orWhereNull('box_id');
                });
            } else {
                $avgQuery->where('box_id', $boxId);
            }

            $avgTemp = $harvest->temperature !== null
                ? round((float) $harvest->temperature, 1)
                : round((float) ($avgQuery->avg('temperature') ?? 24.0), 1);
            $avgHum  = $harvest->humidity !== null
                ? round((float) $harvest->humidity, 1)
                : round((float) ($avgQuery->avg('humidity') ?? 88.0), 1);

            return [
                'harvest_id'       => $harvest->id,
                'batch_name'       => $harvest->batch_name,
                'mushroom_type'    => $harvest->mushroom_type,
                'greenhouse_code'  => MushroomSpeciesCatalog::greenhouseCode($boxId),
                'farmer_name'      => $harvest->farmer_name ?: 'Farm Grower',
                'flush_number'     => $harvest->flush_number,
                'weight_grams'     => (float) $harvest->weight_grams,
                'temperature'      => $avgTemp,
                'humidity'         => $avgHum,
                'harvested_at'     => $harvestDate->toDateString(),
                'avg_temp_7d'      => $avgTemp,
                'avg_hum_7d'       => $avgHum,
            ];
        });

        return response()->json([
            'success' => true,
            'data'    => $correlationData,
        ]);
    }
}
