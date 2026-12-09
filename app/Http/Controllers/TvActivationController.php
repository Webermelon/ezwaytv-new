<?php

namespace App\Http\Controllers;

use App\Services\TvActivationCodes;
use App\Services\TvLog;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * ezway.tv/activate: a signed-in user enters the code shown on their TV to sign the TV in.
 */
class TvActivationController extends Controller
{
    public function show(Request $request)
    {
        $code = TvActivationCodes::normalize($request->query('code'));

        if (! Auth::check()) {
            $target = '/activate'.($code ? '?code='.TvActivationCodes::display($code) : '');

            return redirect('/login?redirect='.urlencode($target));
        }

        return view('tv-activate', [
            'code' => $code ? TvActivationCodes::display($code) : '',
            'user' => Auth::user(),
            'status' => session('tv_activation_status'),
            'error' => session('tv_activation_error'),
        ]);
    }

    public function confirm(Request $request)
    {
        if (! Auth::check()) {
            return redirect('/login?redirect='.urlencode('/activate'));
        }

        $code = TvActivationCodes::normalize($request->input('code'));
        $session = TvActivationCodes::pendingSession($code);
        $user = Auth::user();

        if (! $session) {
            TvLog::auth($request, 'tv_activation', 'failed', $user->id, 'invalid_or_expired_code', 'tv_code');

            return redirect('/activate')
                ->with('tv_activation_error', 'That code is not valid or has expired. Check the code on your TV screen and try again.')
                ->withInput();
        }

        if ($user->is_banned == 1 || $user->status == 0) {
            TvLog::auth($request, 'tv_activation', 'denied', $user->id, 'account_restricted', 'tv_code');

            return redirect('/activate')->with('tv_activation_error', __('messages.login_error'));
        }

        $session->update(['user_id' => $user->id, 'confirmed_at' => now()]);
        TvActivationCodes::forget($code);
        TvLog::auth($request, 'tv_activation', 'success', $user->id, 'confirmed', 'tv_code');

        return redirect('/activate')->with('tv_activation_status', 'Your TV is now signed in. It will continue automatically in a few seconds.');
    }

    /** PNG QR code pointing at /activate?code=..., shown on the TV. Only for live codes. */
    public function qr(string $code)
    {
        $code = TvActivationCodes::normalize($code);
        if (! TvActivationCodes::pendingSession($code)) {
            abort(404);
        }

        $matrix = Encoder::encode(TvActivationCodes::verificationUrl($code), ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix();
        $modules = $matrix->getWidth();
        $quiet = 2;
        $scale = 10;
        $size = ($modules + $quiet * 2) * $scale;

        $img = imagecreatetruecolor($size, $size);
        $white = imagecolorallocate($img, 255, 255, 255);
        $black = imagecolorallocate($img, 12, 12, 12);
        imagefill($img, 0, 0, $white);
        for ($y = 0; $y < $modules; $y++) {
            for ($x = 0; $x < $modules; $x++) {
                if ($matrix->get($x, $y) === 1) {
                    $px = ($x + $quiet) * $scale;
                    $py = ($y + $quiet) * $scale;
                    imagefilledrectangle($img, $px, $py, $px + $scale - 1, $py + $scale - 1, $black);
                }
            }
        }
        ob_start();
        imagepng($img);
        $png = ob_get_clean();
        imagedestroy($img);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'no-store',
        ]);
    }
}
