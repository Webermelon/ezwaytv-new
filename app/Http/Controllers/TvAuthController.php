<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\TvLoginSession;
use App\Models\User;
use App\Models\Device;
use App\Http\Resources\LoginResource;
use App\Services\TvActivationCodes;
use Auth;

class TvAuthController extends Controller
{
    // public function linkTv(Request $request)
    // {
    //     $user = auth()->user(); // cleaner way to get the authenticated user

    //     // Update the user's temp_token
    //     $user->update([
    //         'temp_token' => $request->input('temp_token'),
    //     ]);

    //     return response()->json([
    //         'status' => true,
    //         'message' => 'Temp token linked successfully.',
    //     ]);

    // }

    // TV App - Create session and return session_id
    public function initiateSession()
    {
        $session = TvLoginSession::createSession();

        // Short code a viewer can type at /activate (added for the Roku app);
        // session_id/expires_at stay as before for existing TV clients.
        $code = TvActivationCodes::issue($session);

        return response()->json([
            'session_id' => $session->session_id,
            'expires_at' => now()->addMinutes(5),
            'expires_in' => (int) max(0, now()->diffInSeconds($session->expires_at, false)),
            'user_code' => TvActivationCodes::display($code),
            'verification_url' => preg_replace('#^https?://#', '', TvActivationCodes::verificationUrl()),
            'verification_url_complete' => TvActivationCodes::verificationUrl($code),
            'qr_url' => url('/api/tv/activation-qr/' . $code),
        ]);
    }

    // Mobile App - Confirm session using user token
    public function confirmSession(Request $request)
    {
        // dd($request);
        $request->validate([
            'session_id' => 'required|uuid',
        ]);

        $session = TvLoginSession::where('session_id', $request->session_id)->where('expires_at', '>', now())->first();

        if (!$session) {
            return response()->json(['status' => false, 'message' => 'Session not found or expired.'], 404);
        }

        $session->update([
            'user_id' => auth()->id(),
            'confirmed_at' => now()
        ]);

        return response()->json(['status' => true, 'message' => __('messages.link_tv_success')]);
    }

    // TV App - Polling to check if confirmed
    public function checkSession(Request $request)
{
    $request->validate([
        'session_id' => 'required|uuid'
    ]);

    $session = TvLoginSession::where('session_id', $request->session_id)
        ->whereNotNull('confirmed_at')
        ->whereColumn('confirmed_at', '<', 'expires_at')
        ->first();

    if (!$session) {
        return response()->json(['status' => 'expired'], 410);
    }

    if ($session->confirmed_at && $session->user_id) {

        $user = User::with(['subscriptionPackage', 'userMultiProfile'])->find($session->user_id);

        if (!$user) {
            return response()->json(['status' => 'user_not_found'], 404);
        }

        Auth::login($user);

        $count = Device::where('user_id', $user->id)->count();

        $devices = Device::where('user_id', $user->id)->get();

        $other_device = [];

        if($devices){

            foreach ($devices as $device) {

                    $other_device[] = $device;
                }
              }

         $other_device= $other_device;



            if ($user->subscriptionPackage) {
                $subscription = $user->subscriptionPackage;

                if (isset($subscription->plan_type) && !empty($subscription->plan_type)) {
                    $planLimitations = json_decode($subscription->plan_type, true);

                    if (is_array($planLimitations)) {
                        foreach ($planLimitations as $limitation) {
                            if (isset($limitation['slug']) && $limitation['slug'] === 'device-limit') {
                                if (isset($limitation['limitation_value']) && $limitation['limitation_value'] == 1) {
                                    $limitData = $limitation['limit'] ?? null;
                                    $device = 0;
                                    if (is_array($limitData) && isset($limitData['value'])) {
                                        $device = (int)$limitData['value'];
                                    } elseif (is_string($limitData) || is_numeric($limitData)) {
                                        $device = (int)$limitData;
                                    }

                                    if ($count == $device) {
                                        $formattedDevices = collect($other_device)->map(function ($device) {
                                            return [
                                                'id' => $device->id,
                                                'user_id' => $device->user_id,
                                                'device_id' => $device->device_id,
                                                'device_name' => $device->device_name,
                                                'active_profile' => $device->active_profile,
                                                'platform' => $device->platform,
                                                'created_at' => formatDateTimeWithTimezone($device->created_at),
                                                'updated_at' => formatDateTimeWithTimezone($device->updated_at),
                                                'deleted_at' => $device->deleted_at,
                                            ];
                                        });
                                        return response()->json([
                                            'status' => true,
                                            'status_code' => 406,
                                            'message' => __('messages.device_limit_reached'),
                                            'other_device'=> $formattedDevices
                                        ], 406);
                                    }
                                }
                                break;
                            }
                        }
                    }
                }
               }else{

                    // No subscription: same default limit as app/web sign-in
                    if ($count >= (int) config('constant.DEVICE_LIMIT', 2)) {
                        $formattedDevices = collect($other_device)->map(function ($device) {
                            return [
                                'id' => $device->id,
                                'user_id' => $device->user_id,
                                'device_id' => $device->device_id,
                                'device_name' => $device->device_name,
                                'active_profile' => $device->active_profile,
                                'platform' => $device->platform,
                                'created_at' => formatDateTimeWithTimezone($device->created_at),
                                'updated_at' => formatDateTimeWithTimezone($device->updated_at),
                                'deleted_at' => $device->deleted_at,
                            ];
                        });
                        return response()->json([
                            'status' => true,
                            'status_code' => 406,
                            'message' => __('messages.device_limit_reached'),
                            'other_device'=> $formattedDevices
                        ], 406);
                    }
                }



        if ($user->is_banned == 1 || $user->status == 0) {
                return response()->json(['status' => false, 'message' => __('messages.login_error')]);
            }

        // Save the user
        $user->save();
        $user['api_token'] = $user->createToken(setting('app_name'))->plainTextToken;

        if ($user->is_subscribe == 1) {
            $user['plan_details'] = $user->subscriptionPackage;
        }

        $device_id = $request->device_id;
        $device_name = $request->device_name;
        $platform = $request->platform;

        $profile = $user->userMultiProfile->first();

        if (!empty($device_id) && !empty($device_name)) {
            $device = Device::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'device_id' => $device_id
                ],
                [
                    'device_name' => $device_name,
                    'platform' => $platform,
                    'active_profile'=> $profile->id ?? null,
                ]
            );
        }
        $user->session_id = $session->session_id;
        $loginResource = new LoginResource($user);

        // One token per confirmation: later polls with this session_id get 410.
        $session->update(['expires_at' => $session->confirmed_at]);

        $message = __('messages.user_login');

        setCurrentProfileSession();
        // dd($loginResource);
        return $this->sendResponse($loginResource, $message);

    }

    return $this->sendError(__('messages.not_matched'), ['error' => __('messages.unauthorised')], 200);
}
}
