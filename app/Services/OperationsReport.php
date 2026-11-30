<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DemoRequest;
use App\Models\Finance;
use App\Models\Inventory;
use App\Models\Maintenance;
use App\Models\Property;
use App\Models\RepairRequest;
use App\Models\ServiceCatalog;
use App\Models\Unit;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Date-filtered management reports: properties, inquiries, services, activity.
 */
class OperationsReport
{
    public const PRESETS = ['today', 'week', 'month', 'year', 'custom'];

    /**
     * Resolve the reporting period from the request. Defaults to this month.
     *
     * @return array{preset: string, from: CarbonImmutable, to: CarbonImmutable}
     */
    public function period(Request $request): array
    {
        $now = CarbonImmutable::now();
        $preset = $request->query('preset');

        if ($request->filled('from') || $request->filled('to')) {
            $preset = 'custom';
        }

        return match ($preset) {
            'today' => ['preset' => 'today', 'from' => $now->startOfDay(), 'to' => $now->endOfDay()],
            'week' => ['preset' => 'week', 'from' => $now->startOfWeek(), 'to' => $now->endOfWeek()],
            'year' => ['preset' => 'year', 'from' => $now->startOfYear(), 'to' => $now->endOfYear()],
            'custom' => [
                'preset' => 'custom',
                'from' => CarbonImmutable::parse((string) $request->query('from', $now->startOfMonth()->toDateString()))->startOfDay(),
                'to' => CarbonImmutable::parse((string) $request->query('to', $now->toDateString()))->endOfDay(),
            ],
            default => ['preset' => 'month', 'from' => $now->startOfMonth(), 'to' => $now->endOfMonth()],
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function build(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [
            'properties' => $this->properties($from, $to),
            'inquiries' => $this->inquiries($from, $to),
            'services' => $this->services($from, $to),
            'activity' => $this->activity($from, $to),
            'operations' => $this->operations($from, $to),
        ];
    }

    /** @return array<string, mixed> */
    private function properties(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [
            'total' => Property::count(),
            'active' => Property::where('status', 'active')->count(),
            'unpublished' => Property::where('status', '!=', 'active')->count(),
            'newInPeriod' => Property::whereBetween('created_at', [$from, $to])->count(),
            'byType' => Property::query()->selectRaw('property_type as label, count(*) as total')
                ->groupBy('property_type')->orderByDesc('total')->get()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function inquiries(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $requests = RepairRequest::query()->whereBetween('created_at', [$from, $to]);
        $demo = DemoRequest::query()->whereBetween('created_at', [$from, $to]);

        $perDay = (clone $requests)->pluck('created_at')
            ->countBy(fn ($date) => $date->format('Y-m-d'));

        $series = [];
        for ($day = $from->startOfDay(); $day <= $to; $day = $day->addDay()) {
            $key = $day->format('Y-m-d');
            $series[] = ['date' => $key, 'total' => (int) ($perDay[$key] ?? 0)];
        }

        return [
            'total' => (clone $requests)->count(),
            'demoRequests' => (clone $demo)->count(),
            'converted' => (clone $requests)->where('status', 'converted')->count(),
            'byStatus' => (clone $requests)->selectRaw('status as label, count(*) as total')
                ->groupBy('status')->orderByDesc('total')->get()->all(),
            'byArea' => (clone $requests)->whereNotNull('area')->selectRaw('area as label, count(*) as total')
                ->groupBy('area')->orderByDesc('total')->limit(10)->get()->all(),
            'series' => $series,
        ];
    }

    /** @return array<string, mixed> */
    private function services(CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [
            'total' => ServiceCatalog::count(),
            'active' => ServiceCatalog::where('status', 'active')->count(),
            'byCategory' => ServiceCatalog::query()->selectRaw('category as label, count(*) as total')
                ->groupBy('category')->orderBy('category')->get()->all(),
            'inquiriesByService' => RepairRequest::query()->whereBetween('created_at', [$from, $to])
                ->selectRaw('service as label, count(*) as total')
                ->groupBy('service')->orderByDesc('total')->get()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function activity(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $logs = AuditLog::query()->whereBetween('created_at', [$from, $to]);

        return [
            'total' => (clone $logs)->count(),
            'byAction' => (clone $logs)->selectRaw('action as label, count(*) as total')
                ->groupBy('action')->orderByDesc('total')->get()->all(),
            'bySubject' => (clone $logs)->selectRaw('subject_type as label, count(*) as total')
                ->groupBy('subject_type')->orderByDesc('total')->limit(10)->get()->all(),
            'recent' => (clone $logs)->latest('created_at')->limit(15)->get()
                ->map(fn (AuditLog $log) => [
                    'when' => $log->created_at->format('Y-m-d H:i'),
                    'actor' => $log->actor_name ?? 'System',
                    'action' => $log->action,
                    'record' => $log->record_name,
                ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function operations(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $units = Unit::count();
        $occupied = Unit::where('status', 'occupied')->count();
        $maintenance = Maintenance::query()->whereBetween('created_at', [$from, $to]);
        $invoices = Finance::query()->where('type', 'invoice')->whereBetween('created_at', [$from, $to]);

        return [
            'occupancyRate' => $units > 0 ? round($occupied / $units * 100, 1) : 0,
            'totalUnits' => $units,
            'occupiedUnits' => $occupied,
            'maintenanceTotal' => (clone $maintenance)->count(),
            'maintenanceOpen' => (clone $maintenance)->where('status', 'open')->count(),
            'maintenanceInProgress' => (clone $maintenance)->where('status', 'in_progress')->count(),
            'maintenanceCompleted' => (clone $maintenance)->where('status', 'completed')->count(),
            'revenue' => (float) (clone $invoices)->sum('amount'),
            'paid' => (float) (clone $invoices)->sum('paid_amount'),
            'balance' => (float) (clone $invoices)->sum('balance'),
            'expenses' => (float) Finance::where('type', 'expense')->whereBetween('created_at', [$from, $to])->sum('amount'),
            'lowStock' => Inventory::whereIn('status', ['low_stock', 'out_of_stock'])->count(),
        ];
    }
}
