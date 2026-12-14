<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreFinanceRequest;
use App\Http\Requests\UpdateFinanceRequest;
use App\Models\Customer;
use App\Models\Finance;
use App\Models\FinanceSetting;
use App\Models\Job;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\Unit;
use App\Services\Finance\FinanceReport;
use App\Services\Finance\Ledger;
use App\Services\Finance\ReportCatalog;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FinanceController extends Controller
{
    /**
     * Finance overview: profit, receivables, cash movement and what needs attention.
     */
    public function index(Request $request, FinanceReport $report, ReportCatalog $catalog): Response
    {
        $year = min(max($request->integer('year') ?: (int) now()->format('Y'), 2000), 2100);
        $ledger = new Ledger;
        $definitions = $catalog->definitions();
        $active = array_key_exists((string) $request->query('report'), $definitions) ? (string) $request->query('report') : null;

        return Inertia::render('finance/index', [
            ...$report->overview($year),
            'catalog' => collect($definitions)->map(fn (array $d, string $key) => ['key' => $key, ...$d])->values(),
            'activeReport' => $active,
            'dataset' => $active ? $catalog->build($active, $year) : null,
            'recent' => $ledger->entries(now()->subDays(45), now())->take(8)->values(),
            'overdueInvoices' => Finance::query()->where('type', 'invoice')->whereIn('status', FinanceReport::BILLED)->where('balance', '>', 0)
                ->whereDate('due_date', '<', now())->orderBy('due_date')->take(5)->get(['id', 'invoice_number', 'title', 'recipient_name', 'balance', 'due_date']),
            'years' => range((int) now()->format('Y') + 1, (int) now()->format('Y') - 5),
        ]);
    }

    /**
     * Display the Invoices list.
     */
    public function invoicesIndex(): Response
    {
        $invoices = Finance::query()
            ->where('type', 'invoice')
            ->with(['property', 'unit', 'tenant'])
            ->latest()
            ->get();

        return Inertia::render('finance/invoices/index', [
            'invoices' => $invoices,
            'stats' => [
                'totalInvoices' => $invoices->count(),
                'totalAmount' => (float) $invoices->sum('amount'),
                'totalPaid' => (float) $invoices->sum('paid_amount'),
                'totalBalance' => (float) $invoices->sum('balance'),
                'overdueCount' => $invoices->where('status', 'overdue')->count(),
                'paidCount' => $invoices->where('status', 'paid')->count(),
            ],
        ]);
    }

    /**
     * Display the Quotations list.
     */
    public function quotationsIndex(): Response
    {
        $quotations = Finance::query()
            ->where('type', 'quote')
            ->with(['property', 'unit', 'tenant'])
            ->latest()
            ->get();

        return Inertia::render('finance/quotations/index', [
            'quotations' => $quotations,
            'stats' => [
                'totalQuotations' => $quotations->count(),
                'totalAmount' => (float) $quotations->sum('amount'),
                'draftCount' => $quotations->where('status', 'draft')->count(),
                'sentCount' => $quotations->where('status', 'sent')->count(),
            ],
        ]);
    }

    /**
     * Show the document type selector (invoice vs quotation).
     */
    public function create(): Response
    {
        return Inertia::render('finance/create');
    }

    /**
     * Show the Invoice creation form.
     */
    public function createInvoice(Request $request): Response
    {
        return Inertia::render('finance/invoices/create', [
            ...$this->formCatalog(),
            'selectedJobId' => $request->integer('job_id') ?: null,
        ]);
    }

    /**
     * Store a newly created invoice.
     */
    public function storeInvoice(StoreFinanceRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $validated['type'] = 'invoice';

        $finance = Finance::create($validated);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Invoice created successfully.',
        ]);

        return to_route('finance.invoices.show', $finance);
    }

    /**
     * Display the specified invoice.
     */
    public function showInvoice(Finance $finance): Response
    {
        $finance->load(['property', 'unit', 'tenant']);

        return Inertia::render('finance/invoices/show', [
            'finance' => $finance,
        ]);
    }

    /**
     * Show the invoice edit form.
     */
    public function editInvoice(Finance $finance): Response
    {
        $finance->load(['property', 'unit', 'tenant']);

        return Inertia::render('finance/invoices/edit', [
            'finance' => $finance,
            ...$this->formCatalog(),
        ]);
    }

    /**
     * Update the specified invoice.
     */
    public function updateInvoice(UpdateFinanceRequest $request, Finance $finance): RedirectResponse
    {
        $validated = $request->validated();
        $validated['type'] = 'invoice';

        $finance->update($validated);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Invoice updated successfully.',
        ]);

        return to_route('finance.invoices.show', $finance);
    }

    /**
     * Delete the specified invoice.
     */
    public function destroyInvoice(Finance $finance): RedirectResponse
    {
        $finance->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Invoice deleted successfully.',
        ]);

        return to_route('finance.invoices.index');
    }

    /**
     * Show the Quotation creation form.
     */
    public function createQuote(Request $request): Response
    {
        return Inertia::render('finance/quotations/create', [
            ...$this->formCatalog(),
            'selectedJobId' => $request->integer('job_id') ?: null,
        ]);
    }

    /**
     * Store a newly created quotation.
     */
    public function storeQuote(StoreFinanceRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $validated['type'] = 'quote';

        $finance = Finance::create($validated);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Quotation created successfully.',
        ]);

        return to_route('finance.quotations.show', $finance);
    }

    /**
     * Display the specified quotation.
     */
    public function showQuote(Finance $finance): Response
    {
        $finance->load(['property', 'unit', 'tenant']);

        return Inertia::render('finance/quotations/show', [
            'finance' => $finance,
        ]);
    }

    /**
     * Show the quotation edit form.
     */
    public function editQuote(Finance $finance): Response
    {
        $finance->load(['property', 'unit', 'tenant']);

        return Inertia::render('finance/quotations/edit', [
            'finance' => $finance,
            ...$this->formCatalog(),
        ]);
    }

    /**
     * Update the specified quotation.
     */
    public function updateQuote(UpdateFinanceRequest $request, Finance $finance): RedirectResponse
    {
        $validated = $request->validated();
        $validated['type'] = 'quote';

        $finance->update($validated);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Quotation updated successfully.',
        ]);

        return to_route('finance.quotations.show', $finance);
    }

    /**
     * Convert quotation to invoice.
     */
    public function convertQuote(Finance $finance): RedirectResponse
    {
        $invoiceNumber = 'INV-'.date('Ym').'-'.rand(1000, 9999);

        $finance->update(['status' => 'accepted']);

        $invoice = Finance::create([
            'invoice_number' => $invoiceNumber,
            'title' => $finance->title,
            'description' => $finance->description,
            'type' => 'invoice',
            'currency' => $finance->currency,
            'amount' => $finance->amount,
            'paid_amount' => 0,
            'balance' => $finance->amount,
            'due_date' => $finance->due_date,
            'status' => 'sent',
            'property_id' => $finance->property_id,
            'unit_id' => $finance->unit_id,
            'tenant_id' => $finance->tenant_id,
            'job_id' => $finance->job_id,
            'source_quote_id' => $finance->id,
            'recipient_name' => $finance->recipient_name,
            'recipient_email' => $finance->recipient_email,
            'notes' => $finance->notes,
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Invoice {$invoiceNumber} created while the quotation was preserved.",
        ]);

        return to_route('finance.invoices.show', $invoice);
    }

    /**
     * Delete the specified quotation.
     */
    public function destroyQuote(Finance $finance): RedirectResponse
    {
        $finance->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Quotation deleted successfully.',
        ]);

        return to_route('finance.quotations.index');
    }

    /**
     * Show the printable Invoice / Quotation document.
     */
    public function print(Finance $finance): Response
    {
        $finance->load(['property', 'unit', 'tenant', 'job.customer']);

        $svg = (new Writer(
            new ImageRenderer(
                new RendererStyle(120, 1, null, null, Fill::uniformColor(new Rgb(255, 255, 255), new Rgb(17, 24, 39))),
                new SvgImageBackEnd
            )
        ))->writeString(route('finance.print', $finance));

        $newlinePos = strpos($svg, "\n");
        $qrSvg = $newlinePos !== false ? trim(substr($svg, $newlinePos + 1)) : trim($svg);

        return Inertia::render('finance/print', [
            'finance' => $finance,
            'qrSvg' => $qrSvg,
            'company' => [
                'name' => FinanceSetting::get('company_name', config('app.name', 'SOMFIX')),
                'address' => FinanceSetting::get('company_address', ''),
                'phone' => FinanceSetting::get('company_phone', ''),
                'email' => FinanceSetting::get('company_email', ''),
            ],
        ]);
    }

    /**
     * Generic store fallback.
     */
    public function store(StoreFinanceRequest $request): RedirectResponse
    {
        $finance = Finance::create($request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Finance record created successfully.',
        ]);

        if ($finance->type === 'quote') {
            return to_route('finance.quotations.show', $finance);
        }

        return to_route('finance.invoices.show', $finance);
    }

    /**
     * Generic show fallback.
     */
    public function show(Finance $finance): Response|RedirectResponse
    {
        if ($finance->type === 'quote') {
            return to_route('finance.quotations.show', $finance);
        }

        return to_route('finance.invoices.show', $finance);
    }

    /**
     * Generic edit fallback.
     */
    public function edit(Finance $finance): Response|RedirectResponse
    {
        if ($finance->type === 'quote') {
            return to_route('finance.quotations.edit', $finance);
        }

        return to_route('finance.invoices.edit', $finance);
    }

    /**
     * Generic update fallback.
     */
    public function update(UpdateFinanceRequest $request, Finance $finance): RedirectResponse
    {
        $finance->update($request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Finance record updated successfully.',
        ]);

        if ($finance->type === 'quote') {
            return to_route('finance.quotations.show', $finance);
        }

        return to_route('finance.invoices.show', $finance);
    }

    /**
     * Generic destroy fallback.
     */
    public function destroy(Finance $finance): RedirectResponse
    {
        $type = $finance->type;
        $finance->delete();

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Finance record deleted successfully.',
        ]);

        if ($type === 'quote') {
            return to_route('finance.quotations.index');
        }

        return to_route('finance.invoices.index');
    }

    /**
     * Shared form catalog data (properties, units, tenants).
     */
    private function formCatalog(): array
    {
        return [
            'properties' => Property::query()->orderBy('name')->get(['id', 'name']),
            'units' => Unit::query()->orderBy('unit_number')->get(['id', 'unit_number']),
            'tenants' => Tenant::query()->orderBy('first_name')->get(['id', 'first_name', 'last_name']),
            'jobs' => Job::query()->orderByDesc('created_at')->get(['id', 'job_number', 'title']),
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name', 'email', 'phone', 'address']),
        ];
    }
}
