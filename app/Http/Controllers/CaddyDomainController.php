<?php

namespace App\Http\Controllers;

use App\Services\StoreDomains;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CaddyDomainController extends Controller
{
    public function __invoke(Request $request, StoreDomains $domains): Response
    {
        $secret = trim((string) config('store_domains.caddy_ask_secret', ''));
        if ($secret !== '') {
            $provided = (string) ($request->header('X-Caddy-Ask-Secret') ?: $request->query('token', ''));
            abort_unless($provided !== '' && hash_equals($secret, $provided), 403);
        } else {
            $ip = (string) $request->ip();
            $isPublicIp = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
            abort_if($ip === '' || $isPublicIp, 403);
        }

        $domain = $domains->normalizeHost((string) $request->query('domain', ''));
        abort_unless($domains->canServeTls($domain), 403);

        return response('ok', 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }
}
