<?php

namespace App\Trait;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response as ResponseAlias;

trait ApiResponse
{
    public function apiResponse(
        ?string $statusMessage = null,
        ?string $message = null,
        ?array $errors = null,
        mixed $data = null,
        int $status = ResponseAlias::HTTP_OK,
    ): JsonResponse {
        return response()->json(compact('statusMessage','message','errors','data'), $status);
    }

    public function validationApiResponse(
        ?string $statusMessage = null,
        mixed $errors = null,
        int $status = ResponseAlias::HTTP_BAD_REQUEST,
    ): JsonResponse
    {
       return throw new HttpResponseException(response()->json(compact('statusMessage','errors'), $status));
    }
}