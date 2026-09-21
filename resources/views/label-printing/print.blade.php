<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $batch->batch_number }} · Cetak label</title>
    <style>
        :root { color-scheme: light; font-family: Arial, Helvetica, sans-serif; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f3f4f6; color: #111827; }
        .toolbar { position: sticky; top: 0; z-index: 10; display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 14px 20px; border-bottom: 1px solid #d1d5db; background: white; }
        .toolbar strong, .toolbar span { display: block; }
        .toolbar span { margin-top: 3px; color: #6b7280; font-size: 12px; }
        .toolbar button { min-height: 42px; border: 0; border-radius: 8px; padding: 0 18px; background: #059669; color: white; font: inherit; font-weight: 700; cursor: pointer; }
        .print-area { display: grid; gap: 8px; justify-content: center; padding: 24px; }
        .label { width: {{ $batch->label_width_mm }}mm; height: {{ $batch->label_height_mm }}mm; overflow: hidden; border: 1px dashed #9ca3af; background: white; color: #111827; page-break-inside: avoid; break-inside: avoid; print-color-adjust: exact; -webkit-print-color-adjust: exact; }
        .label-inner { display: flex; height: 100%; min-height: 0; flex-direction: column; padding: 1.6mm 2mm 1.4mm; text-align: left; }
        .header { display: flex; flex-shrink: 0; align-items: flex-start; justify-content: space-between; gap: 1.4mm; }
        .name { flex: 1; min-width: 0; display: -webkit-box; overflow: hidden; font-size: 6pt; font-weight: 800; line-height: 1.08; -webkit-box-orient: vertical; -webkit-line-clamp: 2; }
        .unit { flex-shrink: 0; border: 0.2mm solid #111827; border-radius: 0.6mm; padding: 0.2mm 0.6mm; font-size: 4pt; font-weight: 700; letter-spacing: .02em; line-height: 1; }
        .price-block { margin-top: 0.7mm; min-height: 0; overflow: hidden; }
        .caption { font-size: 3.6pt; font-weight: 700; letter-spacing: .12em; line-height: 1; text-transform: uppercase; color: #6b7280; }
        .price { font-size: 12pt; font-weight: 800; letter-spacing: -.03em; line-height: 1; }
        .barcode-wrap { display: flex; flex: 1; min-height: 0; flex-direction: column; justify-content: center; margin-top: 0.8mm; overflow: hidden; }
        .barcode { display: block; width: 100%; height: 8.2mm; }
        .barcode-number { margin-top: 0.3mm; overflow: hidden; font-size: 5.5pt; font-weight: 600; letter-spacing: .12em; line-height: 1; text-align: center; text-overflow: ellipsis; white-space: nowrap; }
        .sku-row { flex-shrink: 0; margin-top: auto; padding-top: 0.8mm; border-top: 0.2mm solid #d1d5db; }
        .sku { margin-top: 0.15mm; overflow: hidden; font-size: 5pt; font-weight: 600; line-height: 1.1; text-overflow: ellipsis; white-space: nowrap; }
        .price-focus .price-block { display: flex; flex: 1 1 0; flex-direction: column; justify-content: center; margin-top: 1mm; }
        @media print {
            html, body { margin: 0; background: white; }
            .toolbar { display: none; }
            .print-area { padding: 0; gap: 0; }
            .label { border: 0; }
        }
    </style>
    @if ($template['page'] === 'a4')
        <style>
            .label-inner { padding: 2mm 2.4mm 1.8mm; }
            .name { font-size: 8pt; }
            .unit { font-size: 4.6pt; padding: 0.3mm 0.8mm; }
            .price { font-size: 13pt; }
            .barcode { height: 9.4mm; }
            .barcode-number { font-size: 6pt; }
            .sku { font-size: 5.5pt; }
            .price-focus .name { font-size: 10.5pt; }
            .price-focus .caption { margin-bottom: 0.5mm; font-size: 5pt; }
            .price-focus .price { font-size: 15pt; }
            @page { size: A4; margin: 12mm 9.75mm; }
            @media print {
                .print-area { grid-template-columns: repeat(3, {{ $batch->label_width_mm }}mm); grid-auto-rows: {{ $batch->label_height_mm }}mm; justify-content: start; }
            }
        </style>
    @else
        <style>
            .price-focus .name { font-size: 11pt; }
            .price-focus .caption { margin-bottom: 0.6mm; font-size: 5pt; }
            .price-focus .price { font-size: 18pt; }
            @page { size: {{ $batch->label_width_mm }}mm {{ $batch->label_height_mm }}mm; margin: 0; }
            @media print {
                .print-area { display: block; }
                .label { page-break-after: always; break-after: page; }
                .label:last-child { page-break-after: auto; break-after: auto; }
            }
        </style>
    @endif
</head>
<body>
    <header class="toolbar">
        <div>
            <strong>{{ $batch->batch_number }}</strong>
            <span>{{ $batch->total_labels }} label · {{ $template['label'] }}</span>
        </div>
        <button type="button" onclick="window.print()">Cetak sekarang</button>
    </header>

    <main class="print-area">
        @php($showBarcode = $batch->label_type === 'product_barcode' && (bool) ($batch->options['show_barcode'] ?? true))
        @foreach ($labels as $label)
            @php($item = $label['item'])
            <article class="label {{ str_replace('_', '-', $batch->label_type) }}">
                <div class="label-inner{{ $showBarcode ? '' : ' price-focus' }}">
                    @if (($batch->options['show_name'] ?? true) || ($batch->options['show_unit'] ?? true))
                        <div class="header">
                            @if ($batch->options['show_name'] ?? true)
                                <div class="name">{{ $item->product_name }}</div>
                            @endif
                            @if ($batch->options['show_unit'] ?? true)
                                <div class="unit">{{ $item->unit_abbreviation }}</div>
                            @endif
                        </div>
                    @endif

                    @if ($batch->options['show_price'] ?? true)
                        <div class="price-block">
                            @unless ($showBarcode)
                                <div class="caption">Harga</div>
                            @endunless
                            <div class="price">Rp {{ number_format((float) $item->sale_price, 0, ',', '.') }}</div>
                        </div>
                    @endif

                    @if ($showBarcode && $label['barcode_graphic'])
                        <div class="barcode-wrap">
                            <svg class="barcode" viewBox="0 0 {{ $label['barcode_graphic']['width'] }} 50" preserveAspectRatio="none" role="img" aria-label="Barcode {{ $item->barcode }}">
                                @foreach ($label['barcode_graphic']['bars'] as $bar)
                                    <rect x="{{ $bar['x'] }}" y="0" width="{{ $bar['width'] }}" height="50" fill="#111827" />
                                @endforeach
                            </svg>
                            @if (($batch->options['show_barcode_number'] ?? true) && $item->barcode)
                                <div class="barcode-number">{{ $item->barcode }}</div>
                            @endif
                        </div>
                    @endif

                    @if ($batch->options['show_sku'] ?? false)
                        <div class="sku-row">
                            <div class="caption">SKU</div>
                            <div class="sku">{{ $item->sku }}</div>
                        </div>
                    @endif
                </div>
            </article>
        @endforeach
    </main>
</body>
</html>
