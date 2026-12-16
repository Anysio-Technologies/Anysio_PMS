<?php

namespace App\Jobs;

use App\Services\Hub\HubDocumentTemplates;
use App\Services\Hub\HubMode;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Sends the subscription invoice and receipt templates to the Anysio hub; see HubDocumentTemplates. */
class PushDocumentTemplatesToHub implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $uniqueFor = 60;

    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function handle(HubDocumentTemplates $templates): void
    {
        if (HubMode::enabled()) {
            $templates->push();
        }
    }
}
