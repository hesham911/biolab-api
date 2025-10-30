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
            'purpose'   => ['nullable', Rule::in(['forgot_password','change_password'])],
            'email'     => ['nullable','email:rfc,dns','max:255','required_without:phone'],
            'phone'     => ['nullable','string','max:32','required_without:email'],
        ]);
        $data['purpose'] = $data['purpose'] ?? 'forgot_password';

        $sendRequest = $this->otp->request($data);

        if ($sendRequest['operation']){
            return $this->apiResponse('success', __('OTP sent.'), null, ['session_token' => $sendRequest['sessionToken']], 200);
        }else{
            return $this->validationApiResponse(statusMessage: __('OTP not sent.'),errors:['error' =>__('auth.not_find_channel',['channel' =>$request->channel])],status: 400);
        }

    }

    public function verifyGuest(Request $request): JsonResponse
    {
        $data = $request->validate([
            'channel'       => ['required', Rule::in(['email','whatsapp'])],
            'purpose'       => ['nullable', Rule::in(['forgot_password','change_password'])],
            'code'          => ['required','string','size:6'],
            'session_token' => ['required','string','size:64'],
        ]);
        $data['purpose'] = $data['purpose'] ?? 'forgot_password';

        $token = $this->otp->verify($data);
        return $this->apiResponse('success', __('OTP verified.'), null, ['otp_token' => $token], 200);
    }

    public function resetWithToken(Request $request): JsonResponse
    {
        $data = $request->validate([
            'otp_token' => ['required','string','size:64'],
            'password'  => ['required','string','min:6','confirmed'],
        ]);

        $employee = $this->otp->changePasswordWithToken($data['otp_token'], $data['password']);
        return $this->apiResponse('success', __('Password reset.'), null, [
            'employee_id' => $employee->id,
        ], 200);
    }

    public function requestAuth(Request $request): JsonResponse
    {
        $data = $request->validate([
            'channel' => ['required', Rule::in(['email','whatsapp'])],
            'purpose' => ['nullable', Rule::in(['forgot_password','change_password'])],
        ]);
        $data['purpose'] = $data['purpose'] ?? 'change_password';

        $sendRequest = $this->otp->request([
            'channel' => $data['channel'],
            'purpose' => $data['purpose'],
            'user'    => $request->user(),
        ]);

        if ($sendRequest['operation']){
            return $this->apiResponse('success', __('OTP sent.'), null, ['session_token' => $sendRequest['sessionToken']], 200);
        }else{
            return $this->validationApiResponse(statusMessage: __('OTP not sent.'),errors:['error' =>__('auth.not_find_channel',['channel' =>$request->channel])],status: 400);
        }
    }

    public function verifyAuth(Request $request): JsonResponse
    {
        $data = $request->validate([
            'channel'       => ['required', Rule::in(['email','whatsapp'])],
            'purpose'       => ['nullable', Rule::in(['forgot_password','change_password'])],
            'code'          => ['required','string','size:6'],
            'session_token' => ['required','string','size:64'],
        ]);
        $data['purpose'] = $data['purpose'] ?? 'change_password';

        $token = $this->otp->verify([
            'channel'       => $data['channel'],
            'purpose'       => $data['purpose'],
            'code'          => $data['code'],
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
