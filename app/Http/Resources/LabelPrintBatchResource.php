<?php

namespace App\Http\Resources;

use App\Models\LabelPrintBatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin LabelPrintBatch */
class LabelPrintBatchResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'batch_number' => $this->batch_number,
            'label_type' => $this->label_type,
            'label_type_label' => $this->label_type_label,
            'template' => $this->template,
            'template_label' => $this->template_label,
            'options' => $this->options,
            'item_count' => $this->item_count,
            'total_labels' => $this->total_labels,
            'generated_at' => $this->generated_at->toISOString(),
            'generated_at_label' => $this->formatLocalTime('generated_at'),
            'created_by' => $this->whenLoaded('createdBy', fn (): ?array => $this->createdBy ? [
                'id' => $this->createdBy->id,
                'name' => $this->createdBy->name,
            ] : null),
            'reprint_of' => $this->whenLoaded('reprintOf', fn (): ?array => $this->reprintOf ? [
                'id' => $this->reprintOf->id,
                'batch_number' => $this->reprintOf->batch_number,
            ] : null),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item): array => [
                'product_id' => $item->product_id,
                'product_unit_id' => $item->product_unit_id,
                'product_name' => $item->product_name,
                'unit_name' => $item->unit_name,
                'unit_abbreviation' => $item->unit_abbreviation,
                'sku' => $item->sku,
                'barcode' => $item->barcode,
                'sale_price' => (float) $item->sale_price,
                'sale_price_formatted' => $item->sale_price_formatted,
                'quantity' => $item->quantity,
            ])->values()),
            'print_url' => route('label-printing.print', $this->id),
        ];
    }
}
