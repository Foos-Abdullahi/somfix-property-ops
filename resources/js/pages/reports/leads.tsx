import { Head, Link } from '@inertiajs/react';
import {
    CheckCircle2,
    Filter,
    Search,
    Target,
    Users,
    XCircle,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { formatDate } from '@/components/finance/format';
import {
    EmptyState,
    FilterSelect,
    KpiGrid,
    PageHeader,
    Panel,
    StatusBadge,
} from '@/components/finance/kit';
import {
    DateRange,
    ExportButtons,
    money,
    visit,
} from '@/components/reports/report-kit';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

type Row = {
    id: number;
    lead_number: string;
    title: string;
    customer: string;
    source: string;
    source_label: string;
    service_category: string;
    created: string | null;
    estimated_value: number | null;
    status: string;
};
type Stage = { key: string; label: string; count: number; value: number };
type Breakdown = {
    label: string;
    count: number;
    converted: number;
    rate: number | null;
    value: number;
};
type Trend = {
    key: string;
    label: string;
    short: string;
    leads: number;
    converted: number;
};

type Props = {
    status: string | null;
    source: string | null;
    from: string | null;
    to: string | null;
    rows: Row[];
    summary: {
        total: number;
        open: number;
        openValue: number;
        converted: number;
        convertedValue: number;
        closed: number;
        conversionRate: number | null;
    };
    stages: Stage[];
    sources: (Breakdown & { key: string })[];
    services: Breakdown[];
    trend: Trend[];
    totals: { estimated_value: number };
};

const PATH = '/reports/leads';
const USD = 'USD';
const SOURCE_OPTIONS = [
    { value: 'website', label: 'Website' },
    { value: 'phone', label: 'Phone' },
    { value: 'whatsapp', label: 'WhatsApp' },
    { value: 'walk_in', label: 'Walk-in' },
    { value: 'referral', label: 'Referral' },
];
const STAGE_BAR: Record<string, string> = {
    new: 'bg-sky-500',
    contacted: 'bg-sky-400',
    inspection_scheduled: 'bg-violet-500',
    quoted: 'bg-amber-500',
    converted: 'bg-emerald-500',
    closed: 'bg-slate-400',
};

const rateText = (rate: number | null) => (rate === null ? '—' : `${rate}%`);

export default function LeadsReport({
    status,
    source,
    from,
    to,
    rows,
    summary,
    stages,
    sources,
    services,
    trend,
    totals,
}: Props) {
    const [query, setQuery] = useState('');
    const params = { status, source, from, to };
    const go = (next: Partial<typeof params>) =>
        visit(PATH, { ...params, ...next });
    const hasDates = Boolean(from || to);
    const filtered = useMemo(() => {
        const q = query.trim().toLowerCase();

        return q
            ? rows.filter((r) =>
                  [r.lead_number, r.title, r.customer, r.service_category].some(
                      (v) => v.toLowerCase().includes(q),
                  ),
              )
            : rows;
    }, [rows, query]);
    const maxStage = Math.max(1, ...stages.map((s) => s.count));
    const maxTrend = Math.max(1, ...trend.map((t) => t.leads));
    const tabs = [
        { key: null, label: 'All', count: summary.total },
        ...stages.map((s) => ({
            key: s.key as string | null,
            label: s.label,
            count: s.count,
        })),
    ];

    return (
        <>
            <Head title="Leads report — SOMFIX" />
            <div className="mx-auto flex w-full max-w-[1440px] flex-col gap-5 p-4 md:p-6">
                <PageHeader
                    title="Leads report"
                    icon={Target}
                    description="Where your leads come from, how far they get, and how many turn into jobs."
                    actions={<ExportButtons path={PATH} params={params} />}
                />

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <DateRange
                        key={`${from}-${to}`}
                        from={from}
                        to={to}
                        resettable={hasDates}
                        onChange={(f, t) => go({ from: f, to: t })}
                        onReset={() => go({ from: null, to: null })}
                    />
                    <FilterSelect
                        label="Source"
                        value={source ?? 'all'}
                        onChange={(v) => go({ source: v === 'all' ? null : v })}
                        options={SOURCE_OPTIONS}
                    />
                </div>

                <KpiGrid
                    items={[
                        {
                            title: 'Total leads',
                            value: summary.total,
                            format: 'number',
                            icon: Users,
                            tone: 'primary',
                            hint: hasDates
                                ? 'Created in this date range'
                                : 'All time',
                        },
                        {
                            title: 'Open pipeline',
                            value: summary.open,
                            format: 'number',
                            icon: Filter,
                            tone: 'info',
                            hint: `${money(summary.openValue, USD, true)} estimated`,
                        },
                        {
                            title: 'Converted to jobs',
                            value: summary.converted,
                            format: 'number',
                            icon: CheckCircle2,
                            tone: 'success',
                            hint: `${rateText(summary.conversionRate)} conversion · ${money(summary.convertedValue, USD, true)}`,
                        },
                        {
                            title: 'Closed, no job',
                            value: summary.closed,
                            format: 'number',
                            icon: XCircle,
                            tone: 'neutral',
                            hint: 'Lost or not pursued',
                        },
                    ]}
                />

                <div className="grid gap-5 lg:grid-cols-2">
                    <Panel
                        title="Pipeline"
                        description="Where every lead is right now. Click a stage to list those leads."
                    >
                        {summary.total === 0 ? (
                            <EmptyState
                                icon={Users}
                                title="No leads in this range"
                                description="Add a lead, or widen the dates."
                            />
                        ) : (
                            <ul className="space-y-3">
                                {stages.map((s) => (
                                    <li key={s.key}>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                go({
                                                    status:
                                                        status === s.key
                                                            ? null
                                                            : s.key,
                                                })
                                            }
                                            aria-pressed={status === s.key}
                                            className="group block w-full text-left focus-visible:outline-none"
                                        >
                                            <div className="flex items-baseline justify-between gap-2 text-sm">
                                                <span
                                                    className={cn(
                                                        'font-medium group-hover:text-primary group-focus-visible:underline',
                                                        status === s.key &&
                                                            'text-primary',
                                                    )}
                                                >
                                                    {s.label}
                                                </span>
                                                <span className="text-xs text-muted-foreground tabular-nums">
                                                    <strong className="text-sm font-semibold text-foreground">
                                                        {s.count}
                                                    </strong>{' '}
                                                    ·{' '}
                                                    {money(s.value, USD, true)}
                                                </span>
                                            </div>
                                            <div className="mt-1 h-2 overflow-hidden rounded-full bg-muted">
                                                <div
                                                    className={cn(
                                                        'fin-grow-x h-full rounded-full',
                                                        STAGE_BAR[s.key] ??
                                                            'bg-primary',
                                                    )}
                                                    style={{
                                                        width: `${(s.count / maxStage) * 100}%`,
                                                    }}
                                                />
                                            </div>
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>

                    <Panel
                        title="Leads per month"
                        description="New leads, and how many of them became jobs."
                    >
                        {summary.total === 0 ? (
                            <EmptyState
                                icon={Target}
                                title="Nothing to chart yet"
                            />
                        ) : (
                            <>
                                <div
                                    className="flex h-44 items-end gap-1.5"
                                    role="img"
                                    aria-label="Leads created per month"
                                >
                                    {trend.map((t) => (
                                        <div
                                            key={t.key}
                                            className="group relative flex h-full min-w-0 flex-1 flex-col justify-end"
                                            title={`${t.label}: ${t.leads} leads, ${t.converted} converted`}
                                        >
                                            <div
                                                className="relative w-full rounded-t bg-sky-500/70 transition group-hover:bg-sky-500"
                                                style={{
                                                    height: `${(t.leads / maxTrend) * 100}%`,
                                                    minHeight: t.leads ? 3 : 0,
                                                }}
                                            >
                                                <div
                                                    className="absolute inset-x-0 bottom-0 rounded-t bg-emerald-500"
                                                    style={{
                                                        height: t.leads
                                                            ? `${(t.converted / t.leads) * 100}%`
                                                            : 0,
                                                    }}
                                                />
                                            </div>
                                        </div>
                                    ))}
                                </div>
                                <div className="mt-1 flex gap-1.5">
                                    {trend.map((t, i) => (
                                        <span
                                            key={t.key}
                                            className="min-w-0 flex-1 truncate text-center text-[10px] text-muted-foreground"
                                        >
                                            {trend.length <= 12 ||
                                            i % Math.ceil(trend.length / 12) ===
                                                0
                                                ? t.short
                                                : ''}
                                        </span>
                                    ))}
                                </div>
                                <div className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                                    <span className="inline-flex items-center gap-1.5">
                                        <span className="size-2.5 rounded-sm bg-sky-500/70" />
                                        Leads
                                    </span>
                                    <span className="inline-flex items-center gap-1.5">
                                        <span className="size-2.5 rounded-sm bg-emerald-500" />
                                        Converted
                                    </span>
                                </div>
                            </>
                        )}
                    </Panel>

                    <Panel
                        flush
                        title="By source"
                        description="Which channels bring in leads that turn into work."
                    >
                        <BreakdownTable
                            rows={sources}
                            first="Source"
                            empty="No leads yet"
                        />
                    </Panel>
                    <Panel
                        flush
                        title="By service"
                        description="Top services people ask about."
                    >
                        <BreakdownTable
                            rows={services}
                            first="Service"
                            empty="No leads yet"
                        />
                    </Panel>
                </div>

                <Panel
                    flush
                    title="Leads"
                    action={
                        <div className="relative">
                            <Search className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                                placeholder="Search lead or customer"
                                aria-label="Search leads"
                                className="h-8 w-56 pl-8 text-xs"
                            />
                        </div>
                    }
                >
                    <div
                        role="tablist"
                        aria-label="Lead status"
                        className="flex gap-1 overflow-x-auto border-b border-border/60 px-3 pt-2"
                    >
                        {tabs.map((t) => (
                            <button
                                key={t.label}
                                type="button"
                                role="tab"
                                aria-selected={status === t.key}
                                onClick={() => go({ status: t.key })}
                                className={cn(
                                    '-mb-px flex items-center gap-1.5 border-b-2 px-3 py-2 text-sm font-medium whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                    status === t.key
                                        ? 'border-primary text-foreground'
                                        : 'border-transparent text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {t.label}
                                <span className="rounded-full bg-muted px-1.5 text-[11px] tabular-nums">
                                    {t.count}
                                </span>
                            </button>
                        ))}
                    </div>

                    {filtered.length === 0 ? (
                        <EmptyState
                            icon={Users}
                            title="No leads found"
                            description={
                                hasDates || status || source
                                    ? 'Try another status or source, or widen the dates.'
                                    : 'Leads you add will show up here.'
                            }
                        />
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[920px] border-collapse text-sm">
                                <thead>
                                    <tr className="border-b text-xs text-muted-foreground">
                                        <th className="py-2 pl-4 text-left font-medium">
                                            Lead
                                        </th>
                                        <th className="px-3 py-2 text-left font-medium">
                                            Customer
                                        </th>
                                        <th className="px-3 py-2 text-left font-medium">
                                            Source
                                        </th>
                                        <th className="px-3 py-2 text-left font-medium">
                                            Service
                                        </th>
                                        <th className="px-3 py-2 text-left font-medium">
                                            Created
                                        </th>
                                        <th className="px-3 py-2 text-right font-medium">
                                            Est. value
                                        </th>
                                        <th className="py-2 pr-4 pl-3 text-left font-medium">
                                            Status
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {filtered.map((r) => (
                                        <tr
                                            key={r.id}
                                            className="border-b border-border/60 hover:bg-muted/40"
                                        >
                                            <td className="py-2 pl-4">
                                                <Link
                                                    href={`/sales/leads/${r.id}`}
                                                    className="font-medium text-primary hover:underline"
                                                >
                                                    {r.lead_number}
                                                </Link>
                                                <p className="max-w-56 truncate text-xs text-muted-foreground">
                                                    {r.title}
                                                </p>
                                            </td>
                                            <td className="px-3 py-2">
                                                {r.customer}
                                            </td>
                                            <td className="px-3 py-2">
                                                {r.source_label}
                                            </td>
                                            <td className="px-3 py-2">
                                                {r.service_category}
                                            </td>
                                            <td className="px-3 py-2 whitespace-nowrap">
                                                {formatDate(r.created)}
                                            </td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {r.estimated_value === null
                                                    ? '—'
                                                    : money(
                                                          r.estimated_value,
                                                          USD,
                                                      )}
                                            </td>
                                            <td className="py-2 pr-4 pl-3">
                                                <StatusBadge
                                                    status={r.status}
                                                />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                                <tfoot>
                                    <tr className="bg-muted/50 font-semibold">
                                        <td className="py-2.5 pl-4" colSpan={5}>
                                            Total · {filtered.length} lead
                                            {filtered.length === 1 ? '' : 's'}
                                        </td>
                                        <td className="px-3 py-2.5 text-right tabular-nums">
                                            {money(
                                                query
                                                    ? filtered.reduce(
                                                          (s, r) =>
                                                              s +
                                                              (r.estimated_value ??
                                                                  0),
                                                          0,
                                                      )
                                                    : totals.estimated_value,
                                                USD,
                                            )}
                                        </td>
                                        <td />
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    )}
                </Panel>
            </div>
        </>
    );
}

function BreakdownTable({
    rows,
    first,
    empty,
}: {
    rows: Breakdown[];
    first: string;
    empty: string;
}) {
    if (rows.length === 0) {
        return <EmptyState icon={Users} title={empty} />;
    }

    return (
        <div className="overflow-x-auto">
            <table className="w-full min-w-[420px] border-collapse text-sm">
                <thead>
                    <tr className="border-b text-xs text-muted-foreground">
                        <th className="py-2 pl-4 text-left font-medium">
                            {first}
                        </th>
                        <th className="px-3 py-2 text-right font-medium">
                            Leads
                        </th>
                        <th className="px-3 py-2 text-right font-medium">
                            Converted
                        </th>
                        <th className="px-3 py-2 text-right font-medium">
                            Rate
                        </th>
                        <th className="py-2 pr-4 pl-3 text-right font-medium">
                            Est. value
                        </th>
                    </tr>
                </thead>
                <tbody>
                    {rows.map((r) => (
                        <tr
                            key={r.label}
                            className="border-b border-border/60 last:border-0 hover:bg-muted/40"
                        >
                            <td className="py-2 pl-4 font-medium">{r.label}</td>
                            <td className="px-3 py-2 text-right tabular-nums">
                                {r.count}
                            </td>
                            <td className="px-3 py-2 text-right tabular-nums">
                                {r.converted}
                            </td>
                            <td className="px-3 py-2 text-right tabular-nums">
                                {rateText(r.rate)}
                            </td>
                            <td className="py-2 pr-4 pl-3 text-right tabular-nums">
                                {money(r.value, USD)}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

LeadsReport.layout = (): { breadcrumbs: BreadcrumbItem[] } => ({
    breadcrumbs: [
        { title: 'Reports', href: '/reports' },
        { title: 'Leads', href: PATH },
    ],
});
