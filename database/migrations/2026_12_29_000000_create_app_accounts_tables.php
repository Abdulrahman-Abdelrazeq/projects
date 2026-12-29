<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateAppAccountsTables extends Migration
{
    public function up()
    {
        // One account for the app user, whatever the number of shops.
        Schema::create('app_accounts', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 191);
            $table->string('tele', 20)->unique();
            $table->string('email', 191)->nullable();
            $table->string('password', 191);
            $table->string('region_name', 191)->nullable();
            $table->string('city_name', 191)->nullable();
            $table->string('player_id', 500)->nullable();
            // Null while some shops could not be searched for the client's old records.
            $table->timestamp('shops_linked_at')->nullable();
            $table->timestamps();
        });

        // The client record of the account inside each shop (the shops may be in different databases).
        Schema::create('app_account_shops', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('app_account_id');
            $table->string('shop_code', 50);
            $table->unsignedInteger('client_id');
            $table->timestamps();
            $table->unique(['app_account_id', 'shop_code']);
        });

        // Pending verification codes. A new account is created only after its code is confirmed.
        Schema::create('app_account_otps', function (Blueprint $table) {
            $table->increments('id');
            $table->string('token', 64)->unique();
            $table->string('purpose', 20);
            $table->string('tele', 20)->index();
            $table->text('payload')->nullable();
            $table->string('code', 191);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('app_account_otps');
        Schema::dropIfExists('app_account_shops');
        Schema::dropIfExists('app_accounts');
    }
}
