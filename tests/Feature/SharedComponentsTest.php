<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/** Buttons, forms, modals and page parts come from the shared package anysio/ui, like in the Anysio Hub. */
class SharedComponentsTest extends TestCase
{
    public function test_shared_components_come_from_the_package(): void
    {
        $this->assertFileDoesNotExist(resource_path('views/components/form/primary-button.blade.php'));

        $html = Blade::render('<x-form.primary-button>Save</x-form.primary-button>');

        $this->assertStringContainsString('Save', $html);
        $this->assertStringContainsString('bg-indigo-600', $html);
    }

    public function test_page_components_from_the_hub_work_in_pms(): void
    {
        $html = Blade::render('<x-ui.page-header title="Invoices" /><x-ui.badge status="paid" />');

        $this->assertStringContainsString('Invoices', $html);
        $this->assertStringContainsString('bg-emerald-100', $html);
    }

    public function test_pms_own_components_are_still_used(): void
    {
        $this->assertFileExists(resource_path('views/components/table/search.blade.php'));
        $this->assertFileExists(resource_path('views/components/modals/error-modal.blade.php'));
    }

    public function test_dialog_and_date_picker_come_from_the_package(): void
    {
        $this->assertFileDoesNotExist(resource_path('views/components/modals/confirmation-modal.blade.php'));
        $this->assertFileDoesNotExist(resource_path('views/components/form/date-input.blade.php'));

        $html = Blade::render('<x-modals.confirmation-modal id="void-modal" title="Void Invoice">Body</x-modals.confirmation-modal>'
            .'<x-form.date-input id="due" name="due" value="2026-01-01" />');

        $this->assertStringContainsString('Void Invoice', $html);
        $this->assertStringContainsString('open-void-modal.window', $html);
        $this->assertStringContainsString('DD/MM/YYYY', $html);
    }
}
