<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Laravel\Sanctum\HasApiTokens;

class AppAccount extends Model
{
    use HasApiTokens;

    protected $guarded = ['id'];
    protected $hidden = ['password', 'player_id'];
    protected $dates = ['shops_linked_at'];

    public function shops()
    {
        return $this->hasMany(AppAccountShop::class);
    }

    /**
     * One form for the same mobile: Arabic digits, spaces, +20 / 0020 / 20 are all "01xxxxxxxxx".
     */
    public static function normalizeTele($tele)
    {
        $tele = strtr((string) $tele, array_combine(
            ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'],
            range(0, 9)
        ));
        $tele = preg_replace('/^00/', '', preg_replace('/\D/', '', $tele));

        return preg_match('/^20(1\d{9})$/', $tele, $match) ? '0' . $match[1] : $tele;
    }
}
