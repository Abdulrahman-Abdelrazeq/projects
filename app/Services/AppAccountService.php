<?php

namespace App\Services;

use App\Models\AppAccount;
use App\Models\AppAccountOtp;
use App\Models\AppAccountShop;
use App\Models\Shop;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * One account for all the shops. Each shop keeps its own client record (orders, balance, points);
 * the account only knows the id of that record and asks the shop API for its token.
 */
class AppAccountService
{
    private $api;

    public function __construct(ShopApi $api)
    {
        $this->api = $api;
    }

    /**
     * Send a verification code and return the token that must come back with it.
     * The token ties the code to this request: a code asked for by someone else
     * cannot confirm the data (or password) sent here, and the opposite.
     *
     * @return string|null null when the message could not be sent
     */
    public function sendOtp($purpose, $tele, array $payload = [])
    {
        $test  = $this->isTestTele($tele);
        $code  = $test ? (string) config('shop_api.test_code') : (string) random_int(100000, 999999);
        $token = Str::random(60);

        AppAccountOtp::where('tele', $tele)->orWhere('expires_at', '<', now()->subDay())->delete();
        AppAccountOtp::create([
            'token'      => hash('sha256', $token),
            'purpose'    => $purpose,
            'tele'       => $tele,
            'payload'    => $payload,
            'code'       => Hash::make($code),
            'expires_at' => now()->addMinutes(10),
        ]);

        if ($test) {
            return $token;
        }

        if (config('shop_api.log_otp')) {
            Log::info("OTP for {$tele}: {$code}");
        }

        $sender = AppShops::visible()
            ->when(config('shop_api.otp_shop_code'), function ($query, $shop_code) {
                $query->where('shop_code', $shop_code);
            })
            ->orderBy('sort_order')->orderBy('id')->first();

        $sent = $sender && $this->api->post($sender, 'send-otp', ['tele' => $tele, 'code' => $code]);

        return $sent || config('shop_api.log_otp') ? $token : null;
    }

    private function isTestTele($tele)
    {
        $teles = config('shop_api.test_teles');

        return config('shop_api.test_code')
            && (in_array('*', $teles, true) || in_array($tele, array_map([AppAccount::class, 'normalizeTele'], $teles), true));
    }

    /** @return AppAccountOtp|null the confirmed request, which can be used once */
    public function confirmOtp($token, $code)
    {
        $otp = AppAccountOtp::where('token', hash('sha256', (string) $token))->where('expires_at', '>', now())->first();

        // Count the attempt before checking the code, so parallel guesses cannot pass the limit.
        if (!$otp || !AppAccountOtp::whereKey($otp->id)->where('attempts', '<', AppAccountOtp::MAX_ATTEMPTS)->increment('attempts')) {
            return null;
        }

        if (!Hash::check((string) $code, $otp->code)) {
            return null;
        }

        return AppAccountOtp::whereKey($otp->id)->delete() ? $otp : null;
    }

    /** Things to do after every login: link old records and move the notifications to this device. */
    public function loggedIn(AppAccount $account, $player_id = null)
    {
        if (!$account->shops_linked_at) {
            $this->linkOldClients($account);
        }

        if ($player_id) {
            $this->setPlayer($account, $player_id);
        }

        return $account->createToken('app')->plainTextToken;
    }

    /** Find the client records registered with the same mobile in every shop, before the unified account. */
    private function linkOldClients(AppAccount $account)
    {
        $shops   = AppShops::visible()->get();
        $answers = $this->api->postMany($shops, 'find-client', function () use ($account) {
            return ['tele' => $account->tele];
        });

        foreach (array_filter($answers) as $shop_code => $answer) {
            if ($answer['client']) {
                $this->link($account, $shop_code, $answer['client']);
            }
        }

        // A shop that did not answer is searched again at the next login.
        if (!in_array(null, $answers, true)) {
            $account->update(['shops_linked_at' => now()]);
        }
    }

    private function link(AppAccount $account, $shop_code, $client_id)
    {
        // One query, because the app may open the same shop twice at the same time.
        AppAccountShop::upsert(
            [['app_account_id' => $account->id, 'shop_code' => $shop_code, 'client_id' => $client_id]],
            ['app_account_id', 'shop_code'],
            ['client_id']
        );
    }

    /** @return array|null the api_token of the account inside the shop; the client record is created when missing */
    public function openShop(AppAccount $account, Shop $shop)
    {
        $answer = $this->api->post($shop, 'open-client', [
            'tele'      => $account->tele,
            'name'      => $account->name,
            'email'     => $account->email,
            'region'    => $account->region_name,
            'city'      => $account->city_name,
            'player_id' => $account->player_id,
        ]);

        if ($answer) {
            $this->link($account, $shop->shop_code, $answer['client']);
        }

        return $answer;
    }

    /** Receive the notifications of all the shops on this device only. */
    public function setPlayer(AppAccount $account, $player_id)
    {
        // The device may have been used by another account without a logout.
        AppAccount::where('player_id', $player_id)->where('id', '!=', $account->id)->get()
            ->each(function ($other) {
                $other->update(['player_id' => null]);
                $this->updateClients($other, ['player_id' => '']);
            });

        $account->update(['player_id' => $player_id]);
        $this->updateClients($account, ['player_id' => $player_id]);
    }

    /** Send the changed fields to the client record of every linked shop. */
    public function updateClients(AppAccount $account, array $data)
    {
        return $this->postToLinked($account, 'update-client', $data);
    }

    /** The tokens of the shops are shared by all the devices, so the logout is from everywhere. */
    public function logout(AppAccount $account)
    {
        $account->tokens()->delete();
        $account->update(['player_id' => null]);
        $this->postToLinked($account, 'logout-client');
    }

    /**
     * The orders of all the linked shops, newest first.
     * Every shop returns its newest rows up to the end of the page, then they are merged here.
     */
    public function orders(AppAccount $account, $page, $per_page)
    {
        $shops   = $this->linkedShops($account);
        $answers = $this->postToLinked($account, 'orders', ['limit' => $page * $per_page], $shops);
        $total   = array_sum(array_column(array_filter($answers), 'total'));

        $orders = collect($answers)->filter()->flatMap(function ($answer, $shop_code) use ($shops) {
            $shop = $shops[$shop_code];

            return array_map(function ($order) use ($shop) {
                return [
                    'shop_code' => $shop->shop_code,
                    'shop_name' => $shop->shop_name,
                    'link_api'  => AppShops::versionedLink($shop->link_api),
                ] + $order;
            }, $answer['orders']);
        })->sortByDesc('date')->forPage($page, $per_page)->values();

        return [
            'data'         => $orders,
            'current_page' => $page,
            'last_page'    => max(1, (int) ceil($total / $per_page)),
            'total'        => $total,
            // Shops that did not answer, so the app can say the list is not complete.
            'failed_shops' => $shops->whereIn('shop_code', array_keys($answers, null, true))->pluck('shop_name')->values(),
        ];
    }

    /** The regions of all the shops merged by name: the same region has a different id in each shop. */
    public function regions()
    {
        $key = 'app_regions_' . (request()->header('env-type') == 'test' ? 'test' : 'live');

        if ($regions = Cache::get($key)) {
            return $regions;
        }

        $answers = $this->api->postMany(AppShops::visible()->get(), 'regions', function () {
            return [];
        });

        $regions = [];
        foreach (array_filter($answers) as $answer) {
            foreach ($answer['regions'] as $region) {
                $name = trim($region['name']);
                $regions[$name] = array_merge($regions[$name] ?? [], array_map('trim', $region['cities']));
            }
        }

        ksort($regions);
        $regions = collect($regions)->map(function ($cities, $name) {
            return ['name' => (string) $name, 'cities' => collect($cities)->unique()->sort()->values()->all()];
        })->values()->all();

        if ($regions && !in_array(null, $answers, true)) {
            Cache::put($key, $regions, now()->addMinutes(10));
        }

        return $regions;
    }

    private function linkedShops(AppAccount $account)
    {
        return AppShops::visible()->whereIn('shop_code', $account->shops()->pluck('shop_code'))->get()->keyBy('shop_code');
    }

    private function postToLinked(AppAccount $account, $path, array $data = [], $shops = null)
    {
        $clients = $account->shops()->pluck('client_id', 'shop_code');

        return $this->api->postMany($shops ?? $this->linkedShops($account), $path, function ($shop) use ($clients, $data) {
            return ['client' => $clients[$shop->shop_code]] + $data;
        });
    }
}
