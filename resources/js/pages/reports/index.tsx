import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Head, router, usePage } from '@inertiajs/react';
import { Download, Printer } from 'lucide-react';
import { useState, type ReactNode } from 'react';

type Row = { label: string; total: number };
type Preset = 'today' | 'week' | 'month' | 'year' | 'custom';

type Report = {
    properties: {
        total: number;
        active: number;
        unpublished: number;
        newInPeriod: number;
        byType: Row[];
    };
    inquiries: {
        total: number;
        demoRequests: number;
        converted: number;
        byStatus: Row[];
        byArea: Row[];
        series: { date: string; total: number }[];
    };
    services: {
        total: number;
        active: number;
        byCategory: Row[];
        inquiriesByService: Row[];
    };
    activity: {
        total: number;
        byAction: Row[];
        bySubject: Row[];
        recent: { when: string; actor: string; action: string; record: string }[];
    };
    operations: {
        occupancyRate: number;
        totalUnits: number;
        occupiedUnits: number;
        maintenanceTotal: number;
        maintenanceOpen: number;
        maintenanceInProgress: number;
        maintenanceCompleted: number;
        revenue: number;
        paid: number;
        balance: number;
        expenses: number;
        lowStock: number;
    };
};

const presets: { key: Exclude<Preset, 'custom'>; label: string }[] = [
    { key: 'today', label: 'Today' },
    { key: 'week', label: 'This week' },
    { key: 'month', label: 'This month' },
    { key: 'year', label: 'This year' },
];

const money = (value: number) =>
    `$${value.toLocaleString(undefined, { maximumFractionDigits: 2 })}`;

export default function ReportsIndex({
    period,
    report,
}: {
    period: { preset: Preset; from: string; to: string };
    report: Report;
}) {
    const errors = usePage().props.errors as Record<string, string>;
    const [from, setFrom] = useState(period.from);
    const [to, setTo] = useState(period.to);
    const invalidRange = from !== '' && to !== '' && to < from;

    const visit = (query: Record<string, string>) =>
        router.get('/reports', query, { preserveScroll: true, preserveState: true });

    const exportUrl = (format: 'csv' | 'xlsx') =>
        `/reports/export?${new URLSearchParams({ from: period.from, to: period.to, format })}`;

    const maxPerDay = Math.max(1, ...report.inquiries.series.map((d) => d.total));

    return (
        <>
            <Head title="Reports — SOMFIX" />
            <div className="w-full flex-1 space-y-6 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-lg font-semibold">System reports</h1>
                        <p className="mt-1 text-xs text-muted-foreground">
                            Reporting period:{' '}
                            <strong>
                                {period.from} to {period.to}
                            </strong>
                        </p>
                    </div>
                    <div className="flex gap-2 print:hidden">
                        <Button variant="outline" size="sm" onClick={() => window.print()}>
                            <Printer className="mr-1 size-4" /> Print
                        </Button>
                        <Button variant="outline" size="sm" asChild>
                            <a href={exportUrl('csv')}>
                                <Download className="mr-1 size-4" /> CSV
                            </a>
                        </Button>
                        <Button variant="outline" size="sm" asChild>
                            <a href={exportUrl('xlsx')}>
                                <Download className="mr-1 size-4" /> Excel
                            </a>
                        </Button>
                    </div>
                </div>

                <Card className="print:hidden">
                    <CardContent className="space-y-4 pt-6">
                        <div className="flex flex-wrap gap-2">
                            {presets.map((p) => (
                                <Button
                                    key={p.key}
                                    size="sm"
                                    variant={period.preset === p.key ? 'default' : 'outline'}
                                    onClick={() => visit({ preset: p.key })}
                                >
                                    {p.label}
                                </Button>
                            ))}
                        </div>
                        <form
                            className="flex flex-wrap items-end gap-3"
                            onSubmit={(e) => {
                                e.preventDefault();
                                if (!invalidRange) visit({ from, to });
                            }}
                        >
                            <div className="grid gap-1">
                                <Label htmlFor="from">Start date (From)</Label>
                                <Input id="from" type="date" value={from} max={to || undefined} onChange={(e) => setFrom(e.target.value)} />
                            </div>
                            <div className="grid gap-1">
                                <Label htmlFor="to">End date (To)</Label>
                                <Input id="to" type="date" value={to} min={from || undefined} onChange={(e) => setTo(e.target.value)} />
                            </div>
                            <Button type="submit" disabled={invalidRange}>
                                Generate report
                            </Button>
                        </form>
                        {(invalidRange || errors?.to) && (
                            <p className="text-sm text-destructive">
                                {errors?.to ?? 'The end date cannot be earlier than the start date.'}
                            </p>
                        )}
                    </CardContent>
                </Card>

                <Section title="Property report" description="Listings and new properties added in the period.">
                    <Totals
                        items={[
                            ['Total properties', report.properties.total],
                            ['Published (active)', report.properties.active],
                            ['Unpublished', report.properties.unpublished],
                            ['New in period', report.properties.newInPeriod],
                        ]}
                    />
                    <Breakdown title="By type" rows={report.properties.byType} />
                </Section>

                <Section
                    title="Inquiry / quotation report"
                    description="Website quote requests recorded in the system. WhatsApp messages are not counted unless the inquiry is also submitted through the form."
                >
                    <Totals
                        items={[
                            ['Quote requests', report.inquiries.total],
                            ['Converted to leads', report.inquiries.converted],
                            ['Demo requests', report.inquiries.demoRequests],
                        ]}
                    />
                    <div>
                        <h3 className="mb-2 text-sm font-semibold">Inquiries over time</h3>
                        {report.inquiries.total === 0 ? (
                            <Empty />
                        ) : (
                            <div className="flex h-32 items-end gap-px overflow-x-auto rounded-lg border p-2" role="img" aria-label="Inquiries per day">
                                {report.inquiries.series.map((d) => (
                                    <div
                                        key={d.date}
                                        title={`${d.date}: ${d.total}`}
                                        className="min-w-1 flex-1 rounded-t bg-primary"
                                        style={{ height: `${(d.total / maxPerDay) * 100}%`, minHeight: d.total ? 2 : 0 }}
                                    />
                                ))}
                            </div>
                        )}
                    </div>
                    <div className="grid gap-4 md:grid-cols-2">
                        <Breakdown title="By status" rows={report.inquiries.byStatus} />
                        <Breakdown title="By area" rows={report.inquiries.byArea} />
                    </div>
                </Section>

                <Section title="Service report" description="Service list and customer demand by service in the period.">
                    <Totals
                        items={[
                            ['Services', report.services.total],
                            ['Active services', report.services.active],
                        ]}
                    />
                    <div className="grid gap-4 md:grid-cols-2">
                        <Breakdown title="Services by category" rows={report.services.byCategory} />
                        <Breakdown title="Inquiries by service" rows={report.services.inquiriesByService} />
                    </div>
                </Section>

                <Section title="Activity report" description="Records created, updated or deleted and sign-ins in the period.">
                    <Totals items={[['Logged actions', report.activity.total]]} />
                    <div className="grid gap-4 md:grid-cols-2">
                        <Breakdown title="By action" rows={report.activity.byAction} />
                        <Breakdown title="By record type" rows={report.activity.bySubject} />
                    </div>
                    {report.activity.recent.length > 0 && (
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="text-xs text-muted-foreground">
                                    <tr>
                                        <th className="py-1 pr-3">When</th>
                                        <th className="py-1 pr-3">Who</th>
                                        <th className="py-1 pr-3">Action</th>
                                        <th className="py-1">Record</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {report.activity.recent.map((r, i) => (
                                        <tr key={i} className="border-t">
                                            <td className="py-1 pr-3">{r.when}</td>
                                            <td className="py-1 pr-3">{r.actor}</td>
                                            <td className="py-1 pr-3">
                                                <Badge variant="outline">{r.action}</Badge>
                                            </td>
                                            <td className="py-1">{r.record}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Section>

                <Section title="Operations & finance" description="Maintenance and invoices created in the period; occupancy and stock are current.">
                    <Totals
                        items={[
                            ['Occupancy', `${report.operations.occupancyRate}%`],
                            ['Maintenance requests', report.operations.maintenanceTotal],
                            ['Open', report.operations.maintenanceOpen],
                            ['In progress', report.operations.maintenanceInProgress],
                            ['Completed', report.operations.maintenanceCompleted],
                            ['Invoiced', money(report.operations.revenue)],
                            ['Paid', money(report.operations.paid)],
                            ['Balance due', money(report.operations.balance)],
                            ['Expenses', money(report.operations.expenses)],
                            ['Low / out of stock', report.operations.lowStock],
                        ]}
                    />
                </Section>
            </div>
        </>
    );
}

function Section({ title, description, children }: { title: string; description: string; children: ReactNode }) {
    return (
        <Card className="break-inside-avoid">
            <CardHeader>
                <CardTitle className="text-base">{title}</CardTitle>
                <CardDescription className="text-xs">{description}</CardDescription>
            </CardHeader>
            <CardContent className="space-y-5">{children}</CardContent>
        </Card>
    );
}

function Totals({ items }: { items: [string, number | string][] }) {
    return (
        <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
            {items.map(([label, value]) => (
                <div key={label} className="rounded-xl border bg-secondary/35 p-3">
                    <div className="text-xs text-muted-foreground">{label}</div>
                    <div className="text-xl font-semibold">{value}</div>
                </div>
            ))}
        </div>
    );
}

function Breakdown({ title, rows }: { title: string; rows: Row[] }) {
    return (
        <div>
            <h3 className="mb-2 text-sm font-semibold">{title}</h3>
            {rows.length === 0 ? (
                <Empty />
            ) : (
                <ul className="space-y-1 text-sm">
                    {rows.map((r) => (
                        <li key={r.label} className="flex justify-between border-b py-1">
                            <span>{r.label}</span>
                            <span className="font-medium">{r.total}</span>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

function Empty() {
    return <p className="text-sm text-muted-foreground">No records in this period.</p>;
}
