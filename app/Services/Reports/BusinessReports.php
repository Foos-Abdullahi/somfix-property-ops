<?php

namespace App\Services\Reports;

use App\Models\Finance;
use App\Models\Lead;
use App\Services\Finance\FinanceReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The three management reports behind the Reports menu: sales by period,
 * unpaid invoices and quotations. Every report returns the same shape so the
 * page and the Excel/PDF export always show identical numbers.
 */
class BusinessReports
{
    public const CURRENCIES = ['USD'];

    public const PERIODS = ['day', 'week', 'month'];

    /** Invoices that still need money collected. Drafts and cancelled invoices are not owed. */
    public const UNPAID = ['sent', 'partially_paid', 'overdue'];

    public const QUOTE_STATUSES = ['sent', 'accepted', 'rejected'];

    public const LEAD_STATUSES = [
        'new' => 'New',
        'contacted' => 'Contacted',
        'inspection_scheduled' => 'Inspection scheduled',
        'quoted' => 'Quoted',
        'converted' => 'Converted',
        'closed' => 'Closed',
    ];

    /** Leads that are still being worked. Converted ones became jobs; closed ones were lost. */
    public const LEAD_OPEN = ['new', 'contacted', 'inspection_scheduled', 'quoted'];

    public const LEAD_SOURCES = [
        'website' => 'Website',
        'phone' => 'Phone',
        'whatsapp' => 'WhatsApp',
        'walk_in' => 'Walk-in',
        'referral' => 'Referral',
    ];

    public const AGING = [
        'current' => 'Not yet due',
        '1_30' => '1–30 days',
        '31_60' => '31–60 days',
        '61_90' => '61–90 days',
        '90_plus' => '90+ days',
    ];

    /** How far back each period type looks by default, and the most it will ever show. */
    private const DEFAULT_SPAN = ['day' => 30, 'week' => 12, 'month' => 12];

    private const MAX_SPAN = ['day' => 366, 'week' => 104, 'month' => 60];

    public function currency(?string $value): string
    {
        $value = strtoupper((string) $value);

        return in_array($value, self::CURRENCIES, true) ? $value : 'USD';
    }

    public function period(?string $value): string
    {
        return in_array($value, self::PERIODS, true) ? $value : 'day';
    }

    /**
     * Sales (billed invoices) grouped by day, week or month.
     *
     * A sale is an invoice that has been sent to the customer (so drafts and
     * cancelled invoices never count), dated by the day it was issued.
     *
     * @return array<string, mixed>
     */
    public function sales(string $period, ?string $from, ?string $to, string $currency): array
    {
        [$start, $end] = $this->salesRange($period, $from, $to);

        $buckets = $this->buckets($period, $start, $end);
        $invoices = $this->billedInvoices($currency, $start, $end)->get(['created_at', 'amount', 'paid_amount', 'balance']);

        foreach ($invoices as $invoice) {
            $key = $this->bucketKey($period, CarbonImmutable::parse($invoice->created_at));
            if (! isset($buckets[$key])) {
                continue;
            }
            $buckets[$key]['invoices']++;
            $buckets[$key]['sales'] += (float) $invoice->amount;
            $buckets[$key]['collected'] += (float) $invoice->paid_amount;
            $buckets[$key]['outstanding'] += (float) $invoice->balance;
        }

        $rows = array_values(array_map(fn (array $b) => [
            ...$b,
            'sales' => round($b['sales'], 2),
            'collected' => round($b['collected'], 2),
            'outstanding' => round($b['outstanding'], 2),
        ], $buckets));

        $totals = [
            'invoices' => array_sum(array_column($rows, 'invoices')),
            'sales' => round(array_sum(array_column($rows, 'sales')), 2),
            'collected' => round(array_sum(array_column($rows, 'collected')), 2),
            'outstanding' => round(array_sum(array_column($rows, 'outstanding')), 2),
        ];

        // Compare with the same number of periods straight before this range.
        $count = count($rows);
        $previousEnd = $start->subDay()->endOfDay();
        $previousStart = $this->shift($period, $start, -$count);
        $previousSales = (float) $this->billedInvoices($currency, $previousStart, $previousEnd)->sum('amount');

        $best = collect($rows)->sortByDesc('sales')->first();

        return [
            'period' => $period,
            'currency' => $currency,
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'rows' => $rows,
            'totals' => $totals,
            'summary' => [
                'average' => $count > 0 ? round($totals['sales'] / $count, 2) : 0,
                'collectionRate' => $totals['sales'] > 0 ? round($totals['collected'] / $totals['sales'] * 100, 1) : 0,
                'previousSales' => round($previousSales, 2),
                'change' => $previousSales > 0 ? round(($totals['sales'] - $previousSales) / $previousSales * 100, 1) : null,
                'best' => $best && $best['sales'] > 0 ? ['label' => $best['label'], 'sales' => $best['sales']] : null,
            ],
            'columns' => [
                ['key' => 'label', 'label' => ucfirst($period === 'day' ? 'Day' : ($period === 'week' ? 'Week' : 'Month')), 'type' => 'text'],
                ['key' => 'invoices', 'label' => 'Invoices', 'type' => 'number'],
                ['key' => 'sales', 'label' => "Sales ($currency)", 'type' => 'money'],
                ['key' => 'collected', 'label' => "Collected ($currency)", 'type' => 'money'],
                ['key' => 'outstanding', 'label' => "Outstanding ($currency)", 'type' => 'money'],
            ],
            'title' => 'Sales per '.$period,
            'subtitle' => CarbonImmutable::parse($start)->format('j M Y').' – '.CarbonImmutable::parse($end)->format('j M Y').' · '.$currency,
        ];
    }

    /**
     * Invoices that have been sent but not fully paid, with how late each one is.
     *
     * @return array<string, mixed>
     */
    public function unpaidInvoices(string $currency, ?string $aging = null): array
    {
        $today = CarbonImmutable::today();
        $aging = array_key_exists((string) $aging, self::AGING) ? $aging : null;

        $all = Finance::query()
            ->where('type', 'invoice')
            ->where('currency', $currency)
            ->whereIn('status', self::UNPAID)
            ->where('balance', '>', 0)
            ->orderBy('due_date')
            ->orderBy('id')
            ->get(['id', 'invoice_number', 'title', 'recipient_name', 'recipient_email', 'amount', 'paid_amount', 'balance', 'due_date', 'status', 'created_at'])
            ->map(function (Finance $invoice) use ($today): array {
                $overdueDays = $invoice->due_date && $invoice->due_date->isBefore($today)
                    ? (int) $invoice->due_date->startOfDay()->diffInDays($today)
                    : 0;

                return [
                    'id' => $invoice->id,
                    'invoice_number' => $invoice->invoice_number,
                    'recipient' => $invoice->recipient_name ?: '—',
                    'title' => $invoice->title,
                    'issued' => $invoice->created_at?->toDateString(),
                    'due_date' => $invoice->due_date?->toDateString(),
                    'days_overdue' => $overdueDays,
                    'aging' => $this->agingBucket($overdueDays),
                    'amount' => (float) $invoice->amount,
                    'paid' => (float) $invoice->paid_amount,
                    'balance' => (float) $invoice->balance,
                    'status' => $overdueDays > 0 ? 'overdue' : $invoice->status,
                ];
            });

        $buckets = collect(self::AGING)->map(fn (string $label, string $key) => [
            'key' => $key,
            'label' => $label,
            'count' => $all->where('aging', $key)->count(),
            'amount' => round((float) $all->where('aging', $key)->sum('balance'), 2),
        ])->values()->all();

        $rows = ($aging ? $all->where('aging', $aging) : $all)->values();
        $overdue = $all->where('days_overdue', '>', 0);

        return [
            'currency' => $currency,
            'aging' => $aging,
            'rows' => $rows->all(),
            'buckets' => $buckets,
            'summary' => [
                'count' => $all->count(),
                'outstanding' => round((float) $all->sum('balance'), 2),
                'overdueCount' => $overdue->count(),
                'overdueAmount' => round((float) $overdue->sum('balance'), 2),
                'oldestDays' => (int) $all->max('days_overdue'),
                'partial' => $all->where('paid', '>', 0)->count(),
            ],
            'totals' => [
                'amount' => round((float) $rows->sum('amount'), 2),
                'paid' => round((float) $rows->sum('paid'), 2),
                'balance' => round((float) $rows->sum('balance'), 2),
            ],
            'columns' => [
                ['key' => 'invoice_number', 'label' => 'Invoice', 'type' => 'text'],
                ['key' => 'recipient', 'label' => 'Customer', 'type' => 'text'],
                ['key' => 'title', 'label' => 'Description', 'type' => 'text'],
                ['key' => 'issued', 'label' => 'Issued', 'type' => 'date'],
                ['key' => 'due_date', 'label' => 'Due', 'type' => 'date'],
                ['key' => 'days_overdue', 'label' => 'Days late', 'type' => 'number'],
                ['key' => 'amount', 'label' => "Amount ($currency)", 'type' => 'money'],
                ['key' => 'paid', 'label' => "Paid ($currency)", 'type' => 'money'],
                ['key' => 'balance', 'label' => "Balance ($currency)", 'type' => 'money'],
                ['key' => 'status', 'label' => 'Status', 'type' => 'text'],
            ],
            'title' => 'Unpaid invoices',
            'subtitle' => 'As of '.$today->format('j M Y').' · '.$currency.($aging ? ' · '.self::AGING[$aging] : ''),
        ];
    }

    /**
     * Quotations by outcome: sent (waiting), accepted and rejected.
     *
     * @return array<string, mixed>
     */
    public function quotations(string $currency, ?string $status = null, ?string $from = null, ?string $to = null): array
    {
        $status = in_array($status, self::QUOTE_STATUSES, true) ? $status : null;
        $start = $this->date($from)?->startOfDay();
        $end = $this->date($to)?->endOfDay();

        $quotes = Finance::query()
            ->where('type', 'quote')
            ->where('currency', $currency)
            ->whereIn('status', self::QUOTE_STATUSES)
            ->when($start, fn ($q) => $q->where('created_at', '>=', $start))
            ->when($end, fn ($q) => $q->where('created_at', '<=', $end))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['id', 'invoice_number', 'title', 'recipient_name', 'amount', 'due_date', 'status', 'created_at']);

        // A quote that was turned into an invoice shows which invoice it became.
        $converted = Finance::query()
            ->whereIn('source_quote_id', $quotes->pluck('id'))
            ->pluck('invoice_number', 'source_quote_id');

        $summary = collect(self::QUOTE_STATUSES)->mapWithKeys(fn (string $s) => [$s => [
            'count' => $quotes->where('status', $s)->count(),
            'value' => round((float) $quotes->where('status', $s)->sum('amount'), 2),
        ]])->all();

        $decided = $summary['accepted']['count'] + $summary['rejected']['count'];
        $decidedValue = $summary['accepted']['value'] + $summary['rejected']['value'];

        $rows = ($status ? $quotes->where('status', $status) : $quotes)->values()->map(fn (Finance $q): array => [
            'id' => $q->id,
            'quote_number' => $q->invoice_number,
            'recipient' => $q->recipient_name ?: '—',
            'title' => $q->title,
            'created' => $q->created_at?->toDateString(),
            'valid_until' => $q->due_date?->toDateString(),
            'amount' => (float) $q->amount,
            'status' => $q->status,
            'invoice' => $converted[$q->id] ?? null,
        ]);

        return [
            'currency' => $currency,
            'status' => $status,
            'from' => $start?->toDateString(),
            'to' => $end?->toDateString(),
            'rows' => $rows->all(),
            'summary' => [
                ...$summary,
                'total' => ['count' => $quotes->count(), 'value' => round((float) $quotes->sum('amount'), 2)],
                'winRate' => $decided > 0 ? round($summary['accepted']['count'] / $decided * 100, 1) : null,
                'valueWinRate' => $decidedValue > 0 ? round($summary['accepted']['value'] / $decidedValue * 100, 1) : null,
                'converted' => $quotes->where('status', 'accepted')->filter(fn (Finance $q) => isset($converted[$q->id]))->count(),
            ],
            'totals' => ['amount' => round((float) $rows->sum('amount'), 2)],
            'columns' => [
                ['key' => 'quote_number', 'label' => 'Quotation', 'type' => 'text'],
                ['key' => 'recipient', 'label' => 'Customer', 'type' => 'text'],
                ['key' => 'title', 'label' => 'Description', 'type' => 'text'],
                ['key' => 'created', 'label' => 'Created', 'type' => 'date'],
                ['key' => 'valid_until', 'label' => 'Valid until', 'type' => 'date'],
                ['key' => 'amount', 'label' => "Amount ($currency)", 'type' => 'money'],
                ['key' => 'status', 'label' => 'Status', 'type' => 'text'],
                ['key' => 'invoice', 'label' => 'Invoice', 'type' => 'text'],
            ],
            'title' => 'Quotations'.($status ? ' — '.ucfirst($status) : ''),
            'subtitle' => ($start || $end
                ? ($start?->format('j M Y') ?? 'Start').' – '.($end?->format('j M Y') ?? 'today')
                : 'All dates').' · '.$currency,
        ];
    }

    /**
     * Leads: where they come from, how far they get, and how many become jobs.
     *
     * The summary, pipeline, source and service breakdowns cover every lead in the
     * date range. The status and source filters only narrow the list below them.
     *
     * @return array<string, mixed>
     */
    public function leads(?string $status = null, ?string $source = null, ?string $from = null, ?string $to = null): array
    {
        $status = array_key_exists((string) $status, self::LEAD_STATUSES) ? $status : null;
        $source = array_key_exists((string) $source, self::LEAD_SOURCES) ? $source : null;
        $start = $this->date($from)?->startOfDay();
        $end = $this->date($to)?->endOfDay();

        $leads = Lead::query()
            ->with('customer:id,name')
            ->when($start, fn ($q) => $q->where('created_at', '>=', $start))
            ->when($end, fn ($q) => $q->where('created_at', '<=', $end))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get(['id', 'customer_id', 'source', 'service_category', 'title', 'status', 'estimated_value', 'created_at']);

        $value = fn (Collection $group): float => round((float) $group->sum('estimated_value'), 2);
        $rate = fn (int $part, int $whole): ?float => $whole > 0 ? round($part / $whole * 100, 1) : null;

        $total = $leads->count();
        $converted = $leads->where('status', 'converted');
        $open = $leads->whereIn('status', self::LEAD_OPEN);

        $stages = collect(self::LEAD_STATUSES)->map(fn (string $label, string $key) => [
            'key' => $key,
            'label' => $label,
            'count' => $leads->where('status', $key)->count(),
            'value' => $value($leads->where('status', $key)),
        ])->values()->all();

        $sources = collect(self::LEAD_SOURCES)->map(function (string $label, string $key) use ($leads, $value, $rate): array {
            $group = $leads->where('source', $key);
            $won = $group->where('status', 'converted')->count();

            return ['key' => $key, 'label' => $label, 'count' => $group->count(), 'converted' => $won, 'rate' => $rate($won, $group->count()), 'value' => $value($group)];
        })->filter(fn (array $row) => $row['count'] > 0)->sortByDesc('count')->values()->all();

        $services = $leads->groupBy('service_category')->map(function (Collection $group, string|int $category) use ($value, $rate): array {
            $won = $group->where('status', 'converted')->count();

            return ['label' => (string) $category !== '' ? (string) $category : 'Other', 'count' => $group->count(), 'converted' => $won, 'rate' => $rate($won, $group->count()), 'value' => $value($group)];
        })->sortByDesc('count')->take(8)->values()->all();

        // Leads created per month, and how many of those became jobs.
        $today = CarbonImmutable::today();
        $trendEnd = ($end && $end->isBefore($today) ? $end : $today)->startOfMonth();
        $trendStart = $start ? $start->startOfMonth() : $trendEnd->subMonthsNoOverflow(11);
        $earliest = $trendEnd->subMonthsNoOverflow(35);
        if ($trendStart->isBefore($earliest)) {
            $trendStart = $earliest;
        }
        $trend = [];
        for ($cursor = $trendStart; $cursor->lte($trendEnd); $cursor = $cursor->addMonthNoOverflow()) {
            $key = $cursor->format('Y-m');
            $month = $leads->filter(fn (Lead $l) => $l->created_at?->format('Y-m') === $key);
            $trend[] = [
                'key' => $key,
                'label' => $cursor->format('F Y'),
                'short' => $cursor->format('M y'),
                'leads' => $month->count(),
                'converted' => $month->where('status', 'converted')->count(),
            ];
        }

        $rows = $leads
            ->when($status, fn (Collection $c) => $c->where('status', $status))
            ->when($source, fn (Collection $c) => $c->where('source', $source))
            ->values()
            ->map(fn (Lead $l): array => [
                'id' => $l->id,
                'lead_number' => 'LEAD-'.str_pad((string) $l->id, 4, '0', STR_PAD_LEFT),
                'title' => $l->title,
                'customer' => $l->customer?->name ?: '—',
                'source' => $l->source,
                'source_label' => self::LEAD_SOURCES[$l->source] ?? ucfirst((string) $l->source),
                'service_category' => $l->service_category,
                'created' => $l->created_at?->toDateString(),
                'estimated_value' => $l->estimated_value === null ? null : (float) $l->estimated_value,
                'status' => $l->status,
            ]);

        return [
            'status' => $status,
            'source' => $source,
            'from' => $start?->toDateString(),
            'to' => $end?->toDateString(),
            'rows' => $rows->all(),
            'summary' => [
                'total' => $total,
                'open' => $open->count(),
                'openValue' => $value($open),
                'converted' => $converted->count(),
                'convertedValue' => $value($converted),
                'closed' => $leads->where('status', 'closed')->count(),
                'conversionRate' => $rate($converted->count(), $total),
            ],
            'stages' => $stages,
            'sources' => $sources,
            'services' => $services,
            'trend' => $trend,
            'totals' => ['estimated_value' => round((float) $rows->sum('estimated_value'), 2)],
            'columns' => [
                ['key' => 'lead_number', 'label' => 'Lead', 'type' => 'text'],
                ['key' => 'title', 'label' => 'Title', 'type' => 'text'],
                ['key' => 'customer', 'label' => 'Customer', 'type' => 'text'],
                ['key' => 'source_label', 'label' => 'Source', 'type' => 'text'],
                ['key' => 'service_category', 'label' => 'Service', 'type' => 'text'],
                ['key' => 'created', 'label' => 'Created', 'type' => 'date'],
                ['key' => 'estimated_value', 'label' => 'Est. value (USD)', 'type' => 'money'],
                ['key' => 'status', 'label' => 'Status', 'type' => 'text'],
            ],
            'title' => 'Leads'.($status ? ' — '.self::LEAD_STATUSES[$status] : '').($source ? ' · '.self::LEAD_SOURCES[$source] : ''),
            'subtitle' => ($start || $end
                ? ($start?->format('j M Y') ?? 'Start').' – '.($end?->format('j M Y') ?? 'today')
                : 'All dates'),
        ];
    }

    /** @return \Illuminate\Database\Eloquent\Builder<Finance> */
    private function billedInvoices(string $currency, CarbonImmutable $start, CarbonImmutable $end)
    {
        return Finance::query()
            ->where('type', 'invoice')
            ->where('currency', $currency)
            ->whereIn('status', FinanceReport::BILLED)
            ->whereBetween('created_at', [$start, $end]);
    }

    /** The first and last day shown, snapped to whole days, weeks (Mon–Sun) or months. */
    private function salesRange(string $period, ?string $from, ?string $to): array
    {
        $today = CarbonImmutable::today();
        $end = $this->date($to) ?? $today;
        if ($end->isFuture()) {
            $end = $today;
        }

        $start = $this->date($from) ?? $this->shift($period, $this->snapStart($period, $end), -(self::DEFAULT_SPAN[$period] - 1));
        if ($start->isAfter($end)) {
            $start = $end;
        }

        $start = $this->snapStart($period, $start);
        $end = $this->snapEnd($period, $end);

        // Never draw more bars than the page can show.
        $earliest = $this->shift($period, $this->snapStart($period, $end), -(self::MAX_SPAN[$period] - 1));
        if ($start->isBefore($earliest)) {
            $start = $earliest;
        }

        return [$start->startOfDay(), $end->endOfDay()];
    }

    private function snapStart(string $period, CarbonImmutable $date): CarbonImmutable
    {
        return match ($period) {
            'week' => $date->startOfWeek(),
            'month' => $date->startOfMonth(),
            default => $date->startOfDay(),
        };
    }

    private function snapEnd(string $period, CarbonImmutable $date): CarbonImmutable
    {
        return match ($period) {
            'week' => $date->endOfWeek(),
            'month' => $date->endOfMonth(),
            default => $date->endOfDay(),
        };
    }

    private function shift(string $period, CarbonImmutable $date, int $steps): CarbonImmutable
    {
        return match ($period) {
            'week' => $date->addWeeks($steps),
            'month' => $date->addMonthsNoOverflow($steps),
            default => $date->addDays($steps),
        };
    }

    private function bucketKey(string $period, CarbonImmutable $date): string
    {
        return match ($period) {
            'week' => $date->startOfWeek()->toDateString(),
            'month' => $date->format('Y-m'),
            default => $date->toDateString(),
        };
    }

    private function bucketLabel(string $period, CarbonImmutable $start): string
    {
        return match ($period) {
            'week' => $start->format('j M').' – '.$start->endOfWeek()->format('j M Y'),
            'month' => $start->format('F Y'),
            default => $start->format('D, j M Y'),
        };
    }

    /** @return array<string, array<string, mixed>> Every period in range, including the empty ones. */
    private function buckets(string $period, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $buckets = [];
        for ($cursor = $this->snapStart($period, $start); $cursor->lte($end); $cursor = $this->shift($period, $cursor, 1)) {
            $key = $this->bucketKey($period, $cursor);
            $buckets[$key] = [
                'key' => $key,
                'label' => $this->bucketLabel($period, $cursor),
                'short' => match ($period) {
                    'week' => $cursor->format('j M'),
                    'month' => $cursor->format('M y'),
                    default => $cursor->format('j M'),
                },
                'invoices' => 0,
                'sales' => 0.0,
                'collected' => 0.0,
                'outstanding' => 0.0,
            ];
        }

        return $buckets;
    }

    private function agingBucket(int $overdueDays): string
    {
        return match (true) {
            $overdueDays <= 0 => 'current',
            $overdueDays <= 30 => '1_30',
            $overdueDays <= 60 => '31_60',
            $overdueDays <= 90 => '61_90',
            default => '90_plus',
        };
    }

    private function date(?string $value): ?CarbonImmutable
    {
        if (! $value || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }
    }
}
