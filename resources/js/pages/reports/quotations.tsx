import { Head, Link } from '@inertiajs/react';
import {
    CheckCircle2,
    FileText,
    Percent,
    Search,
    Send,
    XCircle,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { formatDate } from '@/components/finance/format';
import {
    EmptyState,
    KpiGrid,
    PageHeader,
    Panel,
    StatusBadge,
} from '@/components/finance/kit';
import { Input } from '@/components/ui/input';
import {
    CurrencyToggle,
    DateRange,
    ExportButtons,
    money,
    visit,
} from '@/components/reports/report-kit';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

type Status = 'sent' | 'accepted' | 'rejected';
type Row = {
    id: number;
    quote_number: string;
    recipient: string;
    title: string;
    created: string | null;
    valid_until: string | null;
    amount: number;
    status: Status;
    invoice: string | null;
};
type Stat = { count: number; value: number };

type Props = {
    currency: string;
    status: Status | null;
    from: string | null;
    to: string | null;
    rows: Row[];
    summary: Record<Status, Stat> & {
        total: Stat;
        winRate: number | null;
        valueWinRate: number | null;
        converted: number;
    };
    totals: { amount: number };
};

const PATH = '/reports/quotations';
const SEGMENTS: { key: Status; label: string; bar: string }[] = [
    { key: 'accepted', label: 'Accepted', bar: 'bg-emerald-500' },
    { key: 'sent', label: 'Sent (waiting)', bar: 'bg-sky-500' },
    { key: 'rejected', label: 'Rejected', bar: 'bg-red-500' },
];

export default function QuotationsReport({
    currency,
    status,
    from,
    to,
    rows,
    summary,
}: Props) {
    const [query, setQuery] = useState('');
    const params = { currency, status, from, to };
    const go = (next: Partial<typeof params>) =>
        visit(PATH, { ...params, ...next });
    const hasDates = Boolean(from || to);
    const filtered = useMemo(() => {
        const q = query.trim().toLowerCase();

        return q
            ? rows.filter((r) =>
                  [r.quote_number, r.recipient, r.title].some((v) =>
                      v.toLowerCase().includes(q),
                  ),
              )
            : rows;
    }, [rows, query]);
    const tabs: { key: Status | null; label: string; count: number }[] = [
        { key: null, label: 'All', count: summary.total.count },
        { key: 'sent', label: 'Sent', count: summary.sent.count },
        { key: 'accepted', label: 'Accepted', count: summary.accepted.count },
        { key: 'rejected', label: 'Rejected', count: summary.rejected.count },
    ];
    const decided = summary.accepted.count + summary.rejected.count;

    return (
        <>
            <Head title="Quotations report — SOMFIX" />
            <div className="mx-auto flex w-full max-w-[1440px] flex-col gap-5 p-4 md:p-6">
                <PageHeader
                    title="Quotations report"
                    icon={FileText}
                    description="Quotations that were sent, accepted or rejected. Drafts and expired quotes are left out."
                    actions={
                        <>
                            <CurrencyToggle
                                value={currency}
                                onChange={(v) => go({ currency: v })}
                            />
                            <ExportButtons path={PATH} params={params} />
                        </>
                    }
                />

                <DateRange
                    key={`${from}-${to}`}
                    from={from}
                    to={to}
                    resettable={hasDates}
                    onChange={(f, t) => go({ from: f, to: t })}
                    onReset={() => go({ from: null, to: null })}
                />

                <KpiGrid
                    items={[
                        {
                            title: 'Sent · waiting',
                            value: summary.sent.count,
                            format: 'number',
                            icon: Send,
                            tone: 'info',
                            hint: `${money(summary.sent.value, currency, true)} awaiting a decision`,
                        },
                        {
                            title: 'Accepted',
                            value: summary.accepted.count,
                            format: 'number',
                            icon: CheckCircle2,
                            tone: 'success',
                            hint: `${money(summary.accepted.value, currency, true)} · ${summary.converted} turned into invoices`,
                        },
                        {
                            title: 'Rejected',
                            value: summary.rejected.count,
                            format: 'number',
                            icon: XCircle,
                            tone: 'danger',
                            hint: `${money(summary.rejected.value, currency, true)} lost`,
                        },
                        {
                            title: 'Win rate',
                            value: summary.winRate ?? 0,
                            format: 'percent',
                            icon: Percent,
                            tone: 'primary',
                            hint:
                                decided > 0
                                    ? `${summary.accepted.count} of ${decided} decided quotes`
                                    : 'No quote has been decided yet',
                        },
                    ]}
                />

                {summary.total.count > 0 && (
                    <Panel
                        title="Where your quotations stand"
                        description={`${summary.total.count} quotations · ${money(summary.total.value, currency)} quoted`}
                    >
                        <div
                            className="flex h-3 w-full overflow-hidden rounded-full bg-muted"
                            role="img"
                            aria-label="Share of quotations by outcome"
                        >
                            {SEGMENTS.map((s) => (
                                <div
                                    key={s.key}
                                    className={cn(
                                        'h-full transition-all',
                                        s.bar,
                                    )}
                                    style={{
                                        width: `${(summary[s.key].count / summary.total.count) * 100}%`,
                                    }}
                                    title={`${s.label}: ${summary[s.key].count}`}
                                />
                            ))}
                        </div>
                        <div className="mt-3 flex flex-wrap gap-x-6 gap-y-1.5 text-xs text-muted-foreground">
                            {SEGMENTS.map((s) => (
                                <span
                                    key={s.key}
                                    className="inline-flex items-center gap-1.5"
                                >
                                    <span
                                        className={cn(
                                            'size-2.5 rounded-sm',
                                            s.bar,
                                        )}
                                    />
                                    {s.label}:{' '}
                                    <strong className="font-semibold text-foreground">
                                        {summary[s.key].count}
                                    </strong>{' '}
                                    · {money(summary[s.key].value, currency)}
                                </span>
                            ))}
                        </div>
                    </Panel>
                )}

                <Panel
                    flush
                    title="Quotations"
                    action={
                        <div className="relative">
                            <Search className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                                placeholder="Search quote or customer"
                                aria-label="Search quotations"
                                className="h-8 w-56 pl-8 text-xs"
                            />
                        </div>
                    }
                >
                    <div
                        role="tablist"
                        aria-label="Quotation status"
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
                            icon={FileText}
                            title="No quotations found"
                            description={
                                hasDates || status
                                    ? 'Try another status or widen the dates.'
                                    : 'Quotations you send will show up here.'
                            }
                        />
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[860px] border-collapse text-sm">
                                <thead>
                                    <tr className="border-b text-xs text-muted-foreground">
                                        <th className="py-2 pl-4 text-left font-medium">
                                            Quotation
                                        </th>
                                        <th className="px-3 py-2 text-left font-medium">
                                            Customer
                                        </th>
                                        <th className="px-3 py-2 text-left font-medium">
                                            Created
                                        </th>
                                        <th className="px-3 py-2 text-left font-medium">
                                            Valid until
                                        </th>
                                        <th className="px-3 py-2 text-right font-medium">
                                            Amount
                                        </th>
                                        <th className="px-3 py-2 text-left font-medium">
                                            Status
                                        </th>
                                        <th className="py-2 pr-4 pl-3 text-left font-medium">
                                            Invoice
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
                                                    href={`/finance/quotations/${r.id}`}
                                                    className="font-medium text-primary hover:underline"
                                                >
                                                    {r.quote_number}
                                                </Link>
                                                <p className="max-w-56 truncate text-xs text-muted-foreground">
                                                    {r.title}
                                                </p>
                                            </td>
                                            <td className="px-3 py-2">
                                                {r.recipient}
                                            </td>
                                            <td className="px-3 py-2 whitespace-nowrap">
                                                {formatDate(r.created)}
                                            </td>
                                            <td className="px-3 py-2 whitespace-nowrap">
                                                {formatDate(r.valid_until)}
                                            </td>
                                            <td className="px-3 py-2 text-right font-semibold tabular-nums">
                                                {money(r.amount, currency)}
                                            </td>
                                            <td className="px-3 py-2">
                                                <StatusBadge
                                                    status={r.status}
                                                />
                                            </td>
                                            <td className="py-2 pr-4 pl-3 text-muted-foreground">
                                                {r.invoice ?? '—'}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                                <tfoot>
                                    <tr className="bg-muted/50 font-semibold">
                                        <td className="py-2.5 pl-4" colSpan={4}>
                                            Total · {filtered.length} quotation
                                            {filtered.length === 1 ? '' : 's'}
                                        </td>
                                        <td className="px-3 py-2.5 text-right tabular-nums">
                                            {money(
                                                filtered.reduce(
                                                    (s, r) => s + r.amount,
                                                    0,
                                                ),
                                                currency,
                                            )}
                                        </td>
                                        <td colSpan={2} />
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

QuotationsReport.layout = (): { breadcrumbs: BreadcrumbItem[] } => ({
    breadcrumbs: [
        { title: 'Reports', href: '/reports' },
        { title: 'Quotations', href: PATH },
    ],
});
