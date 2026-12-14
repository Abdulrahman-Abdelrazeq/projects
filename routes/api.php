<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::group(['prefix' => 'v1', 'namespace' => 'Api'], function(){

    Route::get('/list-shops', 'ShopController@list');
    Route::get('/list-instructions', 'ShopController@instructions');
    Route::get('/list-ads', 'ShopController@ads');
    Route::get('/settings', 'ShopController@settings');
    Route::match(['get', 'post'], '/check-expired-subscriptions', 'ShopController@checkExpiredSubscriptions');

});
