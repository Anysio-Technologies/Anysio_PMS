<?php

namespace App\Services\Hub;

use App\Models\DocumentTemplate;
use App\Models\User;
use App\Services\DocumentTemplateService;
use App\Services\InvoiceService;

/**
 * Subscription invoices and receipts use the platform admin's (admin@anysio.com)
 * active invoice and receipt templates. The Anysio hub bills subscriptions, so it
 * gets the same templates and company details to print the same documents.
 */
class HubDocumentTemplates
{
    public const ISSUER_EMAIL = 'admin@anysio.com';

    public const CATEGORIES = ['invoice', 'receipt'];

    public function __construct(private HubClient $hub, private DocumentTemplateService $templates) {}

    public function concerns(DocumentTemplate $template): bool
    {
        return in_array($template->category, self::CATEGORIES, true)
            && User::whereKey($template->user_id)->where('email', self::ISSUER_EMAIL)->exists();
    }

    public function payload(): ?array
    {
        $issuer = User::where('email', self::ISSUER_EMAIL)->first();
        if (! $issuer) {
            return null;
        }
        $company = $this->templates->getCompanyInfo($issuer);

        return [
            // The same details PMS prints on subscription invoices; the address comes from the admin's company.
            'issuer' => InvoiceService::PLATFORM_ISSUER + ['address' => $company['address']],
            'templates' => DocumentTemplate::where('user_id', $issuer->id)->whereIn('category', self::CATEGORIES)
                ->where('status', 'active')->latest('updated_at')->get()->unique('category')
                ->map(fn (DocumentTemplate $template) => [
                    'id' => $template->id, 'category' => $template->category, 'title' => $template->title,
                    'version' => $template->version, 'html' => $template->html_template,
                ])->values()->all(),
        ];
    }

    /** @return array<string, string> active template id by category, as the hub saved them */
    public function push(): array
    {
        $payload = $this->payload();
        if ($payload === null) {
            return [];
        }

        return $this->hub->syncDocumentTemplates($payload);
    }
}
