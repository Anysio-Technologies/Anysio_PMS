<?php

namespace App\Console\Commands;

use App\Services\Hub\HubDocumentTemplates;
use App\Services\Hub\HubException;
use App\Services\Hub\HubMode;
use Illuminate\Console\Command;

class PushDocumentTemplates extends Command
{
    protected $signature = 'hub:push-templates';

    protected $description = 'Send the subscription invoice and receipt templates (admin@anysio.com) to the Anysio hub';

    public function handle(HubDocumentTemplates $templates): int
    {
        if (! HubMode::enabled()) {
            $this->error('The Anysio hub is not turned on (AUTH_DRIVER is not "hub").');

            return self::FAILURE;
        }
        if (! $payload = $templates->payload()) {
            $this->error('There is no '.HubDocumentTemplates::ISSUER_EMAIL.' account in PMS.');

            return self::FAILURE;
        }
        try {
            $active = $templates->push();
        } catch (HubException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        foreach ($payload['templates'] as $template) {
            $this->line(ucfirst($template['category']).': '.$template['title'].' v'.$template['version']);
        }
        $this->info('Sent '.count($active).' template(s) to the hub.');

        return self::SUCCESS;
    }
}
