<?php

namespace App\Services;

use App\Models\{DocumentTemplate, Invoice, Property, Room, Unit, User};
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Changes the template an existing invoice prints with. The invoice's own data is never touched. */
class InvoiceFormatService
{
    public function __construct(private LeaseManagementResolver $managers) {}

    /** The template with this id when the invoice may use it. */
    public function find(Invoice $invoice, string $templateId): DocumentTemplate
    {
        return $this->available($invoice)->firstWhere('id', $templateId)
            ?? throw ValidationException::withMessages(['format' => 'This format can\'t be used for this invoice. Refresh the page and try again.']);
    }

    public function change(Invoice $invoice, string $templateId): DocumentTemplate
    {
        $template = $this->find($invoice, $templateId);
        $invoice->update(['document_template_id' => $template->id]);

        return $template;
    }

    /** Choices for the format picker. */
    public function options(Invoice $invoice): array
    {
        return $this->available($invoice)->map(fn (DocumentTemplate $template) => [
            'value' => $template->id,
            'label' => $template->title.' v'.$template->version.($template->status === 'active' ? ' (active)' : ''),
        ])->values()->all();
    }

    /**
     * The invoice's current template, the newest version of every invoice template of the
     * account that issues it, and the active system ones. Never another account's.
     */
    private function available(Invoice $invoice): Collection
    {
        // Platform invoices (packages) keep the platform's format.
        if (!$invoice->lease_id && !$invoice->isOwnerInvoice()) {
            return collect();
        }
        $issuerId = $this->issuer($invoice)?->id;
        $categories = [DocumentTemplate::CATEGORY_INVOICE];
        if ($this->isForMaintenance($invoice)) {
            $categories[] = DocumentTemplate::CATEGORY_MAINTENANCE_INVOICE;
        }

        // The documents themselves can be large, so only their details are loaded.
        $columns = ['id', 'parent_id', 'user_id', 'category', 'title', 'version', 'status'];
        $templates = DocumentTemplate::query()->select($columns)
            ->whereIn('category', $categories)
            ->where(fn ($query) => $query
                ->where(fn ($system) => $system->whereNull('user_id')->where('status', 'active'))
                ->when($issuerId, fn ($own) => $own->orWhere('user_id', $issuerId)))
            ->latest('id')->get()
            ->unique(fn (DocumentTemplate $template) => $template->parent_id ?: $template->id);

        $current = $invoice->document_template_id;
        if ($current && !$templates->contains('id', $current)) {
            $templates->push(...DocumentTemplate::query()->select($columns)->whereKey($current)->get());
        }

        return $templates->sortBy(fn (DocumentTemplate $template) => [
            $template->id !== $current, $template->status !== 'active', $template->title,
        ])->values();
    }

    private function isForMaintenance(Invoice $invoice): bool
    {
        return $invoice->type === 'maintenance'
            || $invoice->loadMissing('items')->items->contains(fn ($item) => $item->maintenance_id !== null);
    }

    /** The account whose letterhead the invoice prints. */
    private function issuer(Invoice $invoice): ?User
    {
        if ($invoice->lease) {
            return $this->managers->letterheadIssuer($invoice->lease);
        }
        $place = $invoice->billable;

        return $place instanceof Property || $place instanceof Unit || $place instanceof Room
            ? $this->managers->resolveLeasable($place) : null;
    }
}
