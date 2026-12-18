<?php

namespace Tests\Feature;

use App\Services\DocumentTemplateService;
use Tests\TestCase;

class DocumentLogoPlaceholderTest extends TestCase
{
    private const TEMPLATE = '<div><img data-variable="user_company_logo" src="/image/anysio_logo.png"/>X</div>';

    public function test_company_logo_replaces_the_anysio_placeholder(): void
    {
        $html = app(DocumentTemplateService::class)->replaceData(self::TEMPLATE, ['user_company_logo' => '/storage/logos/acme.png']);

        $this->assertStringContainsString('src="/storage/logos/acme.png"', $html);
        $this->assertStringNotContainsString('anysio_logo.png', $html);
    }

    public function test_company_without_logo_does_not_print_the_anysio_logo(): void
    {
        foreach ([[], ['user_company_logo' => 'N/A'], ['user_company_logo' => null]] as $data) {
            $html = app(DocumentTemplateService::class)->replaceData(self::TEMPLATE, $data);

            $this->assertStringNotContainsString('<img', $html);
        }
    }
}
