<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shop;
use App\Models\SubscriptionHistory;
use App\Services\BadrSubscriptionService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class SubscriptionController extends Controller
{
    protected $model;
    protected $viewsDomain = 'dashboard.subscriptions.';

    public function __construct()
    {
        $this->model = new Shop();
    }

    private function view($view, $params = [])
    {
        return view($this->viewsDomain . $view, $params);
    }

    /**
     * Write an important subscription operation to storage/logs/subscriptions-YYYY-MM-DD.log
     */
    private function logAction($action, $shop = null, array $context = [], $level = 'info')
    {
        $user = auth()->user();

        Log::channel('subscriptions')->{$level}($action, array_merge([
            'shop_id' => $shop->id ?? null,
            'shop_code' => $shop->shop_code ?? null,
            'shop_name' => $shop->shop_name ?? null,
            'by_user_id' => $user->id ?? null,
            'by_user' => $user->name ?? null,
            'ip' => request()->ip(),
        ], $context));
    }

    /**
     * Log the result of a merchant panel sync (warning when it failed)
     */
    private function logSync($shop, $syncRes, array $context = [])
    {
        $ok = !empty($syncRes['status']);

        $this->logAction(
            $ok ? 'Merchant panel sync succeeded' : 'Merchant panel sync failed',
            $shop,
            array_merge($context, ['sync_message' => $syncRes['message'] ?? null]),
            $ok ? 'info' : 'warning'
        );
    }

    public function index(Request $request)
    {
        $query = $this->model->subscriptions();

        // Filter by shop name or phone or code
        if ($request->filled('name')) {
            $term = $request->name;
            $query->where(function ($q) use ($term) {
                $q->where('shop_name', 'LIKE', '%' . $term . '%')
                  ->orWhere('shop_code', 'LIKE', '%' . $term . '%')
                  ->orWhere('phone', 'LIKE', '%' . $term . '%');
            });
        }

        // Filter by start date
        if ($request->filled('start_date')) {
            $query->whereDate('start_date', '>=', $request->start_date);
        }

        // Filter by end date
        if ($request->filled('end_date')) {
            $query->whereDate('end_date', '<=', $request->end_date);
        }

        // Filter by status (active/inactive)
        if ($request->filled('active') && $request->active !== 'all') {
            $query->where('active', $request->active);
        }

        // Filter by shop type (جملة / تجزئة)
        if ($request->filled('shop_type') && $request->shop_type !== 'all') {
            $query->where('shop_type', $request->shop_type);
        }

        $records = $query->orderBy('sort_order', 'asc')
                         ->latest('id')
                         ->paginate($request->input('per_page', 15))
                         ->appends($request->all());

        return $this->view('index', compact('records'));
    }

    public function create()
    {
        $record = $this->model;
        $record->active = 1;
        $record->start_date = Carbon::today()->format('Y-m-d');
        $record->end_date = Carbon::today()->addMonth()->format('Y-m-d');
        $record->shop_type = 'تجزئة';
        $record->sort_order = 0;

        return $this->view('create', compact('record'));
    }

    public function store(Request $request)
    {
        $existingShop = Shop::where('shop_code', $request->shop_code)->first();

        $rules = [
            'shop_name' => 'required|string|max:100',
            'shop_code' => [
                'required',
                'numeric',
                Rule::unique('shops', 'shop_code')->where(function ($query) {
                    return $query->where('subscription', 1)->whereNull('deleted_at');
                }),
            ],
            'phone' => 'nullable|string|max:50',
            'address' => 'required|string|max:255',
            'link_api' => 'nullable|string|max:255',
            'admin_link_api' => 'required|string|max:255',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'shop_type' => 'required|string|in:جملة,تجزئة',
            'image' => ($existingShop && $existingShop->image)
                ? 'nullable|image|mimes:jpeg,png,jpg,gif,svg|max:2048'
                : 'required|image|mimes:jpeg,png,jpg,gif,svg|max:2048',
            'active' => 'required|in:0,1',
            'sort_order' => 'nullable|integer',
            'renew_message' => 'nullable|string|max:20000',
        ];

        $messages = [
            'shop_name.required' => 'يرجى إدخال اسم المحل',
            'shop_code.required' => 'يرجى إدخال كود الدعم الفني',
            'shop_code.unique' => 'كود الدعم موجود بالفعل',
            'address.required' => 'يرجى إدخال عنوان المحل',
            'admin_link_api.required' => 'يرجى إدخال رابط API الخاص بلوحة التحكم (لوحة التاجر)',
            'start_date.required' => 'يرجى تحديد تاريخ بداية الاشتراك',
            'end_date.required' => 'يرجى تحديد تاريخ نهاية الاشتراك',
            'end_date.after_or_equal' => 'تاريخ نهاية الاشتراك يجب أن يكون مساوياً أو بعد تاريخ البداية',
            'shop_type.required' => 'يرجى اختيار نوع النشاط (جملة أو تجزئة)',
            'image.required' => 'يرجى إرفاق صورة المحل',
            'image.image' => 'الملف المرفق يجب أن يكون صورة صالحة',
        ];

        $this->validate($request, $rules, $messages);

        $data = $request->except(['image', '_token']);

        // The rich text editor sends "<p><br></p>" when empty: store it as NULL
        // so the merchant panel falls back to its default payment message
        if (array_key_exists('renew_message', $data) && trim(html_entity_decode(strip_tags((string) $data['renew_message']), ENT_QUOTES, 'UTF-8'), " \t\n\r\0\x0B\xC2\xA0") === '') {
            $data['renew_message'] = null;
        }

        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->storeAs(
                'shops/' . date('Y-m'),
                $request->image->hashName(),
                'public'
            );
            $data['image'] = $imagePath;
        }

        $data['subscription'] = 1;
        $data['sort_order'] = $request->input('sort_order', 0) ?? 0;

        // Auto disable for app if end_date is in past or inactive
        $isLive = ($data['active'] == 1 && Carbon::parse($data['end_date'])->endOfDay()->isFuture()) ? 1 : 0;
        $data['is_live'] = $isLive;

        // Remember whether this subscription came from an existing regular shop:
        // on cancel it goes back to a regular shop, otherwise it is soft deleted
        $data['converted_from_shop'] = $existingShop ? 1 : 0;

        if ($existingShop) {
            $existingShop->update($data);
            $shop = $existingShop;
            $historyNotes = 'تحويل المحل إلى اشتراك وتفعيل الاشتراك';
            $successMessage = 'تم تحويل المحل إلى اشتراك بنجاح';
            $this->logAction('Regular shop converted to subscription', $shop, [
                'start_date' => $request->start_date,
                'end_date' => $request->end_date,
                'active' => $shop->active,
            ]);
        } else {
            $shop = Shop::create($data);
            $historyNotes = 'تسجيل اشتراك جديد للمحل';
            $successMessage = 'تم إضافة الاشتراك بنجاح';
            $this->logAction('New subscription created', $shop, [
                'start_date' => $request->start_date,
                'end_date' => $request->end_date,
                'active' => $shop->active,
            ]);
        }

        // Record in subscription history
        $shop->histories()->create([
            'start_date' => $shop->start_date,
            'end_date' => $shop->end_date,
            'shop_type' => $shop->shop_type,
            'status' => $shop->active == 1 ? 'مفعل' : 'غير مفعل',
            'notes' => $historyNotes,
        ]);

        // Sync with merchant control panel (badrshop)
        // If inactive, send null to set run_date = NULL in badr_shop
        $syncNotice = '';
        if (!empty($shop->admin_link_api)) {
            $syncEndDate = ($shop->active == 1) ? Carbon::parse($shop->end_date)->format('Y-m-d') : null;
            $syncRes = BadrSubscriptionService::syncSubscription(
                $shop->admin_link_api,
                $shop->shop_code,
                $syncEndDate,
                1,
                (string) $shop->renew_message
            );

            $this->logSync($shop, $syncRes, ['operation' => 'store', 'run_date' => $syncEndDate]);

            if (!empty($syncRes['status'])) {
                $syncNotice = ' (تمت مزامنة حالة الاشتراك مع لوحة التاجر)';
            } else {
                $syncNotice = ' (تنبيه: تعذر المزامنة مع لوحة التاجر: ' . ($syncRes['message'] ?? 'فشل الاتصال') . ')';
            }
        }

        session()->flash('success', $successMessage . $syncNotice);
        return redirect(route('subscriptions.index'));
    }

    public function edit($id)
    {
        $record = Shop::subscriptions()->findOrFail($id);
        return $this->view('edit', compact('record'));
    }

    public function update(Request $request, $id)
    {
        $record = Shop::subscriptions()->findOrFail($id);

        $rules = [
            'shop_name' => 'required|string|max:100',
            'shop_code' => [
                'required',
                'numeric',
                Rule::unique('shops', 'shop_code')->ignore($id)->where(function ($query) {
                    return $query->where('subscription', 1)->whereNull('deleted_at');
                }),
            ],
            'phone' => 'nullable|string|max:50',
            'address' => 'required|string|max:255',
            'link_api' => 'nullable|string|max:255',
            'admin_link_api' => 'required|string|max:255',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'shop_type' => 'required|string|in:جملة,تجزئة',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg|max:2048',
            'active' => 'required|in:0,1',
            'sort_order' => 'nullable|integer',
            'renew_message' => 'nullable|string|max:20000',
        ];

        $messages = [
            'shop_name.required' => 'يرجى إدخال اسم المحل',
            'shop_code.required' => 'يرجى إدخال كود الدعم الفني',
            'shop_code.unique' => 'كود الدعم موجود بالفعل',
            'address.required' => 'يرجى إدخال عنوان المحل',
            'admin_link_api.required' => 'يرجى إدخال رابط API الخاص بلوحة التحكم (لوحة التاجر)',
            'start_date.required' => 'يرجى تحديد تاريخ بداية الاشتراك',
            'end_date.required' => 'يرجى تحديد تاريخ نهاية الاشتراك',
            'end_date.after_or_equal' => 'تاريخ نهاية الاشتراك يجب أن يكون مساوياً أو بعد تاريخ البداية',
            'shop_type.required' => 'يرجى اختيار نوع النشاط (جملة أو تجزئة)',
        ];

        $this->validate($request, $rules, $messages);

        $data = $request->except(['image', '_token', '_method']);

        // The rich text editor sends "<p><br></p>" when empty: store it as NULL
        // so the merchant panel falls back to its default payment message
        if (array_key_exists('renew_message', $data) && trim(html_entity_decode(strip_tags((string) $data['renew_message']), ENT_QUOTES, 'UTF-8'), " \t\n\r\0\x0B\xC2\xA0") === '') {
            $data['renew_message'] = null;
        }

        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->storeAs(
                'shops/' . date('Y-m'),
                $request->image->hashName(),
                'public'
            );
            $data['image'] = $imagePath;
        }

        $data['subscription'] = 1;
        $data['sort_order'] = $request->input('sort_order', 0) ?? 0;

        // Auto disable for app if end_date is in past or inactive
        $isLive = ($data['active'] == 1 && Carbon::parse($data['end_date'])->endOfDay()->isFuture()) ? 1 : 0;
        $data['is_live'] = $isLive;

        $oldStartDate = $record->start_date ? Carbon::parse($record->start_date)->format('Y-m-d') : null;
        $oldEndDate = $record->end_date ? Carbon::parse($record->end_date)->format('Y-m-d') : null;
        $oldActive = $record->active;

        // If another regular shop exists with this shop_code, delete it to prevent duplicate shop_code
        $duplicateRegularShop = Shop::where('shop_code', $request->shop_code)
            ->where('id', '!=', $id)
            ->where(function ($q) {
                $q->where('subscription', 0)->orWhereNull('subscription');
            })->first();

        if ($duplicateRegularShop) {
            $duplicateRegularShop->delete();
            $this->logAction('Duplicate regular shop deleted (same shop_code as subscription)', $duplicateRegularShop, [
                'subscription_id' => $record->id,
            ], 'warning');
        }

        $record->update($data);

        $this->logAction('Subscription updated', $record, [
            'old' => ['start_date' => $oldStartDate, 'end_date' => $oldEndDate, 'active' => $oldActive],
            'new' => [
                'start_date' => $record->start_date ? Carbon::parse($record->start_date)->format('Y-m-d') : null,
                'end_date' => $record->end_date ? Carbon::parse($record->end_date)->format('Y-m-d') : null,
                'active' => $record->active,
            ],
        ]);

        // Record in subscription history if dates or status changed
        $newStartDate = $record->start_date ? Carbon::parse($record->start_date)->format('Y-m-d') : null;
        $newEndDate = $record->end_date ? Carbon::parse($record->end_date)->format('Y-m-d') : null;

        if ($oldStartDate !== $newStartDate || $oldEndDate !== $newEndDate || $oldActive != $record->active) {
            $record->histories()->create([
                'start_date' => $record->start_date,
                'end_date' => $record->end_date,
                'shop_type' => $record->shop_type,
                'status' => $record->active == 1 ? 'مفعل' : 'غير مفعل',
                'notes' => 'تحديث / تجديد الاشتراك',
            ]);
        }

        // Sync with merchant control panel (badrshop)
        // If inactive, send null to set run_date = NULL in badr_shop
        $syncNotice = '';
        if (!empty($record->admin_link_api)) {
            $syncEndDate = ($record->active == 1) ? Carbon::parse($record->end_date)->format('Y-m-d') : null;
            $syncRes = BadrSubscriptionService::syncSubscription(
                $record->admin_link_api,
                $record->shop_code,
                $syncEndDate,
                1,
                (string) $record->renew_message
            );

            $this->logSync($record, $syncRes, ['operation' => 'update', 'run_date' => $syncEndDate]);

            if (!empty($syncRes['status'])) {
                $syncNotice = ($record->active == 1)
                    ? ' (تم مزامنة تاريخ الانتهاء بنجاح مع لوحة التاجر)'
                    : ' (تم تعطيل الاشتراك وتصفير تاريخ التاجر إلى NULL بنجاح)';
            } else {
                $syncNotice = ' (تنبيه: تعذر المزامنة مع لوحة التاجر: ' . ($syncRes['message'] ?? 'فشل الاتصال') . ')';
            }
        }

        return redirect(route('subscriptions.index'))
            ->with('success', 'تم تحديث بيانات الاشتراك بنجاح' . $syncNotice);
    }

    public function destroy($id)
    {
        $record = Shop::subscriptions()->findOrFail($id);

        // When deleting, sync with merchant panel: run_date = NULL and online = 0
        // so the merchant panel opens without subscription restrictions
        $syncNotice = '';
        if (!empty($record->admin_link_api)) {
            $syncRes = BadrSubscriptionService::syncSubscription(
                $record->admin_link_api,
                $record->shop_code,
                null,
                0
            );

            $this->logSync($record, $syncRes, ['operation' => 'destroy', 'run_date' => null, 'online' => 0]);

            $syncNotice = !empty($syncRes['status'])
                ? ' (تم تصفير تاريخ الاشتراك وإيقاف الأونلاين في لوحة التاجر)'
                : ' (تنبيه: تعذر المزامنة مع لوحة التاجر: ' . ($syncRes['message'] ?? 'فشل الاتصال') . ')';
        }

        $convertedFromShop = $record->converted_from_shop == 1;

        $record->histories()->create([
            'start_date' => $record->start_date,
            'end_date' => $record->end_date,
            'shop_type' => $record->shop_type,
            'status' => 'محذوف',
            'notes' => $convertedFromShop
                ? 'حذف الاشتراك وإرجاع المحل إلى المحلات العادية'
                : 'حذف الاشتراك',
        ]);

        if ($convertedFromShop) {
            // The shop existed as a regular shop before it became a subscription:
            // convert it back (it moves to the regular shops list and keeps its data and history)
            $record->update([
                'subscription' => 0,
                'converted_from_shop' => 0,
                'start_date' => null,
                'end_date' => null,
                // Regular shops: shown in the app according to their active flag only
                'is_live' => $record->active == 1 ? 1 : 0,
            ]);

            $this->logAction('Subscription deleted - shop returned to regular shops', $record);

            $successMessage = 'تم حذف الاشتراك وإرجاع المحل إلى المحلات العادية بنجاح';
        } else {
            // Added directly as a subscription: soft delete it
            $record->delete();

            $this->logAction('Subscription soft deleted', $record);

            $successMessage = 'تم حذف الاشتراك بنجاح';
        }

        return redirect(route('subscriptions.index'))
            ->with('success', $successMessage . $syncNotice);
    }

    /**
     * Manual sync action for a specific subscription
     */
    public function syncNow($id)
    {
        $record = Shop::subscriptions()->findOrFail($id);

        if (empty($record->admin_link_api)) {
            return redirect()->back()->with('error', 'رابط API لوحة التحكم غير مسجل لهذا المحل.');
        }

        $syncEndDate = ($record->active == 1) ? Carbon::parse($record->end_date)->format('Y-m-d') : null;
        $res = BadrSubscriptionService::syncSubscription(
            $record->admin_link_api,
            $record->shop_code,
            $syncEndDate,
            1,
            (string) $record->renew_message
        );

        $this->logSync($record, $res, ['operation' => 'manual sync', 'run_date' => $syncEndDate]);

        if (!empty($res['status'])) {
            return redirect()->back()->with('success', 'تمت المزامنة بنجاح مع لوحة التاجر: ' . ($res['message'] ?? ''));
        }

        return redirect()->back()->with('error', 'فشلت المزامنة: ' . ($res['message'] ?? 'تعذر الاتصال'));
    }

    /**
     * View subscription history for a single shop
     */
    public function history($id)
    {
        $shop = Shop::subscriptions()->findOrFail($id);
        $records = $shop->histories()->latest('id')->paginate(15);

        return $this->view('history', compact('shop', 'records'));
    }

    /**
     * Manually add a subscription period to a shop's history log
     */
    public function storeHistory(Request $request, $id)
    {
        $shop = Shop::subscriptions()->findOrFail($id);

        $rules = [
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'shop_type' => 'nullable|string',
            'amount' => 'nullable|numeric|min:0',
            'status' => 'nullable|string',
            'notes' => 'nullable|string',
        ];

        $this->validate($request, $rules);

        $history = $shop->histories()->create([
            'start_date' => $request->start_date,
            'end_date' => $request->end_date,
            'shop_type' => $request->shop_type ?: $shop->shop_type,
            'amount' => $request->amount ?: 0,
            'status' => $request->status ?: 'مفعل',
            'notes' => $request->notes ?: 'إضافة يدوية إلى السجل',
        ]);

        $this->logAction('Subscription history entry added manually', $shop, [
            'history_id' => $history->id,
            'start_date' => $request->start_date,
            'end_date' => $request->end_date,
            'amount' => $history->amount,
            'update_shop_current' => $request->update_shop_current == 1,
        ]);

        // If requested to update current subscription dates on the shop
        if ($request->has('update_shop_current') && $request->update_shop_current == 1) {
            $shop->update([
                'start_date' => $request->start_date,
                'end_date' => $request->end_date,
                'is_live' => ($shop->active == 1 && Carbon::parse($request->end_date)->endOfDay()->isFuture()) ? 1 : 0
            ]);

            // Sync with badrshop
            if (!empty($shop->admin_link_api) && $shop->active == 1) {
                $syncEndDate = Carbon::parse($shop->end_date)->format('Y-m-d');
                $syncRes = BadrSubscriptionService::syncSubscription(
                    $shop->admin_link_api,
                    $shop->shop_code,
                    $syncEndDate,
                    1,
                    (string) $shop->renew_message
                );

                $this->logSync($shop, $syncRes, ['operation' => 'store history', 'run_date' => $syncEndDate]);
            }
        }

        return redirect()->back()->with('success', 'تم إضافة فترة الاشتراك إلى سجل المحل بنجاح');
    }

    /**
     * Delete a single subscription history log entry
     */
    public function destroyHistory($history_id)
    {
        $history = SubscriptionHistory::findOrFail($history_id);
        $shopId = $history->shop_id;
        $history->delete();

        $this->logAction('Subscription history entry deleted', Shop::withTrashed()->find($shopId), [
            'history_id' => $history->id,
            'start_date' => $history->start_date,
            'end_date' => $history->end_date,
            'amount' => $history->amount,
            'status' => $history->status,
        ]);

        return redirect()->back()->with('success', 'تم حذف سجل الاشتراك بنجاح');
    }

    /**
     * View all subscription history entries across all shops
     */
    public function allHistory(Request $request)
    {
        $query = SubscriptionHistory::with('shop');

        if ($request->filled('shop_id')) {
            $query->where('shop_id', $request->shop_id);
        }

        if ($request->filled('start_date')) {
            $query->whereDate('start_date', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('end_date', '<=', $request->end_date);
        }

        $records = $query->latest('id')->paginate($request->input('per_page', 20))->appends($request->all());
        $shops = Shop::subscriptions()->pluck('shop_name', 'id');

        return $this->view('all_history', compact('records', 'shops'));
    }
}
