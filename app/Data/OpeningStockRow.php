<?php

namespace App\Data;

use Illuminate\Support\Str;

/**
 * One line of an opening stock sheet.
 *
 * Qty Beli and Modal/Dus are per purchase unit (Kotak, Bal, …); the selling prices are
 * per piece. A row with an $error is reported but not imported.
 */
final readonly class OpeningStockRow
{
    /** Purchase unit spellings used in supplier sheets. "krk" is a common typo of ktk. */
    private const UNITS = [
        'ktk' => ['Kotak', 'KTK'],
        'krk' => ['Kotak', 'KTK'],
        'dus' => ['Dus', 'DUS'],
        'ikt' => ['Ikat', 'IKT'],
        'rtg' => ['Renteng', 'RTG'],
        'bal' => ['Bal', 'BAL'],
    ];

    /** The sheet's own per-pcs formula (grosir =G+1000, eceran =H+2000) for rows left blank. */
    private const WHOLESALE_MARKUP = 1000;

    private const RETAIL_MARKUP = 2000;

    public function __construct(
        public int $row,
        public string $name,
        public float $quantity,
        public string $unitName,
        public string $unitAbbreviation,
        public float $piecesPerPack,
        public float $packCost,
        public float $pieceCost,
        public int $pieceRetail,
        public int $pieceWholesale,
        public int $packPrice,
        public ?string $error,
        public ?string $note,
    ) {}

    /**
     * @param  list<mixed>  $values  cell values from column A to J
     * @return self|null null for a blank line
     */
    public static function fromSheet(int $row, array $values): ?self
    {
        [
            ,                // A  No
            $name,           // B  Nama Barang
            $quantity,       // C  Qty Beli
            $unit,           // D  Satuan
            $packCost,       // E  Modal/Dus/Unit
            $piecesPerPack,  // F  Isi/Dus
            ,                // G  Modal/Pcs, recalculated as E / F
            $pieceWholesale, // H  Jual Grosir/Pcs
            $pieceRetail,    // I  Jual Eceran/Pcs
            $packPrice,      // J  Jual Grosir/Dus
        ] = array_pad($values, 10, null);

        $name = (string) $name;
        if ($name === '') {
            return null;
        }

        $unit = Str::lower((string) $unit);
        $quantity = self::number($quantity);
        $packCost = self::number($packCost);
        $piecesPerPack = self::number($piecesPerPack);
        $pieceWholesale = self::number($pieceWholesale);
        $pieceRetail = self::number($pieceRetail);
        $packPrice = self::number($packPrice);

        $error = match (true) {
            $quantity === null || $quantity <= 0 => 'Qty Beli kosong',
            $unit === '' => 'Satuan kosong',
            $packCost === null || $packCost < 0 => 'Modal/Dus kosong',
            $piecesPerPack === null || $piecesPerPack <= 0 => 'Isi/Dus kosong',
            $unit === 'pcs' && $piecesPerPack !== 1.0 => 'Satuan pcs harus berisi 1',
            $piecesPerPack > 1 && $packPrice === null => 'Jual Grosir/Dus kosong',
            ($pieceWholesale === null) !== ($pieceRetail === null) => 'Harga grosir atau eceran per pcs kosong',
            default => null,
        };
        $pieceCost = $error === null ? $packCost / $piecesPerPack : 0.0;

        $note = null;
        if ($error === null && $pieceWholesale === null) {
            $pieceWholesale = $pieceCost + self::WHOLESALE_MARKUP;
            $pieceRetail = $pieceWholesale + self::RETAIL_MARKUP;
            $note = 'Harga per pcs kosong, diisi dari rumus sheet (modal +1.000, grosir +2.000)';
        }

        [$unitName, $unitAbbreviation] = $piecesPerPack === 1.0
            ? ['Piece', 'PC']
            : (self::UNITS[$unit] ?? [Str::ucfirst($unit), Str::upper($unit)]);

        return new self(
            row: $row,
            name: $name,
            quantity: (float) $quantity,
            unitName: $unitName,
            unitAbbreviation: $unitAbbreviation,
            piecesPerPack: (float) $piecesPerPack,
            packCost: (float) $packCost,
            pieceCost: round($pieceCost, 2),
            pieceRetail: self::rupiah($pieceRetail),
            pieceWholesale: self::rupiah($pieceWholesale),
            packPrice: self::rupiah($packPrice),
            error: $error,
            note: $note,
        );
    }

    /** False when Isi/Dus is 1: the stock was bought per piece and needs no extra unit. */
    public function isBoughtInPacks(): bool
    {
        return $this->piecesPerPack > 1;
    }

    public function pieces(): float
    {
        return $this->quantity * $this->piecesPerPack;
    }

    private static function number(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    /** Sheet formulas leave fractions such as 1791.67; a shelf price rounds up to whole rupiah. */
    private static function rupiah(?float $amount): int
    {
        return (int) ceil(round((float) $amount, 2));
    }
}
