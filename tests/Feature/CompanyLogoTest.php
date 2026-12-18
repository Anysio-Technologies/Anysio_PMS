<?php

namespace Tests\Feature;

use App\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CompanyLogoTest extends TestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('companies', function (Blueprint $table) {
            $table->string('id')->primary();
            foreach (['name', 'ssm_new_number', 'ssm_old_number', 'address', 'phone', 'email', 'logo_path', 'ssm_cert_path'] as $field) {
                $table->string($field)->nullable();
            }
            $table->timestamps();
        });
        Schema::create('company_user', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('company_id');
            $table->string('user_id');
            $table->timestamps();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->timestamps();
        });
        Storage::fake('local');
        Storage::fake('public');
    }

    private function company(string $logoPath): Company
    {
        return Model::withoutEvents(fn () => Company::create(['name' => 'Acme', 'logo_path' => $logoPath]));
    }

    public function test_private_logo_is_served_only_through_the_signed_link(): void
    {
        Storage::disk('local')->put('uploads/user_1/companies/logos/a.png', base64_decode(self::PNG));
        $company = $this->company('uploads/user_1/companies/logos/a.png');

        $this->get($company->logo_url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('companies.logo', $company))->assertForbidden();
        $this->assertStringNotContainsString('/storage/', $company->logo_url);
    }

    public function test_logo_still_on_the_public_disk_is_served_until_it_is_moved(): void
    {
        Storage::disk('public')->put('companies/logos/old.png', base64_decode(self::PNG));
        $company = $this->company('companies/logos/old.png');

        $this->get($company->logo_url)->assertOk();
    }

    public function test_non_image_file_is_not_served_as_a_logo(): void
    {
        Storage::disk('local')->put('uploads/user_1/companies/logos/a.png', '<script>alert(1)</script>');
        $company = $this->company('uploads/user_1/companies/logos/a.png');

        $this->get($company->logo_url)->assertNotFound();
    }

    public function test_command_moves_public_logos_to_private_storage(): void
    {
        Storage::disk('public')->put('companies/logos/old.png', base64_decode(self::PNG));
        $company = $this->company('companies/logos/old.png');

        $this->artisan('companies:move-logos-private', ['--dry-run' => true])->assertSuccessful();
        Storage::disk('public')->assertExists('companies/logos/old.png');

        $this->artisan('companies:move-logos-private')->assertSuccessful();
        $newPath = $company->fresh()->logo_path;
        $this->assertStringStartsWith('uploads/user_company_'.$company->id.'/companies/logos/', $newPath);
        Storage::disk('local')->assertExists($newPath);
        Storage::disk('public')->assertMissing('companies/logos/old.png');

        $this->artisan('companies:move-logos-private')->assertSuccessful();
        $this->assertSame($newPath, $company->fresh()->logo_path);
    }
}
