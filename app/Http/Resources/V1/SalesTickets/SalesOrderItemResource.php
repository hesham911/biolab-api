<?php

namespace App\Http\Resources\V1\SalesTickets;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalesOrderItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product' => [
                'id' => $this->product->id,
                'name' => $this->product->name ?? null,
            ],
            'serial' => [
                'id' => $this->productSerial->id,
                'serial_number' => $this->productSerial->serial_number,
                'status' => $this->productSerial->status,
            ],
            'notes' => $this->notes,
        ];
    }
}


