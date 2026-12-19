<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SmartScan\SsmCertificateReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch('/profile', [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        // The account is deactivated, not removed, so its records stay intact.
        $this->assertSame('inactive', $user->fresh()->status);
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from('/profile')
            ->delete('/profile', [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect('/profile');

        $this->assertNotNull($user->fresh());
    }

    public function test_ssm_certificate_scan_returns_the_values_to_fill(): void
    {
        $user = User::factory()->create();
        $reader = $this->mock(SsmCertificateReader::class);
        $reader->shouldReceive('enabled')->andReturnTrue();
        $reader->shouldReceive('read')->once()->andReturn(SsmCertificateReader::toForm([
            'company_name' => 'ANYSIO TECHNOLOGIES SDN. BHD.', 'registration_number' => '202001012345 (1234567-A)',
            'address' => 'NO. 1, JALAN AMPANG, 50450 KUALA LUMPUR', 'is_ssm_document' => true, 'confidence' => 'high',
        ]));

        $this->actingAs($user)->get('/profile')->assertOk()->assertSee('Fill from SSM certificate');
        $this->actingAs($user)
            ->postJson('/profile/company/scan-ssm', ['certificate' => UploadedFile::fake()->create('ssm.pdf', 100, 'application/pdf')])
            ->assertOk()
            ->assertJson(['confidence' => 'high', 'fill' => [
                'company_name' => 'ANYSIO TECHNOLOGIES SDN. BHD.', 'ssm_new_number' => '202001012345',
                'ssm_old_number' => '1234567-A', 'company_address' => 'NO. 1, JALAN AMPANG, 50450 KUALA LUMPUR',
            ]]);
        $this->assertDatabaseCount('companies', 0); // Nothing is saved until the user clicks Save.
    }

    public function test_ssm_certificate_scan_refuses_other_files_and_other_documents(): void
    {
        $user = User::factory()->create();
        $reader = $this->mock(SsmCertificateReader::class);
        $reader->shouldReceive('enabled')->andReturnTrue();
        $reader->shouldReceive('read')->once()->andReturn(SsmCertificateReader::toForm([
            'company_name' => '', 'registration_number' => '', 'address' => '', 'is_ssm_document' => false, 'confidence' => 'high',
        ]));

        $this->postJson('/profile/company/scan-ssm')->assertUnauthorized();
        $this->actingAs($user)
            ->postJson('/profile/company/scan-ssm', ['certificate' => UploadedFile::fake()->create('notes.txt', 1, 'text/plain')])
            ->assertStatus(422)->assertJsonValidationErrors('certificate');
        $this->actingAs($user)
            ->postJson('/profile/company/scan-ssm', ['certificate' => UploadedFile::fake()->create('photo.pdf', 100, 'application/pdf')])
            ->assertStatus(422)->assertJson(['message' => 'No company details were found. Upload the SSM certificate or company profile.']);
    }

    public function test_ssm_scan_box_is_hidden_without_an_api_key(): void
    {
        config(['services.anthropic.key' => null]);

        $this->actingAs(User::factory()->create())->get('/profile')->assertOk()->assertDontSee('Fill from SSM certificate');
    }
}
