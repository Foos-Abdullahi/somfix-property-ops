<?php

namespace App\Http\Controllers;

use App\Models\Finance;
use App\Models\Inventory;
use App\Models\Lease;
use App\Models\Maintenance;
use App\Models\Property;
use App\Models\ServiceTeam;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\WorkOrder;
use App\Services\Reports\BusinessReports;
use App\Services\Reports\ReportExport;
use App\Support\SimplePdf;
use Inertia\Inertia;
use Illuminate\Http\Request;
use Inertia\Response;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsController extends Controller
{
    /**
     * Display the reports dashboard.
     */
    public function index(): Response
    {
        return Inertia::render('reports/index', [
            'stats' => [
                'properties' => Property::count(),
                'units' => Unit::count(),
                'tenants' => Tenant::count(),
                'leases' => Lease::count(),
                'maintenance' => Maintenance::count(),
                'workOrders' => WorkOrder::count(),
                'serviceTeam' => ServiceTeam::count(),
                'inventory' => Inventory::count(),
                'finance' => Finance::count(),
            ],
            'occupancy' => [
                'totalUnits' => Unit::count(),
                'occupiedUnits' => Unit::where('status', 'occupied')->count(),
                'vacantUnits' => Unit::where('status', 'vacant')->count(),
                'occupancyRate' => Unit::count() > 0 ? round((Unit::where('status', 'occupied')->count() / Unit::count()) * 100, 1) : 0,
            ],
            'maintenance' => [
                'totalRequests' => Maintenance::count(),
                'openRequests' => Maintenance::where('status', 'open')->count(),
                'inProgress' => Maintenance::where('status', 'in_progress')->count(),
                'completed' => Maintenance::where('status', 'completed')->count(),
            ],
            'finance' => [
                'totalRevenue' => Finance::where('type', 'invoice')->sum('amount'),
                'totalPaid' => Finance::where('type', 'invoice')->sum('paid_amount'),
                'totalBalance' => Finance::where('type', 'invoice')->sum('balance'),
                'totalExpenses' => Finance::where('type', 'expense')->sum('amount'),
            ],
            'inventory' => [
                'totalItems' => Inventory::count(),
                'inStock' => Inventory::where('status', 'in_stock')->count(),
                'lowStock' => Inventory::where('status', 'low_stock')->count(),
                'outOfStock' => Inventory::where('status', 'out_of_stock')->count(),
            ],
        ]);
    }

    /**
     * Sales per day, week or month.
     */
    public function sales(Request $request, BusinessReports $reports): Response
    {
        return Inertia::render('reports/sales', $this->salesData($request, $reports));
    }

    public function exportSales(Request $request, BusinessReports $reports, ReportExport $export): StreamedResponse|HttpResponse
    {
        $data = $this->salesData($request, $reports);

        return $export->download($data, (string) $request->query('format'), 'somfix-sales-per-'.$data['period']);
    }

    /**
     * Leads by status, source and service, with the conversion rate.
     */
    public function leads(Request $request, BusinessReports $reports): Response
    {
        return Inertia::render('reports/leads', $this->leadData($request, $reports));
    }

    public function exportLeads(Request $request, BusinessReports $reports, ReportExport $export): StreamedResponse|HttpResponse
    {
        return $export->download($this->leadData($request, $reports), (string) $request->query('format'), 'somfix-leads');
    }

    /**
     * Invoices that were sent but are not fully paid yet.
     */
    public function unpaidInvoices(Request $request, BusinessReports $reports): Response
    {
        return Inertia::render('reports/unpaid-invoices', $reports->unpaidInvoices(
            $reports->currency($request->query('currency')),
            $request->query('aging'),
        ));
    }

    public function exportUnpaidInvoices(Request $request, BusinessReports $reports, ReportExport $export): StreamedResponse|HttpResponse
    {
        $data = $reports->unpaidInvoices($reports->currency($request->query('currency')), $request->query('aging'));

        return $export->download($data, (string) $request->query('format'), 'somfix-unpaid-invoices');
    }

    /**
     * Quotations that are sent, accepted or rejected.
     */
    public function quotations(Request $request, BusinessReports $reports): Response
    {
        return Inertia::render('reports/quotations', $this->quotationData($request, $reports));
    }

    public function exportQuotations(Request $request, BusinessReports $reports, ReportExport $export): StreamedResponse|HttpResponse
    {
        return $export->download($this->quotationData($request, $reports), (string) $request->query('format'), 'somfix-quotations');
    }

    /** @return array<string, mixed> */
    private function salesData(Request $request, BusinessReports $reports): array
    {
        return $reports->sales(
            $reports->period($request->query('period')),
            $request->query('from'),
            $request->query('to'),
            $reports->currency($request->query('currency')),
        );
    }

    /** @return array<string, mixed> */
    private function leadData(Request $request, BusinessReports $reports): array
    {
        return $reports->leads(
            $request->query('status'),
            $request->query('source'),
            $request->query('from'),
            $request->query('to'),
        );
    }

    /** @return array<string, mixed> */
    private function quotationData(Request $request, BusinessReports $reports): array
    {
        return $reports->quotations(
            $reports->currency($request->query('currency')),
            $request->query('status'),
            $request->query('from'),
            $request->query('to'),
        );
    }

    /**
     * Download the reports overview as Excel (.xlsx) or PDF.
     */
    public function export(Request $request): StreamedResponse|HttpResponse
    {
        $format = $request->query('format') === 'pdf' ? 'pdf' : 'xlsx';
        $rows = $this->summaryRows();
        $title = 'Reports overview';
        $generated = 'Generated '.now()->format('Y-m-d H:i');
        $filename = 'somfix-reports-overview-'.now()->format('Y-m-d').'.'.$format;

        if ($format === 'pdf') {
            $pdf = SimplePdf::table($title, 'SOMFIX · '.$generated, ['Section', 'Metric', 'Value'], $rows, [false, false, true]);

            return response($pdf, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            ]);
        }

        return response()->streamDownload(function () use ($rows, $title, $generated): void {
            $writer = new XlsxWriter;
            $writer->openToFile('php://output');
            $writer->addRow(Row::fromValues([$title]));
            $writer->addRow(Row::fromValues([$generated]));
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues(['Section', 'Metric', 'Value']));
            foreach ($rows as $row) {
                $value = str_replace(',', '', $row[2]);
                $writer->addRow(Row::fromValues([$row[0], $row[1], is_numeric($value) ? (float) $value : $row[2]]));
            }
            $writer->close();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /** @return list<array{string, string, string}> */
    private function summaryRows(): array
    {
        $units = Unit::count();
        $occupied = Unit::where('status', 'occupied')->count();
        $money = fn ($v): string => number_format((float) $v, 2);

        return [
            ['Overview', 'Properties', (string) Property::count()],
            ['Overview', 'Units', (string) $units],
            ['Overview', 'Tenants', (string) Tenant::count()],
            ['Overview', 'Leases', (string) Lease::count()],
            ['Overview', 'Work orders', (string) WorkOrder::count()],
            ['Overview', 'Service team members', (string) ServiceTeam::count()],
            ['Occupancy', 'Occupied units', (string) $occupied],
            ['Occupancy', 'Vacant units', (string) Unit::where('status', 'vacant')->count()],
            ['Occupancy', 'Occupancy rate (%)', $units > 0 ? number_format($occupied / $units * 100, 1) : '0.0'],
            ['Maintenance', 'Total requests', (string) Maintenance::count()],
            ['Maintenance', 'Open', (string) Maintenance::where('status', 'open')->count()],
            ['Maintenance', 'In progress', (string) Maintenance::where('status', 'in_progress')->count()],
            ['Maintenance', 'Completed', (string) Maintenance::where('status', 'completed')->count()],
            ['Finance', 'Invoiced', $money(Finance::where('type', 'invoice')->sum('amount'))],
            ['Finance', 'Paid', $money(Finance::where('type', 'invoice')->sum('paid_amount'))],
            ['Finance', 'Outstanding balance', $money(Finance::where('type', 'invoice')->sum('balance'))],
            ['Finance', 'Expenses', $money(Finance::where('type', 'expense')->sum('amount'))],
            ['Inventory', 'Total items', (string) Inventory::count()],
            ['Inventory', 'In stock', (string) Inventory::where('status', 'in_stock')->count()],
            ['Inventory', 'Low stock', (string) Inventory::where('status', 'low_stock')->count()],
            ['Inventory', 'Out of stock', (string) Inventory::where('status', 'out_of_stock')->count()],
        ];
    }
}
