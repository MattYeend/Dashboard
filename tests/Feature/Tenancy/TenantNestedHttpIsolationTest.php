<?php

declare(strict_types=1);

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Milestone;
use App\Models\Organisation;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Project;
use App\Models\Quote;
use App\Models\QuoteItem;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\Concerns\ActsAsOrganisationMember;

uses(
    LazilyRefreshDatabase::class,
    ActsAsOrganisationMember::class
);

beforeEach(function () {
    $this->setUpOrganisationIsolation();
});

afterEach(function () {
    Organisation::forgetCurrent();
});

describe('invoice items', function () {
    test(
        'returns 404 when another organisation\'s invoice item is requested',
        function () {
            $invoice = $this->organisationA->execute(
                fn () => Invoice::factory()->create(),
            );

            $item = $this->organisationA->execute(
                fn () => InvoiceItem::factory()->create([
                    'invoice_id' => $invoice->id,
                ]),
            );

            $userB = $this->memberOf($this->organisationB);

            $responses = [
                'show' => $this
                    ->actingAsMemberOf(
                        $this->organisationB,
                        $userB,
                    )
                    ->get(
                        route(
                            'invoices.items.show',
                            [$invoice->id, $item->id],
                        ),
                    )
                    ->status(),

                'edit' => $this
                    ->actingAsMemberOf(
                        $this->organisationB,
                        $userB,
                    )
                    ->get(
                        route(
                            'invoices.items.edit',
                            [$invoice->id, $item->id],
                        ),
                    )
                    ->status(),

                'update' => $this
                    ->actingAsMemberOf(
                        $this->organisationB,
                        $userB,
                    )
                    ->put(
                        route(
                            'invoices.items.update',
                            [$invoice->id, $item->id],
                        ),
                        [],
                    )
                    ->status(),

                'destroy' => $this
                    ->actingAsMemberOf(
                        $this->organisationB,
                        $userB,
                    )
                    ->delete(
                        route(
                            'invoices.items.destroy',
                            [$invoice->id, $item->id],
                        ),
                    )
                    ->status(),
            ];

            expect($responses)->toBe([
                'show' => 404,
                'edit' => 404,
                'update' => 404,
                'destroy' => 404,
            ]);

            expect(
                InvoiceItem::withoutGlobalScopes()
                    ->whereKey($item->id)
                    ->exists(),
            )->toBeTrue();
        },
    );

    test(
        'does not bulk delete another organisation\'s invoice items',
        function () {
            $invoice = $this->organisationA->execute(
                fn () => Invoice::factory()->create(),
            );

            $item = $this->organisationA->execute(
                fn () => InvoiceItem::factory()->create([
                    'invoice_id' => $invoice->id,
                ]),
            );

            $userB = $this->memberOf($this->organisationB);

            $this
                ->actingAsMemberOf(
                    $this->organisationB,
                    $userB,
                )
                ->post(
                    route(
                        'invoices.items.bulk.delete',
                        $invoice->id,
                    ),
                    [
                        'ids' => [$item->id],
                    ],
                );

            expect(
                InvoiceItem::withoutGlobalScopes()
                    ->whereKey($item->id)
                    ->whereNull('deleted_at')
                    ->exists(),
            )->toBeTrue();
        },
    );

    test(
        'cannot even reach the invoice item through its own invoice from a different organisation',
        function () {
            $invoice = $this->organisationA->execute(
                fn () => Invoice::factory()->create(),
            );

            $item = $this->organisationA->execute(
                fn () => InvoiceItem::factory()->create([
                    'invoice_id' => $invoice->id,
                ]),
            );

            $userB = $this->memberOf($this->organisationB);

            // The parent invoice itself should already 404 for organisation B,
            // independent of the item route - confirms the leak isn't only
            // caught at the child level.
            $this
                ->actingAsMemberOf(
                    $this->organisationB,
                    $userB,
                )
                ->get(
                    route(
                        'invoices.show',
                        $invoice->id,
                    ),
                )
                ->assertStatus(404);
        },
    );
});

describe('pipeline stages', function () {
    test(
        'returns 404 when another organisation\'s pipeline stage is requested',
        function () {
            $pipeline = $this->organisationA->execute(
                fn () => Pipeline::factory()->create(),
            );

            $stage = $this->organisationA->execute(
                fn () => PipelineStage::factory()->create([
                    'pipeline_id' => $pipeline->id,
                ]),
            );

            $userB = $this->memberOf($this->organisationB);

            $responses = [
                'show' => $this
                    ->actingAsMemberOf(
                        $this->organisationB,
                        $userB,
                    )
                    ->get(
                        route(
                            'pipelines.stages.show',
                            [$pipeline->id, $stage->id],
                        ),
                    )
                    ->status(),

                'edit' => $this
                    ->actingAsMemberOf(
                        $this->organisationB,
                        $userB,
                    )
                    ->get(
                        route(
                            'pipelines.stages.edit',
                            [$pipeline->id, $stage->id],
                        ),
                    )
                    ->status(),

                'update' => $this
                    ->actingAsMemberOf(
                        $this->organisationB,
                        $userB,
                    )
                    ->put(
                        route(
                            'pipelines.stages.update',
                            [$pipeline->id, $stage->id],
                        ),
                        [],
                    )
                    ->status(),

                'destroy' => $this
                    ->actingAsMemberOf(
                        $this->organisationB,
                        $userB,
                    )
                    ->delete(
                        route(
                            'pipelines.stages.destroy',
                            [$pipeline->id, $stage->id],
                        ),
                    )
                    ->status(),
            ];

            expect($responses)->toBe([
                'show' => 404,
                'edit' => 404,
                'update' => 404,
                'destroy' => 404,
            ]);

            expect(
                PipelineStage::withoutGlobalScopes()
                    ->whereKey($stage->id)
                    ->exists(),
            )->toBeTrue();
        },
    );

    test(
        'does not bulk delete another organisation\'s pipeline stages',
        function () {
            $pipeline = $this->organisationA->execute(
                fn () => Pipeline::factory()->create(),
            );

            $stage = $this->organisationA->execute(
                fn () => PipelineStage::factory()->create([
                    'pipeline_id' => $pipeline->id,
                ]),
            );

            $userB = $this->memberOf($this->organisationB);

            $this
                ->actingAsMemberOf(
                    $this->organisationB,
                    $userB,
                )
                ->post(
                    route(
                        'pipelines.stages.bulk.delete',
                        $pipeline->id,
                    ),
                    [
                        'ids' => [$stage->id],
                    ],
                );

            expect(
                PipelineStage::withoutGlobalScopes()
                    ->whereKey($stage->id)
                    ->whereNull('deleted_at')
                    ->exists(),
            )->toBeTrue();
        },
    );

    test(
        'cannot even reach the pipeline stage through its own pipeline from a different organisation',
        function () {
            $pipeline = $this->organisationA->execute(
                fn () => Pipeline::factory()->create(),
            );

            $userB = $this->memberOf($this->organisationB);

            $this
                ->actingAsMemberOf(
                    $this->organisationB,
                    $userB,
                )
                ->get(
                    route(
                        'pipelines.show',
                        $pipeline->id,
                    ),
                )
                ->assertStatus(404);
        },
    );
});

describe('quote items', function () {
    test(
        'returns 404 when another organisation\'s quote item is requested',
        function () {
            $quote = $this->organisationA->execute(
                fn () => Quote::factory()->create(),
            );

            $item = $this->organisationA->execute(
                fn () => QuoteItem::factory()->create([
                    'quote_id' => $quote->id,
                ]),
            );

            $userB = $this->memberOf($this->organisationB);

            $responses = [
                'show' => $this
                    ->actingAsMemberOf(
                        $this->organisationB,
                        $userB,
                    )
                    ->get(
                        route(
                            'quotes.items.show',
                            [$quote->id, $item->id],
                        ),
                    )
                    ->status(),

                'edit' => $this
                    ->actingAsMemberOf(
                        $this->organisationB,
                        $userB,
                    )
                    ->get(
                        route(
                            'quotes.items.edit',
                            [$quote->id, $item->id],
                        ),
                    )
                    ->status(),

                'update' => $this
                    ->actingAsMemberOf(
                        $this->organisationB,
                        $userB,
                    )
                    ->put(
                        route(
                            'quotes.items.update',
                            [$quote->id, $item->id],
                        ),
                        [],
                    )
                    ->status(),

                'destroy' => $this
                    ->actingAsMemberOf(
                        $this->organisationB,
                        $userB,
                    )
                    ->delete(
                        route(
                            'quotes.items.destroy',
                            [$quote->id, $item->id],
                        ),
                    )
                    ->status(),
            ];

            expect($responses)->toBe([
                'show' => 404,
                'edit' => 404,
                'update' => 404,
                'destroy' => 404,
            ]);

            expect(
                QuoteItem::withoutGlobalScopes()
                    ->whereKey($item->id)
                    ->exists(),
            )->toBeTrue();
        },
    );

    test(
        'does not bulk delete another organisation\'s quote items',
        function () {
            $quote = $this->organisationA->execute(
                fn () => Quote::factory()->create(),
            );

            $item = $this->organisationA->execute(
                fn () => QuoteItem::factory()->create([
                    'quote_id' => $quote->id,
                ]),
            );

            $userB = $this->memberOf($this->organisationB);

            $this
                ->actingAsMemberOf(
                    $this->organisationB,
                    $userB,
                )
                ->post(
                    route(
                        'quotes.items.bulk.delete',
                        $quote->id,
                    ),
                    [
                        'ids' => [$item->id],
                    ],
                );

            expect(
                QuoteItem::withoutGlobalScopes()
                    ->whereKey($item->id)
                    ->whereNull('deleted_at')
                    ->exists(),
            )->toBeTrue();
        },
    );

    test(
        'cannot even reach the quote item through its own quote from a different organisation',
        function () {
            $quote = $this->organisationA->execute(
                fn () => Quote::factory()->create(),
            );

            $userB = $this->memberOf($this->organisationB);

            $this
                ->actingAsMemberOf(
                    $this->organisationB,
                    $userB,
                )
                ->get(
                    route(
                        'quotes.show',
                        $quote->id,
                    ),
                )
                ->assertStatus(404);
        },
    );
});

describe('milestones', function () {
    test(
        'returns 404 when another organisation\'s milestone is requested',
        function () {
            $project = $this->organisationA->execute(
                fn () => Project::factory()->create(),
            );

            $milestone = $this->organisationA->execute(
                fn () => Milestone::factory()->create([
                    'project_id' => $project->id,
                ]),
            );

            $userB = $this->memberOf($this->organisationB);

            $responses = [
                'show' => $this
                    ->actingAsMemberOf(
                        $this->organisationB,
                        $userB,
                    )
                    ->get(
                        route(
                            'projects.milestones.show',
                            [$project->id, $milestone->id],
                        ),
                    )
                    ->status(),

                'edit' => $this
                    ->actingAsMemberOf(
                        $this->organisationB,
                        $userB,
                    )
                    ->get(
                        route(
                            'projects.milestones.edit',
                            [$project->id, $milestone->id],
                        ),
                    )
                    ->status(),

                'update' => $this
                    ->actingAsMemberOf(
                        $this->organisationB,
                        $userB,
                    )
                    ->put(
                        route(
                            'projects.milestones.update',
                            [$project->id, $milestone->id],
                        ),
                        [],
                    )
                    ->status(),

                'destroy' => $this
                    ->actingAsMemberOf(
                        $this->organisationB,
                        $userB,
                    )
                    ->delete(
                        route(
                            'projects.milestones.destroy',
                            [$project->id, $milestone->id],
                        ),
                    )
                    ->status(),
            ];

            expect($responses)->toBe([
                'show' => 404,
                'edit' => 404,
                'update' => 404,
                'destroy' => 404,
            ]);

            expect(
                Milestone::withoutGlobalScopes()
                    ->whereKey($milestone->id)
                    ->exists(),
            )->toBeTrue();
        },
    );

    test(
        'does not bulk delete another organisation\'s milestones',
        function () {
            $project = $this->organisationA->execute(
                fn () => Project::factory()->create(),
            );

            $milestone = $this->organisationA->execute(
                fn () => Milestone::factory()->create([
                    'project_id' => $project->id,
                ]),
            );

            $userB = $this->memberOf($this->organisationB);

            $this
                ->actingAsMemberOf(
                    $this->organisationB,
                    $userB,
                )
                ->post(
                    route(
                        'projects.milestones.bulk.delete',
                        $project->id,
                    ),
                    [
                        'ids' => [$milestone->id],
                    ],
                );

            expect(
                Milestone::withoutGlobalScopes()
                    ->whereKey($milestone->id)
                    ->whereNull('deleted_at')
                    ->exists(),
            )->toBeTrue();
        },
    );

    test(
        'cannot even reach the milestone through its own project from a different organisation',
        function () {
            $project = $this->organisationA->execute(
                fn () => Project::factory()->create(),
            );

            $userB = $this->memberOf($this->organisationB);

            // The parent project itself should already 404 for organisation B,
            // independent of the milestone route - confirms the leak isn't
            // only caught at the child level.
            $this
                ->actingAsMemberOf(
                    $this->organisationB,
                    $userB,
                )
                ->get(
                    route(
                        'projects.show',
                        $project->id,
                    ),
                )
                ->assertStatus(404);
        },
    );
});
