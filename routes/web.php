<?php

use App\Http\Controllers\Backend\BackendController;
use App\Http\Controllers\Backend\BackupController;
use App\Http\Controllers\Backend\SettingController;
use App\Http\Controllers\Backend\UserController;
use App\Http\Controllers\LanguageController;
use App\Http\Controllers\ModuleController;
use App\Http\Controllers\PermissionController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\RolePermission;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\Backend\EmailLogController;
use App\Http\Controllers\Backend\CoreApiKeyController;
use App\Http\Controllers\MusicVideoSubmissionController;
use App\Providers\RouteServiceProvider;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Backend\MobileSettingController;
use Modules\Setting\Http\Controllers\Backend\SettingsController;
use Modules\Frontend\Http\Controllers\FrontendController;
use App\Http\Controllers\Auth\WebQrLoginController;
use App\Http\Controllers\CoreCheckoutBridgeController;
use App\Http\Controllers\MediaCompressorWebhookController;
use App\Http\Controllers\Auth\ConnectSsoController;
use App\Http\Controllers\VideoEmbedController;
use App\Http\Controllers\LiveTvEmbedController;
use Illuminate\Http\Request;
use App\Http\Controllers\TvActivationController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

// Auth Routes
require __DIR__ . '/auth.php';

// TV activation: a signed-in viewer enters the code shown on a TV app (Roku etc.).
Route::get('/activate', [TvActivationController::class, 'show'])
    ->middleware('throttle:30,1')->name('tv.activate');
Route::post('/activate', [TvActivationController::class, 'confirm'])
    ->middleware('throttle:10,1')->name('tv.activate.confirm');

Route::get('/auth/csrf-token', function (Request $request) {
    return response()->json(['csrf_token' => $request->session()->token()])
        ->header('Cache-Control', 'private, no-store');
})->name('auth.csrf-token');

Route::get('/auth/connect/start', [ConnectSsoController::class, 'start'])
    ->middleware('throttle:20,1')->name('connect-sso.start');
Route::get('/auth/connect/profile-editor', [ConnectSsoController::class, 'start'])
    ->middleware(['auth', 'throttle:20,1'])
    ->name('connect-sso.profile-editor');
Route::get('/auth/connect/callback', [ConnectSsoController::class, 'callback'])
    ->middleware('throttle:20,1')->name('connect-sso.callback');
Route::get('/auth/connect/test', function () {
    return response()->view('auth.connect-sso-test')->withHeaders([
        'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        'Cache-Control' => 'private, no-store',
    ]);
})->name('connect-sso.test');
// Connect's expired-authorization fallback uses this URL.
Route::get('/auth/login', function (Request $request) {
    $status = $request->query('connect_status');

    return redirect('/login'.(in_array($status, ['failed', 'cancelled'], true)
        ? '?'.http_build_query(['connect_status' => $status]) : ''));
})->name('connect-sso.login');

Route::view('/docs/api', 'docs.api')->name('docs.api');
Route::redirect('/docs/apis', '/docs/api');
Route::get('/core/payment-methods', [CoreCheckoutBridgeController::class, 'paymentMethods'])->name('core.payment-methods');
Route::get('/core/payment-history', [CoreCheckoutBridgeController::class, 'paymentHistory'])->name('core.payment-history');
Route::post('/core/checkouts', [CoreCheckoutBridgeController::class, 'checkout'])->name('core.checkouts');
Route::post('/webhooks/media', MediaCompressorWebhookController::class)->name('webhooks.media');

if (app()->environment('local')) {
    Route::view('/react-modernization', 'react-modernization')->name('react-modernization');
    Route::view('/react-home', 'react-modernization')->name('react-home');
    Route::view('/react-ondemand/{username?}', 'react-modernization')->name('react-ondemand');
    Route::view('/react-videos/{category?}', 'react-modernization')->name('react-videos');
    Route::view('/spa/{path?}', 'react-modernization')->where('path', '.*')->name('react-spa');
}

Route::view('/payment-history', 'react-modernization')->name('payment-history');
Route::view('/orders', 'react-modernization')->name('orders');
Route::view('/music', 'react-modernization')->name('music');
Route::get('/video-embed/{slug}', [VideoEmbedController::class, 'show'])->name('video-embed');
Route::get('/live-embed/{slug}', [LiveTvEmbedController::class, 'show'])->name('live-embed');
Route::get('/upload-your-videoes', fn () => redirect()->route('upload-your-videoes', ['channel' => 'ezway-music']))->name('upload-your-videoes.default');
Route::view('/upload-your-videoes/{channel}', 'react-modernization')->name('upload-your-videoes');
Route::get('/stream-your-music/{channel?}', fn ($channel = 'ezway-music') => redirect()->route('upload-your-videoes', ['channel' => $channel]))->name('stream-your-music');
Route::post('/music/video-submissions/verify', [MusicVideoSubmissionController::class, 'verifyPayment'])->name('music.video-submissions.verify');
Route::post('/music/video-submissions', [MusicVideoSubmissionController::class, 'store'])->name('music.video-submissions.store');

Route::get('/ezwa-music', fn () => redirect()->route('music', [], 301));


Route::group(['middleware' => ['checkInstallation']], function () {

Route::view('/', 'react-modernization')->name('user.login');
Route::get('/web-qr-status/{id}', [WebQrLoginController::class, 'checkStatus'])->name('web-qr-status');


Route::group(['prefix' => 'app', ['middleware' => ['auth','admin']]], function () {
    Route::redirect('/', '/app/dashboard')->name('backend.app');

    // Language Switch
    Route::get('language/{language}', [LanguageController::class, 'switch'])->name('language.switch');
    Route::post('set-user-setting', [BackendController::class, 'setUserSetting'])->name('backend.setUserSetting');
    Route::post('check-in-trash', [SearchController::class, 'check_in_trash'])->name('check-in-trash');
    Route::group(['as' => 'backend.', 'middleware' => ['auth','admin']], function () {
        Route::post('update-player-id', [UserController::class, 'update_player_id'])->name('update-player-id');
        Route::get('get_search_data', [SearchController::class, 'get_search_data'])->name('get_search_data');

        // Sync Role & Permission
        Route::get('/permission-role', [RolePermission::class, 'index'])->name('permission-role.list')->middleware('password.confirm');
        Route::post('/permission-role/store/{role_id}', [RolePermission::class, 'store'])->name('permission-role.store');
        Route::get('/permission-role/reset/{role_id}', [RolePermission::class, 'reset_permission'])->name('permission-role.reset');
        Route::post('/permission-role/user-access/{user}', [RolePermission::class, 'updateUserAccess'])->name('permission-role.user-access.update');
        // Role & Permissions Crud
        Route::resource('permission', PermissionController::class);
        Route::resource('role', RoleController::class);

        Route::group(['prefix' => 'module', 'as' => 'module.'], function () {
            Route::get('index_data', [ModuleController::class, 'index_data'])->name('index_data');
            Route::post('update-status/{id}', [ModuleController::class, 'update_status'])->name('update_status');
        });

        Route::resource('module', ModuleController::class);

        /*
          *
          *  Settings Routes
          *
          * ---------------------------------------------------------------------
          */
        Route::group(['middleware' => ['admin']], function () {
            Route::get('settings/{vue_capture?}', [SettingController::class, 'index'])->name('settings')->where('vue_capture', '^(?!storage).*$');
            Route::get('settings-data', [SettingController::class, 'index_data']);
            Route::post('settings', [SettingController::class, 'store'])->name('settings.store');
           // Route::post('setting-update', [SettingController::class, 'update'])->name('setting.update');
            Route::get('clear-cache', [SettingController::class, 'clear_cache'])->name('clear-cache');
            Route::post('verify-email', [SettingController::class, 'verify_email'])->name('verify-email');
            Route::post('settings/enable-maintenance', [SettingController::class, 'enableMaintenance'])->name('settings.enable_maintenance');
            Route::post('settings/disable-maintenance', [SettingController::class, 'disableMaintenance'])->name('settings.disable_maintenance');
        });

        /*
        *
        *  Notification Routes
        *
        * ---------------------------------------------------------------------
        */

        /*
        *
        *  Backup Routes
        *
        * ---------------------------------------------------------------------
        */
        Route::group(['prefix' => 'backups', 'as' => 'backups.'], function () {
            Route::get('/', [BackupController::class, 'index'])->name('index');
            Route::get('/create', [BackupController::class, 'create'])->name('create');
            Route::get('/download/{file_name}', [BackupController::class, 'download'])->name('download');
            Route::get('/delete/{file_name}', [BackupController::class, 'delete'])->name('delete');
        });

    });

    /*
    *
    * Backend Routes
    * These routes need view-backend permission
    * --------------------------------------------------------------------
    */
    Route::group(['as' => 'backend.', 'middleware' => ['auth','admin']], function () {

        Route::get('/dashboard', [BackendController::class, 'index'])->name('home');
        Route::get('/daterange', [BackendController::class, 'daterange'])->name('daterange');
        Route::get('google-auth', [BackendController::class, 'googleAuth'])->name('google-auth');
        Route::get('/get_revnue_chart_data/{type}', [BackendController::class, 'getRevenuechartData']);
        Route::get('/get_subscriber_chart_data/{type}', [BackendController::class, 'getSubscriberChartData']);
        Route::get('/get_genre_chart_data', [BackendController::class, 'getGenreChartData']);
        Route::get('/get_mostwatch_chart_data/{type}', [BackendController::class, 'getMostwatchChartData']);
        Route::get('/get_toprated_chart_data', [BackendController::class, 'getTopRatedChartData']);

        Route::group(['prefix' => ''], function () {

            /*
            *
            *  Users Routes
            *
            * ---------------------------------------------------------------------
            */
            Route::group(['prefix' => 'users', 'as' => 'users.'], function () {
                Route::get('user-list', [UserController::class, 'user_list'])->name('user_list');
                Route::get('emailConfirmationResend/{id}', [UserController::class, 'emailConfirmationResend'])->name('emailConfirmationResend');
                Route::post('create-customer', [UserController::class, 'create_customer'])->name('create_customer');
                Route::post('information', [UserController::class, 'update'])->name('information');
                Route::post('change-password', [UserController::class, 'change_password'])->name('change_password');
                Route::post('import', [UserController::class, 'import'])->name('import');
                Route::get('download-sample', [UserController::class, 'downloadSample'])->name('download_sample');

            });
        });
        // General settings route (used by sidebar menu)
        Route::get('setting/general-setting', [App\Http\Controllers\Backend\SettingController::class, 'index'])->name('settings.general');
        
        Route::get('my-profile/{vue_capture?}', [UserController::class, 'myProfile'])->name('my-profile')->where('vue_capture', '^(?!storage).*$');
        Route::get('my-info', [UserController::class, 'authData'])->name('authData');
        Route::post('my-profile/change-password', [UserController::class, 'change_password'])->name('change_password');
        Route::get('app-configuration', [App\Http\Controllers\Backend\API\SettingController::class, 'appConfiguraton']);
        Route::get('data-configuration', [App\Http\Controllers\Backend\API\SettingController::class, 'Configuraton']);


        Route::resource("mobile-setting", MobileSettingController::class);
        Route::get('core-api-keys', [CoreApiKeyController::class, 'index'])->name('core-api-keys.index');
        Route::post('core-api-keys', [CoreApiKeyController::class, 'store'])->name('core-api-keys.store');
        Route::post('core-api-keys/{coreApiKey}/revoke', [CoreApiKeyController::class, 'revoke'])->name('core-api-keys.revoke');
        Route::get('email-logs', [EmailLogController::class, 'index'])->name('email-logs.index');
        Route::get('email-logs/{id}', [EmailLogController::class, 'show'])->name('email-logs.show');
        Route::get('users-submission', [MusicVideoSubmissionController::class, 'adminIndex'])->name('users_submission.index');
        Route::get('users-submission/trash', [MusicVideoSubmissionController::class, 'trash'])->name('users_submission.trash');
        Route::get('users-submission/{id}', [MusicVideoSubmissionController::class, 'adminShow'])->name('users_submission.show');
        Route::post('users-submission/{id}', [MusicVideoSubmissionController::class, 'adminUpdate'])->name('users_submission.update');
        Route::post('users-submission/{id}/status', [MusicVideoSubmissionController::class, 'adminSetStatus'])->name('users_submission.status');
        Route::get('users-submission/{id}/download', [MusicVideoSubmissionController::class, 'download'])->name('users_submission.download');
        Route::delete('users-submission/{id}', [MusicVideoSubmissionController::class, 'destroy'])->name('users_submission.destroy');
        Route::post('users-submission/{id}/restore', [MusicVideoSubmissionController::class, 'restore'])->name('users_submission.restore');
        Route::delete('users-submission/{id}/force-delete', [MusicVideoSubmissionController::class, 'forceDestroy'])->name('users_submission.force_destroy');
        Route::get('music-video-submissions', fn () => redirect()->route('backend.users_submission.index'))->name('music_video_submissions.index');
        Route::get('music-video-submissions/{id}', fn ($id) => redirect()->route('backend.users_submission.show', $id))->name('music_video_submissions.show');
        Route::post('music-video-submissions/{id}', [MusicVideoSubmissionController::class, 'adminUpdate'])->name('music_video_submissions.update');
        Route::get('music-video-submissions/{id}/download', [MusicVideoSubmissionController::class, 'download'])->name('music_video_submissions.download');
        Route::group(['prefix' => 'mobile-setting', 'as' => 'mobile-setting.'], function () {
            Route::get('get-dropdown-value/{id}', [MobileSettingController::class, 'getDropdownValue'])->name('get-dropdown-value');

            Route::post('/mobile-setting/store', [MobileSettingController::class, 'store'])->name('storedata');
            Route::post('/mobile-setting/addnewrequest', [MobileSettingController::class, 'addNewRequest'])->name('addNewRequest');
            Route::post('/mobile-setting/addnewrequestsection', [MobileSettingController::class, 'addNewRequestSection'])->name('addNewRequestSection');
            Route::post('update-position', [MobileSettingController::class, 'updatePosition'])->name('update-position');
            Route::get('get-type-value/{slug}', [MobileSettingController::class, 'getTypeValue'])->name('get-type-value');
        });

    });

    Route::post('/auth/google', [SettingController::class, 'googleId']);
    Route::get('callback', [SettingController::class, 'handleGoogleCallback']);
    Route::post('/store-access-token', [SettingController::class, 'storeToken']);
    Route::get('google-key', [SettingController::class, 'googleKey']);
    Route::get('currencies_data', [SettingsController::class, 'getCurrencyData'])->name('backend.currencies.getCurrencyData');


    Route::group(['as' => 'backend.', 'middleware' => ['auth', 'admin']], function () {
        Route::post('/clear-cache-config', function () {
            \Artisan::call('config:clear');
            \Artisan::call('cache:clear');
            return response()->json(['message' => 'Cache and Config cleared']);
        })->name('config_clear');
    });

});

});
