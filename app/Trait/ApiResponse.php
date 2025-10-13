<?php

namespace App\Trait;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator as PaginatorContract;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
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
        $base = array_filter([
            'statusMessage' => $statusMessage,
            'message'       => $message,
            'errors'        => $errors,
        ], fn ($v) => !is_null($v));

        if ($data instanceof JsonResource) {
            return $data
                ->additional($base)
                ->response()
                ->setStatusCode($status);
        }

        if ($data instanceof PaginatorContract) {
            $payload = $base;

            $payload['data'] = $data->items();

            if ($data instanceof LengthAwarePaginator) {
                $payload['meta'] = [
                    'current_page' => $data->currentPage(),
                    'from'         => $data->firstItem(),
                    'last_page'    => $data->lastPage(),
                    'path'         => $data->path(),
                    'per_page'     => $data->perPage(),
                    'to'           => $data->lastItem(),
                    'total'        => $data->total(),
                ];
                $payload['links'] = [
                    'first' => $data->url(1),
                    'last'  => $data->url($data->lastPage()),
                    'prev'  => $data->previousPageUrl(),
                    'next'  => $data->nextPageUrl(),
                ];
            } else { // SimplePaginator
                $payload['meta'] = [
                    'current_page' => $data->currentPage(),
                    'path'         => $data->path(),
                    'per_page'     => $data->perPage(),
                    'has_more'     => $data->hasMorePages(),
                ];
                $payload['links'] = [
                    'prev' => $data->previousPageUrl(),
                    'next' => $data->nextPageUrl(),
                ];
            }

            return response()->json($payload, $status);
        }

        // 3) أي نوع آخر
        return response()->json(array_merge($base, ['data' => $data]), $status);
    }

    public function validationApiResponse(
        ?string $statusMessage = null,
        mixed $errors = null,
        int $status = ResponseAlias::HTTP_BAD_REQUEST,
    ): JsonResponse {
        throw new HttpResponseException(
            response()->json(array_filter(compact('statusMessage', 'errors'), fn ($v) => !is_null($v)), $status)
        );
    }
}
