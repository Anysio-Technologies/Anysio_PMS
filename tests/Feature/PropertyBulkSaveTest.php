<?php

namespace Tests\Feature;

use App\Http\Controllers\PropertyBulkController;
use App\Http\Requests\BulkPropertyRequest;
use App\Jobs\SaveBulkOperation;
use App\Models\BulkOperation;
use App\Models\Owners;
use App\Models\Property;
use App\Models\Room;
use App\Models\Unit;
use App\Models\User;
use App\Services\PropertyBulkOperationService;
use App\Services\PropertyBulkService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PropertyBulkSaveTest extends TestCase
{
    private User $manager;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        foreach ([
            'users' => ['name', 'email', 'password', 'role', 'email_verified_at', 'account_permissions', 'status'],
            'owners' => ['user_id', 'agent_id'],
            'properties' => ['name', 'owner_id', 'created_by', 'type', 'address', 'postcode', 'city', 'state', 'status'],
            'units' => ['property_id', 'owner_id', 'unit_no', 'type', 'block', 'floor', 'sqft', 'electricity_acc_no', 'water_acc_no', 'indah_water_acc_no', 'has_rooms', 'total_rooms', 'created_by', 'status'],
            'rooms' => ['unit_id', 'room_no', 'room_type', 'created_by', 'status'],
            'asset_room' => ['room_id', 'unit_id', 'asset_id', 'status'],
            'audit_logs' => ['user_id', 'event', 'auditable_type', 'auditable_id', 'old_values', 'new_values', 'ip_address', 'user_agent'],
            // Smart Scan (paid add-on) checks the customer's switch when a water meter is saved.
            'user_management' => ['user_id', 'smart_scan'],
        ] as $name => $fields) {
            Schema::create($name, function (Blueprint $table) use ($name, $fields) {
                $table->string('id')->primary();
                foreach ($fields as $field) {
                    if ($name === 'properties' && in_array($field, ['address', 'postcode', 'city', 'state'], true)) {
                        $table->string($field)->index();
                    } elseif ($name === 'properties' && $field === 'status') {
                        $table->string($field)->default('Vacant');
                    } else {
                        $table->text($field)->nullable();
                    }
                }
                $table->timestamps();
                if ($name === 'user_management') {
                    $table->softDeletes();
                }
            });
        }
        (require database_path('migrations/2026_12_04_000001_add_address_fields_to_units_table.php'))->up();
        (require database_path('migrations/2026_12_04_000002_make_property_address_fields_nullable.php'))->up();
        (require database_path('migrations/2026_12_04_000003_create_leasable_owners_table.php'))->up();
        (require database_path('migrations/2026_11_13_000001_create_utility_services_table.php'))->up();
        (require database_path('migrations/2026_11_13_000003_add_soft_deletes_to_utility_services.php'))->up();
        Schema::table('utility_services', fn (Blueprint $table) => $table->string('billing_scope')->default('individual'));
        Schema::create('utilities', function (Blueprint $table) {
            $table->ulid('id')->primary(); $table->string('utility_service_id'); $table->timestamps();
        });
        (require database_path('migrations/2026_11_16_000001_create_bulk_operations_table.php'))->up();
        Storage::fake('local');
        $this->manager = User::create(['name' => 'Manager', 'email' => 'manager@example.test', 'role' => 'agentAdmin', 'password' => 'secret', 'status' => 'active', 'email_verified_at' => now()]);
        $this->grant(['property.tab', 'property.bulk edit', 'property.create', 'property.edit', 'property.delete']);
        $this->actingAs($this->manager);
        $this->owner = User::create(['name' => 'Owner', 'email' => 'owner@example.test', 'role' => 'owner', 'password' => 'secret', 'status' => 'active']);
        Owners::create(['user_id' => $this->owner->id, 'agent_id' => $this->manager->id]);
    }

    private function grant(array $permissions): void
    {
        $this->manager->forceFill(['account_permissions' => $permissions])->save();
    }

    private function row(array $extra = []): array
    {
        return array_replace([
            'action' => 'create', 'id' => null, 'version' => null, 'rowNumber' => 1,
            'name' => 'Property', 'ownerId' => $this->owner->id, 'propertyType' => 'Condo',
            'address' => '12 Main Street', 'postcode' => '01234', 'city' => 'Ipoh', 'state' => 'Perak',
        ], $extra);
    }

    private function validated(array $rows): array
    {
        $request = BulkPropertyRequest::create('/', 'POST', ['rows_json' => json_encode($rows), 'page' => 1]);
        $request->validateRowDetails = true;
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->validateResolved();

        return $request->validated('rows');
    }

    private function create(array $extra = []): Property
    {
        app(PropertyBulkService::class)->save($this->validated([$this->row($extra)]), $this->manager);

        return Property::latest('id')->firstOrFail();
    }

    private function editRow(Property $property, array $extra = []): array
    {
        return $this->row(array_replace(['action' => 'update', 'id' => $property->id,
            'version' => app(PropertyBulkService::class)->revision($property->fresh())], $extra));
    }

    public function test_grid_uses_shared_editor_and_owner_and_type_dropdowns(): void
    {
        $this->create();
        $view = app(PropertyBulkController::class)->index(Request::create('/'), app(PropertyBulkService::class), app(PropertyBulkOperationService::class));
        $source = str_replace(['<x-app-layout>', '</x-app-layout>'], '', file_get_contents(resource_path('views/adminSide/rooms/property/bulk-edit.blade.php')));
        $html = Blade::render($source, $view->getData());
        foreach (['Bulk Edit Properties', 'propertyBulkEditor', 'row.ownerIdSelection', 'row.propertyTypeSelection', 'Save All Changes', 'property-bulk-saving'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringContainsString('No owner', $html);
        $this->assertStringContainsString('Apartment', $html);
        $this->assertStringNotContainsString('Emergency Contacts', $html);
    }

    public function test_mixed_batch_is_queued_once_and_removal_reaches_descendants(): void
    {
        Queue::fake();
        $edit = $this->create();
        $remove = $this->create();
        $unitId = (string) Str::ulid();
        $roomId = (string) Str::ulid();
        DB::table('units')->insert(['id' => $unitId, 'property_id' => $remove->id, 'status' => 'Occupied']);
        DB::table('rooms')->insert(['id' => $roomId, 'unit_id' => $unitId, 'status' => 'Maintenance']);
        $key = (string) Str::uuid();
        $rows = [$this->editRow($edit, ['name' => 'Edited', 'ownerId' => '']),
            $this->editRow($remove, ['action' => 'remove', 'rowNumber' => 2]), $this->row(['rowNumber' => 3])];
        $payload = ['rows_json' => json_encode($rows), 'page' => 1, 'request_key' => $key];
        $this->post(route('admin.properties.bulk-save'), $payload)->assertSessionHasNoErrors()->assertRedirect(route('admin.properties.bulk-edit', ['page' => 1, 'operation' => $key]));
        $this->post(route('admin.properties.bulk-save'), $payload)->assertSessionHasNoErrors();
        Queue::assertPushed(SaveBulkOperation::class, fn ($job) => $job->module === 'property');
        Queue::assertPushed(SaveBulkOperation::class, 1);
        $operation = BulkOperation::firstOrFail();
        $this->assertSame('property', $operation->module);
        $this->assertStringNotContainsString('Main Street', DB::table('bulk_operations')->value('payload'));
        // Exercise the shared job allowlist as the actual worker does.
        (new SaveBulkOperation('property', $operation->id))->handle();
        $this->assertSame('succeeded', $operation->fresh()->status, json_encode($operation->fresh()->errors));
        $this->assertSame(['created' => 1, 'updated' => 1, 'removed' => 1], $operation->fresh()->counts);
        $this->assertSame('Edited', $edit->fresh()->name);
        $this->assertNull($edit->fresh()->owner_id);
        $this->assertSame('Removed', $remove->fresh()->status);
        $this->assertSame('Removed', DB::table('units')->where('id', $unitId)->value('status'));
        $this->assertSame('Removed', DB::table('rooms')->where('id', $roomId)->value('status'));
        $this->assertNull($operation->fresh()->payload);
        $this->get(route('admin.properties.bulk-complete', $key))->assertRedirect(route('admin.properties.index'))
            ->assertSessionHas('success', 'Saved: 1 new, 1 edited, 1 marked removed.')->assertSessionHas('property_bulk_saved_draft_key');
        (new SaveBulkOperation('property', $operation->id))->handle();
        $this->assertDatabaseCount('properties', 3);
    }

    public function test_owner_selection_cannot_assign_another_accounts_owner(): void
    {
        Queue::fake();
        $foreign = User::create(['name' => 'Foreign', 'email' => 'foreign@example.test', 'role' => 'owner', 'password' => 'secret']);
        Owners::create(['user_id' => $foreign->id, 'agent_id' => (string) Str::ulid()]);
        foreach ([$foreign->id, $this->manager->id, (string) Str::ulid()] as $ownerId) {
            $this->post(route('admin.properties.bulk-save'), ['rows_json' => json_encode([$this->row(['ownerId' => $ownerId])]), 'page' => 1])
                ->assertSessionHasErrors('rows.0.ownerId');
        }
        $this->assertDatabaseCount('bulk_operations', 0);
        Queue::assertNothingPushed();
    }

    public function test_rows_and_recovered_drafts_are_scoped_and_removed_records_are_excluded(): void
    {
        $rows = [];
        for ($i = 0; $i < 53; $i++) {
            $rows[] = $this->row(['name' => 'Property '.$i, 'rowNumber' => $i + 1]);
        }
        app(PropertyBulkService::class)->save($this->validated($rows), $this->manager);
        $foreign = $this->create();
        $foreign->update(['created_by' => (string) Str::ulid(), 'owner_id' => null]);
        $removed = $this->create();
        $removed->update(['status' => 'Removed']);
        $first = $this->getJson(route('admin.properties.bulk-edit'))->assertOk()->assertJsonCount(50, 'rows');
        $this->getJson(route('admin.properties.bulk-edit', ['after' => $first->json('nextCursor')]))->assertOk()->assertJsonCount(3, 'rows')->assertJsonPath('nextCursor', null);
        $id = $first->json('rows.0.key');
        $this->getJson(route('admin.properties.bulk-edit', ['ids' => [$id, $foreign->id, $removed->id]]))->assertOk()->assertJsonCount(1, 'rows');
        Queue::fake();
        $this->post(route('admin.properties.bulk-save'), ['rows_json' => json_encode([$this->editRow($foreign)]), 'page' => 1])
            ->assertSessionHas('error', 'You have no permission.');
        Queue::assertNothingPushed();
    }

    public function test_worker_rechecks_permissions_versions_and_owner_management(): void
    {
        Queue::fake();
        $property = $this->create();
        $operations = app(PropertyBulkOperationService::class);
        $operation = $operations->start($this->validated([$this->editRow($property, ['name' => 'Queued']), $this->row()]), $this->manager, [], (string) Str::uuid(), 1, 'draft');
        $property->update(['name' => 'Changed elsewhere']);
        $operations->process($operation->id);
        $this->assertSame('failed', $operation->fresh()->status);
        $this->assertDatabaseCount('properties', 1);
        $this->assertSame('Changed elsewhere', $property->fresh()->name);

        $operation = $operations->start($this->validated([$this->row()]), $this->manager, [], (string) Str::uuid(), 1, 'draft');
        $this->grant(['property.tab', 'property.bulk edit']);
        $operations->process($operation->id);
        $this->assertSame('failed', $operation->fresh()->status);
        $this->grant(['property.tab', 'property.bulk edit', 'property.create']);
        $operation = $operations->start($this->validated([$this->row()]), $this->manager, [], (string) Str::uuid(), 1, 'draft');
        Owners::where('user_id', $this->owner->id)->update(['agent_id' => 'other']);
        $operations->process($operation->id);
        $this->assertSame('failed', $operation->fresh()->status);
        $this->assertDatabaseCount('properties', 1);
    }

    public function test_failures_rollback_property_updates_removals_and_children(): void
    {
        $property = $this->create();
        $unit = (string) Str::ulid();
        $room = (string) Str::ulid();
        DB::table('units')->insert(['id' => $unit, 'property_id' => $property->id, 'status' => 'Occupied']);
        DB::table('rooms')->insert(['id' => $room, 'unit_id' => $unit, 'status' => 'Vacant']);
        try {
            app(PropertyBulkService::class)->save($this->validated([$this->editRow($property, ['action' => 'remove']), $this->row()]), $this->manager, [], null,
                fn () => throw new \RuntimeException('Rollback'));
            $this->fail('Expected transaction failure.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Rollback', $exception->getMessage());
        }
        $this->assertSame('Vacant', $property->fresh()->status);
        $this->assertSame('Occupied', DB::table('units')->where('id', $unit)->value('status'));
        $this->assertSame('Vacant', DB::table('rooms')->where('id', $room)->value('status'));
        $this->assertDatabaseCount('properties', 1);
    }

    public function test_invalid_fields_and_oversized_batches_never_queue(): void
    {
        Queue::fake();
        foreach (['name' => '', 'propertyType' => 'Unknown', 'postcode' => '1234', 'city' => str_repeat('a', 101), 'state' => str_repeat('a', 101), 'address' => str_repeat('a', 256)] as $field => $value) {
            $this->post(route('admin.properties.bulk-save'), ['rows_json' => json_encode([$this->row([$field => $value])]), 'page' => 1])
                ->assertSessionHasErrors('rows.0.'.$field);
        }
        $this->post(route('admin.properties.bulk-save'), ['rows_json' => json_encode(array_fill(0, 1001, $this->row())), 'page' => 1])->assertSessionHasErrors('rows');
        Queue::assertNothingPushed();
    }

    public function test_progress_is_actor_and_module_scoped_and_below_one_hundred_until_commit(): void
    {
        Queue::fake();
        $operation = app(PropertyBulkOperationService::class)->start($this->validated([$this->row()]), $this->manager, [], (string) Str::uuid(), 1, 'draft');
        Cache::store('file')->put('property-bulk-progress:'.$operation->id, 1, 60);
        $this->getJson(route('admin.properties.bulk-progress', $operation->request_key))->assertOk()->assertJsonPath('percent', 99);
        $otherKey = (string) Str::uuid();
        BulkOperation::create(['module' => 'owner', 'actor_id' => $this->manager->id, 'manager_id' => $this->manager->id, 'request_key' => $otherKey, 'total' => 1, 'page' => 1, 'draft_key' => 'other']);
        $this->getJson(route('admin.properties.bulk-progress', $otherKey))->assertNotFound();
        $other = User::create(['name' => 'Other', 'email' => 'other@example.test', 'role' => 'agentAdmin', 'password' => 'secret', 'email_verified_at' => now()]);
        $other->forceFill(['account_permissions' => ['property.tab', 'property.bulk edit']])->save();
        $this->actingAs($other)->getJson(route('admin.properties.bulk-progress', $operation->request_key))->assertNotFound();
        Cache::store('file')->forget('property-bulk-progress:'.$operation->id);
    }

    public function test_new_properties_allow_no_owner_and_metadata_changes_preserve_occupancy(): void
    {
        $property = $this->create(['ownerId' => '']);
        $this->assertNull($property->owner_id);
        $this->assertSame($this->manager->id, $property->created_by);
        $property->update(['status' => 'Maintenance']);
        app(PropertyBulkService::class)->save($this->validated([$this->editRow($property)]), $this->manager);
        $this->assertSame('Maintenance', $property->fresh()->status);
        $this->assertSame('01234', $property->fresh()->postcode);
    }

    public function test_create_only_permission_cannot_edit_or_remove_existing_properties(): void
    {
        Queue::fake();
        $property = $this->create();
        $this->grant(['property.tab', 'property.bulk edit', 'property.create']);
        foreach (['update', 'remove'] as $action) {
            $this->post(route('admin.properties.bulk-save'), ['rows_json' => json_encode([$this->editRow($property, ['action' => $action])]), 'page' => 1])
                ->assertSessionHas('error', 'You have no permission.');
        }
        $this->grant(['property.tab', 'property.bulk edit']);
        $view = app(PropertyBulkController::class)->index(Request::create('/'), app(PropertyBulkService::class), app(PropertyBulkOperationService::class));
        $this->assertSame('errors.403', $view->name());
        Queue::assertNothingPushed();
    }

    public function test_bulk_hierarchy_registers_only_selected_physical_meters_and_rejects_unauthorized_fields(): void
    {
        $this->hierarchyPermissions();
        $rows = [$this->row(['entity' => 'property', 'clientKey' => 'new-property-1', 'waterHasMeter' => '0']),
            $this->unitRow('new-property-1', ['waterHasMeter' => '1', 'waterMeterNumber' => 'UNIT-001', 'waterOpeningReading' => '0', 'waterOpeningDate' => '2026-01-01']),
            $this->roomRow('new-unit-1', ['waterHasMeter' => '0'])];
        try { app(PropertyBulkService::class)->save($this->validated($rows), $this->manager); $this->fail('Meter fields accepted without permission.'); }
        catch (\Illuminate\Auth\Access\AuthorizationException $exception) { $this->assertSame(0, Property::count()); }
        $this->manager->forceFill(['account_permissions' => [...$this->manager->account_permissions, 'utilities.manage meters']])->save();
        Queue::fake();
        $this->post(route('admin.properties.bulk-save'), ['rows_json' => json_encode($rows), 'page' => 1, 'request_key' => (string) Str::uuid()])
            ->assertSessionHasNoErrors()->assertRedirect();
        $operation = BulkOperation::sole();
        (new SaveBulkOperation('property', $operation->id))->handle();
        $this->assertSame('succeeded', $operation->fresh()->status, json_encode($operation->fresh()->errors));
        $meter = \App\Models\UtilityService::sole();
        $this->assertSame(Unit::sole()->id, $meter->location_id);
        $this->assertSame('UNIT-001', $meter->meter_number);
        $this->assertSame('0.000', $meter->opening_reading);
        $this->assertSame('active', $meter->status);
        $this->assertSame($this->manager->id, $meter->management_user_id);
        $gridRow = app(PropertyBulkService::class)->row(Unit::sole(), 'unit');
        $this->assertSame('1', $gridRow['waterHasMeter']);
        $this->assertSame('2026-01-01', $gridRow['waterOpeningDate']);
        $view = app(PropertyBulkController::class)->index(Request::create('/'), app(PropertyBulkService::class), app(PropertyBulkOperationService::class));
        $source = str_replace(['<x-app-layout>', '</x-app-layout>'], '', file_get_contents(resource_path('views/adminSide/rooms/property/bulk-edit.blade.php')));
        $html = Blade::render($source, $view->getData());
        foreach (['Water Meter', 'Has Physical Meter?', 'Physical Meter Number', 'Opening Reading Date', 'row.waterOpeningDate', 'DD/MM/YYYY'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        DB::table('utilities')->insert(['id' => (string) Str::ulid(), 'utility_service_id' => $meter->id]);
        $change = $this->unitRow(Property::sole()->id, ['action' => 'update', 'id' => Unit::sole()->id,
            'version' => $gridRow['version'], 'unitNo' => 'Should roll back', 'waterHasMeter' => '1', 'waterMeterNumber' => 'UNIT-001',
            'waterOpeningReading' => '99', 'waterOpeningDate' => '2026-01-01']);
        try { app(PropertyBulkService::class)->save($this->validated([$change]), $this->manager); $this->fail('History rewritten.'); }
        catch (\Illuminate\Validation\ValidationException $exception) { $this->assertArrayHasKey('rows.0.waterOpeningReading', $exception->errors()); }
        $this->assertSame('A-01', Unit::sole()->unit_no);
        $this->assertSame('0.000', $meter->fresh()->opening_reading);
    }

    public function test_property_edit_can_remove_and_reassign_its_owner(): void
    {
        $this->grant(['property.tab', 'property.create', 'property.edit']);
        $data = ['name' => 'Property', 'address' => '12 Main Street', 'city' => 'Ipoh',
            'postcode' => '01234', 'state' => 'Perak', 'type' => 'Condo'];
        $this->post(route('admin.properties.store'), $data + ['has_owner' => '1', 'owner_id' => $this->owner->id])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $property = Property::sole();
        $this->assertSame($this->owner->id, $property->owner_id);

        $url = route('admin.properties.update', $property);

        $this->put($url, $data + ['has_owner' => '0', 'owner_id' => $this->owner->id])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertNull($property->fresh()->owner_id);

        $html = Blade::render("@include('adminSide.rooms.property.partials.owner-fields')", [
            'ownerId' => $property->fresh()->owner_id,
            'owners' => collect([$this->owner]),
            'errors' => new \Illuminate\Support\MessageBag,
        ]);
        $this->assertStringContainsString("selectedLabel: 'No'", $html);

        $this->put($url, $data + ['has_owner' => '1'])->assertSessionHasErrors('owner_id');
        $this->put($url, $data + ['has_owner' => '1', 'owner_id' => $this->manager->id])->assertSessionHasErrors('owner_id');
        $this->assertNull($property->fresh()->owner_id);

        $this->put($url, $data + ['has_owner' => '1', 'owner_id' => $this->owner->id])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame($this->owner->id, $property->fresh()->owner_id);
    }

    public function test_property_create_and_edit_register_water_meter_in_the_same_save(): void
    {
        $this->grant(['property.tab', 'property.create', 'property.edit', 'utilities.manage meters']);
        $data = ['name' => 'Metered property', 'address' => '12 Main Street', 'city' => 'Ipoh', 'postcode' => '01234',
            'state' => 'Perak', 'type' => 'Condo', 'has_owner' => '1', 'owner_id' => $this->owner->id,
            'water_meter' => ['has_meter' => '1', 'meter_number' => 'MAIN-01', 'opening_reading' => '0', 'opening_reading_date' => '2026-01-01']];
        $this->post(route('admin.properties.store'), $data)->assertSessionHasNoErrors()->assertSessionHas('success');
        $property = Property::sole();
        $meter = \App\Models\UtilityService::sole();
        $this->assertSame($property->id, $meter->location_id);
        $this->put(route('admin.properties.update', $property), array_replace($data, ['water_meter' => ['has_meter' => '1', 'meter_number' => 'MAIN-02']]))
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('MAIN-02', $meter->fresh()->meter_number);
        $this->assertSame(1, \App\Models\UtilityService::count());
        $this->put(route('admin.properties.update', $property), array_replace($data, ['name' => 'Should roll back', 'water_meter' => ['has_meter' => '1', 'opening_reading' => '0']]))
            ->assertSessionHasErrors('water_meter.opening_reading_date');
        $this->assertSame('Metered property', $property->fresh()->name);
    }

    public function test_unit_and_room_create_and_edit_save_only_their_own_water_meter(): void
    {
        $this->hierarchyPermissions();
        $this->manager->forceFill(['account_permissions' => [...$this->manager->account_permissions, 'utilities.manage meters']])->save();
        $property = $this->create();
        $meterData = ['has_meter' => '1', 'meter_number' => 'UNIT-001', 'opening_reading' => '0', 'opening_reading_date' => '2026-01-01'];
        $unitData = ['property_id' => $property->id, 'owner_id' => $this->owner->id, 'unit_no' => 'Metered unit', 'floor' => 'G',
            'has_rooms' => '0', 'status' => 'Vacant', 'water_meter' => $meterData];
        $this->post(route('admin.units.store'), $unitData)->assertSessionHasNoErrors()->assertSessionHas('success');
        $unit = Unit::sole();
        $unitMeter = $unit->utilityServices()->sole();
        $this->assertSame('0.000', $unitMeter->opening_reading);
        $this->put(route('admin.units.update', $unit), array_replace($unitData, ['water_meter' => array_replace($meterData, ['meter_number' => 'UNIT-002'])]))
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('UNIT-002', $unitMeter->fresh()->meter_number);
        $roomData = ['unit_id' => $unit->id, 'room_no' => 'Metered room', 'room_type' => 'Single', 'status' => 'Vacant',
            'water_meter' => array_replace($meterData, ['meter_number' => 'ROOM-001'])];
        $this->post(route('admin.rooms.store'), $roomData)->assertSessionHasNoErrors()->assertSessionHas('success');
        $room = Room::sole();
        $roomMeter = $room->utilityServices()->sole();
        $this->put(route('admin.rooms.update', $room), array_replace($roomData, ['water_meter' => array_replace($meterData, ['meter_number' => 'ROOM-002'])]))
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('ROOM-002', $roomMeter->fresh()->meter_number);
        $this->assertSame(2, \App\Models\UtilityService::count());
        $this->assertSame(0, $property->utilityServices()->count());
    }

    private function hierarchyPermissions(): void
    {
        $this->grant(['property.tab', 'property.bulk edit', 'property.create', 'property.edit', 'property.delete', 'property.show unit',
            'unit.create', 'unit.edit', 'unit.delete', 'unit.show room', 'room.create', 'room.edit', 'room.delete']);
    }

    private function unitRow(string $parent, array $extra = []): array
    {
        return array_replace(['entity' => 'unit', 'clientKey' => 'new-unit-1', 'action' => 'create', 'rowNumber' => 1,
            'parentKey' => $parent, 'ownerId' => '', 'unitNo' => 'A-01', 'unitType' => 'Studio',
            'block' => 'A', 'floor' => '2', 'sqft' => '1200.50', 'electricityNo' => '012345678901',
            'waterNo' => '0123456789012345', 'indahWaterNo' => '00123456'], $extra);
    }

    private function roomRow(string $parent, array $extra = []): array
    {
        return array_replace(['entity' => 'room', 'clientKey' => 'new-room-1', 'action' => 'create', 'rowNumber' => 1,
            'parentKey' => $parent, 'roomNo' => '101', 'roomType' => 'Single'], $extra);
    }

    public function test_ground_floor_saves_in_bulk_and_numeric_floors_remain_supported(): void
    {
        $this->hierarchyPermissions();
        $property = $this->create();
        app(PropertyBulkService::class)->save($this->validated([$this->unitRow($property->id, ['floor' => 'G'])]), $this->manager);
        $unit = Unit::firstOrFail();
        $this->assertSame('G', $unit->floor);
        $row = app(PropertyBulkService::class)->row($unit, 'unit');
        $row = array_merge($row, ['action' => 'update', 'id' => $unit->id, 'floor' => '-2', 'rowNumber' => 1]);
        app(PropertyBulkService::class)->save($this->validated([$row]), $this->manager);
        $this->assertSame('-2', $unit->fresh()->floor);
        $this->post(route('admin.properties.bulk-save'), ['rows_json' => json_encode([$this->unitRow($property->id, ['floor' => '1.5'])]), 'page' => 1])
            ->assertSessionHasErrors('rows.0.floor');
    }

    public function test_unit_form_and_save_only_accept_this_accounts_properties_owners_and_assets(): void
    {
        $this->hierarchyPermissions();
        Schema::create('assets', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->text('name')->nullable();
            $table->text('user_id')->nullable();
            $table->text('status')->nullable();
            $table->timestamps();
        });
        Schema::table('asset_room', function (Blueprint $table) {
            $table->integer('quantity')->nullable();
            $table->text('condition')->nullable();
        });
        $own = $this->create(['name' => 'Own Tower']);
        $foreign = Property::create(['name' => 'Foreign Tower', 'created_by' => (string) Str::ulid(), 'status' => 'Vacant']);

        // Inspect the view data directly; rendering the layout needs tables this suite does not build.
        $form = fn (array $query) => app(\App\Http\Controllers\UnitController::class)->create(\Illuminate\Http\Request::create('/', 'GET', $query));
        $this->assertSame([$own->id], $form([])->getData()['properties']->modelKeys());
        $this->assertSame('errors.403', $form(['property_id' => $foreign->id])->name());
        $this->assertSame($own->id, $form(['property_id' => $own->id])->getData()['targetProperty']->id);

        $foreignOwner = User::create(['name' => 'Foreign Owner', 'email' => 'foreign-owner@example.test', 'role' => 'owner', 'password' => 'secret']);
        Owners::create(['user_id' => $foreignOwner->id, 'agent_id' => (string) Str::ulid()]);
        $ownAsset = (string) Str::ulid();
        $foreignAsset = (string) Str::ulid();
        DB::table('assets')->insert([
            ['id' => $ownAsset, 'name' => 'Sofa', 'user_id' => $this->owner->id, 'status' => 'Active'],
            ['id' => $foreignAsset, 'name' => 'Fridge', 'user_id' => $foreignOwner->id, 'status' => 'Active'],
        ]);
        $this->assertSame('errors.403', $form(['owner_id' => $foreignOwner->id])->name());
        $this->assertSame($this->owner->id, $form(['owner_id' => $this->owner->id])->getData()['targetOwner']->id);
        $this->assertSame([$ownAsset], $form([])->getData()['assetLibrary']->modelKeys());

        $unit = ['property_id' => $own->id, 'owner_id' => $this->owner->id, 'unit_no' => 'X-01', 'block' => 'A', 'has_rooms' => 0, 'status' => 'Vacant'];
        foreach ([
            ['property_id' => $foreign->id],
            ['owner_id' => $foreignOwner->id],
            ['has_unit_assets' => 1, 'unit_assets' => [['id' => $foreignAsset, 'qty' => 1]]],
            ['has_rooms' => 1, 'rooms' => [['room_no' => 'R1', 'room_type' => 'Single', 'assets' => [['id' => $foreignAsset, 'qty' => 1]]]]],
        ] as $change) {
            $this->post(route('admin.units.store'), array_replace($unit, $change))->assertSessionHas('error', 'You have no permission.');
        }
        $this->assertDatabaseCount('units', 0);

        // An unused foreign asset (quantity 0) does not block the save.
        $this->post(route('admin.units.store'), $unit + ['has_unit_assets' => 1, 'unit_assets' => [['id' => $ownAsset, 'qty' => 1], ['id' => $foreignAsset, 'qty' => 0]]])
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertDatabaseCount('units', 1);
    }

    public function test_normal_unit_create_and_update_accept_ground_and_numeric_floors(): void
    {
        $this->hierarchyPermissions();
        $property = $this->create();
        $data = ['property_id' => $property->id, 'owner_id' => $this->owner->id, 'unit_no' => 'G-01',
            'floor' => 'G', 'has_rooms' => 0, 'status' => 'Vacant'];
        $this->post(route('admin.units.store'), $data)->assertSessionHasNoErrors()->assertSessionHas('success');
        $unit = Unit::firstOrFail();
        $this->assertSame('G', $unit->floor);
        $this->put(route('admin.units.update', $unit), array_replace($data, ['floor' => '12']))->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('12', $unit->fresh()->floor);
        $this->put(route('admin.units.update', $unit), array_replace($data, ['floor' => 'Ground']))->assertSessionHasErrors('floor');
        $this->assertSame('12', $unit->fresh()->floor);
    }

    public function test_property_and_unit_forms_save_co_owners_and_can_clear_the_selection(): void
    {
        $this->hierarchyPermissions();
        $coOwner = User::create(['name' => 'Second Owner', 'email' => 'second@example.test', 'role' => 'owner']);
        Owners::create(['user_id' => $coOwner->id, 'agent_id' => $this->manager->id]);
        $propertyData = ['name' => 'Shared Flat', 'type' => 'Flat House', 'has_owner' => '1', 'owner_id' => $this->owner->id];
        $this->post(route('admin.properties.store'), $propertyData + ['co_owner_ids' => [$coOwner->id]])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $property = Property::sole();
        $this->assertSame([$coOwner->id], $property->coOwnerIds());
        $this->assertSame($this->owner->id, $property->owner_id);

        $unitData = ['property_id' => $property->id, 'unit_no' => 'A-01', 'has_rooms' => 0, 'status' => 'Vacant', 'owner_id' => $this->owner->id];
        $this->post(route('admin.units.store'), $unitData + ['co_owner_ids' => [$coOwner->id]])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $unit = Unit::sole();
        $this->assertSame([$coOwner->id], $unit->coOwnerIds());
        $this->put(route('admin.units.update', $unit), $unitData + ['co_owner_ids' => [$this->owner->id]])
            ->assertSessionHasErrors('co_owner_ids');
        $this->put(route('admin.units.update', $unit), $unitData + ['co_owner_ids' => ['']])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame([$this->owner->id], $unit->fresh()->owners->modelKeys());
        $this->put(route('admin.properties.update', $property), array_replace($propertyData, ['has_owner' => '0', 'co_owner_ids' => [$coOwner->id]]))
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertNull($property->fresh()->owner_id);
        $this->assertCount(0, $property->fresh()->owners);
        $this->assertSame($this->owner->id, $unit->fresh()->owner_id);
    }

    public function test_bulk_co_owners_are_scoped_and_include_changes_in_row_versions(): void
    {
        $this->hierarchyPermissions();
        $coOwner = User::create(['name' => 'Second Owner', 'email' => 'second@example.test', 'role' => 'owner']);
        $property = $this->create();
        $row = $this->unitRow($property->id, ['coOwnerIds' => [$coOwner->id]]);
        $this->post(route('admin.properties.bulk-save'), ['rows_json' => json_encode([$row]), 'page' => 1])
            ->assertSessionHasErrors('rows.0.coOwnerIds');
        $this->assertSame(0, Unit::count());
        Owners::create(['user_id' => $coOwner->id, 'agent_id' => $this->manager->id]);
        $service = app(PropertyBulkService::class);
        $service->save($this->validated([$row]), $this->manager);
        $unit = Unit::sole();
        $this->assertSame($this->owner->id, $unit->owner_id);
        $this->assertSame([$coOwner->id], $service->row($unit, 'unit')['coOwnerIds']);
        $version = $service->revision($unit);

        $update = $this->unitRow($property->id, ['action' => 'update', 'id' => $unit->id, 'clientKey' => $unit->id, 'version' => $version, 'coOwnerIds' => []]);
        $service->save($this->validated([$update]), $this->manager);
        $this->assertSame([], $unit->fresh()->coOwnerIds());
        $this->assertNotSame($version, $service->revision($unit->fresh()));
    }

    public function test_property_address_can_be_omitted_or_cleared_without_changing_unit_address(): void
    {
        $this->hierarchyPermissions();
        $data = ['name' => 'Park Flat', 'type' => 'Flat House', 'has_owner' => '1', 'owner_id' => $this->owner->id];
        $this->post(route('admin.properties.store'), $data)->assertSessionHasNoErrors()->assertSessionHas('success');
        $property = Property::sole();
        $blank = array_fill_keys(['address', 'postcode', 'city', 'state'], null);
        $this->assertSame($blank, $property->only(array_keys($blank)));
        $this->assertSame('', $property->full_address);

        $service = app(PropertyBulkService::class);
        $service->save($this->validated([$this->unitRow($property->id, ['address' => 'Park Flat, Unit 1'])]), $this->manager);
        $bulkRow = $this->editRow($property, ['propertyType' => 'Flat House']);
        $service->save($this->validated([$bulkRow]), $this->manager);
        $this->assertSame('12 Main Street', $property->fresh()->address);

        $this->put(route('admin.properties.update', $property), $data + array_fill_keys(array_keys($blank), ''))
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame($blank, $property->fresh()->only(array_keys($blank)));
        $service->save($this->validated([$this->row($blank + ['name' => 'Second Flat', 'propertyType' => 'Flat House'])]), $this->manager);
        $this->assertSame($blank, Property::where('name', 'Second Flat')->sole()->only(array_keys($blank)));
        $this->assertSame('Park Flat, Unit 1', Unit::sole()->address);
    }

    public function test_unit_address_can_be_saved_edited_and_cleared_independently_of_property_address(): void
    {
        $this->hierarchyPermissions();
        $property = $this->create();
        $address = ['address' => 'Flat A, Unit 10', 'postcode' => '01234', 'city' => 'Kangar', 'state' => 'Perlis'];
        $data = ['property_id' => $property->id, 'owner_id' => $this->owner->id, 'unit_no' => 'A-10',
            'floor' => '2', 'has_rooms' => 0, 'status' => 'Vacant'];
        $this->post(route('admin.units.store'), $data + $address)->assertSessionHasNoErrors()->assertSessionHas('success');
        $unit = Unit::sole();
        $this->assertSame($address, $unit->only(array_keys($address)));

        $url = route('admin.units.update', $unit);
        $this->put($url, $data + ['postcode' => 'ABC'])->assertSessionHasErrors('postcode');
        $this->put($url, $data + ['address' => 'Flat A, Entrance 2', 'city' => ''])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('Flat A, Entrance 2', $unit->fresh()->address);
        $this->assertSame('01234', $unit->fresh()->postcode);
        $this->assertNull($unit->fresh()->city);
        $this->assertSame($property->address, $property->fresh()->address);
    }

    public function test_bulk_unit_address_fields_round_trip_without_changing_the_property(): void
    {
        $this->hierarchyPermissions();
        $property = $this->create();
        $service = app(PropertyBulkService::class);
        $address = ['address' => 'Flat A, Unit 1', 'postcode' => '01234', 'city' => 'Kangar', 'state' => 'Perlis'];
        $service->save($this->validated([$this->unitRow($property->id, $address)]), $this->manager);
        $unit = Unit::sole();
        $this->assertSame($address, array_intersect_key($service->row($unit, 'unit'), $address));

        $update = $this->unitRow($property->id, ['action' => 'update', 'id' => $unit->id,
            'clientKey' => $unit->id, 'version' => $service->revision($unit), 'city' => '']);
        $service->save($this->validated([$update]), $this->manager);
        $this->assertNull($unit->fresh()->city);
        $this->assertSame($address['address'], $unit->fresh()->address);
        $this->assertSame($property->address, $property->fresh()->address);
    }

    public function test_one_save_creates_the_entire_hierarchy_even_when_children_are_submitted_first(): void
    {
        $this->hierarchyPermissions();
        Queue::fake();
        $rows = [$this->roomRow('new-unit-1'), $this->unitRow('new-property-1'),
            $this->row(['entity' => 'property', 'clientKey' => 'new-property-1'])];
        $key = (string) Str::uuid();
        $this->post(route('admin.properties.bulk-save'), ['rows_json' => json_encode($rows), 'page' => 1, 'request_key' => $key])
            ->assertSessionHasNoErrors()->assertRedirect();
        $operation = BulkOperation::firstOrFail();
        (new SaveBulkOperation('property', $operation->id))->handle();
        $this->assertSame('succeeded', $operation->fresh()->status, json_encode($operation->fresh()->errors));
        $this->assertSame(['created' => 3, 'updated' => 0, 'removed' => 0], $operation->fresh()->counts);
        $property = Property::firstOrFail();
        $unit = Unit::firstOrFail();
        $room = Room::firstOrFail();
        $this->assertSame($property->id, $unit->property_id);
        $this->assertSame($unit->id, $room->unit_id);
        $this->assertSame($this->owner->id, $unit->owner_id);
        $this->assertSame('00123456', $unit->indah_water_acc_no);
        $this->assertSame('012345678901', $unit->electricity_acc_no);
        $this->assertSame($this->manager->id, $room->created_by);
        $this->assertEquals(1, $unit->total_rooms);
        $this->assertTrue((bool) $unit->has_rooms);
        $this->assertSame('Vacant', $property->status);
        $this->assertSame('Vacant', $unit->status);
        $this->assertSame('Vacant', $room->status);
    }

    public function test_room_numbers_are_unique_per_unit_and_duplicate_rows_fail_atomically(): void
    {
        $this->hierarchyPermissions();
        $property = $this->create();
        $rows = [$this->unitRow($property->id), $this->unitRow($property->id, ['clientKey' => 'new-unit-2', 'unitNo' => 'A-02']),
            $this->roomRow('new-unit-1'), $this->roomRow('new-unit-2', ['clientKey' => 'new-room-2'])];
        app(PropertyBulkService::class)->save($this->validated($rows), $this->manager);
        $this->assertDatabaseCount('rooms', 2);
        $unit = Unit::where('unit_no', 'A-01')->firstOrFail();
        $this->post(route('admin.properties.bulk-save'), ['rows_json' => json_encode([$this->roomRow($unit->id)]), 'page' => 1])->assertSessionHasErrors('rows.0.roomNo');
        $this->post(route('admin.properties.bulk-save'), ['rows_json' => json_encode([$this->unitRow($property->id)]), 'page' => 1])->assertSessionHasErrors('rows.0.unitNo');
        $duplicates = [$this->unitRow($property->id, ['unitNo' => 'B']), $this->roomRow('new-unit-1'), $this->roomRow('new-unit-1', ['clientKey' => 'new-room-2'])];
        $this->post(route('admin.properties.bulk-save'), ['rows_json' => json_encode($duplicates), 'page' => 1])->assertSessionHasErrors('rows.2.roomNo');
        $this->assertDatabaseCount('units', 2);
    }

    public function test_parent_references_cannot_cross_accounts_or_reference_the_wrong_entity(): void
    {
        $this->hierarchyPermissions();
        $foreign = $this->create();
        $foreign->update(['owner_id' => null, 'created_by' => 'another-manager']);
        Queue::fake();
        $this->post(route('admin.properties.bulk-save'), ['rows_json' => json_encode([$this->unitRow($foreign->id)]), 'page' => 1])->assertSessionHasErrors('rows.0.parentKey');
        $this->post(route('admin.properties.bulk-save'), ['rows_json' => json_encode([$this->roomRow($foreign->id)]), 'page' => 1])->assertSessionHasErrors('rows.0.parentKey');
        $this->post(route('admin.properties.bulk-save'), ['rows_json' => json_encode([$this->unitRow('new-missing')]), 'page' => 1])->assertSessionHasErrors('rows.0.parentKey');
        Queue::assertNothingPushed();
    }

    public function test_each_entity_requires_its_own_permission_and_worker_rechecks_child_permissions(): void
    {
        Queue::fake();
        $property = $this->create();
        $this->post(route('admin.properties.bulk-save'), ['rows_json' => json_encode([$this->unitRow($property->id)]), 'page' => 1])->assertSessionHas('error', 'You have no permission.');
        $this->hierarchyPermissions();
        $rows = [$this->unitRow($property->id), $this->roomRow('new-unit-1')];
        $operations = app(PropertyBulkOperationService::class);
        $operation = $operations->start($this->validated($rows), $this->manager, [], (string) Str::uuid(), 1, 'draft');
        $this->grant(['property.tab', 'property.bulk edit', 'property.show unit', 'unit.create', 'unit.show room']);
        $operations->process($operation->id);
        $this->assertSame('failed', $operation->fresh()->status);
        $this->assertDatabaseCount('units', 0);
        $this->assertDatabaseCount('rooms', 0);
    }

    public function test_hierarchy_failure_rolls_back_every_record_and_audit(): void
    {
        $this->hierarchyPermissions();
        $rows = [$this->row(['entity' => 'property', 'clientKey' => 'new-property-1']), $this->unitRow('new-property-1'), $this->roomRow('new-unit-1')];
        $audits = DB::table('audit_logs')->count();
        try {
            app(PropertyBulkService::class)->save($this->validated($rows), $this->manager, [], null, fn () => throw new \RuntimeException('Rollback hierarchy'));
            $this->fail('Expected failure.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Rollback hierarchy', $exception->getMessage());
        }
        $this->assertDatabaseCount('properties', 0);
        $this->assertDatabaseCount('units', 0);
        $this->assertDatabaseCount('rooms', 0);
        $this->assertSame($audits, DB::table('audit_logs')->count());
    }

    public function test_units_without_a_property_owner_require_an_explicit_authorized_owner(): void
    {
        $this->hierarchyPermissions();
        $property = $this->create(['ownerId' => '']);
        $this->post(route('admin.properties.bulk-save'), ['rows_json' => json_encode([$this->unitRow($property->id)]), 'page' => 1])->assertSessionHasErrors('rows.0.ownerId');
        app(PropertyBulkService::class)->save($this->validated([$this->unitRow($property->id, ['ownerId' => $this->owner->id])]), $this->manager);
        $this->assertSame($this->owner->id, Unit::firstOrFail()->owner_id);
    }

    public function test_existing_child_edits_preserve_occupancy_and_room_removal_updates_counts_and_assets(): void
    {
        $this->hierarchyPermissions();
        $property = $this->create();
        app(PropertyBulkService::class)->save($this->validated([$this->unitRow($property->id), $this->roomRow('new-unit-1')]), $this->manager);
        $unit = Unit::firstOrFail();
        $room = Room::firstOrFail();
        $room->update(['status' => 'Occupied']);
        $row = $this->roomRow($unit->id, ['action' => 'update', 'id' => $room->id, 'clientKey' => $room->id, 'version' => app(PropertyBulkService::class)->revision($room->fresh()), 'roomType' => 'Master']);
        app(PropertyBulkService::class)->save($this->validated([$row]), $this->manager);
        $this->assertSame('Occupied', $room->fresh()->status);
        $this->assertSame('Master', $room->fresh()->room_type);
        DB::table('asset_room')->insert(['id' => (string) Str::ulid(), 'room_id' => $room->id, 'status' => 'Active']);
        $row['action'] = 'remove';
        $row['version'] = app(PropertyBulkService::class)->revision($room->fresh());
        app(PropertyBulkService::class)->save($this->validated([$row]), $this->manager);
        $this->assertSame('Inactive', $room->fresh()->status);
        $this->assertEquals(0, $unit->fresh()->total_rooms);
        $this->assertSame('Inactive', DB::table('asset_room')->value('status'));
    }

    public function test_hierarchy_grid_has_three_tabs_and_recovered_children_include_authorized_parents(): void
    {
        $this->hierarchyPermissions();
        $property = $this->create();
        app(PropertyBulkService::class)->save($this->validated([$this->unitRow($property->id), $this->roomRow('new-unit-1')]), $this->manager);
        $unit = Unit::firstOrFail();
        $room = Room::firstOrFail();
        $this->getJson(route('admin.properties.bulk-edit', ['entity' => 'unit']))->assertOk()->assertJsonPath('rows.0.entity', 'unit')->assertJsonPath('parents.0.key', $property->id);
        $this->getJson(route('admin.properties.bulk-edit', ['entity' => 'all', 'ids' => [$room->id]]))->assertOk()->assertJsonPath('rows.0.entity', 'room')->assertJsonCount(2, 'parents');
        $view = app(PropertyBulkController::class)->index(Request::create('/'), app(PropertyBulkService::class), app(PropertyBulkOperationService::class));
        $source = str_replace(['<x-app-layout>', '</x-app-layout>'], '', file_get_contents(resource_path('views/adminSide/rooms/property/bulk-edit.blade.php')));
        $html = Blade::render($source, $view->getData());
        $this->assertSame(3, substr_count($html, 'role="tab"'));
        $this->assertSame(3, substr_count($html, 'aria-label="Validation errors"'));
        $this->assertSame(3, substr_count($html, '<thead class="sticky top-0'));
        $this->assertLessThan(strpos($html, 'x-ref="gridViewport"'), strpos($html, 'role="tablist"'));
        $this->assertStringContainsString('Choose property', $html);
        $this->assertStringContainsString('Choose unit', $html);
        $this->assertStringNotContainsString('<x-form.', $html);
    }

    public function test_real_database_queue_worker_saves_hierarchy_and_completes_with_session_message(): void
    {
        (require database_path('migrations/0001_01_01_000002_create_jobs_table.php'))->up();
        $this->hierarchyPermissions();
        $key = (string) Str::uuid();
        $rows = [$this->roomRow('new-unit-1'), $this->unitRow('new-property-1'), $this->row(['entity' => 'property', 'clientKey' => 'new-property-1'])];
        $this->post(route('admin.properties.bulk-save'), ['rows_json' => json_encode($rows), 'page' => 1, 'request_key' => $key])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('bulk', DB::table('jobs')->value('queue'));
        $this->getJson(route('admin.properties.bulk-progress', $key))->assertJsonPath('status', 'queued')->assertJsonPath('processed', 0);
        $this->assertSame(0, Artisan::call('queue:work', ['connection' => 'bulk', '--queue' => 'bulk', '--once' => true, '--timeout' => 600, '--tries' => 1]));
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
        $this->getJson(route('admin.properties.bulk-progress', $key))->assertJsonPath('status', 'succeeded')->assertJsonPath('processed', 3)->assertJsonPath('percent', 100);
        $this->assertSame(1, Room::count());
        $this->get(route('admin.properties.bulk-complete', $key))->assertRedirect(route('admin.properties.index'))->assertSessionHas('success', 'Saved: 3 new, 0 edited, 0 marked removed.');
    }

    public function test_missing_worker_and_stalled_processing_fail_clearly_and_late_jobs_cannot_save(): void
    {
        Queue::fake();
        $operations = app(PropertyBulkOperationService::class);
        foreach (['queued' => 301, 'processing' => 661] as $status => $seconds) {
            $operation = $operations->start([$this->row()], $this->manager, [], (string) Str::uuid(), 1, 'draft');
            $operation->update(['status' => $status, 'updated_at' => now()->subSeconds($seconds)]);
            $this->getJson(route('admin.properties.bulk-progress', $operation->request_key))->assertJsonPath('status', 'failed');
            $this->assertNull($operation->fresh()->payload);
            $this->assertStringContainsString($status === 'queued' ? 'worker' : 'time limit', $operation->fresh()->errors['bulk'][0]);
            $operations->process($operation->id);
            $this->assertSame(0, Property::count());
            $this->get(route('admin.properties.bulk-complete', $operation->request_key))->assertSessionHasErrors('bulk');
        }
    }

    public function test_pending_progress_outage_returns_message_without_cancelling_or_acknowledging_job(): void
    {
        Queue::fake();
        $operations = app(PropertyBulkOperationService::class);
        $operation = $operations->start([$this->row()], $this->manager, [], (string) Str::uuid(), 1, 'draft');
        $this->get(route('admin.properties.bulk-complete', ['requestKey' => $operation->request_key, 'progress_unavailable' => 1]))
            ->assertRedirect(route('admin.properties.index'))->assertSessionHas('error');
        $this->assertSame('queued', $operation->fresh()->status);
        $this->assertNull($operation->fresh()->acknowledged_at);
        $this->assertNotNull($operation->fresh()->payload);
        $operations->process($operation->id);
        $operations->fail($operation, ['bulk' => ['Late failure']]);
        $this->assertSame('succeeded', $operation->fresh()->status);
    }

    public function test_cancellation_at_commit_rolls_back_all_hierarchy_records(): void
    {
        Queue::fake();
        $operations = app(PropertyBulkOperationService::class);
        $operation = $operations->start([$this->row()], $this->manager, [], (string) Str::uuid(), 1, 'draft');
        $records = app(PropertyBulkService::class);
        $auditCount = DB::table('audit_logs')->count();
        $mock = \Mockery::mock(PropertyBulkService::class)->makePartial();
        $mock->shouldReceive('save')->once()->andReturnUsing(function ($rows, $manager, $uploads, $onProgress, $beforeCommit) use ($records, $operation) {
            return $records->save($rows, $manager, $uploads, $onProgress, function ($counts) use ($operation, $beforeCommit) {
                DB::table('bulk_operations')->where('id', $operation->id)->update(['status' => 'failed']);
                $beforeCommit($counts);
            });
        });
        (new PropertyBulkOperationService($mock))->process($operation->id);
        $this->assertSame(0, Property::count());
        $this->assertSame($auditCount, DB::table('audit_logs')->count());
        $this->assertSame('failed', $operation->fresh()->status);
    }

    public function test_bulk_edit_grant_is_required_for_page_requests_and_queued_writes(): void
    {
        Queue::fake();
        $operations = app(PropertyBulkOperationService::class);
        $operation = $operations->start($this->validated([$this->row()]), $this->manager, [], (string) Str::uuid(), 1, 'draft');
        $this->grant(array_values(array_diff($this->manager->account_permissions, ['property.bulk edit'])));

        $view = app(PropertyBulkController::class)->index(\Illuminate\Http\Request::create('/'), app(PropertyBulkService::class), $operations);
        $this->assertSame('errors.403', $view->name());
        $this->post(route('admin.properties.bulk-save'), ['rows_json' => json_encode([$this->row()]), 'page' => 1])
            ->assertRedirect()->assertSessionHas('error', 'You have no permission.');
        $this->get(route('admin.properties.bulk-progress', $operation->request_key))
            ->assertRedirect()->assertSessionHas('error', 'You have no permission.');
        $this->get(route('admin.properties.bulk-complete', $operation->request_key))
            ->assertRedirect()->assertSessionHas('error', 'You have no permission.');
        $this->assertNull($operation->fresh()->acknowledged_at);

        $operations->process($operation->id);
        $this->assertSame('failed', $operation->fresh()->status);
        $this->assertSame(['bulk' => ['You have no permission.']], $operation->fresh()->errors);
        $this->assertDatabaseCount('properties', 0);
    }

    public function test_a_full_unit_info_import_fits_one_batch(): void
    {
        $rows = [$this->row(['entity' => 'property', 'clientKey' => 'new-property-1'])];
        foreach (range(1, 999) as $number) {
            $rows[] = ['action' => 'create', 'entity' => 'unit', 'clientKey' => 'new-unit-'.$number, 'parentKey' => 'new-property-1', 'unitNo' => (string) $number, 'rowNumber' => $number];
        }
        $this->assertCount(1000, $this->validated($rows));
        $rows[] = ['action' => 'create', 'entity' => 'unit', 'clientKey' => 'new-unit-1000', 'parentKey' => 'new-property-1', 'unitNo' => '1000', 'rowNumber' => 1000];
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $this->validated($rows);
    }
}
