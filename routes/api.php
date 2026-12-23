<?php

use App\Http\Controllers\Api\Private\CoreOnDemandPublishingController;
use App\Http\Controllers\Api\Private\CoreOnDemandRatingController;
use App\Http\Controllers\Api\Private\CoreTvAccessController;
use App\Http\Controllers\Auth\API\AuthController;
use App\Http\Controllers\Auth\WebQrLoginController;
use App\Http\Controllers\Backend\API\DashboardController;
use App\Http\Controllers\Backend\API\InvoiceController;
use App\Http\Controllers\Backend\API\NotificationsController;
use App\Http\Controllers\Backend\API\SettingController as APISettingController;
use App\Http\Controllers\Backend\SettingController;
use App\Http\Controllers\TvAuthController;
use App\Http\Controllers\TvContentFeedController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Modules\CastCrew\Http\Controllers\API\CastCrewController;
use Modules\Entertainment\Http\Controllers\API\EntertainmentsController;
use Modules\Frontend\Http\Controllers\API\DistributionController;
use Modules\Frontend\Http\Controllers\API\FooterController;
use Modules\Frontend\Http\Controllers\API\NavigationMenuController;
use Modules\Frontend\Http\Controllers\Auth\OTPController;
use Modules\Frontend\Http\Controllers\PaymentController;
use Modules\Frontend\Http\Controllers\PerviewPaymentController;
use Modules\Frontend\Http\Controllers\QueryOptimizeController;
use Modules\LiveTV\Http\Controllers\API\LiveTVsController;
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
use Modules\User\Http\Controllers\API\UserController;
use Modules\Video\Http\Controllers\API\VideosController;

Route::get('user-detail', [AuthController::class, 'userDetails']);

Route::get('video-embed-details/{slug}', function (Request $request, VideosController $videos, string $slug) {
    $request->merge(['slug' => $slug]);

    return $videos->videoDetails($request);
})->middleware('signed')->name('video-embed-details');

Route::prefix('private/core')->middleware([\App\Http\Middleware\VerifyCorePrivateApi::class])->group(function () {
    Route::post('users/sync', [CoreTvAccessController::class, 'syncUser']);
    Route::post('subscriptions/activate', [CoreTvAccessController::class, 'activate']);
    Route::post('subscriptions/cancel', [CoreTvAccessController::class, 'cancel']);
    Route::get('users/{coreUserId}/access', [CoreTvAccessController::class, 'status'])->whereNumber('coreUserId');
    Route::get('on-demand/channels', [CoreOnDemandPublishingController::class, 'channels']);
    Route::post('on-demand/channels', [CoreOnDemandPublishingController::class, 'storeChannel']);
    Route::put('on-demand/channels/{channel}', [CoreOnDemandPublishingController::class, 'updateChannel'])->whereNumber('channel');
    // Channel ratings by username or ID. Core's IP is shared by every user, so throttle:api would be too low.
    Route::controller(CoreOnDemandRatingController::class)->withoutMiddleware('throttle:api')->middleware('throttle:600,1')->group(function () {
        Route::get('on-demand/channels/{channel}/rating', 'show');
        Route::post('on-demand/channels/{channel}/rating', 'store');
        Route::delete('on-demand/channels/{channel}/rating', 'destroy');
    });
    Route::get('on-demand/channels/{channel}/videos', [CoreOnDemandPublishingController::class, 'videos'])->whereNumber('channel');
    Route::get('on-demand/channels/{channel}/videos/available', [CoreOnDemandPublishingController::class, 'availableVideos'])->whereNumber('channel');
    Route::post('on-demand/channels/{channel}/videos', [CoreOnDemandPublishingController::class, 'storeVideo'])->whereNumber('channel');
    Route::post('on-demand/channels/{channel}/videos/assign', [CoreOnDemandPublishingController::class, 'assignVideo'])->whereNumber('channel');
    Route::put('on-demand/channels/{channel}/videos/{video}', [CoreOnDemandPublishingController::class, 'updateVideo'])->whereNumber('channel')->whereNumber('video');
    Route::delete('on-demand/channels/{channel}/videos/{video}', [CoreOnDemandPublishingController::class, 'deleteVideo'])->whereNumber('channel')->whereNumber('video');
    Route::delete('on-demand/channels/{channel}/videos/{video}/unassign', [CoreOnDemandPublishingController::class, 'unassignVideo'])->whereNumber('channel')->whereNumber('video');
    Route::get('on-demand/channels/{channel}/playlists', [CoreOnDemandPublishingController::class, 'playlists'])->whereNumber('channel');
    Route::post('on-demand/channels/{channel}/playlists', [CoreOnDemandPublishingController::class, 'storePlaylist'])->whereNumber('channel');
    Route::put('on-demand/channels/{channel}/playlists/{playlist}', [CoreOnDemandPublishingController::class, 'updatePlaylist'])->whereNumber('channel')->whereNumber('playlist');
    Route::delete('on-demand/channels/{channel}/playlists/{playlist}', [CoreOnDemandPublishingController::class, 'deletePlaylist'])->whereNumber('channel')->whereNumber('playlist');
    Route::post('on-demand/channels/{channel}/playlists/{playlist}/videos', [CoreOnDemandPublishingController::class, 'addPlaylistVideo'])->whereNumber('channel')->whereNumber('playlist');
    Route::delete('on-demand/channels/{channel}/playlists/{playlist}/videos/{video}', [CoreOnDemandPublishingController::class, 'removePlaylistVideo'])->whereNumber('channel')->whereNumber('playlist')->whereNumber('video');
    Route::post('on-demand/channels/{channel}/playlists/{playlist}/videos/reorder', [CoreOnDemandPublishingController::class, 'reorderPlaylistVideos'])->whereNumber('channel')->whereNumber('playlist');
    Route::patch('on-demand/channels/{channel}/playlists/{playlist}/videos/reorder', [CoreOnDemandPublishingController::class, 'reorderPlaylistVideos'])->whereNumber('channel')->whereNumber('playlist');
});

Route::get('/optimize', [QueryOptimizeController::class, 'optimize'])->name('optimize');

Route::middleware(['auth:sanctum', 'checkApiDevice'])->get('/user', function (Request $request) {
    return $request->user();
});

Route::controller(AuthController::class)->group(function () {
    Route::post('register', 'register');
    Route::post('login', 'login');
    Route::post('social-login', 'socialLogin');
    Route::post('forgot-password', 'forgotPassword');
    Route::get('logout', 'logout');
    Route::get('csrf-token', 'getCsrfToken');
});

Route::post('check-mobile-exists', [OTPController::class, 'checkMobileExists'])->name('api.check.mobile.exists');

Route::get('core/package-categories/{category}/packages', function (Request $request, string $category) {
    $baseUrl = rtrim((string) config('services.core_api.base_url'), '/');
    $token = (string) config('services.core_api.token');

    if ($baseUrl === '' || $token === '') {
        return response()->json(['message' => 'Core API is not configured.'], 503);
    }

    $client = \Illuminate\Support\Facades\Http::withToken($token)
        ->acceptJson()
        ->timeout(12);

    $host = trim((string) config('services.core_api.host'));
    if ($host !== '') {
        $client = $client->withHeaders(['Host' => $host]);
    }

    try {
        $response = $client->get($baseUrl.'/api/package-categories/'.$category.'/packages', [
            'status' => $request->query('status', 'active'),
            'limit' => $request->query('limit', 50),
            'page' => $request->query('page', 1),
        ]);
    } catch (\Throwable $exception) {
        report($exception);

        return response()->json(['message' => 'Core API could not be reached.'], 502);
    }

    return response($response->body(), $response->status())
        ->header('Content-Type', $response->header('Content-Type', 'application/json'));
})->where('category', '[A-Za-z0-9_.-]+');
Route::post('subscription/webhook', [PaymentController::class, 'handleSubscriptionWebhook'])->name('api.subscription.webhook');
Route::post('/store-access-token', [SettingController::class, 'storeToken']);
Route::post('/token-revoke', [SettingController::class, 'revokeToken']);
Route::get('get-tranding-data', [DashboardController::class, 'getTrandingData']);

Route::get('v2/dashboard-detail-data', [DashboardController::class, 'DashboardDetailDataV2']);
Route::get('v2/dashboard-detail', [DashboardController::class, 'DashboardDetailV2']);
Route::get('v2/episode-details', [EntertainmentsController::class, 'episodeDetailsV2']);
Route::get('v2/livetv-dashboard', [LiveTVsController::class, 'liveTvDashboardV2']);
Route::get('v2/tvshow-details', [EntertainmentsController::class, 'tvshowDetailsV2']);
Route::get('v2/movie-details', [EntertainmentsController::class, 'movieDetailsV2']);

Route::get('v2/pay-per-view-list', [DashboardController::class, 'getPayPerViewUnlockedContent']);

// Episode / TV Show helpers
Route::get('tvshows/{tvshow}/plan-level', function ($tvshowId) {
    $tvshow = \Modules\Entertainment\Models\Entertainment::with('plan')->find($tvshowId);
    if (! $tvshow || ! $tvshow->plan) {
        return response()->json(['level' => null]);
    }

    return response()->json(['level' => (int) $tvshow->plan->level]);
});

Route::middleware(['auth:sanctum', 'checkApiDevice', 'throttle:api'])->group(function () {
    Route::post('/web-qr-scan', [WebQrLoginController::class, 'scan'])->name('api.web-qr.scan');

    Route::apiResource('setting', SettingController::class);
    Route::apiResource('notification', NotificationsController::class);

    Route::get('notification-list', [NotificationsController::class, 'notificationList']);
    Route::get('notification-count', [NotificationsController::class, 'notificationCount']);

    Route::get('gallery-list', [DashboardController::class, 'globalGallery']);
    Route::get('search-list', [DashboardController::class, 'searchList']);
    Route::post('update-profile', [AuthController::class, 'updateProfile']);

    Route::post('change-password', [AuthController::class, 'changePassword']);
    Route::post('delete-account', [AuthController::class, 'deleteAccount']);

    Route::get('unlocked-content', [PerviewPaymentController::class, 'allUnlockVideos']);

    Route::get('download-invoice/{id}', [InvoiceController::class, 'download']);
    Route::get('pay-per-view-invoice/{id}', [InvoiceController::class, 'downloadPayPerViewInvoice']);

    // ## v2 api`s

    Route::get('v2/profile-details', [UserController::class, 'profileDetailsV2']);

    Route::post('/change-pin', [AuthController::class, 'changePin'])->name('change-pin');

    Route::get('/send-otp', [AuthController::class, 'sendOtp'])->name('send-otp')->middleware('throttle:1,1'); // 1 request per minute
    Route::post('/verify-otp', [AuthController::class, 'verifyOtp'])->name('verify-otp')->middleware('throttle:5,1'); // 5 attempts per minute

    Route::post('/verify-pin', [AuthController::class, 'verifyPin'])->name('verify-pin');

    Route::post('/update-parental-lock', [AuthController::class, 'changeParentalLock'])->name('update-parental-lock');
    Route::post('/tv/confrim-session', [TvAuthController::class, 'confirmSession'])->name('confirmSession');

});

Route::prefix('v3')->middleware(['throttle:api'])->group(function () {
    Route::get('tv-content-feed', [TvContentFeedController::class, 'index'])->name('api.v3.tv-content-feed');
    Route::get('/payment-methods', [APISettingController::class, 'getPaymentMethods'])->name('payment.methods');
    Route::get('app-configuration', [APISettingController::class, 'appConfiguratonV3']);
    Route::get('content-details', [EntertainmentsController::class, 'contentDetailsV3']);
    Route::get('dashboard-detail', [DashboardController::class, 'DashboardDetailV3']);
    Route::get('dashboard-detail-data', [DashboardController::class, 'DashboardDetailDataV3']);
    Route::get('livetv-dashboard', [LiveTVsController::class, 'liveTvDashboardV3']);
    Route::get('pay-per-view-list', [DashboardController::class, 'getPayPerViewUnlockedContentV3']);
    Route::get('banner-data', [DashboardController::class, 'getEntertainmentDataV3']);
    Route::get('footer-data', [FooterController::class, 'show'])->name('api.v3.footer-data');
    Route::get('navigation-menu', [NavigationMenuController::class, 'show'])->name('api.v3.navigation-menu');
    // Ad banner sliders (public). Keep legacy ad/promo routes, but expose
    // neutral aliases so browser content blockers do not hide these images.
    Route::get('showcase-media', [\Modules\Ad\Http\Controllers\API\AdBannerSlideApiController::class, 'index'])->name('api.v3.showcase-media');
    Route::get('showcase-media/{slide}/image', [\Modules\Ad\Http\Controllers\API\AdBannerSlideApiController::class, 'image'])->name('api.v3.showcase-media.image');
    Route::get('ad-banner-sliders', [\Modules\Ad\Http\Controllers\API\AdBannerSlideApiController::class, 'index'])->name('api.v3.ad-banner-sliders');
    Route::get('promo-slides', [\Modules\Ad\Http\Controllers\API\AdBannerSlideApiController::class, 'index'])->name('api.v3.promo-slides');
    Route::get('promo-slides/{slide}/image', [\Modules\Ad\Http\Controllers\API\AdBannerSlideApiController::class, 'image'])->name('api.v3.promo-slides.image');
    Route::get('promo-media/{customAd}/image', [\Modules\Ad\Http\Controllers\API\CustomAdsSettingController::class, 'media'])->name('api.v3.promo-media.image');
    Route::get('cast-details', [CastCrewController::class, 'castCrewDetailsV3'])->name('api.cast_crew_details_v3');

});
// Public endpoint returning distribution page HTML (no header/footer)
Route::get('distribution/html', [DistributionController::class, 'html']);
Route::prefix('v3')->middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::get('profile-details', [UserController::class, 'profileDetailsV3'])->name('api.v3.profile-details');
    Route::get('rented-content-list', [PerviewPaymentController::class, 'allUnlockVideosV3']);
    Route::post('delete-notification', [NotificationsController::class, 'deleteNotification']);

});

Route::get('app-configuration', [APISettingController::class, 'appConfiguraton']);

Route::prefix('tv')->group(function () {
    Route::get('/initiate-session', [TvAuthController::class, 'initiateSession']);
    Route::post('/check-session', [TvAuthController::class, 'checkSession']);
    Route::get('/guide', [\App\Http\Controllers\TvGuideController::class, 'guide'])->middleware('throttle:60,1');
    Route::post('/otp/send', [OTPController::class, 'sendTvApiOtp'])->middleware('throttle:tv-otp-send');
    Route::post('/otp/verify', [OTPController::class, 'verifyTvApiOtp'])->middleware('throttle:tv-otp-verify');
    Route::get('/activation-qr/{code}', [\App\Http\Controllers\TvActivationController::class, 'qr'])
        ->middleware('throttle:60,1');
});

$coreClient = function () {
    $baseUrl = rtrim((string) config('services.core_api.base_url'), '/');
    $token = (string) config('services.core_api.token');

    if ($baseUrl === '' || $token === '') {
        return null;
    }

    $client = \Illuminate\Support\Facades\Http::withToken($token)
        ->acceptJson()
        ->timeout(20);

    $host = trim((string) config('services.core_api.host'));
    if ($host !== '') {
        $client = $client->withHeaders(['Host' => $host]);
    }

    return [$client, $baseUrl];
};

Route::get('core/payment-methods', function (Request $request) use ($coreClient) {
    $user = $request->user() ?: auth()->user();
    if (! $user) {
        return response()->json(['message' => 'Please sign in before choosing a plan.'], 401);
    }

    $core = $coreClient();
    if (! $core) {
        return response()->json(['message' => 'Core API is not configured.'], 503);
    }

    [$client, $baseUrl] = $core;
    $coreUser = (int) ($user->network_user_id ?: $user->id);

    try {
        $response = $client->get($baseUrl.'/api/users/'.$coreUser.'/payment-methods');
    } catch (\Throwable $exception) {
        report($exception);

        return response()->json(['message' => 'Saved cards could not be loaded right now.', 'data' => []], 502);
    }

    return response($response->body(), $response->status())
        ->header('Content-Type', $response->header('Content-Type', 'application/json'));
});

Route::post('core/checkouts', function (Request $request) use ($coreClient) {
    $user = $request->user() ?: auth()->user();
    if (! $user) {
        return response()->json(['message' => 'Please sign in before choosing a plan.'], 401);
    }

    $data = $request->validate([
        'package_slug' => ['required', 'string', 'max:255'],
        'payment_method_id' => ['nullable', 'string', 'max:255'],
    ]);

    $core = $coreClient();
    if (! $core) {
        return response()->json(['message' => 'Core API is not configured.'], 503);
    }

    [$client, $baseUrl] = $core;
    $name = trim((string) (($user->first_name ?? '').' '.($user->last_name ?? '')));
    $checkoutReturnUrl = rtrim((string) config('services.core_api.checkout_return_url', config('app.url')), '/');
    $checkoutReturnPath = '/'.ltrim((string) config('services.core_api.checkout_return_path', '/subscription-plan'), '/');
    $checkoutStatusUrl = fn (string $status) => $checkoutReturnUrl.$checkoutReturnPath.'?'.http_build_query(['checkout_status' => $status]);
    $coreUser = (int) ($user->network_user_id ?: $user->id);
    $platformSlug = (string) config('services.core_api.platform_slug', 'ezway-tv');

    try {
        $response = $client->post($baseUrl.'/api/checkouts', [
            'package_slugs' => [$data['package_slug']],
            'user_id' => $coreUser,
            'customer' => [
                'name' => $name !== '' ? $name : ($user->name ?? $user->email),
                'email' => $user->email,
                'phone' => $user->mobile ?? null,
            ],
            'platform' => ['slug' => $platformSlug],
            'subject_type' => 'tv_subscription',
            'subject_id' => (string) $coreUser,
            'success_url' => $checkoutStatusUrl('success'),
            'cancel_url' => $checkoutStatusUrl('cancelled'),
            'failed_url' => $checkoutStatusUrl('failed'),
            'checkout_mode' => 'auto',
            'payment_method_id' => trim((string) ($data['payment_method_id'] ?? '')) ?: null,
            'metadata' => [
                'source_app' => 'ezway_tv',
                'tv_user_id' => (string) $user->id,
                'network_user_id' => (string) ($user->network_user_id ?: ''),
            ],
        ]);
    } catch (\Throwable $exception) {
        report($exception);

        return response()->json(['message' => 'Core checkout could not be reached.'], 502);
    }

    return response($response->body(), $response->status())
        ->header('Content-Type', $response->header('Content-Type', 'application/json'));
});

Route::post('private/vod', \App\Http\Controllers\Api\Private\VodSyncController::class)->withoutMiddleware('throttle:api')->middleware([\App\Http\Middleware\VerifyVodRequest::class, 'throttle:300,1']);
