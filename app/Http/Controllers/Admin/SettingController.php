<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function edit()
    {
        $contactPhone = Setting::getValue(Setting::CONTACT_PHONE);

        return view('dashboard.settings.edit', compact('contactPhone'));
    }

    public function update(Request $request)
    {
        $this->validate($request, [
            'contact_phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9\s\-]{6,30}$/'],
        ], [
            'contact_phone.regex' => 'يرجي ادخال رقم تواصل صحيح (أرقام فقط ويمكن أن يبدأ بـ +)',
            'contact_phone.max' => 'رقم التواصل يجب ألا يزيد عن 30 حرف',
        ]);

        $phone = trim((string) $request->input('contact_phone'));

        Setting::setValue(Setting::CONTACT_PHONE, $phone === '' ? null : $phone);

        return redirect(route('settings.edit'))
            ->with('success', 'تم حفظ رقم التواصل بنجاح');
    }
}
