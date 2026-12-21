import { Head, Link } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    Clock,
    FileWarning,
    Search,
    Wallet,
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
    ExportButtons,
    money,
    visit,
} from '@/components/reports/report-kit';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

type Row = {
    id: number;
    invoice_number: string;
    recipient: string;
    title: string;
    issued: string | null;
    due_date: string | null;
    days_overdue: number;
    aging: string;
    amount: number;
    paid: number;
    balance: number;
    status: string;
};
type Bucket = { key: string; label: string; count: number; amount: number };

type Props = {
    currency: string;
    aging: string | null;
    rows: Row[];
    buckets: Bucket[];
    summary: {
        count: number;
        outstanding: number;
        overdueCount: number;
        overdueAmount: number;
        oldestDays: number;
        partial: number;
    };
    totals: { amount: number; paid: number; balance: number };
};

const PATH = '/reports/unpaid-invoices';
const bucketTone: Record<string, string> = {
    current: 'border-emerald-500/30 bg-emerald-500/5',
    '1_30': 'border-amber-500/30 bg-amber-500/5',
    '31_60': 'border-orange-500/30 bg-orange-500/5',
    '61_90': 'border-red-500/30 bg-red-500/5',
    '90_plus': 'border-red-700/40 bg-red-700/5',
};

export default function UnpaidInvoices({
    currency,
    aging,
    rows,
    buckets,
    summary,
    totals,
}: Props) {
    const [query, setQuery] = useState('');
    const go = (next: { currency?: string; aging?: string | null }) =>
        visit(PATH, { currency, aging, ...next });
    const filtered = useMemo(() => {
        const q = query.trim().toLowerCase();

        return q
            ? rows.filter((r) =>
                  [r.invoice_number, r.recipient, r.title].some((v) =>
                      v.toLowerCase().includes(q),
                  ),
              )
            : rows;
    }, [rows, query]);
    const shownBalance = filtered.reduce((s, r) => s + r.balance, 0);

    return (
        <>
            <Head title="Unpaid invoices — SOMFIX" />
            <div className="mx-auto flex w-full max-w-[1440px] flex-col gap-5 p-4 md:p-6">
                <PageHeader
                    title="Unpaid invoices"
                    icon={FileWarning}
                    description="Every invoice that has been sent but not paid in full, oldest first, so you know who to chase."
                    actions={
                        <>
                            <CurrencyToggle
                                value={currency}
                                onChange={(v) =>
                                    go({ currency: v, aging: null })
                                }
                            />
                            <ExportButtons
                                path={PATH}
                                params={{ currency, aging }}
                            />
                        </>
                    }
                />

                <KpiGrid
                    items={[
                        {
                            title: 'Total unpaid',
                            value: summary.outstanding,
                            icon: Wallet,
                            tone: 'primary',
                            hint: `${summary.count} invoice${summary.count === 1 ? '' : 's'}`,
                        },
                        {
                            title: 'Overdue',
                            value: summary.overdueAmount,
                            icon: AlertTriangle,
                            tone: 'danger',
                            hint: `${summary.overdueCount} past due date`,
                        },
                        {
                            title: 'Partly paid',
                            value: summary.partial,
                            format: 'number',
                            icon: Clock,
                            tone: 'warning',
                            hint: 'Customer paid some, balance remains',
                        },
                        {
                            title: 'Oldest overdue',
                            value: summary.oldestDays,
                            format: 'number',
                            icon: FileWarning,
                            tone: summary.oldestDays > 60 ? 'danger' : 'info',
                            hint: 'days past due date',
                        },
                    ]}
                />

                <Panel
                    title="How late are they?"
                    description="Click a group to list only those invoices."
                >
                    <div className="grid gap-2 sm:grid-cols-3 lg:grid-cols-6">
                        <button
                            type="button"
                            onClick={() => go({ aging: null })}
                            aria-pressed={!aging}
                            className={cn(
                                'rounded-lg border p-3 text-left transition hover:shadow-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                !aging
                                    ? 'border-primary bg-primary/10'
                                    : 'border-border/70',
                            )}
                        >
                            <p className="text-[11px] font-medium tracking-wider text-muted-foreground uppercase">
                                All unpaid
                            </p>
                            <p className="mt-1 text-lg font-semibold tabular-nums">
                                {money(summary.outstanding, currency, true)}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {summary.count} invoices
                            </p>
                        </button>
                        {buckets.map((b) => (
                            <button
                                key={b.key}
                                type="button"
                                onClick={() =>
                                    go({
                                        aging: aging === b.key ? null : b.key,
                                    })
                                }
                                aria-pressed={aging === b.key}
                                disabled={b.count === 0}
                                className={cn(
                                    'rounded-lg border p-3 text-left transition hover:shadow-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-default disabled:opacity-50 disabled:hover:shadow-none',
                                    bucketTone[b.key],
                                    aging === b.key && 'ring-2 ring-primary',
                                )}
                            >
                                <p className="text-[11px] font-medium tracking-wider text-muted-foreground uppercase">
                                    {b.label}
                                </p>
                                <p className="mt-1 text-lg font-semibold tabular-nums">
                                    {money(b.amount, currency, true)}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {b.count} invoice{b.count === 1 ? '' : 's'}
                                </p>
                            </button>
                        ))}
                    </div>
                </Panel>

                <Panel
                    flush
                    title={
                        aging
                            ? `Unpaid invoices · ${buckets.find((b) => b.key === aging)?.label}`
                            : 'Unpaid invoices'
                    }
                    action={
                        <div className="relative">
                            <Search className="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                                placeholder="Search invoice or customer"
                                aria-label="Search unpaid invoices"
                                className="h-8 w-56 pl-8 text-xs"
                            />
                        </div>
                    }
                >
                    {filtered.length === 0 ? (
                        <EmptyState
                            icon={CheckCircle2}
                            title={
                                rows.length === 0 && !aging
                                    ? 'Nothing unpaid'
                                    : 'No invoices match'
                            }
                            description={
                                rows.length === 0 && !aging
                                    ? `Every sent ${currency} invoice has been paid.`
                                    : 'Try a different group or search.'
                            }
                        />
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[960px] border-collapse text-sm">
                                <thead>
                                    <tr className="border-b text-xs text-muted-foreground">
                                        <th className="py-2 pl-4 text-left font-medium">
                                            Invoice
                                        </th>
                                        <th className="px-3 py-2 text-left font-medium">
                                            Customer
                                        </th>
                                        <th className="px-3 py-2 text-left font-medium">
                                            Issued
                                        </th>
                                        <th className="px-3 py-2 text-left font-medium">
                                            Due
                                        </th>
                                        <th className="px-3 py-2 text-right font-medium">
                                            Days late
                                        </th>
                                        <th className="px-3 py-2 text-right font-medium">
                                            Amount
                                        </th>
                                        <th className="px-3 py-2 text-right font-medium">
                                            Paid
                                        </th>
                                        <th className="px-3 py-2 text-right font-medium">
                                            Balance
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
                                                    href={`/finance/invoices/${r.id}`}
                                                    className="font-medium text-primary hover:underline"
                                                >
                                                    {r.invoice_number}
                                                </Link>
                                                <p className="max-w-56 truncate text-xs text-muted-foreground">
                                                    {r.title}
                                                </p>
                                            </td>
                                            <td className="px-3 py-2">
                                                {r.recipient}
                                            </td>
                                            <td className="px-3 py-2 whitespace-nowrap">
                                                {formatDate(r.issued)}
                                            </td>
                                            <td className="px-3 py-2 whitespace-nowrap">
                                                {formatDate(r.due_date)}
                                            </td>
                                            <td
                                                className={cn(
                                                    'px-3 py-2 text-right tabular-nums',
                                                    r.days_overdue > 60
                                                        ? 'font-semibold text-red-600 dark:text-red-300'
                                                        : r.days_overdue > 0
                                                          ? 'text-amber-600 dark:text-amber-300'
                                                          : 'text-muted-foreground',
                                                )}
                                            >
                                                {r.days_overdue > 0
                                                    ? r.days_overdue
                                                    : '—'}
                                            </td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {money(r.amount, currency)}
                                            </td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {money(r.paid, currency)}
                                            </td>
                                            <td className="px-3 py-2 text-right font-semibold tabular-nums">
                                                {money(r.balance, currency)}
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
                                            Total · {filtered.length} invoice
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
                                        <td className="px-3 py-2.5 text-right tabular-nums">
                                            {money(
                                                filtered.reduce(
                                                    (s, r) => s + r.paid,
                                                    0,
                                                ),
                                                currency,
                                            )}
                                        </td>
                                        <td className="px-3 py-2.5 text-right tabular-nums">
                                            {money(
                                                query
                                                    ? shownBalance
                                                    : totals.balance,
                                                currency,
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

UnpaidInvoices.layout = (): { breadcrumbs: BreadcrumbItem[] } => ({
    breadcrumbs: [
        { title: 'Reports', href: '/reports' },
        { title: 'Unpaid invoices', href: PATH },
    ],
});
