<?php

use App\Models\Property;
use App\Models\RepairRequest;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => $this->actingAs(User::factory()->create()));

it('defaults to this month and counts records inside the period only', function () {
    RepairRequest::create(['name' => 'A', 'phone' => '1', 'service' => 'Plumbing', 'status' => 'new']);
    $old = RepairRequest::create(['name' => 'B', 'phone' => '2', 'service' => 'Plumbing', 'status' => 'new']);
    $old->forceFill(['created_at' => now()->subYears(2)])->save();

    $this->get('/reports')->assertOk()->assertInertia(fn (Assert $p) => $p
        ->component('reports/index')
        ->where('period.preset', 'month')
        ->where('report.inquiries.total', 1));
});

it('filters by a custom date range', function () {
    $old = RepairRequest::create(['name' => 'B', 'phone' => '2', 'service' => 'Plumbing', 'status' => 'new']);
    $old->forceFill(['created_at' => '2025-03-10 10:00:00'])->save();

    $this->get('/reports?from=2025-03-01&to=2025-03-31')->assertInertia(fn (Assert $p) => $p
        ->where('period.preset', 'custom')
        ->where('report.inquiries.total', 1)
        ->has('report.inquiries.series', 31));
});

it('rejects an end date earlier than the start date', function () {
    $this->get('/reports?from=2025-03-10&to=2025-03-01')->assertSessionHasErrors('to');
});

it('reports property totals', function () {
    Property::create(['name' => 'Tower', 'property_type' => 'apartment', 'status' => 'active']);

    $this->get('/reports?preset=year')->assertInertia(fn (Assert $p) => $p
        ->where('report.properties.total', 1)
        ->where('report.properties.newInPeriod', 1));
});

it('exports the report as csv and xlsx', function () {
    $this->get('/reports/export?format=csv&from=2025-03-01&to=2025-03-31')
        ->assertOk()->assertHeader('content-disposition');
    $this->get('/reports/export?format=xlsx')->assertOk();
});
