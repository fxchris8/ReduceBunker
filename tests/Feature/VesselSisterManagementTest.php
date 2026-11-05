<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vessel;
use App\Models\VesselSisterType;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class VesselSisterManagementTest extends TestCase
{
    use DatabaseTransactions;

    private function adminUser(): User
    {
        $user = new User([
            'name' => 'Admin Sister',
            'username' => 'adminSister',
            'role' => 'admin',
        ]);
        $user->id = 901;

        return $user;
    }

    private function regularUser(): User
    {
        $user = new User([
            'name' => 'Staff Sister',
            'username' => 'staffSister',
            'role' => 'user',
        ]);
        $user->id = 902;

        return $user;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\VesselSisterSeeder::class);
    }

    public function test_initial_sister_types_and_vessels_are_seeded_from_markdown_spec(): void
    {
        $types = VesselSisterType::with('vessels')
            ->orderBy('is_non_sister')
            ->orderBy('sort_order')
            ->get()
            ->keyBy('name');

        $this->assertCount(16, $types);
        $this->assertFalse($types['Tipe 1']->is_non_sister);
        $this->assertTrue($types['Non Sister Ship']->is_non_sister);

        $this->assertEqualsCanonicalizing(
            ['AKA', 'DER', 'FOR', 'MAG'],
            $types['Tipe 1']->vessels->pluck('vessel_id')->all()
        );
        $this->assertEqualsCanonicalizing(
            ['ASG', 'ASN', 'ASR'],
            $types['Tipe 2']->vessels->pluck('vessel_id')->all()
        );
        $this->assertEqualsCanonicalizing(
            ['TIT', 'VER'],
            $types['Tipe 15']->vessels->pluck('vessel_id')->all()
        );
        $this->assertEqualsCanonicalizing(
            ['ODI', 'PRI', 'KAA', 'LUZ', 'OGA', 'OGO'],
            $types['Non Sister Ship']->vessels->pluck('vessel_id')->all()
        );
    }

    public function test_regular_user_can_view_page_but_cannot_modify_data(): void
    {
        $viewResponse = $this->actingAs($this->regularUser())
            ->get(route('vessel-sisters.index'));

        $viewResponse->assertOk()
            ->assertSee('Vessel Sister Management')
            ->assertSee('Tipe 1')
            ->assertSee('Non Sister Ship');

        $type1 = VesselSisterType::where('name', 'Tipe 1')->firstOrFail();
        $type2 = VesselSisterType::where('name', 'Tipe 2')->firstOrFail();

        $this->actingAs($this->regularUser())
            ->post(route('vessel-sisters.types.store'), ['name' => 'Tipe 16'])
            ->assertForbidden();

        $this->actingAs($this->regularUser())
            ->patchJson(route('vessel-sisters.vessels.move', 'AKA'), [
                'sister_type_id' => $type2->id,
            ])
            ->assertForbidden();

        $this->assertSame($type1->id, Vessel::findOrFail('AKA')->sister_type_id);
    }

    public function test_admin_can_create_update_and_delete_sister_type_but_not_non_sister(): void
    {
        $createResponse = $this->actingAs($this->adminUser())
            ->post(route('vessel-sisters.types.store'), [
                'name' => 'Tipe 16',
                'description' => 'Kapal kontainer seri baru',
            ]);

        $createResponse->assertRedirect(route('vessel-sisters.index'));
        $newType = VesselSisterType::where('name', 'Tipe 16')->firstOrFail();
        $this->assertSame('Kapal kontainer seri baru', $newType->description);

        $this->actingAs($this->adminUser())
            ->put(route('vessel-sisters.types.update', $newType), [
                'name' => 'Tipe 16A',
                'description' => 'Revisi deskripsi',
            ])
            ->assertRedirect(route('vessel-sisters.index'));

        $this->assertSame('Tipe 16A', $newType->fresh()->name);

        // Assign a vessel to Tipe 16A and ensure deleting Tipe 16A detaches the vessel without deleting the vessel
        Vessel::where('vessel_id', 'AKA')->update(['sister_type_id' => $newType->id]);

        $this->actingAs($this->adminUser())
            ->delete(route('vessel-sisters.types.destroy', $newType))
            ->assertRedirect(route('vessel-sisters.index'));

        $this->assertDatabaseMissing('vessel_sister_types', ['id' => $newType->id]);
        $this->assertNull(Vessel::findOrFail('AKA')->sister_type_id);

        // Non Sister Ship cannot be deleted
        $nonSister = VesselSisterType::where('is_non_sister', true)->firstOrFail();
        $this->actingAs($this->adminUser())
            ->deleteJson(route('vessel-sisters.types.destroy', $nonSister))
            ->assertStatus(422);
        $this->assertDatabaseHas('vessel_sister_types', ['id' => $nonSister->id]);
    }

    public function test_admin_can_add_existing_and_new_vessel_to_sister_type(): void
    {
        $type3 = VesselSisterType::where('name', 'Tipe 3')->firstOrFail();

        // Ensure an existing master vessel exists
        Vessel::updateOrCreate(
            ['vessel_id' => 'BKU'],
            ['vessel_name' => 'BALI KUTA', 'sister_type_id' => null]
        );

        // 1. Assign existing master vessel
        $this->actingAs($this->adminUser())
            ->post(route('vessel-sisters.vessels.store'), [
                'mode' => 'existing',
                'sister_type_id' => $type3->id,
                'vessel_id' => 'BKU',
            ])
            ->assertRedirect(route('vessel-sisters.index'));

        $this->assertSame($type3->id, Vessel::findOrFail('BKU')->sister_type_id);

        // 2. Create brand new vessel and assign to Tipe 3
        $this->actingAs($this->adminUser())
            ->post(route('vessel-sisters.vessels.store'), [
                'mode' => 'new',
                'sister_type_id' => $type3->id,
                'new_vessel_id' => 'bnw',
                'new_vessel_name' => 'KM. BALI NUSA',
                'vc_main_power' => 1765,
            ])
            ->assertRedirect(route('vessel-sisters.index'));

        $created = Vessel::findOrFail('BNW');
        $this->assertSame('BALI NUSA', $created->vessel_name);
        $this->assertSame(1765, $created->vc_main_power);
        $this->assertSame($type3->id, $created->sister_type_id);
    }

    public function test_admin_can_drag_move_vessel_between_types_and_unassign(): void
    {
        $type1 = VesselSisterType::where('name', 'Tipe 1')->firstOrFail();
        $type5 = VesselSisterType::where('name', 'Tipe 5')->firstOrFail();

        $this->assertSame($type1->id, Vessel::findOrFail('AKA')->sister_type_id);

        $moveResponse = $this->actingAs($this->adminUser())
            ->patchJson(route('vessel-sisters.vessels.move', 'AKA'), [
                'sister_type_id' => $type5->id,
            ]);

        $moveResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('vessel.vessel_id', 'AKA')
            ->assertJsonPath('vessel.sister_type_id', $type5->id);

        $this->assertSame($type5->id, Vessel::findOrFail('AKA')->sister_type_id);

        $unassignResponse = $this->actingAs($this->adminUser())
            ->deleteJson(route('vessel-sisters.vessels.unassign', 'AKA'));

        $unassignResponse->assertOk()
            ->assertJsonPath('success', true);

        $this->assertNull(Vessel::findOrFail('AKA')->sister_type_id);
    }
}
