<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\V1\Auth\Otp\OtpService;
use App\Trait\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OtpController extends Controller
{
    use ApiResponse;
    
    public function __construct(private OtpService $otp) {}

    public function requestGuest(Request $request): JsonResponse
    {
        $data = $request->validate([
            'channel'   => ['required', Rule::in(['email','whatsapp'])],
            'user_type' => ['required', Rule::in(array_keys(config('auth_otp.user_types')))],
            'email'     => ['nullable','email:rfc,dns','max:255'],
            'phone'     => ['nullable','string','max:32'],
            'purpose'   => ['nullable', Rule::in(['reset','login','update'])],
        ]);
        $data['purpose'] = $data['purpose'] ?? 'reset';

        $sessionToken = $this->otp->request($data);
        return $this->apiResponse('success', __('OTP sent.'), null, ['session_token' => $sessionToken], 200);
    }

    public function verifyGuest(Request $request): JsonResponse
    {
        $data = $request->validate([
            'channel'   => ['required', Rule::in(['email','whatsapp'])],
            'user_type' => ['required', Rule::in(array_keys(config('auth_otp.user_types')))],
            'email'     => ['nullable','email:rfc,dns','max:255'],
            'phone'     => ['nullable','string','max:32'],
            'code'      => ['required','string','size:6'],
            'purpose'   => ['nullable', Rule::in(['reset','login','update'])],
            'session_token' => ['required','string','size:64'],
        ]);
        $data['purpose'] = $data['purpose'] ?? 'reset';

        $token = $this->otp->verify($data);
        return $this->apiResponse('success', __('OTP verified.'), null, ['otp_token' => $token], 200);
    }

    public function resetWithToken(Request $request): JsonResponse
    {
        $data = $request->validate([
            'otp_token' => ['required','string','size:64'],
            'password'  => ['required','string','min:6','confirmed'],
        ]);

        $otpable = $this->otp->changePasswordWithToken($data['otp_token'], $data['password']);
        return $this->apiResponse('success', __('Password reset.'), null, [
            'user_id' => $otpable->getKey(),
            'type'    => $otpable->getMorphClass(),
        ], 200);
    }

    public function requestAuth(Request $request): JsonResponse
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in(['email','whatsapp'])],
            'purpose' => ['nullable', Rule::in(['update','login','reset'])],
        ]);
        $data['purpose'] = $data['purpose'] ?? 'update';

        $sessionToken = $this->otp->request([
            'channel' => $data['channel'],
            'purpose' => $data['purpose'],
            'user'    => $request->user(),
        ]);

        return $this->apiResponse('success', __('OTP sent.'), null, ['session_token' => $sessionToken], 200);
    }

    public function verifyAuth(Request $request): JsonResponse
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in(['email','whatsapp'])],
            'code'    => ['required','string','size:6'],
            'purpose' => ['nullable', Rule::in(['update','login','reset'])],
            'session_token' => ['required','string','size:64'],
        ]);
        $data['purpose'] = $data['purpose'] ?? 'update';

        $token = $this->otp->verify([
            'channel' => $data['channel'],
            'purpose' => $data['purpose'],
            'user'    => $request->user(),
            'session_token' => $data['session_token'],
        ]);

        return $this->apiResponse('success', __('OTP verified.'), null, ['otp_token' => $token], 200);
    }

    public function changeWithToken(Request $request): JsonResponse
    {
        $data = $request->validate([
            'otp_token' => ['required','string','size:64'],
            'password'  => ['required','string','min:6','confirmed'],
        ]);

        $this->otp->changePasswordWithToken($data['otp_token'], $data['password']);
        return $this->apiResponse('success', __('Password updated.'), null, null, 200);
    }
}
