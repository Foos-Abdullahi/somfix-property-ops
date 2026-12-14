import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Mail, MapPin, Phone, Printer } from 'lucide-react';
import BrandLogo from '@/components/brand-logo';
import { Button } from '@/components/ui/button';

type LineItem = {
    code?: string;
    description: string;
    quantity: string | number;
    unit_price: string | number;
    amount?: string | number;
    total?: string | number;
};

type Finance = {
    id: number;
    invoice_number: string;
    title: string;
    description: string;
    type: 'invoice' | 'quote' | 'expense';
    currency: string;
    amount: string | number;
    paid_amount: string | number;
    balance: string | number;
    due_date: string | null;
    paid_date: string | null;
    status: string;
    created_at: string;
    property: { id: number; name: string } | null;
    unit: { id: number; unit_number: string } | null;
    tenant: {
        id: number;
        first_name: string;
        last_name: string;
        phone?: string | null;
        email?: string | null;
    } | null;
    job?: {
        id: number;
        job_number: string;
        title: string;
        customer?: {
            id: number;
            name: string;
            phone?: string | null;
            email?: string | null;
            address?: string | null;
        } | null;
    } | null;
    recipient_name: string | null;
    recipient_email: string | null;
    notes: string | null;
    line_items?: LineItem[];
};

type PrintPageProps = {
    finance: Finance;
    qrSvg?: string;
    company?: {
        name?: string;
        address?: string;
        phone?: string;
        email?: string;
    };
};

type SharedAuthProps = {
    auth?: {
        user?: {
            name?: string;
            email?: string;
        } | null;
    };
};

function splitItemCode(description: string): { code: string; name: string } {
    const trimmed = description.trim();
    const match = trimmed.match(/^\[([^\]]+)\]\s*(.+)$/);
    if (match) {
        return {
            code: match[1].trim(),
            name: match[2].trim(),
        };
    }

    return {
        code: '',
        name: trimmed,
    };
}

function parseLineItems(
    description: string,
    defaultAmount: string | number,
): LineItem[] {
    const lines = (description || '')
        .split('\n')
        .filter((l) => l.trim().startsWith('•'));
    if (lines.length === 0) {
        return [
            {
                description: description || 'Service / Rental',
                quantity: 1,
                unit_price: defaultAmount,
                total: defaultAmount,
            },
        ];
    }

    return lines.map((line) => {
        const match = line.match(
            /•\s*(.+?)\s*\(qty:\s*([\d.]+)\s*×\s*[A-Z]+\s*([\d.]+)\)/,
        );
        if (match) {
            const [, desc, qty, price] = match;
            return {
                description: desc.trim(),
                quantity: qty,
                unit_price: price,
                total: (parseFloat(qty) * parseFloat(price)).toFixed(2),
            };
        }

        return {
            description: line.replace('•', '').trim(),
            quantity: 1,
            unit_price: defaultAmount,
            total: defaultAmount,
        };
    });
}

export default function FinancePrint({
    finance,
    qrSvg,
    company,
}: PrintPageProps) {
    const { auth } = usePage<SharedAuthProps>().props;
    const isInvoice = finance.type === 'invoice';
    const isQuote = finance.type === 'quote';
    const docLabel = isInvoice ? 'INVOICE' : isQuote ? 'QUOTATION' : 'FINANCE';

    const grandTotal = Number(finance.amount || 0);
    const totalPaid = Number(finance.paid_amount || 0);
    const balanceDue = Number(finance.balance || 0);

    const rawItems: LineItem[] =
        finance.line_items && finance.line_items.length > 0
            ? finance.line_items.map((it) => ({
                  description: it.description,
                  quantity: it.quantity,
                  unit_price: it.unit_price,
                  total:
                      it.amount ??
                      it.total ??
                      (Number(it.quantity) * Number(it.unit_price)).toFixed(2),
              }))
            : parseLineItems(finance.description, finance.amount);

    const items = rawItems.map((item) => {
        const { code, name } = splitItemCode(item.description);
        return {
            ...item,
            code: item.code ?? code,
            name,
        };
    });

    const hasItemCodes = items.some((item) => item.code.length > 0);

    const totalQty = items.reduce(
        (sum, item) => sum + (Number(item.quantity) || 0),
        0,
    );
    const itemsSubtotal = items.reduce(
        (sum, item) =>
            sum +
            Number(
                item.total ?? Number(item.quantity) * Number(item.unit_price),
            ),
        0,
    );
    const discountAmount =
        itemsSubtotal > grandTotal + 0.005 ? itemsSubtotal - grandTotal : 0;
    const subtotalAmount = discountAmount > 0 ? itemsSubtotal : grandTotal;

    const handlePrint = () => {
        window.print();
    };

    const formatDocDate = (dateString: string | null | undefined) => {
        if (!dateString) return '—';
        const match = String(dateString).match(/^(\d{4})-(\d{2})-(\d{2})/);
        if (match) {
            return `${match[3]}/${match[2]}/${match[1]}`;
        }
        const date = new Date(dateString);
        if (isNaN(date.getTime())) return dateString;
        const dd = String(date.getDate()).padStart(2, '0');
        const mm = String(date.getMonth() + 1).padStart(2, '0');
        const yyyy = date.getFullYear();
        return `${dd}/${mm}/${yyyy}`;
    };

    const formatMoney = (val: number | string) => {
        const num = Number(val || 0);
        const prefix = finance.currency === 'SOS' ? 'SOS ' : '$ ';
        return `${prefix}${num.toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2,
        })}`;
    };

    const formatQty = (val: number | string) => {
        const num = Number(val || 0);
        if (!Number.isFinite(num)) return String(val ?? '0');
        return num.toLocaleString('en-US', {
            minimumFractionDigits: num % 1 === 0 ? 1 : 2,
            maximumFractionDigits: 2,
        });
    };

    const companyName = company?.name?.trim() || 'SOMFIX Property Ops';
    const companyAddress = company?.address?.trim() || 'Mogadishu, Somalia';
    const companyPhone = company?.phone?.trim() || '+252 61 000 0000';
    const companyEmail = company?.email?.trim() || 'info@somfix.so';

    const recipient =
        finance.recipient_name ||
        (finance.tenant
            ? `${finance.tenant.first_name} ${finance.tenant.last_name}`.trim()
            : finance.job?.customer?.name || '—');
    const recipientPhone =
        finance.tenant?.phone || finance.job?.customer?.phone || null;
    const recipientEmail =
        finance.recipient_email ||
        finance.tenant?.email ||
        finance.job?.customer?.email ||
        null;
    const recipientAddress = finance.job?.customer?.address || null;

    const propertyUnit = [
        finance.property?.name,
        finance.unit ? `Unit ${finance.unit.unit_number}` : null,
    ]
        .filter(Boolean)
        .join(' · ');

    const preparedBy = auth?.user?.name || null;

    const backUrl = isInvoice
        ? `/finance/invoices/${finance.id}`
        : isQuote
          ? `/finance/quotations/${finance.id}`
          : `/finance/${finance.id}`;

    const statusLabel = finance.status
        .replaceAll('_', ' ')
        .replace(/\b\w/g, (c) => c.toUpperCase());

    return (
        <>
            <Head title={`${docLabel} - ${finance.invoice_number}`} />

            <div className="finance-print-page bg-neutral-100 px-3 py-5 sm:px-6 sm:py-8 dark:bg-neutral-950">
                {/* Top Action Bar */}
                <div className="no-print mx-auto mb-4 flex w-full max-w-[210mm] items-center justify-between gap-3">
                    <Button
                        asChild
                        variant="outline"
                        size="sm"
                        className="gap-1.5 bg-white text-xs shadow-xs hover:bg-neutral-50 dark:bg-card"
                    >
                        <Link href={backUrl}>
                            <ArrowLeft className="h-3.5 w-3.5" />
                            Back to{' '}
                            {isInvoice
                                ? 'Invoice'
                                : isQuote
                                  ? 'Quotation'
                                  : 'Details'}
                        </Link>
                    </Button>
                    <Button
                        size="sm"
                        onClick={handlePrint}
                        className="gap-1.5 bg-neutral-900 text-xs text-white shadow-xs hover:bg-neutral-800 dark:bg-primary dark:hover:bg-primary/90"
                    >
                        <Printer className="h-3.5 w-3.5" />
                        Print{' '}
                        {isInvoice
                            ? 'Invoice'
                            : isQuote
                              ? 'Quotation'
                              : 'Document'}
                    </Button>
                </div>

                {/* A4 Document Sheet */}
                <div className="finance-print-sheet mx-auto w-full max-w-[210mm] border border-neutral-200 bg-white px-7 py-7 text-neutral-900 shadow-sm sm:px-10 sm:py-9">
                    {/* Top Corporate Header */}
                    <div className="flex flex-col gap-5 sm:flex-row sm:items-start sm:justify-between">
                        <div className="space-y-2.5">
                            <div className="flex flex-wrap items-center gap-4">
                                <BrandLogo
                                    variant="light"
                                    className="h-14 w-auto"
                                />
                                <div className="space-y-0.5 text-xs text-neutral-700">
                                    {companyName &&
                                        !companyName
                                            .toLowerCase()
                                            .includes('somfix') && (
                                            <p className="text-sm font-bold text-neutral-900">
                                                {companyName}
                                            </p>
                                        )}
                                    {companyPhone && (
                                        <p className="flex items-center gap-1.5">
                                            <Phone className="h-3 w-3 shrink-0 text-neutral-600" />
                                            <span>{companyPhone}</span>
                                        </p>
                                    )}
                                    {companyEmail && (
                                        <p className="flex items-center gap-1.5">
                                            <Mail className="h-3 w-3 shrink-0 text-neutral-600" />
                                            <span>{companyEmail}</span>
                                        </p>
                                    )}
                                    {companyAddress && (
                                        <p className="flex items-center gap-1.5">
                                            <MapPin className="h-3 w-3 shrink-0 text-neutral-600" />
                                            <span>{companyAddress}</span>
                                        </p>
                                    )}
                                </div>
                            </div>
                        </div>

                        <div className="flex flex-row items-center justify-between gap-3 sm:flex-col sm:items-end sm:justify-start">
                            {qrSvg && (
                                <div
                                    className="finance-print-qr h-24 w-24 shrink-0 border border-neutral-200 bg-white p-1"
                                    aria-label={`QR code for ${finance.invoice_number}`}
                                    dangerouslySetInnerHTML={{ __html: qrSvg }}
                                />
                            )}
                            <h1 className="text-right text-2xl font-bold tracking-wider text-neutral-900 uppercase sm:text-[26px]">
                                {docLabel}
                            </h1>
                        </div>
                    </div>

                    <div className="my-5 border-t border-neutral-300" />

                    {/* Recipient & Document Metadata */}
                    <div className="grid grid-cols-1 gap-5 text-xs sm:grid-cols-12">
                        <div className="space-y-1 sm:col-span-7">
                            <p className="font-medium text-neutral-600">
                                {isQuote
                                    ? 'Quotation To:'
                                    : isInvoice
                                      ? 'Invoice To:'
                                      : 'Prepared For:'}
                            </p>
                            <p className="text-sm font-bold tracking-wide text-neutral-900 uppercase">
                                {recipient}
                            </p>
                            {recipientPhone && (
                                <p className="text-neutral-700">
                                    <span className="font-semibold text-neutral-800">
                                        Phone:{' '}
                                    </span>
                                    {recipientPhone}
                                </p>
                            )}
                            {recipientEmail && (
                                <p className="text-neutral-700">
                                    <span className="font-semibold text-neutral-800">
                                        Email:{' '}
                                    </span>
                                    {recipientEmail}
                                </p>
                            )}
                            {recipientAddress && (
                                <p className="text-neutral-700">
                                    <span className="font-semibold text-neutral-800">
                                        Address:{' '}
                                    </span>
                                    {recipientAddress}
                                </p>
                            )}
                            {propertyUnit && (
                                <p className="text-neutral-700">
                                    <span className="font-semibold text-neutral-800">
                                        Property / Unit:{' '}
                                    </span>
                                    {propertyUnit}
                                </p>
                            )}
                            {finance.title && (
                                <p className="text-neutral-700">
                                    <span className="font-semibold text-neutral-800">
                                        Subject:{' '}
                                    </span>
                                    {finance.title}
                                </p>
                            )}
                        </div>

                        <div className="space-y-1 sm:col-span-5">
                            {preparedBy && (
                                <div className="flex justify-between gap-3 sm:justify-end">
                                    <span className="font-semibold text-neutral-700">
                                        Username:
                                    </span>
                                    <span className="text-right text-neutral-900 sm:min-w-[140px]">
                                        {preparedBy}
                                    </span>
                                </div>
                            )}
                            <div className="flex justify-between gap-3 sm:justify-end">
                                <span className="font-semibold text-neutral-700">
                                    {isInvoice
                                        ? 'Invoice No:'
                                        : isQuote
                                          ? 'Quotation No:'
                                          : 'Document No:'}
                                </span>
                                <span className="text-right font-bold text-neutral-900 sm:min-w-[140px]">
                                    {finance.invoice_number}
                                </span>
                            </div>
                            <div className="flex justify-between gap-3 sm:justify-end">
                                <span className="font-semibold text-neutral-700">
                                    Date:
                                </span>
                                <span className="text-right text-neutral-900 sm:min-w-[140px]">
                                    {formatDocDate(finance.created_at)}
                                </span>
                            </div>
                            <div className="flex justify-between gap-3 sm:justify-end">
                                <span className="font-semibold text-neutral-700">
                                    {isInvoice ? 'Due Date:' : 'Valid Until:'}
                                </span>
                                <span className="text-right text-neutral-900 sm:min-w-[140px]">
                                    {formatDocDate(finance.due_date)}
                                </span>
                            </div>
                            <div className="flex justify-between gap-3 sm:justify-end">
                                <span className="font-semibold text-neutral-700">
                                    Status:
                                </span>
                                <span className="text-right font-medium text-neutral-900 sm:min-w-[140px]">
                                    {statusLabel}
                                </span>
                            </div>
                        </div>
                    </div>

                    {/* Line Items Table */}
                    <div className="mt-6">
                        <table className="finance-print-table w-full border-collapse text-xs sm:text-[13px]">
                            <thead>
                                <tr className="bg-[#4b4b4b] text-white">
                                    <th className="w-10 px-2.5 py-2 text-left font-semibold">
                                        No
                                    </th>
                                    {hasItemCodes && (
                                        <th className="w-28 px-2.5 py-2 text-left font-semibold">
                                            Item Code
                                        </th>
                                    )}
                                    <th className="px-2.5 py-2 text-left font-semibold">
                                        Item Name
                                    </th>
                                    <th className="w-20 px-2.5 py-2 text-right font-semibold">
                                        Qty
                                    </th>
                                    <th className="w-24 px-2.5 py-2 text-right font-semibold">
                                        Rate
                                    </th>
                                    <th className="w-28 px-2.5 py-2 text-right font-semibold">
                                        Amount
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {items.map((item, idx) => {
                                    const rowTotal =
                                        item.total ??
                                        Number(item.quantity) *
                                            Number(item.unit_price);
                                    return (
                                        <tr
                                            key={idx}
                                            className="border-b border-neutral-200 even:bg-neutral-50/70"
                                        >
                                            <td className="px-2.5 py-2 align-top text-neutral-700 tabular-nums">
                                                {idx + 1}
                                            </td>
                                            {hasItemCodes && (
                                                <td className="px-2.5 py-2 align-top font-medium text-neutral-800">
                                                    {item.code || ''}
                                                </td>
                                            )}
                                            <td className="px-2.5 py-2 align-top font-medium text-neutral-900">
                                                {item.name}
                                            </td>
                                            <td className="px-2.5 py-2 text-right align-top text-neutral-800 tabular-nums">
                                                {formatQty(item.quantity)}
                                            </td>
                                            <td className="px-2.5 py-2 text-right align-top whitespace-nowrap text-neutral-800 tabular-nums">
                                                {formatMoney(item.unit_price)}
                                            </td>
                                            <td className="px-2.5 py-2 text-right align-top font-semibold whitespace-nowrap text-neutral-900 tabular-nums">
                                                {formatMoney(rowTotal)}
                                            </td>
                                        </tr>
                                    );
                                })}
                                {items.length === 0 && (
                                    <tr>
                                        <td
                                            colSpan={hasItemCodes ? 6 : 5}
                                            className="border-b border-neutral-200 px-3 py-5 text-center text-neutral-500"
                                        >
                                            No items listed.
                                        </td>
                                    </tr>
                                )}
                            </tbody>
                        </table>
                    </div>

                    {/* Dark Header Summary Bar */}
                    <div className="finance-print-avoid-break mt-6">
                        <table className="w-full border-collapse text-xs sm:text-[13px]">
                            <thead>
                                <tr className="bg-[#1c1c1c] text-white">
                                    <th className="px-3 py-2 text-center font-semibold">
                                        Total Qty
                                    </th>
                                    <th className="px-3 py-2 text-center font-semibold">
                                        Subtotal
                                    </th>
                                    <th className="px-3 py-2 text-center font-semibold">
                                        Discount
                                    </th>
                                    {isInvoice && (
                                        <>
                                            <th className="px-3 py-2 text-center font-semibold">
                                                Paid
                                            </th>
                                            <th className="px-3 py-2 text-center font-semibold">
                                                Balance Due
                                            </th>
                                        </>
                                    )}
                                    <th className="px-3 py-2 text-center font-semibold">
                                        Total
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr className="border border-t-0 border-neutral-300 bg-white">
                                    <td className="px-3 py-2.5 text-center font-semibold text-neutral-900 tabular-nums">
                                        {formatQty(totalQty)}
                                    </td>
                                    <td className="px-3 py-2.5 text-center font-semibold whitespace-nowrap text-neutral-900 tabular-nums">
                                        {formatMoney(subtotalAmount)}
                                    </td>
                                    <td className="px-3 py-2.5 text-center font-semibold whitespace-nowrap text-neutral-900 tabular-nums">
                                        {formatMoney(discountAmount)}
                                    </td>
                                    {isInvoice && (
                                        <>
                                            <td className="px-3 py-2.5 text-center font-semibold whitespace-nowrap text-emerald-700 tabular-nums">
                                                {formatMoney(totalPaid)}
                                            </td>
                                            <td
                                                className={`px-3 py-2.5 text-center font-semibold whitespace-nowrap tabular-nums ${
                                                    balanceDue > 0
                                                        ? 'text-rose-700'
                                                        : 'text-emerald-700'
                                                }`}
                                            >
                                                {formatMoney(balanceDue)}
                                            </td>
                                        </>
                                    )}
                                    <td className="px-3 py-2.5 text-center font-bold whitespace-nowrap text-neutral-900 tabular-nums">
                                        {formatMoney(grandTotal)}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    {/* Payment Details & Notes */}
                    {(isInvoice || isQuote || finance.notes) && (
                        <div className="finance-print-avoid-break mt-6 grid grid-cols-1 gap-4 border-t border-neutral-200 pt-4 text-xs sm:grid-cols-2">
                            {(isInvoice || isQuote) && (
                                <div className="space-y-1">
                                    <h2 className="text-[11px] font-bold tracking-wider text-neutral-700 uppercase">
                                        Payment Details
                                    </h2>
                                    <p className="text-neutral-700">
                                        <span className="font-semibold text-neutral-900">
                                            Merchant Number:{' '}
                                        </span>
                                        <span className="font-mono font-semibold">
                                            65 21 09
                                        </span>
                                    </p>
                                    <p className="text-neutral-700">
                                        <span className="font-semibold text-neutral-900">
                                            Payment Code:{' '}
                                        </span>
                                        <span className="font-mono font-semibold">
                                            {'*789*652109*$#'}
                                        </span>
                                    </p>
                                    <p className="text-neutral-600">
                                        Replace $ with the amount you wish to
                                        pay.
                                        {isQuote &&
                                            ' Pay only after the quotation is accepted and payment is agreed.'}
                                    </p>
                                    <p className="text-neutral-600">
                                        Use{' '}
                                        <span className="font-semibold text-neutral-800">
                                            {finance.invoice_number}
                                        </span>{' '}
                                        as your payment reference.
                                    </p>
                                </div>
                            )}

                            {finance.notes && (
                                <div className="space-y-1">
                                    <h2 className="text-[11px] font-bold tracking-wider text-neutral-700 uppercase">
                                        {isQuote
                                            ? 'Terms & Notes'
                                            : 'Payment Notes'}
                                    </h2>
                                    <p className="whitespace-pre-wrap text-neutral-700">
                                        {finance.notes}
                                    </p>
                                </div>
                            )}
                        </div>
                    )}

                    {/* Bottom Footer */}
                    <div className="finance-print-avoid-break mt-6 border-t border-neutral-200 pt-3 text-center text-[11px] text-neutral-500">
                        Thank you for your business! · {companyName}
                    </div>
                </div>
            </div>

            <style>{`
                .finance-print-qr svg {
                    display: block;
                    width: 100%;
                    height: 100%;
                }

                @page {
                    size: A4 portrait;
                    margin: 11mm 12mm;
                }

                @media print {
                    @page {
                        size: A4 portrait;
                        margin: 11mm 12mm;
                    }

                    html,
                    body,
                    #app,
                    [data-slot="sidebar-wrapper"],
                    [data-slot="sidebar-inset"] {
                        display: block !important;
                        width: 100% !important;
                        min-width: 0 !important;
                        min-height: 0 !important;
                        height: auto !important;
                        margin: 0 !important;
                        padding: 0 !important;
                        border: 0 !important;
                        border-radius: 0 !important;
                        box-shadow: none !important;
                        overflow: visible !important;
                        background: #ffffff !important;
                        color: #111827 !important;
                    }

                    [data-slot="sidebar"],
                    [data-slot="sidebar-trigger"],
                    [data-slot="sidebar-rail"],
                    [data-sonner-toaster],
                    header,
                    nav,
                    aside,
                    .no-print {
                        display: none !important;
                    }

                    .finance-print-page {
                        display: block !important;
                        width: 100% !important;
                        min-height: 0 !important;
                        height: auto !important;
                        margin: 0 !important;
                        padding: 0 !important;
                        background: #ffffff !important;
                    }

                    .finance-print-sheet {
                        display: block !important;
                        width: 100% !important;
                        max-width: none !important;
                        min-height: 0 !important;
                        height: auto !important;
                        margin: 0 !important;
                        padding: 6mm 0 2mm 0 !important;
                        border: 0 !important;
                        border-radius: 0 !important;
                        box-shadow: none !important;
                        background: #ffffff !important;
                        color: #111827 !important;
                    }

                    .finance-print-table thead {
                        display: table-header-group;
                    }

                    .finance-print-table tr,
                    .finance-print-avoid-break {
                        break-inside: avoid;
                        page-break-inside: avoid;
                    }

                    * {
                        -webkit-print-color-adjust: exact !important;
                        print-color-adjust: exact !important;
                    }
                }
            `}</style>
        </>
    );
}

FinancePrint.layout = {
    breadcrumbs: [
        { title: 'Finance', href: '/finance-report' },
        { title: 'Print Document' },
    ],
};
