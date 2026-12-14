@extends('includes.master')

@section('content')
    <div class="row">
        <div class="col-md-12">
            <div class="card card-default">
                <div class="card-header">
                    <h3 class="card-title">إعدادات التواصل مع الإدارة</h3>
                </div>

                <div class="card-body">
                    @include('layouts.massage')

                    {!! Form::open([
                        'route' => 'settings.update',
                        'method' => 'put',
                        'class' => 'form-horizontal project-form'
                    ]) !!}

                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="contact_phone"><b>رقم التواصل مع الإدارة</b></label>
                                {!! Form::text('contact_phone', old('contact_phone', $contactPhone), [
                                    'id' => 'contact_phone',
                                    'class' => 'form-control input-lg',
                                    'placeholder' => 'مثال: 01000000000',
                                    'dir' => 'ltr',
                                    'inputmode' => 'tel'
                                ]) !!}
                                <small class="form-text text-muted">
                                    يظهر هذا الرقم في التطبيق للتاجر للتواصل مع الإدارة للاشتراك كتاجر أو إضافة فرع جديد.
                                    اتركه فارغاً لإخفائه.
                                </small>
                                @error('contact_phone')
                                <span class="text-danger">{{ $message }}</span>
                                @enderror
                            </div>
                        </div>
                    </div>

                    <div class="card-footer">
                        <button type="submit" class="btn btn-info">
                            <i class="fas fa-save"></i> حفظ
                        </button>
                    </div>

                    {!! Form::close() !!}
                </div>
            </div>
        </div>
    </div>
@stop
