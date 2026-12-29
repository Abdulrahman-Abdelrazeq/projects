<?php

namespace App\Services;

use App\Models\Shop;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Calls the internal endpoints of the shops API (api/v7/{shop_code}/internal/...).
 * They are protected by a key shared between the two projects.
 */
class ShopApi
{
    /** @return array|null the answer of the shop, null when it failed */
    public function post(Shop $shop, $path, array $data = [])
    {
        return $this->postMany([$shop], $path, function () use ($data) {
            return $data;
        })[$shop->shop_code];
    }

    /**
     * Call many shops at the same time, so one slow shop does not add up to the others.
     *
     * @param iterable $shops
     * @param callable $data receives the shop and returns the body to send
     * @return array shop_code => answer, or null for a shop that failed
     */
    public function postMany($shops, $path, callable $data)
    {
        $shops = collect($shops)->keyBy('shop_code');
        $key   = config('shop_api.key');

        if ($shops->isEmpty()) {
            return [];
        }

        if (!$key) {
            Log::error('INTERNAL_API_KEY is missing in .env, the shops cannot be called.');

            return $shops->map(function () {
                return null;
            })->all();
        }

        $responses = Http::pool(function (Pool $pool) use ($shops, $path, $data, $key) {
            return $shops->map(function ($shop) use ($pool, $path, $data, $key) {
                return $pool->as($shop->shop_code)
                    ->withHeaders(['X-Internal-Key' => $key])
                    ->acceptJson()
                    ->withoutRedirecting()
                    ->timeout(config('shop_api.timeout'))
                    ->post(rtrim($shop->link_api, '/') . '/' . $shop->shop_code . '/internal/' . $path, $data($shop));
            })->all();
        });

        return $shops->map(function ($shop) use ($responses, $path) {
            $response = $responses[$shop->shop_code] ?? null;

            if ($response instanceof Response && $response->successful() && $response->json('status') === true) {
                return $response->json();
            }

            Log::warning('Shop API call failed', [
                'shop_code' => $shop->shop_code,
                'path'      => $path,
                'error'     => $response instanceof Response
                    ? $response->status() . ' ' . $response->json('msg')
                    : ($response instanceof \Throwable ? $response->getMessage() : 'no response'),
            ]);

            return null;
        })->all();
    }
}
