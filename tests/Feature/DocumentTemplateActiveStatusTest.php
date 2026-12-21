<?php

namespace Tests\Feature;

use App\Models\DocumentTemplate;
use App\Services\DocumentTemplateService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DocumentTemplateActiveStatusTest extends TestCase
{
    private DocumentTemplateService $service;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('user_id')->nullable(); $table->string('event');
            $table->string('auditable_type'); $table->string('auditable_id')->nullable(); $table->longText('old_values')->nullable();
            $table->longText('new_values')->nullable(); $table->string('ip_address')->nullable(); $table->text('user_agent')->nullable();
            $table->timestamps();
        });
        (require database_path('migrations/2026_01_03_144036_create_document_templates_table.php'))->up();
        $this->service = app(DocumentTemplateService::class);
    }

    private function make(string $category, string $title, string $userId = 'account-1'): DocumentTemplate
    {
        return $this->service->create([
            'user_id' => $userId, 'category' => $category, 'title' => $title,
            'version' => '1.0.0', 'details' => '', 'html_template' => '<p>'.$title.'</p>',
        ]);
    }

    private function templateStatus(DocumentTemplate $template): string
    {
        return $template->fresh()->status;
    }

    public function test_many_agreements_stay_active_but_invoices_keep_one(): void
    {
        $room = $this->make('agreement', 'Room tenancy');
        $shop = $this->make('agreement', 'Shop lot tenancy');
        $this->assertSame(['active', 'active'], [$this->templateStatus($room), $this->templateStatus($shop)]);

        $oldInvoice = $this->make('invoice', 'Old invoice');
        $newInvoice = $this->make('invoice', 'New invoice');
        $this->assertSame(['inactive', 'active'], [$this->templateStatus($oldInvoice), $this->templateStatus($newInvoice)]);

        // Another account's invoice template is never touched.
        $otherInvoice = $this->make('invoice', 'Other account', 'account-2');
        $this->assertSame('active', $this->templateStatus($newInvoice));
        $this->assertSame('active', $this->templateStatus($otherInvoice));
    }

    public function test_new_version_replaces_only_its_own_template(): void
    {
        $room = $this->make('agreement', 'Room tenancy');
        $shop = $this->make('agreement', 'Shop lot tenancy');

        $shopV2 = $this->service->createNewVersion($shop, [
            'user_id' => 'account-1', 'category' => 'agreement', 'title' => 'Shop lot tenancy',
            'version' => '1.1.0', 'details' => '', 'html_template' => '<p>v2</p>',
        ]);

        $this->assertSame('active', $this->templateStatus($room));
        $this->assertSame('inactive', $this->templateStatus($shop));
        $this->assertSame('active', $this->templateStatus($shopV2));

        // Activating the old version switches its own newer version off only.
        $this->service->activate($shop->fresh());
        $this->assertSame(['active', 'inactive', 'active'], [$this->templateStatus($shop), $this->templateStatus($shopV2), $this->templateStatus($room)]);
    }

    public function test_activating_an_invoice_switches_the_other_invoice_off(): void
    {
        $first = $this->make('invoice', 'First');
        $second = $this->make('invoice', 'Second');

        $this->service->activate($first->fresh());

        $this->assertSame(['active', 'inactive'], [$this->templateStatus($first), $this->templateStatus($second)]);
    }

    public function test_only_agreements_can_be_set_inactive(): void
    {
        $agreement = $this->make('agreement', 'Shop lot tenancy');
        $this->service->deactivate($agreement);
        $this->assertSame('inactive', $this->templateStatus($agreement));

        $invoice = $this->make('invoice', 'Invoice');
        $this->expectException(\InvalidArgumentException::class);
        $this->service->deactivate($invoice);
    }
}
