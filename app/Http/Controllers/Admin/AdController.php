<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Ad;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdController extends Controller
{
    protected $model;
    protected $viewsDomain = 'dashboard.ads.';

    public function __construct(Ad $model)
    {
        $this->model = $model;
    }

    private function view($view, $params = [])
    {
        return view($this->viewsDomain . $view, $params);
    }

    private function targetRules()
    {
        return [
            'target_type' => 'required|in:none,shop,link',
            'shop_code' => [
                'exclude_unless:target_type,shop',
                'required',
                Rule::exists('shops', 'shop_code')->whereNull('deleted_at'),
            ],
            'link' => 'exclude_unless:target_type,link|required|url|max:3072',
        ];
    }

    private function targetMessages()
    {
        return [
            'shop_code.required' => 'يرجى إدخال كود الدعم',
            'shop_code.exists' => 'كود الدعم غير موجود',
            'link.required' => 'يرجى إدخال الرابط الخارجي',
            'link.url' => 'صيغة رابط الإعلان غير صالحة',
        ];
    }

    /** An ad opens either a shop or an external link, so keep only the chosen one. */
    private function withTarget(Request $request, array $data)
    {
        $data['shop_code'] = $request->target_type === 'shop' ? $request->shop_code : null;
        $data['link'] = $request->target_type === 'link' ? $request->link : null;

        return $data;
    }

    public function index(Request $request)
    {
        $records = $this->model->where(function ($query) use ($request) {
            if ($request->title) {
                $query->where('title', 'LIKE', '%' . $request->title . '%');
            }
            if ($request->filled('active') && $request->active !== 'all') {
                $query->where('active', $request->active);
            }
        })->orderBy('order', 'asc')->latest('id')->paginate($request->input('per_page', 15));

        return $this->view('index', compact('records'));
    }

    public function create()
    {
        $record = $this->model;
        $record->active = 1;
        $record->order = 0;
        return $this->view('create', compact('record'));
    }

    public function store(Request $request)
    {
        $rules = [
            'title' => 'required|string|max:255',
            'image' => 'required|image|mimes:jpeg,png,jpg,gif,svg,webp|max:3072',
            'order' => 'nullable|numeric',
            'active' => 'required|in:0,1',
            'is_double' => 'required|in:0,1',
        ] + $this->targetRules();

        $messages = [
            'title.required' => 'يرجى إدخال عنوان الإعلان',
            'image.required' => 'يرجى إرفاق صورة الإعلان',
            'image.image' => 'الملف المرفق يجب أن يكون صورة صالحة',
        ] + $this->targetMessages();

        $this->validate($request, $rules, $messages);

        $data = $this->withTarget($request, $request->except('image'));
        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->storeAs(
                'ads/' . date('Y-m'),
                $request->image->hashName(),
                'public'
            );
            $data['image'] = $imagePath;
        }

        $data['order'] = $request->input('order', 0) ?? 0;
        $this->model->create($data);

        session()->flash('success', 'تم إضافة الإعلان بنجاح');
        return redirect(route('ads.index'));
    }

    public function edit($id)
    {
        $record = $this->model->findOrFail($id);
        return $this->view('edit', compact('record'));
    }

    public function update(Request $request, $id)
    {
        $record = $this->model->findOrFail($id);

        $rules = [
            'title' => 'required|string|max:255',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg,webp|max:3072',
            'order' => 'nullable|numeric',
            'active' => 'required|in:0,1',
            'is_double' => 'required|in:0,1',
        ] + $this->targetRules();

        $messages = [
            'title.required' => 'يرجى إدخال عنوان الإعلان',
            'image.image' => 'الملف المرفق يجب أن يكون صورة صالحة',
        ] + $this->targetMessages();

        $this->validate($request, $rules, $messages);

        $data = $this->withTarget($request, $request->except('image'));
        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->storeAs(
                'ads/' . date('Y-m'),
                $request->image->hashName(),
                'public'
            );
            $data['image'] = $imagePath;
        }

        $data['order'] = $request->input('order', 0) ?? 0;
        $record->update($data);

        return redirect(route('ads.index'))->with('success', 'تم تحديث الإعلان بنجاح');
    }

    public function destroy($id)
    {
        $record = $this->model->findOrFail($id);
        $record->delete();

        return redirect(route('ads.index'))->with('success', 'تم حذف الإعلان بنجاح');
    }
}

