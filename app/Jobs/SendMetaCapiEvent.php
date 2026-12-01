<?php

namespace App\Jobs;

use App\Models\StoreIntegration;
use App\Services\MetaConversionsApi;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SendMetaCapiEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(
        public int $tenantId,
        public array $event,
        public array $context = []
    ) {}

    public function handle(MetaConversionsApi $capi): void
    {
        $settings = StoreIntegration::where('tenant_id', $this->tenantId)->first();
        if (! $settings) {
            return;
        }

        $capi->send($settings, $this->event, $this->context);
    }
}
