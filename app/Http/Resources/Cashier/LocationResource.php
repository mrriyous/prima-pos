<?php

namespace App\Http\Resources\Cashier;

use App\Models\Location;
use App\Services\Business\ReceiptTemplateService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Location */
class LocationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'address' => $this->formattedAddress(),
            'phone' => $this->phone,
            'email' => $this->email,
            'receipt_footer' => app(ReceiptTemplateService::class)->footerText($this->resource),
            'timezone' => $this->timezone,
            'timezone_offset' => $this->timezone_offset,
        ];
    }
}
