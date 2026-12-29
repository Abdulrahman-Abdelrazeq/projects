<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ListShopResource;
use App\Models\AppAccount;
use App\Models\AppAccountOtp;
use App\Services\AppAccountService;
use App\Services\AppShops;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

/** The unified account of the mobile app: one login for all the shops. */
class AccountController extends Controller
{
    private $accounts;

    public function __construct(AppAccountService $accounts)
    {
        $this->accounts = $accounts;
    }

    /** A client who already has records in the shops registers too: they are linked after the code is confirmed. */
    public function register(Request $request)
    {
        $tele = $this->mergeTele($request);

        if ($error = $this->invalid($request, [
            'name'     => 'required|string|max:191',
            'tele'     => 'required|digits_between:8,15',
            'email'    => 'nullable|email|max:191',
            'password' => 'required|string|min:6|max:72|confirmed',
        ])) {
            return $error;
        }

        if (AppAccount::where('tele', $tele)->exists()) {
            return $this->fail('رقم الموبايل مسجل بالفعل، برجاء تسجيل الدخول', ['registered' => true]);
        }

        $regions = $this->accounts->regions();
        if ($error = $this->invalidRegion($request, $regions, (bool) $regions)) {
            return $error;
        }

        return $this->sendCode($request, 'register', $tele, [
            'name'        => $request->name,
            'email'       => $request->email,
            'password'    => Hash::make($request->password),
            'region_name' => $request->region,
            'city_name'   => $request->city,
        ]);
    }

    public function verify(Request $request)
    {
        if (!$otp = $this->confirmed($request, 'register')) {
            return $this->fail('كود التفعيل غير صحيح أو انتهت صلاحيته');
        }

        $account = AppAccount::firstOrCreate(['tele' => $otp->tele], $otp->payload);
        if (!$account->wasRecentlyCreated) {
            return $this->fail('رقم الموبايل مسجل بالفعل، برجاء تسجيل الدخول', ['registered' => true]);
        }

        return $this->loggedIn($request, $account, 'تم إنشاء الحساب بنجاح');
    }

    public function login(Request $request)
    {
        $tele = $this->mergeTele($request);

        if ($error = $this->invalid($request, ['tele' => 'required', 'password' => 'required|string'])) {
            return $error;
        }

        $key = 'account-login|' . $tele . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return $this->fail('محاولات كثيرة، برجاء المحاولة بعد دقيقة');
        }

        $account = AppAccount::where('tele', $tele)->first();
        if (!$account) {
            RateLimiter::hit($key);

            return $this->fail('رقم الموبايل غير مسجل، برجاء إنشاء حساب', ['need_register' => true]);
        }

        if (!Hash::check($request->password, $account->password)) {
            RateLimiter::hit($key);

            return $this->fail('كلمة المرور غير صحيحة');
        }

        RateLimiter::clear($key);

        return $this->loggedIn($request, $account, 'تم تسجيل الدخول بنجاح');
    }

    public function forgotPassword(Request $request)
    {
        $tele = $this->mergeTele($request);

        if ($error = $this->invalid($request, ['tele' => 'required'])) {
            return $error;
        }

        if (!AppAccount::where('tele', $tele)->exists()) {
            return $this->fail('رقم الموبايل غير مسجل، برجاء إنشاء حساب', ['need_register' => true]);
        }

        return $this->sendCode($request, 'reset', $tele);
    }

    public function resetPassword(Request $request)
    {
        if ($error = $this->invalid($request, ['password' => 'required|string|min:6|max:72|confirmed'])) {
            return $error;
        }

        $otp     = $this->confirmed($request, 'reset');
        $account = $otp ? AppAccount::where('tele', $otp->tele)->first() : null;
        if (!$account) {
            return $this->fail('كود التفعيل غير صحيح أو انتهت صلاحيته');
        }

        // Whoever was logged in with the old password is logged out.
        $this->accounts->logout($account);
        $account->update(['password' => Hash::make($request->password)]);

        return $this->loggedIn($request, $account, 'تم تغيير كلمة المرور بنجاح');
    }

    public function regions()
    {
        return response()->json(['status' => true, 'data' => $this->accounts->regions()]);
    }

    public function profile(Request $request)
    {
        return response()->json(['status' => true, 'data' => $this->format($request->user())]);
    }

    public function updateProfile(Request $request)
    {
        $account = $request->user();

        if ($error = $this->invalid($request, [
            'name'  => 'sometimes|required|string|max:191',
            'email' => 'nullable|email|max:191',
        ])) {
            return $error;
        }

        $data = $request->only('name', 'email');

        if ($request->has('region') || $request->has('city')) {
            if ($error = $this->invalidRegion($request, $this->accounts->regions(), true)) {
                return $error;
            }
            $data += ['region_name' => $request->region, 'city_name' => $request->city];
        }

        $account->update($data);

        if (isset($data['region_name'])) {
            $this->accounts->updateClients($account, ['region' => $account->region_name, 'city' => $account->city_name]);
        }

        return response()->json(['status' => true, 'msg' => 'تم الحفظ', 'data' => $this->format($account)]);
    }

    public function updatePlayer(Request $request)
    {
        if ($error = $this->invalid($request, ['player_id' => 'required|string|max:500'])) {
            return $error;
        }

        $this->accounts->setPlayer($request->user(), $request->player_id);

        return response()->json(['status' => true, 'msg' => 'تم الحفظ']);
    }

    public function logout(Request $request)
    {
        $this->accounts->logout($request->user());

        return response()->json(['status' => true, 'msg' => 'تم تسجيل الخروج']);
    }

    /** Open a shop without another login: returns the api_token used with the API of that shop. */
    public function openShop(Request $request, $shop_code)
    {
        $shop = AppShops::visible()->where('shop_code', $shop_code)->first();
        if (!$shop) {
            return $this->fail('المحل غير موجود');
        }

        $answer = $this->accounts->openShop($request->user(), $shop);
        if (!$answer) {
            return $this->fail('تعذر فتح المحل، برجاء المحاولة مرة أخرى');
        }

        $shop->link_api = AppShops::versionedLink($shop->link_api);

        return response()->json([
            'status' => true,
            'data'   => [
                'api_token' => $answer['api_token'],
                'client_id' => $answer['client'],
                'city_id'   => $answer['city_id'],
                'shop'      => new ListShopResource($shop),
            ],
        ]);
    }

    public function orders(Request $request)
    {
        $page     = min(max((int) $request->input('page', 1), 1), 50);
        $per_page = min(max((int) $request->input('per_page', 10), 1), 20);

        return response()->json(['status' => true, 'data' => $this->accounts->orders($request->user(), $page, $per_page)]);
    }

    private function mergeTele(Request $request)
    {
        $tele = AppAccount::normalizeTele($request->input('tele'));
        $request->merge(['tele' => $tele]);

        return $tele;
    }

    private function sendCode(Request $request, $purpose, $tele, array $payload = [])
    {
        foreach (["otp-minute|$tele" => [1, 60], "otp-hour|$tele" => [5, 3600], 'otp-ip|' . $request->ip() => [30, 3600]] as $key => [$max, $seconds]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return $this->fail('تم إرسال كود من قبل، برجاء الانتظار قبل طلب كود جديد', ['wait' => RateLimiter::availableIn($key)]);
            }
        }

        $token = $this->accounts->sendOtp($purpose, $tele, $payload);
        if (!$token) {
            return $this->fail('تعذر إرسال كود التفعيل، برجاء المحاولة مرة أخرى');
        }

        RateLimiter::hit("otp-minute|$tele", 60);
        RateLimiter::hit("otp-hour|$tele", 3600);
        RateLimiter::hit('otp-ip|' . $request->ip(), 3600);

        return response()->json([
            'status'             => true,
            'msg'                => 'تم إرسال كود التفعيل',
            'verification_token' => $token,
        ]);
    }

    /** @return AppAccountOtp|null */
    private function confirmed(Request $request, $purpose)
    {
        if (!is_string($request->verification_token) || !is_scalar($request->code)) {
            return null;
        }

        $otp = $this->accounts->confirmOtp($request->verification_token, $request->code);

        return $otp && $otp->purpose === $purpose ? $otp : null;
    }

    private function loggedIn(Request $request, AppAccount $account, $msg)
    {
        $player_id = is_string($request->player_id) ? substr($request->player_id, 0, 500) : null;
        $token     = $this->accounts->loggedIn($account, $player_id);

        return response()->json(['status' => true, 'msg' => $msg, 'token' => $token, 'data' => $this->format($account)]);
    }

    private function format(AppAccount $account)
    {
        return [
            'name'       => $account->name,
            'tele'       => $account->tele,
            'email'      => $account->email,
            'region'     => $account->region_name,
            'city'       => $account->city_name,
            'shop_codes' => $account->shops()->pluck('shop_code'),
        ];
    }

    private function invalidRegion(Request $request, array $regions, $required)
    {
        if (!$required && !$request->region) {
            return null;
        }

        $region = collect($regions)->firstWhere('name', $request->region);
        if (!$region) {
            return $this->fail('برجاء اختيار المنطقة', ['errors' => ['region' => ['برجاء اختيار المنطقة']]]);
        }

        if ($request->city ? !in_array($request->city, $region['cities'], true) : $region['cities']) {
            return $this->fail('برجاء اختيار المدينة', ['errors' => ['city' => ['برجاء اختيار المدينة']]]);
        }

        return null;
    }

    private function invalid(Request $request, array $rules)
    {
        $validator = Validator::make($request->all(), $rules, [
            'required'       => 'برجاء إدخال :attribute',
            'email'          => ':attribute غير صحيح',
            'digits_between' => ':attribute غير صحيح',
            'string'         => ':attribute غير صحيح',
            'min'            => ':attribute أقل من :min أحرف',
            'max'            => ':attribute أطول من المسموح',
            'confirmed'      => 'كلمة المرور غير متطابقة',
        ], [
            'name'      => 'الاسم',
            'tele'      => 'رقم الموبايل',
            'email'     => 'البريد الإلكتروني',
            'password'  => 'كلمة المرور',
            'player_id' => 'player_id',
        ]);

        return $validator->fails()
            ? $this->fail($validator->errors()->first(), ['errors' => $validator->errors()])
            : null;
    }

    private function fail($msg, array $more = [])
    {
        return response()->json(['status' => false, 'msg' => $msg] + $more);
    }
}
