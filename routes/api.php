<?php

use App\Http\Middleware\AuthenticateAppAccount;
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

    // Unified app account: one login for all the shops
    Route::group(['prefix' => 'account'], function () {
        Route::post('register', 'AccountController@register');
        Route::post('verify', 'AccountController@verify');
        Route::post('login', 'AccountController@login');
        Route::post('forgot-password', 'AccountController@forgotPassword');
        Route::post('reset-password', 'AccountController@resetPassword');
        Route::get('regions', 'AccountController@regions');

        Route::group(['middleware' => AuthenticateAppAccount::class], function () {
            Route::get('profile', 'AccountController@profile');
            Route::post('profile', 'AccountController@updateProfile');
            Route::post('player', 'AccountController@updatePlayer');
            Route::post('logout', 'AccountController@logout');
            Route::post('shops/{shop_code}/open', 'AccountController@openShop');
            Route::get('orders', 'AccountController@orders');
        });
    });

});
