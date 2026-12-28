<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Ad extends Model
{
    protected $table = 'ads';

    protected $fillable = [
        'title',
        'image',
        'order',
        'active',
        'link',
        'shop_code',
        'is_double',
    ];

    protected $casts = [
        'is_double' => 'boolean',
    ];

    protected $appends = ['image_url'];

    public function getImageUrlAttribute()
    {
        if ($this->image && file_exists(public_path('storage/' . $this->image))) {
            return asset('storage/' . $this->image);
        }
        return asset('assets/admin-lte/dist/img/splash.png');
    }

    /** The shop opened in the app when the ad targets a support code. */
    public function shop()
    {
        return $this->belongsTo(Shop::class, 'shop_code', 'shop_code');
    }

    /** What tapping the ad does: 'shop', 'link' or 'none'. */
    public function getTargetTypeAttribute()
    {
        if (!empty($this->shop_code)) {
            return 'shop';
        }

        return empty($this->link) ? 'none' : 'link';
    }

    public function scopeActive($query)
    {
        return $query->where('active', 1);
    }
}

