<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddTargetAndSizeToAdsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('ads', function (Blueprint $table) {
            // Support code of the shop opened in the app when the ad is tapped
            $table->string('shop_code', 50)->nullable()->after('link');
            // 1 = the ad takes the space of two images (full width)
            $table->tinyInteger('is_double')->default(0)->after('shop_code');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('ads', function (Blueprint $table) {
            $table->dropColumn(['shop_code', 'is_double']);
        });
    }
}
