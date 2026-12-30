<?php

namespace Tests\Feature;

use App\Models\LeaseContract;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Invoices, EWA bills and payments could always be annotated; the tenant and
 * the agreement could not, so anything worth saying about either had to be
 * written on a document that happened to mention them.
 *
 * Both now carry a remark, and each side shows the other's — a note about the
 * party and a note about the agreement answer the same question, and keeping
 * them on separate screens only means reading two screens.
 */
class RemarksTest extends TestCase
{
    use RefreshDatabase;

    private function tenant(array $attrs = []): Tenant
    {
        return Tenant::create(array_merge([
            'name'        => 'Ahmed Al-Khalifa',
            'tenant_type' => 'individual',
        ], $attrs));
    }

    private function contract(Tenant $tenant, array $attrs = []): LeaseContract
    {
        return LeaseContract::create(array_merge([
            'date'               => '2026-01-01',
            'lease_agreement_no' => 'LC-0001',
            'tenant_id'          => $tenant->id,
            'tenant_name'        => $tenant->name,
            'property_name'      => 'Miknas Plaza 2',
            'unit'               => 'MP2 - 21',
            'lease_start_date'   => '2026-01-01',
            'lease_end_date'     => '2026-12-31',
        ], $attrs));
    }

    /** The payload a contract form must send for the request to pass. */
    private function contractPayload(Tenant $tenant, array $attrs = []): array
    {
        return array_merge([
            'date'             => '2026-01-01',
            'tenant_id'        => $tenant->id,
            'lease_start_date' => '2026-01-01',
            'lease_end_date'   => '2026-12-31',
            'vat_enabled'      => 0,
        ], $attrs);
    }

    // ── Saving ──────────────────────────────────────────────────────────

    public function test_a_remark_is_saved_when_a_tenant_is_created(): void
    {
        $this->post(route('tenants.store'), [
            'name'        => 'Gulf Trading WLL',
            'tenant_type' => 'company',
            'remarks'     => 'Invoices must be addressed to the finance office.',
        ])->assertRedirect(route('tenants.index', ['view' => 'none']));

        $this->assertSame(
            'Invoices must be addressed to the finance office.',
            Tenant::where('name', 'Gulf Trading WLL')->value('remarks'),
        );
    }

    public function test_a_remark_is_saved_when_a_tenant_is_edited(): void
    {
        $tenant = $this->tenant();

        $this->put(route('tenants.update', $tenant), [
            'name'        => $tenant->name,
            'tenant_type' => 'individual',
            'remarks'     => 'Prefers WhatsApp.',
        ])->assertRedirect(route('tenants.index'));

        $this->assertSame('Prefers WhatsApp.', $tenant->fresh()->remarks);
    }

    public function test_a_remark_is_saved_when_a_contract_is_created(): void
    {
        $tenant = $this->tenant();

        $this->post(route('lease-contracts.store'), $this->contractPayload($tenant, [
            'remarks' => 'Parking bay 14 is included in the rent.',
        ]))->assertSessionHasNoErrors();

        $this->assertSame(
            'Parking bay 14 is included in the rent.',
            LeaseContract::where('tenant_id', $tenant->id)->value('remarks'),
        );
    }

    public function test_a_remark_is_saved_when_a_contract_is_edited(): void
    {
        $tenant   = $this->tenant();
        $contract = $this->contract($tenant);

        $this->put(route('lease-contracts.update', $contract), $this->contractPayload($tenant, [
            'lease_agreement_no' => $contract->lease_agreement_no,
            'remarks'            => 'Rent reviewed each January.',
        ]));

        $this->assertSame('Rent reviewed each January.', $contract->fresh()->remarks);
    }

    /** Line breaks are why the field is a textarea; pre-line is why they survive. */
    public function test_a_remark_keeps_the_line_breaks_it_was_written_with(): void
    {
        $tenant = $this->tenant();

        $this->put(route('tenants.update', $tenant), [
            'name'        => $tenant->name,
            'tenant_type' => 'individual',
            'remarks'     => "Two things:\n- pays by cheque\n- chase on the 5th",
        ]);

        $this->assertSame("Two things:\n- pays by cheque\n- chase on the 5th", $tenant->fresh()->remarks);
    }

    // ── Validation ──────────────────────────────────────────────────────

    public function test_a_tenant_remark_over_the_column_length_is_a_field_error(): void
    {
        $tenant = $this->tenant();

        $this->from(route('tenants.edit', $tenant))
            ->put(route('tenants.update', $tenant), [
                'name'        => $tenant->name,
                'tenant_type' => 'individual',
                'remarks'     => str_repeat('a', 501),
            ])
            ->assertRedirect(route('tenants.edit', $tenant))
            ->assertSessionHasErrors('remarks');

        $this->assertNull($tenant->fresh()->remarks);
    }

    public function test_a_contract_remark_over_the_column_length_is_a_field_error(): void
    {
        $tenant   = $this->tenant();
        $contract = $this->contract($tenant);

        $this->from(route('lease-contracts.edit', $contract))
            ->put(route('lease-contracts.update', $contract), $this->contractPayload($tenant, [
                'lease_agreement_no' => $contract->lease_agreement_no,
                'remarks'            => str_repeat('a', 501),
            ]))
            ->assertSessionHasErrors('remarks');

        $this->assertNull($contract->fresh()->remarks);
    }

    public function test_a_remark_of_exactly_the_column_length_is_accepted(): void
    {
        $tenant = $this->tenant();

        $this->put(route('tenants.update', $tenant), [
            'name'        => $tenant->name,
            'tenant_type' => 'individual',
            'remarks'     => str_repeat('a', 500),
        ])->assertSessionHasNoErrors();

        $this->assertSame(500, strlen($tenant->fresh()->remarks));
    }

    // ── Both sides show both remarks ────────────────────────────────────

    public function test_the_contract_page_shows_its_own_remark_and_the_tenants(): void
    {
        $tenant   = $this->tenant(['remarks' => 'Chase this tenant on the 5th.']);
        $contract = $this->contract($tenant, ['remarks' => 'Parking bay 14 included.']);

        $this->get(route('lease-contracts.show', $contract))
            ->assertOk()
            ->assertSee('Parking bay 14 included.')
            ->assertSee('Chase this tenant on the 5th.')
            // Two paragraphs together are useless if you cannot tell whose
            // each one is, so the attribution is as load-bearing as the text.
            ->assertSee('On this contract')
            ->assertSee('On the tenant — Ahmed Al-Khalifa');
    }

    public function test_the_tenant_page_shows_its_own_remark_and_every_leases(): void
    {
        $tenant = $this->tenant(['remarks' => 'Chase this tenant on the 5th.']);
        $this->contract($tenant, ['remarks' => 'First lease note.']);
        $this->contract($tenant, [
            'lease_agreement_no' => 'LC-0002',
            'unit'               => 'MP2 - 22',
            'remarks'            => 'Second lease note.',
        ]);

        $this->get(route('tenants.show', $tenant))
            ->assertOk()
            ->assertSee('Chase this tenant on the 5th.')
            ->assertSee('First lease note.')
            ->assertSee('Second lease note.')
            ->assertSee('On this tenant')
            // Each lease is introduced by the flat it covers, so two notes on
            // one tenant can be told apart without opening either contract.
            ->assertSee('MP2 - 21, Miknas Plaza 2')
            ->assertSee('MP2 - 22, Miknas Plaza 2')
            ->assertSee('Lease LC-0001')
            ->assertSee('Lease LC-0002');
    }

    public function test_another_tenants_remark_does_not_appear_on_this_contract(): void
    {
        $mine   = $this->tenant(['remarks' => 'Mine.']);
        $theirs = $this->tenant(['name' => 'Someone Else', 'remarks' => 'Theirs.']);
        $this->contract($theirs, ['lease_agreement_no' => 'LC-0009', 'remarks' => 'Their lease.']);

        $contract = $this->contract($mine, ['remarks' => 'My lease.']);

        $this->get(route('lease-contracts.show', $contract))
            ->assertSee('My lease.')
            ->assertSee('Mine.')
            ->assertDontSee('Theirs.')
            ->assertDontSee('Their lease.');
    }

    // ── Empty ───────────────────────────────────────────────────────────

    public function test_an_unwritten_remark_on_the_record_in_hand_offers_to_be_written(): void
    {
        $tenant   = $this->tenant();
        $contract = $this->contract($tenant);

        $this->get(route('lease-contracts.show', $contract))
            ->assertOk()
            // §4.3c's rule: an empty field offers to be filled rather than
            // announcing that it is empty.
            ->assertSee('Add a remark to this contract')
            ->assertSee(route('lease-contracts.edit', $contract), false);
    }

    public function test_an_unwritten_remark_on_another_record_is_left_out(): void
    {
        $tenant   = $this->tenant();                       // no remark
        $contract = $this->contract($tenant, ['remarks' => 'Only the contract has one.']);

        $this->get(route('lease-contracts.show', $contract))
            ->assertSee('Only the contract has one.')
            // Nothing is on file for the tenant, and an absent note on a
            // different record is not this page's business.
            ->assertDontSee('On the tenant — Ahmed Al-Khalifa');
    }

    public function test_a_tenant_with_no_remark_and_no_leases_still_offers_to_be_written(): void
    {
        $tenant = $this->tenant();

        $this->get(route('tenants.show', $tenant))
            ->assertOk()
            ->assertSee('Add a remark to this tenant');
    }

    public function test_a_contract_with_no_tenant_still_renders_its_own_remark(): void
    {
        $contract = LeaseContract::create([
            'date'               => '2026-01-01',
            'lease_agreement_no' => 'LC-ORPHAN',
            'tenant_name'        => 'Imported, never matched',
            'lease_start_date'   => '2026-01-01',
            'lease_end_date'     => '2026-12-31',
            'remarks'            => 'Came in from the spreadsheet.',
        ]);

        $this->get(route('lease-contracts.show', $contract))
            ->assertOk()
            ->assertSee('Came in from the spreadsheet.')
            ->assertSee('On this contract');
    }

    // ── The forms carry the field ───────────────────────────────────────

    public function test_the_tenant_edit_form_carries_the_remarks_field(): void
    {
        $tenant = $this->tenant(['remarks' => 'Already on file.']);

        $this->get(route('tenants.edit', $tenant))
            ->assertOk()
            ->assertSee('name="remarks"', false)
            ->assertSee('Already on file.');
    }

    public function test_the_contract_edit_form_carries_the_remarks_field(): void
    {
        $tenant   = $this->tenant();
        $contract = $this->contract($tenant, ['remarks' => 'Already on file.']);

        $this->get(route('lease-contracts.edit', $contract))
            ->assertOk()
            ->assertSee('name="remarks"', false)
            ->assertSee('Already on file.');
    }

    public function test_the_contract_create_form_carries_the_remarks_field(): void
    {
        $this->get(route('lease-contracts.create'))
            ->assertOk()
            ->assertSee('name="remarks"', false);
    }

    public function test_the_tenant_list_add_form_carries_the_remarks_field(): void
    {
        $this->get(route('tenants.index'))
            ->assertOk()
            ->assertSee('name="remarks"', false);
    }

    // ── Which flat, in which building ───────────────────────────────────
    //
    // A remark on a lease is already tied to a flat and a building, because
    // the lease is. What was missing was any sign of it on screen: the panel
    // named leases by agreement number, which is what the filing cabinet
    // calls them, and hid every lease nobody had written on yet -- so there
    // was no way to aim a remark at one particular flat.

    public function test_a_lease_is_named_by_its_flat_and_building(): void
    {
        $tenant = $this->tenant();
        $this->contract($tenant, ['remarks' => 'Handover snags still open.']);

        $this->get(route('tenants.show', $tenant))
            ->assertOk()
            ->assertSee('MP2 - 21, Miknas Plaza 2')
            // The agreement number is still there, demoted to fine print.
            ->assertSee('Lease LC-0001');
    }

    public function test_every_lease_offers_a_remark_even_with_nothing_written_on_it(): void
    {
        $tenant = $this->tenant();
        $lease  = $this->contract($tenant);   // no remark at all

        $this->get(route('tenants.show', $tenant))
            ->assertOk()
            ->assertSee('MP2 - 21, Miknas Plaza 2')
            ->assertSee('Add a remark to this lease')
            // and the door leads to that lease's own form, on that field
            ->assertSee(route('lease-contracts.edit', [$lease, 'focus' => 'remarks']), false);
    }

    /** The whole point: five leases, five places, each separately writable. */
    public function test_a_tenant_in_two_buildings_can_tell_their_leases_apart(): void
    {
        $tenant = $this->tenant();

        $shop = $this->contract($tenant, [
            'lease_agreement_no' => 'LA/0381',
            'property_name'      => 'P7H Muharraq Bldg. 2',
            'unit'               => 'P7H-1130N-Shop4',
        ]);
        $office = $this->contract($tenant, [
            'lease_agreement_no' => 'LA/0246',
            'remarks'            => 'AC serviced in March.',
        ]);

        $this->get(route('tenants.show', $tenant))
            ->assertOk()
            ->assertSee('P7H-1130N-Shop4, P7H Muharraq Bldg. 2')
            ->assertSee('MP2 - 21, Miknas Plaza 2')
            ->assertSee(route('lease-contracts.edit', [$shop, 'focus' => 'remarks']), false)
            ->assertSee(route('lease-contracts.edit', [$office, 'focus' => 'remarks']), false);
    }

    public function test_the_contract_page_names_the_flat_its_remark_covers(): void
    {
        $tenant   = $this->tenant();
        $contract = $this->contract($tenant, ['remarks' => 'Parking bay 14 included.']);

        $this->get(route('lease-contracts.show', $contract))
            ->assertOk()
            ->assertSee('On this contract')
            ->assertSee('MP2 - 21, Miknas Plaza 2');
    }

    public function test_the_contract_form_says_which_flat_the_remark_is_for(): void
    {
        $tenant   = $this->tenant();
        $contract = $this->contract($tenant);

        $this->get(route('lease-contracts.edit', $contract))
            ->assertOk()
            ->assertSee('About MP2 - 21, Miknas Plaza 2.');
    }

    public function test_the_tenant_form_says_the_remark_rides_on_every_lease(): void
    {
        $tenant = $this->tenant();

        $this->get(route('tenants.edit', $tenant))
            ->assertOk()
            ->assertSee('shows on every lease they hold')
            ->assertSee('belongs on that lease instead');
    }

    // ── The place itself ────────────────────────────────────────────────

    public function test_the_place_reads_flat_then_building(): void
    {
        $tenant = $this->tenant();

        $this->assertSame(
            'MP2 - 21, Miknas Plaza 2',
            $this->contract($tenant)->place,
        );
    }

    /** 12 imported contracts have no unit, 4 have no building either. */
    public function test_the_place_drops_whichever_half_the_import_lost(): void
    {
        $tenant = $this->tenant();

        $this->assertSame(
            'Miknas Plaza 2',
            $this->contract($tenant, ['unit' => null])->place,
        );
        $this->assertSame(
            'MP2 - 21',
            $this->contract($tenant, ['lease_agreement_no' => 'LC-0002', 'property_name' => null])->place,
        );
        $this->assertSame(
            '',
            $this->contract($tenant, ['lease_agreement_no' => 'LC-0003', 'unit' => null, 'property_name' => null])->place,
        );
    }

    public function test_a_lease_with_no_place_falls_back_to_its_agreement_number(): void
    {
        $tenant = $this->tenant();
        $this->contract($tenant, [
            'lease_agreement_no' => 'LA/0238',
            'unit'               => null,
            'property_name'      => null,
            'remarks'            => 'Nothing on file about where this is.',
        ]);

        $this->get(route('tenants.show', $tenant))
            ->assertOk()
            ->assertSee('Lease LA/0238')
            ->assertSee('Nothing on file about where this is.');
    }
}
