import { router } from '@inertiajs/react';
import { Download, FileText, RotateCcw } from 'lucide-react';
import { useState } from 'react';
import { formatMoney } from '@/components/finance/format';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

export type Params = Record<string, string | null | undefined>;

/** Drops empty values so URLs stay short and the server falls back to its defaults. */
export function cleanParams(params: Params): Record<string, string> {
    return Object.fromEntries(
        Object.entries(params).filter(
            ([, v]) => v !== null && v !== undefined && v !== '',
        ),
    ) as Record<string, string>;
}

export function queryString(params: Params): string {
    const q = new URLSearchParams(cleanParams(params)).toString();

    return q ? `?${q}` : '';
}

/** Reloads a report with new filters while keeping the scroll position. */
export function visit(path: string, params: Params) {
    router.get(path, cleanParams(params), {
        preserveScroll: true,
        preserveState: true,
        replace: true,
    });
}

export const money = (
    value: number | string | null | undefined,
    currency: string,
    compact = false,
) => formatMoney(value, currency, { compact });

/** A row of mutually exclusive buttons, used for currency and day/week/month. */
export function Segmented<T extends string>({
    label,
    value,
    options,
    onChange,
}: {
    label: string;
    value: T;
    options: { value: T; label: string }[];
    onChange: (v: T) => void;
}) {
    return (
        <div
            role="group"
            aria-label={label}
            className="inline-flex h-8 items-center rounded-lg border border-border/70 bg-muted/40 p-0.5"
        >
            {options.map((o) => (
                <button
                    key={o.value}
                    type="button"
                    aria-pressed={o.value === value}
                    onClick={() => o.value !== value && onChange(o.value)}
                    className={cn(
                        'h-7 rounded-md px-3 text-xs font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                        o.value === value
                            ? 'bg-card text-foreground shadow-sm'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    {o.label}
                </button>
            ))}
        </div>
    );
}

export function CurrencyToggle({
    value,
    onChange,
}: {
    value: string;
    onChange: (v: string) => void;
}) {
    return (
        <Segmented
            label="Currency"
            value={value}
            onChange={onChange}
            options={[
                { value: 'USD', label: 'USD' },
                { value: 'SOS', label: 'SOS' },
            ]}
        />
    );
}

/** Excel + PDF downloads that carry the filters currently on screen. */
export function ExportButtons({
    path,
    params,
}: {
    path: string;
    params: Params;
}) {
    return (
        <>
            <Button asChild variant="outline" size="sm">
                <a
                    href={`${path}/export${queryString({ ...params, format: 'xlsx' })}`}
                >
                    <Download className="size-4" />
                    Excel
                </a>
            </Button>
            <Button asChild variant="outline" size="sm">
                <a
                    href={`${path}/export${queryString({ ...params, format: 'pdf' })}`}
                >
                    <FileText className="size-4" />
                    PDF
                </a>
            </Button>
        </>
    );
}

/** From / to date pickers. Changes apply straight away; "Reset" clears them. */
export function DateRange({
    from,
    to,
    onChange,
    onReset,
    resettable,
}: {
    from: string | null;
    to: string | null;
    onChange: (from: string, to: string) => void;
    onReset?: () => void;
    resettable?: boolean;
}) {
    const [start, setStart] = useState(from ?? '');
    const [end, setEnd] = useState(to ?? '');
    const apply = (f: string, t: string) => {
        if (f && t && f > t) return;
        onChange(f, t);
    };

    return (
        <div className="flex flex-wrap items-center gap-2">
            <label className="flex items-center gap-1.5 text-xs text-muted-foreground">
                From
                <Input
                    type="date"
                    value={start}
                    max={end || undefined}
                    onChange={(e) => {
                        setStart(e.target.value);
                        apply(e.target.value, end);
                    }}
                    className="h-8 w-36 text-xs"
                />
            </label>
            <label className="flex items-center gap-1.5 text-xs text-muted-foreground">
                To
                <Input
                    type="date"
                    value={end}
                    min={start || undefined}
                    onChange={(e) => {
                        setEnd(e.target.value);
                        apply(start, e.target.value);
                    }}
                    className="h-8 w-36 text-xs"
                />
            </label>
            {resettable && onReset && (
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    className="h-8 text-xs"
                    onClick={() => {
                        setStart('');
                        setEnd('');
                        onReset();
                    }}
                >
                    <RotateCcw className="size-3.5" />
                    Reset
                </Button>
            )}
        </div>
    );
}

export type SalesPoint = {
    key: string;
    label: string;
    short: string;
    sales: number;
    collected: number;
    outstanding: number;
    invoices: number;
};

/** Sales per period. The green part of each bar is cash collected, the amber part is still owed. */
export function SalesChart({
    data,
    currency,
}: {
    data: SalesPoint[];
    currency: string;
}) {
    const [hover, setHover] = useState<number | null>(null);
    const W = 720;
    const H = 260;
    const pad = { t: 14, r: 12, b: 30, l: 52 };
    const rawMax = Math.max(1, ...data.map((d) => d.sales));
    const pow = Math.pow(10, Math.floor(Math.log10(rawMax)));
    const step =
        [1, 2, 2.5, 5, 10].map((n) => n * pow).find((s) => rawMax / s <= 5) ??
        pow * 10;
    const max = Math.ceil(rawMax / step) * step;
    const y = (v: number) => pad.t + (1 - v / max) * (H - pad.t - pad.b);
    const slot = (W - pad.l - pad.r) / Math.max(1, data.length);
    const bar = Math.max(3, Math.min(34, slot * 0.7));
    const ticks = Array.from(
        { length: Math.round(max / step) + 1 },
        (_, i) => i * step,
    );
    const labelEvery = Math.max(1, Math.ceil(data.length / 12));
    const hovered = hover !== null ? data[hover] : null;

    return (
        <div className="relative">
            <svg
                viewBox={`0 0 ${W} ${H}`}
                className="h-auto w-full"
                role="img"
                aria-label={`Sales per period in ${currency}`}
            >
                {ticks.map((t) => (
                    <g key={t}>
                        <line
                            x1={pad.l}
                            x2={W - pad.r}
                            y1={y(t)}
                            y2={y(t)}
                            className="stroke-border"
                            strokeDasharray="3 4"
                        />
                        <text
                            x={pad.l - 6}
                            y={y(t) + 3}
                            textAnchor="end"
                            className="fill-muted-foreground text-[9px]"
                        >
                            {new Intl.NumberFormat('en', {
                                notation: 'compact',
                                maximumFractionDigits: 1,
                            }).format(t)}
                        </text>
                    </g>
                ))}
                {data.map((d, i) => {
                    const cx = pad.l + slot * i + slot / 2;
                    const collected = Math.min(d.collected, d.sales);
                    return (
                        <g
                            key={d.key}
                            onMouseEnter={() => setHover(i)}
                            onMouseLeave={() => setHover(null)}
                            onFocus={() => setHover(i)}
                            onBlur={() => setHover(null)}
                            tabIndex={0}
                            aria-label={`${d.label}: ${money(d.sales, currency)}`}
                        >
                            <rect
                                x={cx - slot / 2}
                                y={pad.t}
                                width={slot}
                                height={H - pad.t - pad.b}
                                fill="transparent"
                            />
                            {hover === i && (
                                <rect
                                    x={cx - slot / 2}
                                    y={pad.t}
                                    width={slot}
                                    height={H - pad.t - pad.b}
                                    className="fill-muted/60"
                                    rx={4}
                                />
                            )}
                            <rect
                                className="fin-grow-y"
                                style={{
                                    animationDelay: `${Math.min(i * 15, 400)}ms`,
                                }}
                                x={cx - bar / 2}
                                y={y(d.sales)}
                                width={bar}
                                height={Math.max(0, y(0) - y(d.sales))}
                                rx={2}
                                fill="#f59e0b"
                            />
                            <rect
                                className="fin-grow-y"
                                style={{
                                    animationDelay: `${Math.min(i * 15, 400)}ms`,
                                }}
                                x={cx - bar / 2}
                                y={y(collected)}
                                width={bar}
                                height={Math.max(0, y(0) - y(collected))}
                                rx={2}
                                fill="#16a34a"
                            />
                            {i % labelEvery === 0 && (
                                <text
                                    x={cx}
                                    y={H - 10}
                                    textAnchor="middle"
                                    className="fill-muted-foreground text-[9px]"
                                >
                                    {d.short}
                                </text>
                            )}
                        </g>
                    );
                })}
            </svg>
            <div className="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground">
                <span className="inline-flex items-center gap-1.5">
                    <span className="size-2.5 rounded-sm bg-[#16a34a]" />
                    Collected
                </span>
                <span className="inline-flex items-center gap-1.5">
                    <span className="size-2.5 rounded-sm bg-[#f59e0b]" />
                    Still owed
                </span>
                <span>Bar height = total invoiced</span>
            </div>
            {hovered && (
                <div className="pointer-events-none absolute top-2 right-2 rounded-lg border bg-popover px-3 py-2 text-xs shadow-md">
                    <p className="font-semibold">{hovered.label}</p>
                    <p>
                        Sales {money(hovered.sales, currency)} ·{' '}
                        {hovered.invoices} invoice
                        {hovered.invoices === 1 ? '' : 's'}
                    </p>
                    <p className="text-emerald-600 dark:text-emerald-300">
                        Collected {money(hovered.collected, currency)}
                    </p>
                    <p className="text-amber-600 dark:text-amber-300">
                        Owed {money(hovered.outstanding, currency)}
                    </p>
                </div>
            )}
        </div>
    );
}
