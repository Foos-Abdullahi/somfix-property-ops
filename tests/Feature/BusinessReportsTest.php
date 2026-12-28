<?php

use App\Models\Finance;
use App\Models\Lead;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function reportsUser(): User
{
    return User::factory()->create(['role_id' => Role::where('slug', 'administrator')->sole()->id, 'is_active' => true]);
}

/** Money and percentages arrive as JSON floats, so compare them by value rather than by type. */
function reportEq(float|int $expected): Closure
{
    return fn ($actual) => abs((float) $actual - $expected) < 0.001;
}

/** @param array<string, mixed> $attributes */
function reportDoc(string $type, string $status, float $amount, float $paid = 0, array $attributes = []): Finance
{
    return Finance::factory()->create([
        'type' => $type,
        'status' => $status,
        'currency' => 'USD',
        'amount' => $amount,
        'paid_amount' => $paid,
        'balance' => $amount - $paid,
        'property_id' => null,
        'unit_id' => null,
        'tenant_id' => null,
        'due_date' => now()->addDays(10),
        ...$attributes,
    ]);
}

it('sums sent invoices per day and ignores drafts, cancelled, quotes and other currencies', function () {
    reportDoc('invoice', 'sent', 100, 40);
    reportDoc('invoice', 'paid', 50, 50);
    reportDoc('invoice', 'draft', 999);
    reportDoc('invoice', 'cancelled', 999);
    reportDoc('quote', 'sent', 999);
    reportDoc('invoice', 'sent', 999, 0, ['currency' => 'SOS']);
    reportDoc('invoice', 'sent', 70, 0, ['created_at' => now()->subDays(3)]);

    $this->actingAs(reportsUser())->get('/reports/sales?period=day')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('reports/sales')
        ->where('period', 'day')
        ->where('currency', 'USD')
        ->where('totals.invoices', 3)
        ->where('totals.sales', reportEq(220))
        ->where('totals.collected', reportEq(90))
        ->where('totals.outstanding', reportEq(130))
        ->has('rows', 30)
        ->where('rows.29.sales', reportEq(150))
        ->where('rows.26.sales', reportEq(70)));
});

it('groups sales by week', function () {
    reportDoc('invoice', 'sent', 100);
    reportDoc('invoice', 'sent', 30, 0, ['created_at' => now()->subWeeks(2)]);

    $this->actingAs(reportsUser())->get('/reports/sales?period=week')->assertInertia(fn (Assert $page) => $page
        ->has('rows', 12)
        ->where('rows.11.sales', reportEq(100))
        ->where('rows.9.sales', reportEq(30))
        ->where('totals.sales', reportEq(130)));
});

it('groups sales by month', function () {
    reportDoc('invoice', 'sent', 100);
    reportDoc('invoice', 'sent', 25, 0, ['created_at' => now()->subMonthNoOverflow()]);

    $this->actingAs(reportsUser())->get('/reports/sales?period=month')->assertInertia(fn (Assert $page) => $page
        ->has('rows', 12)
        ->where('rows.11.sales', reportEq(100))
        ->where('rows.10.sales', reportEq(25))
        ->where('totals.sales', reportEq(125)));
});

it('honours a custom date range, falls back on bad input and caps huge ranges', function () {
    $day = now()->subDays(5);
    reportDoc('invoice', 'sent', 100, 0, ['created_at' => $day->copy()->setTime(9, 0)]);
    $user = reportsUser();

    $range = '&from='.$day->copy()->subDay()->toDateString().'&to='.$day->copy()->addDay()->toDateString();
    $this->actingAs($user)->get('/reports/sales?period=day'.$range)->assertInertia(fn (Assert $page) => $page
        ->has('rows', 3)
        ->where('rows.1.sales', reportEq(100))
        ->where('totals.sales', reportEq(100)));

    $this->actingAs($user)->get('/reports/sales?period=bogus&currency=EUR&from=nope&to=also-nope')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('period', 'day')
        ->where('currency', 'USD')
        ->has('rows', 30));

    $this->actingAs($user)->get('/reports/sales?period=day&from=2000-01-01')->assertInertia(fn (Assert $page) => $page->has('rows', 366));
});

it('lists unpaid invoices with how late each is, and filters by age', function () {
    reportDoc('invoice', 'sent', 100, 0, ['invoice_number' => 'INV-FUTURE']);
    reportDoc('invoice', 'partially_paid', 200, 50, ['invoice_number' => 'INV-LATE', 'due_date' => now()->subDays(45)]);
    reportDoc('invoice', 'overdue', 300, 0, ['invoice_number' => 'INV-OLD', 'due_date' => now()->subDays(120)]);
    reportDoc('invoice', 'paid', 400, 400, ['invoice_number' => 'INV-PAID']);
    reportDoc('invoice', 'draft', 500, 0, ['invoice_number' => 'INV-DRAFT']);
    reportDoc('invoice', 'cancelled', 600, 0, ['invoice_number' => 'INV-CANCELLED']);
    reportDoc('quote', 'sent', 700, 0, ['invoice_number' => 'QUO-1']);

    $user = reportsUser();
    $this->actingAs($user)->get('/reports/unpaid-invoices')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('reports/unpaid-invoices')
        ->where('summary.count', 3)
        ->where('summary.outstanding', reportEq(550))
        ->where('summary.overdueCount', 2)
        ->where('summary.overdueAmount', reportEq(450))
        ->where('summary.oldestDays', 120)
        ->where('summary.partial', 1)
        ->where('rows.0.invoice_number', 'INV-OLD')
        ->where('rows.1.aging', '31_60')
        ->where('rows.2.aging', 'current')
        ->where('buckets.0.key', 'current')
        ->where('buckets.4.amount', reportEq(300)));

    $this->actingAs($user)->get('/reports/unpaid-invoices?aging=31_60')->assertInertia(fn (Assert $page) => $page
        ->has('rows', 1)
        ->where('rows.0.invoice_number', 'INV-LATE')
        ->where('totals.balance', reportEq(150))
        ->where('summary.count', 3));
});

it('reports sent, accepted and rejected quotations with a win rate', function () {
    reportDoc('quote', 'sent', 100);
    reportDoc('quote', 'accepted', 200);
    reportDoc('quote', 'accepted', 300);
    reportDoc('quote', 'rejected', 400);
    reportDoc('quote', 'draft', 999);
    reportDoc('quote', 'expired', 999);
    reportDoc('invoice', 'sent', 999);
    reportDoc('quote', 'rejected', 999, 0, ['currency' => 'SOS']);

    $user = reportsUser();
    $this->actingAs($user)->get('/reports/quotations')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('reports/quotations')
        ->where('summary.sent.count', 1)
        ->where('summary.accepted.count', 2)
        ->where('summary.accepted.value', reportEq(500))
        ->where('summary.rejected.count', 1)
        ->where('summary.total.count', 4)
        ->where('summary.winRate', reportEq(66.7))
        ->has('rows', 4));

    $this->actingAs($user)->get('/reports/quotations?status=rejected')->assertInertia(fn (Assert $page) => $page
        ->has('rows', 1)
        ->where('rows.0.status', 'rejected')
        ->where('summary.total.count', 4));
});

it('shows which invoice an accepted quotation became', function () {
    $quote = reportDoc('quote', 'draft', 250, 0, ['invoice_number' => 'QUO-9']);
    $user = reportsUser();
    $this->actingAs($user)->post('/finance/quotations/'.$quote->id.'/convert')->assertRedirect();

    $this->get('/reports/quotations')->assertInertia(fn (Assert $page) => $page
        ->where('summary.accepted.count', 1)
        ->where('summary.converted', 1)
        ->where('rows.0.invoice', fn ($number) => str_starts_with($number, 'INV-')));
});

it('lets staff mark a quotation accepted or rejected, but not an invoice', function () {
    $quote = reportDoc('quote', 'sent', 100);
    $invoice = reportDoc('invoice', 'sent', 100);
    $this->actingAs(reportsUser());

    $this->put('/finance/quotations/'.$quote->id, ['status' => 'rejected'])->assertSessionHasNoErrors();
    expect($quote->fresh()->status)->toBe('rejected');

    $this->put('/finance/invoices/'.$invoice->id, ['status' => 'rejected'])->assertSessionHasErrors('status');
});

/** @param array<string, mixed> $attributes */
function reportLead(string $status, string $source, string $service, ?float $value = null, array $attributes = []): Lead
{
    $lead = Lead::create([
        'source' => $source,
        'service_category' => $service,
        'title' => "{$service} job",
        'description' => 'Needs doing',
        'status' => $status,
        'estimated_value' => $value,
    ]);

    if (isset($attributes['created_at'])) {
        $lead->forceFill(['created_at' => $attributes['created_at']])->save();
    }

    return $lead;
}

it('reports leads by pipeline stage, source and service with a conversion rate', function () {
    reportLead('new', 'website', 'Plumbing', 100);
    reportLead('contacted', 'phone', 'Plumbing', 200);
    reportLead('quoted', 'whatsapp', 'Electrical', 300);
    reportLead('converted', 'website', 'Plumbing', 400);
    reportLead('converted', 'referral', 'Electrical', 500);
    reportLead('closed', 'website', 'Painting');

    $user = reportsUser();
    $this->actingAs($user)->get('/reports/leads')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('reports/leads')
        ->where('summary.total', 6)
        ->where('summary.open', 3)
        ->where('summary.openValue', reportEq(600))
        ->where('summary.converted', 2)
        ->where('summary.convertedValue', reportEq(900))
        ->where('summary.closed', 1)
        ->where('summary.conversionRate', reportEq(33.3))
        ->has('stages', 6)
        ->where('stages.4.key', 'converted')
        ->where('stages.4.count', 2)
        ->where('sources.0.key', 'website')
        ->where('sources.0.count', 3)
        ->where('sources.0.converted', 1)
        ->where('sources.0.rate', reportEq(33.3))
        ->where('services.0.label', 'Plumbing')
        ->where('services.0.count', 3)
        ->has('trend', 12)
        ->where('trend.11.leads', 6)
        ->where('trend.11.converted', 2)
        ->has('rows', 6));

    $this->actingAs($user)->get('/reports/leads?status=converted')->assertInertia(fn (Assert $page) => $page
        ->has('rows', 2)
        ->where('summary.total', 6)
        ->where('totals.estimated_value', reportEq(900)));

    $this->actingAs($user)->get('/reports/leads?source=website&status=closed')->assertInertia(fn (Assert $page) => $page
        ->has('rows', 1)
        ->where('rows.0.status', 'closed'));

    $this->actingAs($user)->get('/reports/leads?status=bogus&source=bogus')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('status', null)
        ->where('source', null)
        ->has('rows', 6));
});

it('limits the leads report to a date range', function () {
    reportLead('new', 'website', 'Plumbing', 100);
    reportLead('converted', 'phone', 'Plumbing', 100, ['created_at' => now()->subDays(90)]);

    $this->actingAs(reportsUser())
        ->get('/reports/leads?from='.now()->subDays(10)->toDateString().'&to='.now()->toDateString())
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.total', 1)
            ->where('summary.converted', 0)
            ->has('rows', 1));
});

it('downloads each report as Excel and PDF', function () {
    reportDoc('invoice', 'sent', 100);
    reportDoc('quote', 'accepted', 100);
    $this->actingAs(reportsUser());

    reportLead('new', 'website', 'Plumbing', 50);
    foreach (['sales', 'leads', 'unpaid-invoices', 'quotations'] as $report) {
        $this->get("/reports/{$report}/export?format=xlsx")->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->get("/reports/{$report}/export?format=pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
    }
});

it('keeps the report pages behind login and the reports permission', function () {
    foreach (['sales', 'leads', 'unpaid-invoices', 'quotations'] as $report) {
        $this->get("/reports/{$report}")->assertRedirect(route('login'));
    }

    $this->actingAs(User::factory()->create(['role_id' => Role::where('slug', 'standard-user')->sole()->id, 'is_active' => true]))
        ->get('/reports/sales')->assertRedirect(route('account.show'));
});
