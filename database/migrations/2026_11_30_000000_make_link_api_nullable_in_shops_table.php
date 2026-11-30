<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class MakeLinkApiNullableInShopsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        DB::statement('ALTER TABLE `shops` MODIFY `link_api` VARCHAR(255) NULL');
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        DB::statement("UPDATE `shops` SET `link_api` = '' WHERE `link_api` IS NULL");
        DB::statement('ALTER TABLE `shops` MODIFY `link_api` VARCHAR(100) NOT NULL');
    }
}
