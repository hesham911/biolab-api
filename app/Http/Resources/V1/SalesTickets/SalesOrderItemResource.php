<?php

namespace App\Http\Resources\V1\SalesTickets;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalesOrderItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $locale = app()->getLocale();
        $productName = $locale === 'ar'
            ? ($this->product?->name_ar ?: $this->product?->name_en)
            : ($this->product?->name_en ?: $this->product?->name_ar);

        return [
            'id' => $this->id,
            'product' => [
                'id' => $this->product?->id,
                'name' => $productName,
            ],
            'serial' => [
                'id' => $this->productSerial?->id,
                'serial_number' => $this->productSerial?->serial_number,
                'status' => $this->productSerial?->status,
                'status_label' => $this->productSerial?->status ? trans('products_serials.status.' . $this->productSerial->status) : null,
            ],
            'notes' => $this->notes,
        ];
    }
}


