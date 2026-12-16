<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddConvertedFromShopAndSoftDeletesToShopsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('shops', function (Blueprint $table) {
            // 1 = the subscription was created by converting an existing regular shop
            $table->tinyInteger('converted_from_shop')->default(0)->after('subscription');
            $table->softDeletes();
        });

        // Backfill: subscriptions whose history shows they were converted from a regular shop
        $convertedIds = DB::table('subscription_histories')
            ->where('notes', 'تحويل المحل إلى اشتراك وتفعيل الاشتراك')
            ->pluck('shop_id')
            ->unique()
            ->all();

        if (!empty($convertedIds)) {
            DB::table('shops')
                ->where('subscription', 1)
                ->whereIn('id', $convertedIds)
                ->update(['converted_from_shop' => 1]);
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('shops', function (Blueprint $table) {
            $table->dropColumn('converted_from_shop');
            $table->dropSoftDeletes();
        });
    }
}
