<?php

namespace App\Services;

use App\Models\StoreIntegration;
use Illuminate\Support\Facades\Http;

class MetaConversionsApi
{
    private const EVENT_MAP = [
        'view_item' => 'ViewContent',
        'add_to_cart' => 'AddToCart',
        'begin_checkout' => 'InitiateCheckout',
        'purchase' => 'Purchase',
    ];

    public function isEnabled(?StoreIntegration $settings): bool
    {
        return (bool) (
            $settings
            && $settings->mode !== 'gtm'
            && $settings->meta_enabled
            && $settings->meta_pixel_id
            && $settings->meta_capi_token
        );
    }

    public function mapEventName(string $name): ?string
    {
        return self::EVENT_MAP[$name] ?? null;
    }

    public function buildPayload(StoreIntegration $settings, array $event, array $context = []): ?array
    {
        $metaName = $this->mapEventName((string) ($event['name'] ?? ''));
        if (! $metaName || ! $this->isEnabled($settings)) {
            return null;
        }

        $items = array_values(array_filter($event['items'] ?? [], 'is_array'));
        $userData = array_filter([
            'client_ip_address' => $context['ip'] ?? null,
            'client_user_agent' => $context['user_agent'] ?? null,
            'fbp' => $context['fbp'] ?? null,
            'fbc' => $context['fbc'] ?? null,
            'em' => ! empty($context['email']) ? [hash('sha256', strtolower(trim((string) $context['email'])))] : null,
            'ph' => ! empty($context['phone']) ? [hash('sha256', preg_replace('/\D+/', '', (string) $context['phone']))] : null,
        ], fn ($value) => $value !== null && $value !== [] && $value !== '');

        $eventData = [
            'event_name' => $metaName,
            'event_time' => $context['event_time'] ?? time(),
            'event_id' => (string) ($event['id'] ?? ''),
            'action_source' => 'website',
            'custom_data' => [
                'currency' => (string) ($event['currency'] ?? 'INR'),
                'value' => (float) ($event['value'] ?? 0),
                'content_ids' => array_values(array_map(fn ($item) => (string) ($item['item_id'] ?? ''), $items)),
                'content_type' => 'product',
                'contents' => array_values(array_map(fn ($item) => [
                    'id' => (string) ($item['item_id'] ?? ''),
                    'quantity' => (int) ($item['quantity'] ?? 1),
                    'item_price' => (float) ($item['price'] ?? 0),
                ], $items)),
            ],
        ];

        if (! empty($context['source_url'])) {
            $eventData['event_source_url'] = (string) $context['source_url'];
        }
        if ($userData) {
            $eventData['user_data'] = $userData;
        }

        $payload = ['data' => [$eventData]];
        if (! empty($settings->meta_test_event_code)) {
            $payload['test_event_code'] = $settings->meta_test_event_code;
        }

        return $payload;
    }

    public function send(StoreIntegration $settings, array $event, array $context = []): void
    {
        $payload = $this->buildPayload($settings, $event, $context);
        if (! $payload) {
            return;
        }

        try {
            $url = sprintf('https://graph.facebook.com/v21.0/%s/events', urlencode((string) $settings->meta_pixel_id));
            Http::timeout(5)
                ->asJson()
                ->post($url.'?access_token='.urlencode((string) $settings->meta_capi_token), $payload);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
