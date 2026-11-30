<?php

namespace App\Http\Controllers;

use App\Services\OperationsReport;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsController extends Controller
{
    /**
     * Display the date-filtered reports dashboard.
     */
    public function index(Request $request, OperationsReport $reports): Response
    {
        $this->validatePeriod($request);
        $period = $reports->period($request);

        return Inertia::render('reports/index', [
            'period' => [
                'preset' => $period['preset'],
                'from' => $period['from']->toDateString(),
                'to' => $period['to']->toDateString(),
            ],
            'report' => $reports->build($period['from'], $period['to']),
        ]);
    }

    /**
     * Download the report for the selected period as CSV or Excel (.xlsx).
     */
    public function export(Request $request, OperationsReport $reports): StreamedResponse
    {
        $this->validatePeriod($request);
        $period = $reports->period($request);
        $format = $request->query('format') === 'csv' ? 'csv' : 'xlsx';
        $data = $reports->build($period['from'], $period['to']);
        $label = $period['from']->toDateString().' to '.$period['to']->toDateString();

        $rows = [
            ['SOMFIX report', $label],
            ['Generated', now()->format('Y-m-d H:i')],
            [],
            ['Properties'],
            ['Total', $data['properties']['total']],
            ['Published (active)', $data['properties']['active']],
            ['Unpublished', $data['properties']['unpublished']],
            ['New in period', $data['properties']['newInPeriod']],
            [],
            ['Inquiries'],
            ['Quote requests', $data['inquiries']['total']],
            ['Converted to leads', $data['inquiries']['converted']],
            ['Demo requests', $data['inquiries']['demoRequests']],
            ...array_map(fn ($r) => ['Status: '.$r->label, $r->total], $data['inquiries']['byStatus']),
            [],
            ['Inquiries per day'],
            ...array_map(fn ($d) => [$d['date'], $d['total']], $data['inquiries']['series']),
            [],
            ['Services'],
            ['Total services', $data['services']['total']],
            ['Active services', $data['services']['active']],
            ...array_map(fn ($r) => ['Inquiries: '.$r->label, $r->total], $data['services']['inquiriesByService']),
            [],
            ['Activity'],
            ['Records created/updated/deleted and sign-ins', $data['activity']['total']],
            ...array_map(fn ($r) => [$r->label, $r->total], $data['activity']['byAction']),
        ];

        $filename = 'somfix-report-'.$period['from']->toDateString().'-to-'.$period['to']->toDateString().'.'.$format;

        return response()->streamDownload(function () use ($rows, $format): void {
            $writer = $format === 'csv' ? new CsvWriter : new XlsxWriter;
            $writer->openToFile('php://output');
            foreach ($rows as $row) {
                $writer->addRow(Row::fromValues($row));
            }
            $writer->close();
        }, $filename);
    }

    private function validatePeriod(Request $request): void
    {
        $request->validate([
            'preset' => ['nullable', 'in:today,week,month,year,custom'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ], [
            'to.after_or_equal' => 'The end date cannot be earlier than the start date.',
        ]);
    }
}
