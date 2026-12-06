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
        ])->assertRedirect(route('tenants.index'));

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
            'remarks'            => 'Second lease note.',
        ]);

        $this->get(route('tenants.show', $tenant))
            ->assertOk()
            ->assertSee('Chase this tenant on the 5th.')
            ->assertSee('First lease note.')
            ->assertSee('Second lease note.')
            ->assertSee('On this tenant')
            ->assertSee('On lease LC-0001')
            ->assertSee('On lease LC-0002');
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
}
