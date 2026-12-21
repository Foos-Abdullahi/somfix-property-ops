import { Head } from '@inertiajs/react';
import {
    BarChart3,
    Banknote,
    FileText,
    TrendingUp,
    Wallet,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import {
    EmptyState,
    KpiGrid,
    PageHeader,
    Panel,
} from '@/components/finance/kit';
import {
    CurrencyToggle,
    DateRange,
    ExportButtons,
    money,
    Segmented,
    SalesChart,
    visit,
    type SalesPoint,
} from '@/components/reports/report-kit';
import { cn } from '@/lib/utils';
import type { BreadcrumbItem } from '@/types';

type Period = 'day' | 'week' | 'month';
type Row = SalesPoint;

type Props = {
    period: Period;
    currency: string;
    from: string;
    to: string;
    rows: Row[];
    totals: {
        invoices: number;
        sales: number;
        collected: number;
        outstanding: number;
    };
    summary: {
        average: number;
        collectionRate: number;
        previousSales: number;
        change: number | null;
        best: { label: string; sales: number } | null;
    };
};

const PATH = '/reports/sales';
const NOUN: Record<Period, string> = {
    day: 'day',
    week: 'week',
    month: 'month',
};

export default function SalesReport({
    period,
    currency,
    from,
    to,
    rows,
    totals,
    summary,
}: Props) {
    const [hideEmpty, setHideEmpty] = useState(false);
    const params = { period, currency, from, to };
    // The server fills in a default range; it only counts as "custom" once someone changes it.
    const [custom, setCustom] = useState(false);
    const go = (next: Partial<typeof params>) =>
        visit(PATH, { ...params, ...next });
    const shown = useMemo(
        () => [...rows].reverse().filter((r) => !hideEmpty || r.invoices > 0),
        [rows, hideEmpty],
    );
    const change = summary.change;

    return (
        <>
            <Head title="Sales report — SOMFIX" />
            <div className="mx-auto flex w-full max-w-[1440px] flex-col gap-5 p-4 md:p-6">
                <PageHeader
                    title="Sales report"
                    icon={BarChart3}
                    description="Invoices sent to customers, grouped by the day, week or month they were issued. Draft and cancelled invoices are not counted."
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

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <Segmented
                        label="Group sales by"
                        value={period}
                        onChange={(v) => visit(PATH, { period: v, currency })}
                        options={[
                            { value: 'day', label: 'Per day' },
                            { value: 'week', label: 'Per week' },
                            { value: 'month', label: 'Per month' },
                        ]}
                    />
                    <DateRange
                        key={`${period}-${currency}-${custom ? 'c' : 'd'}`}
                        from={from}
                        to={to}
                        resettable={custom}
                        onChange={(f, t) => {
                            setCustom(true);
                            go({ from: f, to: t });
                        }}
                        onReset={() => {
                            setCustom(false);
                            visit(PATH, { period, currency });
                        }}
                    />
                </div>

                <KpiGrid
                    items={[
                        {
                            title: 'Total sales',
                            value: totals.sales,
                            icon: TrendingUp,
                            tone: 'primary',
                            hint:
                                change === null ? (
                                    'No sales in the period before'
                                ) : (
                                    <span
                                        className={
                                            change >= 0
                                                ? 'text-emerald-600 dark:text-emerald-300'
                                                : 'text-red-600 dark:text-red-300'
                                        }
                                    >
                                        {change >= 0 ? '▲' : '▼'}{' '}
                                        {Math.abs(change)}% vs previous{' '}
                                        {rows.length} {NOUN[period]}
                                        {rows.length === 1 ? '' : 's'}
                                    </span>
                                ),
                        },
                        {
                            title: 'Collected',
                            value: totals.collected,
                            icon: Banknote,
                            tone: 'success',
                            hint: `${summary.collectionRate}% of sales paid`,
                        },
                        {
                            title: 'Still owed',
                            value: totals.outstanding,
                            icon: Wallet,
                            tone: 'warning',
                            hint: 'On invoices issued in this range',
                        },
                        {
                            title: 'Invoices',
                            value: totals.invoices,
                            format: 'number',
                            icon: FileText,
                            tone: 'info',
                            hint: `Average ${money(summary.average, currency, true)} per ${NOUN[period]}`,
                        },
                    ]}
                />

                <Panel
                    title={`Sales per ${NOUN[period]}`}
                    description={
                        summary.best
                            ? `Best ${NOUN[period]}: ${summary.best.label} · ${money(summary.best.sales, currency)}`
                            : 'No sales in this range yet.'
                    }
                >
                    {totals.invoices === 0 ? (
                        <EmptyState
                            icon={BarChart3}
                            title="No sales in this range"
                            description="Send an invoice, or widen the dates, to see it here."
                        />
                    ) : (
                        <SalesChart data={rows} currency={currency} />
                    )}
                </Panel>

                <Panel
                    flush
                    title="Breakdown"
                    action={
                        <label className="flex items-center gap-2 text-xs text-muted-foreground">
                            <input
                                type="checkbox"
                                checked={hideEmpty}
                                onChange={(e) => setHideEmpty(e.target.checked)}
                                className="size-3.5 accent-primary"
                            />
                            Hide empty {NOUN[period]}s
                        </label>
                    }
                >
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[640px] border-collapse text-sm">
                            <thead>
                                <tr className="border-b text-xs text-muted-foreground">
                                    <th className="py-2 pl-4 text-left font-medium capitalize">
                                        {period}
                                    </th>
                                    <th className="px-3 py-2 text-right font-medium">
                                        Invoices
                                    </th>
                                    <th className="px-3 py-2 text-right font-medium">
                                        Sales
                                    </th>
                                    <th className="px-3 py-2 text-right font-medium">
                                        Collected
                                    </th>
                                    <th className="py-2 pr-4 pl-3 text-right font-medium">
                                        Outstanding
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {shown.map((r) => (
                                    <tr
                                        key={r.key}
                                        className={cn(
                                            'border-b border-border/60 hover:bg-muted/40',
                                            r.invoices === 0 &&
                                                'text-muted-foreground/60',
                                        )}
                                    >
                                        <td className="py-2 pl-4 whitespace-nowrap">
                                            {r.label}
                                        </td>
                                        <td className="px-3 py-2 text-right tabular-nums">
                                            {r.invoices}
                                        </td>
                                        <td className="px-3 py-2 text-right font-medium tabular-nums">
                                            {money(r.sales, currency)}
                                        </td>
                                        <td className="px-3 py-2 text-right tabular-nums">
                                            {money(r.collected, currency)}
                                        </td>
                                        <td className="py-2 pr-4 pl-3 text-right tabular-nums">
                                            {money(r.outstanding, currency)}
                                        </td>
                                    </tr>
                                ))}
                                {shown.length === 0 && (
                                    <tr>
                                        <td colSpan={5}>
                                            <EmptyState
                                                icon={FileText}
                                                title={`No ${NOUN[period]}s with sales`}
                                            />
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                            <tfoot>
                                <tr className="bg-muted/50 font-semibold">
                                    <td className="py-2.5 pl-4">Total</td>
                                    <td className="px-3 py-2.5 text-right tabular-nums">
                                        {totals.invoices}
                                    </td>
                                    <td className="px-3 py-2.5 text-right tabular-nums">
                                        {money(totals.sales, currency)}
                                    </td>
                                    <td className="px-3 py-2.5 text-right tabular-nums">
                                        {money(totals.collected, currency)}
                                    </td>
                                    <td className="py-2.5 pr-4 pl-3 text-right tabular-nums">
                                        {money(totals.outstanding, currency)}
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </Panel>
            </div>
        </>
    );
}

SalesReport.layout = (): { breadcrumbs: BreadcrumbItem[] } => ({
    breadcrumbs: [
        { title: 'Reports', href: '/reports' },
        { title: 'Sales', href: PATH },
    ],
});
