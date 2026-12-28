<div class="row">
    <div class="col-md-6">
        <div class="form-group">
            <label for="title"><b>عنوان الإعلان <span class="text-danger">*</span></b></label>
            {!! Form::text('title', null, [
                'class' => 'form-control input-lg',
                'placeholder' => 'أدخل عنوان الإعلان',
                'required' => 'required'
            ]) !!}
            @error('title')
            <span class="text-danger">{{ $message }}</span>
            @enderror
        </div>
    </div>

    <div class="col-md-6">
        <div class="form-group">
            <label for="is_double"><b>مساحة الإعلان <span class="text-danger">*</span></b></label>
            {!! Form::select('is_double', [
                '0' => 'أحادي (يمين أو يسار)',
                '1' => 'مزدوج (بعرض الشاشة)'
            ], old('is_double', (int) $record->is_double), [
                'id' => 'is_double',
                'class' => 'form-control input-lg'
            ]) !!}
            <small class="form-text text-muted">المزدوج يأخذ مكان صورتين بعرض الشاشة في التطبيق</small>
            @error('is_double')
            <span class="text-danger">{{ $message }}</span>
            @enderror
        </div>
    </div>
</div>

@php($targetType = old('target_type', $record->target_type))
<div class="row">
    <div class="col-md-6">
        <div class="form-group">
            <label for="target_type"><b>عند الضغط على الإعلان <span class="text-danger">*</span></b></label>
            {!! Form::select('target_type', [
                'none' => 'بدون إجراء',
                'shop' => 'فتح صفحة محل (كود الدعم)',
                'link' => 'فتح رابط خارجي'
            ], $targetType, [
                'id' => 'target_type',
                'class' => 'form-control input-lg'
            ]) !!}
            @error('target_type')
            <span class="text-danger">{{ $message }}</span>
            @enderror
        </div>
    </div>

    <div class="col-md-6 ad-target" data-target="shop" style="{{ $targetType === 'shop' ? '' : 'display:none' }}">
        <div class="form-group">
            <label for="shop_code"><b>كود الدعم <span class="text-danger">*</span></b></label>
            {!! Form::text('shop_code', null, [
                'id' => 'shop_code',
                'class' => 'form-control input-lg',
                'placeholder' => 'كود الدعم الخاص بالمحل',
                'inputmode' => 'numeric'
            ]) !!}
            @error('shop_code')
            <span class="text-danger">{{ $message }}</span>
            @enderror
        </div>
    </div>

    <div class="col-md-6 ad-target" data-target="link" style="{{ $targetType === 'link' ? '' : 'display:none' }}">
        <div class="form-group">
            <label for="link"><b>الرابط الخارجي <span class="text-danger">*</span></b></label>
            {!! Form::text('link', null, [
                'id' => 'link',
                'class' => 'form-control input-lg',
                'placeholder' => 'https://example.com'
            ]) !!}
            @error('link')
            <span class="text-danger">{{ $message }}</span>
            @enderror
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-6">
        <div class="form-group">
            <label for="order"><b>ترتيب الظهور</b></label>
            {!! Form::number('order', $record->order ?? 0, [
                'class' => 'form-control input-lg',
                'placeholder' => '0',
                'min' => '0'
            ]) !!}
            <small class="form-text text-muted">ترتيب تصاعدي (الأصغر يظهر أولاً)</small>
            @error('order')
            <span class="text-danger">{{ $message }}</span>
            @enderror
        </div>
    </div>

    <div class="col-md-6">
        <div class="form-group">
            <label for="active"><b>حالة التفعيل <span class="text-danger">*</span></b></label>
            {!! Form::select('active', [
                '1' => 'مفعل',
                '0' => 'غير مفعل'
            ], null, [
                'class' => 'form-control input-lg'
            ]) !!}
            @error('active')
            <span class="text-danger">{{ $message }}</span>
            @enderror
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-12">
        <div class="form-group">
            <label for="image"><b>صورة الإعلان <span class="text-danger">{{ empty($record->id) ? '*' : '' }}</span></b></label>
            <input type="file" name="image" class="form-control" {{ empty($record->id) ? 'required' : '' }}>
            @if(!empty($record->image))
                <div class="mt-2">
                    <a href="{{ asset('storage/' . $record->image) }}" data-lightbox="image">
                        <img src="{{ asset('storage/' . $record->image) }}" alt="صورة الإعلان" class="img-thumbnail" style="height: 100px;">
                    </a>
                </div>
            @endif
            @error('image')
            <span class="text-danger">{{ $message }}</span>
            @enderror
        </div>
    </div>
</div>

@section('scripts')
    <script>
        $('#target_type').on('change', function () {
            var type = this.value;
            $('.ad-target').each(function () {
                $(this).toggle($(this).data('target') === type);
            });
        });
    </script>
@endsection
