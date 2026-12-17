<?php

namespace Tests\Feature;

use App\Http\Controllers\SettingsController;
use App\Models\{Lease, Property, Room, Setting, Unit, User};
use App\Services\{LeasableDisplayService, SettingService};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Gate, Schema};
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LeaseDisplaySettingsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::create('users', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('role');
            $table->timestamps();
        });
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('user_id');
            $table->string('key');
            $table->text('value');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['user_id', 'key']);
        });
        Schema::create('owners', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('user_id');
            $table->string('agent_id')->nullable();
            $table->timestamps();
        });
        Schema::create('properties', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('created_by')->nullable();
            $table->string('owner_id')->nullable();
            $table->timestamps();
        });
        Schema::create('units', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('property_id');
            $table->string('unit_no');
            $table->string('address')->nullable();
            $table->string('created_by')->nullable();
            $table->string('owner_id')->nullable();
            $table->timestamps();
        });
        Schema::create('rooms', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('unit_id');
            $table->string('room_no');
            $table->timestamps();
        });
        DB::table('users')->insert([['id' => 'agent', 'role' => 'agentAdmin'], ['id' => 'other', 'role' => 'agentAdmin']]);
        DB::table('properties')->insert([
            ['id' => 'p1', 'name' => 'Kampar Barat', 'address' => 'JALAN KAMPAR BARAT 10, TAMAN KAMPAR BARAT', 'created_by' => 'agent', 'owner_id' => null],
            ['id' => 'p2', 'name' => 'Other Place', 'address' => 'Jalan Other 5', 'created_by' => 'other', 'owner_id' => null],
        ]);
        DB::table('units')->insert([
            ['id' => 'u1', 'property_id' => 'p1', 'unit_no' => '23-1-1', 'address' => null, 'created_by' => 'agent', 'owner_id' => null],
            ['id' => 'u2', 'property_id' => 'p1', 'unit_no' => '23-1-2', 'address' => 'JALAN KAMPAR BARAT 1, TAMAN KAMPAR BARAT', 'created_by' => 'agent', 'owner_id' => null],
            ['id' => 'u3', 'property_id' => 'p2', 'unit_no' => '9-9', 'address' => null, 'created_by' => 'other', 'owner_id' => null],
        ]);
        DB::table('rooms')->insert(['id' => 'r1', 'unit_id' => 'u1', 'room_no' => 'R1']);
    }

    public function test_road_number_is_read_from_common_address_styles(): void
    {
        $this->assertSame('10', LeasableDisplayService::roadNumber('JALAN KAMPAR BARAT 10, TAMAN KAMPAR BARAT, 31900 KAMPAR, PERAK'));
        $this->assertSame('10', LeasableDisplayService::roadNumber('Jalan Kampar Barat 10 Taman Kampar Barat 31900 Kampar'));
        $this->assertSame('1/2', LeasableDisplayService::roadNumber('No 5, Jalan 1/2, Taman Melawati'));
        $this->assertSame('2/24', LeasableDisplayService::roadNumber('12, Jalan SS 2/24, 47300 Petaling Jaya'));
        $this->assertSame('3A', LeasableDisplayService::roadNumber('Lorong 3a, Taman Desa'));
        $this->assertNull(LeasableDisplayService::roadNumber('Jalan Mawar, 31900 Kampar'));
        $this->assertNull(LeasableDisplayService::roadNumber('Taman Kampar Barat, 31900 Kampar'));
        $this->assertNull(LeasableDisplayService::roadNumber(null));
    }

    public function test_label_is_plain_by_default_and_follows_the_place_account_setting(): void
    {
        $unit = Unit::findOrFail('u1');
        $this->assertSame('23-1-1', $this->freshLabel($unit));

        $this->save('agent', true, ['unit']);
        $this->assertSame('23-1-1(10)', $this->freshLabel(Unit::findOrFail('u1')), 'Unit without an address uses the property address.');
        $this->assertSame('23-1-2(1)', $this->freshLabel(Unit::findOrFail('u2')), 'Unit address wins over the property address.');
        $this->assertSame('R1', $this->freshLabel(Room::findOrFail('r1')), 'Rooms are not ticked.');
        $this->assertSame('Kampar Barat', $this->freshLabel(Property::findOrFail('p1')));
        $this->assertSame('9-9', $this->freshLabel(Unit::findOrFail('u3')), 'Another account keeps its own setting.');

        $this->save('agent', true, ['room', 'property']);
        $this->assertSame('R1(10)', $this->freshLabel(Room::findOrFail('r1')));
        $this->assertSame('Kampar Barat(10)', $this->freshLabel(Property::findOrFail('p1')));
        $this->assertSame('23-1-1', $this->freshLabel(Unit::findOrFail('u1')), 'An unticked default stays unticked.');

        $lease = (new Lease())->setRelation('leasable', Room::findOrFail('r1'));
        $this->app->forgetScopedInstances();
        $this->assertSame('R1(10)', $lease->leasable_name);
    }

    public function test_settings_update_saves_for_the_signed_in_account_and_checks_permission(): void
    {
        $this->actingAs(User::findOrFail('agent'));
        Gate::swap(new \Illuminate\Auth\Access\Gate($this->app, fn () => auth()->user()));
        Gate::define('settings.edit place names', fn () => false);

        $response = $this->update(['show_road_no' => 1, 'apply_to' => ['unit']]);
        $this->assertSame('You have no permission.', $response->getSession()?->get('error') ?? session('error'));
        $this->assertSame(0, Setting::count());

        Gate::define('settings.edit place names', fn () => true);
        $this->update(['show_road_no' => 1, 'apply_to' => ['unit', 'room']]);
        $saved = app(SettingService::class)->getEffectiveSettings('agent')[LeasableDisplayService::SETTING_KEY]['value'];
        $this->assertSame(['show_road_no' => true, 'apply_to' => ['unit', 'room']], $saved);

        $this->expectException(ValidationException::class);
        $this->update(['show_road_no' => 1, 'apply_to' => ['garage']]);
    }

    private function update(array $values)
    {
        $request = Request::create('/settings', 'PATCH', [LeasableDisplayService::SETTING_KEY => $values, 'tab' => 'lease']);
        $this->app->instance('request', $request);

        return Model::withoutEvents(fn () => app(SettingsController::class)->update($request, app(SettingService::class)));
    }

    private function save(string $userId, bool $on, array $applyTo): void
    {
        Model::withoutEvents(fn () => app(SettingService::class)->saveLeaseDisplaySettings($userId, $on, $applyTo));
    }

    /** A new request: the display service remembers settings only for one request. */
    private function freshLabel(Model $place): string
    {
        $this->app->forgetScopedInstances();

        return app(LeasableDisplayService::class)->label($place);
    }
}
