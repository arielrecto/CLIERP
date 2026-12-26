<?php

namespace App\Modules\Foundation\Support;

use Illuminate\Database\Eloquent\Model;

/** A document's item lines as a person reads them ("BOX-S × 15 box @ 48, VAT 12%"), for its change history. */
final class LineSummary
{
    /**
     * @param  iterable<Model>  $lines  each with its product loaded or loadable
     * @return list<string>
     */
    public static function of(iterable $lines): array
    {
        $out = [];
        foreach ($lines as $l) {
            $product = $l->getRelationValue('product');
            $sku = $product instanceof Model ? $product->getAttribute('sku') : null;
            $text = (is_scalar($sku) ? (string) $sku : '#'.self::text($l->getAttribute('product_id'))).' × '.self::number($l->getAttribute('quantity'));
            $unit = $l->getRelationValue('unit');
            if ($unit instanceof Model && is_scalar($unit->getAttribute('abbreviation'))) {
                $text .= ' '.$unit->getAttribute('abbreviation');
            }
            if ($l->getAttribute('unit_price') !== null) {
                $text .= ' @ '.self::number($l->getAttribute('unit_price'));
            }
            if ($l->getAttribute('tax_rate') !== null) {
                $text .= ', VAT '.self::number($l->getAttribute('tax_rate')).'%';
            }
            $out[] = $text;
        }

        return $out;
    }

    private static function number(mixed $v): string
    {
        $s = self::text($v);

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    private static function text(mixed $v): string
    {
        return is_scalar($v) ? (string) $v : '';
    }
}
